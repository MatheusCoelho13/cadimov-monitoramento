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
    private const CONTAINERS = [
        'cadimov_mariadb' => 'MariaDB',
        'cadimov_redis' => 'Redis',
        'cadimov_minio' => 'MinIO',
    ];

    /** @return list<array{container: string, nome: string, cpu_pct: float, mem_pct: float, mem_uso: string}> */
    public function containers(): array
    {
        $alvos = implode(' ', array_map('escapeshellarg', array_keys(self::CONTAINERS)));
        $saida = @shell_exec("docker stats --no-stream --format '{{.Name}}|{{.CPUPerc}}|{{.MemPerc}}|{{.MemUsage}}' {$alvos} 2>/dev/null");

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
            $linhas[] = [
                'container' => $nome,
                'nome' => self::CONTAINERS[$nome] ?? $nome,
                'cpu_pct' => (float) rtrim($cpu, '%'),
                'mem_pct' => (float) rtrim($mem, '%'),
                'mem_uso' => trim($uso),
            ];
        }

        return $linhas;
    }

    /**
     * Processos do host cuja cwd está dentro do backend ou do frontend do
     * cadimov (serve, horizon, reverb, vite, workers...) — nunca mistura com
     * outro projeto que esteja rodando na mesma máquina.
     *
     * @return list<array{pid: int, comando: string, cpu_pct: float, mem_pct: float}>
     */
    public function processos(int $limite = 12): array
    {
        $raizes = array_filter([realpath(base_path()), realpath(base_path('../frontend'))]);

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
