<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Coleta uma amostra de cada serviço por minuto (precisa do scheduler rodando: schedule:work).
Schedule::command('monitoramento:coletar')->everyMinute()->withoutOverlapping();
Schedule::command('model:prune')->daily();
