# Atalhos pro ataque.sh — mesmas travas e tetos, só mais fácil de digitar.
# Variáveis opcionais; sem elas, usa o default de cada comando (ver ataque.sh).
#
#   make brute-force
#   make flood REQ=5000 CONC=100
#   make dataset LINHAS=50000
#   make limpar
#
.DEFAULT_GOAL := ajuda
.PHONY: ajuda brute-force flood mail db-load dataset storage redis-load fila fila-falha reverb-conexoes limpar status

ajuda:
	@./ataque.sh || true

brute-force:
	@./ataque.sh brute-force "$(USUARIO)" "$(TENTATIVAS)"

flood:
	@./ataque.sh flood "$(REQ)" "$(CONC)"

mail:
	@./ataque.sh mail "$(QTD)"

db-load:
	@./ataque.sh db-load "$(CONEXOES)" "$(SEGUNDOS)"

dataset:
	@./ataque.sh dataset "$(LINHAS)"

storage:
	@./ataque.sh storage "$(TOTAL_MB)" "$(ARQUIVO_MB)"

redis-load:
	@./ataque.sh redis-load "$(CHAVES)" "$(TAMANHO_KB)"

fila:
	@./ataque.sh fila "$(JOBS)" "$(SEGUNDOS_CADA)"

fila-falha:
	@./ataque.sh fila-falha "$(JOBS)"

reverb-conexoes:
	@./ataque.sh reverb-conexoes "$(CONEXOES)" "$(SEGUNDOS)"

limpar:
	@./ataque.sh limpar

status:
	@./ataque.sh status
