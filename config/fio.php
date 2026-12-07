<?php

declare(strict_types=1);

return [
    'base_url' => env('FIO_BASE_URL', 'https://fioapi.fio.cz/v1/rest'),
    'token' => env('FIO_TOKEN'), // jen pro fio:check a lokální testy; aplikace předává token přes withToken()
    'timeout' => 30,
    'connect_timeout' => 10,
    'throttle' => [
        'interval' => 30,
        'max_wait' => 35,
    ],
    'initial_days' => 30, // první stažení ovladače bez kurzoru
    'overlap_days' => 3, // překryv při dalším stažení
];
