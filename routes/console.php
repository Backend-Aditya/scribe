<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('scribe:usage-reports')->monthlyOn(1, '02:00')->onOneServer();
Schedule::command('passport:purge')->daily()->onOneServer();
Schedule::command('horizon:snapshot')->everyFiveMinutes()->onOneServer();
