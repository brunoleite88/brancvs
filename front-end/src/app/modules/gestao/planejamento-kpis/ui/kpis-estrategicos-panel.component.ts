import { CommonModule } from '@angular/common';
import { ChangeDetectionStrategy, Component, DestroyRef, OnInit, inject, input, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { Router } from '@angular/router';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { Subscription } from 'rxjs';
import {
  KpiDetalheResponse,
  KpiEntregaDrilldownItem,
  KpiEstrategicoApiClient,
  KpiFarol,
  KpiFichaPayload,
  KpiPainelResponse,
  KpiPeriodicidade,
  KpiPolaridade,
} from '../infra/kpi-estrategico-api.client';

@Component({
  selector: 'app-kpis-estrategicos-panel',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, FormsModule],
  providers: [KpiEstrategicoApiClient],
  templateUrl: './kpis-estrategicos-panel.component.html',
  styleUrls: ['./kpis-estrategicos-panel.component.scss'],
})
export class KpisEstrategicosPanelComponent implements OnInit {
  private readonly api = inject(KpiEstrategicoApiClient);
  private readonly router = inject(Router);
  private readonly destroyRef = inject(DestroyRef);

  readonly modoEmbutido = input<boolean>(false);
  readonly statusPlanos = input<string>('VALIDOS');

  readonly carregando = signal<boolean>(false);
  readonly erroMensagem = signal<string | null>(null);
  readonly painel = signal<KpiPainelResponse | null>(null);
  readonly filtroVisivel = signal<boolean>(true);

  readonly ano = signal<number>(Math.max(2026, Math.min(2030, new Date().getFullYear())));
  readonly eixoId = signal<string>('');
  readonly unidadeId = signal<string>('');
  readonly farol = signal<'TODOS' | KpiFarol>('TODOS');
  readonly busca = signal<string>('');

  // Modal de drill-down
  readonly detalheAberto = signal<boolean>(false);
  readonly carregandoDetalhe = signal<boolean>(false);
  readonly salvandoModal = signal<boolean>(false);
  readonly mensagemModal = signal<{ tipo: 'sucesso' | 'erro'; texto: string } | null>(null);
  readonly detalhe = signal<KpiDetalheResponse | null>(null);
  readonly abaModal = signal<'acoes' | 'medicoes' | 'ficha'>('acoes');

  // Rascunho de pesos
  readonly rascunhoPesos = signal<Record<string, number>>({});

  // Formulário de nova medição
  readonly medicaoData = signal<string>(this.hojeIso());
  readonly medicaoValor = signal<string>('');
  readonly medicaoSei = signal<string>('');
  readonly medicaoLink = signal<string>('');
  readonly medicaoObs = signal<string>('');

  // Formulário da ficha técnica
  readonly fichaUnidadeMedida = signal<string>('');
  readonly fichaPolaridade = signal<KpiPolaridade>('MAIOR_MELHOR');
  readonly fichaPeriodicidade = signal<KpiPeriodicidade>('TRIMESTRAL');
  readonly fichaBaseline = signal<string>('');
  readonly fichaMetaFinal = signal<string>('');
  readonly fichaAnoMetaFinal = signal<number>(2030);
  readonly fichaMetasAnuais = signal<Record<string, string>>({
    '2026': '',
    '2027': '',
    '2028': '',
    '2029': '',
    '2030': '',
  });
  readonly fichaFormula = signal<string>('');
  readonly fichaFonte = signal<string>('');

  readonly anosCiclo = ['2026', '2027', '2028', '2029', '2030'];

  private reqSub?: Subscription;

  ngOnInit(): void {
    this.carregar();
  }

  carregar(): void {
    this.reqSub?.unsubscribe();
    this.carregando.set(true);
    this.erroMensagem.set(null);

    this.reqSub = this.api
      .obterPainel({
        ano: this.ano(),
        eixo_id: this.eixoId() || undefined,
        unidade_id: this.unidadeId() || undefined,
        farol: this.farol(),
        busca: this.busca(),
        status_planos: this.statusPlanos(),
      })
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (data) => {
          this.painel.set(data);
          this.carregando.set(false);
        },
        error: (err) => {
          this.erroMensagem.set(err?.error?.error || 'Falha ao carregar painel de KPIs e KRs.');
          this.carregando.set(false);
        },
      });
  }

  aplicarFarol(novo: 'TODOS' | KpiFarol): void {
    this.farol.set(this.farol() === novo ? 'TODOS' : novo);
    this.carregar();
  }

  limparFiltros(): void {
    this.eixoId.set('');
    this.unidadeId.set('');
    this.farol.set('TODOS');
    this.busca.set('');
    this.carregar();
  }

  abrirDetalhe(krId: string, abaInicial: 'acoes' | 'medicoes' | 'ficha' = 'acoes'): void {
    this.detalheAberto.set(true);
    this.carregandoDetalhe.set(true);
    this.mensagemModal.set(null);
    this.abaModal.set(abaInicial);
    this.detalhe.set(null);

    this.api
      .obterDetalhe(krId, this.ano())
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (res) => {
          this.hidratarDetalhe(res);
          this.carregandoDetalhe.set(false);
        },
        error: (err) => {
          this.mensagemModal.set({
            tipo: 'erro',
            texto: err?.error?.error || 'Falha ao carregar detalhamento do KR.',
          });
          this.carregandoDetalhe.set(false);
        },
      });
  }

  fecharDetalhe(): void {
    if (this.salvandoModal()) return;
    this.detalheAberto.set(false);
    this.detalhe.set(null);
    this.mensagemModal.set(null);
  }

  atualizarPesoRascunho(vinculoId: string, valor: any): void {
    const num = Number(valor);
    this.rascunhoPesos.update((atual) => ({
      ...atual,
      [vinculoId]: Number.isFinite(num) ? num : 1,
    }));
  }

  salvarPesos(): void {
    const det = this.detalhe();
    if (!det) return;

    const pesos = this.rascunhoPesos();
    const itens = det.entregas.map((e) => ({
      vinculo_id: e.vinculo_id,
      peso: Number(pesos[e.vinculo_id] ?? e.peso),
    }));

    if (!itens.length) return;
    if (itens.some((i) => !Number.isFinite(i.peso) || i.peso < 0.1 || i.peso > 100)) {
      this.mensagemModal.set({ tipo: 'erro', texto: 'Todos os pesos devem estar entre 0,1 e 100.' });
      return;
    }

    this.salvandoModal.set(true);
    this.mensagemModal.set(null);

    this.api
      .atualizarPesos(det.kr.id, itens)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (res) => {
          this.hidratarDetalhe(res);
          this.salvandoModal.set(false);
          this.mensagemModal.set({ tipo: 'sucesso', texto: 'Pesos atualizados e progresso ponderado recalculado.' });
          this.carregar();
        },
        error: (err) => {
          this.salvandoModal.set(false);
          this.mensagemModal.set({
            tipo: 'erro',
            texto: err?.error?.error || 'Falha ao salvar pesos das ações.',
          });
        },
      });
  }

  registrarMedicao(): void {
    const det = this.detalhe();
    if (!det) return;

    const valorNum = Number(String(this.medicaoValor()).replace(',', '.'));
    if (!this.medicaoData() || this.medicaoValor().trim() === '' || !Number.isFinite(valorNum)) {
      this.mensagemModal.set({ tipo: 'erro', texto: 'Informe a data de referência e um valor apurado numérico válido.' });
      return;
    }

    this.salvandoModal.set(true);
    this.mensagemModal.set(null);

    this.api
      .registrarMedicao(det.kr.id, {
        data_referencia: this.medicaoData(),
        valor_apurado: valorNum,
        processo_sei: this.medicaoSei().trim() || undefined,
        link_evidencia: this.medicaoLink().trim() || undefined,
        observacao: this.medicaoObs().trim() || undefined,
      })
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (res) => {
          this.hidratarDetalhe(res);
          this.medicaoValor.set('');
          this.medicaoSei.set('');
          this.medicaoLink.set('');
          this.medicaoObs.set('');
          this.salvandoModal.set(false);
          this.mensagemModal.set({ tipo: 'sucesso', texto: 'Medição registrada e KPI atualizado.' });
          this.carregar();
        },
        error: (err) => {
          this.salvandoModal.set(false);
          this.mensagemModal.set({
            tipo: 'erro',
            texto: err?.error?.error || 'Falha ao registrar medição do KPI.',
          });
        },
      });
  }

  excluirMedicao(medicaoId: string): void {
    if (!confirm('Confirma a remoção desta medição do histórico do KPI?')) return;
    this.salvandoModal.set(true);
    this.mensagemModal.set(null);

    this.api
      .excluirMedicao(medicaoId)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (res) => {
          this.hidratarDetalhe(res);
          this.salvandoModal.set(false);
          this.mensagemModal.set({ tipo: 'sucesso', texto: 'Medição removida e indicador recalculado.' });
          this.carregar();
        },
        error: (err) => {
          this.salvandoModal.set(false);
          this.mensagemModal.set({
            tipo: 'erro',
            texto: err?.error?.error || 'Falha ao remover medição.',
          });
        },
      });
  }

  atualizarMetaAnualCampo(anoStr: string, valor: string): void {
    this.fichaMetasAnuais.update((m) => ({ ...m, [anoStr]: valor }));
  }

  salvarFicha(): void {
    const det = this.detalhe();
    if (!det) return;

    const metasAnuais: Record<string, number> = {};
    const mapaStr = this.fichaMetasAnuais();
    for (const a of this.anosCiclo) {
      const raw = (mapaStr[a] ?? '').trim().replace(',', '.');
      if (raw !== '') {
        const num = Number(raw);
        if (Number.isFinite(num)) {
          metasAnuais[a] = num;
        }
      }
    }

    const parseNum = (raw: string): number | null => {
      const limpo = raw.trim().replace(',', '.');
      if (limpo === '') return null;
      const n = Number(limpo);
      return Number.isFinite(n) ? n : null;
    };

    const payload: KpiFichaPayload = {
      unidade_medida: this.fichaUnidadeMedida().trim() || null,
      polaridade: this.fichaPolaridade(),
      periodicidade: this.fichaPeriodicidade(),
      baseline: parseNum(this.fichaBaseline()),
      meta_final: parseNum(this.fichaMetaFinal()),
      ano_meta_final: this.fichaAnoMetaFinal() || null,
      metas_anuais: metasAnuais,
      formula_calculo: this.fichaFormula().trim() || null,
      fonte_verificacao: this.fichaFonte().trim() || null,
    };

    this.salvandoModal.set(true);
    this.mensagemModal.set(null);

    this.api
      .atualizarFicha(det.kr.id, payload)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (res) => {
          this.hidratarDetalhe(res);
          this.salvandoModal.set(false);
          this.mensagemModal.set({ tipo: 'sucesso', texto: 'Ficha técnica do KPI salva com sucesso.' });
          this.carregar();
        },
        error: (err) => {
          this.salvandoModal.set(false);
          this.mensagemModal.set({
            tipo: 'erro',
            texto: err?.error?.error || 'Falha ao salvar ficha técnica.',
          });
        },
      });
  }

  abrirEntregaNaExecucao(entrega: KpiEntregaDrilldownItem): void {
    this.detalheAberto.set(false);
    this.router.navigate(['gestao', 'plano-entrega', 'minha-unidade'], {
      queryParams: {
        unidade_id: entrega.unidade_id,
        busca: entrega.descricao.slice(0, 45),
      },
    });
  }

  formatarValor(valor: number | null, unidade: string | null): string {
    if (valor === null || valor === undefined) return '—';
    const num = Number(valor).toLocaleString('pt-BR', { maximumFractionDigits: 2 });
    return unidade ? `${num} ${unidade}` : num;
  }

  formatarDataBr(iso: string | null): string {
    if (!iso) return '—';
    const p = iso.slice(0, 10).split('-');
    return p.length === 3 ? `${p[2]}/${p[1]}/${p[0]}` : iso;
  }

  rotuloFarol(farol: KpiFarol): string {
    switch (farol) {
      case 'NO_ALVO':
        return 'No alvo';
      case 'ATENCAO':
        return 'Atenção';
      case 'CRITICO':
        return 'Crítico';
      default:
        return 'Sem medição';
    }
  }

  rotuloPolaridade(pol: KpiPolaridade): string {
    return pol === 'MENOR_MELHOR' ? 'Menor melhor' : 'Maior melhor';
  }

  private hidratarDetalhe(res: KpiDetalheResponse): void {
    this.detalhe.set(res);

    const pesos: Record<string, number> = {};
    for (const e of res.entregas) {
      pesos[e.vinculo_id] = e.peso;
    }
    this.rascunhoPesos.set(pesos);

    const kr = res.kr;
    this.fichaUnidadeMedida.set(kr.unidade_medida ?? '');
    this.fichaPolaridade.set(kr.polaridade || 'MAIOR_MELHOR');
    this.fichaPeriodicidade.set(kr.periodicidade || 'TRIMESTRAL');
    this.fichaBaseline.set(kr.baseline !== null ? String(kr.baseline) : '');
    this.fichaMetaFinal.set(kr.meta_final !== null ? String(kr.meta_final) : '');
    this.fichaAnoMetaFinal.set(kr.ano_meta_final || 2030);
    this.fichaFormula.set(kr.formula_calculo ?? '');
    this.fichaFonte.set(kr.fonte_verificacao ?? '');

    const anuais: Record<string, string> = {};
    for (const a of this.anosCiclo) {
      const val = kr.metas_anuais?.[a];
      anuais[a] = val !== undefined && val !== null ? String(val) : '';
    }
    this.fichaMetasAnuais.set(anuais);
  }

  private hojeIso(): string {
    const d = new Date();
    const y = d.getFullYear();
    const m = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${y}-${m}-${day}`;
  }
}
