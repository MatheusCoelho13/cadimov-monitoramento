<?php

namespace App\Support\Monitoramento;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Sondas reais por serviço. Cada uma devolve
 * ['status' => ok|atencao|critico, 'latencia_ms' => float|null, 'metricas' => array].
 * Falha (exceção) = crítico; lentidão ou saturação = atenção. Sonda não aplicável
 * (ex.: fila que não é Redis) devolve null e fica fora do painel.
 */
class Sondas
{
    public const OK = 'ok';

    public const ATENCAO = 'atencao';

    public const CRITICO = 'critico';

    /** @return array<string, array{status: string, latencia_ms: ?float, metricas: array<string, int|float>}|null> */
    public function executar(): array
    {
        $sondas = [];

        foreach (array_keys(config('monitoramento.servicos')) as $servico) {
            $sondas[$servico] = $this->medir(fn () => $this->{'sonda'.ucfirst($servico)}());
        }

        return array_filter($sondas);
    }

    /**
     * @param  callable(): ?array<string, int|float>  $sonda  devolve métricas, ou lança se falhou
     */
    private function medir(callable $sonda): ?array
    {
        $inicio = hrtime(true);

        try {
            $metricas = $sonda();
        } catch (Throwable $e) {
            report($e);

            return ['status' => self::CRITICO, 'latencia_ms' => null, 'metricas' => []];
        }

        if ($metricas === null) {
            return null;
        }

        $ms = round((hrtime(true) - $inicio) / 1e6, 1);
        $status = match (true) {
            $ms >= config('monitoramento.critico_ms') => self::CRITICO,
            $ms >= config('monitoramento.atencao_ms') || ($metricas['_atencao'] ?? false) => self::ATENCAO,
            default => self::OK,
        };
        unset($metricas['_atencao']);

        return ['status' => $status, 'latencia_ms' => $ms, 'metricas' => $metricas];
    }

    protected function sondaApi(): array
    {
        $resposta = Http::timeout(5)->get(rtrim(config('monitoramento.api_url') ?: config('app.url'), '/').'/up')->throw();

        return ['http_status' => $resposta->status()];
    }

    protected function sondaMariadb(): array
    {
        DB::select('SELECT 1');

        $status = collect(DB::select("SHOW GLOBAL STATUS WHERE Variable_name IN ('Threads_connected', 'Slow_queries')"))
            ->pluck('Value', 'Variable_name');
        $max = (int) (DB::selectOne("SHOW VARIABLES LIKE 'max_connections'")->Value ?? 0);
        $conexoes = (int) ($status['Threads_connected'] ?? 0);

        return [
            'conexoes' => $conexoes,
            'conexoes_max' => $max,
            'consultas_lentas' => (int) ($status['Slow_queries'] ?? 0),
            '_atencao' => $max > 0 && $conexoes / $max * 100 >= config('monitoramento.db_conexoes_atencao_pct'),
        ];
    }

    protected function sondaRedis(): array
    {
        $conexao = Redis::connection();
        $conexao->ping();
        $info = $conexao->info();
        $info = array_merge($info, ...array_values(array_filter($info, 'is_array'))); // predis agrupa por seção

        return [
            'memoria_bytes' => (int) ($info['used_memory'] ?? 0),
            'clientes' => (int) ($info['connected_clients'] ?? 0),
        ];
    }

    protected function sondaFila(): ?array
    {
        if (config('queue.default') !== 'redis') {
            return null;
        }

        $falhos = (int) DB::table('failed_jobs')->where('failed_at', '>=', now()->subHour())->count();
        $pendentes = (int) Queue::size();

        return [
            'fila_pendente' => $pendentes,
            'jobs_falhos_1h' => $falhos,
            '_atencao' => $falhos >= config('monitoramento.jobs_falhos_atencao')
                || $pendentes >= config('monitoramento.fila_pendente_atencao'),
        ];
    }

    protected function sondaMinio(): array
    {
        $disco = Storage::disk(config('filesystems.default'));
        $caminho = '_health/'.Str::random(8).'.txt';
        $disco->put($caminho, 'ok');
        $disco->delete($caminho);

        return [];
    }

    protected function sondaDns(): array
    {
        $host = config('monitoramento.dns_host') ?: parse_url((string) config('app.url'), PHP_URL_HOST);

        // dns_get_record só pergunta aos servidores DNS: `localhost` e entradas do /etc/hosts não existem lá,
        // então cai pro resolvedor do sistema antes de dar o DNS como fora.
        if (! $host || (empty(dns_get_record($host, DNS_A | DNS_AAAA)) && ! gethostbynamel($host))) {
            throw new RuntimeException("DNS não resolveu {$host}");
        }

        return [];
    }

    protected function sondaSmtp(): ?array
    {
        if (config('mail.default') !== 'smtp') {
            return null;
        }

        $smtp = config('mail.mailers.smtp');
        $conexao = $this->conectar($smtp['host'], (int) $smtp['port']);
        $banner = $conexao->ler();

        if (! str_starts_with($banner, '220')) {
            $conexao->fechar();
            throw new RuntimeException("Banner SMTP inesperado: {$banner}");
        }

        $conexao->enviar("EHLO monitoramento\r\n");
        $ehlo = $conexao->ler();
        $conexao->enviar("QUIT\r\n");
        $conexao->fechar();

        if (! str_starts_with($ehlo, '250')) {
            throw new RuntimeException("EHLO recusado: {$ehlo}");
        }

        return [];
    }

    private function conectar(string $host, int $porta): object
    {
        $socket = @stream_socket_client("tcp://{$host}:{$porta}", $codigo, $erro, 3);

        if (! $socket) {
            throw new RuntimeException("Sem conexão com {$host}:{$porta} ({$erro})");
        }
        stream_set_timeout($socket, 3);

        return new class($socket)
        {
            public function __construct(private $socket) {}

            public function ler(): string
            {
                return trim((string) fgets($this->socket, 512));
            }

            public function enviar(string $dados): void
            {
                fwrite($this->socket, $dados);
            }

            public function fechar(): void
            {
                fclose($this->socket);
            }
        };
    }
}
