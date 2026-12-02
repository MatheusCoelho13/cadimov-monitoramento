import { useCallback, useEffect, useRef, useState } from 'react'
import { toast } from 'sonner'
import { Area, AreaChart, CartesianGrid, XAxis, YAxis } from 'recharts'
import { ActivityIcon, RefreshCwIcon } from 'lucide-react'
import { PageHeaderBanner } from '@/components/page-header-banner'
import { Button } from '@/components/ui/button'
import { ChartContainer, ChartTooltip, ChartTooltipContent, type ChartConfig } from '@/components/ui/chart'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { useAuth } from '@/contexts/AuthContext'
import { usePageTitle } from '@/hooks/use-page-title'
import { avisarFalhaAoCarregar } from '@/lib/falha-carregamento'
import { getMonitoramento, getRecursosMonitoramento, getSerieMonitoramento, listIncidentesMonitoramento } from '@/lib/monitoramento-api'
import type { EstadoMonitoramento, IncidenteMonitoramento, NivelMonitoramento, PontoSerie, RecursosMonitoramento } from '@/types/monitoramento'

const ATUALIZA_A_CADA_MS = 30_000
const SERIE_A_CADA_MS = 10_000

const ROTULO: Record<NivelMonitoramento | 'desconhecido', string> = {
  ok: 'Operacional',
  atencao: 'Atenção',
  critico: 'Crítico',
  desconhecido: 'Sem dados',
}
const COR: Record<NivelMonitoramento | 'desconhecido', string> = {
  ok: 'bg-emerald-500',
  atencao: 'bg-amber-500',
  critico: 'bg-red-500',
  desconhecido: 'bg-slate-400',
}
const PIOR: Record<NivelMonitoramento, number> = { ok: 0, atencao: 1, critico: 2 }
const NOME_METRICA: Record<string, string> = {
  conexoes: 'Conexões',
  conexoes_max: 'Máx. conexões',
  consultas_lentas: 'Consultas lentas',
  memoria_bytes: 'Memória',
  clientes: 'Clientes',
  fila_pendente: 'Fila pendente',
  jobs_falhos_1h: 'Jobs falhos (1h)',
  http_status: 'HTTP',
  terminais: 'Terminais ativos',
  terminais_fora: 'Terminais fora',
  minutos_sem_batida: 'Min. sem batida',
}
const PERIODOS = [{ horas: 1, rotulo: 'Última hora' }, { horas: 6, rotulo: 'Últimas 6 h' }, { horas: 24, rotulo: 'Últimas 24 h' }, { horas: 168, rotulo: 'Últimos 7 dias' }]

const chartConfig = { latencia_ms: { label: 'Latência (ms)', color: '#6366f1' } } satisfies ChartConfig

function formatarMetrica(nome: string, valor: number): string {
  return nome === 'memoria_bytes' ? `${(valor / 1024 / 1024).toFixed(1)} MB` : String(valor)
}

// Mesmas faixas visuais do resto da página: sem limiar fixo de alerta aqui, é só leitura.
const corDoUso = (pct: number) => (pct >= 80 ? 'text-red-600' : pct >= 50 ? 'text-amber-600' : 'text-muted-foreground')

export function MonitoramentoPage() {
  usePageTitle('Monitoramento')
  const { session } = useAuth()
  const [estado, setEstado] = useState<EstadoMonitoramento | null>(null)
  const [incidentes, setIncidentes] = useState<IncidenteMonitoramento[]>([])
  const [selecionado, setSelecionado] = useState<string | null>(null)
  const [horas, setHoras] = useState(6)
  const [serie, setSerie] = useState<PontoSerie[]>([])
  const [carregando, setCarregando] = useState(false)
  const [recursos, setRecursos] = useState<RecursosMonitoramento | null>(null)
  const anterior = useRef<Record<string, NivelMonitoramento>>({})

  const carregar = useCallback(async () => {
    if (!session) return
    setCarregando(true)
    try {
      const [novo, lista, cargaDeRecursos] = await Promise.all([getMonitoramento(), listIncidentesMonitoramento(), getRecursosMonitoramento()])
      // Notificação na tela: avisa quando um serviço piora desde a última leitura.
      for (const s of novo.servicos) {
        const antes = anterior.current[s.servico]
        if (antes !== undefined && PIOR[s.status] > PIOR[antes]) {
          toast[s.status === 'critico' ? 'error' : 'warning'](`${s.nome}: ${ROTULO[s.status]}`, { id: `mon-${s.servico}` })
        }
        anterior.current[s.servico] = s.status
      }
      setEstado(novo)
      setIncidentes(lista)
      setRecursos(cargaDeRecursos)
      setSelecionado((atual) => atual ?? novo.servicos[0]?.servico ?? null)
    } catch (err) {
      avisarFalhaAoCarregar()(err)
    } finally {
      setCarregando(false)
    }
  }, [session])

  useEffect(() => {
    void carregar()
    const timer = setInterval(() => void carregar(), ATUALIZA_A_CADA_MS)
    return () => clearInterval(timer)
  }, [carregar])

  // Gráfico em tempo real: repolla a série sozinho (a coleta no backend é de 1/min, então 10 s já pega a amostra nova quase na hora).
  useEffect(() => {
    if (!selecionado) return
    const buscar = () => getSerieMonitoramento(selecionado, horas).then((r) => setSerie(r.pontos)).catch(() => {}) // ponytail: falha silenciosa, o poll principal já avisa
    void buscar()
    const timer = setInterval(buscar, SERIE_A_CADA_MS)
    return () => clearInterval(timer)
  }, [selecionado, horas])

  const situacao = estado?.situacao ?? 'desconhecido'
  const nomes = Object.fromEntries((estado?.servicos ?? []).map((s) => [s.servico, s.nome]))
  const dados = serie.map((p) => ({ ...p, hora: new Date(p.em).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' }) }))

  return (
    <div className="flex flex-col gap-4">
      <PageHeaderBanner
        icon={<ActivityIcon className="size-5" />}
        title="Monitoramento"
        description="Saúde em tempo real de API, banco, filas, arquivos, DNS e e-mail. Atualiza a cada 30 s."
        action={
          <Button size="sm" variant="outline" className="bg-white/10 border-white/30 text-white hover:bg-white/20" onClick={() => void carregar()} disabled={carregando}>
            <RefreshCwIcon className="size-3.5" />
            Atualizar
          </Button>
        }
      />

      <div className="flex items-center gap-2 rounded-xl border bg-card p-4">
        <span className={`size-3 rounded-full ${COR[situacao]}`} aria-hidden />
        <span className="font-semibold">Situação geral: {ROTULO[situacao]}</span>
        {situacao === 'desconhecido' && <span className="text-sm text-muted-foreground">(sem coleta recente — o scheduler está rodando?)</span>}
      </div>

      <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        {estado?.servicos.map((s) => (
          <button
            key={s.servico}
            type="button"
            onClick={() => setSelecionado(s.servico)}
            className={`rounded-xl border bg-card p-4 text-left transition hover:shadow-sm ${selecionado === s.servico ? 'ring-2 ring-indigo-500' : ''}`}
          >
            <div className="flex items-center justify-between gap-2">
              <span className="font-medium">{s.nome}</span>
              <span className="flex items-center gap-1.5 text-xs text-muted-foreground">
                <span className={`size-2.5 rounded-full ${COR[s.status]}`} aria-hidden />
                {ROTULO[s.status]}
              </span>
            </div>
            <div className="mt-2 text-2xl font-semibold tabular-nums">{s.latencia_ms === null ? '—' : `${s.latencia_ms} ms`}</div>
            <dl className="mt-2 space-y-0.5 text-xs text-muted-foreground">
              {Object.entries(s.metricas).map(([nome, valor]) => (
                <div key={nome} className="flex justify-between">
                  <dt>{NOME_METRICA[nome] ?? nome}</dt>
                  <dd className="tabular-nums">{formatarMetrica(nome, valor)}</dd>
                </div>
              ))}
            </dl>
          </button>
        ))}
      </div>

      {selecionado && (
        <section className="rounded-xl border bg-card p-4" aria-label="Gráfico de latência">
          <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
            <h2 className="font-semibold">Latência · {nomes[selecionado] ?? selecionado}</h2>
            <Select value={String(horas)} onValueChange={(v) => setHoras(Number(v))}>
              <SelectTrigger className="w-44"><SelectValue /></SelectTrigger>
              <SelectContent>
                {PERIODOS.map((p) => <SelectItem key={p.horas} value={String(p.horas)}>{p.rotulo}</SelectItem>)}
              </SelectContent>
            </Select>
          </div>
          {dados.length === 0 ? (
            <p className="py-8 text-center text-sm text-muted-foreground">Sem amostras neste período.</p>
          ) : (
            <ChartContainer config={chartConfig} className="h-64 w-full">
              <AreaChart data={dados}>
                <CartesianGrid vertical={false} />
                <XAxis dataKey="hora" tickLine={false} axisLine={false} minTickGap={32} />
                <YAxis tickLine={false} axisLine={false} width={48} unit=" ms" />
                <ChartTooltip content={<ChartTooltipContent />} />
                <Area dataKey="latencia_ms" type="monotone" stroke="var(--color-latencia_ms)" fill="var(--color-latencia_ms)" fillOpacity={0.15} connectNulls={false} />
              </AreaChart>
            </ChartContainer>
          )}
        </section>
      )}

      <section className="grid gap-4 lg:grid-cols-2" aria-label="Uso de CPU e memória">
        <div className="rounded-xl border bg-card">
          <h2 className="border-b p-4 font-semibold">Containers</h2>
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Serviço</TableHead>
                <TableHead>CPU</TableHead>
                <TableHead>Memória</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {(recursos?.containers.length ?? 0) === 0 && (
                <TableRow><TableCell colSpan={3} className="py-6 text-center text-muted-foreground">Sem leitura (docker indisponível?)</TableCell></TableRow>
              )}
              {recursos?.containers.map((c) => (
                <TableRow key={c.container}>
                  <TableCell>{c.nome}</TableCell>
                  <TableCell className={`tabular-nums ${corDoUso(c.cpu_pct)}`}>{c.cpu_pct.toFixed(1)}%</TableCell>
                  <TableCell className={`tabular-nums ${corDoUso(c.mem_pct)}`}>{c.mem_pct.toFixed(1)}% <span className="text-xs text-muted-foreground">({c.mem_uso})</span></TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>

        <div className="rounded-xl border bg-card">
          <h2 className="border-b p-4 font-semibold">Processos (host) · por CPU</h2>
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>PID</TableHead>
                <TableHead>Comando</TableHead>
                <TableHead>CPU</TableHead>
                <TableHead>Mem.</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {(recursos?.processos.length ?? 0) === 0 && (
                <TableRow><TableCell colSpan={4} className="py-6 text-center text-muted-foreground">Sem leitura (fora de Linux?)</TableCell></TableRow>
              )}
              {recursos?.processos.map((p) => (
                <TableRow key={p.pid}>
                  <TableCell className="tabular-nums text-muted-foreground">{p.pid}</TableCell>
                  <TableCell className="max-w-72 truncate font-mono text-xs" title={p.comando}>{p.comando}</TableCell>
                  <TableCell className={`tabular-nums ${corDoUso(p.cpu_pct)}`}>{p.cpu_pct.toFixed(1)}%</TableCell>
                  <TableCell className={`tabular-nums ${corDoUso(p.mem_pct)}`}>{p.mem_pct.toFixed(1)}%</TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>
      </section>

      <section className="rounded-xl border bg-card" aria-label="Incidentes">
        <h2 className="border-b p-4 font-semibold">Incidentes recentes</h2>
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Serviço</TableHead>
              <TableHead>Nível</TableHead>
              <TableHead>Detalhe</TableHead>
              <TableHead>Início</TableHead>
              <TableHead>Fim</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {incidentes.length === 0 && (
              <TableRow><TableCell colSpan={5} className="py-6 text-center text-muted-foreground">Nenhum incidente registrado.</TableCell></TableRow>
            )}
            {incidentes.map((i) => (
              <TableRow key={i.id}>
                <TableCell>{nomes[i.servico] ?? i.servico}</TableCell>
                <TableCell><span className="flex items-center gap-1.5"><span className={`size-2.5 rounded-full ${COR[i.nivel]}`} aria-hidden />{ROTULO[i.nivel]}</span></TableCell>
                <TableCell>{i.detalhe ?? '—'}</TableCell>
                <TableCell>{new Date(i.aberto_em).toLocaleString('pt-BR')}</TableCell>
                <TableCell>{i.resolvido_em ? new Date(i.resolvido_em).toLocaleString('pt-BR') : <strong>Em andamento</strong>}</TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </section>
    </div>
  )
}
