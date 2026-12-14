<?php

/*
|--------------------------------------------------------------------------
| Cloudflare edge IP ranges (trusted proxies)
|--------------------------------------------------------------------------
|
| Production (pos.sieuthitrasua.vn) is proxied through Cloudflare, so the
| web server only ever sees Cloudflare edge IPs as REMOTE_ADDR. Laravel is
| told to trust these ranges (see bootstrap/app.php) so that
| $request->ip() resolves to the real client IP from X-Forwarded-For /
| CF-Connecting-IP instead of the Cloudflare edge IP.
|
| Source of truth: https://www.cloudflare.com/ips-v4 and .../ips-v6
| Fetched: 2026-12-13. Re-fetch and compare when Cloudflare rotates ranges
| (they change rarely; a stale list only risks falling back to edge IPs).
|
*/

return [
    'ip_ranges' => [
        '173.245.48.0/20',
        '103.21.244.0/22',
        '103.22.200.0/22',
        '103.31.4.0/22',
        '141.101.64.0/18',
        '108.162.192.0/18',
        '190.93.240.0/20',
        '188.114.96.0/20',
        '197.234.240.0/22',
        '198.41.128.0/17',
        '162.158.0.0/15',
        '104.16.0.0/13',
        '104.24.0.0/14',
        '172.64.0.0/13',
        '131.0.72.0/22',
        '2400:cb00::/32',
        '2606:4700::/32',
        '2803:f800::/32',
        '2405:b500::/32',
        '2405:8100::/32',
        '2a06:98c0::/29',
        '2c0f:f248::/32',
    ],
];
