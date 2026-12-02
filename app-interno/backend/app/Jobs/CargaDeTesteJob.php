<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

/**
 * Job sintético usado só por teste-carga/ataque.sh (comandos `fila` e
 * `fila-falha`) pra encher a fila do Horizon de propósito e testar o
 * alerta de backlog/jobs falhos. Não faz nada de real — não referencia
 * nenhum dado de produção.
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
            throw new RuntimeException('Falha sintética (teste-carga/ataque.sh fila-falha).');
        }
    }
}
