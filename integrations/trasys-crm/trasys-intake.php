<?php

return [
    'token' => env('TRASYS_FVP_INTAKE_TOKEN'),
    'owner' => env('TRASYS_FVP_CRM_OWNER'),
    'source' => env('TRASYS_FVP_CRM_SOURCE'),
    'type' => env('TRASYS_FVP_CRM_TYPE'),
    'pipeline' => env('TRASYS_FVP_CRM_PIPELINE'),
    'stage' => env('TRASYS_FVP_CRM_STAGE'),
    'providers' => [
        'meta' => [
            'token' => env('TRASYS_META_REPORTING_TOKEN'),
            'version' => env('TRASYS_META_API_VERSION'),
            'campaigns' => [
                'fb-autoconsumo-ads' => env('TRASYS_META_FACEBOOK_CAMPAIGN'),
                'ig-tetto-ads' => env('TRASYS_META_INSTAGRAM_CAMPAIGN'),
            ],
        ],
        'linkedin' => [
            'token' => env('TRASYS_LINKEDIN_REPORTING_TOKEN'),
            'version' => env('TRASYS_LINKEDIN_API_VERSION'),
            'currency' => env('TRASYS_LINKEDIN_ACCOUNT_CURRENCY'),
            'campaigns' => ['li-bolletta-ads' => env('TRASYS_LINKEDIN_CAMPAIGN')],
        ],
    ],
    'campaigns' => [
        'li-bolletta' => 'LinkedIn · Bolletta',
        'fb-autoconsumo' => 'Facebook · Autoconsumo',
        'ig-tetto' => 'Instagram · Copertura',
        'li-bolletta-ads' => 'LinkedIn Ads · Bolletta',
        'fb-autoconsumo-ads' => 'Facebook Ads · Autoconsumo',
        'ig-tetto-ads' => 'Instagram Ads · Copertura',
    ],
];
