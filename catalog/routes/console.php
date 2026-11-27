<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('outbox:prune-published')->daily();
