import { Component, Injector, ViewChild } from "@angular/core";
import { AbstractControl, FormGroup } from "@angular/forms";
import { EditableFormComponent } from "src/app/components/editable-form/editable-form.component";
import { PlanoEntregaEntregaProgressoDaoService } from "src/app/dao/plano-entrega-entrega-progresso-dao.service";
import { IIndexable } from "src/app/models/base.model";
import { PlanoEntregaEntregaProgresso } from "src/app/models/plano-entrega-entrega-progresso.model";
import { PageFormBase } from "src/app/modules/base/page-form-base";
import { NavigateResult } from "src/app/services/navigate.service";
import { PlanoEntregaService } from "../plano-entrega.service";
import { PlanoEntregaEntregaDaoService } from "src/app/dao/plano-entrega-entrega-dao.service";
import { PlanoEntregaEntrega } from "src/app/models/plano-entrega-entrega.model";
import { LookupItem } from "src/app/services/lookup.service";

@Component({
    selector: 'plano-entrega-form-progresso',
    templateUrl: './plano-entrega-form-progresso.component.html',
    styleUrls: ['./plano-entrega-form-progresso.component.scss'],
    standalone: false
})
export class PlanoEntregaFormProgressoComponent extends PageFormBase<PlanoEntregaEntregaProgresso, PlanoEntregaEntregaProgressoDaoService> {
  @ViewChild(EditableFormComponent, { static: false }) public editableForm?: EditableFormComponent;

  public planoEntregaService: PlanoEntregaService;
  public planoEntregaEntregaDao: PlanoEntregaEntregaDaoService;
  public planoEntregaEntregaId?: string;
  public planoEntregaEntrega?: PlanoEntregaEntrega | undefined;
  public checklist: any[] = [];
  public statusExecucaoItems: LookupItem[] = [
    { key: 'NAO_INICIADO', value: 'Não iniciado', color: '#6c757d' },
    { key: 'EM_ANDAMENTO', value: 'Em andamento', color: '#0d6efd' },
    { key: 'CONCLUIDO', value: 'Concluído', color: '#198754' },
    { key: 'BLOQUEADO', value: 'Bloqueado / Com Impedimento', color: '#dc3545' },
  ];
  
  constructor(public injector: Injector) {   
    super(injector, PlanoEntregaEntregaProgresso, PlanoEntregaEntregaProgressoDaoService);
    this.planoEntregaService = injector.get<PlanoEntregaService>(PlanoEntregaService);
    this.planoEntregaEntregaDao = injector.get<PlanoEntregaEntregaDaoService>(PlanoEntregaEntregaDaoService);
    this.join = ["plano_entrega_entrega.entrega"];
    
    this.form = this.fh.FormBuilder({
      data_progresso: { default: new Date() },
      data_inicio: { default: new Date() },
      data_fim: { default: new Date() },
      meta: { default: 100 },
      realizado: { default: null },
      progresso_esperado: { default: 100 },
      progresso_realizado: { default: null }, 
      registro_execucao: { default: null },
      processo_sei: { default: null },
      link_evidencia: { default: null },
      status_execucao: { default: 'EM_ANDAMENTO' },
      usuario_id: {default: null},
      plano_entrega_entrega_id: {default: null},     
    }, this.cdRef, this.validate);
  }

  public ngOnInit() {
    super.ngOnInit();
    this.planoEntregaEntregaId = this.urlParams!.get("entrega_id")!;
  }

  public validate = (control: AbstractControl, controlName: string) => {
    let result = null;
    if (controlName === 'progresso_realizado') {
      const val = control.value;
      if (val === null || val === undefined || val === '') {
        result = "Obrigatório";
      } else if (isNaN(Number(val)) || Number(val) < 0 || Number(val) > 100) {
        result = "Entre 0 e 100";
      }
    } else if (controlName === 'realizado') {
      const tipo = this.entity?.plano_entrega_entrega?.entrega?.tipo_indicador;
      if (tipo && (control.value === null || control.value === undefined || control.value === '')) {
        result = "Obrigatório";
      }
    } else if (['progresso_esperado', 'meta'].indexOf(controlName) >= 0 && !(control.value > 0 || control.value?.length > 0)) {
      result = "Obrigatório";
    } else if (['data_inicio'].indexOf(controlName) >= 0 && !this.dao?.validDateTime(control.value)) {
      result = "Inválido";
    } else if (['data_fim'].indexOf(controlName) >= 0 && !this.dao?.validDateTime(control.value)) {
      result = "Inválido";
    } else if (['registro_execucao'].indexOf(controlName) >= 0 && !(control.value?.trim?.().length > 0)) {
      result = "Obrigatório";
    } else if (controlName === 'link_evidencia' && control.value && !/^https?:\/\/\S+$/i.test(String(control.value).trim())) {
      result = "Informe uma URL http:// ou https://";
    }

    return result
  }

  public onRealizadoChange(value: any) {
    const tipo = this.entity?.plano_entrega_entrega?.entrega?.tipo_indicador;
    if (tipo === 'QUALITATIVO') return;
    const metaVal = Number(this.form?.controls.meta.value);
    const numVal = Number(value);
    if (!isNaN(metaVal) && metaVal > 0 && value !== null && value !== undefined && value !== '' && !isNaN(numVal)) {
      const pct = Math.min(100, Math.max(0, Math.round((numVal / metaVal) * 10000) / 100));
      this.form?.controls.progresso_realizado.setValue(pct, { emitEvent: false });
      const statusAtual = this.form?.controls.status_execucao.value;
      if (pct >= 100 && statusAtual !== 'BLOQUEADO') {
        this.form?.controls.status_execucao.setValue('CONCLUIDO', { emitEvent: false });
      }
    }
  }

  public async loadData(entity: PlanoEntregaEntregaProgresso, form: FormGroup) {
    let formValue = Object.assign({}, form.value);
    let {meta, realizado, ...entityWithout} = entity;
    form.patchValue(this.util.fillForm(formValue, entityWithout));
    form.controls.meta.setValue(this.planoEntregaService.getValor(entity.meta));
    form.controls.realizado.setValue(this.planoEntregaService.getValor(entity.realizado));
    if (!form.controls.status_execucao.value) {
      const pct = Number(entity.progresso_realizado ?? 0);
      form.controls.status_execucao.setValue(pct >= 100 ? 'CONCLUIDO' : pct > 0 ? 'EM_ANDAMENTO' : 'NAO_INICIADO');
    }
    if (!this.planoEntregaEntrega && entity.plano_entrega_entrega) {
      this.planoEntregaEntrega = entity.plano_entrega_entrega;
      this.checklist = Array.isArray((entity.plano_entrega_entrega as any)?.checklist)
        ? JSON.parse(JSON.stringify((entity.plano_entrega_entrega as any).checklist))
        : [];
    }
    if (entity.registro_execucao !== undefined) {
      form.controls.registro_execucao.setValue(entity.registro_execucao);
    }
  }

  public async initializeData(form: FormGroup) {
    this.entity = new PlanoEntregaEntregaProgresso();
    this.planoEntregaEntrega = this.planoEntregaEntregaId ? (await this.planoEntregaEntregaDao.getById(this.planoEntregaEntregaId, ['entrega']) as PlanoEntregaEntrega) : undefined;


    this.entity!.usuario_id = this.auth.usuario!.id;
    this.entity!.plano_entrega_entrega_id = this.planoEntregaEntrega?.id!;
    this.entity!.plano_entrega_entrega = this.planoEntregaEntrega;
    this.entity!.meta = this.planoEntregaEntrega?.meta!;
    this.entity!.realizado = this.planoEntregaEntrega?.realizado!;
    this.entity!.progresso_esperado = this.planoEntregaEntrega?.progresso_esperado!;
    this.entity!.progresso_realizado = this.planoEntregaEntrega?.progresso_realizado!;
    this.entity!.data_inicio = this.planoEntregaEntrega?.data_inicio!;
    this.entity!.data_fim = this.planoEntregaEntrega?.data_fim!;
    // Deep copy do checklist para edição local
    this.checklist = Array.isArray((this.planoEntregaEntrega as any)?.checklist)
      ? JSON.parse(JSON.stringify((this.planoEntregaEntrega as any).checklist))
      : [];
    await this.loadData(this.entity!, form);
  }

  public async saveData(form: IIndexable): Promise<PlanoEntregaEntregaProgresso> {
    let progresso: PlanoEntregaEntregaProgresso = this.util.fill(new PlanoEntregaEntregaProgresso(), this.entity!);
    let {meta, realizado, ...valueWithout} = this.form!.value;

    progresso = this.util.fillForm(progresso, valueWithout);
    progresso.meta = this.planoEntregaService.getEntregaValor(this.entity!.plano_entrega_entrega?.entrega!, meta);
    progresso.realizado = this.planoEntregaService.getEntregaValor(this.entity!.plano_entrega_entrega?.entrega!, realizado);
    progresso.registro_execucao = this.form!.controls.registro_execucao.value?.trim?.() || null;
    progresso.processo_sei = this.form!.controls.processo_sei.value?.trim?.() || null;
    progresso.link_evidencia = this.form!.controls.link_evidencia.value?.trim?.() || null;
    progresso.status_execucao = this.form!.controls.status_execucao.value || null;

    // Persiste o checklist atualizado na entrega (quando houver)
    if (this.planoEntregaEntrega?.id) {
      try {
        await this.planoEntregaEntregaDao.update(this.planoEntregaEntrega.id, { checklist: this.checklist } as any);
      } catch (e) {
        // Não bloqueia o salvamento do progresso, apenas registra erro no console
        console.error('Falha ao salvar checklist da entrega:', e);
      }
    }

    return progresso;
  }

  public titleEdit = (entity: PlanoEntregaEntregaProgresso): string => {
    return "Editando " + this.lex.translate("Progresso da entrega") + ': ' + (entity?.entrega?.descricao || "");
  }

}