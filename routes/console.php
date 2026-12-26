<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('academy:messages')->everyMinute()->withoutOverlapping(10);
Schedule::command('academy:night')->dailyAt('02:40')->withoutOverlapping(60);
Schedule::command('academy:backup')->dailyAt('03:10')->withoutOverlapping(120);
