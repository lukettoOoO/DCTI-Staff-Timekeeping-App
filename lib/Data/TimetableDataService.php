<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Data;

use OCP\Http\Client\IClientService;
use Exception;
use OCP\ITempManager;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use ZipArchive;

class TimetableDataService {
    private IClientService $clientService;
    private ITempManager $tempManager;
    public function __construct(IClientService $clientService, ITempManager $tempManager) {
        $this->clientService = $clientService;
        $this->tempManager = $tempManager;
    }

    public function extractTimetableData(string $tempFilePath): array {
        if(!file_exists($tempFilePath)) {
            throw new Exception("Excel file not found on server!");
        }

        $mimeType = mime_content_type($tempFilePath);
        $fileSize = filesize($tempFilePath);
        if($mimeType !== 'application/zip' && $mimeType != 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet') {
            $preview = file_get_contents($tempFilePath, false, null, 0, 200);
            unlink($tempFilePath);
            throw new Exception("Uploaded file is not a .xlsx file! Uploaded file type is '$mimeType' with size '$fileSize'. Preview: " . htmlspecialchars($preview));
        }

        // extracting name of the courses and name of the staff
        $spreadsheet = IOFactory::load($tempFilePath);

        $courses = [];
        $unparsed = [];

        $daysOfWeek = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

        foreach($spreadsheet->getAllSheets() as $sheet) {
            $sheetName = $sheet->getTitle();
            $mergedCells = $sheet->getMergeCells();
            $highestRow = $sheet->getHighestDataRow();
            $highestColumn = $sheet->getHighestDataColumn();
            
            // if sheet empty
            if($highestRow < 1 || empty($highestColumn)) {
                continue;
            }

            $highestColumnIndex = Coordinate::columnIndexFromString($highestColumn);

            $currentDayIndex = -1;
            $currentTime = 'Unknown';

            // iterating through rows
            for($row = 1; $row <= $highestRow; $row++) {
                // time interval is on column B of the table
                $timeStringRaw = trim((string)$sheet->getCell('B' . $row)->getValue());

                // check if time interval
                if(preg_match('/^\d{2}-\d{2}$/', $timeStringRaw)) {
                    $currentTime = $timeStringRaw;
                    // new day if:
                    if($currentTime === '08-09') {
                        $currentDayIndex++;
                    }
                }

                // determine current day based on current day index
                $currentDay = $currentDayIndex >= 0 && $currentDayIndex < count($daysOfWeek)
                        ? $daysOfWeek[$currentDayIndex]
                        : 'Unknown';
                
                if($currentTime === 'Unknown' || empty($timeStringRaw)) {
                    continue;
                }

                // activities start on column C of the table (column index 3)
                for($colIndex = 3; $colIndex <= $highestColumnIndex; $colIndex++) {
                    $colLetter = Coordinate::stringFromColumnIndex($colIndex);
                    $cellAddress = $colLetter . $row;
                    $cell = $sheet->getCell($cellAddress);

                    // verify if merged cell (activity that takes multiple hours)
                    $mergeRange = $this->getMergeRange($cellAddress, $mergedCells);
                    if ($mergeRange) {
                        [$topLeftStr, $bottomRightStr] = explode(':', $mergeRange);
                        // if it's not first cell in the area, that means that it was extracted
                        if($cellAddress !== $topLeftStr) {
                            continue;
                        }
                    }

                    $text = trim((string)$cell->getValue());
                    $text = preg_replace('/\s+/', ' ', $text); // clear whitespace

                    if(!empty($text)) {
                        if (preg_match('/^(.*?)\s*\(\s*(c|s|l|p|curs[^)]*|seminar)\s*\)(.*)$/ui', $text, $matches)) {
                            $courseName = trim($matches[1]);
                            
                            if (preg_match('/^(seria|anul|grupa)\s*\d*/ui', $courseName)) {
                                continue;
                            }

                            $activityType = trim($matches[2]);
                            $remainder = trim($matches[3]);
                            
                            if (strtolower($activityType) === 'seminar') {
                                $activityType = 's';
                            }

                            $staffName = 'Unknown';
                            $location = 'Unknown';
                            $remainder = ltrim($remainder, ' ,-');

                            if (!empty($remainder)) {
                                if (preg_match('/(?:sala|room)\s+([^,]+)/ui', $remainder, $locMatch)) {
                                    $location = trim($locMatch[1]);
                                    $remainder = str_replace($locMatch[0], '', $remainder);
                                } elseif (preg_match('/^([A-Z][0-9]{1,3}[a-zA-Z]?|SPM[0-9]{3}|P[0-9]+|S[0-9]+|D1|ASPC.*?|30[0-9]CP)$/ui', trim($remainder), $locMatch)) {
                                    $location = trim($locMatch[1]);
                                    $remainder = ''; 
                                } elseif (preg_match('/\s([A-Z][0-9]{1,3}[a-zA-Z]?|SPM[0-9]{3}|P[0-9]+|S[0-9]+|D1|ASPC.*?|30[0-9]CP)$/ui', $remainder, $locMatch)) {
                                    $location = trim($locMatch[1]);
                                    $remainder = preg_replace('/' . preg_quote($locMatch[0], '/') . '$/ui', '', $remainder);
                                }

                                $parts = preg_split('/(sapt|week|luni|marti|miercuri|joi|vineri|monday|tuesday|wednesday|thursday|friday)/i', $remainder);
                                $potentialStaff = rtrim(trim($parts[0]), ' ,-');
                                $subParts = explode(',', $potentialStaff);
                                if (!empty($subParts[0])) {
                                    $potentialStaff = trim($subParts[0]);
                                }

                                if (strlen($potentialStaff) > 2) {
                                    $staffName = $potentialStaff;
                                }
                            }  

                            // calculate total duration of activty based on the number of merged cells
                            $durationHours = 1;
                            if($mergeRange) {
                                $durationHours = $this->calculateDurationInHours($mergeRange);
                            }

                            $startTimeParts = explode('-', $currentTime);
                            $startHour = (int)$startTimeParts[0];
                            $endHour = $startHour + $durationHours;
                            $formattedTimeRange = sprintf('%02d:00 - %02d:00', $startHour, $endHour);

                            // generate unique id in order to not extract same activity if it repeats itself left-right
                            $key = md5($courseName . $activityType . $staffName . $location . $currentDay . $formattedTimeRange . $sheetName);

                            if(!isset($courses[$key]) && !empty($courseName)) {
                                $courses[$key] = [
                                    'activity' => $courseName,
                                    'type' => $activityType,
                                    'staff' => $staffName,
                                    'location' => $location,
                                    'day' => $currentDay,
                                    'time' => $formattedTimeRange,
                                    'duration_hours' => $durationHours,
                                    'sheet_name' => $sheetName
                                ];
                            }
                        }
                    }
                    else {
                        if(strlen($text) > 15 && !preg_match('/^[A-Z0-9\-\s]+$/', $text) && !str_contains(strtolower($text), 'sala')) {
                                $unparsed[] = "[Sheet: $sheetName, Day: $currentDay, Time: $currentTime] Format necunoscut: " . $text;
                            }
                    }
                }
            }
        }

        unlink($tempFilePath);

        return [
            'status' => 'OK',
            'extracted_count' => count($courses),
            'unparsed_count' => count($unparsed),
            'courses' => array_values($courses),
            'debug_unparsed' => array_values(array_unique($unparsed))
        ];
    }

    private function getMergeRange(string $cellCoordinate, array $mergedCells): ?string {
        foreach($mergedCells as $range) {
            if(Coordinate::coordinateIsInsideRange($range, $cellCoordinate)) {
                return $range;
            }
        }
        return null;
    }

    private function calculateDurationInHours(string $mergeRange): int {
        [$topLeft, $bottomRight] = explode(':', $mergeRange);
        $topRow = Coordinate::indexesFromString($topLeft)[1];
        $bottomRow = Coordinate::indexesFromString($bottomRight)[1];

        return ($bottomRow - $topRow) + 1;
    }
}