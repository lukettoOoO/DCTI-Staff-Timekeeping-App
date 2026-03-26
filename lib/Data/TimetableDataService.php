<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Data;

use OCP\Http\Client\IClientService;
use Exception;
use OCP\ITempManager;

class TimetableDataService {
    private IClientService $clientService;
    private ITempManager $tempManager;
    public function __construct(IClientService $clientService, ITempManager $tempManager) {
        $this->clientService = $clientService;
        $this->tempManager = $tempManager;
    }

    public function downloadTimetable($url): string {
        $downloadUrl = explode('?', $url)[0] . '?download=1';
        // generate a safe and unique file path managed by Nextcloud internal temp file system
        $tempFilePath = $this->tempManager->getTemporaryFile('.xlsx');

        try {
            // Nextcloud HTTP client
            $client = $this->clientService->newClient();
            // GET request
            $response = $client->get($downloadUrl, [
                'timeout' => 30,
                // so Microsoft doesn't think we're a bot
                'headers' => [
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'
                ]
            ]);
            if($response->getStatusCode() !== 200) {
                throw new Exception("Could not download timetable! HTTP code: " . $response->getStatusCode());
            }

            file_put_contents($tempFilePath, $response->getBody());
            return $tempFilePath;
        } catch(Exception $e) {
            throw new Exception("Error extracting timetable: " . $e->getMessage());
        }
    }

    public function extractTimetableData(string $tempFilePath): array {
        if(!file_exists($tempFilePath)) {
            throw new Exception("Excel file not found on server!");
        }
        // extracting name of the courses and name of the staff
        $extractedData = [
            'status' => 'OK',
            'path' => $tempFilePath,
            'size_bytes' => filesize($tempFilePath)
        ];

        return $extractedData;
    }
}