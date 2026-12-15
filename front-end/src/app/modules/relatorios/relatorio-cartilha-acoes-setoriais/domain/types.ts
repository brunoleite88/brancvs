export interface CartilhaUnidadeOpcao {
  id: string;
  sigla: string;
  nome: string;
  qtd_planos: number;
}

export interface CartilhaEixoOpcao {
  id: string;
  nome: string;
  cor: string;
}

export interface CartilhaOpcoes {
  escopo_total: boolean;
  unidade_padrao_id: string | null;
  unidades: CartilhaUnidadeOpcao[];
  eixos: CartilhaEixoOpcao[];
}

export interface CartilhaCapituloSubsecao {
  codigo: string;
  id: string;
  titulo: string;
}

export interface CartilhaCapitulo {
  codigo: string;
  rotulo: string;
  id: string;
  titulo: string;
  subsecoes: CartilhaCapituloSubsecao[];
}

export interface CartilhaMetaItem {
  id: string;
  codigo: string;
  nome: string;
  nome_completo: string;
  sequencia: number;
  objetivo_nome: string;
  qtd_acoes: number;
  unidades_siglas: string;
  progresso_medio: number;
}

export interface CartilhaEixoMetas {
  id: string;
  nome: string;
  cor: string;
  qtd_metas: number;
  qtd_acoes: number;
  metas: CartilhaMetaItem[];
}

export interface CartilhaAcaoItem {
  id: string;
  kr_codigo: string;
  kr_nome: string;
  eixo_nome: string;
  acao: string;
  como: string;
  quando: string;
  data_inicio: string;
  data_fim: string;
  papel: string;
  coexecutores: string;
  coexecutores_lista: string[];
  responsavel: string;
  com_quem: string;
  processo_sei: string;
  pilar: string;
  status_execucao: string;
  progresso_realizado: number;
  subacoes: CartilhaAcaoItem[];
}

export interface CartilhaPlano {
  id: string;
  numero: number;
  nome: string;
  data_inicio: string;
  data_fim: string;
  vigencia: string;
  qtd_acoes: number;
  acoes: CartilhaAcaoItem[];
}

export interface CartilhaUnidade {
  id: string;
  sigla: string;
  nome: string;
  gestor: string;
  planos: CartilhaPlano[];
}

export interface CartilhaGovernancaUnidade {
  id: string;
  sigla: string;
  nome: string;
  gestor: string;
  qtd_metas: number;
  qtd_acoes: number;
  progresso_medio: number;
  coexecutores: string;
}

export interface CartilhaPayload {
  titulo: string;
  subtitulo: string;
  entidade: {
    nome: string;
    sigla: string;
    local_emissao: string;
  };
  local_emissao: string;
  gerado_em: string;
  ano_emissao: string;
  periodo: string;
  ciclo: string;
  abrangencia_label: string;
  filtros_aplicados: string[];
  opcoes_documento: {
    orientacao: 'paisagem' | 'retrato';
  };
  apresentacao: string;
  orientacao: string;
  fonte: string;
  unidade_raiz: {
    id: string;
    sigla: string;
    nome: string;
    gestor: string;
  } | null;
  capitulos: CartilhaCapitulo[];
  totais: {
    unidades: number;
    planos: number;
    eixos: number;
    metas: number;
    acoes: number;
    subacoes: number;
    progresso_medio: number;
  };
  metas_por_eixo: CartilhaEixoMetas[];
  unidades: CartilhaUnidade[];
  governanca_unidades: CartilhaGovernancaUnidade[];
}
