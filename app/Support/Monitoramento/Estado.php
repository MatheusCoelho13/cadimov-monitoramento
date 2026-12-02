<?php

namespace App\Support\Monitoramento;

use App\Models\MonitoramentoAmostra;
use App\Models\MonitoramentoIncidente;
use Illuminate\Support\Collection;

/**
 * Última amostra de cada serviço monitorado — usada pelo painel e pela exportação Prometheus.
 */
class Estado
{
    public const PIOR = ['ok' => 0, 'atencao' => 1, 'critico' => 2];

    /**
     * Estado atual pro painel (API e página web): serviços, situação geral e incidentes abertos.
     *
     * @return array{situacao: string, servicos: Collection<int, array<string, mixed>>, incidentes_abertos: Collection<int, MonitoramentoIncidente>}
     */
    public static function resumo(): array
    {
        $ultimos = self::ultimos();

        $servicos = $ultimos->map(fn (MonitoramentoAmostra $a) => [
            'servico' => $a->servico,
            'nome' => config("monitoramento.servicos.{$a->servico}"),
            'status' => $a->status,
            'latencia_ms' => $a->latencia_ms,
            'metricas' => $a->metricas ?? [],
            'coletado_em' => $a->created_at->toISOString(),
        ])->values();

        // Sem coleta há mais de 3 min = o scheduler parou; não mostra verde falso.
        $desatualizado = $servicos->isEmpty() || $ultimos->max('created_at')->lt(now()->subMinutes(3));

        return [
            'situacao' => $desatualizado ? 'desconhecido' : $servicos->pluck('status')->sortByDesc(fn ($s) => self::PIOR[$s])->first(),
            'servicos' => $servicos,
            'incidentes_abertos' => MonitoramentoIncidente::whereNull('resolvido_em')->orderByDesc('aberto_em')->get(),
        ];
    }

    /**
     * Latência de todos os serviços na janela, reduzida a ~120 pontos cada.
     *
     * @return array<string, array<int, array{em: string, latencia_ms: float|null, status: string}>>
     */
    public static function series(int $horas): array
    {
        $porServico = MonitoramentoAmostra::where('created_at', '>=', now()->subHours($horas))
            ->orderBy('created_at')->get()->groupBy('servico');

        return collect(array_keys(config('monitoramento.servicos')))
            ->mapWithKeys(fn ($servico) => [$servico => self::agrupar($porServico->get($servico, collect()), $horas)])
            ->all();
    }

    /**
     * @param  Collection<int, MonitoramentoAmostra>  $amostras
     * @return array<int, array{em: string, latencia_ms: float|null, status: string}>
     */
    public static function agrupar(Collection $amostras, int $horas): array
    {
        $balde = max(1, (int) ceil($horas * 60 / 120)); // minutos por ponto

        return $amostras
            ->groupBy(fn ($a) => intdiv($a->created_at->getTimestamp(), $balde * 60))
            ->map(fn ($grupo) => [
                'em' => $grupo->first()->created_at->toISOString(),
                'latencia_ms' => ($media = $grupo->whereNotNull('latencia_ms')->avg('latencia_ms')) === null ? null : round($media, 1),
                'status' => $grupo->pluck('status')->sortByDesc(fn ($s) => self::PIOR[$s])->first(),
            ])->values()->all();
    }

    /** @return Collection<int, MonitoramentoAmostra> */
    public static function ultimos(): Collection
    {
        $ids = MonitoramentoAmostra::selectRaw('MAX(id) as id')->groupBy('servico')->pluck('id');

        return MonitoramentoAmostra::whereIn('id', $ids)->get()
            ->sortBy(fn ($a) => array_search($a->servico, array_keys(config('monitoramento.servicos'))))->values();
    }
}
