import { ChangeDetectionStrategy, Component, inject, OnInit, signal, computed } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { Router } from '@angular/router';
import { BreadcrumbComponent } from 'src/app/v2/components/breadcrumb/breadcrumb.component';
import { PainelApiClient, ProjetoResumoItem, ProjetosPainelResponse } from '../../infra/painel-api.client';
import { ORIGEM_DADOS } from '../../infra/painel.constants';

@Component({
  selector: 'projetos-painel-page',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, FormsModule, BreadcrumbComponent],
  templateUrl: './projetos-painel.page.html',
  styleUrls: ['./projetos-painel.page.scss'],
})
export class ProjetosPainelPage implements OnInit {
  private readonly api = inject(PainelApiClient);
  private readonly router = inject(Router);

  readonly origemDados = ORIGEM_DADOS;

  readonly carregando = signal(true);
  readonly dados = signal<ProjetosPainelResponse | null>(null);

  readonly modoVisualizacao = signal<'CARDS' | 'CRONOGRAMA' | 'MATRIZ'>('CARDS');
  readonly filtroTexto = signal('');
  readonly filtroStatus = signal<'TODOS' | 'EXECUCAO' | 'CONCLUIDO' | 'PLANEJADO'>('TODOS');
  readonly projetoSelecionado = signal<ProjetoResumoItem | null>(null);

  readonly marcosEmAberto = computed(() => {
    const t = this.dados()?.totais;
    const total = t?.total_marcos ?? 0;
    const concluidos = t?.marcos_concluidos ?? 0;
    return Math.max(0, total - concluidos);
  });

  readonly projetosFiltrados = computed(() => {
    const list = this.dados()?.projetos ?? [];
    const texto = this.filtroTexto().toLowerCase().trim();
    const stFiltro = this.filtroStatus();

    return list.filter(p => {
      if (texto) {
        const match =
          p.codigo.toLowerCase().includes(texto) ||
          p.titulo.toLowerCase().includes(texto) ||
          p.lider.toLowerCase().includes(texto) ||
          p.unidades_participantes.toLowerCase().includes(texto) ||
          p.krs_vinculados.toLowerCase().includes(texto) ||
          (!!p.fonte_financiamento && p.fonte_financiamento.toLowerCase().includes(texto)) ||
          (!!p.numero_processo_sei && p.numero_processo_sei.toLowerCase().includes(texto));
        if (!match) return false;
      }

      const code = p.status_codigo ?? this.inferStatusCode(p.status);
      if (stFiltro !== 'TODOS' && code !== stFiltro) {
        return false;
      }

      return true;
    });
  });

  ngOnInit(): void {
    this.carregarDados();
  }

  carregarDados(): void {
    this.carregando.set(true);
    this.api.getProjetosPainel().subscribe({
      next: res => {
        this.dados.set(res);
        this.carregando.set(false);
      },
      error: () => {
        this.carregando.set(false);
      },
    });
  }

  inferStatusCode(status: string): 'EXECUCAO' | 'CONCLUIDO' | 'PLANEJADO' {
    const s = (status || '').toLowerCase();
    if (s.includes('execu') || s.includes('iniciado')) return 'EXECUCAO';
    if (s.includes('conclu')) return 'CONCLUIDO';
    return 'PLANEJADO';
  }

  getStatusChipClass(proj: ProjetoResumoItem): string {
    const code = proj.status_codigo ?? this.inferStatusCode(proj.status);
    if (code === 'CONCLUIDO') return 'proj-chip proj-chip--done';
    if (code === 'EXECUCAO') return 'proj-chip proj-chip--active';
    return 'proj-chip proj-chip--planned';
  }

  getMarcoStatusClass(status: string): string {
    const s = (status || '').toUpperCase();
    if (s === 'CONCLUIDO') return 'proj-chip proj-chip--done';
    if (s === 'INICIADO') return 'proj-chip proj-chip--active';
    return 'proj-chip proj-chip--planned';
  }

  abrirDetalhes(projeto: ProjetoResumoItem): void {
    this.projetoSelecionado.set(projeto);
  }

  fecharDetalhes(): void {
    this.projetoSelecionado.set(null);
  }

  acessarProjeto(projeto: ProjetoResumoItem): void {
    this.router.navigate(['gestao', 'projeto'], {
      queryParams: { search: projeto.codigo },
    });
  }

  imprimir(): void {
    window.print();
  }
}
