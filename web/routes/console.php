<?php

use App\Support\Backups;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// php artisan roadsafe:backup         makes a backup now (marked Auto)
Artisan::command('roadsafe:backup', function () {
    $result = Backups::run('auto', null);
    $result['file']
        ? $this->info("Saved {$result['file']}".($result['missed'] ? '; not reached: '.implode(', ', $result['missed']) : ''))
        : $this->error('No data could be reached, so no backup was made.');
})->purpose('Back up all RoadSafe databases to storage/app/private/backups');

// Runs every night while "php artisan schedule:work" is running on the website laptop.
Schedule::command('roadsafe:backup')->dailyAt(Backups::AUTO_TIME);
