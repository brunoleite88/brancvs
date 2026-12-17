import { Injectable, Injector } from '@angular/core';
import { Projeto } from '../models/projeto.model';
import { DaoBaseService } from './dao-base.service';

export interface ProjetoMarcoDto {
  id?: string;
  indice?: number;
  nome: string;
  descricao?: string;
  data_inicio?: string | null;
  data_fim: string;
  progresso: number;
  status: string;
}

@Injectable({
  providedIn: 'root'
})
export class ProjetoDaoService extends DaoBaseService<Projeto> {

  constructor(protected injector: Injector) {
    super("Projeto", injector);
    this.inputSearchConfig.searchFields = ["nome", "descricao", "finalidade"];
  }

  public listarMarcos(projetoId: string): Promise<ProjetoMarcoDto[]> {
    return new Promise((resolve, reject) => {
      this.server.get(`api/Projeto/${projetoId}/marcos`).subscribe({
        next: (res: any) => resolve(res?.marcos || []),
        error: (err) => reject(err)
      });
    });
  }

  public salvarMarco(projetoId: string, marco: ProjetoMarcoDto): Promise<{ success: boolean; marco_id?: string; projeto_progresso?: number }> {
    return new Promise((resolve, reject) => {
      this.server.post(`api/Projeto/${projetoId}/marcos`, marco).subscribe({
        next: (res: any) => resolve(res),
        error: (err) => reject(err)
      });
    });
  }

  public excluirMarco(projetoId: string, marcoId: string): Promise<{ success: boolean; projeto_progresso?: number }> {
    return new Promise((resolve, reject) => {
      this.server.delete(`api/Projeto/${projetoId}/marcos/${marcoId}`).subscribe({
        next: (res: any) => resolve(res),
        error: (err) => reject(err)
      });
    });
  }
}
