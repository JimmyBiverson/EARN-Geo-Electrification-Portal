<?php

return [
    'postgis' => env('POSTGIS_ENABLED', false),
    'socket_port' => env('REVERB_PUBLIC_PORT', env('APP_ENV') === 'production' ? 443 : env('REVERB_PORT', 443)),
    'status_email' => env('EARN_STATUS_EMAIL', false),
    'gis_python' => env('GIS_PYTHON', 'python'),
    'google_maps_key' => env('GOOGLE_MAPS_BROWSER_KEY'),
    'network_file' => env('EARN_NETWORK_FILE'),
    'network_sha256' => env('EARN_NETWORK_SHA256'),
    'donor_file' => env('EARN_DONOR_FILE'),
    'donor_sha256' => env('EARN_DONOR_SHA256'),
    'workspaces' => [
        'central-admin' => ['title' => 'Central Institutional Dashboard', 'role' => 'Super Admin', 'description' => 'Intake, validation and the central network geodatabase', 'queue' => 'Intake validation queue'],
        'community' => ['title' => 'Community Report Capture', 'role' => 'Community Power User', 'description' => 'Collect locations and follow up on your submissions', 'queue' => 'My field reports'],
        'memd' => ['title' => 'MEMD Dashboard', 'role' => 'MEMD', 'description' => 'Intake validation and electrification planning', 'queue' => 'Planning and validation queue'],
        'era' => ['title' => 'Energy Regulatory Authority Dashboard', 'role' => 'Regulator', 'description' => 'Validated reports for regulatory review', 'queue' => 'Regulatory review'],
        'uedcl' => ['title' => 'UEDCL Distribution Planning', 'role' => 'Distribution Utility', 'description' => 'Intake validation and distribution planning', 'queue' => 'Distribution planning queue'],
        'uetcl' => ['title' => 'UETCL Dashboard', 'role' => 'Transmission Utility', 'description' => 'Validated field reports for transmission planning', 'queue' => 'Transmission review'],
        'off-grid' => ['title' => 'Off-grid Developer Dashboard', 'role' => 'Off-grid Developer', 'description' => 'Validated field reports for site screening', 'queue' => 'Site screening queue'],
        'district' => ['title' => 'District Focal Person Dashboard', 'role' => 'District Focal Person', 'description' => 'Share review outcomes with the community', 'queue' => 'Reports and feedback'],
    ],

    // Pilot locations are illustrative. Replace this catalogue with an approved geography import.
    'locations' => [
        'gulu-layibi' => ['district' => 'Gulu', 'county' => 'Bardege-Layibi', 'subcounty' => 'Layibi', 'parish' => 'Layibi', 'village' => 'Layibi Central', 'center' => [32.2885, 2.7510]],
        'gulu-laroo' => ['district' => 'Gulu', 'county' => 'Laroo-Pece', 'subcounty' => 'Laroo', 'parish' => 'Laroo', 'village' => 'Laroo Central', 'center' => [32.3082, 2.7863]],
        'kitgum-pager' => ['district' => 'Kitgum', 'county' => 'Kitgum Municipality', 'subcounty' => 'Pager', 'parish' => 'Pager', 'village' => 'Pager Central', 'center' => [32.9021, 3.2818]],
        'lira-adai' => ['district' => 'Lira', 'county' => 'Erute North', 'subcounty' => 'Aromo', 'parish' => 'Aromo', 'village' => 'Aromo Centre', 'center' => [32.8923, 2.4512]],
    ],

    'pilot_extents' => [
        'gulu-layibi' => [32.264, 2.733, 32.301, 2.768],
        'gulu-laroo' => [32.302, 2.772, 32.330, 2.803],
        'kitgum-pager' => [32.884, 3.264, 32.924, 3.300],
        'lira-adai' => [32.875, 2.432, 32.910, 2.473],
    ],

    // These geometries demonstrate the intake checks. They depict no utility assets.
    'pilot_network' => [
        ['id' => 'DEMO-MV-01', 'district' => 'Gulu', 'kind' => 'Distribution', 'coordinates' => [[32.267, 2.744], [32.288, 2.747], [32.306, 2.754], [32.322, 2.765]]],
        ['id' => 'DEMO-PROP-01', 'district' => 'Gulu', 'kind' => 'Proposed', 'coordinates' => [[32.306, 2.754], [32.314, 2.781], [32.321, 2.794]]],
    ],

    'duplicate_radius_metres' => 150,
];
