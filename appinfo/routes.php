<?php
return [
    'routes' => [
        ['name' => 'page#index', 'url' => '/', 'verb' => 'GET'], // main page route
        ['name' => 'page#uploadExcel', 'url' => '/upload-excel', 'verb' => 'POST'], // route for uploading Excel file (catches the raw file from the user to send to the parsing service)
        ['name' => 'page#getActivities', 'url' => '/activities', 'verb' => 'GET'], // route for fetching activities data
        ['name' => 'page#saveActivity', 'url' => '/activities/save', 'verb' => 'POST'], // route for saving an activity
        ['name' => 'page#deleteActivity', 'url' => '/activities/delete', 'verb' => 'DELETE'], // route for deleting an activity
        ['name' => 'page#saveActivities', 'url' => '/activities/save-bulk', 'verb' => 'POST'], // route for saving multiple activities
        ['name' => 'page#deleteAllActivities', 'url' => '/activities/delete-all', 'verb' => 'DELETE'], // route for deleting all activities
        ['name' => 'page#downloadAnnex', 'url' => '/download/annex', 'verb' => 'GET'], // route for downloading annex file (triggers document generation logic)
    ]
];
