<?php

namespace App\Support\Monitoramento;

use App\Mail\AlertaMail;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Notifica mudança de nível de um serviço: e-mail (monitoramento.alerta_emails) e
 * webhook, se configurado em monitoramento.alerta_webhook.
 */
class Alertas
{
    private const ROTULO = ['ok' => 'normalizado', 'atencao' => 'ATENÇÃO', 'critico' => 'CRÍTICO'];

    public function notificar(string $servico, string $nivel, ?string $detalhe): void
    {
        $nome = config("monitoramento.servicos.{$servico}", $servico);
        $titulo = config('app.name').": {$nome} ".self::ROTULO[$nivel];
        $linhas = array_values(array_filter([
            $nivel === 'ok' ? 'O serviço voltou ao normal.' : "Nível: {$nivel}",
            $detalhe,
        ]));

        foreach ($this->destinatarios() as $email) {
            try {
                // send (não queue): a fila pode ser justamente o que caiu.
                Mail::to($email)->send(new AlertaMail($titulo, $linhas));
            } catch (Throwable $e) {
                report($e);
            }
        }

        $this->webhook($titulo.($detalhe ? "\n{$detalhe}" : ''));
    }

    private function webhook(string $mensagem): void
    {
        if (! $url = config('monitoramento.alerta_webhook')) {
            return;
        }

        try {
            Http::timeout(5)->post($url, ['text' => $mensagem, 'content' => $mensagem])->throw();
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** @return list<string> */
    private function destinatarios(): array
    {
        $emails = array_map('trim', explode(',', (string) config('monitoramento.alerta_emails')));

        return array_values(array_unique(array_map('strtolower', array_filter($emails, fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL)))));
    }
}
