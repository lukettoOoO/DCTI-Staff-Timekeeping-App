<?php
$text = "CN (l)\nroom B414";
$text = trim($text);
$text = preg_replace('/\s+/', ' ', $text);

if (preg_match('/^(.*?)\s*\(\s*(c|s|l|p|curs[^)]*|seminar)\s*\)(.*)$/ui', $text, $matches)) {
    $courseName = trim($matches[1]);
    $activityType = trim($matches[2]);
    $remainder = trim($matches[3]);
    
    $staffName = 'Unknown';
    $location = 'Unknown';
    $remainder = ltrim($remainder, ' ,-');

    if (!empty($remainder)) {
        if (preg_match('/(?:sala|room)\s+([^,]+)/ui', $remainder, $locMatch)) {
            $location = trim($locMatch[1]);
            $remainder = str_replace($locMatch[0], '', $remainder);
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
    echo "Extracted: Course: '$courseName', Type: '$activityType', Location: '$location', Staff: '$staffName'\n";
} else {
    echo "FAILED REGEX\n";
}
