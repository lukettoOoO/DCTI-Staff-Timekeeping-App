<?php
function getCatholicEasterDate(int $year): \DateTime {
    $a = $year % 19;
    $b = (int)($year / 100);
    $c = $year % 100;
    $d = (int)($b / 4);
    $e = $b % 4;
    $f = (int)(($b + 8) / 25);
    $g = (int)(($b - $f + 1) / 3);
    $h = (19 * $a + $b - $d - $g + 15) % 30;
    $i = (int)($c / 4);
    $k = $c % 4;
    $L = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
    $m = (int)(($a + 11 * $h + 22 * $L) / 451);
    
    $month = (int)(($h + $L - 7 * $m + 114) / 31);
    $day = (($h + $L - 7 * $m + 114) % 31) + 1;
    
    return new \DateTime(sprintf('%04d-%02d-%02d', $year, $month, $day));
}

function getOrthodoxEasterDate(int $year): \DateTime {
    $a = $year % 19;
    $b = $year % 4;
    $c = $year % 7;
    $d = (19 * $a + 15) % 30;
    $e = (2 * $b + 4 * $c + 6 * $d + 6) % 7;
    $f = $d + $e;
    
    $month = ($f <= 9) ? 3 : 4;
    $day = ($f <= 9) ? (22 + $f) : ($f - 9);
    
    $julianDate = new \DateTime(sprintf('%04d-%02d-%02d', $year, $month, $day));
    $julianDate->modify('+13 days');
    return $julianDate;
}

echo "Catholic 2024: " . getCatholicEasterDate(2024)->format('Y-m-d') . "\n";
echo "Catholic 2025: " . getCatholicEasterDate(2025)->format('Y-m-d') . "\n";
echo "Catholic 2026: " . getCatholicEasterDate(2026)->format('Y-m-d') . "\n";
echo "\n";
echo "Orthodox 2024: " . getOrthodoxEasterDate(2024)->format('Y-m-d') . "\n";
echo "Orthodox 2025: " . getOrthodoxEasterDate(2025)->format('Y-m-d') . "\n";
echo "Orthodox 2026: " . getOrthodoxEasterDate(2026)->format('Y-m-d') . "\n";
