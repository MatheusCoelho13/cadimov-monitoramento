<?php

namespace App\Support\Monitoramento;

use App\Mail\NotificacaoMail;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Notifica mudança de nível de um serviço: e-mail (super admins + DEV_ALERT_EMAILS,
 * mesmos destinatários da status page) e webhook, se configurado em status.alerta_webhook.
 */
class Alertas
{
    private const ROTULO = ['ok' => 'normalizado', 'atencao' => 'ATENÇÃO', 'critico' => 'CRÍTICO'];

    public function notificar(string $servico, string $nivel, ?string $detalhe): void
    {
        $nome = config("monitoramento.servicos.{$servico}", $servico);
        $titulo = config('app.name').": {$nome} ".self::ROTULO[$nivel];
        $linhas = array_values(array_filter([
            $nivel === 'ok' ? 'O serviço voltou ao normal.' : "Nível: **{$nivel}**",
            $detalhe,
        ]));
        $mail = new NotificacaoMail($titulo, $nome, $linhas);

        foreach ($this->destinatarios() as $email) {
            try {
                // send (não queue): a fila pode ser justamente o que caiu.
                Mail::to($email)->send($mail);
            } catch (Throwable $e) {
                report($e);
            }
        }

        $this->webhook($titulo.($detalhe ? "\n{$detalhe}" : ''));
    }

    private function webhook(string $mensagem): void
    {
        if (! $url = config('status.alerta_webhook')) {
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
        $dev = array_filter(array_map('trim', explode(',', (string) config('status.alerta_dev'))), fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL));

        try {
            $admins = User::query()->where('ativo', true)->whereNotNull('email')
                ->whereHas('roles', fn ($q) => $q->whereIn('nome', [Role::SUPER_ADMIN, Role::DIRETOR_GERAL]))
                ->pluck('email')->all();
        } catch (Throwable) {
            $admins = []; // banco fora: sobram os e-mails de dev do .env
        }

        return array_values(array_unique(array_map('strtolower', [...$admins, ...$dev])));
    }
}
