export interface PlanoDisponivelOption {
  id: string;
  nome: string;
  data_inicio: string | null;
  data_fim: string | null;
  periodo_formatado: string;
  arquivado: boolean;
  vigente: boolean;
  situacao_ciclo: string;
  entidade_nome: string;
  entidade_sigla: string | null;
  unidade_nome: string | null;
  unidade_sigla: string | null;
}

export interface DocumentoEditorialBloco {
  tipo: 'paragrafo' | 'lista' | 'subtitulo';
  texto?: string;
  itens?: string[];
}

export interface DocumentoEditorialTexto {
  texto: string;
  paragrafos: string[];
  blocos?: DocumentoEditorialBloco[];
  origem: 'cadastrado' | 'default';
}

export interface AnaliseBlocoItem {
  titulo: string;
  texto: string;
  itens: string[];
}

export interface DocumentoKrItem {
  id: string;
  sequencia: number;
  nome: string;
  fundamentacao: string;
  tipo_nome: string;
  qtd_entregas: number;
  qtd_unidades: number;
}

export interface DocumentoObjetivoItem {
  id: string;
  sequencia: number;
  nome: string;
  fundamentacao: string;
  tipo_nome: string;
  qtd_entregas: number;
  qtd_unidades: number;
  krs: DocumentoKrItem[];
}

export interface DocumentoEixoItem {
  id: string;
  nome: string;
  cor: string;
  descricao: string;
  qtd_objetivos: number;
  qtd_krs: number;
  qtd_entregas: number;
  objetivos: DocumentoObjetivoItem[];
}

export interface PlanoAcaoSinteseItem {
  id: string;
  numero: number | string | null;
  nome: string;
  unidade_sigla: string;
  unidade_nome: string;
  gestor: string;
  data_inicio: string;
  data_fim: string;
  qtd_entregas: number;
}

export interface ProjetoEstruturanteItem {
  codigo: string;
  titulo: string;
  tipo: string;
  objetivo: string;
  lider: string;
  unidades_participantes: string;
  krs_vinculados: string;
  prazo: string;
  numero_processo_sei: string | null;
  qtd_marcos: number;
}

export interface DocumentoRiscoEstrategicoItem {
  codigo: string;
  titulo: string;
  descricao_evento: string;
  categoria: string;
  relevancia: string;
  atuacao: string;
  nivel_inerente: string;
  nivel_residual: string;
  status: string;
  responsaveis: string;
  krs_vinculados: string;
  qtd_acoes: number;
  grau_mitigacao?: string | null;
  indice_mitigacao_pct: number | null;
}

export type DocumentoOrientacao = 'paisagem' | 'retrato';

export interface DocumentoPlanejamentoParams {
  planejamento_id: string;
  incluir_swot: boolean;
  incluir_pestal: boolean;
  incluir_objetivos_metas: boolean;
  incluir_planos_acao: boolean;
  incluir_projetos_estruturantes: boolean;
  incluir_riscos_estrategicos: boolean;
  orientacao?: DocumentoOrientacao;
}

export interface DocumentoSubsecaoMeta {
  codigo: string;
  chave: string;
  id: string;
  titulo: string;
}

export interface DocumentoCapituloMeta {
  numero: number;
  codigo: string;
  rotulo: string;
  chave: string;
  id: string;
  titulo: string;
  subsecoes: DocumentoSubsecaoMeta[];
}

export interface DocumentoPlanejamentoPayload {
  titulo_documento: string;
  plano: PlanoDisponivelOption & {
    entidade_abrangencia: string | null;
    planejamento_superior_nome: string | null;
    local_emissao?: string;
    ano_emissao?: string;
    gerado_em: string;
  };
  opcoes: {
    incluir_swot: boolean;
    incluir_pestal: boolean;
    incluir_objetivos_metas: boolean;
    incluir_planos_acao: boolean;
    incluir_projetos_estruturantes: boolean;
    incluir_riscos_estrategicos: boolean;
    orientacao?: DocumentoOrientacao;
  };
  estrutura_capitulos?: DocumentoCapituloMeta[];
  secoes: {
    introducao: DocumentoEditorialTexto;
    historico: DocumentoEditorialTexto;
    infraestrutura?: DocumentoEditorialTexto;
    diagnostico_workshop?: DocumentoEditorialTexto | null;
    diagnostico_alinhamento?: DocumentoEditorialTexto | null;
    referencial: {
      missao: string;
      visao: string;
      valores: string[];
      resultados_institucionais: string[];
    };
    analises: {
      swot: {
        forcas: AnaliseBlocoItem;
        fraquezas: AnaliseBlocoItem;
        oportunidades: AnaliseBlocoItem;
        ameacas: AnaliseBlocoItem;
      };
      pestal: {
        politico: AnaliseBlocoItem;
        economico: AnaliseBlocoItem;
        social: AnaliseBlocoItem;
        tecnologico: AnaliseBlocoItem;
        ambiental: AnaliseBlocoItem;
        legal: AnaliseBlocoItem;
      };
      possui_swot: boolean;
      possui_pestal: boolean;
    };
    mapa_estrategico: DocumentoEixoItem[];
    mapa_estrategico_imagem?: {
      url: string;
      path?: string;
      alt?: string;
    } | null;
    plano_objetivos_metas: DocumentoEixoItem[];
    sintese_planos_acao: {
      resumo: {
        total_planos: number;
        total_unidades: number;
        total_entregas: number;
      };
      planos: PlanoAcaoSinteseItem[];
    };
    projetos_estruturantes: {
      resumo: {
        total_projetos: number;
        total_marcos: number;
      };
      projetos: ProjetoEstruturanteItem[];
    };
    riscos_estrategicos?: {
      resumo: {
        total_riscos: number;
        criticos_altos: number;
        atuacao_maxima: number;
        contingencias_alerta: number;
        mitigacao_media_pct: number | null;
        riscos_com_acoes?: number;
        mitigacao_integral?: number;
        mitigacao_parcial?: number;
        total_acoes_vinculadas?: number;
      };
      riscos: DocumentoRiscoEstrategicoItem[];
    };
  };
  totais: {
    eixos: number;
    objetivos: number;
    krs: number;
    entregas_vinculadas: number;
    planos_acao: number;
    entregas_planos: number;
    unidades_executoras: number;
    projetos_estruturantes: number;
    riscos_estrategicos?: number;
  };
}
