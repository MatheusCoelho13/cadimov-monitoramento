# cadimov-monitoramento

Monitoramento do Cadimov em duas camadas, mais um kit de teste de carga pra validar as duas.

| Pasta | O que é |
|---|---|
| `monitoramento-externo/` | Stack Docker que observa o sistema **de fora**: Prometheus, Alertmanager, Blackbox, exporters de MariaDB/Redis, Grafana (`:3300`) e Mailpit (`:8325`, caixa de entrada dos alertas). |
| `app-interno/` | Código do monitoramento **interno** (Laravel + React): sondas, amostras por minuto, incidentes, alertas e a tela `/monitoramento`. Referência; vive dentro do app Cadimov. |
| `teste-carga/` | `ataque.sh` + `Makefile`: dispara cenários reais (flood, brute force, MariaDB, Redis, MinIO, fila, Reverb) pra ver cards, incidentes e alertas reagindo. Só aceita alvo local. |

## Rodar tudo (Cadimov + monitoramento)

Dois terminais:

```bash
# 1) app Cadimov (API, Horizon, Reverb, front, scheduler) — já sobe o monitor externo junto
cd ~/projetos/backup-suprir/cadmov-site/backend && composer run dev

# 2) (opcional) kit de teste de carga a partir deste repo
cd ~/projetos/cadimov-monitoramento/teste-carga
export CADIMOV_DIR=~/projetos/backup-suprir/cadmov-site API_URL=http://127.0.0.1:8000
make status
```

O monitor externo também sobe sozinho, sem o app: `cd monitoramento-externo && docker compose up -d`.
MariaDB, Redis, MinIO e Mailpit vêm do `docker-compose.yml` do Cadimov (`docker compose up -d` na raiz dele).

## Subir o monitor externo

```bash
docker network create cadimov            # rede compartilhada com o app (uma vez)
mkdir -p monitoramento-externo/secrets   # metrics-token e mysqld.cnf (não versionados)
cd monitoramento-externo && docker compose up -d
```

Grafana: http://localhost:3300 · Prometheus: http://localhost:9190 · Alertas: http://localhost:8325

Testar as regras de alerta:

```bash
docker run --rm --user "$(id -u)" -v "$PWD/monitoramento-externo:/m:ro" --entrypoint promtool prom/prometheus:v3.15.1 test rules /m/tests/alerts.test.yml
```

## Teste de carga

Exige o app Cadimov rodando (lê `backend/.env` da pasta em `CADIMOV_DIR`; sem a variável, usa `../backend`). Exemplos:

```bash
cd teste-carga
make                                       # lista os comandos
make status                                # estado atual das sondas
make flood REQ=500 CONC=20                 # flood HTTP em /up
make brute-force USUARIO=demo TENTATIVAS=35
make mail QTD=5
make db-load CONEXOES=10 SEGUNDOS=3
make dataset LINHAS=2000
make storage TOTAL_MB=20 ARQUIVO_MB=5
make redis-load CHAVES=200 TAMANHO_KB=5
make fila JOBS=5 SEGUNDOS_CADA=1
make fila-falha JOBS=3
make reverb-conexoes CONEXOES=20 SEGUNDOS=3
make limpar                                # desfaz tudo (ban, tabela, chaves, arquivos)
```

Se a API local não estiver na `:8010`, passe `API_URL=http://127.0.0.1:8000`.
