import { ChangeDetectorRef, Component, OnInit } from '@angular/core';
import {
  ComissaoFilaResponse,
  ComissaoValidacaoApiClient,
  CriterioObjetivoMeta,
  EntregaComissaoItem,
  PlanoComissaoItem,
} from '../comissao-validacao-api.client';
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
  public historicoAbertoId: string | null = null;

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

  public statusEntregaBadge(st: string): string {
    switch (st) {
      case 'APROVADA': return 'bg-success';
      case 'DEVOLVIDA_RESSALVA': return 'bg-danger';
      case 'AGUARDANDO_VALIDACAO': return 'bg-warning text-dark';
      case 'CORRIGIDA': return 'bg-info text-dark';
      default: return 'bg-secondary';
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

  public impactoBadge(cls?: string | null): string {
    switch (cls) {
      case 'ALTO': return 'bg-success-subtle text-success border border-success';
      case 'MEDIO': return 'bg-warning-subtle text-dark border border-warning';
      case 'BAIXO': return 'bg-danger-subtle text-danger border border-danger';
      default: return 'bg-light text-muted border';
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
