<?php

return [

    // Serviços monitorados (ordem de exibição) e nome legível.
    'servicos' => [
        'api' => 'API Laravel',
        'reverb' => 'WebSocket (Reverb)',
        'mariadb' => 'MariaDB',
        'redis' => 'Redis',
        'horizon' => 'Fila (Horizon)',
        'minio' => 'MinIO (arquivos)',
        'dns' => 'DNS',
        'smtp' => 'SMTP',
        'ponto' => 'Relógio de ponto',
    ],

    // Latência (ms) acima da qual o serviço vira "atenção" / "crítico". Falha total = crítico.
    'atencao_ms' => (int) env('MONITORAMENTO_ATENCAO_MS', 500),
    'critico_ms' => (int) env('MONITORAMENTO_CRITICO_MS', 2000),

    // Conexões do MariaDB (% de max_connections) para "atenção"; jobs falhos na última hora idem.
    'db_conexoes_atencao_pct' => (int) env('MONITORAMENTO_DB_CONEXOES_PCT', 80),
    'jobs_falhos_atencao' => (int) env('MONITORAMENTO_JOBS_FALHOS', 10),

    'api_url' => env('MONITORAMENTO_API_URL'),         // padrão: APP_URL
    'reverb_host' => env('MONITORAMENTO_REVERB_HOST', '127.0.0.1'),
    'dns_host' => env('MONITORAMENTO_DNS_HOST'),        // padrão: host do APP_URL

    // Token Bearer do GET /api/monitoramento/metrics (formato Prometheus). Vazio = endpoint desligado.
    'metrics_token' => env('MONITORAMENTO_METRICS_TOKEN'),

    'retencao_dias' => 30,

];
