<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Webhooks can go missing; poll whatever has been quiet for a minute.
Schedule::command('pixelforge:sync')->everyMinute()->withoutOverlapping();
