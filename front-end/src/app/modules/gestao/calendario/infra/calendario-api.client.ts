import { Injectable } from '@angular/core';
import { Observable, map } from 'rxjs';
import { TenantV2ResourceApiBase } from 'src/app/v2/infra/tenant-v2-resource-api.base';

export type CalendarioEscopo = 'SETORIAL' | 'INDIVIDUAL';
export type CalendarioTipo = 'ACAO' | 'PROJETO' | 'TAREFA' | 'CORREGEDORIA';
export type CalendarioPrecisao = 'EXATA' | 'MES_APROXIMADO';

export interface CalendarioUnidadeOption {
  id: string;
  sigla: string;
  nome: string;
  vinculada: boolean;
}

export interface CalendarioEvento {
  id: string;
  tipo: CalendarioTipo;
  subtipo: string;
  precisao: CalendarioPrecisao;
  data_iso: string | null;
  hora: string | null;
  mes_referencia: string;
  prazo_label: string;
  titulo: string;
  descricao: string;
  unidade_sigla: string;
  responsavel_nome: string | null;
  status: string;
  progresso: number | null;
  atrasado: boolean;
  concluido: boolean;
  codigo_ref: string | null;
  origem_id: string;
  rota: string[];
  query_params: Record<string, string>;
}

export interface CalendarioResumo {
  total_periodo: number;
  datas_fixas: number;
  mes_aproximado: number;
  atrasados: number;
  por_tipo: Record<CalendarioTipo, number>;
}

export interface CalendarioResponse {
  escopo: CalendarioEscopo;
  data_inicio: string;
  data_fim: string;
  unidade_selecionada_id: string | null;
  unidades_disponiveis: CalendarioUnidadeOption[];
  pode_ver_setorial: boolean;
  resumo: CalendarioResumo;
  eventos: CalendarioEvento[];
}

export interface CalendarioFiltrosPayload {
  escopo: CalendarioEscopo;
  data_inicio: string;
  data_fim: string;
  unidade_id?: string;
  incluir_subordinadas?: boolean;
  tipos?: CalendarioTipo[];
  busca?: string;
}

@Injectable()
export class CalendarioApiClient extends TenantV2ResourceApiBase {
  protected readonly apiPath = '/api/v2/calendario';

  obterCalendario(filtros: CalendarioFiltrosPayload): Observable<CalendarioResponse> {
    const params: Record<string, string> = {
      escopo: filtros.escopo,
      data_inicio: filtros.data_inicio,
      data_fim: filtros.data_fim,
    };

    if (filtros.unidade_id) {
      params['unidade_id'] = filtros.unidade_id;
    }
    if (filtros.incluir_subordinadas) {
      params['incluir_subordinadas'] = '1';
    }
    if (filtros.tipos?.length) {
      params['tipos'] = filtros.tipos.join(',');
    }
    if (filtros.busca && filtros.busca.trim() !== '') {
      params['busca'] = filtros.busca.trim();
    }

    return this.http
      .get<{ success: boolean; data: CalendarioResponse }>(this.resourceUrl(), { params })
      .pipe(map((r) => r.data));
  }
}
