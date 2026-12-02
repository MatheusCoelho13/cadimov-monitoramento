<?php

return [

    // Serviços monitorados (ordem de exibição) e nome legível.
    'servicos' => [
        'api' => 'API Laravel',
        'mariadb' => 'MariaDB',
        'redis' => 'Redis',
        'fila' => 'Fila (queue worker)',
        'minio' => 'MinIO (arquivos)',
        'dns' => 'DNS',
        'smtp' => 'SMTP (Mailpit)',
    ],

    // Latência (ms) acima da qual o serviço vira "atenção" / "crítico". Falha total = crítico.
    'atencao_ms' => (int) env('MONITORAMENTO_ATENCAO_MS', 500),
    'critico_ms' => (int) env('MONITORAMENTO_CRITICO_MS', 2000),

    // Conexões do MariaDB (% de max_connections), jobs falhos na última hora e fila pendente: "atenção".
    'db_conexoes_atencao_pct' => (int) env('MONITORAMENTO_DB_CONEXOES_PCT', 80),
    'jobs_falhos_atencao' => (int) env('MONITORAMENTO_JOBS_FALHOS', 10),
    'fila_pendente_atencao' => (int) env('MONITORAMENTO_FILA_PENDENTE', 1000),

    'api_url' => env('MONITORAMENTO_API_URL'),   // padrão: APP_URL
    'dns_host' => env('MONITORAMENTO_DNS_HOST'), // padrão: host do APP_URL

    // Token Bearer do GET /api/monitoramento/metrics (formato Prometheus). Vazio = endpoint desligado.
    'metrics_token' => env('MONITORAMENTO_METRICS_TOKEN'),

    // Falhas seguidas (1 checagem/min) até alertar — evita e-mail por oscilação de 1 minuto.
    'falhas_para_alertar' => (int) env('MONITORAMENTO_FALHAS_PARA_ALERTAR', 2),

    // Quem recebe o e-mail de alerta (CSV) e webhook opcional (Slack, Discord...).
    'alerta_emails' => env('MONITORAMENTO_ALERTA_EMAILS', 'devops@cadimov.local'),
    'alerta_webhook' => env('MONITORAMENTO_ALERTA_WEBHOOK'),

    'retencao_dias' => 30,

];
