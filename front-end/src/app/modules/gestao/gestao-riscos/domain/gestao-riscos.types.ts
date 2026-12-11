export type RelevanciaRisco = 'MAXIMA' | 'ALTA' | 'MODERADA' | 'BAIXA';
export type NecessidadeAtuacao = 'MAXIMA' | 'ALTA' | 'MEDIA' | 'MINIMA';
export type NivelRisco = 'CRITICO' | 'ALTO' | 'MEDIO' | 'BAIXO';
export type StatusRisco = 'IDENTIFICADO' | 'EM_TRATAMENTO' | 'MONITORADO' | 'CONTINGENCIA_ACIONADA' | 'ENCERRADO';
export type StatusContingencia = 'PRONTO' | 'EM_ALERTA' | 'ACIONADO' | 'EXECUTADO';

export interface CatalogoOption {
  value: string;
  label: string;
  peso?: number;
  descricao?: string;
}

export interface EscalaNumericaOption {
  value: number;
  label: string;
  sigla: string;
  descricao: string;
}

export interface UnidadeOption {
  id: string;
  sigla: string;
  nome: string;
}

export interface EixoOption {
  id: string;
  nome: string;
  cor: string;
}

export interface ObjetivoKrOption {
  id: string;
  nome: string;
  integra_okr: boolean;
  planejamento_id: string;
  eixo_tematico_id: string | null;
  eixo_nome: string | null;
  eixo_cor: string;
  objetivo_pai_nome: string | null;
}

export interface ProjetoCatalogoItem {
  id: string;
  nome: string;
  status: string;
  progresso: number;
}

export interface ProcessoCatalogoItem {
  id: string;
  nome: string;
  cadeia_valor_nome?: string | null;
}

export interface EntregaCatalogoItem {
  id: string;
  descricao: string;
  plano_entrega_id: string;
  plano_nome: string;
  unidade_id: string;
  unidade_sigla: string;
  unidade_nome: string;
  progresso_esperado: number;
  progresso_realizado: number;
  data_fim?: string | null;
}

export interface PlanejamentoRiscoOption {
  id: string;
  nome: string;
  periodo: string;
  swot?: Record<string, string> | null;
  pestal?: Record<string, string> | null;
}

export interface RiscoFatorItem {
  id?: string;
  tipo: string;
  tipo_label?: string;
  titulo: string;
  descricao?: string | null;
  peso_causal: 'BAIXO' | 'MEDIO' | 'ALTO';
  controlavel: boolean;
  ordem?: number;
}

export interface RiscoConsequenciaItem {
  id?: string;
  titulo: string;
  descricao?: string | null;
  dimensao: string;
  dimensao_label?: string;
  severidade: 'BAIXA' | 'MEDIA' | 'ALTA' | 'CRITICA';
  ordem?: number;
}

export interface RiscoMedidaItem {
  id?: string;
  tipo_medida?: 'ADOTADA' | 'SUGERIDA';
  categoria?: string | null;
  titulo: string;
  descricao?: string | null;
  prioridade: 'BAIXA' | 'MEDIA' | 'ALTA' | 'MAXIMA';
  status: string;
  status_label?: string;
  convertida_entrega_id?: string | null;
  ordem?: number;
}

export interface RiscoContingenciaItem {
  id?: string;
  titulo: string;
  gatilho: string;
  acao_contingencial: string;
  unidade_responsavel_id?: string | null;
  unidade_sigla?: string | null;
  unidade_nome?: string | null;
  status: StatusContingencia;
  status_label?: string;
  acionado_em?: string | null;
  observacao_acionamento?: string | null;
  ordem?: number;
}

export interface RiscoUnidadeItem {
  unidade_id: string;
  sigla?: string;
  nome?: string;
  papel: 'DONO' | 'CORRESPONSAVEL' | 'CONTINGENCIA';
}

export interface RiscoObjetivoItem {
  planejamento_objetivo_id: string;
  nome?: string;
  integra_okr?: boolean;
  eixo_id?: string | null;
  eixo_nome?: string | null;
  eixo_cor?: string;
  objetivo_pai_nome?: string | null;
  tipo_vinculo: 'EXPOSICAO_KR' | 'MITIGACAO_KR';
  tipo_vinculo_label?: string;
  observacao?: string | null;
}

export interface RiscoEntregaItem {
  plano_entrega_entrega_id: string;
  plano_entrega_id?: string;
  plano_nome?: string;
  unidade_id?: string;
  unidade_sigla?: string;
  unidade_nome?: string;
  descricao?: string;
  progresso_esperado?: number;
  progresso_realizado?: number;
  data_inicio?: string | null;
  data_fim?: string | null;
  homologado?: boolean;
  atrasada?: boolean;
  repactuacoes_pendentes?: number;
  repactuacoes_detalhes?: Array<{
    id: string;
    tipo: string;
    motivo: string;
    data_nova: string | null;
    created_at: string | null;
  }>;
  papel: 'MEDIDA_ADOTADA' | 'ACAO_PLANEJADA';
  papel_label?: string;
  categoria_medida?: string | null;
  observacao?: string | null;
}

export interface RiscoProjetoItem {
  projeto_id: string;
  nome?: string;
  status?: string;
  progresso?: number;
  numero_processo_sei?: string | null;
  data_inicio?: string | null;
  data_fim?: string | null;
  papel: 'ESTRUTURANTE' | 'CONTINGENCIA';
  papel_label?: string;
}

export interface RiscoProcessoItem {
  cadeia_valor_processo_id: string;
  nome?: string;
  path?: string | null;
  cadeia_valor_nome?: string | null;
}

export interface RiscoRevisaoItem {
  id: string;
  data_revisao: string;
  relevancia: RelevanciaRisco;
  relevancia_label: string;
  necessidade_atuacao: NecessidadeAtuacao;
  atuacao_label: string;
  probabilidade: number;
  impacto: number;
  nivel_inerente: NivelRisco;
  nivel_residual: NivelRisco;
  status_risco: StatusRisco;
  status_label: string;
  parecer_ciclo?: string | null;
  revisado_por_nome?: string | null;
}

export interface RiscoIncidenteItem {
  id: string;
  contingencia_id?: string | null;
  contingencia_titulo?: string | null;
  origem: string;
  data_ocorrencia: string;
  descricao: string;
  impacto_real?: string | null;
  registrado_por_nome?: string | null;
}

export interface RiscoAlertasDinamicos {
  possui_alerta_gatilho: boolean;
  qtd_entregas_atrasadas: number;
  qtd_repactuacoes_pendentes: number;
  contingencias_em_alerta: number;
  entregas_em_atraso: Array<{
    plano_entrega_entrega_id: string;
    unidade_sigla: string;
    descricao: string;
    progresso_realizado: number;
    data_fim: string | null;
  }>;
  repactuacoes_pendentes: Array<{
    id: string;
    plano_entrega_entrega_id: string;
    unidade_sigla: string;
    entrega_descricao: string;
    tipo: string;
    motivo: string;
    data_nova: string | null;
  }>;
}

export interface EixoExposicaoItem {
  id: string;
  nome: string;
  cor: string;
  total_riscos: number;
  criticos_altos: number;
  krs_expostos: number;
  entregas_vinculadas: number;
  mitigacao_media_pct: number | null;
}

export interface RiscoItem {
  id: string;
  codigo: string;
  titulo: string;
  descricao_evento: string;
  categoria: string;
  categoria_label: string;
  origem_diagnostico: 'LIVRE' | 'SWOT' | 'PESTAL';
  origem_referencia_texto?: string | null;
  planejamento_id?: string | null;
  planejamento_nome?: string | null;
  unidade_gestora_id?: string | null;
  unidade_gestora_sigla?: string | null;
  unidade_gestora_nome?: string | null;
  relevancia: RelevanciaRisco;
  relevancia_label: string;
  necessidade_atuacao: NecessidadeAtuacao;
  atuacao_label: string;
  probabilidade: number;
  impacto: number;
  nivel_inerente: NivelRisco;
  nivel_inerente_label: string;
  nivel_residual: NivelRisco;
  nivel_residual_label: string;
  risco_residual_sugerido: NivelRisco;
  status: StatusRisco;
  status_label: string;
  proxima_revisao_em?: string | null;
  proxima_revisao_formatada?: string | null;
  revisao_atrasada: boolean;
  numero_processo_sei?: string | null;
  responsavel_usuario_id?: string | null;
  responsavel_usuario_nome?: string | null;
  responsaveis_siglas: string;
  grau_mitigacao?: string | null;
  indice_mitigacao_pct: number | null;
  qtd_acoes_atrasadas: number;
  alertas_dinamicos?: RiscoAlertasDinamicos;
  eixos_relacionados: EixoOption[];
  fatores: RiscoFatorItem[];
  consequencias: RiscoConsequenciaItem[];
  medidas_adotadas: RiscoMedidaItem[];
  providencias_sugeridas: RiscoMedidaItem[];
  contingencias: RiscoContingenciaItem[];
  unidades: RiscoUnidadeItem[];
  revisoes: RiscoRevisaoItem[];
  incidentes: RiscoIncidenteItem[];
  objetivos: RiscoObjetivoItem[];
  entregas: RiscoEntregaItem[];
  projetos: RiscoProjetoItem[];
  processos: RiscoProcessoItem[];
  contadores: {
    fatores: number;
    consequencias: number;
    medidas_adotadas: number;
    providencias_sugeridas: number;
    contingencias: number;
    contingencias_acionadas: number;
    revisoes: number;
    incidentes: number;
    objetivos: number;
    entregas: number;
    projetos: number;
    processos: number;
  };
  atualizado_em?: string | null;
}

export interface RiscoPayload {
  codigo?: string;
  titulo: string;
  descricao_evento: string;
  categoria: string;
  origem_diagnostico: 'LIVRE' | 'SWOT' | 'PESTAL';
  origem_referencia_texto?: string | null;
  planejamento_id?: string | null;
  unidade_gestora_id?: string | null;
  relevancia: RelevanciaRisco;
  necessidade_atuacao: NecessidadeAtuacao;
  probabilidade: number;
  impacto: number;
  nivel_residual?: NivelRisco;
  status: StatusRisco;
  proxima_revisao_em?: string | null;
  numero_processo_sei?: string | null;
  fatores: RiscoFatorItem[];
  consequencias: RiscoConsequenciaItem[];
  medidas_adotadas: RiscoMedidaItem[];
  providencias_sugeridas: RiscoMedidaItem[];
  contingencias: RiscoContingenciaItem[];
  unidades: RiscoUnidadeItem[];
  objetivos: RiscoObjetivoItem[];
  entregas: RiscoEntregaItem[];
  projetos: RiscoProjetoItem[];
  processos: RiscoProcessoItem[];
}

export interface MatrizCelula {
  relevancia: RelevanciaRisco;
  necessidade_atuacao: NecessidadeAtuacao;
  score?: number;
  nivel: NivelRisco;
  nivel_label?: string;
  total: number;
  intensidade?: number;
}

export interface MatrizPICelula {
  probabilidade: number;
  impacto: number;
  score: number;
  nivel: NivelRisco;
  nivel_label: string;
  total: number;
  intensidade: number;
}

export interface GestaoRiscosPainel {
  gerado_em: string;
  permissoes?: {
    consultar: boolean;
    incluir: boolean;
    editar: boolean;
    revisar: boolean;
    contingencia: boolean;
    excluir: boolean;
  };
  resumo: {
    total_riscos: number;
    criticos_altos: number;
    atuacao_maxima: number;
    contingencias_alerta_acionadas: number;
    revisoes_vencidas: number;
    medidas_adotadas: number;
    providencias_sugeridas: number;
    indice_mitigacao_medio: number | null;
    entregas_vinculadas: number;
    projetos_vinculados: number;
    krs_expostos: number;
    acoes_atrasadas: number;
    riscos_com_alerta_gatilho?: number;
    repactuacoes_pendentes_riscos?: number;
  };
  matriz: {
    max_total?: number;
    colunas: { value: NecessidadeAtuacao; label: string }[];
    linhas: {
      relevancia: RelevanciaRisco;
      relevancia_label: string;
      celulas: MatrizCelula[];
    }[];
  };
  matriz_probabilidade_impacto?: {
    max_total: number;
    colunas: { value: number; label: string; sigla: string }[];
    linhas: {
      probabilidade: number;
      probabilidade_label: string;
      probabilidade_sigla: string;
      celulas: MatrizPICelula[];
    }[];
  };
  exposicao_por_eixo: EixoExposicaoItem[];
  riscos: RiscoItem[];
  catalogos: {
    relevancias: CatalogoOption[];
    atuacoes: CatalogoOption[];
    probabilidades?: EscalaNumericaOption[];
    impactos?: EscalaNumericaOption[];
    categorias: CatalogoOption[];
    status_risco: CatalogoOption[];
    tipos_fator: CatalogoOption[];
    dimensoes_impacto: CatalogoOption[];
    status_medida: CatalogoOption[];
    status_contingencia: CatalogoOption[];
    papeis_objetivo: CatalogoOption[];
    papeis_entrega: CatalogoOption[];
    papeis_projeto: CatalogoOption[];
    unidades: UnidadeOption[];
    planejamentos: PlanejamentoRiscoOption[];
    eixos: EixoOption[];
    objetivos_krs: ObjetivoKrOption[];
    projetos: ProjetoCatalogoItem[];
    processos: ProcessoCatalogoItem[];
  };
}

export type TipoDocumentoRisco = 'PLANO_RISCOS' | 'PLANO_CONTINGENCIAS';
export type OrientacaoDocumentoRisco = 'paisagem' | 'retrato';

export interface GestaoRiscosFiltros {
  busca?: string;
  relevancia?: string;
  necessidade_atuacao?: string;
  probabilidade?: string | number;
  impacto?: string | number;
  nivel_inerente?: string;
  categoria?: string;
  status?: string;
  planejamento_id?: string;
  unidade_id?: string;
  eixo_tematico_id?: string;
  planejamento_objetivo_id?: string;
  tipo_documento?: TipoDocumentoRisco;
  orientacao?: OrientacaoDocumentoRisco;
}
