<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

if (config('demo.auto_reset')) {
    Schedule::command('migrate:fresh --seed --force')->daily();
}
