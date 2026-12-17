<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('eglise:publier')->everyMinute()->withoutOverlapping(10);
Schedule::command('eglise:sauvegarder')->dailyAt('02:00')->withoutOverlapping();
