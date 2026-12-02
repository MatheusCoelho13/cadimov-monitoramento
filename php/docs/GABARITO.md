# Gabarito: `make carga`

Rodei cada cenário contra a stack em Docker (`make subir`). Abaixo está o comando, o que ele faz, **a saída que apareceu de verdade** e o que conferir no painel (http://localhost:8000/monitoramento) ou no Mailpit (http://localhost:8326). Os números são dos exemplos pequenos que usei; com os valores padrão o comportamento é o mesmo, só maior.

Todos os comandos são `make carga CMD="<cenário> [a] [b]"`. Sem `CMD` o `make carga` lista os cenários.

| Cenário | Exemplo | Saída esperada (a que eu vi) | O que conferir |
|---|---|---|---|
| `status` | `make carga CMD="status"` | Uma linha por serviço, no formato `api      ok        20.5 ms`. Os 7 (`api`, `mariadb`, `redis`, `fila`, `minio`, `dns`, `smtp`) saem `ok` com tudo saudável. | Mesmo estado do painel. |
| `flood` | `make carga CMD="flood 300 10"` | `Complete requests:   300`, `Failed requests:     0`, `Requests per second:  453.55`, `Time per request:     22.048 [ms] (mean)`. | Latência da API subindo no painel. Fica em atenção se a sonda passar de 500 ms. |
| `mail` | `make carga CMD="mail 3"` | `Enviados: 3`. | 3 e-mails `Teste de carga #N` para `loadtest+N@cadimov.local` no Mailpit. |
| `db-load` | `make carga CMD="db-load 5 2"` | `5 conexões abertas.` e depois `Pronto.` | Card MariaDB, métrica `conexoes`. Vira atenção acima de 80% de `max_connections` (151, ou seja ~121 conexões; o teto do cenário é 100, então só chega perto com o limite do MariaDB reduzido). |
| `dataset` | `make carga CMD="dataset 1000"` | `Linhas na tabela: 1000` e `Consulta sem índice (de propósito): 0.001 s`. | Com 200000 linhas a consulta `LIKE '%xx%'` demora segundos. |
| `storage` | `make carga CMD="storage 10 5"` | `Subindo 2 arquivo(s) de 5MB (~10MB) em _loadtest/ no MinIO.` e `2 objeto(s) em _loadtest/.` | Latência do card MinIO. |
| `redis-load` | `make carga CMD="redis-load 100 2"` | `Chaves escritas: 100`. | Card Redis. |
| `fila` | `make carga CMD="fila 5 1"` | `Na fila agora: 5`. O worker consome em seguida. | Métrica `fila_pendente` do card Fila. Atenção acima de 1000. |
| `fila-falha` | `make carga CMD="fila-falha 3"` | `Despachados: 3. Têm 1 tentativa e caem em failed_jobs.` | Métrica `jobs_falhos_1h`. Atenção a partir de 10. |
| `sockets` | `make carga CMD="sockets 10 2"` | `10 sockets abertos.` e depois `Pronto.` | Conexões TCP presas na porta 8000 durante os segundos informados. |
| `limpar` | `make carga CMD="limpar"` | `Tabela _loadtest_dataset apagada.`, `Arquivos _loadtest/ apagados do MinIO.`, `Chaves removidas: 100`, `Jobs falhos removidos: 3` e `Pronto.` | Incidentes se resolvem na próxima coleta (até 1 min). |

Os argumentos vazios caem no padrão de cada cenário (ex.: `flood` sozinho usa 2000 requisições e concorrência 50). Os tetos de segurança continuam valendo: `flood` limita em 20000 requisições, `db-load` em 100 conexões, `fila` em 5000 jobs, e assim por diante.

## Derrubar um serviço (o teste que prova o alerta)

```bash
make derrubar S=redis
```

Resultado que observei, em ordem:

1. `redis` e `fila` (que usa Redis) ficam **crítico** no painel, com `Sem resposta (falha na sonda).`, depois de **2 coletas seguidas** (~2 min, por causa de `MONITORAMENTO_FALHAS_PARA_ALERTAR=2`).
2. Dois incidentes abertos na tabela do painel.
3. Dois e-mails na caixa do Mailpit: `Cadimov: Redis CRÍTICO` e `Cadimov: Fila (queue worker) CRÍTICO`, para `devops@cadimov.local`.

```bash
make levantar S=redis
```

4. Na coleta seguinte (até 1 min) o painel volta a **ok**, os incidentes fecham e chegam `Cadimov: Redis normalizado` e `Cadimov: Fila (queue worker) normalizado`. A volta ao normal é imediata, sem esperar 2 coletas.

No Prometheus (http://localhost:9091), a consulta `cadimov_servico_status` mostra `0` (ok), `1` (atenção) ou `2` (crítico) por serviço.

## Pontos de atenção

1. **Só em ambiente local.** Fora de `APP_ENV=local` o `monitoramento:carga` recusa (`Recuso: este kit só roda com APP_ENV=local.`) e o painel responde 403.
2. **Não tem `brute-force` nem `reverb-conexoes`.** Esta app não tem tela de login nem Reverb. O `sockets` ocupa o lugar do `reverb-conexoes`, mirando a porta da própria API.
3. **`make teste` usa SQLite em memória** de propósito, pra o `RefreshDatabase` não apagar o banco da demo.
4. **Prometheus e Mailpit** são os únicos serviços fora do PHP. Alertas e painel são código Laravel; o Prometheus só guarda o histórico das métricas.
