import { apiRequest } from '@/lib/api-client'
import type { EstadoMonitoramento, IncidenteMonitoramento, PontoSerie, RecursosMonitoramento } from '@/types/monitoramento'

export function getMonitoramento() {
  return apiRequest<EstadoMonitoramento>('/monitoramento')
}

export function getSerieMonitoramento(servico: string, horas: number) {
  return apiRequest<{ pontos: PontoSerie[] }>(`/monitoramento/${servico}/serie?horas=${horas}`)
}

export function listIncidentesMonitoramento() {
  return apiRequest<IncidenteMonitoramento[]>('/monitoramento/incidentes')
}

export function getRecursosMonitoramento() {
  return apiRequest<RecursosMonitoramento>('/monitoramento/recursos')
}
