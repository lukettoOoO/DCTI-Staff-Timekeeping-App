<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Data;

use OCP\Http\Client\IClientService;
use Exception;
use OCP\ITempManager;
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
            throw new Exception("Downloaded file is not a .xlsx file! Downloaded file type is '$mimeType' with size '$fileSize'. Preview: " . htmlspecialchars($preview));
        }

        // extracting name of the courses and name of the staff
        $courses = [];
        $unparsed = [];
        $zip = new ZipArchive();
        // opening .xlsx as zip file
        if($zip->open($tempFilePath) === true) {
            // searching for sharedStrings.xml file (this is the file that contains all the text)
            $sharedStringsXml = $zip->getFromName('xl/sharedStrings.xml');
            if($sharedStringsXml !== false) {
                $xml = simplexml_load_string($sharedStringsXml);
                if($xml !== false) {
                    foreach ($xml->children() as $si) { // iterating through each xml node
                        $text = "";
                        if(isset($si->t)) { // simple text node
                            $text = (string)$si->t;
                        }
                        else if(isset($si->r)) { // rich text node
                            foreach($si->r as $r) {
                                if(isset($r->t)) {
                                    $text .= (string)$r->t;
                                }
                            }
                        }
                        // using regex
                        $text = trim(preg_replace('/\s+/', ' ', $text)); // eliminating whitespace

                        // check if extracted text contains (c), (s), (l), (p), (curs...), (seminar)
                        if (preg_match('/^(.*?)\s*\(\s*(c|s|l|p|curs[^)]*|seminar)\s*\)(.*)$/ui', $text, $matches)) {
                            $courseName = trim($matches[1]);
                            $activityType = trim($matches[2]);
                            $remainder = trim($matches[3]); // everything that's after (c) or (s)
                            
                            // map seminar to s
                            if (strtolower($activityType) === 'seminar') {
                                $activityType = 's';
                            }

                            // cleaning the remainder
                            $remainder = ltrim($remainder, ' ,-');
                            $staffName = 'Unknown';
                            $location = 'Unknown';
                            
                            if (!empty($remainder)) {
                                // extract location with "sala " or "room "
                                if (preg_match('/(?:sala|room)\s+([^,]+)/ui', $remainder, $locMatch)) {
                                    $location = trim($locMatch[1]);
                                    $remainder = str_replace($locMatch[0], '', $remainder);
                                } 
                                // alternatively, check if the whole remainder or end of it is a known short room code (e.g. B021, P14, ASPC)
                                elseif (preg_match('/^([A-Z][0-9]{1,3}[a-zA-Z]?|SPM[0-9]{3}|P[0-9]+|S[0-9]+|D1|ASPC.*?|30[0-9]CP)$/ui', trim($remainder), $locMatch)) {
                                    $location = trim($locMatch[1]);
                                    $remainder = ''; // No staff, just room
                                }
                                elseif (preg_match('/\s([A-Z][0-9]{1,3}[a-zA-Z]?|SPM[0-9]{3}|P[0-9]+|S[0-9]+|D1|ASPC.*?|30[0-9]CP)$/ui', $remainder, $locMatch)) {
                                    $location = trim($locMatch[1]);
                                    // remove the location part from the end
                                    $remainder = preg_replace('/' . preg_quote($locMatch[0], '/') . '$/ui', '', $remainder);
                                }

                                // extract staff name splitting by common schedule words or comma/dash
                                $parts = preg_split('/(sapt|week|luni|marti|miercuri|joi|vineri|monday|tuesday|wednesday|thursday|friday)/i', $remainder);
                                $potentialStaff = trim($parts[0]);
                                $potentialStaff = rtrim($potentialStaff, ' ,-');
                                
                                // alternatively, if there are commas in the remaining part before "sala", etc...
                                // we can explode by comma and take the first part
                                $subParts = explode(',', $potentialStaff);
                                if (!empty($subParts[0])) {
                                    $potentialStaff = trim($subParts[0]);
                                }

                                if (strlen($potentialStaff) > 2) {
                                    $staffName = $potentialStaff;
                                }
                            }

                            $key = md5($courseName . $activityType . $staffName . $location);
                            if (!isset($courses[$key]) && !empty($courseName)) {
                                $courses[$key] = [
                                    'activity' => $courseName,
                                    'type' => $activityType,
                                    'staff' => $staffName,
                                    'location' => $location
                                ];
                            }
                        } else {
                            if(strlen($text) > 15 && !preg_match('/^[A-Z0-9\-\s]+$/', $text) && !str_contains(strtolower($text), 'sala')) {
                                $unparsed[] = "Unknown format: " . $text;
                            }
                        }
                    }
                }
            }
            $zip->close();
        } else {
            throw new Exception("Could not open Excel file!");
        }

        // unlink($tempFilePath);

        $extractedData = [
            'status' => 'OK',
            'extracted_count' => count($courses),
            'unparsed_count' => count($unparsed),
            'courses' => array_values($courses),
            'debug_unparsed' => array_values(array_unique($unparsed))
        ];
        
        return $extractedData;
    }
}