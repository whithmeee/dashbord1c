<?php

use App\Services\Automation\AutomationScheduler;
use App\Services\Documents\DocumentUploads;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(static fn () => app(DocumentUploads::class)->recover())
    ->name('recover-document-processing')
    ->everyMinute();

Artisan::command('automation:dispatch', function (AutomationScheduler $scheduler): void {
    $scheduler->dispatchDue();
})->purpose('Queue scheduled automation runs');

Schedule::command('automation:dispatch')->everyMinute();
