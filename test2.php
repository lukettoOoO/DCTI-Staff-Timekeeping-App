<?php
$tests = [
    "CN (l)",
    "CN (l)\nroom B414",
    "CN (l) room B414",
    "CN (l)\r\nroom B414",
    "CN (l)\troom B414",
    "CN (l)\nroom B414\n",
];

foreach ($tests as $text) {
    echo "Testing: " . json_encode($text) . "\n";
    $text = trim($text);
    $text = preg_replace('/\s+/', ' ', $text);
    
    if (preg_match('/^(.*?)\s*\(\s*(c|s|l|p|curs[^)]*|seminar)\s*\)(.*)$/ui', $text, $matches)) {
        echo "  MATCHED!\n";
    } else {
        echo "  NOT MATCHED!\n";
    }
}
