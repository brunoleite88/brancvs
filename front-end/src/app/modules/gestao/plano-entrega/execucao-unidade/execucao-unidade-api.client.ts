import { Injectable } from '@angular/core';
import { Observable, map } from 'rxjs';
import { TenantV2ResourceApiBase } from 'src/app/v2/infra/tenant-v2-resource-api.base';

export type StatusExecucao = 'NAO_INICIADO' | 'EM_ANDAMENTO' | 'CONCLUIDO' | 'BLOQUEADO';

export type FiltroSituacaoExecucao =
  | 'TODAS'
  | 'SEM_CHECKIN'
  | 'ATRASADAS'
  | 'EM_ANDAMENTO'
  | 'CONCLUIDAS';

export interface UnidadeDisponivelItem {
  id: string;
  sigla: string;
  nome: string;
  vinculada: boolean;
}

export interface ResponsavelDisponivelItem {
  id: string;
  nome: string;
  apelido: string;
  unidade_sigla: string;
}

export interface ObjetivoEntregaResumo {
  id: string;
  nome: string;
  integra_okr: boolean;
  eixo?: string | null;
  eixo_cor?: string | null;
  pilar_bsc?: string | null;
  pilar_bsc_cor?: string | null;
  objetivo_pai?: string | null;
  periodicidade?: string | null;
  meta_final?: number | null;
  unidade_medida?: string | null;
  ano_meta_final?: number | null;
}

export interface ChecklistItemExecucao {
  id?: string;
  texto: string;
  checked?: boolean;
}

export interface EntregaExecucaoItem {
  id: string;
  plano_entrega_id: string;
  plano_numero?: number | null;
  plano_nome: string;
  plano_status: string;
  unidade_id: string;
  unidade_sigla: string;
  unidade_nome: string;
  responsavel_id: string | null;
  responsavel_nome: string | null;
  delegada_para_mim: boolean;
  pode_delegar: boolean;
  descricao: string;
  descricao_entrega: string;
  descricao_meta: string;
  destinatario: string;
  data_inicio: string;
  data_fim: string | null;
  prazo_texto?: string;
  pode_ajustar_prazo?: boolean;
  tipo_indicador: 'PORCENTAGEM' | 'QUANTIDADE' | 'VALOR' | 'QUALITATIVO' | string;
  lista_qualitativos: Array<{ key: any; value: string }>;
  meta: any;
  meta_valor: number | null;
  realizado: any;
  realizado_valor: number | null;
  progresso_esperado: number;
  progresso_realizado: number;
  checklist: ChecklistItemExecucao[];
  etiquetas: any[];
  objetivos: ObjetivoEntregaResumo[];
  status_validacao: string;
  ultimo_progresso_at: string | null;
  ultimo_registro_execucao: string | null;
  ultima_evidencia_sei: string | null;
  ultimo_link_evidencia: string | null;
  ultimo_status_execucao: StatusExecucao;
  ultimo_usuario_nome: string | null;
  dias_sem_atualizar: number | null;
  sem_checkin_mes: boolean;
  atrasada: boolean;
  vence_em_breve: boolean;
  pode_editar: boolean;
}

export interface ResumoExecucaoUnidade {
  total_entregas: number;
  progresso_medio: number;
  concluidas: number;
  em_andamento: number;
  atrasadas: number;
  vence_em_breve: number;
  sem_checkin_mes: number;
  minhas_acoes: number;
}

export interface PlanoExecucaoResumo {
  id: string;
  numero?: number | null;
  nome: string;
  status: string;
  unidade_id: string;
  unidade_sigla: string;
  unidade_nome: string;
  data_inicio: string | null;
  data_fim: string | null;
  total_entregas: number;
  entregas_com_registro: number;
  entregas_sem_registro: number;
  progresso_medio: number;
  pode_concluir: boolean;
  pode_cancelar_conclusao: boolean;
}

export interface PainelExecucaoResponse {
  unidade_selecionada_id: string | null;
  unidades_disponiveis: UnidadeDisponivelItem[];
  planos: PlanoExecucaoResumo[];
  responsaveis_disponiveis: ResponsavelDisponivelItem[];
  resumo: ResumoExecucaoUnidade;
  entregas: EntregaExecucaoItem[];
  permissoes: {
    escopo_global: boolean;
    pode_registrar_checkin: boolean;
    pode_delegar: boolean;
    pode_ajustar_prazo?: boolean;
  };
}

export interface CheckinItemPayload {
  entrega_id: string;
  progresso_realizado?: number | null;
  realizado_valor?: any;
  registro_execucao: string;
  processo_sei?: string | null;
  link_evidencia?: string | null;
  status_execucao?: StatusExecucao | null;
  checklist?: ChecklistItemExecucao[] | null;
  data_progresso?: string | null;
}

export interface CheckinResultadoItem {
  entrega_id: string;
  progresso_id: string;
  progresso_realizado: number;
  realizado: any;
  status_execucao: StatusExecucao;
  processo_sei: string | null;
  link_evidencia: string | null;
  ultimo_progresso_at: string;
}

export interface AjustePrazoPayload {
  prazo_texto?: string | null;
  data_fim?: string | null;
  justificativa?: string | null;
  processo_sei?: string | null;
}

export interface AjustePrazoResultado {
  entrega_id: string;
  prazo_anterior: string;
  prazo_texto: string;
  data_fim_anterior: string | null;
  data_fim: string;
  sgpe_iniciativas_atualizadas: number;
  alterado: boolean;
}

export interface HistoricoExecucaoItem {
  id: string;
  data_progresso: string | null;
  usuario_nome: string;
  progresso_realizado: number;
  progresso_esperado: number;
  meta: any;
  realizado: any;
  realizado_valor: number | null;
  meta_valor: number | null;
  registro_execucao: string | null;
  processo_sei: string | null;
  link_evidencia: string | null;
  status_execucao: StatusExecucao;
}

@Injectable({ providedIn: 'root' })
export class ExecucaoUnidadeApiClient extends TenantV2ResourceApiBase {
  protected readonly apiPath = '/api/v2/plano-entrega';

  obterPainelExecucao(filtros: {
    unidade_id?: string;
    incluir_subordinadas?: boolean;
    filtro_situacao?: FiltroSituacaoExecucao | string;
    busca?: string;
    status_plano?: string;
    responsavel_id?: string;
  } = {}): Observable<PainelExecucaoResponse> {
    const params: Record<string, string> = {};
    if (filtros.unidade_id) params['unidade_id'] = filtros.unidade_id;
    if (filtros.incluir_subordinadas) params['incluir_subordinadas'] = 'true';
    if (filtros.filtro_situacao) params['filtro_situacao'] = filtros.filtro_situacao;
    if (filtros.busca && filtros.busca.trim()) params['busca'] = filtros.busca.trim();
    if (filtros.status_plano) params['status_plano'] = filtros.status_plano;
    if (filtros.responsavel_id) params['responsavel_id'] = filtros.responsavel_id;

    return this.http
      .get<{ success: boolean; data: PainelExecucaoResponse }>(
        this.resourceUrl('/minha-unidade/execucao'),
        { params }
      )
      .pipe(map((r) => r.data));
  }

  delegarResponsavel(
    entregaId: string,
    responsavelId: string | null
  ): Observable<{ entrega_id: string; responsavel_id: string | null; responsavel_nome: string | null }> {
    return this.http
      .patch<{ success: boolean; data: { entrega_id: string; responsavel_id: string | null; responsavel_nome: string | null } }>(
        this.resourceUrl(`/minha-unidade/entrega/${entregaId}/responsavel`),
        { responsavel_id: responsavelId }
      )
      .pipe(map((r) => r.data));
  }

  registrarCheckinLote(itens: CheckinItemPayload[]): Observable<CheckinResultadoItem[]> {
    return this.http
      .post<{ success: boolean; data: CheckinResultadoItem[] }>(
        this.resourceUrl('/minha-unidade/execucao/checkin'),
        { itens }
      )
      .pipe(map((r) => r.data || []));
  }

  ajustarPrazo(entregaId: string, payload: AjustePrazoPayload): Observable<AjustePrazoResultado> {
    return this.http
      .patch<{ success: boolean; data: AjustePrazoResultado }>(
        this.resourceUrl(`/entrega/${entregaId}/prazo`),
        payload
      )
      .pipe(map((r) => r.data));
  }

  listarHistoricoEntrega(entregaId: string): Observable<HistoricoExecucaoItem[]> {
    return this.http
      .get<{ success: boolean; data: HistoricoExecucaoItem[] }>(
        this.resourceUrl(`/minha-unidade/entrega/${entregaId}/historico`)
      )
      .pipe(map((r) => r.data || []));
  }
}
