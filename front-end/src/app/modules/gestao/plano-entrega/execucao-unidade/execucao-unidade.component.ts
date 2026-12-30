import { ChangeDetectorRef, Component, HostListener, OnInit } from '@angular/core';
import { ActivatedRoute } from '@angular/router';
import { firstValueFrom } from 'rxjs';
import { PlanoEntregaDaoService } from 'src/app/dao/plano-entrega-dao.service';
import { PlanoEntrega } from 'src/app/models/plano-entrega.model';
import { DialogService } from 'src/app/services/dialog.service';
import {
  CheckinItemPayload,
  ChecklistItemExecucao,
  EntregaExecucaoItem,
  ExecucaoUnidadeApiClient,
  FiltroSituacaoExecucao,
  HistoricoExecucaoItem,
  ObjetivoEntregaResumo,
  PainelExecucaoResponse,
  PlanoExecucaoResumo,
  ResponsavelDisponivelItem,
  StatusExecucao,
} from './execucao-unidade-api.client';

interface MetaHierarquiaModal {
  codigo: string;
  titulo: string;
  descricaoLimpa: string;
  objetivoPai: string | null;
  eixo: string | null;
  eixoCor: string;
  pilarBsc: string | null;
  pilarBscCor: string;
  periodicidade: string | null;
  metaFinalTexto: string | null;
}

interface LoteRascunho {
  alterado: boolean;
  progresso_realizado: number;
  status_execucao: StatusExecucao;
  registro_execucao: string;
  processo_sei: string;
}

@Component({
  selector: 'app-execucao-unidade',
  templateUrl: './execucao-unidade.component.html',
  styleUrls: ['./execucao-unidade.component.scss'],
  standalone: false,
})
export class ExecucaoUnidadeComponent implements OnInit {
  public carregando = false;
  public salvando = false;
  public carregandoHistorico = false;
  public erroMensagem: string | null = null;
  public painel: PainelExecucaoResponse | null = null;

  public filtros: {
    unidade_id: string;
    incluir_subordinadas: boolean;
    filtro_situacao: FiltroSituacaoExecucao;
    busca: string;
    status_plano: 'ATIVO' | 'VALIDOS';
    responsavel_id: string;
  } = {
    unidade_id: '',
    incluir_subordinadas: false,
    filtro_situacao: 'TODAS',
    busca: '',
    status_plano: 'ATIVO',
    responsavel_id: '',
  };

  public modoLote = false;
  public filtroVisivel = true;
  public modoMinhasAcoes = false;
  public rascunhosLote: Record<string, LoteRascunho> = {};

  public entregaCheckin: EntregaExecucaoItem | null = null;
  public checkinForm: {
    realizado_valor: any;
    progresso_realizado: number;
    status_execucao: StatusExecucao;
    registro_execucao: string;
    processo_sei: string;
    link_evidencia: string;
    checklist: ChecklistItemExecucao[];
  } = this.novoFormCheckin();

  public historicoEntrega: EntregaExecucaoItem | null = null;
  public historicoItens: HistoricoExecucaoItem[] = [];

  public acaoPlanoModal: 'CONCLUIR' | 'CANCELAR_CONCLUSAO' | null = null;
  public planoSelecionadoAcaoId = '';
  public justificativaAcaoPlano = '';
  public executandoAcaoPlano = false;

  public entregaDelegacao: EntregaExecucaoItem | null = null;
  public responsavelDelegacaoId = '';
  public buscaResponsavelModal = '';
  public salvandoDelegacao = false;

  public entregaPrazoModal: EntregaExecucaoItem | null = null;
  public prazoForm = {
    prazo_texto: '',
    data_fim: '',
    justificativa: '',
    processo_sei: '',
  };
  public salvandoPrazo = false;

  public metaDetalhesModal: MetaHierarquiaModal | null = null;

  public readonly situacoesOptions: Array<{ key: StatusExecucao; label: string }> = [
    { key: 'NAO_INICIADO', label: 'Não iniciado' },
    { key: 'EM_ANDAMENTO', label: 'Em andamento' },
    { key: 'CONCLUIDO', label: 'Concluído' },
    { key: 'BLOQUEADO', label: 'Bloqueado' },
  ];

  public readonly atalhosPercentuais = [0, 25, 50, 75, 100];

  constructor(
    private readonly api: ExecucaoUnidadeApiClient,
    private readonly planoEntregaDao: PlanoEntregaDaoService,
    private readonly route: ActivatedRoute,
    private readonly dialog: DialogService,
    private readonly cdRef: ChangeDetectorRef
  ) {}

  ngOnInit(): void {
    this.modoMinhasAcoes = Boolean(this.route.snapshot.data?.['apenasMinhas']);

    const unidadeQuery = this.route.snapshot.queryParamMap.get('unidade_id');
    if (unidadeQuery) {
      this.filtros.unidade_id = unidadeQuery;
    }

    const situacaoQuery = this.route.snapshot.queryParamMap.get('filtro_situacao');
    if (situacaoQuery && ['TODAS', 'SEM_CHECKIN', 'ATRASADAS', 'EM_ANDAMENTO', 'CONCLUIDAS'].includes(situacaoQuery.toUpperCase())) {
      this.filtros.filtro_situacao = situacaoQuery.toUpperCase() as FiltroSituacaoExecucao;
    }

    const buscaQuery = this.route.snapshot.queryParamMap.get('busca');
    if (buscaQuery) {
      this.filtros.busca = buscaQuery;
    }

    const responsavelQuery = this.route.snapshot.queryParamMap.get('responsavel_id');
    if (responsavelQuery) {
      this.filtros.responsavel_id = responsavelQuery;
    } else if (this.modoMinhasAcoes) {
      this.filtros.responsavel_id = 'MEUS';
    }

    this.carregarPainel();
  }

  public get planoUnicoExibido(): PlanoExecucaoResumo | null {
    const planos = this.painel?.planos || [];
    return planos.length === 1 ? planos[0] : null;
  }

  public get exibirContextoPlanoNaLinha(): boolean {
    return (this.painel?.planos?.length || 0) > 1 || this.filtros.incluir_subordinadas;
  }

  @HostListener('document:keydown.escape')
  public onEscapeKey(): void {
    if (this.metaDetalhesModal) {
      this.fecharDetalhesMeta();
    }
  }

  public abrirDetalhesMeta(item: MetaHierarquiaModal): void {
    this.metaDetalhesModal = item;
    this.cdRef.detectChanges();
  }

  public fecharDetalhesMeta(): void {
    this.metaDetalhesModal = null;
    this.cdRef.detectChanges();
  }

  public extrairCodigosOkr(objetivos?: ObjetivoEntregaResumo[]): MetaHierarquiaModal[] {
    if (!objetivos?.length) return [];
    const vistos = new Set<string>();
    const codigos: MetaHierarquiaModal[] = [];
    for (const obj of objetivos) {
      const nome = (obj.nome || '').trim();
      if (!nome) continue;
      const matchColchetes = nome.match(/\[([^\]]+)\]/);
      const matchKr = nome.match(/\b(E\d+\.O\d+(?:\.KR\d+)?|KR\d+|OE\d+)\b/i);
      const codigo = matchColchetes?.[1]?.trim()
        || matchKr?.[1]?.toUpperCase()
        || (nome.length > 14 ? nome.slice(0, 14) + '…' : nome);
      if (!vistos.has(codigo)) {
        vistos.add(codigo);
        const descricaoLimpa = nome
          .replace(/^Meta\s*\(KR\)\s*:\s*/i, '')
          .replace(/^\[[^\]]+\]\s*/, '')
          .replace(/^KR\d+\s*:\s*/i, '')
          .trim() || nome;

        let metaFinalTexto: string | null = null;
        if (obj.meta_final !== null && obj.meta_final !== undefined) {
          const val = Number.isInteger(obj.meta_final) ? String(obj.meta_final) : String(obj.meta_final).replace('.', ',');
          const unRaw = (obj.unidade_medida || '').trim();
          const un = unRaw === '%' ? '%' : (unRaw ? ` ${unRaw}` : '');
          const ano = obj.ano_meta_final ? ` (até ${obj.ano_meta_final})` : '';
          metaFinalTexto = `${val}${un}${ano}`;
        }

        const periodicidadeFmt = obj.periodicidade
          ? obj.periodicidade.charAt(0).toUpperCase() + obj.periodicidade.slice(1).toLowerCase()
          : null;

        codigos.push({
          codigo,
          titulo: nome,
          descricaoLimpa,
          objetivoPai: obj.objetivo_pai || null,
          eixo: obj.eixo || null,
          eixoCor: obj.eixo_cor || '#0f2b4c',
          pilarBsc: obj.pilar_bsc || null,
          pilarBscCor: obj.pilar_bsc_cor || '#2d3744',
          periodicidade: periodicidadeFmt,
          metaFinalTexto,
        });
      }
    }
    return codigos;
  }

  public get planosConcluiveis(): PlanoExecucaoResumo[] {
    return (this.painel?.planos || []).filter((p) => p.pode_concluir);
  }

  public get planosCancelaveisConclusao(): PlanoExecucaoResumo[] {
    return (this.painel?.planos || []).filter((p) => p.pode_cancelar_conclusao);
  }

  public get planosDaAcaoModal(): PlanoExecucaoResumo[] {
    if (this.acaoPlanoModal === 'CONCLUIR') return this.planosConcluiveis;
    if (this.acaoPlanoModal === 'CANCELAR_CONCLUSAO') return this.planosCancelaveisConclusao;
    return [];
  }

  public get planoSelecionadoAcao(): PlanoExecucaoResumo | null {
    return this.planosDaAcaoModal.find((p) => p.id === this.planoSelecionadoAcaoId) || this.planosDaAcaoModal[0] || null;
  }

  public abrirAcaoPlano(acao: 'CONCLUIR' | 'CANCELAR_CONCLUSAO'): void {
    const lista = acao === 'CONCLUIR' ? this.planosConcluiveis : this.planosCancelaveisConclusao;
    if (!lista.length) return;
    this.acaoPlanoModal = acao;
    this.planoSelecionadoAcaoId = lista[0].id;
    this.justificativaAcaoPlano = '';
    this.cdRef.detectChanges();
  }

  public fecharAcaoPlano(): void {
    if (this.executandoAcaoPlano) return;
    this.acaoPlanoModal = null;
    this.planoSelecionadoAcaoId = '';
    this.justificativaAcaoPlano = '';
    this.cdRef.detectChanges();
  }

  public async confirmarAcaoPlano(): Promise<void> {
    const plano = this.planoSelecionadoAcao;
    if (!plano || !this.acaoPlanoModal) return;

    if (this.acaoPlanoModal === 'CONCLUIR' && plano.entregas_sem_registro > 0) {
      await this.dialog.alert(
        'Pendência de registro',
        `Existem ${plano.entregas_sem_registro} ação(ões) sem nenhum registro de execução. Registre ao menos um check-in em cada ação antes de concluir o plano.`
      );
      return;
    }

    const justificativa = (this.justificativaAcaoPlano || '').trim();
    if (justificativa.length < 3) {
      await this.dialog.alert('Justificativa obrigatória', 'Informe uma justificativa (mínimo de 3 caracteres).');
      return;
    }

    this.executandoAcaoPlano = true;
    try {
      const entity = { id: plano.id } as PlanoEntrega;
      if (this.acaoPlanoModal === 'CONCLUIR') {
        await this.planoEntregaDao.concluir(entity, justificativa);
        this.dialog.topAlert(`Plano #${plano.numero || ''} concluído com sucesso!`, 4000);
      } else {
        await this.planoEntregaDao.cancelarConclusao(entity, justificativa);
        this.dialog.topAlert(`Conclusão do Plano #${plano.numero || ''} cancelada com sucesso!`, 4000);
      }
      this.acaoPlanoModal = null;
      await this.carregarPainel();
    } catch (err: any) {
      const msg = typeof err === 'string' ? err : this.extrairErro(err, 'Falha ao atualizar status do plano.');
      await this.dialog.alert('Não foi possível concluir a operação', msg);
    } finally {
      this.executandoAcaoPlano = false;
      this.cdRef.detectChanges();
    }
  }

  public async carregarPainel(): Promise<void> {
    this.carregando = true;
    this.erroMensagem = null;
    try {
      const data = await firstValueFrom(
        this.api.obterPainelExecucao({
          unidade_id: this.filtros.unidade_id || undefined,
          incluir_subordinadas: this.filtros.incluir_subordinadas,
          filtro_situacao: this.filtros.filtro_situacao,
          busca: this.filtros.busca,
          status_plano: this.filtros.status_plano,
          responsavel_id: this.filtros.responsavel_id || undefined,
        })
      );
      this.painel = data;
      if (data.unidade_selecionada_id && !this.filtros.unidade_id && !this.modoMinhasAcoes) {
        this.filtros.unidade_id = data.unidade_selecionada_id;
      }
      this.inicializarRascunhosLote(data.entregas || []);
    } catch (err: any) {
      this.erroMensagem = this.extrairErro(err, 'Falha ao carregar ações setoriais da unidade.');
    } finally {
      this.carregando = false;
      this.cdRef.detectChanges();
    }
  }

  public aplicarFiltroSituacao(situacao: FiltroSituacaoExecucao): void {
    this.filtros.filtro_situacao = situacao;
    this.carregarPainel();
  }

  public limparFiltros(): void {
    this.filtros.filtro_situacao = 'TODAS';
    this.filtros.busca = '';
    this.filtros.status_plano = 'ATIVO';
    this.filtros.incluir_subordinadas = false;
    this.filtros.responsavel_id = this.modoMinhasAcoes ? 'MEUS' : '';
    if (this.modoMinhasAcoes) {
      this.filtros.unidade_id = '';
    }
    this.carregarPainel();
  }

  public get responsaveisFiltradosModal(): ResponsavelDisponivelItem[] {
    const lista = this.painel?.responsaveis_disponiveis || [];
    const termo = (this.buscaResponsavelModal || '').trim().toLowerCase();
    if (!termo) return lista;
    return lista.filter((r) =>
      r.nome.toLowerCase().includes(termo)
      || r.apelido.toLowerCase().includes(termo)
      || r.unidade_sigla.toLowerCase().includes(termo)
    );
  }

  public abrirDelegacao(entrega: EntregaExecucaoItem): void {
    this.entregaDelegacao = entrega;
    this.responsavelDelegacaoId = entrega.responsavel_id || '';
    this.buscaResponsavelModal = '';
    this.cdRef.detectChanges();
  }

  public fecharDelegacao(): void {
    if (this.salvandoDelegacao) return;
    this.entregaDelegacao = null;
    this.responsavelDelegacaoId = '';
    this.buscaResponsavelModal = '';
    this.cdRef.detectChanges();
  }

  public abrirAjustePrazo(entrega: EntregaExecucaoItem): void {
    this.entregaPrazoModal = entrega;
    this.prazoForm = {
      prazo_texto: entrega.prazo_texto || '',
      data_fim: entrega.data_fim ? entrega.data_fim.substring(0, 10) : '',
      justificativa: '',
      processo_sei: entrega.ultima_evidencia_sei || '',
    };
    this.cdRef.detectChanges();
  }

  public fecharAjustePrazo(): void {
    if (this.salvandoPrazo) return;
    this.entregaPrazoModal = null;
    this.cdRef.detectChanges();
  }

  public async salvarAjustePrazo(): Promise<void> {
    if (!this.entregaPrazoModal) return;
    const texto = (this.prazoForm.prazo_texto || '').trim();
    const dataFim = (this.prazoForm.data_fim || '').trim();
    if (!texto && !dataFim) {
      await this.dialog.alert('Campos obrigatórios', 'Informe o texto descritivo do prazo ou uma data-alvo.');
      return;
    }

    this.salvandoPrazo = true;
    try {
      await firstValueFrom(
        this.api.ajustarPrazo(this.entregaPrazoModal.id, {
          prazo_texto: texto || null,
          data_fim: dataFim || null,
          justificativa: (this.prazoForm.justificativa || '').trim() || null,
          processo_sei: (this.prazoForm.processo_sei || '').trim() || null,
        })
      );
      this.dialog.topAlert('Prazo atualizado e sincronizado em todos os módulos e relatórios.', 3500);
      this.entregaPrazoModal = null;
      await this.carregarPainel();
    } catch (err: any) {
      await this.dialog.alert('Não foi possível ajustar o prazo', this.extrairErro(err, 'Falha ao atualizar prazo.'));
    } finally {
      this.salvandoPrazo = false;
      this.cdRef.detectChanges();
    }
  }

  public async salvarDelegacao(): Promise<void> {
    if (!this.entregaDelegacao) return;
    this.salvandoDelegacao = true;
    try {
      const respId = this.responsavelDelegacaoId.trim() || null;
      const res = await firstValueFrom(this.api.delegarResponsavel(this.entregaDelegacao.id, respId));
      this.dialog.topAlert(
        res.responsavel_nome
          ? `Ação delegada para ${res.responsavel_nome}.`
          : 'Delegação removida com sucesso.',
        4000
      );
      this.entregaDelegacao = null;
      await this.carregarPainel();
    } catch (err: any) {
      await this.dialog.alert('Erro ao delegar ação', this.extrairErro(err, 'Não foi possível atualizar o responsável pela ação.'));
    } finally {
      this.salvandoDelegacao = false;
      this.cdRef.detectChanges();
    }
  }

  public get gruposPorPlano(): Array<{
    chave: string;
    unidade_sigla: string;
    plano_numero: number | null | undefined;
    plano_nome: string;
    plano_status: string;
    entregas: EntregaExecucaoItem[];
  }> {
    const entregas = this.painel?.entregas || [];
    const mapa = new Map<string, {
      chave: string;
      unidade_sigla: string;
      plano_numero: number | null | undefined;
      plano_nome: string;
      plano_status: string;
      entregas: EntregaExecucaoItem[];
    }>();
    for (const e of entregas) {
      const chave = e.plano_entrega_id || `${e.unidade_sigla}-${e.plano_numero || ''}`;
      let grupo = mapa.get(chave);
      if (!grupo) {
        grupo = {
          chave,
          unidade_sigla: e.unidade_sigla,
          plano_numero: e.plano_numero,
          plano_nome: e.plano_nome,
          plano_status: e.plano_status,
          entregas: [],
        };
        mapa.set(chave, grupo);
      }
      grupo.entregas.push(e);
    }
    return Array.from(mapa.values());
  }

  public alternarModoLote(): void {
    this.modoLote = !this.modoLote;
    if (this.modoLote && this.painel?.entregas) {
      this.inicializarRascunhosLote(this.painel.entregas);
    }
    this.cdRef.detectChanges();
  }

  public get quantidadeAlteracoesLote(): number {
    return Object.values(this.rascunhosLote).filter((r) => r.alterado).length;
  }

  public marcarAlteradoLote(entregaId: string): void {
    const r = this.rascunhosLote[entregaId];
    if (!r) return;
    r.alterado = true;
    const pct = Number(r.progresso_realizado ?? 0);
    if (pct >= 100 && r.status_execucao !== 'BLOQUEADO') {
      r.status_execucao = 'CONCLUIDO';
    } else if (pct > 0 && pct < 100 && r.status_execucao === 'NAO_INICIADO') {
      r.status_execucao = 'EM_ANDAMENTO';
    }
  }

  public async salvarLote(): Promise<void> {
    const itens: CheckinItemPayload[] = [];
    const entregas = this.painel?.entregas || [];

    for (const entrega of entregas) {
      const r = this.rascunhosLote[entrega.id];
      if (!r || !r.alterado || !entrega.pode_editar) continue;

      const pct = Number(r.progresso_realizado);
      if (isNaN(pct) || pct < 0 || pct > 100) {
        await this.dialog.alert('Percentual inválido', `Informe um percentual entre 0 e 100 para "${entrega.descricao}".`);
        return;
      }

      const registro = (r.registro_execucao || '').trim();
      if (registro.length < 3) {
        await this.dialog.alert(
          'Registro obrigatório',
          `Descreva o registro de execução (mín. 3 caracteres) para "${entrega.descricao}".`
        );
        return;
      }

      itens.push({
        entrega_id: entrega.id,
        progresso_realizado: pct,
        status_execucao: r.status_execucao,
        registro_execucao: registro,
        processo_sei: r.processo_sei?.trim() || null,
      });
    }

    if (itens.length === 0) {
      await this.dialog.alert('Nenhuma alteração', 'Edite pelo menos uma ação antes de salvar em lote.');
      return;
    }

    this.salvando = true;
    try {
      await firstValueFrom(this.api.registrarCheckinLote(itens));
      this.dialog.topAlert(`${itens.length} check-in(s) registrado(s) com sucesso!`, 4000);
      this.modoLote = false;
      await this.carregarPainel();
    } catch (err: any) {
      await this.dialog.alert('Erro ao salvar lote', this.extrairErro(err, 'Falha ao salvar check-in em lote.'));
    } finally {
      this.salvando = false;
      this.cdRef.detectChanges();
    }
  }

  public abrirCheckin(entrega: EntregaExecucaoItem): void {
    this.entregaCheckin = entrega;
    this.checkinForm = {
      realizado_valor: this.extrairValorInicial(entrega),
      progresso_realizado: Number(entrega.progresso_realizado ?? 0),
      status_execucao: entrega.ultimo_status_execucao || 'EM_ANDAMENTO',
      registro_execucao: '',
      processo_sei: entrega.ultima_evidencia_sei || '',
      link_evidencia: entrega.ultimo_link_evidencia || '',
      checklist: Array.isArray(entrega.checklist)
        ? JSON.parse(JSON.stringify(entrega.checklist))
        : [],
    };
    this.cdRef.detectChanges();
  }

  public fecharCheckin(): void {
    if (this.salvando) return;
    this.entregaCheckin = null;
    this.cdRef.detectChanges();
  }

  public definirPercentualAtalho(pct: number): void {
    this.checkinForm.progresso_realizado = pct;
    if (this.entregaCheckin?.meta_valor && this.entregaCheckin.meta_valor > 0 && this.entregaCheckin.tipo_indicador !== 'QUALITATIVO') {
      const calc = (this.entregaCheckin.meta_valor * pct) / 100;
      this.checkinForm.realizado_valor =
        this.entregaCheckin.tipo_indicador === 'QUANTIDADE' ? Math.round(calc) : Math.round(calc * 100) / 100;
    }
    this.sincronizarStatusPorPercentual();
  }

  public aoAlterarValorRealizado(): void {
    const entrega = this.entregaCheckin;
    if (!entrega || entrega.tipo_indicador === 'QUALITATIVO') return;

    const meta = Number(entrega.meta_valor ?? 0);
    const val = Number(this.checkinForm.realizado_valor);
    if (meta > 0 && this.checkinForm.realizado_valor !== null && this.checkinForm.realizado_valor !== '' && !isNaN(val)) {
      this.checkinForm.progresso_realizado = Math.min(100, Math.max(0, Math.round((val / meta) * 1000) / 10));
      this.sincronizarStatusPorPercentual();
    }
  }

  public aoAlterarChecklist(): void {
    const total = this.checkinForm.checklist.length;
    if (total === 0) return;
    const marcados = this.checkinForm.checklist.filter((c) => !!c.checked).length;
    const pct = Math.round((marcados / total) * 100);
    this.definirPercentualAtalho(pct);
  }

  public async salvarCheckin(): Promise<void> {
    if (!this.entregaCheckin) return;

    const registro = (this.checkinForm.registro_execucao || '').trim();
    if (registro.length < 3) {
      await this.dialog.alert('Registro obrigatório', 'Descreva o progresso da execução (mínimo de 3 caracteres).');
      return;
    }

    const pct = Number(this.checkinForm.progresso_realizado);
    if (isNaN(pct) || pct < 0 || pct > 100) {
      await this.dialog.alert('Percentual inválido', 'Informe um percentual entre 0% e 100%.');
      return;
    }

    const link = (this.checkinForm.link_evidencia || '').trim();
    if (link && !/^https?:\/\/\S+$/i.test(link)) {
      await this.dialog.alert('URL inválida', 'O link de evidência deve começar com http:// ou https://.');
      return;
    }

    const payload: CheckinItemPayload = {
      entrega_id: this.entregaCheckin.id,
      progresso_realizado: pct,
      realizado_valor:
        this.checkinForm.realizado_valor !== '' && this.checkinForm.realizado_valor !== undefined
          ? this.checkinForm.realizado_valor
          : null,
      registro_execucao: registro,
      processo_sei: this.checkinForm.processo_sei?.trim() || null,
      link_evidencia: link || null,
      status_execucao: this.checkinForm.status_execucao,
      checklist: this.checkinForm.checklist.length ? this.checkinForm.checklist : null,
    };

    this.salvando = true;
    try {
      await firstValueFrom(this.api.registrarCheckinLote([payload]));
      this.dialog.topAlert('Check-in registrado e indicador atualizado!', 4000);
      this.entregaCheckin = null;
      await this.carregarPainel();
    } catch (err: any) {
      await this.dialog.alert('Erro ao registrar check-in', this.extrairErro(err, 'Não foi possível registrar o check-in.'));
    } finally {
      this.salvando = false;
      this.cdRef.detectChanges();
    }
  }

  public async abrirHistorico(entrega: EntregaExecucaoItem): Promise<void> {
    this.historicoEntrega = entrega;
    this.historicoItens = [];
    this.carregandoHistorico = true;
    this.cdRef.detectChanges();
    try {
      this.historicoItens = await firstValueFrom(this.api.listarHistoricoEntrega(entrega.id));
    } catch (err: any) {
      await this.dialog.alert('Erro ao carregar histórico', this.extrairErro(err, 'Falha ao carregar histórico.'));
      this.historicoEntrega = null;
    } finally {
      this.carregandoHistorico = false;
      this.cdRef.detectChanges();
    }
  }

  public fecharHistorico(): void {
    this.historicoEntrega = null;
    this.historicoItens = [];
    this.cdRef.detectChanges();
  }

  public formatarValorMetaRealizado(tipo: string, obj: any, qualitativos: Array<{ key: any; value: string }> = []): string {
    if (obj === null || obj === undefined) return '—';
    switch (tipo) {
      case 'PORCENTAGEM':
        return obj.porcentagem !== undefined && obj.porcentagem !== null ? `${obj.porcentagem}%` : '—';
      case 'QUANTIDADE':
        return obj.quantitativo !== undefined && obj.quantitativo !== null ? `${obj.quantitativo}` : '—';
      case 'VALOR':
        return obj.valor !== undefined && obj.valor !== null ? `R$ ${obj.valor}` : '—';
      case 'QUALITATIVO': {
        const key = obj.qualitativo;
        if (key === undefined || key === null) return '—';
        const found = qualitativos.find((q) => String(q.key) === String(key));
        return found ? found.value : String(key);
      }
      default: {
        const val = obj.quantitativo ?? obj.porcentagem ?? obj.valor ?? obj.qualitativo;
        return val !== undefined && val !== null ? String(val) : '—';
      }
    }
  }

  public statusExecucaoLabel(status?: StatusExecucao | string | null): string {
    switch (status) {
      case 'CONCLUIDO': return 'Concluído';
      case 'EM_ANDAMENTO': return 'Em andamento';
      case 'BLOQUEADO': return 'Bloqueado';
      case 'NAO_INICIADO': return 'Não iniciado';
      default: return '—';
    }
  }

  public statusExecucaoTextClass(status?: StatusExecucao | string | null): string {
    switch (status) {
      case 'CONCLUIDO': return 'text-success fw-semibold';
      case 'EM_ANDAMENTO': return 'text-dark fw-medium';
      case 'BLOQUEADO': return 'text-danger fw-semibold';
      case 'NAO_INICIADO':
      default: return 'text-muted';
    }
  }

  public isSafeHttpUrl(url?: string | null): boolean {
    return typeof url === 'string' && /^https?:\/\/\S+$/i.test(url.trim());
  }

  private inicializarRascunhosLote(entregas: EntregaExecucaoItem[]): void {
    const mapa: Record<string, LoteRascunho> = {};
    for (const e of entregas) {
      mapa[e.id] = {
        alterado: false,
        progresso_realizado: Number(e.progresso_realizado ?? 0),
        status_execucao: e.ultimo_status_execucao || 'EM_ANDAMENTO',
        registro_execucao: '',
        processo_sei: e.ultima_evidencia_sei || '',
      };
    }
    this.rascunhosLote = mapa;
  }

  private sincronizarStatusPorPercentual(): void {
    const pct = Number(this.checkinForm.progresso_realizado ?? 0);
    if (pct >= 100 && this.checkinForm.status_execucao !== 'BLOQUEADO') {
      this.checkinForm.status_execucao = 'CONCLUIDO';
    } else if (pct > 0 && pct < 100 && this.checkinForm.status_execucao === 'NAO_INICIADO') {
      this.checkinForm.status_execucao = 'EM_ANDAMENTO';
    }
  }

  private extrairValorInicial(entrega: EntregaExecucaoItem): any {
    if (entrega.tipo_indicador === 'QUALITATIVO') {
      return entrega.realizado?.qualitativo ?? null;
    }
    return entrega.realizado_valor ?? null;
  }

  private novoFormCheckin() {
    return {
      realizado_valor: null as any,
      progresso_realizado: 0,
      status_execucao: 'EM_ANDAMENTO' as StatusExecucao,
      registro_execucao: '',
      processo_sei: '',
      link_evidencia: '',
      checklist: [] as ChecklistItemExecucao[],
    };
  }

  private extrairErro(err: any, fallback: string): string {
    return err?.error?.error || err?.error?.message || err?.message || fallback;
  }
}
