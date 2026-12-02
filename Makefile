# Comandos da raiz. Sobe a demo (alvo simulado) + o monitor externo, sem precisar do app Cadimov.
#
#   make subir                       demo + monitor externo
#   make carga CMD="flood 500 20"    teste de carga contra a demo (ver README)
#   make derrubar S=redis            derruba um serviço da demo e vê o alerta disparar
#   make levantar S=redis            traz de volta
#   make parar | make zerar          para tudo | para e apaga os volumes
#
.DEFAULT_GOAL := ajuda
.PHONY: ajuda rede segredos demo monitor subir parar zerar derrubar levantar carga

REDE ?= cadimov
export REDE
DEMO_C := docker compose -f demo/compose.yaml
MON_C  := docker compose -f monitoramento-externo/compose.yaml

ajuda:
	@sed -n '2,9p' Makefile | sed 's/^# \{0,1\}//'

rede:
	@docker network inspect $(REDE) >/dev/null 2>&1 || docker network create $(REDE) >/dev/null

# Segredos montados pelo monitor (não versionados). Só cria se não existirem.
segredos:
	@mkdir -p monitoramento-externo/secrets
	@[ -f monitoramento-externo/secrets/metrics-token ] || printf 'demo' > monitoramento-externo/secrets/metrics-token
	@[ -f monitoramento-externo/secrets/mysqld.cnf ] || printf '[client]\nuser=root\npassword=demo\n' > monitoramento-externo/secrets/mysqld.cnf
	@chmod 644 monitoramento-externo/secrets/*   # o container lê como usuário 'nobody'

demo: rede
	$(DEMO_C) up -d

monitor: rede segredos
	$(MON_C) up -d

subir: demo monitor
	@echo
	@echo "Grafana      http://localhost:3300   (dashboard 'Cadimov — Monitor externo')"
	@echo "Prometheus   http://localhost:9190/targets"
	@echo "Alertas      http://localhost:8325   (e-mails do Alertmanager)"

parar:
	-$(MON_C) down
	-$(DEMO_C) down

zerar:
	-$(MON_C) down -v
	-$(DEMO_C) down -v

derrubar:
	@test -n "$(S)" || { echo "Use: make derrubar S=<site|mariadb|redis|minio|mailpit>"; exit 1; }
	$(DEMO_C) stop $(S)

levantar:
	@test -n "$(S)" || { echo "Use: make levantar S=<site|mariadb|redis|minio|mailpit>"; exit 1; }
	$(DEMO_C) start $(S)

# Roda o ataque.sh contra a demo. CMD = comando e argumentos (sem CMD, lista os comandos).
carga:
	CADIMOV_DIR=$(CURDIR)/demo API_URL=http://127.0.0.1:8000 ./teste-carga/ataque.sh $(CMD) || [ -z "$(CMD)" ]
