import { Injectable } from '@angular/core';
import { Observable, map } from 'rxjs';
import { TenantV2ResourceApiBase } from 'src/app/v2/infra/tenant-v2-resource-api.base';

export type KpiPolaridade = 'MAIOR_MELHOR' | 'MENOR_MELHOR';
export type KpiPeriodicidade = 'MENSAL' | 'TRIMESTRAL' | 'SEMESTRAL' | 'ANUAL';
export type KpiFarol = 'NO_ALVO' | 'ATENCAO' | 'CRITICO' | 'SEM_MEDICAO';

export interface KpiKrResumoItem {
  id: string;
  codigo: string;
  nome: string;
  titulo: string;
  objetivo_pai_nome: string;
  eixo_id: string;
  eixo_nome: string;
  unidade_medida: string | null;
  polaridade: KpiPolaridade;
  periodicidade: KpiPeriodicidade;
  baseline: number | null;
  meta_ano: number | null;
  meta_final: number | null;
  ano_meta_final: number;
  metas_anuais: Record<string, number>;
  valor_apurado: number | null;
  data_ultima_apuracao: string | null;
  formula_calculo: string | null;
  fonte_verificacao: string | null;
  atingimento_kpi: number | null;
  progresso_ponderado_acoes: number;
  total_acoes: number;
  acoes_concluidas: number;
  acoes_atrasadas: number;
  soma_pesos: number;
  total_medicoes: number;
  unidades_envolvidas: string[];
  farol: KpiFarol;
  pode_editar_ficha: boolean;
  pode_registrar_medicao: boolean;
}

export interface KpiEixoGrupo {
  id: string;
  nome: string;
  cor: string;
  total_krs: number;
  krs_medidos: number;
  atingimento_medio_kpi: number | null;
  progresso_ponderado_acoes: number;
  krs: KpiKrResumoItem[];
}

export interface KpiPainelResponse {
  ano_referencia: number;
  anos_disponiveis: number[];
  resumo: {
    total_krs: number;
    krs_com_ficha: number;
    krs_medidos: number;
    atingimento_medio_kpi: number | null;
    progresso_ponderado_acoes: number;
    no_alvo: number;
    atencao: number;
    critico: number;
    sem_medicao: number;
  };
  eixos: KpiEixoGrupo[];
  filtros_disponiveis: {
    eixos: Array<{ id: string; nome: string; cor: string }>;
    unidades: Array<{ id: string; sigla: string; nome: string }>;
  };
  permissoes: {
    pode_editar_ficha: boolean;
    pode_editar_pesos: boolean;
  };
}

export interface KpiMedicaoItem {
  id: string;
  data_referencia: string;
  valor_apurado: number;
  observacao: string | null;
  processo_sei: string | null;
  link_evidencia: string | null;
  usuario_nome: string | null;
  created_at: string | null;
}

export interface KpiEntregaDrilldownItem {
  vinculo_id: string;
  entrega_id: string;
  plano_entrega_id: string;
  plano_numero: number | null;
  plano_status: string;
  unidade_id: string;
  unidade_sigla: string;
  unidade_nome: string;
  responsavel_nome: string | null;
  descricao: string;
  progresso_realizado: number;
  peso: number;
  data_fim: string | null;
  atrasada: boolean;
  ultimo_progresso_at: string | null;
  ultimo_registro_execucao: string | null;
  ultima_evidencia_sei: string | null;
  ultimo_link_evidencia: string | null;
}

export interface KpiDetalheResponse {
  ano_referencia: number;
  kr: {
    id: string;
    codigo: string;
    nome: string;
    titulo: string;
    objetivo_pai_nome: string;
    eixo_nome: string;
    unidade_medida: string | null;
    polaridade: KpiPolaridade;
    periodicidade: KpiPeriodicidade;
    baseline: number | null;
    meta_ano: number | null;
    meta_final: number | null;
    ano_meta_final: number;
    metas_anuais: Record<string, number>;
    valor_apurado: number | null;
    data_ultima_apuracao: string | null;
    formula_calculo: string | null;
    fonte_verificacao: string | null;
    atingimento_kpi: number | null;
    progresso_ponderado_acoes: number;
    farol: KpiFarol;
    soma_pesos: number;
  };
  medicoes: KpiMedicaoItem[];
  entregas: KpiEntregaDrilldownItem[];
  permissoes: {
    pode_editar_ficha: boolean;
    pode_editar_pesos: boolean;
    pode_registrar_medicao: boolean;
  };
}

export interface KpiFichaPayload {
  unidade_medida: string | null;
  polaridade: KpiPolaridade;
  periodicidade: KpiPeriodicidade;
  baseline: number | null;
  meta_final: number | null;
  ano_meta_final: number | null;
  metas_anuais: Record<string, number>;
  formula_calculo: string | null;
  fonte_verificacao: string | null;
}

export interface KpiMedicaoPayload {
  data_referencia: string;
  valor_apurado: number;
  observacao?: string;
  processo_sei?: string;
  link_evidencia?: string;
}

@Injectable()
export class KpiEstrategicoApiClient extends TenantV2ResourceApiBase {
  protected readonly apiPath = '/api/v2/planejamento/kpis';

  obterPainel(filtros: {
    ano?: number;
    eixo_id?: string;
    unidade_id?: string;
    farol?: string;
    busca?: string;
    status_planos?: string;
  } = {}): Observable<KpiPainelResponse> {
    const params: Record<string, string> = {};
    if (filtros.ano) params['ano'] = String(filtros.ano);
    if (filtros.eixo_id) params['eixo_id'] = filtros.eixo_id;
    if (filtros.unidade_id) params['unidade_id'] = filtros.unidade_id;
    if (filtros.farol && filtros.farol !== 'TODOS') params['farol'] = filtros.farol;
    if (filtros.busca && filtros.busca.trim() !== '') params['busca'] = filtros.busca.trim();
    if (filtros.status_planos) params['status_planos'] = filtros.status_planos;

    return this.http
      .get<{ success: boolean; data: KpiPainelResponse }>(this.resourceUrl(), { params })
      .pipe(map((r) => r.data));
  }

  obterDetalhe(objetivoId: string, ano?: number): Observable<KpiDetalheResponse> {
    const params: Record<string, string> = {};
    if (ano) params['ano'] = String(ano);

    return this.http
      .get<{ success: boolean; data: KpiDetalheResponse }>(this.resourceUrl(`/${objetivoId}`), { params })
      .pipe(map((r) => r.data));
  }

  atualizarFicha(objetivoId: string, payload: KpiFichaPayload): Observable<KpiDetalheResponse> {
    return this.http
      .put<{ success: boolean; data: KpiDetalheResponse }>(this.resourceUrl(`/${objetivoId}/ficha`), payload)
      .pipe(map((r) => r.data));
  }

  registrarMedicao(objetivoId: string, payload: KpiMedicaoPayload): Observable<KpiDetalheResponse> {
    return this.http
      .post<{ success: boolean; data: KpiDetalheResponse }>(this.resourceUrl(`/${objetivoId}/medicoes`), payload)
      .pipe(map((r) => r.data));
  }

  excluirMedicao(medicaoId: string): Observable<KpiDetalheResponse> {
    return this.http
      .delete<{ success: boolean; data: KpiDetalheResponse }>(this.resourceUrl(`/medicoes/${medicaoId}`))
      .pipe(map((r) => r.data));
  }

  atualizarPesos(
    objetivoId: string,
    itens: Array<{ vinculo_id: string; peso: number }>
  ): Observable<KpiDetalheResponse> {
    return this.http
      .patch<{ success: boolean; data: KpiDetalheResponse }>(this.resourceUrl(`/${objetivoId}/pesos`), { itens })
      .pipe(map((r) => r.data));
  }
}
