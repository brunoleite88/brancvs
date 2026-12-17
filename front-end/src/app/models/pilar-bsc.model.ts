import { Base } from './base.model';

export class PilarBsc extends Base {
    public codigo: string = "";
    public nome: string = "";
    public ordem: number = 1;
    public cor: string = "#2D3744";
    public descricao: string = "";

    public constructor(data?: any) { super(); this.initialization(data); }
}
