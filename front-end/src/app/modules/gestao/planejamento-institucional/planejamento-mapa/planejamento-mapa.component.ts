import { Component, Injector, ViewChild } from '@angular/core';
import { AbstractControl, FormGroup } from '@angular/forms';
import { DndDropEvent, DropEffect } from 'ngx-drag-drop';
import { EditableFormComponent } from 'src/app/components/editable-form/editable-form.component';
import { InputSelectComponent } from 'src/app/components/input/input-select/input-select.component';
import { ToolbarButton } from 'src/app/components/toolbar/toolbar-types';
import { EixoTematicoDaoService } from 'src/app/dao/eixo-tematico-dao.service';
import { PilarBscDaoService } from 'src/app/dao/pilar-bsc-dao.service';
import { PlanejamentoDaoService } from 'src/app/dao/planejamento-dao.service';
import { PlanejamentoObjetivoDaoService } from 'src/app/dao/planejamento-objetivo-dao.service';
import { QueryContext } from 'src/app/dao/query-context';
import { IIndexable } from 'src/app/models/base.model';
import { EixoTematico } from 'src/app/models/eixo-tematico.model';
import { PilarBsc } from 'src/app/models/pilar-bsc.model';
import { PlanejamentoObjetivo } from 'src/app/models/planejamento-objetivo.model';
import { Planejamento } from 'src/app/models/planejamento.model';
import { PageFrameBase } from 'src/app/modules/base/page-frame-base';
import { LookupItem } from 'src/app/services/lookup.service';

export type EixoPlanejamento = {
  id?: string,
  eixo: EixoTematico,
  eixo_tematico_id: string,
  objetivos: PlanejamentoObjetivo[]
}

export type PilarBscGrupo = {
  pilar: PilarBsc,
  eixos: EixoPlanejamento[]
}

@Component({
    selector: 'planejamento-mapa',
    templateUrl: './planejamento-mapa.component.html',
    styleUrls: ['./planejamento-mapa.component.scss'],
    standalone: false
})
export class PlanejamentoMapaComponent extends PageFrameBase {
  @ViewChild(EditableFormComponent, { static: false }) public editableForm?: EditableFormComponent;
  @ViewChild('planejamentoInstitucional', { static: false }) public planejamentoInstitucional?: InputSelectComponent;

  public get canEdit(): boolean {
    return this.auth.canEditPlanejamento();
  }
  public planejamentos: LookupItem[] = [];
  public planejamento?: Planejamento;
  public eixos: EixoPlanejamento[] = [];
  public pilaresBsc: PilarBsc[] = [];
  public gruposBsc: PilarBscGrupo[] = [];
  public modoVisao: 'bsc' | 'detalhado' = 'bsc';
  public objetivoSelecionado: { eixo: EixoPlanejamento, objetivo: PlanejamentoObjetivo } | null = null;
  public gerenciandoPilares = false;
  public salvandoPilar = false;
  public pilarEditando: Partial<PilarBsc> = { codigo: '', nome: '', ordem: 1, cor: '#2D3744' };
  public query?: QueryContext<Planejamento>;
  public objetivoDao?: PlanejamentoObjetivoDaoService;
  public pilarBscDao: PilarBscDaoService;
  public eixoTematicoDao: EixoTematicoDaoService;
  public objetivos: PlanejamentoObjetivo[] = [];
  public subObjetivosMenu: ToolbarButton = {
    icon: "bi bi-three-dots-vertical",
    color: "transparent-black p-1 py-0",
    items: []
  };

  constructor(public injector: Injector) {
    super(injector);
    const items: ToolbarButton[] = [
      {
        icon: "bi bi-file-earmark-bar-graph",
        label: "Entregas",
        onClick: this.onObjetivoClick.bind(this)
      }
    ];
    if (this.canEdit) {
      items.push(
        {
          icon: "bi bi-pencil-square",
          label: "Alterar",
          onClick: this.onObjetivoEditClick.bind(this)
        },
        {
          icon: "bi bi-trash",
          label: "Excluir",
          onClick: this.onObjetivoDeleteClick.bind(this)
        }
      );
    }
    this.subObjetivosMenu.items = items;
    this.dao = injector.get<PlanejamentoDaoService>(PlanejamentoDaoService);
    this.objetivoDao = injector.get<PlanejamentoObjetivoDaoService>(PlanejamentoObjetivoDaoService);
    this.pilarBscDao = injector.get<PilarBscDaoService>(PilarBscDaoService);
    this.eixoTematicoDao = injector.get<EixoTematicoDaoService>(EixoTematicoDaoService);
    this.join = ['objetivos'];
    this.title = this.lex.translate("Objetivos") + ' ' + this.lex.translate('do Planejamento Institucional');
    this.form = this.fh.FormBuilder({
      planejamento_id: {default: null},
      todos: {default: false}
    }, this.cdRef, this.validate);
  }

  ngAfterViewInit(): void {
    super.ngAfterViewInit();
    this.loadData(this.entity);
  }

  public validate = (control: AbstractControl, controlName: string) => {
    let result = null;
    return result;
  }

  public async loadData(entity: IIndexable, form?: FormGroup) {
    this.query = this.dao!.query({ where: [["data_arquivamento", "==", null]], orderBy: [["data_inicio", "desc"]] }) as QueryContext<Planejamento>;
    this.query!.asPromise().then(planejamentos => {
      this.planejamentos = planejamentos.map(x => Object.assign({} as LookupItem, {
        key: x.id,
        value: x.nome,
        data: x
      }));
      this.pilaresBsc = ((this.query?.extra?.pilares_bsc || []) as PilarBsc[])
        .slice()
        .sort((a, b) => (a.ordem || 0) - (b.ordem || 0));
      this.cdRef.detectChanges();
      this.form!.controls.planejamento_id.setValue(this.planejamentos.length ? this.planejamentos[0].key : null);
    });
  }

  public get valoresFormatados(): string {
    const vals = (this.planejamento?.valores || []) as Array<any>;
    return vals
      .map(v => typeof v === 'string' ? v : (v?.value || v?.nome || ''))
      .filter(v => !!v)
      .join(', ');
  }

  public codigoCurtoEixo(eixo: EixoTematico): string {
    const nome = eixo?.nome || '';
    const mNome = nome.match(/Eixo\s+Estrat[eé]gico\s+(\d+)/i);
    if (mNome) return `E${mNome[1]}`;
    const mDesc = (eixo?.descricao || '').match(/\[(E\d+)\]/i);
    if (mDesc) return mDesc[1].toUpperCase();
    return '';
  }

  public tituloCurtoEixo(eixo: EixoTematico): string {
    const cod = this.codigoCurtoEixo(eixo);
    const limpo = (eixo?.nome || '').replace(/^Eixo\s+Estrat[eé]gico\s+\d+\s*[–-]\s*/i, '').trim();
    return cod ? `${cod} – ${limpo}` : (eixo?.nome || '');
  }

  public codigoObjetivo(eixo: EixoTematico, obj: PlanejamentoObjetivo, idx: number): string {
    const codEixo = this.codigoCurtoEixo(eixo);
    const mObj = (obj?.nome || '').match(/^O(\d+)\s*[:\-–]/i);
    const num = mObj ? mObj[1].padStart(2, '0') : String(idx + 1).padStart(2, '0');
    return codEixo ? `${codEixo}.${num}` : `O${num}`;
  }

  public tituloObjetivoLimpo(obj: PlanejamentoObjetivo): string {
    return (obj?.nome || '').replace(/^O\d+\s*[:\-–]\s*/i, '').trim();
  }

  public corSuave(hex: string | undefined, alpha: number): string {
    const clean = (hex || '#1D429B').replace('#', '').trim();
    if (!/^[0-9a-fA-F]{6}$/.test(clean)) {
      return `rgba(29, 66, 155, ${alpha})`;
    }
    const r = parseInt(clean.substring(0, 2), 16);
    const g = parseInt(clean.substring(2, 4), 16);
    const b = parseInt(clean.substring(4, 6), 16);
    return `rgba(${r}, ${g}, ${b}, ${alpha})`;
  }

  public selecionarObjetivo(eixo: EixoPlanejamento, objetivo: PlanejamentoObjetivo): void {
    if (this.objetivoSelecionado?.objetivo.id === objetivo.id) {
      this.objetivoSelecionado = null;
    } else {
      this.objetivoSelecionado = { eixo, objetivo };
    }
    this.cdRef.detectChanges();
  }

  public fecharDetalheObjetivo(): void {
    this.objetivoSelecionado = null;
    this.cdRef.detectChanges();
  }

  public toggleGerenciarPilares(): void {
    this.gerenciandoPilares = !this.gerenciandoPilares;
    if (this.gerenciandoPilares) {
      this.resetarFormularioPilar();
    }
    this.cdRef.detectChanges();
  }

  public resetarFormularioPilar(): void {
    const proximaOrdem = this.pilaresBsc.length + 1;
    this.pilarEditando = {
      id: undefined,
      codigo: `BSC-${proximaOrdem}`,
      nome: '',
      ordem: proximaOrdem,
      cor: '#2D3744',
      descricao: ''
    };
  }

  public editarPilar(pilar: PilarBsc): void {
    this.pilarEditando = { ...pilar };
    this.cdRef.detectChanges();
  }

  public async salvarPilar(): Promise<void> {
    const nome = (this.pilarEditando.nome || '').trim();
    if (!nome || this.salvandoPilar) return;
    this.salvandoPilar = true;
    try {
      const entity = new PilarBsc({
        ...this.pilarEditando,
        nome,
        codigo: (this.pilarEditando.codigo || '').trim() || `BSC-${this.pilarEditando.ordem || 1}`,
        ordem: Number(this.pilarEditando.ordem || 1),
        cor: this.pilarEditando.cor || '#2D3744',
      });
      await this.pilarBscDao.save(entity);
      await this.recarregarEstruturaBsc();
      this.resetarFormularioPilar();
    } finally {
      this.salvandoPilar = false;
      this.cdRef.detectChanges();
    }
  }

  public async excluirPilar(pilar: PilarBsc): Promise<void> {
    if (!this.canEdit) return;
    const ok = await this.dialog.confirm('Excluir Pilar BSC?', `Deseja excluir o pilar "${pilar.nome}"? Os eixos vinculados permanecerão preservados.`);
    if (!ok) return;
    await this.pilarBscDao.delete(pilar);
    await this.recarregarEstruturaBsc();
  }

  public async alterarPilarDoEixo(eixo: EixoTematico, pilarId: string): Promise<void> {
    if (!this.canEdit) return;
    await this.eixoTematicoDao.update(eixo.id, { pilar_bsc_id: pilarId || null });
    await this.recarregarEstruturaBsc();
  }

  private async recarregarEstruturaBsc(): Promise<void> {
    const [pilares, eixos] = await Promise.all([
      this.pilarBscDao.query({ orderBy: [["ordem", "asc"], ["nome", "asc"]] }).asPromise(),
      this.eixoTematicoDao.query({ orderBy: [["ordem_bsc", "asc"], ["nome", "asc"]] }).asPromise(),
    ]);
    this.pilaresBsc = (pilares || []).slice().sort((a, b) => (a.ordem || 0) - (b.ordem || 0));
    if (this.query?.extra) {
      this.query.extra.pilares_bsc = this.pilaresBsc;
      this.query.extra.eixos = eixos || [];
    }
    this.montarEixosEGruposBsc();
    this.cdRef.detectChanges();
  }

  public objetivosPai(filhoId: string) {
    let items: PlanejamentoObjetivo[] = [];
    let addItens = (list: PlanejamentoObjetivo[]) => {
      for(let item of list) {
        if(item.id != filhoId) {
          items.push(item);
          addItens(this.objetivos.filter(x => x.objetivo_pai_id == item.id).sort((a,b) => a.sequencia - b.sequencia));
        }
      }
    }
    addItens(this.objetivos.filter(x => !x.objetivo_pai_id).sort((a,b) => a.sequencia - b.sequencia));
    return items;
  }

  public marcador(row: PlanejamentoObjetivo): string {
    let level = row._metadata?.level || 0;
    return level < 1 ? "" : (level < 2 ? "• " : (level < 3 ? "- " : "+ "));
  }

  public objetivosEixo(eixoId: string) {
    let objetivos = this.planejamento?.objetivos?.filter(y => y.eixo_tematico_id == eixoId && !y.objetivo_pai_id).sort((a, b) => a.sequencia - b.sequencia) || [];
    let recursivo = (list: PlanejamentoObjetivo[], level: number) => {
      for(let item of list) {
        item.objetivos = this.planejamento?.objetivos?.filter(y => y.objetivo_pai_id == item.id).sort((a, b) => a.sequencia - b.sequencia) || [];
        item._metadata = Object.assign(item._metadata || {}, { level })
        recursivo(item.objetivos, level + 1);
      }
    }
    recursivo(objetivos, 0);
    return objetivos;
  }

  private montarEixosEGruposBsc(): void {
    const todosEixos = ((this.query?.extra?.eixos || []) as EixoTematico[])
      .filter((x: EixoTematico) => this.form?.controls.todos.value || this.planejamento?.objetivos?.find(y => y.eixo_tematico_id == x.id));

    this.eixos = todosEixos
      .map((x: EixoTematico) => Object.assign({} as EixoPlanejamento, {
        eixo: x,
        eixo_tematico_id: x.id,
        objetivos: this.objetivosEixo(x.id)
      }))
      .sort((a, b) => (a.eixo.ordem_bsc || 0) - (b.eixo.ordem_bsc || 0) || (a.eixo.nome || '').localeCompare(b.eixo.nome || ''));

    const grupos: PilarBscGrupo[] = [];
    const alocados = new Set<string>();

    for (const pilar of this.pilaresBsc) {
      const eixosDoPilar = this.eixos.filter(e => e.eixo.pilar_bsc_id === pilar.id);
      if (eixosDoPilar.length > 0 || this.form?.controls.todos.value) {
        grupos.push({ pilar, eixos: eixosDoPilar });
        eixosDoPilar.forEach(e => alocados.add(e.eixo.id));
      }
    }

    const semPilar = this.eixos.filter(e => !alocados.has(e.eixo.id));
    if (semPilar.length > 0) {
      grupos.push({
        pilar: new PilarBsc({ id: '__outros__', codigo: 'OUTROS', nome: 'Outros Eixos', ordem: 999, cor: '#475569' }),
        eixos: semPilar
      });
    }

    this.gruposBsc = grupos;

    // Atualiza seleção se o objetivo ainda existe
    if (this.objetivoSelecionado) {
      const eixoAtual = this.eixos.find(e => e.eixo.id === this.objetivoSelecionado!.eixo.eixo.id);
      const objAtual = eixoAtual?.objetivos.find(o => o.id === this.objetivoSelecionado!.objetivo.id);
      this.objetivoSelecionado = (eixoAtual && objAtual) ? { eixo: eixoAtual, objetivo: objAtual } : null;
    }
  }

  public onPlanejamentoChange() {
    if(this.planejamentoInstitucional!.selectedItem) {
      this.dao!.getById(this.planejamentoInstitucional!.selectedItem?.key, this.join).then(planejamento => {
        this.planejamento = planejamento as Planejamento;
        this.objetivos = this.planejamento.objetivos || [];
        this.montarEixosEGruposBsc();
        this.cdRef.detectChanges();
      });
    }
  }

  public onTodosChange() {
    this.onPlanejamentoChange();
  }

  public onObjetivoClick(data: any) {
    let objetivo = data as PlanejamentoObjetivo;
    this.go.navigate({route: ['gestao', 'plano-entrega', 'entrega', 'objetivos', objetivo.id]});
  }

  public onObjetivoAddClick(data: any) {
    if (!this.canEdit) return;
    let eixoId = data?.eixo?.id || data?.eixo_tematico_id || data?.id;
    let eixo = this.eixos.find(x => x.eixo.id == eixoId);
    let eixoTematico = data?.eixo || eixo?.eixo;
    let objetivo = new PlanejamentoObjetivo({
      _status: 'ADD',
      id: this.dao!.generateUuid(),
      planejamento_id: this.planejamento?.id,
      eixo_tematico_id: eixoTematico?.id,
      eixo_tematico: eixoTematico,
      sequencia: eixo?.objetivos.length ? (eixo.objetivos[0].sequencia || 0) : 0
    });
    this.go.navigate({ route: ['gestao', 'planejamento', 'objetivo'] }, {
      metadata: {
        planejamento: this.planejamento!,
        objetivo: objetivo,
        objetivos: this.objetivosPai(objetivo.id)
      },
      modalClose: async (modalResult) => {
        if (modalResult) this.objetivoDao!.save(modalResult).then(() => this.onPlanejamentoChange());
      }
    });
  }

  public onObjetivoDeleteClick(data: any) {
    if (!this.canEdit) return;
    let objetivo = data as PlanejamentoObjetivo;
    this.dialog.confirm("Exclui ?", "Deseja realmente excluir?").then(confirm => {
      if (confirm) this.objetivoDao!.delete(objetivo).then(() => this.onPlanejamentoChange());
    });
  }

  public onObjetivoEditClick(data: any) {
    if (!this.canEdit) return;
    let objetivo = data as PlanejamentoObjetivo;
    this.go.navigate({ route: ['gestao', 'planejamento', 'objetivo'] }, {
      metadata: { planejamento: this.planejamento!, objetivo: objetivo }, modalClose: async (modalResult) => {
        if (modalResult) this.objetivoDao?.save(modalResult).then(() => this.onPlanejamentoChange());
      }
    });
  }

  /* Drag & Drop */
  onObjetivoDrop(event: DndDropEvent, dropped: EixoPlanejamento | PlanejamentoObjetivo) {
    if (!this.canEdit) return;
    dropped.objetivos = dropped.objetivos || [];
    let objetivo = event.data as PlanejamentoObjetivo;
    let index = typeof event.index === 'undefined' ? dropped.objetivos.length : event.index;
    let neighborhood = index ? (dropped.objetivos[index] || dropped.objetivos[index-1] || undefined) : undefined;
    dropped.objetivos.splice(index, 0, objetivo);
    this.loading = true;
    this.objetivoDao?.update(objetivo.id, {
      eixo_tematico_id: dropped.eixo_tematico_id,
      objetivo_pai_id: dropped.id || null,
      sequencia: neighborhood?.sequencia || 0
    }).then(() => this.onPlanejamentoChange()).finally(() => this.loading = false);
  }

  onObjetivoDragEnd(event: DragEvent) {}

  onObjetivoDragged(item: any, dragged: EixoPlanejamento | PlanejamentoObjetivo, effect: DropEffect) {
    dragged.objetivos = dragged.objetivos || [];
    dragged.objetivos.splice(dragged.objetivos.indexOf(item), 1);
  }

  onObjetivoDragStart(event: DragEvent) {}

}
