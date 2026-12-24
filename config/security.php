<?php

return [
    'alert_email' => env('SECURITY_ALERT_EMAIL', 'Dupay009@gmail.com'),

    'blocked_ips' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('BLOCKED_IPS', implode(',', [
            '154.39.242.19',
            '183.171.191.187',
            '45.118.166.224',
            '138.84.153.45',
            '27.130.55.19',
            '27.130.15.98',
            '182.9.193.137',
            '175.140.219.30',
            '27.71.99.121',
            '182.8.97.202',
            '110.137.101.50',
            '165.101.154.146',
            '103.176.183.64',
            '138.252.130.226',
            '180.190.166.228',
            '103.189.119.137',
            '112.200.163.144',
            '143.44.240.159',
            '13.60.173.149',
            '44.195.35.110',
            '20.97.169.6',
            '2.58.56.41',
        ])))
    ))),

    'cloudflare_origin_secret' => (string) env('CLOUDFLARE_ORIGIN_SECRET', ''),

    'blocked_api_user_agents' => [
        'Dupay/',
        'curl/',
        'python-requests',
        'python-urllib',
        'aiohttp',
        'httpx',
        'Go-http-client',
        'PostmanRuntime',
        'Insomnia',
        'wget/',
        'libwww-perl',
        'Scrapy',
        'Mozilla/',
        'Chrome/',
        'Safari/',
        'Firefox/',
        'Edg/',
        'OPR/',
        'HeadlessChrome',
        'PhantomJS',
        'Puppeteer',
        'Playwright',
        'Selenium',
        'axios/',
        'node-fetch',
        'undici',
    ],

    'safehaven_webhook_allowed_ips' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('SAFEHAVEN_WEBHOOK_ALLOWED_IPS', ''))
    ))),
    'safehaven_webhook_allowed_domains' => array_values(array_filter(array_map(
        fn ($d) => strtolower(trim($d)),
        explode(',', (string) env('SAFEHAVEN_WEBHOOK_ALLOWED_DOMAINS', ''))
    ))),
    'strowallet_webhook_allowed_ips' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('STROWALLET_WEBHOOK_ALLOWED_IPS', '209.74.72.48'))
    ))),
];
