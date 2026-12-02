# cadimov-monitoramento

Monitoramento do Cadimov em duas partes, as duas rodando em Docker:

```
cadimov-monitoramento/
├── php/                     monitor em PHP (Laravel): sondas, incidentes, alerta por e-mail, painel e teste de carga
└── monitoramento-externo/   monitor de fora: Prometheus, Blackbox, Alertmanager, Grafana (o Cadimov e outros sites)
```

## php/: monitor em PHP

Tudo é código Laravel; só o Prometheus e o Mailpit são serviços separados. Detalhes, cenários de teste de carga e gabarito em [`php/README.md`](php/README.md).

```bash
cd php
make subir        # painel em http://localhost:8000/monitoramento
```

## monitoramento-externo/: monitor de fora

Observa o sistema pela rede, então continua de pé se o site cair. Vale pro Cadimov **e pra outros sites**: cada site novo é só uma URL em `prometheus/sites/*.yml` (o Prometheus relê a pasta sozinho a cada minuto, sem reiniciar).

O que tem:

- **Blackbox Exporter:** sondas HTTP, TCP, SMTP (conversa `EHLO`), DNS e TLS. O módulo `http_site` é pros sites de terceiros: aceita qualquer 2xx, segue redirecionamento e espera até 10 s.
- **Prometheus:** coleta a cada 15 s e avalia 15 regras de alerta (`ServicoIndisponivel`, `ServicoLento`, `SiteLento`, `CertificadoVencendo`, `MariaDBConexoesAltas`, `RedisMemoriaAlta`, entre outras).
- **Alertmanager:** agrupa e manda e-mail (os críticos na hora).
- **Grafana:** dashboard "Cadimov — Monitor externo".
- **Exporters** de MariaDB e Redis, e um Mailpit que serve de caixa de entrada dos alertas.

Subir (a rede `cadimov` é a do `docker-compose.yml` do projeto Cadimov, que tem o MariaDB e o Redis monitorados):

```bash
cd monitoramento-externo
docker network create cadimov 2>/dev/null
mkdir -p secrets
printf '<MONITORAMENTO_METRICS_TOKEN do Cadimov>' > secrets/metrics-token
printf '[client]\nuser=<usuario>\npassword=<senha>\n' > secrets/mysqld.cnf
docker compose up -d
```

| O que | Endereço |
|---|---|
| Grafana | http://localhost:3300 |
| Prometheus | http://localhost:9190/targets |
| Alertmanager | http://localhost:9193 |
| Alertas (Mailpit) | http://localhost:8325 |

Monitorar outro site:

```yaml
# monitoramento-externo/prometheus/sites/meu-site.yml
- targets: ["https://www.meusite.com.br", "https://www.meusite.com.br/api/health"]
  labels: {site: meusite, servico: meusite.com.br}
```

`site` agrupa no Grafana e `servico` é o nome que aparece nos alertas. Os arquivos de config precisam estar legíveis pelo container (ele roda como `nobody`); não mexa nas permissões de `secrets/`.

Testar as regras de alerta:

```bash
docker run --rm --user "$(id -u)" -v "$PWD/monitoramento-externo:/m:ro" --entrypoint promtool prom/prometheus:v3.15.1 test rules /m/tests/alerts.test.yml
```

> Os alvos do `prometheus.yml` apontam pro Cadimov: a API em `host.docker.internal:8000` e o MariaDB e o Redis do compose dele, na rede `cadimov`. Pra outros sites não precisa de nada disso, só do arquivo em `prometheus/sites/`.
