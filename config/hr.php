<?php

return [
    'allowed_hosts' => ['192.168.3.150'],
    'work_start' => env('HR_WORK_START', '09:00'),
    'work_end' => env('HR_WORK_END', '18:00'),
    'thursday_end' => env('HR_THURSDAY_END', '14:00'),
    'check_mode' => 'host', // 'host', 'ip', 'domain', 'both' — attendance only when opened via allowed host
];
