import { LookupItem } from '../services/lookup.service';
import { Base } from './base.model';
import { Entidade } from './entidade.model';
import { PlanejamentoObjetivo } from './planejamento-objetivo.model';
import { PlanejamentoJanelaElaboracao } from './planejamento-janela-elaboracao.model';
import { Unidade } from './unidade.model';

export class Planejamento extends Base {
    public unidade?: Unidade;
    public entidade?: Entidade;
    public objetivos?: PlanejamentoObjetivo[];
    public objetivos_okr?: PlanejamentoObjetivo[];
    public janelas_elaboracao?: PlanejamentoJanelaElaboracao[];
    public planejamento_superior?: Planejamento;
    
    public data_arquivamento: Date | null = null;  /* Data de arquivamento */
    public data_inicio: Date = new Date(); /* Data de início do planejamento */
    public data_fim: Date | null = null; /* Data final do planejamento */
    public nome: string = ""; /* Nome do planejamento institucional */
    public missao: string = ""; /* Missão da Instituição/Unidade */
    public visao: string = ""; /* Visão da Instituição/Unidade */
    public introducao: string = ""; /* Introdução institucional do documento final */
    public historico: string = ""; /* Histórico institucional do documento final */
    public infraestrutura: string = ""; /* Infraestrutura física institucional do documento final */
    public diagnostico_workshop: string = ""; /* Texto editorial do Workshop de Planejamento Estratégico (Cap. 2.1) */
    public diagnostico_alinhamento: string = ""; /* Texto editorial das Reuniões de Alinhamento Setorial (Cap. 2.2) */
    public valores: LookupItem[] = []; /* Valores da Instituição/Unidade */
    public resultados_institucionais: LookupItem[] = []; /* Resultados da Instituição/Unidade */
    public swot: any = null; /* Análise SWOT / FOFA */
    public pestal: any = null; /* Diagnóstico PESTAL */
    
    public unidade_id: string | null = null; /* Unidade à qual está vinculado o planejamento institucional */
    public entidade_id: string | null = null; /* Entidade à qual está vinculado o planejamento institucional */
    public planejamento_superior_id: string | null = null; /* Planejamento hierarquicamente superior ao qual o atual planejamento está vinculado */

    public constructor(data?: any) { super(); this.initialization(data); }
}
