import { CommonModule } from '@angular/common';
import { ChangeDetectionStrategy, Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute } from '@angular/router';
import { firstValueFrom } from 'rxjs';
import { BreadcrumbComponent } from 'src/app/v2/components/breadcrumb/breadcrumb.component';
import { MessageService } from 'src/app/v2/services/message.service';
import { CartilhaOpcoes, CartilhaPayload } from '../domain/types';
import { CartilhaAcoesSetoriaisApiClient } from '../infra/api.client';

@Component({
  selector: 'app-cartilha-acoes-setoriais',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, FormsModule, BreadcrumbComponent],
  templateUrl: './cartilha.page.html',
  styleUrls: ['./cartilha.page.scss'],
})
export class CartilhaAcoesSetoriaisPage implements OnInit {
  private readonly route = inject(ActivatedRoute);
  private readonly api = inject(CartilhaAcoesSetoriaisApiClient);
  private readonly message = inject(MessageService);

  readonly opcoes = signal<CartilhaOpcoes | null>(null);
  readonly cartilha = signal<CartilhaPayload | null>(null);
  readonly carregandoOpcoes = signal(true);
  readonly carregando = signal(true);
  readonly exportando = signal<'pdf' | 'docx' | null>(null);
  readonly erro = signal<string | null>(null);

  readonly unidadeId = signal<string>('');
  readonly eixoTematicoId = signal<string>('');
  readonly busca = signal<string>('');
  readonly incluirSubordinadas = signal<boolean>(false);
  readonly somenteVigentes = signal<boolean>(false);
  readonly orientacao = signal<'paisagem' | 'retrato'>('paisagem');

  readonly escopoTotal = computed(() => this.opcoes()?.escopo_total ?? false);
  readonly unidadesOpcoes = computed(() => this.opcoes()?.unidades ?? []);
  readonly eixosOpcoes = computed(() => this.opcoes()?.eixos ?? []);

  readonly orgaoComSigla = computed(() => {
    const c = this.cartilha();
    if (!c) return '';
    const nome = (c.entidade?.nome || 'Procuradoria Geral do Estado do Maranhão').toUpperCase();
    const sigla = c.entidade?.sigla || '';
    return sigla ? `${nome} (${sigla})` : nome;
  });

  readonly progressoGeralFmt = computed(() => {
    const val = this.cartilha()?.totais?.progresso_medio ?? 0;
    return `${val.toFixed(1).replace('.', ',')}%`;
  });

  async ngOnInit(): Promise<void> {
    const qp = this.route.snapshot.queryParams;
    if (qp['orientacao'] === 'retrato') {
      this.orientacao.set('retrato');
    }
    if (qp['incluir_unidades_subordinadas'] === 'true' || qp['incluir_unidades_subordinadas'] === '1') {
      this.incluirSubordinadas.set(true);
    }
    if (qp['somente_vigentes'] === 'true' || qp['somente_vigentes'] === '1') {
      this.somenteVigentes.set(true);
    }
    if (qp['eixo_tematico_id']) {
      this.eixoTematicoId.set(String(qp['eixo_tematico_id']));
    }
    if (qp['busca'] || qp['entregaNome']) {
      this.busca.set(String(qp['busca'] || qp['entregaNome']));
    }

    await this.carregarOpcoes(qp['unidade_id'] ? String(qp['unidade_id']) : null);
    await this.carregar();
  }

  private async carregarOpcoes(unidadeQueryParam: string | null): Promise<void> {
    this.carregandoOpcoes.set(true);
    try {
      const dados = await firstValueFrom(this.api.opcoes());
      this.opcoes.set(dados);

      const idsPermitidos = new Set(dados.unidades.map((u) => u.id));
      if (unidadeQueryParam && idsPermitidos.has(unidadeQueryParam)) {
        this.unidadeId.set(unidadeQueryParam);
      } else if (dados.unidade_padrao_id && idsPermitidos.has(dados.unidade_padrao_id)) {
        this.unidadeId.set(dados.unidade_padrao_id);
      } else if (!dados.escopo_total && dados.unidades.length > 0) {
        this.unidadeId.set(dados.unidades[0].id);
      } else {
        this.unidadeId.set('');
      }
    } catch {
      this.erro.set('Não foi possível carregar os parâmetros da Cartilha de Ações Setoriais.');
    } finally {
      this.carregandoOpcoes.set(false);
    }
  }

  private montarParams(): Record<string, unknown> {
    return {
      unidade_id: this.unidadeId() || null,
      eixo_tematico_id: this.eixoTematicoId() || null,
      busca: this.busca().trim() || null,
      incluir_unidades_subordinadas: this.unidadeId() ? this.incluirSubordinadas() : false,
      somente_vigentes: this.somenteVigentes(),
      orientacao: this.orientacao(),
    };
  }

  async carregar(): Promise<void> {
    this.carregando.set(true);
    this.erro.set(null);
    try {
      const payload = await firstValueFrom(this.api.obter(this.montarParams()));
      this.cartilha.set(payload);
    } catch (err: unknown) {
      const msg = (err as { error?: { error?: string } })?.error?.error;
      this.erro.set(msg || 'Não foi possível montar a Cartilha de Ações Setoriais.');
    } finally {
      this.carregando.set(false);
    }
  }

  onFiltroChange(): void {
    void this.carregar();
  }

  limparFiltros(): void {
    const padrao = this.opcoes()?.unidade_padrao_id || '';
    this.unidadeId.set(this.escopoTotal() ? padrao : (padrao || this.unidadesOpcoes()[0]?.id || ''));
    this.eixoTematicoId.set('');
    this.busca.set('');
    this.incluirSubordinadas.set(false);
    this.somenteVigentes.set(false);
    void this.carregar();
  }

  async exportar(formato: 'pdf' | 'docx'): Promise<void> {
    if (this.exportando() || !this.cartilha()) return;
    this.exportando.set(formato);
    try {
      const blob = await firstValueFrom(
        formato === 'pdf'
          ? this.api.baixarPdf(this.montarParams())
          : this.api.baixarDocx(this.montarParams())
      );
      const sigla = this.cartilha()?.unidade_raiz?.sigla?.toLowerCase();
      const nomeArquivo = sigla
        ? `cartilha-acoes-setoriais-${sigla}.${formato}`
        : `cartilha-acoes-setoriais.${formato}`;
      const url = URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.href = url;
      link.download = nomeArquivo;
      link.click();
      URL.revokeObjectURL(url);
    } catch {
      this.message.error(`Não foi possível exportar a cartilha em ${formato.toUpperCase()}.`);
    } finally {
      this.exportando.set(null);
    }
  }

  imprimir(): void {
    window.print();
  }

  irPara(elementId: string): void {
    const el = document.getElementById(elementId);
    if (el) {
      el.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
  }

  anchorKr(codigo: string): string {
    const slug = (codigo || '')
      .trim()
      .toLowerCase()
      .replace(/[^a-z0-9]+/g, '_')
      .replace(/^_+|_+$/g, '');
    return slug ? `kr_${slug}` : '';
  }

  private readonly mapaPrimeiraOcorrenciaKr = computed(() => {
    const c = this.cartilha();
    const mapa = new Map<string, string>();
    if (!c) return mapa;
    c.unidades.forEach((u, ui) => {
      u.planos.forEach((p, pi) => {
        p.acoes.forEach((a, ai) => {
          const anchor = this.anchorKr(a.kr_codigo);
          if (anchor && !mapa.has(anchor)) {
            mapa.set(anchor, `${ui}:${pi}:${ai}`);
          }
        });
      });
    });
    return mapa;
  });

  temAcaoParaKr(codigo: string): boolean {
    const anchor = this.anchorKr(codigo);
    return anchor !== '' && this.mapaPrimeiraOcorrenciaKr().has(anchor);
  }

  anchorPrimeiraOcorrenciaKr(codigo: string, ui: number, pi: number, ai: number): string | null {
    const anchor = this.anchorKr(codigo);
    if (!anchor) return null;
    return this.mapaPrimeiraOcorrenciaKr().get(anchor) === `${ui}:${pi}:${ai}` ? anchor : null;
  }

  formatarPercentual(valor: number): string {
    return `${(valor ?? 0).toFixed(1).replace('.', ',')}%`;
  }

  plural(quantidade: number, singular: string, plural: string): string {
    return `${quantidade} ${quantidade === 1 ? singular : plural}`;
  }

  numeroQuadroPlano(unidadeIdx: number, planoIdx: number): number {
    const c = this.cartilha();
    if (!c) return 1;
    let contador = 0;
    for (let u = 0; u <= unidadeIdx; u++) {
      const planos = c.unidades[u]?.planos ?? [];
      const limite = u === unidadeIdx ? planoIdx + 1 : planos.length;
      contador += limite;
    }
    return contador;
  }

  numeroQuadroGovernanca(): number {
    const c = this.cartilha();
    if (!c) return 1;
    const totalPlanos = c.unidades.reduce((acc, u) => acc + u.planos.length, 0);
    return totalPlanos + 1;
  }
}
