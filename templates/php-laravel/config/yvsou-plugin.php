<?php
return [
    'namespace' => '__NAMESPACE__',
    'registration' => [
        'display_name' => '__DISPLAY_NAME__',
        'description' => '__DISPLAY_NAME__ independent plugin',
        'version' => '1.0.0',
        'operator' => 'REPLACE_WITH_OPERATOR',
        'deployment_type' => 'remote',
        'requested_scopes' => ['menus.read', 'actions.execute'],
    ],
    'core' => [
        'core_url' => env('CORE_API_BASE_URL'),
        'identity_file' => env('PLUGIN_IDENTITY_FILE'),
        'core_public_key' => env('PLUGIN_CORE_PUBLIC_KEY'),
    ],
];
