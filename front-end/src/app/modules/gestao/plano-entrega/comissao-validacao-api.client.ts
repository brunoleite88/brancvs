import { Injectable } from '@angular/core';
import { Observable, map } from 'rxjs';
import { TenantV2ResourceApiBase } from 'src/app/v2/infra/tenant-v2-resource-api.base';
import { PlanejamentoJanelaElaboracao } from 'src/app/models/planejamento-janela-elaboracao.model';
import {
  ImpactoClassificacao,
  PlanoEntregaEntregaValidacao,
  StatusValidacaoEntrega,
} from 'src/app/models/plano-entrega-entrega-validacao.model';

export interface JanelaElaboracaoItem extends PlanejamentoJanelaElaboracao {
  planejamento_nome?: string;
  permite_elaboracao_agora?: boolean;
  permite_correcao_agora?: boolean;
  criado_por_nome?: string | null;
  resumo_planos?: { INCLUIDO: number; HOMOLOGANDO: number; ATIVO: number; TOTAL: number };
}

export interface JanelasAtivasResponse {
  planejamento: { id: string; nome: string; data_inicio: string; data_fim: string };
  possui_janelas_configuradas: boolean;
  janela_aberta: JanelaElaboracaoItem | null;
  janela_correcao: JanelaElaboracaoItem | null;
  janelas: JanelaElaboracaoItem[];
  permissoes?: { gerir_janelas: boolean; comissao_consultar: boolean; comissao_validar: boolean };
}

export interface CriterioObjetivoMeta {
  campo:
    | 'criterio_alinhamento_estrategico'
    | 'criterio_relevancia_meta'
    | 'criterio_exequibilidade'
    | 'criterio_clareza_indicador'
    | 'criterio_abrangencia_transversal';
  titulo: string;
  descricao: string;
  peso: number;
}

export interface EntregaComissaoItem {
  id: string;
  plano_entrega_id: string;
  descricao: string;
  descricao_entrega?: string | null;
  descricao_meta?: string | null;
  destinatario?: string | null;
  data_inicio: string;
  data_fim: string;
  prazo_texto?: string;
  meta: any;
  progresso_esperado: number;
  modelo_entrega?: string | null;
  homologado: boolean;
  status_validacao: StatusValidacaoEntrega;
  parecer_comissao?: string | null;
  impacto_score: number | null;
  impacto_classificacao: ImpactoClassificacao | null;
  validado_por_nome?: string | null;
  validado_at?: string | null;
  objetivos: Array<{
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
  }>;
  ultimo_criterios?: Record<string, number | null> | null;
  historico_validacoes: PlanoEntregaEntregaValidacao[];
}

export interface PlanoComissaoItem {
  id: string;
  numero?: number;
  nome: string;
  status: string;
  data_inicio: string;
  data_fim: string;
  prazo_texto?: string;
  unidade_id: string;
  unidade_sigla?: string;
  unidade_nome?: string;
  planejamento_id?: string | null;
  planejamento_nome?: string | null;
  janela_elaboracao_id: string;
  janela_titulo?: string | null;
  janela_status?: string | null;
  criador_nome?: string | null;
  resumo_entregas: { total: number; pendentes: number; aprovadas: number; devolvidas: number; rascunhos: number };
  entregas: EntregaComissaoItem[];
}

export interface ComissaoFilaResponse {
  resumo: {
    total_planos: number;
    planos_homologando: number;
    planos_incluido: number;
    planos_ativos: number;
    planos_legado: number;
    total_entregas: number;
    pendentes_analise: number;
    aprovadas: number;
    devolvidas_ressalva: number;
    rascunhos: number;
    score_medio_impacto: number | null;
  };
  criterios_objetivos: CriterioObjetivoMeta[];
  janelas: JanelaElaboracaoItem[];
  filtros_disponiveis: {
    unidades: Array<{ id: string; sigla: string; nome: string }>;
    objetivos: Array<{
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
  }>;
  };
  planos: PlanoComissaoItem[];
  permissoes: { gerir_janelas: boolean; comissao_consultar: boolean; comissao_validar: boolean };
}

@Injectable({ providedIn: 'root' })
export class ComissaoValidacaoApiClient extends TenantV2ResourceApiBase {
  protected readonly apiPath = '/api/v2';

  listarJanelas(filtros: Record<string, string> = {}): Observable<JanelaElaboracaoItem[]> {
    return this.http
      .get<{ success: boolean; data: JanelaElaboracaoItem[] }>(this.resourceUrl('/planejamento/janelas'), { params: filtros })
      .pipe(map((r) => r.data || []));
  }

  janelasAtivasPorPlanejamento(planejamentoId: string): Observable<JanelasAtivasResponse> {
    return this.http
      .get<{ success: boolean; data: JanelasAtivasResponse }>(
        this.resourceUrl(`/planejamento/${planejamentoId}/janelas-ativas`)
      )
      .pipe(map((r) => r.data));
  }

  criarJanela(payload: Partial<PlanejamentoJanelaElaboracao>): Observable<JanelaElaboracaoItem[]> {
    return this.http
      .post<{ success: boolean; data: JanelaElaboracaoItem[] }>(this.resourceUrl('/planejamento/janelas'), payload)
      .pipe(map((r) => r.data || []));
  }

  atualizarJanela(id: string, payload: Partial<PlanejamentoJanelaElaboracao>): Observable<JanelaElaboracaoItem[]> {
    return this.http
      .put<{ success: boolean; data: JanelaElaboracaoItem[] }>(this.resourceUrl(`/planejamento/janelas/${id}`), payload)
      .pipe(map((r) => r.data || []));
  }

  excluirJanela(id: string): Observable<void> {
    return this.http
      .delete<{ success: boolean }>(this.resourceUrl(`/planejamento/janelas/${id}`))
      .pipe(map(() => undefined));
  }

  obterFilaComissao(filtros: Record<string, string> = {}): Observable<ComissaoFilaResponse> {
    const cleanParams: Record<string, string> = {};
    Object.entries(filtros).forEach(([k, v]) => {
      if (v !== undefined && v !== null && String(v).trim() !== '') {
        cleanParams[k] = String(v).trim();
      }
    });
    return this.http
      .get<{ success: boolean; data: ComissaoFilaResponse }>(this.resourceUrl('/plano-entrega/comissao/fila'), {
        params: cleanParams,
      })
      .pipe(map((r) => r.data));
  }

  validarEntrega(
    entregaId: string,
    payload: {
      decisao: 'APROVAR' | 'DEVOLVER_RESSALVA';
      criterio_alinhamento_estrategico: number;
      criterio_relevancia_meta: number;
      criterio_exequibilidade: number;
      criterio_clareza_indicador: number;
      criterio_abrangencia_transversal: number;
      parecer?: string | null;
      ressalvas?: string | null;
    }
  ): Observable<{
    entrega_id: string;
    status_validacao: StatusValidacaoEntrega;
    homologado: boolean;
    impacto_score: number;
    impacto_classificacao: ImpactoClassificacao;
    plano_status: string;
  }> {
    return this.http
      .post<{ success: boolean; data: any }>(
        this.resourceUrl(`/plano-entrega/comissao/entrega/${entregaId}/validar`),
        payload
      )
      .pipe(map((r) => r.data));
  }

  submeterPlano(
    planoId: string,
    payload: { justificativa?: string; respostas?: Record<string, string> }
  ): Observable<{ plano_id: string; status: string; entregas_enviadas: number }> {
    return this.http
      .post<{ success: boolean; data: any }>(
        this.resourceUrl(`/plano-entrega/comissao/plano/${planoId}/submeter`),
        payload
      )
      .pipe(map((r) => r.data));
  }

  historicoEntrega(entregaId: string): Observable<PlanoEntregaEntregaValidacao[]> {
    return this.http
      .get<{ success: boolean; data: PlanoEntregaEntregaValidacao[] }>(
        this.resourceUrl(`/plano-entrega/comissao/entrega/${entregaId}/historico`)
      )
      .pipe(map((r) => r.data || []));
  }
}
