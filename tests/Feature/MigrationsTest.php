<?php

use Illuminate\Support\Facades\DB;

test('index names fit the 64 characters of MySQL and MariaDB', function () {
    $tooLong = collect(DB::select("select name from sqlite_master where type = 'index' and name not like 'sqlite_%'"))
        ->pluck('name')
        ->filter(fn (string $name): bool => strlen($name) > 64)
        ->values()
        ->all();

    expect($tooLong)->toBe([]);
});
