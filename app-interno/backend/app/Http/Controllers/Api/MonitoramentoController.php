<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MonitoramentoAmostra;
use App\Models\MonitoramentoIncidente;
use App\Support\Monitoramento\Estado;
use App\Support\Monitoramento\Recursos;
use App\Support\ResolvesTenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Painel de monitoramento (só super_admin: a rota exige `usuarios.gerenciar`,
 * que admin_cliente também tem) + exportação Prometheus pro monitor externo.
 */
class MonitoramentoController extends Controller
{
    use ResolvesTenantContext;

    private const SO_SUPER_ADMIN = 'Apenas um super_admin pode ver o monitoramento.';

    private const PIOR = ['ok' => 0, 'atencao' => 1, 'critico' => 2];

    /** Estado atual: última amostra de cada serviço + incidentes abertos. */
    public function index(Request $request): JsonResponse
    {
        $this->ensureSuperAdmin($request, self::SO_SUPER_ADMIN);

        $servicos = Estado::ultimos()->map(fn (MonitoramentoAmostra $a) => [
            'servico' => $a->servico,
            'nome' => config("monitoramento.servicos.{$a->servico}"),
            'status' => $a->status,
            'latencia_ms' => $a->latencia_ms,
            'metricas' => $a->metricas ?? [],
            'coletado_em' => $a->created_at->toISOString(),
        ])->values();

        // Sem coleta há mais de 3 min = o scheduler parou; não mostra verde falso.
        $desatualizado = $servicos->isEmpty() || Estado::ultimos()->max('created_at')->lt(now()->subMinutes(3));

        return response()->json([
            'situacao' => $desatualizado ? 'desconhecido' : $servicos->pluck('status')->sortByDesc(fn ($s) => self::PIOR[$s])->first(),
            'servicos' => $servicos,
            'incidentes_abertos' => MonitoramentoIncidente::whereNull('resolvido_em')->orderByDesc('aberto_em')->get(),
        ]);
    }

    /** Série temporal de um serviço (latência), reduzida a ~120 pontos. */
    public function serie(Request $request, string $servico): JsonResponse
    {
        $this->ensureSuperAdmin($request, self::SO_SUPER_ADMIN);
        abort_unless(config("monitoramento.servicos.{$servico}"), 404);

        $horas = min(max((int) $request->query('horas', 6), 1), 168);
        $balde = max(1, (int) ceil($horas * 60 / 120)); // minutos por ponto

        $pontos = MonitoramentoAmostra::where('servico', $servico)
            ->where('created_at', '>=', now()->subHours($horas))
            ->orderBy('created_at')->get()
            ->groupBy(fn ($a) => intdiv($a->created_at->getTimestamp(), $balde * 60))
            ->map(fn ($grupo) => [
                'em' => $grupo->first()->created_at->toISOString(),
                'latencia_ms' => ($media = $grupo->whereNotNull('latencia_ms')->avg('latencia_ms')) === null ? null : round($media, 1),
                'status' => $grupo->pluck('status')->sortByDesc(fn ($s) => self::PIOR[$s])->first(),
            ])->values();

        return response()->json(['servico' => $servico, 'horas' => $horas, 'pontos' => $pontos]);
    }

    /** CPU/memória ao vivo: containers do stack e processos do host do próprio projeto. */
    public function recursos(Request $request, Recursos $recursos): JsonResponse
    {
        $this->ensureSuperAdmin($request, self::SO_SUPER_ADMIN);

        return response()->json([
            'containers' => $recursos->containers(),
            'processos' => $recursos->processos(),
        ]);
    }

    public function incidentes(Request $request): JsonResponse
    {
        $this->ensureSuperAdmin($request, self::SO_SUPER_ADMIN);

        return response()->json(MonitoramentoIncidente::orderByDesc('aberto_em')->limit(100)->get());
    }

    /**
     * Formato texto do Prometheus. Autenticado por token Bearer próprio (o Prometheus
     * não faz login Sanctum); sem token configurado, a rota nem existe (404).
     */
    public function metrics(Request $request): Response
    {
        $token = (string) config('monitoramento.metrics_token');
        abort_if($token === '', 404);
        abort_unless(hash_equals($token, (string) $request->bearerToken()), 401);

        $linhas = ['# TYPE cadimov_servico_status gauge', '# TYPE cadimov_servico_latencia_ms gauge', '# TYPE cadimov_servico_metrica gauge'];

        foreach (Estado::ultimos() as $a) {
            $linhas[] = sprintf('cadimov_servico_status{servico="%s"} %d', $a->servico, self::PIOR[$a->status]);

            if ($a->latencia_ms !== null) {
                $linhas[] = sprintf('cadimov_servico_latencia_ms{servico="%s"} %s', $a->servico, $a->latencia_ms);
            }

            foreach ($a->metricas ?? [] as $nome => $valor) {
                $linhas[] = sprintf('cadimov_servico_metrica{servico="%s",nome="%s"} %s', $a->servico, $nome, $valor);
            }
        }

        return response(implode("\n", $linhas)."\n", 200, ['Content-Type' => 'text/plain; version=0.0.4']);
    }
}
