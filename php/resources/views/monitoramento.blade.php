<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Monitoramento — {{ config('app.name') }}</title>
<style>
  :root { --ok:#16a34a; --atencao:#d97706; --critico:#dc2626; --desc:#64748b; --borda:#e2e8f0; }
  body { font-family: Helvetica, Arial, sans-serif; margin: 0; background: #f8fafc; color: #0f172a; }
  header { background: #1e3a8a; color: #fff; padding: 16px 24px; display: flex; align-items: center; gap: 16px; }
  header h1 { font-size: 20px; margin: 0; flex: 1; }
  #situacao { padding: 4px 12px; border-radius: 999px; font-size: 14px; font-weight: bold; background: #475569; }
  main { max-width: 1100px; margin: 24px auto; padding: 0 16px; }
  .grade { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 12px; }
  .card { background: #fff; border: 1px solid var(--borda); border-radius: 8px; padding: 12px 14px; }
  .card h2 { font-size: 15px; margin: 0 0 6px; display: flex; align-items: center; gap: 8px; }
  .ponto { width: 10px; height: 10px; border-radius: 50%; background: var(--desc); display: inline-block; }
  .ok .ponto { background: var(--ok); } .atencao .ponto { background: var(--atencao); } .critico .ponto { background: var(--critico); }
  .lat { font-size: 22px; font-weight: bold; } .meta { font-size: 12px; color: var(--desc); }
  svg { width: 100%; height: 36px; margin-top: 6px; } polyline { fill: none; stroke: #2563eb; stroke-width: 1.5; }
  h3 { margin: 28px 0 8px; font-size: 16px; }
  table { width: 100%; border-collapse: collapse; background: #fff; border: 1px solid var(--borda); font-size: 14px; }
  th, td { text-align: left; padding: 8px 10px; border-bottom: 1px solid var(--borda); } th { color: var(--desc); font-weight: normal; }
  .tag { padding: 1px 8px; border-radius: 999px; color: #fff; font-size: 12px; }
  .tag.atencao { background: var(--atencao); } .tag.critico { background: var(--critico); }
</style>
</head>
<body>
<header><h1>Monitoramento — {{ config('app.name') }}</h1><span id="situacao">carregando…</span></header>
<main>
  <div class="grade" id="grade"></div>
  <h3>Incidentes recentes</h3>
  <table><thead><tr><th>Serviço</th><th>Nível</th><th>Detalhe</th><th>Aberto</th><th>Resolvido</th></tr></thead><tbody id="incidentes"></tbody></table>
</main>
<script>
const nomes = @json($servicos);
const cor = { ok: 'var(--ok)', atencao: 'var(--atencao)', critico: 'var(--critico)', desconhecido: '#475569' };
const hora = s => s ? new Date(s).toLocaleTimeString('pt-BR') : '—';

async function serie(servico) {
  const { pontos } = await (await fetch(`/monitoramento/serie/${servico}`)).json();
  const v = pontos.map(p => p.latencia_ms ?? 0);
  if (v.length < 2) return '';
  const max = Math.max(...v, 1);
  const pts = v.map((y, i) => `${(i / (v.length - 1) * 100).toFixed(1)},${(34 - y / max * 32).toFixed(1)}`).join(' ');
  return `<svg viewBox="0 0 100 36" preserveAspectRatio="none"><polyline points="${pts}"/></svg>`;
}

async function atualizar() {
  const d = await (await fetch('/monitoramento/estado')).json();
  const s = document.getElementById('situacao');
  s.textContent = d.situacao; s.style.background = cor[d.situacao] ?? cor.desconhecido;

  const cards = await Promise.all(d.servicos.map(async x => `
    <div class="card ${x.status}">
      <h2><span class="ponto"></span>${x.nome}</h2>
      <div class="lat">${x.latencia_ms === null ? 'sem resposta' : x.latencia_ms + ' ms'}</div>
      <div class="meta">${Object.entries(x.metricas).map(([k, v]) => `${k}: ${v}`).join(' · ') || '&nbsp;'}</div>
      ${await serie(x.servico)}
      <div class="meta">coletado às ${hora(x.coletado_em)}</div>
    </div>`));
  document.getElementById('grade').innerHTML = cards.join('') || '<p>Sem amostras ainda — o scheduler coleta a cada minuto.</p>';

  document.getElementById('incidentes').innerHTML = d.incidentes.map(i => `
    <tr><td>${nomes[i.servico] ?? i.servico}</td><td><span class="tag ${i.nivel}">${i.nivel}</span></td>
    <td>${i.detalhe ?? ''}</td><td>${hora(i.aberto_em)}</td><td>${hora(i.resolvido_em)}</td></tr>`).join('')
    || '<tr><td colspan="5">Nenhum incidente.</td></tr>';
}
atualizar(); setInterval(atualizar, 10000);
</script>
</body>
</html>
