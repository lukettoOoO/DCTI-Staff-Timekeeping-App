<?php
$log = file_get_contents('/srv/docker-data/volumes/nextcloud_aio_nextcloud/_data/data/nextcloud.log');
$lines = explode("\n", trim($log));
$exceptions = [];
foreach (array_reverse($lines) as $line) {
    if (strpos($line, 'Exception') !== false || strpos($line, 'error') !== false) {
        $exceptions[] = $line;
    }
    if (count($exceptions) >= 20) break;
}
echo implode("\n", $exceptions);
