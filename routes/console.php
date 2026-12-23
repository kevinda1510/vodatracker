<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

$dispatchEvent = Schedule::command('content:dispatch-sync')
    ->everyMinute()
    ->withoutOverlapping();

if (config('content-sync.on_one_server')) {
    $dispatchEvent->onOneServer();
}

Schedule::command('content:prune-logs')->daily()->withoutOverlapping();
