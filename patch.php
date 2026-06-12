<?php
$content = file_get_contents('lib/Data/TimetableDataService.php');

$content = str_replace("if(\$currentTime === 'Unknown' || empty(\$timeStringRaw)) {", "if(\$currentTime === 'Unknown') {", $content);

file_put_contents('lib/Data/TimetableDataService.php', $content);
