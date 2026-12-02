# Comandos do monitoramento (tudo roda em Docker).
#
#   make subir                       sobe tudo (primeira vez demora: baixa imagens e instala o composer)
#   make carga CMD="flood 500 20"    teste de carga (sem CMD, lista os cenários)
#   make derrubar S=redis            derruba um serviço e vê o alerta/e-mail
#   make levantar S=redis            traz de volta
#   make teste                       testes automatizados (PHPUnit)
#   make parar | make zerar          para tudo | para e apaga os volumes
#
.DEFAULT_GOAL := ajuda
# Se existir docker/mailpit-relay.yml, o Mailpit também repassa os alertas pro e-mail real.
ifneq ($(wildcard docker/mailpit-relay.yml),)
export COMPOSE_FILE := docker-compose.yml:docker-compose.email.yml
endif
export HOST_UID := $(shell id -u)
export HOST_GID := $(shell id -g)
.PHONY: ajuda subir parar zerar derrubar levantar carga teste logs no-ar app-no-ar

# Os alvos abaixo só fazem sentido com a stack criada; sem isso avisam em vez de ficar quietos.
# no-ar: a stack existe (mesmo com serviços parados, senão não dá pra religar o que foi derrubado).
no-ar:
	@docker compose ps -a -q | grep -q . || { echo "A stack não foi criada. Rode antes: make subir"; exit 1; }

# app-no-ar: o app está rodando (carga e teste executam dentro dele).
app-no-ar:
	@docker compose ps --status running -q app | grep -q . || { echo "O app não está rodando. Rode: make subir (ou make levantar S=app)"; exit 1; }

derrubar: no-ar
	@test -n "$(S)" || { echo "Use: make derrubar S=<mariadb|redis|minio|mailpit|worker>"; exit 1; }
	docker compose stop $(S)

levantar: no-ar
	@test -n "$(S)" || { echo "Use: make levantar S=<mariadb|redis|minio|mailpit|worker>"; exit 1; }
	docker compose start $(S)

carga: app-no-ar
	docker compose exec app php artisan monitoramento:carga $(CMD)

# Força SQLite em memória: sem isso o container usaria o MariaDB da demo e o RefreshDatabase apagaria os dados.
teste: app-no-ar
	docker compose exec -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: -e DB_URL= -e CACHE_STORE=array -e QUEUE_CONNECTION=sync -e MAIL_MAILER=array -e SESSION_DRIVER=array app php artisan test

logs:
	docker compose logs -f --tail=50 app scheduler worker
