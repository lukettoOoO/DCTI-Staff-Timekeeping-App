<?php
$text = "CN (l)room B414";
if (preg_match('/^(.*?)\s*\(\s*(c|s|l|p|curs[^)]*|seminar)\s*\)(.*)$/ui', $text, $matches)) {
    echo "MATCHED!\n";
    print_r($matches);
} else {
    echo "NOT MATCHED!\n";
}
