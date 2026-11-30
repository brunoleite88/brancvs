import { Base } from './base.model';

export type JanelaElaboracaoStatus = 'RASCUNHO' | 'ABERTA' | 'EM_ANALISE' | 'ENCERRADA';

export class PlanejamentoJanelaElaboracao extends Base {
  public planejamento_id: string = '';
  public titulo: string = '';
  public data_inicio_elaboracao: Date = new Date();
  public data_fim_elaboracao: Date = new Date();
  public data_fim_validacao: Date | null = null;
  public prazo_correcao_ressalvas: Date | null = null;
  public status: JanelaElaboracaoStatus = 'RASCUNHO';
  public exige_validacao_comissao: boolean = true;
  public permite_excecao: boolean = false;
  public observacoes: string | null = null;
  public criado_por_id: string | null = null;

  public constructor(data?: any) { super(); this.initialization(data); }
}
