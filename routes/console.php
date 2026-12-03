<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('payments:expire')
    ->everyMinute()
    ->withoutOverlapping();
    
Schedule::command('summary:send')
    ->everyTenSeconds()
    ->timezone('Asia/Phnom_Penh');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
