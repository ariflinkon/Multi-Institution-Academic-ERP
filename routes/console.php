<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('academy:messages')->everyMinute()->withoutOverlapping(10);
Schedule::command('academy:night')->dailyAt('02:20')->withoutOverlapping(60);
Schedule::command('academy:backup')->dailyAt('03:25')->withoutOverlapping(120);
