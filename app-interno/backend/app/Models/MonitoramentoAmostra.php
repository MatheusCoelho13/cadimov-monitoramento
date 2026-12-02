<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

class MonitoramentoAmostra extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    protected $fillable = ['servico', 'status', 'latencia_ms', 'metricas'];

    protected $casts = ['latencia_ms' => 'float', 'metricas' => 'array'];

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(config('monitoramento.retencao_dias')));
    }
}
