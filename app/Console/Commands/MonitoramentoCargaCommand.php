<?php

namespace App\Console\Commands;

use App\Jobs\CargaDeTesteJob;
use App\Mail\AlertaMail;
use App\Support\Monitoramento\Estado;
use Illuminate\Console\Command;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use PDO;
use Throwable;

/**
 * Kit de teste de carga: provoca cenários reais pra conferir o painel mudando de
 * nível, o incidente abrindo e o e-mail chegando no Mailpit. SÓ roda em ambiente
 * local, e cada cenário tem um teto de intensidade.
 */
class MonitoramentoCargaCommand extends Command
{
    protected $signature = 'monitoramento:carga
        {cenario? : flood | mail | db-load | dataset | storage | redis-load | fila | fila-falha | sockets | limpar | status}
        {a? : 1º argumento do cenário}
        {b? : 2º argumento do cenário}';

    protected $description = 'Teste de carga contra a infra local, pra validar o monitoramento.';

    private const AJUDA = [
        'flood [requisicoes=2000] [concorrencia=50]' => 'flood HTTP em GET /up',
        'mail [quantidade=200]' => 'e-mails em massa pro SMTP local (veja no Mailpit)',
        'db-load [conexoes=40] [segundos=20]' => 'conexões presas no MariaDB',
        'dataset [linhas=200000]' => 'tabela isolada com N linhas + consulta sem índice',
        'storage [total_mb=500] [arquivo_mb=10]' => 'enche o MinIO de arquivos de teste',
        'redis-load [chaves=20000] [tamanho_kb=10]' => 'enche o Redis de chaves de teste',
        'fila [jobs=500] [segundos_cada=2]' => 'empilha jobs na fila, sem falhar',
        'fila-falha [jobs=50]' => 'empilha jobs que falham de propósito',
        'sockets [conexoes=300] [segundos=20]' => 'mantém sockets TCP abertos na API',
        'limpar' => 'desfaz tudo (tabela, arquivos, chaves, jobs falhos)',
        'status' => 'mostra o estado atual de cada serviço',
    ];

    public function handle(): int
    {
        if (! app()->environment('local')) {
            $this->error('Recuso: este kit só roda com APP_ENV=local.');

            return self::FAILURE;
        }

        $a = $this->argument('a');
        $b = $this->argument('b');

        match ($this->argument('cenario')) {
            'flood' => $this->flood($this->limite($a, 2000, 20000), $this->limite($b, 50, 200)),
            'mail' => $this->mail($this->limite($a, 200, 5000)),
            'db-load' => $this->dbLoad($this->limite($a, 40, 100), $this->limite($b, 20, 120)),
            'dataset' => $this->dataset($this->limite($a, 200000, 1000000)),
            'storage' => $this->storage($this->limite($a, 500, 5000), $this->limite($b, 10, 100)),
            'redis-load' => $this->redisLoad($this->limite($a, 20000, 200000), $this->limite($b, 10, 512)),
            'fila' => $this->fila($this->limite($a, 500, 5000), $this->limite($b, 2, 30), false),
            'fila-falha' => $this->fila($this->limite($a, 50, 500), 0, true),
            'sockets' => $this->sockets($this->limite($a, 300, 2000), $this->limite($b, 20, 120)),
            'limpar' => $this->limpar(),
            'status' => $this->status(),
            default => $this->ajuda(),
        };

        return self::SUCCESS;
    }

    /** Argumento numérico com default e teto. */
    private function limite(?string $valor, int $padrao, int $teto): int
    {
        return max(1, min($valor === null || $valor === '' ? $padrao : (int) $valor, $teto));
    }

    private function ajuda(): void
    {
        $this->line('Uso: php artisan monitoramento:carga <cenario> [a] [b]');
        $this->newLine();

        foreach (self::AJUDA as $uso => $descricao) {
            $this->line(sprintf('  %-45s %s', $uso, $descricao));
        }
    }

    private function flood(int $requisicoes, int $concorrencia): void
    {
        $url = rtrim(config('monitoramento.api_url') ?: config('app.url'), '/').'/up';
        $this->info("Flood HTTP: {$requisicoes} requisições, concorrência {$concorrencia}, contra {$url}");

        $falhas = 0;
        $inicio = hrtime(true);

        foreach (array_chunk(range(1, $requisicoes), $concorrencia) as $lote) {
            $respostas = Http::pool(fn (Pool $pool) => array_map(fn () => $pool->timeout(10)->get($url), $lote));

            foreach ($respostas as $resposta) {
                if (! $resposta instanceof Response || $resposta->failed()) {
                    $falhas++;
                }
            }
        }

        $segundos = (hrtime(true) - $inicio) / 1e9;
        $this->line("Complete requests:   {$requisicoes}");
        $this->line("Failed requests:     {$falhas}");
        $this->line(sprintf('Requests per second:  %.2f', $requisicoes / $segundos));
        $this->line(sprintf('Time per request:     %.3f [ms] (mean)', $segundos * 1000 / $requisicoes * $concorrencia));
    }

    private function mail(int $quantidade): void
    {
        $this->info("Disparando {$quantidade} e-mails de teste pro SMTP local (caixa de entrada: Mailpit).");

        for ($i = 1; $i <= $quantidade; $i++) {
            try {
                Mail::to("loadtest+{$i}@cadimov.local")->send(new AlertaMail("Teste de carga #{$i}", ['Gerado por monitoramento:carga mail']));
            } catch (Throwable $e) {
                $this->error("falhou em {$i}: {$e->getMessage()}");

                return;
            }
        }

        $this->line("Enviados: {$quantidade}");
    }

    private function dbLoad(int $conexoes, int $segundos): void
    {
        $this->info("Abrindo {$conexoes} conexões presas por {$segundos}s no MariaDB. Alerta: conexões acima de 80% de max_connections.");
        $cfg = config('database.connections.'.config('database.default'));
        $dsn = "mysql:host={$cfg['host']};port={$cfg['port']};dbname={$cfg['database']}";
        $abertas = [];

        for ($i = 0; $i < $conexoes; $i++) {
            try {
                $abertas[] = $pdo = new PDO($dsn, $cfg['username'], $cfg['password']);
                $pdo->query('SELECT 1');
            } catch (Throwable $e) {
                $this->warn('parou em '.count($abertas)." conexões: {$e->getMessage()}");
                break;
            }
        }

        $this->line(count($abertas).' conexões abertas.');
        sleep($segundos);
        $abertas = [];
        $this->line('Pronto.');
    }

    private function dataset(int $linhas): void
    {
        DB::statement('CREATE TABLE IF NOT EXISTS _loadtest_dataset (id BIGINT AUTO_INCREMENT PRIMARY KEY, payload TEXT, criado_em DATETIME)');
        $this->info("Inserindo {$linhas} linhas sintéticas em _loadtest_dataset (tabela isolada).");

        $maximo = $linhas + 10;
        DB::statement("SET STATEMENT max_recursive_iterations = {$maximo} FOR
            INSERT INTO _loadtest_dataset (payload, criado_em)
            WITH RECURSIVE seq AS (SELECT 1 AS n UNION ALL SELECT n + 1 FROM seq WHERE n < {$linhas})
            SELECT REPEAT('x', 200), NOW() FROM seq");

        $this->line('Linhas na tabela: '.DB::table('_loadtest_dataset')->count());

        $inicio = hrtime(true);
        DB::table('_loadtest_dataset')->where('payload', 'like', '%xx%')->count();
        $this->line(sprintf('Consulta sem índice (de propósito): %.3f s', (hrtime(true) - $inicio) / 1e9));
    }

    private function storage(int $totalMb, int $arquivoMb): void
    {
        $quantidade = (int) ceil($totalMb / $arquivoMb);
        $this->info("Subindo {$quantidade} arquivo(s) de {$arquivoMb}MB (~{$totalMb}MB) em _loadtest/ no MinIO.");
        $disco = Storage::disk('s3');

        for ($i = 1; $i <= $quantidade; $i++) {
            $disco->put("_loadtest/arquivo-{$i}.bin", random_bytes($arquivoMb * 1024 * 1024));
        }

        $this->line(count($disco->files('_loadtest')).' objeto(s) em _loadtest/.');
    }

    private function redisLoad(int $chaves, int $tamanhoKb): void
    {
        $this->info("Escrevendo {$chaves} chaves de {$tamanhoKb}KB em _loadtest:redis:*. Alerta: memória acima de 85%.");
        $valor = str_repeat('x', $tamanhoKb * 1024);

        Redis::pipeline(function ($pipe) use ($chaves, $valor) {
            for ($i = 1; $i <= $chaves; $i++) {
                $pipe->set("_loadtest:redis:{$i}", $valor);
            }
        });

        $this->line("Chaves escritas: {$chaves}");
    }

    private function fila(int $jobs, int $segundos, bool $falhar): void
    {
        $this->info($falhar
            ? "Empilhando {$jobs} job(s) que falham de propósito. Alerta: jobs falhos acima de 10."
            : "Empilhando {$jobs} job(s) de {$segundos}s. Alerta: fila pendente acima de 1000.");

        for ($i = 1; $i <= $jobs; $i++) {
            CargaDeTesteJob::dispatch($segundos, $falhar);
        }

        $this->line($falhar
            ? "Despachados: {$jobs}. Têm 1 tentativa e caem em failed_jobs."
            : 'Na fila agora: '.Queue::size());
    }

    private function sockets(int $conexoes, int $segundos): void
    {
        $partes = parse_url(config('monitoramento.api_url') ?: config('app.url'));
        $host = $partes['host'] ?? '127.0.0.1';
        $porta = $partes['port'] ?? 80;
        $this->info("Abrindo {$conexoes} sockets TCP presos por {$segundos}s em {$host}:{$porta}.");
        $abertos = [];

        for ($i = 0; $i < $conexoes; $i++) {
            $socket = @stream_socket_client("tcp://{$host}:{$porta}", $codigo, $erro, 2);

            if (! $socket) {
                $this->warn('parou em '.count($abertos)." sockets: {$erro}");
                break;
            }
            $abertos[] = $socket;
        }

        $this->line(count($abertos).' sockets abertos.');
        sleep($segundos);
        array_map('fclose', $abertos);
        $this->line('Pronto.');
    }

    private function limpar(): void
    {
        DB::statement('DROP TABLE IF EXISTS _loadtest_dataset');
        $this->line('Tabela _loadtest_dataset apagada.');

        Storage::disk('s3')->deleteDirectory('_loadtest');
        $this->line('Arquivos _loadtest/ apagados do MinIO.');

        // KEYS devolve a chave já com o prefixo da conexão e DEL prefixa de novo: tira o prefixo antes.
        $prefixo = (string) config('database.redis.options.prefix');
        $chaves = array_map(
            fn ($k) => $prefixo !== '' && str_starts_with($k, $prefixo) ? substr($k, strlen($prefixo)) : $k,
            Redis::keys('_loadtest:redis:*'),
        );
        $this->line('Chaves removidas: '.($chaves ? Redis::del($chaves) : 0));

        $removidos = DB::table('failed_jobs')->where('payload', 'like', '%CargaDeTesteJob%')->delete();
        $this->line("Jobs falhos removidos: {$removidos}");

        $this->info('Pronto. Os incidentes se resolvem sozinhos no próximo ciclo de coleta (até 1 min).');
    }

    private function status(): void
    {
        $ultimos = Estado::ultimos();

        if ($ultimos->isEmpty()) {
            $this->warn('Sem amostras ainda — o scheduler coleta a cada minuto.');

            return;
        }

        foreach ($ultimos as $a) {
            $this->line(sprintf('%-8s %-9s %s', $a->servico, $a->status, $a->latencia_ms === null ? 'sem resposta' : "{$a->latencia_ms} ms"));
        }
    }
}
