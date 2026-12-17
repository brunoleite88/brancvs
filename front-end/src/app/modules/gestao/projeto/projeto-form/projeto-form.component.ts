import { Component, Injector, ViewChild } from '@angular/core';
import { AbstractControl, FormGroup } from '@angular/forms';
import { EditableFormComponent } from 'src/app/components/editable-form/editable-form.component';
import { ProjetoDaoService, ProjetoMarcoDto } from 'src/app/dao/projeto-dao.service';
import { IIndexable } from 'src/app/models/base.model';
import { Projeto } from 'src/app/models/projeto.model';
import { PageFormBase } from 'src/app/modules/base/page-form-base';
import { LookupItem } from 'src/app/services/lookup.service';

@Component({
  selector: 'app-projeto-form',
  templateUrl: './projeto-form.component.html',
  styleUrls: ['./projeto-form.component.scss'],
  standalone: false
})
export class ProjetoFormComponent extends PageFormBase<Projeto, ProjetoDaoService> {
  @ViewChild(EditableFormComponent, { static: false }) public editableForm?: EditableFormComponent;

  public statusList: LookupItem[] = [
    { key: 'PLANEJADO', value: 'Planejado' },
    { key: 'INICIADO', value: 'Iniciado' },
    { key: 'CONCLUIDO', value: 'Concluído' },
    { key: 'SUSPENSO', value: 'Suspenso' },
    { key: 'CANCELADO', value: 'Cancelado' }
  ];

  public marcos: ProjetoMarcoDto[] = [];
  public carregandoMarcos = false;
  public salvandoMarco = false;
  public erroMarco = '';
  public sucessoMarco = '';
  public marcoForm: ProjetoMarcoDto = this.novoMarcoVazio();

  constructor(public injector: Injector) {
    super(injector, Projeto, ProjetoDaoService);
    this.form = this.fh.FormBuilder({
      nome: { default: "" },
      finalidade: { default: "" },
      descricao: { default: "" },
      status: { default: "PLANEJADO" },
      data_inicio: { default: new Date() },
      data_fim: { default: new Date() },
      progresso: { default: 0 },
      duracao: { default: 0 },
      custo: { default: 0 }
    }, this.cdRef, this.validate);
  }

  public get canEditMarcos(): boolean {
    return !this.formDisabled && this.auth.hasPermissionTo('MOD_PROJ_EDT');
  }

  private novoMarcoVazio(): ProjetoMarcoDto {
    const hoje = new Date().toISOString().slice(0, 10);
    return {
      id: undefined,
      nome: '',
      descricao: '',
      data_inicio: hoje,
      data_fim: hoje,
      progresso: 0,
      status: 'PLANEJADO'
    };
  }

  public validate = (control: AbstractControl, controlName: string) => {
    let result = null;
    if (['nome'].indexOf(controlName) >= 0 && !control.value?.length) {
      result = "Obrigatório";
    }
    return result;
  }

  public async loadData(entity: Projeto, form: FormGroup) {
    let formValue = Object.assign({}, form.value);
    form.patchValue(this.util.fillForm(formValue, entity));
    if (entity?.id) {
      await this.carregarMarcos(entity.id);
    } else {
      this.marcos = [];
    }
  }

  public initializeData(form: FormGroup) {
    this.entity = new Projeto();
    this.marcos = [];
    this.loadData(this.entity, form);
  }

  public async carregarMarcos(projetoId: string): Promise<void> {
    this.carregandoMarcos = true;
    this.erroMarco = '';
    try {
      this.marcos = await this.dao!.listarMarcos(projetoId);
    } catch {
      this.erroMarco = 'Não foi possível carregar os marcos deste projeto.';
    } finally {
      this.carregandoMarcos = false;
      this.cdRef.detectChanges();
    }
  }

  public editarMarco(marco: ProjetoMarcoDto): void {
    this.erroMarco = '';
    this.sucessoMarco = '';
    this.marcoForm = {
      id: marco.id,
      nome: marco.nome || '',
      descricao: marco.descricao || '',
      data_inicio: marco.data_inicio || marco.data_fim || '',
      data_fim: marco.data_fim || '',
      progresso: Number(marco.progresso || 0),
      status: marco.status || 'PLANEJADO'
    };
    this.cdRef.detectChanges();
  }

  public limparMarcoForm(): void {
    this.erroMarco = '';
    this.sucessoMarco = '';
    this.marcoForm = this.novoMarcoVazio();
    this.cdRef.detectChanges();
  }

  public onMarcoStatusChange(): void {
    if (this.marcoForm.status === 'CONCLUIDO') {
      this.marcoForm.progresso = 100;
    } else if (this.marcoForm.status === 'PLANEJADO' && this.marcoForm.progresso === 100) {
      this.marcoForm.progresso = 0;
    }
  }

  public async salvarMarco(): Promise<void> {
    if (!this.entity?.id) return;
    if (!(this.marcoForm.nome || '').trim()) {
      this.erroMarco = 'Informe o título do marco ou entregável.';
      return;
    }
    if (!this.marcoForm.data_fim) {
      this.erroMarco = 'Informe a data prevista (prazo) do marco.';
      return;
    }

    this.salvandoMarco = true;
    this.erroMarco = '';
    this.sucessoMarco = '';
    try {
      const res = await this.dao!.salvarMarco(this.entity.id, {
        id: this.marcoForm.id,
        nome: this.marcoForm.nome.trim(),
        descricao: (this.marcoForm.descricao || '').trim(),
        data_inicio: this.marcoForm.data_inicio || this.marcoForm.data_fim,
        data_fim: this.marcoForm.data_fim,
        progresso: Number(this.marcoForm.progresso || 0),
        status: this.marcoForm.status || 'PLANEJADO'
      });

      if (res?.projeto_progresso !== undefined && this.form?.controls?.progresso) {
        this.form.controls.progresso.setValue(res.projeto_progresso);
      }
      this.sucessoMarco = this.marcoForm.id ? 'Marco atualizado com sucesso.' : 'Marco incluído no cronograma do projeto.';
      this.marcoForm = this.novoMarcoVazio();
      await this.carregarMarcos(this.entity.id);
    } catch {
      this.erroMarco = 'Não foi possível salvar o marco. Verifique suas permissões.';
    } finally {
      this.salvandoMarco = false;
      this.cdRef.detectChanges();
    }
  }

  public async excluirMarco(marco: ProjetoMarcoDto): Promise<void> {
    if (!this.entity?.id || !marco.id) return;
    if (!confirm(`Deseja excluir o marco "${marco.nome}"?`)) return;

    this.erroMarco = '';
    this.sucessoMarco = '';
    try {
      const res = await this.dao!.excluirMarco(this.entity.id, marco.id);
      if (res?.projeto_progresso !== undefined && this.form?.controls?.progresso) {
        this.form.controls.progresso.setValue(res.projeto_progresso);
      }
      this.sucessoMarco = 'Marco excluído.';
      await this.carregarMarcos(this.entity.id);
    } catch {
      this.erroMarco = 'Não foi possível excluir o marco.';
    }
  }

  public statusMarcoLabel(status: string): string {
    const map: Record<string, string> = {
      PLANEJADO: 'Planejado',
      INICIADO: 'Em Execução',
      CONCLUIDO: 'Concluído',
      AGUARDANDO: 'Aguardando',
      SUSPENSO: 'Suspenso',
      CANCELADO: 'Cancelado',
      FALHO: 'Falho'
    };
    return map[status] || status;
  }

  public formatarDataBr(iso?: string | null): string {
    if (!iso || iso.length < 10) return '—';
    const [y, m, d] = iso.slice(0, 10).split('-');
    return `${d}/${m}/${y}`;
  }

  public async saveData(form: IIndexable): Promise<Projeto> {
    return new Promise<Projeto>((resolve, reject) => {
      let projeto = this.util.fill(new Projeto(), this.entity!);
      projeto = this.util.fillForm(projeto, this.form!.value);
      resolve(projeto);
    });
  }

  public titleEdit = (entity: Projeto): string => {
    return "Editando Projeto Estruturante: " + (entity?.nome || "");
  }
}
