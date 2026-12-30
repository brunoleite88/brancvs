import { ChangeDetectorRef, Component, HostListener, OnInit } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import {
  ComissaoFilaResponse,
  ComissaoValidacaoApiClient,
  CriterioObjetivoMeta,
  EntregaComissaoItem,
  PlanoComissaoItem,
} from '../comissao-validacao-api.client';
import { ExecucaoUnidadeApiClient } from '../execucao-unidade/execucao-unidade-api.client';
import { DialogService } from 'src/app/services/dialog.service';

@Component({
  selector: 'app-plano-entrega-comissao',
  templateUrl: './plano-entrega-comissao.component.html',
  styleUrls: ['./plano-entrega-comissao.component.scss'],
  standalone: false,
})
export class PlanoEntregaComissaoComponent implements OnInit {
  public carregando: boolean = false;
  public salvandoValidacao: boolean = false;
  public filtroVisivel: boolean = true;
  public erroMensagem: string | null = null;
  public fila: ComissaoFilaResponse | null = null;

  public filtros = {
    janela_elaboracao_id: '',
    unidade_id: '',
    status_validacao: '',
    impacto_classificacao: '',
    objetivo_id: '',
    busca: '',
  };

  public entregaAnalise: { plano: PlanoComissaoItem; entrega: EntregaComissaoItem } | null = null;
  public entregaPrazoModal: { plano: PlanoComissaoItem; entrega: EntregaComissaoItem } | null = null;
  public prazoForm = {
    prazo_texto: '',
    data_fim: '',
    justificativa: '',
    processo_sei: '',
  };
  public salvandoPrazo: boolean = false;
  public historicoAbertoId: string | null = null;
  public metaDetalhesModal: {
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
  } | null = null;

  public avaliacaoForm: {
    criterio_alinhamento_estrategico: number;
    criterio_relevancia_meta: number;
    criterio_exequibilidade: number;
    criterio_clareza_indicador: number;
    criterio_abrangencia_transversal: number;
    parecer: string;
    ressalvas: string;
  } = this.novoFormAvaliacao();

  constructor(
    private readonly api: ComissaoValidacaoApiClient,
    private readonly execucaoApi: ExecucaoUnidadeApiClient,
    private readonly dialog: DialogService,
    private readonly cdRef: ChangeDetectorRef
  ) {}

  ngOnInit(): void {
    this.carregarFila();
  }

  private novoFormAvaliacao() {
    return {
      criterio_alinhamento_estrategico: 4,
      criterio_relevancia_meta: 4,
      criterio_exequibilidade: 4,
      criterio_clareza_indicador: 4,
      criterio_abrangencia_transversal: 3,
      parecer: '',
      ressalvas: '',
    };
  }

  public carregarFila(): void {
    this.carregando = true;
    this.erroMensagem = null;
    this.api.obterFilaComissao(this.filtros).subscribe({
      next: (resp) => {
        this.fila = resp;
        this.carregando = false;
        this.cdRef.detectChanges();
      },
      error: (err) => {
        this.erroMensagem = err?.error?.error || 'Não foi possível carregar a fila da Comissão de Planejamento.';
        this.carregando = false;
        this.cdRef.detectChanges();
      },
    });
  }

  public limparFiltros(): void {
    this.filtros = {
      janela_elaboracao_id: '',
      unidade_id: '',
      status_validacao: '',
      impacto_classificacao: '',
      objetivo_id: '',
      busca: '',
    };
    this.carregarFila();
  }

  public abrirAnalise(plano: PlanoComissaoItem, entrega: EntregaComissaoItem): void {
    const ult = entrega.ultimo_criterios;
    const baseAlinhamento = entrega.objetivos?.length ? 4 : 1;
    this.avaliacaoForm = {
      criterio_alinhamento_estrategico: Number(ult?.['criterio_alinhamento_estrategico'] ?? baseAlinhamento),
      criterio_relevancia_meta: Number(ult?.['criterio_relevancia_meta'] ?? 4),
      criterio_exequibilidade: Number(ult?.['criterio_exequibilidade'] ?? 4),
      criterio_clareza_indicador: Number(ult?.['criterio_clareza_indicador'] ?? 4),
      criterio_abrangencia_transversal: Number(ult?.['criterio_abrangencia_transversal'] ?? 3),
      parecer: entrega.status_validacao === 'APROVADA' ? entrega.parecer_comissao || '' : '',
      ressalvas: entrega.status_validacao === 'DEVOLVIDA_RESSALVA' ? entrega.parecer_comissao || '' : '',
    };
    this.entregaAnalise = { plano, entrega };
  }

  public fecharAnalise(): void {
    this.entregaAnalise = null;
  }

  public abrirAjustePrazo(plano: PlanoComissaoItem, entrega: EntregaComissaoItem): void {
    this.entregaPrazoModal = { plano, entrega };
    this.prazoForm = {
      prazo_texto: entrega.prazo_texto || '',
      data_fim: entrega.data_fim ? entrega.data_fim.substring(0, 10) : '',
      justificativa: '',
      processo_sei: '',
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
      await this.dialog.alert('Campos obrigatórios', 'Informe a descrição do prazo ou uma data-alvo.');
      return;
    }

    this.salvandoPrazo = true;
    try {
      await firstValueFrom(
        this.execucaoApi.ajustarPrazo(this.entregaPrazoModal.entrega.id, {
          prazo_texto: texto || null,
          data_fim: dataFim || null,
          justificativa: (this.prazoForm.justificativa || '').trim() || null,
          processo_sei: (this.prazoForm.processo_sei || '').trim() || null,
        })
      );
      this.dialog.topAlert('Prazo atualizado e sincronizado em todos os módulos e relatórios.', 3500);
      this.entregaPrazoModal = null;
      this.carregarFila();
    } catch (err: any) {
      await this.dialog.alert('Erro ao ajustar prazo', err?.error?.error || 'Não foi possível salvar o novo prazo.');
    } finally {
      this.salvandoPrazo = false;
      this.cdRef.detectChanges();
    }
  }

  public getCriterioValor(campo: CriterioObjetivoMeta['campo']): number {
    return Number((this.avaliacaoForm as any)[campo] ?? 0);
  }

  public setCriterioValor(campo: CriterioObjetivoMeta['campo'], nota: number): void {
    (this.avaliacaoForm as any)[campo] = nota;
  }

  public get scoreCalculado(): number {
    const criterios = this.fila?.criterios_objetivos || [];
    if (!criterios.length) return 0;
    let soma = 0;
    let pesoTotal = 0;
    for (const c of criterios) {
      soma += this.getCriterioValor(c.campo) * c.peso;
      pesoTotal += c.peso;
    }
    return pesoTotal > 0 ? Math.round((soma / (pesoTotal * 5)) * 1000) / 10 : 0;
  }

  public get classificacaoCalculada(): 'ALTO' | 'MEDIO' | 'BAIXO' {
    const s = this.scoreCalculado;
    return s >= 75 ? 'ALTO' : s >= 50 ? 'MEDIO' : 'BAIXO';
  }

  public enviarValidacao(decisao: 'APROVAR' | 'DEVOLVER_RESSALVA'): void {
    if (!this.entregaAnalise) return;
    if (decisao === 'DEVOLVER_RESSALVA' && !this.avaliacaoForm.ressalvas.trim()) {
      this.dialog.alert('Ressalvas obrigatórias', 'Descreva claramente as ressalvas para orientar o ajuste da unidade executora.');
      return;
    }
    this.salvandoValidacao = true;
    const entregaId = this.entregaAnalise.entrega.id;
    this.api
      .validarEntrega(entregaId, {
        decisao,
        criterio_alinhamento_estrategico: this.avaliacaoForm.criterio_alinhamento_estrategico,
        criterio_relevancia_meta: this.avaliacaoForm.criterio_relevancia_meta,
        criterio_exequibilidade: this.avaliacaoForm.criterio_exequibilidade,
        criterio_clareza_indicador: this.avaliacaoForm.criterio_clareza_indicador,
        criterio_abrangencia_transversal: this.avaliacaoForm.criterio_abrangencia_transversal,
        parecer: this.avaliacaoForm.parecer || null,
        ressalvas: decisao === 'DEVOLVER_RESSALVA' ? this.avaliacaoForm.ressalvas : null,
      })
      .subscribe({
        next: (res) => {
          this.salvandoValidacao = false;
          this.entregaAnalise = null;
          const msgAcao =
            decisao === 'APROVAR'
              ? `Entrega aprovada (Impacto: ${res.impacto_score} · ${res.impacto_classificacao}).`
              : `Entrega devolvida com ressalvas (Impacto: ${res.impacto_score}).`;
          this.dialog.topAlert(`${msgAcao} Status atual do plano: ${res.plano_status}.`, 5000);
          this.carregarFila();
        },
        error: (err) => {
          this.salvandoValidacao = false;
          this.dialog.alert('Erro na validação', err?.error?.error || err?.message || 'Falha ao registrar validação.');
        },
      });
  }

  public toggleHistorico(entregaId: string): void {
    this.historicoAbertoId = this.historicoAbertoId === entregaId ? null : entregaId;
  }

  public aplicarFiltroStatus(status: string): void {
    this.filtros.status_validacao = this.filtros.status_validacao === status ? '' : status;
    this.carregarFila();
  }

  @HostListener('document:keydown.escape')
  public onEscapeKey(): void {
    if (this.metaDetalhesModal) {
      this.fecharDetalhesMeta();
    }
  }

  public abrirDetalhesMeta(item: NonNullable<PlanoEntregaComissaoComponent['metaDetalhesModal']>): void {
    this.metaDetalhesModal = item;
    this.cdRef.detectChanges();
  }

  public fecharDetalhesMeta(): void {
    this.metaDetalhesModal = null;
    this.cdRef.detectChanges();
  }

  public extrairCodigosOkr(objetivos?: EntregaComissaoItem['objetivos']): Array<NonNullable<PlanoEntregaComissaoComponent['metaDetalhesModal']>> {
    if (!objetivos?.length) return [];
    const vistos = new Set<string>();
    const codigos: Array<NonNullable<PlanoEntregaComissaoComponent['metaDetalhesModal']>> = [];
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

  public statusEntregaTextClass(st: string): string {
    switch (st) {
      case 'APROVADA': return 'text-success fw-semibold';
      case 'DEVOLVIDA_RESSALVA': return 'text-danger fw-semibold';
      case 'AGUARDANDO_VALIDACAO':
      case 'CORRIGIDA': return 'text-dark fw-semibold';
      default: return 'text-muted';
    }
  }

  public statusEntregaLabel(st: string): string {
    switch (st) {
      case 'APROVADA': return 'Aprovada';
      case 'DEVOLVIDA_RESSALVA': return 'Devolvida c/ Ressalva';
      case 'AGUARDANDO_VALIDACAO': return 'Aguardando Análise';
      case 'CORRIGIDA': return 'Corrigida (Reenvio)';
      default: return 'Rascunho';
    }
  }

  public impactoTextClass(cls?: string | null): string {
    switch (cls) {
      case 'ALTO': return 'text-success fw-semibold';
      case 'MEDIO': return 'text-dark fw-medium';
      case 'BAIXO': return 'text-danger fw-semibold';
      default: return 'text-muted';
    }
  }

  public impactoLabel(cls?: string | null): string {
    switch (cls) {
      case 'ALTO': return 'Alto';
      case 'MEDIO': return 'Médio';
      case 'BAIXO': return 'Baixo';
      default: return '—';
    }
  }

  public formatarMeta(meta: any): string {
    if (!meta || typeof meta !== 'object') return '—';
    if (meta.porcentagem !== undefined) return `${meta.porcentagem}%`;
    if (meta.quantitativo !== undefined) return `${meta.quantitativo}`;
    if (meta.valor !== undefined) return `${meta.valor}`;
    return '—';
  }
}
