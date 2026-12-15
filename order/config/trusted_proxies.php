<?php

return [
    /*
    | Comma-separated proxy IPs/CIDRs, or "*" to trust all (local/testing only by default).
    | Behind Docker gateway nginx, set e.g. TRUSTED_PROXIES=172.16.0.0/12,10.0.0.0/8,127.0.0.1
    */
    'at' => env('TRUSTED_PROXIES', ''),
];
