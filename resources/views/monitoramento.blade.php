<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Monitoramento — Cadimov</title>
@verbatim
<style>
    :root { --c-ok:#059669; --c-atencao:#d97706; --c-critico:#dc2626; --c-desconhecido:#94a3b8; --c-destaque:#1d4ed8; --bg:#f4f5f7; --card:#fff; --borda:#e3e6ea; --txt:#111827; --mudo:#6b7280; --r:6px; }
    * { box-sizing:border-box; }
    body { margin:0; font-family:ui-sans-serif, system-ui, "Segoe UI", sans-serif; background:var(--bg); color:var(--txt); font-size:14px; }
    .num { font-family:ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-variant-numeric:tabular-nums; }
    .mudo { color:var(--mudo); }
    .wrap { max-width:1280px; margin:0 auto; padding:16px; display:flex; flex-direction:column; gap:20px; }
    .banner { display:flex; flex-wrap:wrap; gap:12px; align-items:center; justify-content:space-between; padding:16px 22px; border-radius:var(--r); color:#fff; background:linear-gradient(90deg,#091c3e,#0f2a5c); }
    .lockup { display:flex; align-items:center; gap:10px; font-size:22px; line-height:1; }
    .lockup b { font-weight:700; letter-spacing:-.02em; }
    .lockup span { font-weight:300; opacity:.7; letter-spacing:.02em; }
    .banner p { margin:8px 0 0; color:rgba(255,255,255,.72); font-size:12.5px; }
    .banner .acoes { display:flex; flex-wrap:wrap; gap:8px; align-items:center; }
    .banner .acoes small { color:rgba(255,255,255,.6); font-size:12px; margin-right:4px; }
    select, button, input { font:inherit; }
    .btn { border:1px solid rgba(255,255,255,.3); background:rgba(255,255,255,.08); color:#fff; padding:6px 12px; border-radius:4px; cursor:pointer; }
    .btn:hover { background:rgba(255,255,255,.18); }
    .banner select { border:1px solid rgba(255,255,255,.3); background:rgba(255,255,255,.08); color:#fff; padding:6px 10px; border-radius:4px; }
    .banner select option { color:#000; }
    .manchete { padding:4px 2px 0; }
    .manchete h1 { margin:0; font-size:32px; font-weight:650; letter-spacing:-.02em; display:flex; align-items:center; gap:14px; }
    .manchete h1 i { width:18px; height:18px; border-radius:3px; flex:none; }
    .problemas { margin:14px 0 0; padding:0; list-style:none; display:flex; flex-direction:column; gap:6px; }
    .problemas li { display:flex; gap:10px; align-items:baseline; }
    .problemas .ponto { transform:translateY(1px); }
    .resumo-linha { margin:14px 0 0; color:var(--mudo); display:flex; flex-wrap:wrap; gap:6px 18px; }
    .resumo-linha b { color:var(--txt); font-weight:600; }
    .tabs { display:flex; gap:22px; border-bottom:1px solid var(--borda); overflow-x:auto; overflow-y:hidden; }
    .tabs button { border:0; background:none; padding:10px 2px; cursor:pointer; font-weight:500; color:var(--mudo); display:flex; align-items:center; gap:8px; white-space:nowrap; border-bottom:2px solid transparent; margin-bottom:-1px; }
    .tabs button.on { color:var(--txt); border-bottom-color:#0f2a5c; }
    .badge { border-radius:3px; padding:0 6px; font-size:11px; color:#fff; background:var(--c-critico); }
    .cartoes { display:grid; gap:16px; grid-template-columns:repeat(auto-fill,minmax(270px,1fr)); margin-bottom:16px; }
    .cartao { background:var(--card); border:1px solid var(--borda); border-left:3px solid var(--c); border-radius:var(--r); padding:14px 16px; cursor:pointer; display:flex; flex-direction:column; transition:box-shadow .15s; }
    .cartao:hover { box-shadow:0 4px 14px rgba(15,23,42,.08); }
    .cartao.aberta { outline:2px solid #0f2a5c; }
    .cartao .topo, .cartao .meio { display:flex; justify-content:space-between; align-items:baseline; gap:8px; }
    .cartao .topo { font-weight:550; }
    .cartao .topo small { font-weight:400; font-size:12px; color:var(--mudo); display:flex; align-items:center; gap:6px; }
    .cartao .meio b { font-size:24px; font-weight:600; }
    .cartao .meio small { font-size:12px; color:var(--mudo); }
    .cartao .chart { margin:8px 0; }
    .cartao .mets { margin-top:auto; border-top:1px solid #eef0f3; padding-top:8px; font-size:12px; color:var(--mudo); display:flex; flex-direction:column; gap:2px; }
    .cartao .mets div { display:flex; justify-content:space-between; }
    .tabela { background:var(--card); border:1px solid var(--borda); border-radius:var(--r); overflow:hidden; }
    .lin { display:grid; grid-template-columns:22px minmax(150px,1.1fr) 120px 70px minmax(240px,2fr) minmax(170px,1.5fr); gap:14px; align-items:center; padding:11px 16px; border-bottom:1px solid #eef0f3; cursor:pointer; transition:background .15s; }
    .lin:hover { background:#f8f9fb; }
    .lin.aberta { background:#f4f6fb; border-bottom-color:transparent; }
    .lin.cab { cursor:default; background:#fafbfc; font-size:11px; text-transform:uppercase; letter-spacing:.06em; color:var(--mudo); padding-top:9px; padding-bottom:9px; }
    .lin.cab:hover { background:#fafbfc; }
    .lin .nome { font-weight:550; }
    .lin .lat { font-size:15px; }
    .lin .mets { font-size:12px; color:var(--mudo); line-height:1.5; }
    .lin .mets b { color:var(--txt); font-weight:500; }
    .lin.flash { animation:flash 1s ease-in-out 5; }
    @keyframes flash { 50% { background:color-mix(in srgb, var(--fl) 16%, white); } }
    .det { padding:6px 16px 18px; background:#f4f6fb; border-bottom:1px solid #eef0f3; }
    .det-topo { display:flex; justify-content:space-between; align-items:center; font-weight:550; margin-bottom:6px; }
    .vivo { font-size:12px; color:var(--mudo); font-weight:400; display:flex; align-items:center; gap:8px; }
    .resumo { display:flex; flex-wrap:wrap; gap:6px 24px; margin:10px 0 0; font-size:12.5px; color:var(--mudo); }
    .resumo b { color:var(--txt); font-weight:600; }
    /* Em frase corrida o número fica na mesma fonte do texto (mono só nas colunas da tabela). */
    .resumo-linha .num, .resumo .num { font-family:inherit; }
    .ponto { display:inline-block; width:10px; height:10px; border-radius:2px; flex:none; }
    .ponto.pulsa { animation:pulso 1.2s infinite; }
    @keyframes pulso { 50% { opacity:.35; } }
    .chart { position:relative; width:100%; }
    .chart svg { display:block; overflow:hidden; }
    .card { background:var(--card); border:1px solid var(--borda); border-radius:var(--r); }
    .card > h2 { margin:0; padding:13px 16px; font-size:14px; font-weight:600; border-bottom:1px solid var(--borda); display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap; }
    .card .corpo { padding:16px; }
    table { width:100%; border-collapse:collapse; }
    th { text-align:left; font-size:11px; text-transform:uppercase; letter-spacing:.06em; color:var(--mudo); font-weight:500; padding:10px 16px; border-bottom:1px solid var(--borda); }
    td { padding:10px 16px; border-bottom:1px solid #eef0f3; vertical-align:middle; }
    td.mono { font-family:ui-monospace,monospace; font-size:12px; max-width:240px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    td.vazio { text-align:center; color:var(--mudo); padding:24px; }
    .cols2 { display:grid; gap:16px; grid-template-columns:1fr 1fr; }
    .cols3 { display:grid; gap:16px; grid-template-columns:1fr 320px; }
    @media (max-width:1000px) { .cols2, .cols3 { grid-template-columns:1fr; } .lin { grid-template-columns:22px 1fr 100px 60px; } .lin .tira, .lin .mets, .lin.cab span:nth-child(n+5) { display:none; } }
    .uso { display:grid; grid-template-columns:minmax(0,8rem) 1fr 1fr; gap:12px; align-items:end; margin-bottom:14px; }
    .uso .nome { font-weight:500; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .barra { height:6px; background:#e5e7eb; border-radius:2px; overflow:hidden; }
    .barra i { display:block; height:100%; transition:width .6s; }
    .barra-t { display:flex; justify-content:space-between; font-size:12px; color:var(--mudo); margin-bottom:4px; }
    .cores { display:grid; gap:24px; grid-template-columns:1fr 1fr; }
    @media (max-width:800px) { .cores { grid-template-columns:1fr; } }
    .cores label { display:block; font-size:12px; color:var(--mudo); margin-bottom:6px; }
    .cores input[type=color] { width:56px; height:36px; padding:3px; border:1px solid var(--borda); border-radius:4px; cursor:pointer; background:#fff; }
    .campos { display:grid; gap:16px; grid-template-columns:1fr 1fr; }
    .presets { display:flex; gap:8px; flex-wrap:wrap; }
    .presets button { border:1px solid var(--borda); background:#fff; padding:5px 12px; border-radius:4px; cursor:pointer; display:flex; gap:6px; align-items:center; }
    .previa { border:1px solid var(--borda); border-radius:var(--r); padding:16px; }
    #tip { position:fixed; z-index:50; pointer-events:none; display:none; min-width:150px; background:#fff; border:1px solid var(--borda); border-radius:4px; padding:8px 12px; font-size:12px; box-shadow:0 8px 20px rgba(0,0,0,.12); }
    #tip b { font-size:15px; display:block; margin-top:2px; font-family:ui-monospace,monospace; }
    .aviso { color:var(--mudo); }
</style>
@endverbatim
</head>
<body>
<div class="wrap" id="app">
    <header class="banner">
        <div>
            <div class="lockup"><b>cadimov</b><span>vigia</span></div>
            <p>Monitoramento · coleta a cada minuto em {{ implode(', ', $servicos) }}.</p>
        </div>
        <div class="acoes">
            <small id="atualizadoEm"></small>
            <select id="horas" aria-label="Período dos gráficos">
                <option value="1">Última hora</option>
                <option value="6" selected>Últimas 6 h</option>
                <option value="24">Últimas 24 h</option>
                <option value="168">Últimos 7 dias</option>
            </select>
            <button class="btn" id="atualizar" type="button">Atualizar</button>
        </div>
    </header>
    <section class="manchete" id="manchete"></section>
    <div class="tabs" id="tabs"></div>
    <div id="conteudo"></div>
</div>
<div id="tip"></div>

@verbatim
<script>
(() => {
    'use strict'
    const ROT = { ok: 'Operacional', atencao: 'Atenção', critico: 'Crítico', desconhecido: 'Sem dados' }
    const PIOR = { ok: 0, atencao: 1, critico: 2 }
    const PADRAO = { ok: '#059669', atencao: '#d97706', critico: '#dc2626', desconhecido: '#94a3b8', destaque: '#1d4ed8' }
    const PRESETS = [
        ['Padrão', PADRAO],
        ['Daltônico', { ok: '#0072b2', atencao: '#e69f00', critico: '#d55e00', desconhecido: '#999999', destaque: '#cc79a7' }],
        ['Neon', { ok: '#22d3ee', atencao: '#facc15', critico: '#f43f5e', desconhecido: '#a1a1aa', destaque: '#a855f7' }],
    ]
    const CAMPOS = [['ok', 'Operacional'], ['atencao', 'Atenção'], ['critico', 'Crítico'], ['desconhecido', 'Sem dados'], ['destaque', 'Destaque (seleção e gráficos)']]
    const METRICAS = { conexoes: 'Conexões', conexoes_max: 'Máx. conexões', consultas_lentas: 'Consultas lentas', memoria_bytes: 'Memória', clientes: 'Clientes', fila_pendente: 'Fila pendente', jobs_falhos_1h: 'Jobs falhos (1h)', http_status: 'HTTP', terminais: 'Terminais ativos', terminais_fora: 'Terminais fora', minutos_sem_batida: 'Min. sem batida' }
    const ABAS = [['servicos', 'Serviços'], ['recursos', 'Recursos'], ['incidentes', 'Incidentes'], ['cores', 'Cores']]
    /** Recursos só aparece quando o servidor consegue ler containers ou processos (senão seria uma aba vazia). */
    const abas = () => ABAS.filter(([k]) => k !== 'recursos' || !st.rec || st.rec.containers.length || st.rec.processos.length)

    const $ = (s) => document.querySelector(s)
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]))
    const cv = (n) => `var(--c-${n})`

    const st = { d: null, rec: null, hist: [], horas: 6, sel: null, aba: 'servicos', piscando: {}, ant: {}, serieEm: null, graficos: [] }

    // ---- cores configuráveis (ficam no navegador) ----
    let cores = { ...PADRAO }
    try {
        const salvo = JSON.parse(localStorage.getItem('cadimov:monitoramento:cores') || '{}')
        for (const k in PADRAO) if (/^#[0-9a-f]{6}$/i.test(salvo[k] || '')) cores[k] = salvo[k]
    } catch (e) { /* storage bloqueado: usa o padrão */ }
    function aplicarCores() {
        for (const k in cores) document.documentElement.style.setProperty(`--c-${k}`, cores[k])
        try { localStorage.setItem('cadimov:monitoramento:cores', JSON.stringify(cores)) } catch (e) { /* vale só nesta sessão */ }
    }

    // ---- util ----
    const dh = (t, seg) => new Date(t).toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit', ...(seg ? { second: '2-digit' } : {}) })
    const hh = (t) => new Date(t).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })
    const nivelUso = (p) => (p >= 80 ? 'critico' : p >= 50 ? 'atencao' : 'ok')
    const ponto = (n, extra = '') => `<span class="ponto ${extra}" style="background:${cv(n)}"></span>`
    function duracao(ini, fim) {
        const min = Math.max(0, Math.round(((fim ? new Date(fim) : Date.now()) - new Date(ini)) / 60000))
        if (min < 60) return `${min} min`
        const h = Math.floor(min / 60)
        return h < 24 ? `${h} h ${min % 60} min` : `${Math.floor(h / 24)} d ${h % 24} h`
    }
    /** Latência em pt-BR: 1 casa abaixo de 100 ms, inteiro acima (41,6 ms · 270 ms). */
    const fms = (v) => (v === null ? '—' : `${v.toLocaleString('pt-BR', { minimumFractionDigits: v < 100 ? 1 : 0, maximumFractionDigits: v < 100 ? 1 : 0 })} ms`)
    /** Onde a coleta ficou parada entra um ponto vazio: o traço quebra ali em vez de uma reta que fingiria medições. */
    function comLacunas(p) {
        if (p.length < 3) return p
        const difs = p.slice(1).map((x, i) => x.t - p[i].t).sort((a, b) => a - b)
        const passo = difs[Math.floor(difs.length / 2)]
        return p.flatMap((x, i) => (i > 0 && x.t - p[i - 1].t > passo * 2.5 ? [{ t: p[i - 1].t + passo, v: null, s: 'ok', lac: true }, x] : [x]))
    }
    const pts = (serie) => (serie || []).map((p) => ({ t: new Date(p.em).getTime(), v: p.latencia_ms, s: p.status }))
    const disp = (p) => (p.length ? (p.filter((x) => x.s === 'ok').length / p.length) * 100 : null)
    const tip = $('#tip')
    function mostrarTip(html, ev) {
        tip.innerHTML = html
        tip.style.display = 'block'
        const w = tip.offsetWidth
        tip.style.left = `${Math.min(ev.clientX + 14, innerWidth - w - 8)}px`
        tip.style.top = `${ev.clientY + 14}px`
    }
    const esconderTip = () => { tip.style.display = 'none' }

    // ---- gráficos SVG ----
    function curva(xy) {
        let d = ''
        let aberto = false
        let ant = null
        for (const p of xy) {
            if (p.y === null) { aberto = false; ant = null; continue }
            if (!aberto || !ant) d += `M${p.x.toFixed(1)},${p.y.toFixed(1)}`
            else { const m = (ant.x + p.x) / 2; d += `C${m.toFixed(1)},${ant.y.toFixed(1)} ${m.toFixed(1)},${p.y.toFixed(1)} ${p.x.toFixed(1)},${p.y.toFixed(1)}` }
            aberto = true
            ant = p
        }
        return d
    }
    function faixas(p) {
        const passo = p.length > 1 ? (p[p.length - 1].t - p[0].t) / (p.length - 1) : 60000
        const f = []
        let a = null
        for (const x of p) {
            if (x.s === 'ok') { a = null; continue }
            if (!a) { a = { x1: x.t - passo / 2, x2: x.t + passo / 2, n: x.s }; f.push(a) } else { a.x2 = x.t + passo / 2; if (PIOR[x.s] > PIOR[a.n]) a.n = x.s }
        }
        return f
    }
    let uid = 0
    /** Gráfico de latência: grande (eixos, faixas de falha, incidentes) ou mini (sparkline). */
    function desenharLatencia(el, p, { grande, incidentes = [], statusAtual = 'ok' }) {
        if (grande) p = comLacunas(p)
        const w = el.clientWidth || 300
        const h = grande ? 288 : 56
        const m = grande ? { l: 52, r: 12, t: 14, b: 26 } : { l: 4, r: 4, t: 6, b: 2 }
        if (p.length < 2) { el.innerHTML = '<p style="text-align:center;color:var(--mudo);font-size:12px;margin:14px 0">Sem amostras</p>'; return }
        // Nenhuma resposta no período: eixo de latência não diz nada (só repetiria "1 ms"), o aviso diz.
        if (!p.some((x) => x.v !== null)) { el.innerHTML = `<p style="text-align:center;color:${cv('critico')};font-size:13px;margin:22px 0">Sem resposta em todo o período (${p.length} coletas com falha).</p>`; return }
        const t0 = p[0].t, t1 = p[p.length - 1].t, span = t1 - t0 || 1
        const max = Math.max(1, ...p.map((x) => x.v ?? 0)) * 1.12
        const X = (t) => m.l + ((t - t0) / span) * (w - m.l - m.r)
        const Y = (v) => m.t + (1 - v / max) * (h - m.t - m.b)
        const xy = p.map((x) => ({ x: X(x.t), y: x.v === null ? null : Y(x.v) }))
        const id = `g${++uid}`
        const linha = curva(xy)
        const base = h - m.b
        // Uma área por trecho contínuo: fechar tudo de uma vez desenharia uma cunha por cima do buraco sem coleta.
        const trechos = []
        let atual = null
        for (const q of xy) {
            if (q.y === null) { atual = null; continue }
            if (!atual) { atual = []; trechos.push(atual) }
            atual.push(q)
        }
        const areaPath = trechos.map((t) => `${curva(t)}L${t[t.length - 1].x},${base}L${t[0].x},${base}Z`).join('')
        let s = `<svg width="${w}" height="${h}"><defs>
            <linearGradient id="f${id}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" style="stop-color:${cv(grande ? 'destaque' : statusAtual)}" stop-opacity=".10"/><stop offset="1" style="stop-color:${cv(grande ? 'destaque' : statusAtual)}" stop-opacity=".10"/></linearGradient>
            <linearGradient id="s${id}" gradientUnits="userSpaceOnUse" x1="${m.l}" x2="${w - m.r}" y1="0" y2="0">${p.map((x) => `<stop offset="${((x.t - t0) / span).toFixed(4)}" style="stop-color:${cv(x.s)}"/>`).join('')}</linearGradient></defs>`
        if (grande) {
            for (let i = 0; i <= 4; i++) {
                const v = (max / 4) * i, y = Y(v)
                s += `<line x1="${m.l}" x2="${w - m.r}" y1="${y}" y2="${y}" stroke="#e2e8f0" stroke-dasharray="3 3"/><text x="${m.l - 8}" y="${y + 4}" text-anchor="end" font-size="11" fill="#64748b">${Math.round(v)} ms</text>`
            }
            const n = Math.max(2, Math.floor((w - m.l) / 110))
            for (let i = 0; i <= n; i++) {
                const t = t0 + (span / n) * i
                s += `<text x="${X(t)}" y="${h - 6}" text-anchor="${i === 0 ? 'start' : i === n ? 'end' : 'middle'}" font-size="11" fill="#64748b">${st.horas > 24 ? dh(t) : hh(t)}</text>`
            }
        }
        for (const f of faixas(p)) { const x1 = Math.max(m.l, X(f.x1)), x2 = Math.min(w - m.r, X(f.x2)); s += `<rect x="${x1}" y="${m.t}" width="${Math.max(2, x2 - x1)}" height="${base - m.t}" style="fill:${cv(f.n)}" opacity=".14"/>` }
        if (grande) {
            p.forEach((x, i) => {
                if (!x.lac) return
                const x1 = X(p[i - 1].t), x2 = X(p[i + 1].t)
                s += `<rect x="${x1}" y="${m.t}" width="${Math.max(2, x2 - x1)}" height="${base - m.t}" fill="#94a3b8" opacity=".12"/><text x="${(x1 + x2) / 2}" y="${m.t + 12}" text-anchor="middle" font-size="11" fill="#94a3b8">Sem coleta</text>`
            })
            for (const i of incidentes) {
                const t = new Date(i.aberto_em).getTime()
                if (t < t0 || t > t1) continue
                s += `<line x1="${X(t)}" x2="${X(t)}" y1="${m.t}" y2="${base}" stroke-dasharray="4 3" style="stroke:${cv(i.nivel)}"/><text x="${X(t) + 4}" y="${m.t + 10}" font-size="11" style="fill:${cv(i.nivel)}">Incidente</text>`
            }
        }
        s += `<path d="${areaPath}" fill="url(#f${id})"/><path d="${linha}" fill="none" stroke="url(#s${id})" stroke-width="${grande ? 2.4 : 1.8}" stroke-linejoin="round" stroke-linecap="round"/>`
        const r = grande ? 4 : 3
        p.forEach((x, i) => {
            const ultimo = i === p.length - 1
            if (x.s === 'ok' && !ultimo) return
            const cx = X(x.t), cy = x.v === null ? base : Y(x.v)
            s += `<circle cx="${cx}" cy="${cy}" r="${r + 2}" style="fill:${cv(x.s)}" opacity=".25"></circle><circle cx="${cx}" cy="${cy}" r="${r}" style="fill:${cv(x.s)}" stroke="#fff" stroke-width="1.5"/>`
        })
        s += `<line class="cur" y1="${m.t}" y2="${base}" stroke-dasharray="4 4" style="stroke:${cv(grande ? 'destaque' : statusAtual)}" visibility="hidden"/><circle class="cd" r="${grande ? 5 : 4}" fill="#fff" stroke-width="2" visibility="hidden" style="stroke:${cv(grande ? 'destaque' : statusAtual)}"/></svg>`
        el.innerHTML = s
        ligarHover(el, p.map((x) => X(x.t)), (i) => {
            const x = p[i]
            if (x.lac) return '<div class="mudo">Sem coleta neste intervalo</div>'
            return `<div style="font-weight:500">${dh(x.t, true)}</div><div style="margin:3px 0;color:var(--mudo);display:flex;gap:6px;align-items:center">${ponto(x.s)}${ROT[x.s]}</div><b>${x.v === null ? 'Sem resposta' : fms(x.v)}</b>`
        }, (i) => (p[i].v === null ? base : Y(p[i].v)))
    }
    /** Últimas coletas: 60 casas fixas, a mais recente à direita; cor = status, casa vazia = ainda sem coleta. */
    function desenharTira(el, p) {
        const N = 60, w = el.clientWidth || 300, h = 22, gap = 1.5
        const bw = Math.max(1, (w - gap * (N - 1)) / N)
        const rec = p.slice(-N), vazias = N - rec.length
        let s = `<svg width="${w}" height="${h}">`
        for (let i = 0; i < N; i++) {
            const x = rec[i - vazias]
            s += `<rect x="${(i * (bw + gap)).toFixed(2)}" y="0" width="${bw.toFixed(2)}" height="${h}" rx="1" ${x ? `style="fill:${cv(x.s)}" opacity="${x.s === 'ok' ? 0.78 : 1}"` : 'fill="#e5e7eb"'}/>`
        }
        el.innerHTML = `${s}<line class="cur" y1="0" y2="${h}" stroke="#111827" stroke-opacity=".5" visibility="hidden"/></svg>`
        const xs = rec.map((_, i) => (i + vazias) * (bw + gap) + bw / 2)
        if (!rec.length) return
        ligarHover(el, xs, (i) => `<div style="font-weight:500">${dh(rec[i].t, true)}</div><div style="margin:3px 0;color:var(--mudo);display:flex;gap:6px;align-items:center">${ponto(rec[i].s)}${ROT[rec[i].s]}</div><b>${rec[i].v === null ? 'Sem resposta' : fms(rec[i].v)}</b>`)
    }
    /** Histórico ao vivo de CPU/memória (acumulado no navegador). */
    function desenharRecursos(el, hist) {
        const w = el.clientWidth || 600, h = 224, m = { l: 44, r: 12, t: 10, b: 24 }
        if (hist.length < 2) { el.innerHTML = '<p style="text-align:center;color:var(--mudo);padding:30px 0">Coletando amostras… (uma a cada 30 s)</p>'; return }
        const t0 = hist[0].t, span = hist[hist.length - 1].t - t0 || 1
        const max = Math.max(10, ...hist.map((x) => Math.max(x.cpu, x.mem))) * 1.12
        const X = (t) => m.l + ((t - t0) / span) * (w - m.l - m.r)
        const Y = (v) => m.t + (1 - v / max) * (h - m.t - m.b)
        const base = h - m.b
        const serie = (k, cor, op) => {
            const xy = hist.map((x) => ({ x: X(x.t), y: Y(x[k]) }))
            const c = curva(xy)
            return `<path d="${c}L${xy[xy.length - 1].x},${base}L${xy[0].x},${base}Z" style="fill:${cv(cor)}" opacity="${op}"/><path d="${c}" fill="none" stroke-width="2" stroke-linecap="round" style="stroke:${cv(cor)}"/>`
        }
        let s = `<svg width="${w}" height="${h}">`
        for (let i = 0; i <= 4; i++) { const v = (max / 4) * i; s += `<line x1="${m.l}" x2="${w - m.r}" y1="${Y(v)}" y2="${Y(v)}" stroke="#e2e8f0" stroke-dasharray="3 3"/><text x="${m.l - 8}" y="${Y(v) + 4}" text-anchor="end" font-size="11" fill="#64748b">${Math.round(v)}%</text>` }
        const n = Math.max(2, Math.floor((w - m.l) / 110))
        for (let i = 0; i <= n; i++) { const t = t0 + (span / n) * i; s += `<text x="${X(t)}" y="${h - 6}" text-anchor="${i === 0 ? 'start' : i === n ? 'end' : 'middle'}" font-size="11" fill="#64748b">${new Date(t).toLocaleTimeString('pt-BR')}</text>` }
        s += `${serie('cpu', 'destaque', 0.18)}${serie('mem', 'atencao', 0.12)}<line class="cur" y1="${m.t}" y2="${base}" stroke="#94a3b8" stroke-dasharray="4 4" visibility="hidden"/></svg>`
        el.innerHTML = s
        ligarHover(el, hist.map((x) => X(x.t)), (i) => `<div style="font-weight:500">${new Date(hist[i].t).toLocaleTimeString('pt-BR')}</div><div style="margin-top:3px"><span class="ponto" style="background:${cv('destaque')}"></span> CPU (soma) <b style="display:inline">${hist[i].cpu.toFixed(1)}%</b></div><div><span class="ponto" style="background:${cv('atencao')}"></span> Memória (média) <b style="display:inline">${hist[i].mem.toFixed(1)}%</b></div>`)
    }
    function desenharBarras(el, dias) {
        const w = el.clientWidth || 300, h = 200, m = { l: 26, r: 6, t: 8, b: 24 }
        const max = Math.max(1, ...dias.map((d) => d.total))
        const bw = (w - m.l - m.r) / dias.length
        let s = `<svg width="${w}" height="${h}">`
        for (let i = 0; i <= max; i += Math.max(1, Math.ceil(max / 4))) { const y = m.t + (1 - i / max) * (h - m.t - m.b); s += `<line x1="${m.l}" x2="${w - m.r}" y1="${y}" y2="${y}" stroke="#e2e8f0" stroke-dasharray="3 3"/><text x="${m.l - 6}" y="${y + 4}" text-anchor="end" font-size="11" fill="#64748b">${i}</text>` }
        dias.forEach((d, i) => {
            const bh = (d.total / max) * (h - m.t - m.b)
            s += `<rect data-i="${i}" x="${m.l + i * bw + bw * 0.18}" y="${h - m.b - bh}" width="${bw * 0.64}" height="${Math.max(bh, d.total ? 2 : 0)}" rx="4" style="fill:${cv('critico')}"/><text x="${m.l + i * bw + bw / 2}" y="${h - 6}" text-anchor="middle" font-size="11" fill="#64748b">${esc(d.dia)}</text>`
        })
        el.innerHTML = `${s}</svg>`
        el.querySelectorAll('rect').forEach((r) => {
            r.addEventListener('mousemove', (ev) => mostrarTip(`<div style="font-weight:500">${esc(dias[r.dataset.i].dia)}</div><b>${dias[r.dataset.i].total} incidente(s)</b>`, ev))
            r.addEventListener('mouseleave', esconderTip)
        })
    }
    /** Tooltip + cursor vertical: acha a amostra mais próxima do mouse. */
    function ligarHover(el, xs, html, yDe) {
        const svg = el.querySelector('svg')
        const cur = svg.querySelector('.cur'), cd = svg.querySelector('.cd')
        svg.addEventListener('mousemove', (ev) => {
            const x = ev.clientX - svg.getBoundingClientRect().left
            let i = 0
            for (let k = 1; k < xs.length; k++) if (Math.abs(xs[k] - x) < Math.abs(xs[i] - x)) i = k
            cur.setAttribute('x1', xs[i]); cur.setAttribute('x2', xs[i]); cur.setAttribute('visibility', 'visible')
            if (cd && yDe) { cd.setAttribute('cx', xs[i]); cd.setAttribute('cy', yDe(i)); cd.setAttribute('visibility', 'visible') }
            mostrarTip(html(i), ev)
        })
        svg.addEventListener('mouseleave', () => {
            cur.setAttribute('visibility', 'hidden')
            if (cd) cd.setAttribute('visibility', 'hidden')
            esconderTip()
        })
    }
    const barra = (rotulo, pct, extra = '') => `<div><div class="barra-t"><span>${rotulo}</span><span style="font-weight:500;${pct >= 50 ? `color:${cv(nivelUso(pct))}` : ''}">${pct.toFixed(1)}%${extra ? ` <span style="font-weight:400">(${esc(extra)})</span>` : ''}</span></div><div class="barra"><i style="width:${Math.min(100, pct)}%;background:${cv(nivelUso(pct))}"></i></div></div>`

    // ---- render ----

    function renderTopo() {
        const d = st.d
        const sit = d?.situacao ?? 'desconhecido'
        const sv = d?.servicos ?? []
        const abertas = (d?.incidentes ?? []).filter((i) => !i.resolvido_em)
        const doNivel = sv.filter((s) => s.status === sit)
        const plural = (n, um, varios) => `${n} ${n === 1 ? um : varios}`
        const manchete = {
            ok: 'Tudo no ar.',
            atencao: doNivel.length === 1 ? `${doNivel[0].nome} em atenção.` : `${doNivel.length} serviços em atenção.`,
            critico: doNivel.length === 1 ? `${doNivel[0].nome} fora do ar.` : `${doNivel.length} serviços fora do ar.`,
            desconhecido: 'Sem coleta recente.',
        }[sit]
        $('#atualizadoEm').textContent = st.serieEm ? `atualizado ${st.serieEm.toLocaleTimeString('pt-BR')}` : ''
        const problemas = sv.filter((s) => s.status !== 'ok').slice(0, 5).map((s) => {
            const inc = abertas.find((i) => i.servico === s.servico)
            return `<li>${ponto(s.status)}<span><b>${esc(s.nome)}</b> <span class="mudo">${inc ? `${esc(String(inc.detalhe ?? ROT[s.status]).replace(/[.\s]+$/, ''))} · há ${duracao(inc.aberto_em, null)}` : ROT[s.status]}</span></span></li>`
        }).join('')
        const todas = Object.values(d?.series ?? {}).flat()
        const dispGeral = todas.length ? (todas.filter((x) => x.status === 'ok').length / todas.length) * 100 : null
        const lento = sv.filter((s) => s.latencia_ms !== null).reduce((m, s) => (!m || s.latencia_ms > m.latencia_ms ? s : m), null)
        $('#manchete').innerHTML = `<h1><i style="background:${cv(sit)}"></i>${esc(manchete)}</h1>
            ${sit === 'desconhecido' ? '<p class="aviso">O scheduler está rodando? (<code>php artisan schedule:work</code>)</p>' : ''}
            ${problemas ? `<ul class="problemas">${problemas}</ul>` : ''}
            <p class="resumo-linha"><span><b class="num">${sv.filter((s) => s.status === 'ok').length}</b> de <span class="num">${sv.length}</span> serviços operacionais</span>${dispGeral === null ? '' : `<span>disponibilidade <b class="num">${dispGeral.toFixed(1).replace('.', ',')}%</b> no período</span>`}${lento ? `<span>mais lento: ${esc(lento.nome)} <b class="num">${fms(lento.latencia_ms)}</b></span>` : ''}${abertas.length ? `<span><b class="num">${plural(abertas.length, 'incidente aberto', 'incidentes abertos')}</b></span>` : ''}</p>`
        $('#tabs').innerHTML = abas().map(([k, n]) => `<button type="button" data-aba="${k}" class="${st.aba === k ? 'on' : ''}">${n}${k === 'incidentes' && abertas.length ? `<span class="badge">${abertas.length}</span>` : ''}</button>`).join('')
    }
    function detalheHtml(s, p, up) {
        const lat = p.map((x) => x.v).filter((v) => v !== null)
        const ms = (v) => (v === null ? '—' : `${v.toFixed(0)} ms`)
        const media = lat.length ? lat.reduce((a, b) => a + b, 0) / lat.length : null
        return `<div class="det"><div class="det-topo"><span>Latência · ${esc(s.nome)}</span><span class="vivo"><span class="ponto pulsa" style="background:${cv('ok')}"></span>ao vivo${st.serieEm ? ` · ${st.serieEm.toLocaleTimeString('pt-BR')}` : ''}</span></div>${p.length === 0 ? '<p class="mudo">Sem amostras neste período.</p>' : `<div class="chart" id="grande"></div><p class="resumo"><span>mín <b class="num">${ms(lat.length ? Math.min(...lat) : null)}</b></span><span>média <b class="num">${ms(media)}</b></span><span>máx <b class="num">${ms(lat.length ? Math.max(...lat) : null)}</b></span><span>disponibilidade <b class="num">${up === null ? '—' : `${up.toFixed(1).replace('.', ',')}%`}</b></span><span class="num">${p.length} amostras</span></p>`}</div>`
    }
    /** Quem está com problema sobe pro topo (a ordem do config vale entre iguais): o crítico não fica escondido no meio da lista. */
    const porGravidade = (sv) => [...sv].sort((a, b) => (PIOR[b.status] ?? 0) - (PIOR[a.status] ?? 0))
    function htmlServicos() {
        const d = st.d
        if (!d) return '<p class="aviso">Carregando…</p>'
        const linhas = porGravidade(d.servicos).map((s) => {
            const p = pts(d.series[s.servico]), up = disp(p)
            const mets = Object.entries(s.metricas || {}).map(([n, v]) => `${esc(METRICAS[n] ?? n)} <b class="num">${n === 'memoria_bytes' ? `${(v / 1048576).toFixed(1)} MB` : esc(v)}</b>`).join(' · ')
            const aberta = st.sel === s.servico
            return `<div class="lin ${aberta ? 'aberta' : ''} ${st.piscando[s.servico] ? 'flash' : ''}" data-s="${esc(s.servico)}" style="--fl:${cv(st.piscando[s.servico] || 'ok')}"><span>${ponto(s.status, s.status !== 'ok' ? 'pulsa' : '')}</span><span class="nome">${esc(s.nome)}</span><span class="num lat" ${s.latencia_ms === null ? `style="color:${cv('critico')};font-size:13px"` : ''}>${s.latencia_ms === null ? 'sem resposta' : fms(s.latencia_ms)}</span><span class="num mudo">${up === null ? '—' : `${up.toFixed(1).replace('.', ',')}%`}</span><div class="chart tira" data-mini="${esc(s.servico)}"></div><span class="mets">${mets}</span></div>${aberta ? detalheHtml(s, p, up) : ''}`
        }).join('')
        const cartoes = porGravidade(d.servicos).map((s) => {
            const up = disp(pts(d.series[s.servico]))
            const mets = Object.entries(s.metricas || {}).map(([n, v]) => `<div><span>${esc(METRICAS[n] ?? n)}</span><b class="num">${n === 'memoria_bytes' ? `${(v / 1048576).toFixed(1)} MB` : esc(v)}</b></div>`).join('')
            return `<div class="cartao ${st.sel === s.servico ? 'aberta' : ''}" data-s="${esc(s.servico)}" style="--c:${cv(s.status)}"><div class="topo"><span>${esc(s.nome)}</span><small>${ponto(s.status, s.status !== 'ok' ? 'pulsa' : '')}${ROT[s.status]}</small></div><div class="meio"><b class="num">${s.latencia_ms === null ? '—' : fms(s.latencia_ms)}</b><small>${up === null ? '—' : `${up.toFixed(1).replace('.', ',')}% disp.`}</small></div><div class="chart" data-spark="${esc(s.servico)}"></div>${mets ? `<div class="mets">${mets}</div>` : ''}</div>`
        }).join('')
        return `<div class="cartoes">${cartoes}</div><div class="tabela"><div class="lin cab"><span></span><span>Serviço</span><span>Latência</span><span>Disp.</span><span>Últimas coletas</span><span>Métricas</span></div>${linhas}</div>`
    }
    function htmlRecursos() {
        const r = st.rec
        const cont = !r || !r.containers.length ? '<p style="text-align:center;color:var(--mudo)">Sem leitura (docker indisponível?)</p>' : r.containers.map((c) => `<div class="uso"><span class="nome" title="${esc(c.nome)}">${esc(c.nome)}</span>${barra('CPU', c.cpu_pct)}${barra('Mem.', c.mem_pct, c.mem_uso)}</div>`).join('')
        const proc = !r || !r.processos.length ? '<tr><td class="vazio" colspan="4">Sem leitura (fora de Linux?)</td></tr>' : r.processos.map((p) => `<tr><td style="color:var(--mudo)">${p.pid}</td><td class="mono" title="${esc(p.comando)}">${esc(p.comando)}</td><td style="width:110px">${barra('', p.cpu_pct)}</td><td style="width:110px">${barra('', p.mem_pct)}</td></tr>`).join('')
        return `<div style="display:flex;flex-direction:column;gap:16px"><div class="card"><h2>Containers · CPU e memória ao vivo</h2><div class="corpo"><div class="chart" id="recursos"></div></div></div><div class="cols2"><div class="card"><h2>Containers</h2><div class="corpo">${cont}</div></div><div class="card"><h2>Processos (host) · por CPU</h2><table><thead><tr><th>PID</th><th>Comando</th><th>CPU</th><th>Mem.</th></tr></thead><tbody>${proc}</tbody></table></div></div></div>`
    }
    function htmlIncidentes() {
        const inc = st.d?.incidentes ?? []
        const nomes = Object.fromEntries((st.d?.servicos ?? []).map((s) => [s.servico, s.nome]))
        const linhas = inc.length ? inc.map((i) => `<tr><td>${esc(nomes[i.servico] ?? i.servico)}</td><td><span style="display:flex;gap:6px;align-items:center">${ponto(i.nivel)}${ROT[i.nivel]}</span></td><td class="mono" title="${esc(i.detalhe)}">${esc(i.detalhe ?? '—')}</td><td>${dh(i.aberto_em)}</td><td>${duracao(i.aberto_em, i.resolvido_em)}</td><td>${i.resolvido_em ? `<span style="color:${cv('ok')}">Resolvido</span>` : `<b style="color:${cv('critico')}">Em andamento</b>`}</td></tr>`).join('') : '<tr><td class="vazio" colspan="6">Nenhum incidente registrado.</td></tr>'
        return `<div class="cols3"><div class="card"><h2>Incidentes recentes</h2><table><thead><tr><th>Serviço</th><th>Nível</th><th>Detalhe</th><th>Início</th><th>Duração</th><th>Situação</th></tr></thead><tbody>${linhas}</tbody></table></div><div class="card"><h2>Incidentes · 7 dias</h2><div class="corpo"><div class="chart" id="barras"></div></div></div></div>`
    }
    function htmlCores() {
        return `<div class="card"><h2><span>Cores do painel</span><span class="presets">${PRESETS.map(([n, c], i) => `<button type="button" data-preset="${i}"><span style="display:flex;gap:2px">${['ok', 'atencao', 'critico'].map((k) => `<span class="ponto" style="width:9px;height:9px;background:${c[k]}"></span>`).join('')}</span>${n}</button>`).join('')}<button type="button" data-preset="0">Restaurar</button></span></h2><div class="corpo cores"><div class="campos">${CAMPOS.map(([k, n]) => `<div><label for="cor-${k}">${n}</label><input type="color" id="cor-${k}" data-cor="${k}" value="${cores[k]}"> <small style="color:var(--mudo);text-transform:uppercase">${cores[k]}</small></div>`).join('')}</div><div class="previa"><small style="font-weight:600;letter-spacing:.05em;text-transform:uppercase;color:var(--mudo)">Prévia</small><div style="display:flex;gap:14px;flex-wrap:wrap;margin:10px 0">${['ok', 'atencao', 'critico', 'desconhecido'].map((n) => `<span style="display:flex;gap:6px;align-items:center">${ponto(n)}${ROT[n]}</span>`).join('')}</div><div style="display:flex;flex-direction:column;gap:12px">${barra('Uso baixo', 30)}${barra('Uso médio', 65)}${barra('Uso alto', 92)}</div><p style="font-size:12px;color:var(--mudo);margin-bottom:0">As cores ficam salvas neste navegador.</p></div></div></div>`
    }
    function renderConteudo() {
        $('#conteudo').innerHTML = { servicos: htmlServicos, recursos: htmlRecursos, incidentes: htmlIncidentes, cores: htmlCores }[st.aba]()
        desenhar()
    }
    function desenhar() {
        const d = st.d
        if (st.aba === 'servicos' && d) {
            document.querySelectorAll('[data-mini]').forEach((el) => {
                desenharTira(el, pts(d.series[el.dataset.mini]))
            })
            document.querySelectorAll('[data-spark]').forEach((el) => {
                const sv = d.servicos.find((x) => x.servico === el.dataset.spark)
                desenharLatencia(el, pts(d.series[el.dataset.spark]), { grande: false, statusAtual: sv?.status })
            })
            const g = $('#grande')
            if (g) desenharLatencia(g, pts(d.series[st.sel]), { grande: true, incidentes: d.incidentes.filter((i) => i.servico === st.sel) })
        }
        if (st.aba === 'recursos') desenharRecursos($('#recursos'), st.hist)
        if (st.aba === 'incidentes' && d) {
            const dias = Array.from({ length: 7 }, (_, i) => { const x = new Date(); x.setHours(0, 0, 0, 0); x.setDate(x.getDate() - (6 - i)); return { k: x.toDateString(), dia: x.toLocaleDateString('pt-BR', { weekday: 'short', day: '2-digit' }), total: 0 } })
            for (const i of d.incidentes) { const a = dias.find((x) => x.k === new Date(i.aberto_em).toDateString()); if (a) a.total++ }
            desenharBarras($('#barras'), dias)
        }
    }
    function render() { renderTopo(); if (st.aba !== 'cores') renderConteudo() }

    // ---- dados ----
    async function buscar(url) {
        const r = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
        if (!r.ok) throw new Error(r.status)
        return r.json()
    }
    async function carregarDados() {
        try {
            const d = await buscar(`/monitoramento/dados?horas=${st.horas}`)
            for (const s of d.servicos) {
                const antes = st.ant[s.servico]
                if (antes !== undefined && antes !== s.status) {
                    st.piscando[s.servico] = s.status
                    setTimeout(() => { delete st.piscando[s.servico]; if (st.aba === 'servicos') renderConteudo() }, 5000)
                }
                st.ant[s.servico] = s.status
            }
            st.d = d
            st.serieEm = new Date()
            st.sel = st.sel ?? porGravidade(d.servicos)[0]?.servico ?? null
            render()
        } catch (e) { /* tenta de novo no próximo ciclo */ }
    }
    async function carregarRecursos() {
        try {
            const r = await buscar('/monitoramento/recursos')
            st.rec = r
            if (r.containers.length) st.hist = [...st.hist.slice(-59), { t: Date.now(), cpu: r.containers.reduce((t, c) => t + c.cpu_pct, 0), mem: r.containers.reduce((t, c) => t + c.mem_pct, 0) / r.containers.length }]
            if (st.aba === 'recursos') renderConteudo()
            else renderTopo() // a aba Recursos pode ter surgido/sumido
        } catch (e) { /* idem */ }
    }
    let timerDados
    function agendar() {
        clearInterval(timerDados)
        timerDados = setInterval(carregarDados, st.horas > 6 ? 60000 : 10000)
    }

    // ---- eventos ----
    document.addEventListener('click', (ev) => {
        const aba = ev.target.closest('[data-aba]')
        if (aba) { st.aba = aba.dataset.aba; esconderTip(); renderTopo(); renderConteudo(); return }
        const srv = ev.target.closest('[data-s]')
        if (srv) { st.sel = srv.dataset.s; renderConteudo(); return }
        const pr = ev.target.closest('[data-preset]')
        if (pr) { cores = { ...PRESETS[+pr.dataset.preset][1] }; aplicarCores(); renderConteudo() }
    })
    document.addEventListener('input', (ev) => {
        const k = ev.target.dataset?.cor
        if (!k) return
        cores[k] = ev.target.value
        ev.target.nextElementSibling.textContent = ev.target.value
        aplicarCores()
    })
    $('#horas').addEventListener('change', (ev) => { st.horas = +ev.target.value; agendar(); carregarDados() })
    $('#atualizar').addEventListener('click', () => { carregarDados(); carregarRecursos() })
    let rz
    addEventListener('resize', () => { clearTimeout(rz); rz = setTimeout(desenhar, 150) })

    aplicarCores()
    renderTopo()
    renderConteudo()
    carregarDados()
    carregarRecursos()
    agendar()
    setInterval(carregarRecursos, 30000)
})()
</script>
@endverbatim
</body>
</html>
