<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Data;

use Exception;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * This class is used to extract timetable data from .xlsx files and convert it into a structured format that can be used by the application.
 * It uses the `PhpSpreadsheet` library to parse the .xlsx file and extract the relevant data.
 * This class is used by `DocumentDataService` to extract timetable data from .xlsx files.
 */
class TimetableDataService {

    /**
     * Extracts timetable data from the uploaded Excel file. 
     * It verifies the file type, parses the content of the file, and extracts relevant information about courses, staff, location, day, time, and duration. 
     * The method returns an array containing the extracted courses and any unparsed entries for debugging purposes.
     * @param string $tempFilePath
     * @return array
     */
    public function extractTimetableData(string $tempFilePath): array {

        // check if the file exists and its format is valid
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
        $spreadsheet = IOFactory::load($tempFilePath); // load the Excel file using PhpSpreadsheet library

        $courses = []; // successfully parsed courses
        $unparsed = []; // unparsed parts of the document (for debugging purposes)

        $daysOfWeek = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

        foreach($spreadsheet->getAllSheets() as $sheet) {
            if ($sheet->getSheetState() !== \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet::SHEETSTATE_VISIBLE) {
                continue; // skip hidden sheets (ex. from previous years)
            }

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
                    // get the column letter
                    $colLetter = Coordinate::stringFromColumnIndex($colIndex);
                    $cellAddress = $colLetter . $row; // construct the cell address, for ex. C5, D10, etc.
                    $cell = $sheet->getCell($cellAddress);

                    // verify if merged cell (activity that takes multiple hours)
                    $mergeRange = $this->getMergeRange($cellAddress, $mergedCells); // returns the range of the merged cells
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

                            // extract location
                            if (!empty($remainder)) {
                                if (preg_match('/(?:sala|room)\s+([^,]+)/ui', $remainder, $locMatch)) { // search for "sala" or "room" followed by the location name
                                    $location = trim($locMatch[1]);
                                    $remainder = str_replace($locMatch[0], '', $remainder);
                                } elseif (preg_match('/^([A-Z][0-9]{1,3}[a-zA-Z]?|SPM[0-9]{3}|P[0-9]+|S[0-9]+|D1|ASPC.*?|30[0-9]CP)$/ui', trim($remainder), $locMatch)) { // if location is at the end of the string without "sala" or "room" before it
                                    $location = trim($locMatch[1]);
                                    $remainder = ''; 
                                } elseif (preg_match('/\s([A-Z][0-9]{1,3}[a-zA-Z]?|SPM[0-9]{3}|P[0-9]+|S[0-9]+|D1|ASPC.*?|30[0-9]CP)$/ui', $remainder, $locMatch)) { // if location is at the end of the string without "sala" or "room" before it, but there is a space before it
                                    $location = trim($locMatch[1]);
                                    $remainder = preg_replace('/' . preg_quote($locMatch[0], '/') . '$/ui', '', $remainder);
                                }
                    
                                // extract staff name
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
                                $unparsed[] = "[Sheet: $sheetName, Day: $currentDay, Time: $currentTime] Unknown format: " . $text;
                            }
                    }
                }
            }
        }

        unlink($tempFilePath);

        if (count($courses) === 0) {
            throw new Exception("No activities extracted from the file. Please check if the file is in the correct format and try again.");
        }

        return [
            'status' => 'OK',
            'extracted_count' => count($courses),
            'unparsed_count' => count($unparsed),
            'courses' => array_values($courses),
            'debug_unparsed' => array_values(array_unique($unparsed))
        ];
    }

    /**
     * Helper method to determine if a cell is part of a merged range and return that range. This is used to calculate the duration of activities that span multiple hours (represented as merged cells in the Excel file).
      * @param string $cellCoordinate - the coordinate of the cell to check, for ex. "C5"
      * @param array $mergedCells - an array of merged cell ranges in the sheet, for ex. ["C5:C7", "D10:D11", etc.]
      * @return string|null - returns the merged range if the cell is part of it, or null if it's not part of any merged range
     */
    private function getMergeRange(string $cellCoordinate, array $mergedCells): ?string {
        foreach($mergedCells as $range) {
            if(Coordinate::coordinateIsInsideRange($range, $cellCoordinate)) {
                return $range;
            }
        }
        return null;
    }

    /**
     * Helper method to calculate the duration of an activity in hours based on the merged cell range it occupies. 
     * It determines how many rows the merged area spans and calculates the duration accordingly (each row represents a 1-hour time slot).
      * @param string $mergeRange - the range of merged cells representing the activity, for ex. "C5:C7"
      * @return int - returns the duration of the activity in hours
     */
    private function calculateDurationInHours(string $mergeRange): int {
        [$topLeft, $bottomRight] = explode(':', $mergeRange);
        $topRow = Coordinate::indexesFromString($topLeft)[1]; // top row of the merged area
        $bottomRow = Coordinate::indexesFromString($bottomRight)[1]; // bottom row of the merged area

        return ($bottomRow - $topRow) + 1;
    }
}