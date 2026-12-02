<?php

namespace App\Http\Controllers;

use App\Models\MonitoramentoAmostra;
use App\Models\MonitoramentoIncidente;
use App\Support\Monitoramento\Estado;
use App\Support\Monitoramento\Recursos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Painel de monitoramento (só em ambiente local: não tem login) + exportação
 * Prometheus protegida por token Bearer.
 */
class MonitoramentoController extends Controller
{
    public function painel(): View
    {
        $this->somenteLocal();

        return view('monitoramento', ['servicos' => config('monitoramento.servicos')]);
    }

    /** Tudo que o painel desenha: estado atual, série de latência de cada serviço na janela e incidentes. */
    public function dados(Request $request): JsonResponse
    {
        $this->somenteLocal();

        $horas = min(max((int) $request->query('horas', 6), 1), 168);

        return response()->json([
            ...Estado::resumo(),
            'series' => Estado::series($horas),
            'incidentes' => MonitoramentoIncidente::orderByDesc('aberto_em')->limit(100)->get(),
        ]);
    }

    /** CPU/memória ao vivo: containers do stack (se o docker estiver acessível) e processos do projeto. */
    public function recursos(Recursos $recursos): JsonResponse
    {
        $this->somenteLocal();

        return response()->json(['containers' => $recursos->containers(), 'processos' => $recursos->processos()]);
    }

    /** Estado atual: última amostra de cada serviço + incidentes recentes. */
    public function estado(): JsonResponse
    {
        $this->somenteLocal();

        $ultimos = Estado::ultimos();
        $servicos = $ultimos->map(fn (MonitoramentoAmostra $a) => [
            'servico' => $a->servico,
            'nome' => config("monitoramento.servicos.{$a->servico}"),
            'status' => $a->status,
            'latencia_ms' => $a->latencia_ms,
            'metricas' => $a->metricas ?? [],
            'coletado_em' => $a->created_at->toISOString(),
        ])->values();

        // Sem coleta há mais de 3 min = o scheduler parou; não mostra verde falso.
        $desatualizado = $ultimos->isEmpty() || $ultimos->max('created_at')->lt(now()->subMinutes(3));

        return response()->json([
            'situacao' => $desatualizado ? 'desconhecido' : $servicos->pluck('status')->sortByDesc(fn ($s) => Estado::PIOR[$s])->first(),
            'servicos' => $servicos,
            'incidentes' => MonitoramentoIncidente::orderByDesc('aberto_em')->limit(20)->get(),
        ]);
    }

    /** Série de latência de um serviço (última hora, até 120 pontos). */
    public function serie(string $servico): JsonResponse
    {
        $this->somenteLocal();
        abort_unless(config("monitoramento.servicos.{$servico}"), 404);

        $pontos = MonitoramentoAmostra::where('servico', $servico)
            ->where('created_at', '>=', now()->subHour())
            ->orderBy('created_at')->limit(120)->get()
            ->map(fn ($a) => ['em' => $a->created_at->toISOString(), 'latencia_ms' => $a->latencia_ms, 'status' => $a->status]);

        return response()->json(['servico' => $servico, 'pontos' => $pontos]);
    }

    /**
     * Formato texto do Prometheus. Token Bearer próprio; sem token configurado, a rota
     * nem existe (404).
     */
    public function metrics(Request $request): Response
    {
        $token = (string) config('monitoramento.metrics_token');
        abort_if($token === '', 404);
        abort_unless(hash_equals($token, (string) $request->bearerToken()), 401);

        $linhas = ['# TYPE cadimov_servico_status gauge', '# TYPE cadimov_servico_latencia_ms gauge', '# TYPE cadimov_servico_metrica gauge'];

        foreach (Estado::ultimos() as $a) {
            $linhas[] = sprintf('cadimov_servico_status{servico="%s"} %d', $a->servico, Estado::PIOR[$a->status]);

            if ($a->latencia_ms !== null) {
                $linhas[] = sprintf('cadimov_servico_latencia_ms{servico="%s"} %s', $a->servico, $a->latencia_ms);
            }

            foreach ($a->metricas ?? [] as $nome => $valor) {
                $linhas[] = sprintf('cadimov_servico_metrica{servico="%s",nome="%s"} %s', $a->servico, $nome, $valor);
            }
        }

        return response(implode("\n", $linhas)."\n", 200, ['Content-Type' => 'text/plain; version=0.0.4']);
    }

    private function somenteLocal(): void
    {
        abort_unless(app()->environment('local'), 403, 'Painel só disponível em ambiente local.');
    }
}
