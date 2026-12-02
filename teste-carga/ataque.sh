#!/usr/bin/env bash
#
# Kit de teste de carga/ataque do cadimov-site — SÓ CONTRA INFRA LOCAL DE
# DESENVOLVIMENTO. Existe pra validar o monitoramento (interno e externo):
# dispara cada cenário real e deixa você conferir o card virando atenção/
# crítico, o incidente abrindo e o e-mail chegando no mailpit.
#
# Tudo isolado neste arquivo único. Uso:
#   ./ataque.sh <comando> [args]
#
# Comandos:
#   brute-force [usuario] [tentativas]   força bruta no login (default: 35)
#   flood [requisicoes] [concorrencia]   flood HTTP em GET /up (default: 2000 50)
#   mail [quantidade]                    envio em massa pro SMTP local (default: 200)
#   db-load [conexoes] [segundos]        conexões presas no MariaDB (default: 40 20)
#   dataset [linhas]                     tabela isolada com N linhas sintéticas (default: 200000)
#   storage [total_mb] [arquivo_mb]      enche o MinIO de teste (default: 500 10)
#   redis-load [chaves] [tamanho_kb]      enche o Redis de chaves de teste (default: 20000 10)
#   fila [jobs] [segundos_cada]           empilha jobs no Horizon, sem falhar (default: 500 2)
#   fila-falha [jobs]                     empilha jobs que falham de propósito (default: 50)
#   reverb-conexoes [conexoes] [segundos] mantém sockets TCP abertos no Reverb (default: 300 20)
#   limpar                               desfaz tudo (desbane IP, dropa tabela, chaves, arquivos)
#   status                               mostra o estado atual do monitoramento
#
# AVISO: `brute-force` passando de 30 tentativas BANE 127.0.0.1 por 60 min
# (IpBanGuard) — te tira do login local também. Rode `./ataque.sh limpar`
# depois pra desbanir.
set -euo pipefail

# Pasta do app Cadimov (a que tem backend/.env). Default: a pasta acima deste kit;
# se o kit estiver no repo cadimov-monitoramento, aponte: CADIMOV_DIR=~/projetos/.../cadmov-site
ROOT="${CADIMOV_DIR:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"
BACKEND="$ROOT/backend"
[ -f "$BACKEND/.env" ] || { echo "Não achei $BACKEND/.env — defina CADIMOV_DIR com o caminho do projeto Cadimov." >&2; exit 1; }
REDE_DOCKER="cadimov"

# --- config local (lida do backend/.env em runtime; nenhum segredo fica salvo aqui) ---
env_get() { grep -E "^$1=" "$BACKEND/.env" | tail -1 | cut -d= -f2- | tr -d '"'; }

API_URL="${API_URL:-http://127.0.0.1:8010}"
DB_HOST="${DB_HOST:-$(env_get DB_HOST)}"
DB_PORT="${DB_PORT:-$(env_get DB_PORT)}"
DB_DATABASE="$(env_get DB_DATABASE)"
DB_USERNAME="$(env_get DB_USERNAME)"
DB_PASSWORD="$(env_get DB_PASSWORD)"
MINIO_ROOT_USER="$(env_get MINIO_ROOT_USER)"
MINIO_ROOT_PASSWORD="$(env_get MINIO_ROOT_PASSWORD)"
MINIO_BUCKET="$(env_get MINIO_BUCKET)"
[ -z "$MINIO_BUCKET" ] && MINIO_BUCKET=cadimov
REDIS_HOST="$(env_get REDIS_HOST)"
REDIS_PORT="$(env_get REDIS_PORT)"
[ -z "$REDIS_HOST" ] && REDIS_HOST=127.0.0.1
[ -z "$REDIS_PORT" ] && REDIS_PORT=6379
REVERB_PORT="$(env_get REVERB_PORT)"
[ -z "$REVERB_PORT" ] && REVERB_PORT=8080

# --- trava de segurança: só mira infra local, nunca um host de verdade ---
case "$API_URL" in
  http://127.0.0.1:*|http://localhost:*) ;;
  *) echo "Recuso: API_URL '$API_URL' não é localhost. Este kit só ataca infra local de teste." >&2; exit 1 ;;
esac
case "$DB_HOST" in
  127.0.0.1|localhost) ;;
  *) echo "Recuso: DB_HOST '$DB_HOST' não é localhost." >&2; exit 1 ;;
esac
case "$REDIS_HOST" in
  127.0.0.1|localhost) ;;
  *) echo "Recuso: REDIS_HOST '$REDIS_HOST' não é localhost." >&2; exit 1 ;;
esac

mysql_cli() { mysql -h"$DB_HOST" -P"$DB_PORT" -u"$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE" "$@"; }

tinker() { (cd "$BACKEND" && php artisan tinker --execute="$1"); }

# =========================================================================
cmd_brute_force() {
  local usuario="${1:-_teste_carga_inexistente}" tentativas="${2:-35}" teto=200
  [ "$tentativas" -gt "$teto" ] && tentativas=$teto

  echo "Brute force: até $tentativas tentativas contra '$usuario' em $API_URL/api/auth/login"
  echo "Com ~30 falhas seguidas o IP local é banido por 60 min (IpBanGuard) — isso é esperado."
  echo "Acompanhe em $API_URL/../../monitoramento (card API) e rode 'limpar' no final."
  echo

  for i in $(seq 1 "$tentativas"); do
    codigo=$(curl -s -o /dev/null -w '%{http_code}' -X POST "$API_URL/api/auth/login" \
      -H 'Content-Type: application/json' \
      -d "{\"username\":\"$usuario\",\"password\":\"senha-errada-$i\"}")
    printf 'tentativa %3d -> %s\n' "$i" "$codigo"
    if [ "$codigo" = "403" ]; then
      echo "IP banido — parando aqui. Rode './ataque.sh limpar' pra desbanir."
      return 0
    fi
  done
}

cmd_flood() {
  local requisicoes="${1:-2000}" concorrencia="${2:-50}" teto_req=20000 teto_conc=200
  [ "$requisicoes" -gt "$teto_req" ] && requisicoes=$teto_req
  [ "$concorrencia" -gt "$teto_conc" ] && concorrencia=$teto_conc

  echo "Flood HTTP: $requisicoes requisições, concorrência $concorrencia, contra $API_URL/up"
  ab -n "$requisicoes" -c "$concorrencia" -q "$API_URL/up" \
    | grep -E "Requests per second|Time per request|Failed requests|Complete requests"
}

cmd_mail() {
  local qtd="${1:-200}" teto=5000
  [ "$qtd" -gt "$teto" ] && qtd=$teto

  echo "Disparando $qtd e-mails de teste pro SMTP local (confira em http://localhost:8025)."
  tinker "
    for (\$i = 1; \$i <= $qtd; \$i++) {
        try {
            Illuminate\Support\Facades\Mail::to('loadtest+'.\$i.'@cadimov.local')
                ->send(new App\Mail\NotificacaoMail('Teste de carga #'.\$i, 'Envio em massa', ['Gerado por teste-carga/ataque.sh mail']));
        } catch (Throwable \$e) { echo 'falhou em '.\$i.': '.\$e->getMessage().PHP_EOL; break; }
    }
    echo 'Enviados: $qtd'.PHP_EOL;
  "
}

cmd_db_load() {
  local conexoes="${1:-40}" segundos="${2:-20}" teto_conexoes=100 teto_segundos=120
  [ "$conexoes" -gt "$teto_conexoes" ] && conexoes=$teto_conexoes
  [ "$segundos" -gt "$teto_segundos" ] && segundos=$teto_segundos

  echo "Abrindo $conexoes conexões presas por ${segundos}s no MariaDB ($DB_HOST:$DB_PORT/$DB_DATABASE)."
  echo "Observe o card MariaDB e o alerta MariaDBConexoesAltas (>80% de max_connections)."
  for _ in $(seq 1 "$conexoes"); do
    mysql_cli -e "SELECT SLEEP($segundos)" >/dev/null 2>&1 &
  done
  wait
  echo "Pronto."
}

cmd_dataset() {
  local linhas="${1:-200000}" teto=1000000
  [ "$linhas" -gt "$teto" ] && linhas=$teto

  mysql_cli -e "
    CREATE TABLE IF NOT EXISTS _loadtest_dataset (
      id BIGINT AUTO_INCREMENT PRIMARY KEY,
      payload TEXT,
      criado_em DATETIME
    );"

  echo "Inserindo $linhas linhas sintéticas em _loadtest_dataset (tabela isolada, não é schema real)..."
  mysql_cli -e "
    SET STATEMENT max_recursive_iterations = $((linhas + 10)) FOR
    INSERT INTO _loadtest_dataset (payload, criado_em)
    WITH RECURSIVE seq AS (
      SELECT 1 AS n
      UNION ALL
      SELECT n + 1 FROM seq WHERE n < $linhas
    )
    SELECT REPEAT('x', 200), NOW() FROM seq;"

  echo "Linhas na tabela:"
  mysql_cli -e "SELECT COUNT(*) AS total FROM _loadtest_dataset;"

  echo "Consulta sem índice, de propósito (deve aparecer no slow query log do MariaDB):"
  time mysql_cli -e "SELECT COUNT(*) FROM _loadtest_dataset WHERE payload LIKE '%xx%';"
}

cmd_storage() {
  local total_mb="${1:-500}" arquivo_mb="${2:-10}" teto_mb=5000
  [ "$total_mb" -gt "$teto_mb" ] && total_mb=$teto_mb
  local qtd=$(( (total_mb + arquivo_mb - 1) / arquivo_mb ))

  echo "Subindo $qtd arquivo(s) de ${arquivo_mb}MB (~${total_mb}MB) em minio/${MINIO_BUCKET}/_loadtest/"
  docker run --rm --network "$REDE_DOCKER" --entrypoint sh minio/mc:latest -c "
    mc alias set local http://minio:9000 '$MINIO_ROOT_USER' '$MINIO_ROOT_PASSWORD' >/dev/null &&
    for i in \$(seq 1 $qtd); do
      head -c ${arquivo_mb}M /dev/urandom > /tmp/f\$i.bin
      mc cp -q /tmp/f\$i.bin local/${MINIO_BUCKET}/_loadtest/arquivo-\$i.bin
    done &&
    mc du local/${MINIO_BUCKET}/_loadtest
  "
}

cmd_redis_load() {
  local chaves="${1:-20000}" tamanho_kb="${2:-10}" teto_chaves=200000 teto_kb=512
  [ "$chaves" -gt "$teto_chaves" ] && chaves=$teto_chaves
  [ "$tamanho_kb" -gt "$teto_kb" ] && tamanho_kb=$teto_kb
  local valor
  valor=$(head -c "${tamanho_kb}K" /dev/zero | tr '\0' 'x')

  echo "Escrevendo $chaves chaves de ${tamanho_kb}KB em _loadtest:redis:* ($REDIS_HOST:$REDIS_PORT)."
  echo "Observe o card Redis e o alerta RedisMemoriaAlta."
  tinker "
    \$redis = Illuminate\Support\Facades\Redis::connection();
    \$valor = str_repeat('x', $tamanho_kb * 1024);
    for (\$i = 1; \$i <= $chaves; \$i++) {
        \$redis->set('_loadtest:redis:'.\$i, \$valor);
    }
    echo 'Chaves escritas: $chaves'.PHP_EOL;
  "
}

cmd_fila() {
  local jobs="${1:-500}" segundos="${2:-2}" teto_jobs=5000 teto_segundos=30
  [ "$jobs" -gt "$teto_jobs" ] && jobs=$teto_jobs
  [ "$segundos" -gt "$teto_segundos" ] && segundos=$teto_segundos

  echo "Empilhando $jobs job(s) de ${segundos}s no Horizon (App\\Jobs\\CargaDeTesteJob)."
  echo "Observe o card Horizon (fila_pendente) e o alerta HorizonFilaAcumulando."
  tinker "
    for (\$i = 1; \$i <= $jobs; \$i++) { App\Jobs\CargaDeTesteJob::dispatch($segundos, false); }
    echo 'Na fila agora: '.Illuminate\Support\Facades\Queue::size().PHP_EOL;
  "
}

cmd_fila_falha() {
  local jobs="${1:-50}" teto=500
  [ "$jobs" -gt "$teto" ] && jobs=$teto

  echo "Empilhando $jobs job(s) que falham de propósito (App\\Jobs\\CargaDeTesteJob)."
  echo "Observe o alerta HorizonJobsFalhando (jobs_falhos_1h > 10)."
  tinker "
    for (\$i = 1; \$i <= $jobs; \$i++) { App\Jobs\CargaDeTesteJob::dispatch(0, true); }
    echo 'Despachados: $jobs. Dão retry único e caem em failed_jobs.'.PHP_EOL;
  "
}

cmd_reverb_conexoes() {
  local conexoes="${1:-300}" segundos="${2:-20}" teto_conexoes=2000 teto_segundos=120
  [ "$conexoes" -gt "$teto_conexoes" ] && conexoes=$teto_conexoes
  [ "$segundos" -gt "$teto_segundos" ] && segundos=$teto_segundos

  echo "Abrindo $conexoes sockets TCP presos por ${segundos}s no Reverb (127.0.0.1:$REVERB_PORT)."
  echo "Observe o card Reverb (latência) e os logs do 'php artisan reverb:start'."
  for _ in $(seq 1 "$conexoes"); do
    ( exec {fd}<>"/dev/tcp/127.0.0.1/$REVERB_PORT" 2>/dev/null && sleep "$segundos" && exec {fd}<&- ) &
  done
  wait
  echo "Pronto."
}

cmd_limpar() {
  echo "== Desbanindo 127.0.0.1 / ::1 (se estiverem banidos) =="
  tinker "
    \$n = App\Models\BannedIp::whereIn('ip_address', ['127.0.0.1', '::1'])->delete();
    Illuminate\Support\Facades\Cache::forget('ip_login_falhas:127.0.0.1');
    Illuminate\Support\Facades\Cache::forget('ip_login_falhas:::1');
    echo 'bans removidos: '.\$n.PHP_EOL;
  "

  echo "== Apagando tabela _loadtest_dataset =="
  mysql_cli -e "DROP TABLE IF EXISTS _loadtest_dataset;"

  echo "== Limpando arquivos de teste no MinIO =="
  docker run --rm --network "$REDE_DOCKER" --entrypoint sh minio/mc:latest -c "
    mc alias set local http://minio:9000 '$MINIO_ROOT_USER' '$MINIO_ROOT_PASSWORD' >/dev/null &&
    mc rm --recursive --force local/${MINIO_BUCKET}/_loadtest/ || true
  "

  echo "== Apagando chaves de teste no Redis =="
  tinker "
    \$redis = Illuminate\Support\Facades\Redis::connection();
    // KEYS devolve a chave já com o prefixo da conexão (database.redis.options.prefix);
    // DEL prefixa de novo — sem tirar o prefixo aqui, ele dobra e nada é apagado.
    \$prefixo = (string) config('database.redis.options.prefix');
    \$chaves = array_map(fn (\$k) => \$prefixo !== '' && str_starts_with(\$k, \$prefixo) ? substr(\$k, strlen(\$prefixo)) : \$k, \$redis->keys('_loadtest:redis:*'));
    \$removidas = \$chaves ? \$redis->del(\$chaves) : 0;
    echo 'chaves removidas: '.\$removidas.PHP_EOL;
  "

  echo "== Apagando jobs falhos de teste (App\\Jobs\\CargaDeTesteJob) do Horizon =="
  tinker "
    \$n = Illuminate\Support\Facades\DB::table('failed_jobs')->where('payload', 'like', '%CargaDeTesteJob%')->delete();
    echo 'jobs falhos removidos: '.\$n.PHP_EOL;
  "

  echo
  echo "Pronto. Os incidentes abertos pelos testes devem se resolver sozinhos no próximo"
  echo "ciclo de coleta (até 1 min) — confira em /monitoramento."
}

cmd_status() {
  curl -s "$API_URL/api/monitoramento/metrics" -H "Authorization: Bearer $(env_get MONITORAMENTO_METRICS_TOKEN)" \
    | grep -E "cadimov_servico_status|cadimov_servico_latencia_ms" || echo "Sem acesso a /api/monitoramento/metrics — confira MONITORAMENTO_METRICS_TOKEN no .env."
}

# =========================================================================
case "${1:-}" in
  brute-force) shift; cmd_brute_force "$@" ;;
  flood)       shift; cmd_flood "$@" ;;
  mail)        shift; cmd_mail "$@" ;;
  db-load)     shift; cmd_db_load "$@" ;;
  dataset)     shift; cmd_dataset "$@" ;;
  storage)     shift; cmd_storage "$@" ;;
  redis-load)       shift; cmd_redis_load "$@" ;;
  fila)             shift; cmd_fila "$@" ;;
  fila-falha)       shift; cmd_fila_falha "$@" ;;
  reverb-conexoes)  shift; cmd_reverb_conexoes "$@" ;;
  limpar)      cmd_limpar ;;
  status)      cmd_status ;;
  *)
    sed -n '2,26p' "$0" | sed 's/^# \{0,1\}//'
    exit 1
    ;;
esac
