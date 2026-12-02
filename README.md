# cadimov-monitoramento

Monitoramento do Cadimov em duas camadas, mais um kit de teste de carga pra provar que funciona.

```
cadimov-monitoramento/
├── Makefile                 comandos da raiz (make subir, make carga, ...)
├── monitoramento-externo/   stack Docker: Prometheus, Blackbox, Alertmanager, Grafana, exporters
├── app-interno/             código do monitor interno (Laravel + React), referência
├── teste-carga/             ataque.sh + Makefile: flood, brute force, MariaDB, Redis, MinIO, fila, Reverb
├── demo/                    alvo simulado (site, MariaDB, Redis, MinIO, SMTP) pra rodar sem o app
└── docs/GABARITO.md         saída esperada de cada comando do teste de carga
```

## Como executar (sem o app Cadimov)

Precisa de Docker, `make`, `mysql` (cliente) e `ab` (apache2-utils) só pro teste de carga.

```bash
git clone https://github.com/MatheusCoelho13/cadimov-monitoramento.git
cd cadimov-monitoramento
make subir
```

| O que | Endereço |
|---|---|
| Grafana (dashboard "Cadimov — Monitor externo") | http://localhost:3300 |
| Prometheus (alvos) | http://localhost:9190/targets |
| Alertmanager | http://localhost:9193 |
| Alertas por e-mail (Mailpit) | http://localhost:8325 |
| Site da demo (`/up`) | http://127.0.0.1:8000/up |

Em ~30 s os 9 alvos do Prometheus ficam `up`. Aí dá pra quebrar coisas e ver o alerta:

```bash
make derrubar S=redis        # em ~1 min: alerta RedisFora, e-mail na caixa de alertas
make levantar S=redis        # volta ao normal, chega o e-mail [RESOLVED]
# serviços da demo: site | mariadb | redis | minio | mailpit
```

Teste de carga contra a demo (`CMD` é o comando do `ataque.sh` e seus argumentos):

```bash
make carga                               # lista os comandos
make carga CMD=status                    # estado das sondas
make carga CMD="flood 500 20"            # flood HTTP em /up
make carga CMD="db-load 10 3"            # conexões presas no MariaDB
make carga CMD="dataset 2000"            # tabela sintética + consulta sem índice
make carga CMD="reverb-conexoes 20 3"    # sockets TCP presos na porta 8080
```

Na demo funcionam esses cinco. `storage` (precisa do bucket que o Cadimov cria), `mail`, `redis-load`, `fila`, `fila-falha`, `brute-force` e `limpar` (precisam do Laravel/artisan) só rodam com o app Cadimov de verdade.

Pra desligar: `make parar` (mantém os dados) ou `make zerar` (apaga os volumes).

> A demo usa as portas 8000, 8080 e 3307 (mesmas do Cadimov). Suba **uma coisa ou outra**. Se a 3307 estiver ocupada: `DB_PORT=3399 make subir`.

## Como executar (com o app Cadimov)

```bash
# infra base do Cadimov (MariaDB, Redis, MinIO, Mailpit)
cd ~/projetos/backup-suprir/cadmov-site && docker compose up -d

# app completo; o `composer run dev` já sobe o monitor externo junto
cd backend && composer run dev
```

O kit de teste de carga a partir deste repo, apontando pro app:

```bash
cd teste-carga
export CADIMOV_DIR=~/projetos/backup-suprir/cadmov-site API_URL=http://127.0.0.1:8000
make status
make flood REQ=500 CONC=20
make limpar          # desfaz tudo (ban, tabela, chaves, arquivos, jobs)
```

Os exemplos de cada comando e o que deve aparecer estão em [`docs/GABARITO.md`](docs/GABARITO.md).

## Como funciona

- **Monitor interno** (`app-interno/`): uma vez por minuto o app mede 9 serviços (API, Reverb, MariaDB, Redis, Horizon, MinIO, DNS, SMTP, relógio de ponto), guarda amostras, abre e resolve incidentes e expõe as métricas em `/api/monitoramento/metrics`.
- **Monitor externo** (`monitoramento-externo/`): sonda de fora por protocolo (HTTP, TCP, SMTP com `EHLO`, DNS, TLS), lê o MariaDB e o Redis por exporters, avalia 14 regras de alerta e manda e-mail pelo Alertmanager. Continua de pé se o site cair.
- **Teste de carga** (`teste-carga/`): provoca falhas reais pra conferir card, incidente e e-mail. Só aceita alvo local.

Testar as regras de alerta:

```bash
docker run --rm --user "$(id -u)" -v "$PWD/monitoramento-externo:/m:ro" --entrypoint promtool prom/prometheus:v3.15.1 test rules /m/tests/alerts.test.yml
```
