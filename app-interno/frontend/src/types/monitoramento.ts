export type NivelMonitoramento = 'ok' | 'atencao' | 'critico'

export type ServicoMonitorado = {
  servico: string
  nome: string
  status: NivelMonitoramento
  latencia_ms: number | null
  metricas: Record<string, number>
  coletado_em: string
}

export type IncidenteMonitoramento = {
  id: number
  servico: string
  nivel: Exclude<NivelMonitoramento, 'ok'>
  detalhe: string | null
  aberto_em: string
  resolvido_em: string | null
}

export type EstadoMonitoramento = {
  situacao: NivelMonitoramento | 'desconhecido'
  servicos: ServicoMonitorado[]
  incidentes_abertos: IncidenteMonitoramento[]
}

export type PontoSerie = { em: string; latencia_ms: number | null; status: NivelMonitoramento }

export type ContainerRecurso = { container: string; nome: string; cpu_pct: number; mem_pct: number; mem_uso: string }
export type ProcessoRecurso = { pid: number; cpu_pct: number; mem_pct: number; comando: string }
export type RecursosMonitoramento = { containers: ContainerRecurso[]; processos: ProcessoRecurso[] }
