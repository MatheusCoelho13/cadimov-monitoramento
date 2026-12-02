<?php

namespace App\Console\Commands;

use App\Models\MonitoramentoAmostra;
use App\Models\MonitoramentoIncidente;
use App\Support\Monitoramento\Alertas;
use App\Support\Monitoramento\Sondas;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * A cada minuto mede cada serviço (Sondas), grava a amostra pros gráficos e,
 * quando o nível confirmado muda (ok/atenção/crítico), abre/fecha o incidente
 * e alerta. Piora só vale após `monitoramento.falhas_para_alertar` amostras seguidas
 * no mesmo nível; volta ao normal é imediata. O estado fica em file cache (não
 * no banco): o monitor precisa funcionar justamente quando o MariaDB cai.
 */
class MonitoramentoColetarCommand extends Command
{
    protected $signature = 'monitoramento:coletar';

    protected $description = 'Mede os serviços, grava o histórico e alerta quando o nível muda.';

    public function handle(Sondas $sondas, Alertas $alertas): int
    {
        $cache = Cache::store('file');
        $cache->lock('monitoramento:coletar', 120)->get(function () use ($sondas, $alertas, $cache) {
            foreach ($sondas->executar() as $servico => $resultado) {
                $this->gravar($servico, $resultado);
                $this->avaliar($servico, $resultado, $cache, $alertas);
            }
        });

        return self::SUCCESS;
    }

    private function gravar(string $servico, array $resultado): void
    {
        try {
            MonitoramentoAmostra::create(['servico' => $servico, ...$resultado]);
        } catch (Throwable $e) {
            report($e); // banco fora: perde o minuto no gráfico, mas o alerta sai
        }
    }

    private function avaliar(string $servico, array $resultado, Repository $cache, Alertas $alertas): void
    {
        $chave = "monitoramento:{$servico}";
        $estado = $cache->get($chave, ['nivel' => null, 'candidato' => null, 'seguidas' => 0]);
        $observado = $resultado['status'];

        if ($observado === $estado['nivel']) {
            $estado['candidato'] = null;
            $estado['seguidas'] = 0;
        } else {
            $estado['seguidas'] = $observado === $estado['candidato'] ? $estado['seguidas'] + 1 : 1;
            $estado['candidato'] = $observado;

            $confirmado = $observado === Sondas::OK || $estado['nivel'] === null
                || $estado['seguidas'] >= config('monitoramento.falhas_para_alertar');

            if ($confirmado) {
                $anterior = $estado['nivel'];
                $estado = ['nivel' => $observado, 'candidato' => null, 'seguidas' => 0];

                // Primeira leitura saudável não é evento; primeira leitura ruim é.
                if ($anterior !== null || $observado !== Sondas::OK) {
                    $detalhe = $this->detalhe($resultado);
                    $this->registrarIncidente($servico, $observado, $detalhe);
                    $alertas->notificar($servico, $observado, $detalhe);
                }
            }
        }

        $cache->forever($chave, $estado);
    }

    private function detalhe(array $resultado): ?string
    {
        if ($resultado['latencia_ms'] === null) {
            return 'Sem resposta (falha na sonda).';
        }

        return "Latência {$resultado['latencia_ms']} ms";
    }

    private function registrarIncidente(string $servico, string $nivel, ?string $detalhe): void
    {
        try {
            MonitoramentoIncidente::where('servico', $servico)->whereNull('resolvido_em')->update(['resolvido_em' => now()]);

            if ($nivel !== Sondas::OK) {
                MonitoramentoIncidente::create(['servico' => $servico, 'nivel' => $nivel, 'detalhe' => $detalhe, 'aberto_em' => now()]);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
