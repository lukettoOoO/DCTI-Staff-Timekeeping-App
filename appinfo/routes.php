<?php
return [
    'routes' => [
        ['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],
        ['name' => 'page#uploadExcel', 'url' => '/upload-excel', 'verb' => 'POST'],
        ['name' => 'page#getActivities', 'url' => '/activities', 'verb' => 'GET'],
        ['name' => 'page#saveActivity', 'url' => '/activities/save', 'verb' => 'POST'],
        ['name' => 'page#deleteActivity', 'url' => '/activities/delete', 'verb' => 'DELETE'],
        ['name' => 'page#saveActivities', 'url' => '/activities/save-bulk', 'verb' => 'POST'],
        ['name' => 'page#deleteAllActivities', 'url' => '/activities/delete-all', 'verb' => 'DELETE'],
        ['name' => 'page#downloadAnnex', 'url' => '/download/annex', 'verb' => 'GET'],
    ]
];
