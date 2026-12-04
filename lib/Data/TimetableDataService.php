<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Data;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Extracts timetable data from uploaded .xlsx files using PhpSpreadsheet.
 */
class TimetableDataService {
	// defensive upper bounds against oversized or malformed spreadsheets
	private const MAX_ROWS = 500;
	private const MAX_COLS = 150;

	/**
	 * Extracts timetable data from the uploaded `.xlsx` file.
	 * Validates MIME type, scans visible worksheets with O(1) merged-cell lookups,
	 * extracts courses/labs/seminars/projects, and cleans up PhpSpreadsheet memory.
	 *
	 * @param string $tempFilePath Path to the uploaded temporary `.xlsx` file
	 * @return array<string, mixed> Extraction summary (`status`, `extracted_count`, `unparsed_count`, `courses`, `debug_unparsed`)
	 * @throws \InvalidArgumentException When the file is missing, not a valid `.xlsx`, or yields no activities
	 */
	public function extractTimetableData(string $tempFilePath): array {
		if (!file_exists($tempFilePath)) {
			throw new \InvalidArgumentException('Excel file not found on server.');
		}

		// Verify MIME type without echoing raw binary file bytes back to the client
		$mimeType = mime_content_type($tempFilePath);
		if (!in_array($mimeType, [
			'application/zip',
			'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
		], true)) {
			@unlink($tempFilePath);
			throw new \InvalidArgumentException('Uploaded file is not a valid .xlsx Excel file.');
		}

		$spreadsheet = null;
		$courses = [];
		$unparsed = [];
		$daysOfWeek = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

		try {
			// use a lightweight Xlsx reader (skip empty cells & charts) to reduce RAM/CPU under concurrent uploads
			$reader = new Xlsx();
			$reader->setReadEmptyCells(false);
			$reader->setIncludeCharts(false);
			// do NOT call setReadDataOnly(true): PhpSpreadsheet drops mergeCells metadata,
			// which is required to determine multi-hour course durations
			$spreadsheet = $reader->load($tempFilePath);

			foreach ($spreadsheet->getAllSheets() as $sheet) {
				// skip hidden worksheets (e.g., archived schedules from previous academic years)
				if ($sheet->getSheetState() !== Worksheet::SHEETSTATE_VISIBLE) {
					continue;
				}

				$sheetName = $sheet->getTitle();
				$highestRow = min($sheet->getHighestDataRow(), self::MAX_ROWS);
				$highestColumn = $sheet->getHighestDataColumn();

				if ($highestRow < 1 || empty($highestColumn)) {
					continue;
				}

				$highestColumnIndex = min(Coordinate::columnIndexFromString($highestColumn), self::MAX_COLS);
				// pre-index merged ranges once per worksheet so cell lookups run in O(1) time
				$mergeMap = $this->buildMergeMap($sheet, $highestRow, $highestColumnIndex);

				$currentDayIndex = -1;
				$currentTime = 'Unknown';

				for ($row = 1; $row <= $highestRow; $row++) {
					// read column B time interval only if the cell actually exists in memory
					$timeCellCoord = 'B' . $row;
					$timeStringRaw = $sheet->cellExists($timeCellCoord)
						? trim((string)$sheet->getCell($timeCellCoord)->getValue())
						: '';

					// match flexible time slot formats (e.g., "8-9", "08 - 09", "08–09", "08:00-09:00", "8.00-9.00")
					if (preg_match('/^(\d{1,2})(?:[:.]00)?\s*[-–]\s*(\d{1,2})(?:[:.]00)?$/u', $timeStringRaw, $timeMatches) === 1) {
						$slotStart = (int)$timeMatches[1];
						$slotEnd = (int)$timeMatches[2];
						if ($slotStart >= 8 && $slotStart <= 21 && $slotEnd > $slotStart && $slotEnd <= 22) {
							$normalizedTime = sprintf('%02d-%02d', $slotStart, $slotEnd);
							// advance to the next weekday when a new 08:00 block starts (avoid double-counting duplicate 08-09 rows)
							if ($slotStart === 8 && $currentTime !== $normalizedTime) {
								$currentDayIndex++;
							}
							$currentTime = $normalizedTime;
						}
					}

					$currentDay = ($currentDayIndex >= 0 && $currentDayIndex < count($daysOfWeek))
						? $daysOfWeek[$currentDayIndex]
						: 'Unknown';

					if ($currentDay === 'Unknown' || $currentTime === 'Unknown' || $timeStringRaw === '') {
						continue;
					}

					// activity cells begin at column C (index 3)
					for ($colIndex = 3; $colIndex <= $highestColumnIndex; $colIndex++) {
						$colLetter = Coordinate::stringFromColumnIndex($colIndex);
						$cellAddress = $colLetter . $row;

						// for multi-hour merged blocks, process only the top-left anchor cell
						$mergeInfo = $mergeMap[$cellAddress] ?? null;
						if ($mergeInfo !== null && $cellAddress !== $mergeInfo['topLeft']) {
							continue;
						}

						if (!$sheet->cellExists($cellAddress)) {
							continue;
						}

						$text = trim((string)$sheet->getCell($cellAddress)->getValue());
						$text = trim((string)preg_replace('/\s+/', ' ', $text));
						if ($text === '') {
							continue;
						}

						// match "<Activity Name> (<Type>) <Remainder>" supporting short codes (c/s/l/p) and full/partial romanian labels
						if (preg_match('/^(.*?)\s*\(\s*(c|s|l|p|curs[^)]*|sem(?:inar)?[^)]*|lab(?:orator)?[^)]*|pr(?:oiect)?[^)]*)\s*\)(.*)$/ui', $text, $matches) === 1) {
							$courseName = trim($matches[1]);

							// skip header/group labels like "Seria 1 (A)" or "Grupa 2 (B)"
							if (preg_match('/^(seria|anul|grupa)\s*\d*/ui', $courseName) === 1) {
								continue;
							}

							$activityType = $this->normalizeActivityType($matches[2]);
							$remainder = ltrim(trim($matches[3]), ' ,-');

							$staffName = 'Unknown';
							$location = 'Unknown';

							if ($remainder !== '') {
								// extract room/location tokens before isolating the staff name
								if (preg_match('/(?:sala|room)\s+([^,]+)/ui', $remainder, $locMatch) === 1) {
									$location = trim($locMatch[1]);
									$remainder = str_replace($locMatch[0], '', $remainder);
								} elseif (preg_match('/^([A-Z][0-9]{1,3}[a-zA-Z]?|SPM[0-9]{3}|P[0-9]+|S[0-9]+|D1|ASPC.*?|30[0-9]CP)$/ui', trim($remainder), $locMatch) === 1) {
									$location = trim($locMatch[1]);
									$remainder = '';
								} elseif (preg_match('/\s([A-Z][0-9]{1,3}[a-zA-Z]?|SPM[0-9]{3}|P[0-9]+|S[0-9]+|D1|ASPC.*?|30[0-9]CP)$/ui', $remainder, $locMatch) === 1) {
									$location = trim($locMatch[1]);
									$remainder = (string)preg_replace('/' . preg_quote($locMatch[0], '/') . '$/ui', '', $remainder);
								}

								// strip trailing week/day notes and comma-separated metadata to isolate staff name
								$parts = preg_split('/(sapt|week|luni|marti|miercuri|joi|vineri|monday|tuesday|wednesday|thursday|friday)/i', $remainder);
								$potentialStaff = rtrim(trim((string)($parts[0] ?? '')), ' ,-');
								$subParts = explode(',', $potentialStaff);
								if (!empty($subParts[0])) {
									$potentialStaff = trim($subParts[0]);
								}

								if (strlen($potentialStaff) > 2) {
									$staffName = $potentialStaff;
								}
							}

							// clamp duration and end hour to the valid 08:00-22:00 timetable grid
							$durationHours = $mergeInfo !== null ? $mergeInfo['duration'] : 1;
							$startTimeParts = explode('-', $currentTime);
							$startHour = (int)$startTimeParts[0];
							if ($startHour < 8 || $startHour >= 22) {
								continue;
							}
							$endHour = min(22, $startHour + $durationHours);
							$durationHours = max(1, $endHour - $startHour);
							$formattedTimeRange = sprintf('%02d:00 - %02d:00', $startHour, $endHour);

							// truncate extracted strings to 255 UTF-8 chars so bulk DB inserts never fail under MariaDB strict mode
							$courseName = mb_substr($courseName, 0, 255, 'UTF-8');
							$staffName = mb_substr($staffName, 0, 255, 'UTF-8');
							$location = mb_substr($location, 0, 255, 'UTF-8');

							// deduplicate horizontally merged/repeated entries on the same sheet and slot
							$key = md5($courseName . $activityType . $staffName . $location . $currentDay . $formattedTimeRange . $sheetName);

							if (!isset($courses[$key]) && $courseName !== '') {
								$courses[$key] = [
									'activity' => $courseName,
									'type' => $activityType,
									'staff' => $staffName,
									'location' => $location,
									'day' => $currentDay,
									'time' => $formattedTimeRange,
									'duration_hours' => $durationHours,
									'sheet_name' => $sheetName,
								];
							}
						} else {
							// record non-trivial cells that failed the activity regex for diagnostic feedback
							if (strlen($text) > 15 && preg_match('/^[A-Z0-9\-\s]+$/', $text) !== 1 && !str_contains(strtolower($text), 'sala')) {
								$unparsed[] = "[Sheet: $sheetName, Day: $currentDay, Time: $currentTime] Unknown format: " . $text;
							}
						}
					}
				}
			}
		} finally {
			// Explicitly disconnect PhpSpreadsheet worksheet references to break circular graphs and free RAM
			if ($spreadsheet !== null) {
				$spreadsheet->disconnectWorksheets();
				unset($spreadsheet);
			}
			if (file_exists($tempFilePath)) {
				@unlink($tempFilePath);
			}
		}

		if (count($courses) === 0) {
			throw new \InvalidArgumentException('No activities extracted from the file. Please check if the file is in the correct format and try again.');
		}

		return [
			'status' => 'OK',
			'extracted_count' => count($courses),
			'unparsed_count' => count($unparsed),
			'courses' => array_values($courses),
			'debug_unparsed' => array_values(array_unique($unparsed)),
		];
	}

	/**
	 * Pre-indexes all merged cell ranges in a worksheet into an O(1) coordinate lookup map.
	 * Clamps ranges to `$maxRow` / `$maxCol` to protect against malformed spreadsheets with oversized merges.
	 *
	 * @param Worksheet $sheet Active worksheet being scanned
	 * @param int $maxRow Clamped maximum row index
	 * @param int $maxCol Clamped maximum column index
	 * @return array<string, array{topLeft: string, duration: int}> Map from cell coordinate to `{topLeft, duration}`
	 */
	private function buildMergeMap(Worksheet $sheet, int $maxRow, int $maxCol): array {
		$mergeMap = [];
		foreach ($sheet->getMergeCells() as $range) {
			if (!str_contains($range, ':')) {
				continue;
			}
			[$topLeft, $bottomRight] = explode(':', $range, 2);
			[$tlCol, $tlRow] = Coordinate::indexesFromString($topLeft);
			[$brCol, $brRow] = Coordinate::indexesFromString($bottomRight);

			if ($tlRow > $maxRow || $tlCol > $maxCol) {
				continue;
			}

			$clampedBrRow = min($brRow, $maxRow);
			$clampedBrCol = min($brCol, $maxCol);
			$duration = max(1, ($brRow - $tlRow) + 1);

			for ($r = $tlRow; $r <= $clampedBrRow; $r++) {
				for ($c = max(3, $tlCol); $c <= $clampedBrCol; $c++) {
					$coord = Coordinate::stringFromColumnIndex($c) . $r;
					$mergeMap[$coord] = [
						'topLeft' => $topLeft,
						'duration' => $duration,
					];
				}
			}
		}
		return $mergeMap;
	}

	/**
	 * Normalizes extracted activity type markers to canonical short codes (`c`, `s`, `l`, `p`).
	 *
	 * @param string $rawType Raw parenthesized activity marker from the timetable cell
	 * @return string Canonical lowercase short code
	 */
	private function normalizeActivityType(string $rawType): string {
		$lower = strtolower(trim($rawType));
		if ($lower === 'c' || str_starts_with($lower, 'curs')) {
			return 'c';
		}
		if ($lower === 's' || str_starts_with($lower, 'sem')) {
			return 's';
		}
		if ($lower === 'l' || str_starts_with($lower, 'lab')) {
			return 'l';
		}
		if ($lower === 'p' || str_starts_with($lower, 'pr')) {
			return 'p';
		}
		return $lower;
	}
}
