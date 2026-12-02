<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

/**
 * Job sintético usado só pelo `monitoramento:carga` (cenários `fila` e `fila-falha`)
 * pra encher a fila de propósito e testar os alertas de backlog e de jobs falhos.
 * Não faz nada de real.
 */
class CargaDeTesteJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public int $segundos = 1,
        public bool $falhar = false,
    ) {}

    public function handle(): void
    {
        sleep($this->segundos);

        if ($this->falhar) {
            throw new RuntimeException('Falha sintética (monitoramento:carga fila-falha).');
        }
    }
}
