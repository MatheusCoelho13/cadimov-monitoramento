# cadimov-monitoramento

Monitoramento do Cadimov em PHP (Laravel), rodando em Docker. Tudo está na pasta [`php/`](php/): sondas, incidentes, painel, teste de carga e o **e-mail de alerta** (Mailpit, com repasse opcional pro seu e-mail real).

```bash
cd php
make subir        # painel em http://localhost:8000/monitoramento, alertas em http://localhost:8326
```

Como executar, receber o alerta no Gmail e os cenários de teste de carga: [`php/README.md`](php/README.md).
