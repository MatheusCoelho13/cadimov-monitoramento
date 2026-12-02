# cadimov-monitoramento

Monitoramento do Cadimov em PHP (Laravel): **sondas, histórico, incidentes, e-mail de alerta, painel e teste de carga** são código Laravel. Só o **Prometheus** (guarda o histórico das métricas) e o **Mailpit** (caixa de entrada dos e-mails de alerta) rodam como serviços separados. Tudo sobe em Docker.

```
.
├── app/Support/Monitoramento/   Sondas (api, mariadb, redis, fila, minio, dns, smtp), Estado, Alertas, Recursos
├── app/Console/Commands/        monitoramento:coletar (1/min) e monitoramento:carga (teste de carga)
├── app/Http/Controllers/        MonitoramentoController: painel, dados, recursos e /metrics
├── resources/views/             monitoramento.blade.php (painel: serviços, recursos, incidentes e cores) e e-mail de alerta
├── config/monitoramento.php     serviços, limites de latência, quem recebe alerta
├── tests/Feature/               testes (PHPUnit)
├── docker/prometheus.yml        coleta o /metrics do app
├── docker/mailpit-relay.example.yml   modelo da config do repasse (a real não vai pro Git)
├── docker-compose.yml           app, scheduler, worker, mariadb, redis, minio + mailpit e prometheus
├── docker-compose.email.yml     override opcional: Mailpit repassa o alerta pro e-mail real
├── Makefile                     make subir | carga | derrubar | levantar | teste | parar | zerar
└── docs/GABARITO.md             saída esperada de cada comando do teste de carga
```

## Como executar

Precisa só de **Docker** e **make**.

```bash
git clone https://github.com/MatheusCoelho13/cadimov-monitoramento.git
cd cadimov-monitoramento
make subir
```

A primeira vez demora alguns minutos (baixa as imagens e instala o composer). Depois:

| O que | Endereço |
|---|---|
| **Painel de monitoramento** | http://localhost:8000/monitoramento |
| Alertas por e-mail (Mailpit) | http://localhost:8326 |
| Prometheus (alvos e consultas) | http://localhost:9091 |

O scheduler coleta uma amostra por minuto, então o painel enche em ~1 min. Se alguma porta estiver ocupada: `APP_PORT=8001 MAILPIT_PORT=8326 PROMETHEUS_PORT=9092 make subir`.

### Receber o alerta no e-mail de verdade

Por padrão o alerta cai só no Mailpit (http://localhost:8326). Pra ele também chegar no seu Gmail:

1. No Google, ative a verificação em duas etapas e crie uma **senha de app** em https://myaccount.google.com/apppasswords.
2. Copie e preencha a config do repasse (o arquivo real não vai pro Git):
   ```bash
   cp docker/mailpit-relay.example.yml docker/mailpit-relay.yml   # coloque seu e-mail e a senha de app
   ```
3. Em `.env` (também fora do Git) coloque o endereço que recebe:
   ```
   MONITORAMENTO_EMAIL_REAL=seu-email@gmail.com
   ```
4. `make subir`. O Laravel manda o alerta pro Mailpit e o Mailpit repassa pro Gmail **só** o e-mail desse endereço; os outros ficam só na caixa local.

Sem o passo 2 o `MONITORAMENTO_EMAIL_REAL` ainda recebe o alerta, mas ele fica no Mailpit.

### Quebrar algo e ver o alerta

```bash
make derrubar S=redis     # em ~2 min: painel crítico, incidente aberto, e-mail "Redis CRÍTICO" (Mailpit e, se configurado, Gmail)
make levantar S=redis     # volta ao normal e chega o e-mail "normalizado"
# serviços: mariadb | redis | minio | mailpit | worker
```

### Teste de carga

```bash
make carga                           # lista os cenários
make carga CMD="status"              # estado de cada serviço
make carga CMD="flood 500 20"        # flood HTTP em /up (500 requisições, 20 por vez)
make carga CMD="mail 5"              # e-mails em massa (veja no Mailpit)
make carga CMD="db-load 10 3"        # 10 conexões presas por 3 s no MariaDB
make carga CMD="dataset 2000"        # tabela sintética + consulta sem índice
make carga CMD="storage 20 5"        # arquivos no MinIO
make carga CMD="redis-load 200 5"    # chaves grandes no Redis
make carga CMD="fila 5 1"            # jobs na fila
make carga CMD="fila-falha 3"        # jobs que falham de propósito
make carga CMD="sockets 10 3"        # sockets TCP presos na API
make carga CMD="limpar"              # desfaz tudo
```

Cada cenário tem teto de intensidade e o comando só roda com `APP_ENV=local`. Saída esperada de cada um em [`docs/GABARITO.md`](docs/GABARITO.md).

### Testes automatizados

```bash
make teste        # PHPUnit em SQLite na memória (não toca no banco da demo)
```

### Desligar

```bash
make parar        # para (mantém os dados)
make zerar        # para e apaga os volumes
```

## Como funciona

- **Coleta:** `monitoramento:coletar` roda a cada minuto (scheduler). Cada sonda fala o protocolo do serviço: `GET /up` (HTTP), `SELECT 1` e `SHOW STATUS` (MariaDB), `PING` (Redis), tamanho da fila e jobs falhos, gravar e apagar arquivo (MinIO/S3), resolver nome (DNS) e conversa SMTP (`220`, `EHLO`, `250`, `QUIT`).
- **Nível:** abaixo de 500 ms é normal, acima vira **atenção**, acima de 2000 ms ou falha total vira **crítico**. Conexões do banco acima de 80%, jobs falhos acima de 10 e fila pendente acima de 1000 também viram atenção.
- **Alerta:** o nível só muda depois de 2 coletas seguidas (evita e-mail por oscilação de 1 minuto); a volta ao normal é imediata. Cada mudança abre ou fecha um incidente e manda e-mail (`MONITORAMENTO_ALERTA_EMAILS`) e webhook opcional.
- **Métricas:** `GET /api/monitoramento/metrics` (token Bearer `MONITORAMENTO_METRICS_TOKEN`, padrão `demo` no compose) em formato Prometheus.
- **Painel:** só abre com `APP_ENV=local`, porque não tem login. Mostra o pior serviço primeiro, a latência por serviço (o gráfico quebra onde a coleta parou e marca "Sem coleta"), os incidentes e as cores dos status (ficam salvas no navegador). A aba **Recursos** (CPU/memória) só aparece quando o servidor consegue ler `docker stats` ou os processos.

## Observações

- A chave `APP_KEY` e as senhas do `docker-compose.yml` são **só de demonstração**.
- O `php artisan serve` não é usado de propósito: ele ignora as variáveis do compose e relê o `.env` do disco.
