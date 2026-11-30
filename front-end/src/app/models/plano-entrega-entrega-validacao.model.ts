import { Base } from './base.model';
import { Usuario } from './usuario.model';

export type StatusValidacaoEntrega = 'RASCUNHO' | 'AGUARDANDO_VALIDACAO' | 'APROVADA' | 'DEVOLVIDA_RESSALVA' | 'CORRIGIDA';
export type ImpactoClassificacao = 'ALTO' | 'MEDIO' | 'BAIXO';
export type ValidacaoAcao = 'SUBMETIDA' | 'APROVADA' | 'DEVOLVIDA_RESSALVA' | 'REENVIADA';

export class PlanoEntregaEntregaValidacao extends Base {
  public plano_entrega_id: string = '';
  public plano_entrega_entrega_id: string = '';
  public janela_elaboracao_id: string | null = null;
  public avaliador_id: string | null = null;
  public avaliador_nome?: string | null;
  public avaliador?: Usuario;
  public acao: ValidacaoAcao = 'SUBMETIDA';
  public criterio_alinhamento_estrategico: number | null = null;
  public criterio_relevancia_meta: number | null = null;
  public criterio_exequibilidade: number | null = null;
  public criterio_clareza_indicador: number | null = null;
  public criterio_abrangencia_transversal: number | null = null;
  public score_impacto: number | null = null;
  public classificacao_impacto: ImpactoClassificacao | null = null;
  public parecer: string | null = null;
  public ressalvas: string | null = null;
  public resposta_unidade: string | null = null;

  public constructor(data?: any) { super(); this.initialization(data); }
}
