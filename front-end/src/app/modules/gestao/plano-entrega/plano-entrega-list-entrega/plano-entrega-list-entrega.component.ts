import { ChangeDetectorRef, Component, Injector, Input, ViewChild } from '@angular/core';
import { AbstractControl, FormGroup } from '@angular/forms';
import { EditableFormComponent } from 'src/app/components/editable-form/editable-form.component';
import { GridComponent } from 'src/app/components/grid/grid.component';
import { ToolbarButton } from 'src/app/components/toolbar/toolbar-types';
import { PlanoEntregaEntregaDaoService } from 'src/app/dao/plano-entrega-entrega-dao.service';
import { PlanoEntregaEntrega } from 'src/app/models/plano-entrega-entrega.model';
import { PlanoEntrega } from 'src/app/models/plano-entrega.model';
import { PageFrameBase } from 'src/app/modules/base/page-frame-base';
import { PlanoEntregaService } from '../plano-entrega.service';
import { InputSelectComponent } from 'src/app/components/input/input-select/input-select.component';
import { LookupItem } from 'src/app/services/lookup.service';
import { Checklist } from 'src/app/models/atividade.model';
import { PageListBase } from 'src/app/modules/base/page-list-base';
import { Base } from 'src/app/models/base.model';
import { DaoBaseService } from 'src/app/dao/dao-base.service';
import { PlanoEntregaDaoService } from 'src/app/dao/plano-entrega-dao.service';
import { Unidade } from 'src/app/models/unidade.model';
import { UnidadeDaoService } from 'src/app/dao/unidade-dao.service';

@Component({
    selector: 'plano-entrega-list-entrega',
    templateUrl: './plano-entrega-list-entrega.component.html',
    styleUrls: ['./plano-entrega-list-entrega.component.scss'],
    standalone: false
})
export class PlanoEntregaListEntregaComponent extends PageFrameBase {
  @ViewChild(EditableFormComponent, { static: false }) public editableForm?: EditableFormComponent;
  @ViewChild(GridComponent, { static: false }) public grid?: GridComponent;
  @ViewChild('etiqueta', { static: false }) public etiqueta?: InputSelectComponent;
  @Input() cdRef: ChangeDetectorRef;
  @Input() disabled: boolean = false;
  @Input() parent?: PageListBase<PlanoEntrega, PlanoEntregaDaoService>;
  @Input() set noPersist(value: string | undefined) { super.noPersist = value; } get noPersist(): string | undefined { return super.noPersist; }
  @Input() set control(value: AbstractControl | undefined) { super.control = value; } get control(): AbstractControl | undefined { return super.control; }
  @Input() set entity(value: PlanoEntrega | undefined) { super.entity = value; } get entity(): PlanoEntrega | undefined { return super.entity; }
  @Input() set planejamentoId(value: string | undefined) {
    if(this._planejamentoId != value) {
      this._planejamentoId = value;
      // TODO: verificar nas entregas quais objetivos não são desse planjemaneot e remove-los
      // será remvido somente da lista de itens (em memória), independente de persistente ou não, MAS NO BACKEND HAVERÀ ESSA VALIDAÇÂO!
    }
  } get planejamentoId(): string | undefined {
    return this._planejamentoId;
  }
  @Input() set cadeiaValorId(value: string | undefined) {
    if(this._cadeiaValorId != value) {
      this._cadeiaValorId = value;
      // TODO: verificar nas entregas quais objetivos não são desse planejamento e remove-los
      // será removido somente da lista de itens (em memória), independente de persistente ou não, MAS NO BACKEND HAVERÀ ESSA VALIDAÇÂO!
    }
  } get cadeiaValorId(): string | undefined {
    return this._cadeiaValorId;
  }
  @Input() set unidadeId(value: string | undefined) {
    if(this._unidadeId != value) {
      this._unidadeId = value;
      // TODO: verificar nas entregas quais objetivos não são desse planjemaneot e remove-los
      // será remvido somente da lista de itens (em memória), independente de persistente ou não, MAS NO BACKEND HAVERÀ ESSA VALIDAÇÂO!
    }
  } get unidadeId(): string | undefined {
    return this._unidadeId;
  }
  @Input() set dataFim(value: Date | undefined) {
    if(this._dataFim != value) {
      this._dataFim = value;
  }
  } get dataFim(): Date | undefined {
    return this._dataFim;
  }
  @Input() execucao: boolean = false;
  @Input() janelaElaboracaoId?: string | null;

  public get items(): PlanoEntregaEntrega[] {
    if (!this.gridControl.value) this.gridControl.setValue([]);
    return this.gridControl.value;
  }

  private _cadeiaValorId?: string;
  private _planejamentoId?: string;
  private _unidadeId?: string;
  private _dataFim?: Date;

  public entityToControl = (value: any) => (value as PlanoEntrega).entregas || [];
  public options: ToolbarButton[] = [];
  public planoEntregaId: string = "";
  public dao: PlanoEntregaEntregaDaoService;
  public planoEntregaService: PlanoEntregaService;
  public formEdit: FormGroup;
  public etiquetas: LookupItem[] = [];
  public etiquetasAscendentes: LookupItem[] = [];
  public checklist?: Checklist[];
  public selectable: boolean = false;
  public unidadeDao: UnidadeDaoService;

  constructor(public injector: Injector) {
    super(injector);
    this.title = this.lex.translate("Entregas");
    this.join = ["unidade", "entrega", "reacoes.usuario:id,nome,apelido", 'produtos', 'validacoes.avaliador:id,nome'];
    this.code = "MOD_PENT";
    this.cdRef = injector.get<ChangeDetectorRef>(ChangeDetectorRef);
    this.dao = injector.get<PlanoEntregaEntregaDaoService>(PlanoEntregaEntregaDaoService);
    this.unidadeDao = injector.get<UnidadeDaoService>(UnidadeDaoService);
    this.planoEntregaService = injector.get<PlanoEntregaService>(PlanoEntregaService);
    this.form = this.fh.FormBuilder({
      descricao: { default: "" },
      data_inicio: { default: new Date() },
      data_fim: { default: new Date() },
      meta: { default: "" },
      realizado: { default: null },
      entrega_id: { default: null },
      unidade_id: { default: null },
      progresso_esperado: { default: null },
      progresso_realizado: { default: null },
      destinatario: { default: null },
      etiquetas: { default: [] },
    }, this.cdRef, this.validate);
    this.formEdit = this.fh.FormBuilder({
      progresso_realizado: { default: 0 },
      etiquetas: { default: [] },
      etiqueta: { default: null },
      meta: { default: 0 },
      realizado: { default: 0 }
    });
    // Testa se o usuário possui permissão para exibir dados da entrega do plano de entregas
    this.addOption(Object.assign({ onClick: this.consult.bind(this) }, this.OPTION_INFORMACOES), "MOD_PENT");
    this.addOption(Object.assign({ onClick: this.delete.bind(this) }, this.OPTION_EXCLUIR), "MOD_PENT_ENTR_EXCL");
    this.addOption(Object.assign({ onClick: this.showLogs.bind(this) }, this.OPTION_LOGS), "MOD_AUDIT_LOG");
  }

  public validate = (control: AbstractControl, controlName: string) => {
    let result = null;
    if (['nome'].indexOf(controlName) >= 0 && !control.value?.length) {
      result = "Obrigatório";
    }
    return result;
  }

  public ngOnInit() {
    super.ngOnInit();
    this.planoEntregaId = this.urlParams!.get("id") || "";
  }

  public filterWhere = (filter: FormGroup) => {
    let result: any[] = [];
    let form: any = filter.value;
    result.push(["plano_entrega_id", "==", this.planoEntregaId]);
    return result;
  }

  public get isDisabled(): boolean {
    return this.formDisabled || this.disabled;
  }

  public async add() {
    let entrega = new PlanoEntregaEntrega({
      _status: "ADD",
      id: this.dao!.generateUuid(),
      plano_entrega_id: this.entity?.id
    });
    this.go.navigate({ route: ['gestao', 'plano-entrega', 'entrega'] }, {
      metadata: {
        plano_entrega: this.entity!,
        planejamento_id: this.planejamentoId,
        cadeia_valor_id: this.cadeiaValorId,
        unidade_id: this.unidadeId,
        data_fim: this.dataFim,
        entrega: entrega,
      },
      modalClose: async (modalResult) => {
        if (modalResult) {
          try {
            this.isNoPersist ? this.items.push(modalResult) : this.items.push(await this.dao!.save(modalResult, this.join));
            this.cdRef.detectChanges();
          } catch (error: any) {
            this.error(error?.error || error?.message || error);
          }
        };
      }
    });
  }

  public dynamicOptions(row: any): ToolbarButton[] {
    if (this.execucao || this.isDisabled) return [];
    if (this.isEntregaBloqueadaPorAprovacao(row)) {
      return this.options.filter((op) => op.label !== this.OPTION_EXCLUIR.label);
    }
    return this.options;
  }

  public dynamicButtons(row: any): ToolbarButton[] {
    const btns = [];
    if(this.isDisabled || this.isEntregaBloqueadaPorAprovacao(row)) btns.push(Object.assign({ onClick: this.consult.bind(this) }, this.OPTION_INFORMACOES));
    const statusComHistorico = ['ATIVO', 'CONCLUIDO', 'AVALIADO', 'SUSPENSO', 'CANCELADO'];
    if (this.execucao && this.entity?.status === 'ATIVO' && this.auth.hasPermissionTo('MOD_PENT_ENTR_PRO_INCL')) {
        btns.push({ label: "Registrar Execução", icon: "bi bi-check2-circle", color: 'btn-outline-success', onClick: this.registrarExecucao.bind(this) });
    }
    if((this.execucao || this.isDisabled) && this.entity && statusComHistorico.includes(this.entity.status)){
        btns.push({ label: this.lex.translate("Históricos de Execução"), icon: "bi bi-activity", color: 'btn-outline-secondary', onClick: this.showProgresso.bind(this) });   
    } 
    if(!row._status) btns.push({ label: "Detalhes", icon: "bi bi-eye", color: 'btn-outline-secondary', onClick: this.showDetalhes.bind(this) });
    if (row.parecer_comissao || row.validacoes?.length) {
      btns.push({ label: "Parecer Comissão", icon: "bi bi-clipboard2-check", color: row.status_validacao === 'DEVOLVIDA_RESSALVA' ? 'btn-outline-danger' : 'btn-outline-primary', onClick: this.verParecerComissao.bind(this) });
    }
    return btns;
  }

  public isEntregaBloqueadaPorAprovacao(row: PlanoEntregaEntrega): boolean {
    const temJanela = !!(this.janelaElaboracaoId || this.entity?.janela_elaboracao_id);
    if (!temJanela) return false;
    if (row.status_validacao !== 'APROVADA') return false;
    return !this.auth.hasPermissionTo('MOD_PENT_COMISSAO_VALIDAR') && !this.auth.isAdmin();
  }

  public canEditEntrega(row: PlanoEntregaEntrega): boolean {
    return !this.isEntregaBloqueadaPorAprovacao(row);
  }

  public statusValidacaoLabel(row: PlanoEntregaEntrega): string {
    switch (row.status_validacao) {
      case 'APROVADA': return 'Aprovada';
      case 'DEVOLVIDA_RESSALVA': return 'Devolvida c/ Ressalva';
      case 'AGUARDANDO_VALIDACAO': return 'Em Análise';
      case 'CORRIGIDA': return 'Corrigida (Reenvio)';
      default: return 'Rascunho';
    }
  }

  public statusValidacaoBadge(row: PlanoEntregaEntrega): string {
    switch (row.status_validacao) {
      case 'APROVADA': return 'bg-success';
      case 'DEVOLVIDA_RESSALVA': return 'bg-danger';
      case 'AGUARDANDO_VALIDACAO': return 'bg-warning text-dark';
      case 'CORRIGIDA': return 'bg-info text-dark';
      default: return 'bg-secondary';
    }
  }

  public verParecerComissao(row: PlanoEntregaEntrega) {
    const linhas: string[] = [];
    linhas.push(`Status: ${this.statusValidacaoLabel(row)}`);
    if (row.impacto_score !== null && row.impacto_score !== undefined) {
      linhas.push(`Score de Impacto Objetivo: ${row.impacto_score}/100 (${row.impacto_classificacao || '-'})`);
    }
    if (row.parecer_comissao) {
      linhas.push(`\nParecer / Ressalvas:\n${row.parecer_comissao}`);
    }
    if (row.validacoes?.length) {
      linhas.push('\nÚltimas movimentações:');
      row.validacoes.slice(0, 5).forEach((v) => {
        const dt = v.created_at ? new Date(v.created_at).toLocaleDateString('pt-BR') : '';
        const txt = v.ressalvas || v.parecer || v.resposta_unidade || '';
        linhas.push(`• [${dt}] ${v.acao}${v.avaliador?.nome ? ' (' + v.avaliador.nome + ')' : ''}: ${txt}`);
      });
    }
    this.dialog.alert('Validação — Comissão de Planejamento', linhas.join('\n'));
  }

  public async edit(entrega: PlanoEntregaEntrega) {
    if (this.isEntregaBloqueadaPorAprovacao(entrega)) {
      this.dialog.alert('Entrega já aprovada', 'Esta ação/entrega já foi aprovada pela Comissão de Planejamento e não pode ser alterada.');
      return;
    }
    if(this.execucao) {
      this.grid!.edit(entrega);
    } else {
      entrega._status = entrega._status == "ADD" ? "ADD" : "EDIT";
      let index = this.items.indexOf(entrega);
      this.go.navigate({ route: ['gestao', 'plano-entrega', 'entrega'] }, {
        metadata: {
          plano_entrega: this.entity!,
          planejamento_id: this.planejamentoId,
          cadeia_valor_id: this.cadeiaValorId,
          unidade_id: this.unidadeId,
          entrega: entrega,
        },
        modalClose: async (modalResult) => {
          if (modalResult) {
            if (!this.isNoPersist) await this.dao?.save({...modalResult});
            this.items[index] = modalResult;
          };
        }
      });
    }
  }

  public async load(form: FormGroup, row: any) {
    this.form!.patchValue(row);
    this.form!.controls.meta.setValue(this.planoEntregaService.getValor(row.meta));
    this.form!.controls.realizado.setValue(this.planoEntregaService.getValor(row.realizado));
    this.cdRef.detectChanges();
  }

  public async save(form: FormGroup, row: any) {    
    let result = undefined;
    this.form!.markAllAsTouched();
    if (form.valid) {
      this.submitting = true;
      try {
        result = await this.dao?.update(row.id, {
          realizado: this.planoEntregaService.getEntregaValor(row.entrega, form.controls.realizado.value),
          progresso_realizado: form.controls.progresso_realizado.value
        }, this.join);
      } finally {
        this.submitting = false;
      }
    }
    return result;
  }

  public async delete(entrega: PlanoEntregaEntrega) {
    if (this.isEntregaBloqueadaPorAprovacao(entrega)) {
      this.dialog.alert('Entrega já aprovada', 'Esta ação/entrega já foi aprovada pela Comissão de Planejamento e não pode ser excluída.');
      return;
    }
    let confirm = await this.dialog.confirm("Exclui ?", "Deseja realmente excluir?");
    if (confirm) {
      let index = this.items.indexOf(entrega);
      if (this.isNoPersist) {
        if(entrega._status == "ADD"){
          this.items.splice(index, 1);
          this.cdRef.detectChanges();
        }
        else{
          this.dao!.validateDestroy(entrega).then(() => {
            entrega._status = "DELETE";
          }).catch((error) => {
            this.dialog.alert("Erro", "Erro ao excluir: " + (error?.message ? error?.message : error));
          });
        }
      } else {
        this.dao!.delete(entrega).then(() => {
          //this.grid!.query!.removeId(entrega.id);
          this.items.splice(index, 1);
          this.cdRef.detectChanges();
          this.dialog.topAlert("Registro excluído com sucesso!", 5000);
        }).catch((error) => {
          this.dialog.alert("Erro", "Erro ao excluir: " + (error?.message ? error?.message : error));
        });;
      };
    }
    
  }

  public async consult(entrega: PlanoEntregaEntrega) {
    this.go.navigate({route: ['gestao', 'plano-entrega', 'entrega', entrega.id, "consult"]}, {
      metadata: {
        plano_entrega: this.entity!,
        planejamento_id: this.planejamentoId,
        cadeia_valor_id: this.cadeiaValorId,
        unidade_id: this.unidadeId,
        entrega: entrega
      }
    });
  }

  public async showLogs(entrega: PlanoEntregaEntrega){
    this.go.navigate({ route: ['logs', 'change', entrega.id, 'consult'] })
  }

  public async showPlanejamento(objetivo_id: string){
    this.go.navigate({route: ['gestao', 'plano-entrega', 'entrega', 'objetivos', objetivo_id]}, { modal: true });
  }

  public async showCadeiaValor(processo_id: string){
    this.go.navigate({route: ['gestao', 'plano-entrega', 'entrega', 'processos', processo_id]}, {modal: true});  
  }

  public async showProgresso(entrega: PlanoEntregaEntrega){
    this.go.navigate({route: ['gestao', 'plano-entrega', 'entrega', 'progresso', entrega.id]}, {
      modal: true, 
      modalClose: (modalResult) => { 
        this.parent?.refresh(this.entity?.id);
      }
    });
  }

  public async registrarExecucao(entrega: PlanoEntregaEntrega){
    this.go.navigate({route: ['gestao', 'plano-entrega', 'entrega', 'progresso', entrega.id, 'new']}, {
      modal: true,
      modalClose: (modalResult) => {
        if (modalResult) {
          this.parent?.refresh(this.entity?.id);
        }
      }
    });
  }

  public async showDetalhes(entrega: PlanoEntregaEntrega){
    this.go.navigate({route: ['gestao', 'plano-entrega', 'entrega', entrega.id, "detalhes"]}, {
      metadata: {
        plano_entrega: this.entity!,
        planejamento_id: this.planejamentoId,
        cadeia_valor_id: this.cadeiaValorId,
        unidade_id: this.unidadeId,
        entrega: entrega
      }
    });    
  }

  public refreshComentarios(modalResult: any) {
    /* Atualiza os comentários após ser salvo pela própria tela de comentarios (persistent) */
    let row: PlanoEntregaEntrega | undefined = this.items.find(x => x.id == modalResult.id);
    if(row) row.comentarios = modalResult.comentarios || [];
  }

  public addItemHandleEtiquetas(): LookupItem | undefined {
    let result = undefined;
    if (this.etiqueta && this.etiqueta.selectedItem) {
      const item = this.etiqueta.selectedItem;
      const key = item.key?.length ? item.key : this.util.textHash(item.value);
      if (this.util.validateLookupItem(this.formEdit.controls.etiqueta.value, key)) {
        result = {
          key: key,
          value: item.value,
          color: item.color,
          icon: item.icon
        };
        this.formEdit.controls.etiqueta.setValue(null);
      }
    }
    return result;
  };

  public async onColumnEtiquetasEdit(row: any) {
    if (!this.etiquetasAscendentes.filter(e => e.data == row.unidade.id).length) {
      let ascendentes =  await this.carregaEtiquetasUnidadesAscendentes(row.unidade);
      this.etiquetasAscendentes.push(...ascendentes);
    }
    this.formEdit.controls.etiquetas.setValue(row.etiquetas);
    this.formEdit.controls.etiqueta.setValue(null);
    this.etiquetas = this.util.merge(row.tipo_atividade?.etiquetas, row.unidade?.etiquetas, (a, b) => a.key == b.key);
    this.etiquetas = this.util.merge(this.etiquetas, this.auth.usuario!.config?.etiquetas, (a, b) => a.key == b.key);
    this.etiquetas = this.util.merge(this.etiquetas, this.etiquetasAscendentes.filter(x => x.data == row.unidade.id), (a, b) => a.key == b.key);
  }

  public async carregaEtiquetasUnidadesAscendentes(unidadeAtual: Unidade) {
    let etiquetasUnidades: LookupItem[] = [];
    let path = (unidadeAtual?.path || "").split("/").filter(x => x?.length);
    if (path.length > 0) {
      let unidades = await this.unidadeDao.query({ where: [["id", "in", path]] }).asPromise();
      unidades.forEach(un => {
        etiquetasUnidades = this.util.merge(etiquetasUnidades, un.etiquetas, (a, b) => a.key == b.key);
      });
    }
    if (unidadeAtual?.id) {
      etiquetasUnidades.forEach(e => e.data = unidadeAtual.id);
    }
    return etiquetasUnidades;
  }

  public async onColumnEtiquetasSave(row: any) {
    try {
      const saved = await this.dao!.update(row.id, {
        etiquetas: this.formEdit.controls.etiquetas.value
      });
      row.etiquetas = this.formEdit.controls.etiquetas.value;
      return !!saved;
    } catch (error) {
      return false;
    }
  }

  public onEtiquetaConfigClick() {
    this.go.navigate({ route: ["configuracoes", "preferencia", "usuario", this.auth.usuario!.id], params: { etiquetas: true } }, {
      modal: true, modalClose: (modalResult) => {
        this.etiquetas = this.util.merge(this.etiquetas, this.auth.usuario!.config?.etiquetas, (a, b) => a.key == b.key);
        this.cdRef.detectChanges();
      }
    });
  }

  public async onColumnMetaEdit(row: any) {
    this.formEdit.controls.meta.setValue(this.planoEntregaService.getValor(row.meta));
    this.formEdit.controls.realizado.setValue(this.planoEntregaService.getValor(row.realizado));
  }
  
  public async onColumnMetaSave(row: any) {
    try {
      const realizado = this.planoEntregaService.getEntregaValor(row.entrega, this.formEdit.controls.realizado.value);
      const valorMeta = Number(this.formEdit?.controls.meta.value);
      const rawRealizado = this.formEdit?.controls.realizado.value;
      const valorRealizado = Number(rawRealizado);
      let totalRealizado = row.progresso_realizado ?? 0;
      if (rawRealizado !== null && rawRealizado !== undefined && rawRealizado !== '' && !isNaN(valorRealizado) && !isNaN(valorMeta) && valorMeta > 0) {
        totalRealizado = Number(Math.min(Math.max((valorRealizado / valorMeta) * 100, 0), 100).toFixed(2));
      }
      const saved = await this.dao!.update(row.id, {
        realizado: realizado,
        progresso_realizado: totalRealizado
      });

      row.realizado = (saved as any)?.realizado ?? realizado;
      row.progresso_realizado = (saved as any)?.progresso_realizado ?? totalRealizado;
      if (saved) {
        row.ultimo_progresso_at = (saved as any).ultimo_progresso_at ?? row.ultimo_progresso_at;
        row.ultimo_registro_execucao = (saved as any).ultimo_registro_execucao ?? row.ultimo_registro_execucao;
      }

      return !!saved;
    } catch (error) {
      return false;
    }
  }

  public async onColumnChecklistEdit(row: any) {
    this.formEdit.controls.progresso_realizado.setValue(row.progresso_realizado);
    this.checklist = this.util.clone(row.checklist);
  }

  public async onColumnChecklistSave(row: any) {
    const progresso = Number(this.formEdit.controls.progresso_realizado.value ?? 0);
    const metaNumerica = Number(this.planoEntregaService.getValor(row.meta || {}));
    const realizadoNum = !isNaN(metaNumerica) && metaNumerica > 0
      ? Math.round(metaNumerica * progresso / 100)
      : 0;
    const novoRealizado = this.planoEntregaService.getEntregaValor(row.entrega, realizadoNum);
    try {
      const saved = await this.dao!.update(row.id, {
        progresso_realizado: progresso,
        realizado: novoRealizado,
        checklist: this.checklist
      });
      row.progresso_realizado = (saved as any)?.progresso_realizado ?? progresso;
      row.checklist = this.checklist;
      row.realizado = (saved as any)?.realizado ?? novoRealizado;
      if (saved) {
        row.ultimo_progresso_at = (saved as any).ultimo_progresso_at ?? row.ultimo_progresso_at;
        row.ultimo_registro_execucao = (saved as any).ultimo_registro_execucao ?? row.ultimo_registro_execucao;
      }
      return !!saved;
    } catch (error) {
      return false;
    }
  }
  
  public getObjetivos(row: any){
    return row.objetivos.filter((x: any) => x._status != 'DELETE');
  }

  public isMetaEditavel(){
    return this.execucao && this.entity?.status !== "CONCLUIDO";
  }
}
