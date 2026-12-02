<?php

use App\Http\Controllers\MonitoramentoController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/monitoramento');

Route::get('/monitoramento', [MonitoramentoController::class, 'painel']);
Route::get('/monitoramento/dados', [MonitoramentoController::class, 'dados']);
Route::get('/monitoramento/recursos', [MonitoramentoController::class, 'recursos']);
Route::get('/monitoramento/estado', [MonitoramentoController::class, 'estado']);
Route::get('/monitoramento/serie/{servico}', [MonitoramentoController::class, 'serie']);

// Lido pelo Prometheus (Bearer token = MONITORAMENTO_METRICS_TOKEN).
Route::get('/api/monitoramento/metrics', [MonitoramentoController::class, 'metrics']);
