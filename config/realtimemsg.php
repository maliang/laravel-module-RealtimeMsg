<?php
return [
    'models' => [
        'user' => env('REALTIMEMSG_USER_MODEL', \Modules\Member\Models\Member::class),
    ],
    'fields' => [
        'user' => [
            'name' => 'nickname',
            'display' => 'nickname',
        ],
    ],
    'features' => [],
];
