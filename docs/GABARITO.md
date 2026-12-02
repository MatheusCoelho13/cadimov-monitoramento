# Gabarito — `make` do teste-carga

Rodei cada alvo contra a infra local (MariaDB, Redis, MinIO, Mailpit em Docker e o app via `composer run dev`). Abaixo está o comando, o que ele faz, **a saída que apareceu de verdade** e o que conferir no monitoramento. Os números são os dos exemplos pequenos que usei; com os defaults o comportamento é o mesmo, só maior.

Antes de tudo:

```bash
cd ~/projetos/cadimov-monitoramento/teste-carga
export CADIMOV_DIR=~/projetos/backup-suprir/cadmov-site API_URL=http://127.0.0.1:8000
```

`status` mostra o estado de cada serviço: `0` = ok, `1` = atenção, `2` = crítico. Atenção a partir de 500 ms, crítico a partir de 2000 ms ou falha total.

| Alvo | Exemplo | Saída esperada (a que eu vi) | O que conferir |
|---|---|---|---|
| `make` | `make` | Imprime a lista de comandos. Antes da correção saía com `Error 1`; agora sai com 0. | — |
| `status` | `make status` | Linhas `cadimov_servico_status{servico="api"} 0` e `cadimov_servico_latencia_ms{servico="api"} 78.2`, uma de cada por serviço (api, reverb, mariadb, redis, ...). | Todos em `0` com tudo saudável. |
| `flood` | `make flood REQ=500 CONC=20` | `Complete requests: 500`, `Failed requests: 0`, `Requests per second: 76.68`, `Time per request: 260.813 [ms] (mean)`. | Latência da API subindo; alerta `ServicoLento` se passar de 0,5 s por 2 min. |
| `mail` | `make mail QTD=5` | `Enviados: 5`. | Os 5 e-mails `loadtest+N@cadimov.local` na caixa do Mailpit (http://localhost:8025). |
| `db-load` | `make db-load CONEXOES=10 SEGUNDOS=3` | `Abrindo 10 conexões presas por 3s no MariaDB (127.0.0.1:3307/...)` e depois `Pronto.` | Card MariaDB; alerta `MariaDBConexoesAltas` (acima de 80% de `max_connections`). Com 10 conexões não dispara, é só pra provar que roda. |
| `dataset` | `make dataset LINHAS=2000` | `COUNT(*)` = `2000` e a consulta sem índice termina em ~0,018 s. | Com 200000 linhas a consulta `LIKE '%xx%'` fica lenta e entra no slow log; alerta `MariaDBConsultasLentas`. |
| `storage` | `make storage TOTAL_MB=20 ARQUIVO_MB=5` | Barra de upload de 5 MiB por arquivo e, no final, `20MiB 4 objects cadimov/_loadtest`. | Card MinIO; objetos em `cadimov/_loadtest/`. |
| `redis-load` | `make redis-load CHAVES=200 TAMANHO_KB=5` | `Chaves escritas: 200`. | Card Redis; alerta `RedisMemoriaAlta` (acima de 85% da memória máxima). |
| `fila` | `make fila JOBS=5 SEGUNDOS_CADA=1` | `Na fila agora: 5`. | `fila_pendente` do Horizon; alerta `HorizonFilaAcumulando` (acima de 1000 por 5 min). |
| `fila-falha` | `make fila-falha JOBS=3` | `Despachados: 3. Dão retry único e caem em failed_jobs.` | `jobs_falhos_1h`; alerta `HorizonJobsFalhando` (acima de 10). |
| `reverb-conexoes` | `make reverb-conexoes CONEXOES=20 SEGUNDOS=3` | `Abrindo 20 sockets TCP presos por 3s no Reverb (127.0.0.1:8080).` e `Pronto.` | Latência do card Reverb. |
| `brute-force` | `make brute-force USUARIO=teste_demo TENTATIVAS=35` | Uma linha por tentativa. Com 35 tentativas as últimas (28 a 35) voltam `429`. | Ver "Pontos de atenção" abaixo. |
| `limpar` | `make limpar` | `bans removidos: 0`, 4 `Removed ...arquivo-N.bin`, `chaves removidas: 200`, `jobs falhos removidos: 3`, e `Pronto.` | Tabela `_loadtest_dataset` apagada; incidentes se resolvem no próximo ciclo de coleta (até 1 min). |

Os valores vazios caem no default de cada comando (ex.: `make flood` sozinho usa 2000 requisições e concorrência 50). Os tetos de segurança continuam valendo: por exemplo `flood` limita em 20000 requisições e `brute-force` em 200 tentativas.

## Pontos de atenção

1. **`make` sem alvo dava erro 1.** O `ataque.sh` sem argumento retorna 1 e o `make` repassava. Corrigi no `Makefile` com `@./ataque.sh || true`.
2. **Porta da API.** O `ataque.sh` assume `http://127.0.0.1:8010`, mas o `composer run dev` sobe a API na `:8000`. Passe `API_URL=http://127.0.0.1:8000`. O script só aceita `localhost`/`127.0.0.1`, de propósito.
3. **`brute-force` recebe 429, não 403.** O texto do script diz que com ~30 falhas o IP é banido (403, `IpBanGuard`), mas nos meus testes o rate limit do login respondeu `429` antes e o ban não chegou a acontecer (`bans removidos: 0` no `limpar`). Funciona como teste de força bruta, só que quem barra é o throttle. O texto do script ficou desatualizado.
4. **`limpar` no final.** Sempre rode depois de `dataset`, `storage`, `redis-load`, `fila-falha` e `brute-force`.
5. **`ERROR 141` no `make`** só aparece se você canalizar a saída com `| head`; é o SIGPIPE, não é bug do kit.
6. **Banco.** O `.env` local aponta o `DB_DATABASE` pra um banco chamado `cadimov_prod` no MariaDB do Docker. O `dataset` cria só a tabela `_loadtest_dataset` e o `limpar` apaga, mas vale conferir o nome do banco antes de rodar.
