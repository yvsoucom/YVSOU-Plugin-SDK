<?php
/**
 * SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd.
 * SPDX-License-Identifier: Apache-2.0
 */
return [
    'namespace' => '',
    'registration' => [
        'display_name' => '',
        'description' => '',
        'version' => '1.0.0',
        'operator' => '',
        'deployment_type' => 'remote',
        'requested_scopes' => [],
    ],
    'core' => [
        'core_url' => env('CORE_API_BASE_URL'),
        'identity_file' => env('PLUGIN_IDENTITY_FILE'),
        'core_public_key' => env('PLUGIN_CORE_PUBLIC_KEY'),
    ],
];
