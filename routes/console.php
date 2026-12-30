<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('sop:review-reminders')
    ->dailyAt('07:00')
    ->onOneServer()
    ->withoutOverlapping(30);
