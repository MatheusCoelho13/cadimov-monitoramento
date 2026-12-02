<?php

namespace App\Support\Monitoramento;

use Illuminate\Support\Collection;

/**
 * Leitura crua de CPU/memória — pra diagnóstico no painel (`#recursos`), não pra
 * alertar (fica abaixo da coleta por minuto do monitoramento, caro de rodar
 * toda hora e barulhento demais pra virar incidente). Lê de fora do PHP
 * (shell_exec), então falha graciosamente onde não há `docker`/`ps`/`/proc`
 * (ex.: Windows) — nesse caso volta lista vazia, nunca derruba a página.
 *
 * ponytail: shell_exec + parse de texto, sem SDK do Docker. Suficiente pra
 * mostrar números num painel; trocar por um client de verdade (bollt/docker-php)
 * só se isso virar algo mais que leitura pontual.
 */
class Recursos
{
    /** Trecho do nome do container no compose (<projeto>-mariadb-1...) → nome no painel. */
    private const CONTAINERS = [
        'mariadb' => 'MariaDB',
        'redis' => 'Redis',
        'minio' => 'MinIO',
    ];

    /** @return list<array{container: string, nome: string, cpu_pct: float, mem_pct: float, mem_uso: string}> */
    public function containers(): array
    {
        $saida = @shell_exec("docker stats --no-stream --format '{{.Name}}|{{.CPUPerc}}|{{.MemPerc}}|{{.MemUsage}}' 2>/dev/null");

        if (! $saida) {
            return [];
        }

        $linhas = [];
        foreach (explode("\n", trim($saida)) as $linha) {
            $campos = explode('|', $linha);
            if (count($campos) < 4) {
                continue;
            }
            [$nome, $cpu, $mem, $uso] = $campos;
            $servico = collect(self::CONTAINERS)->first(fn ($rotulo, $trecho) => str_contains($nome, "-{$trecho}-") || $nome === $trecho);
            if ($servico === null) {
                continue; // só os serviços do monitoramento, não qualquer container da máquina
            }
            $linhas[] = [
                'container' => $nome,
                'nome' => $servico,
                'cpu_pct' => (float) rtrim($cpu, '%'),
                'mem_pct' => (float) rtrim($mem, '%'),
                'mem_uso' => trim($uso),
            ];
        }

        return $linhas;
    }

    /**
     * Processos cuja cwd está dentro deste projeto (servidor, scheduler,
     * worker...) — nunca mistura com outro projeto que esteja rodando na mesma máquina.
     *
     * @return list<array{pid: int, comando: string, cpu_pct: float, mem_pct: float}>
     */
    public function processos(int $limite = 12): array
    {
        $raizes = array_filter([realpath(base_path())]);

        if ($raizes === []) {
            return [];
        }

        // COLUMNS largo: sem isso o `ps` corta a coluna args (perde o fim do comando).
        $saida = @shell_exec('COLUMNS=1000 ps -eo pid,pcpu,pmem,args --sort=-pcpu 2>/dev/null');

        if (! $saida) {
            return [];
        }

        $linhas = (new Collection(explode("\n", trim($saida))))->skip(1); // descarta o cabeçalho

        $processos = $linhas
            ->map(function (string $linha) {
                if (! preg_match('/^\s*(\d+)\s+([\d.]+)\s+([\d.]+)\s+(.+)$/', $linha, $m)) {
                    return null;
                }

                return ['pid' => (int) $m[1], 'cpu_pct' => (float) $m[2], 'mem_pct' => (float) $m[3], 'comando' => trim($m[4])];
            })
            ->filter()
            ->filter(function (array $p) use ($raizes) {
                $cwd = @readlink("/proc/{$p['pid']}/cwd");

                return $cwd && collect($raizes)->contains(fn ($raiz) => str_starts_with($cwd, $raiz));
            })
            ->values();

        return $processos->take($limite)->all();
    }
}
