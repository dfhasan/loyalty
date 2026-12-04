<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('loyalty:expire-rewards')->dailyAt('00:15')->withoutOverlapping();
