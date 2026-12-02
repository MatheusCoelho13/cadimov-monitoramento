<?php

namespace App\Support\Monitoramento;

use App\Models\MonitoramentoAmostra;
use Illuminate\Support\Collection;

/**
 * Última amostra de cada serviço monitorado — usado pelo painel (super_admin),
 * pela exportação Prometheus e pela status page pública (ver HealthController).
 */
class Estado
{
    /** @return Collection<int, MonitoramentoAmostra> */
    public static function ultimos(): Collection
    {
        $ids = MonitoramentoAmostra::selectRaw('MAX(id) as id')->groupBy('servico')->pluck('id');

        return MonitoramentoAmostra::whereIn('id', $ids)->get()
            ->sortBy(fn ($a) => array_search($a->servico, array_keys(config('monitoramento.servicos'))))->values();
    }
}
