import { ChangeDetectionStrategy, Component, computed, inject, OnInit, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { Router } from '@angular/router';
import { HomeApiClient, PendenciasUsuario } from '../../infra/home-api.client';
import { HOME_ERRO_RECUPERAR_DADOS } from '../../home.constants';
import { AuthService } from 'src/app/services/auth.service';
import { FilterStorageService } from 'src/app/v2/services/filter-storage.service';
import { NavigateService } from 'src/app/services/navigate.service';

@Component({
  selector: 'home-pendencias-usuario',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule],
  styleUrls: ['../home.styles.scss'],
  templateUrl: './pendencias-usuario.component.html',
})
export class PendenciasUsuarioComponent implements OnInit {
  private readonly homeApi = inject(HomeApiClient);
  private readonly router = inject(Router);
  private readonly auth = inject(AuthService);
  private readonly filterStorage = inject(FilterStorageService);
  private readonly go = inject(NavigateService);

  readonly data = signal<PendenciasUsuario | null>(null);
  readonly loading = signal(false);
  readonly erro = signal<string | null>(null);

  readonly relatorioMensal = computed(() => this.data()?.relatorio_mensal ?? null);
  readonly resumoIndividual = computed(() => this.data()?.resumo_individual ?? null);
  readonly acessoCorregedoria = computed(() => Boolean(this.data()?.acesso_corregedoria) && this.auth.canViewCorregedoriaPainel());

  get podeEditarCorregedoria(): boolean {
    return this.auth.canEditCorregedoriaPainel();
  }

  readonly totalPendenciasPE = computed(() => {
    const d = this.data();
    if (!d) return 0;
    return d.assinaturas_pe_pendentes + d.registros_execucao_pe_atraso + d.avaliacoes_pe_pendentes;
  });

  readonly totalPendenciasPT = computed(() => {
    const d = this.data();
    if (!d) return 0;
    return d.assinaturas_pt_pendentes + d.registros_execucao_pt_atraso + d.avaliacoes_pt_pendentes;
  });

  readonly totalHomologacoesCorregedoria = computed(() => {
    if (!this.acessoCorregedoria()) return 0;
    return this.data()?.relatorios_aguardando_homologacao ?? 0;
  });

  ngOnInit(): void {
    this.carregarDados();
  }

  carregarDados(): void {
    this.loading.set(true);
    this.erro.set(null);
    this.homeApi.getPendenciasGlobal().subscribe({
      next: (r) => { this.data.set(r); this.loading.set(false); },
      error: () => { this.data.set(null); this.erro.set(HOME_ERRO_RECUPERAR_DADOS); this.loading.set(false); },
    });
  }

  irParaMeuRelatorio(): void {
    this.router.navigate(['gestao', 'corregedoria', 'meu-relatorio']);
  }

  irParaPainelCorregedoria(): void {
    this.router.navigate(['gestao', 'corregedoria', 'painel']);
  }

  irParaCalendarioIndividual(): void {
    this.router.navigate(['gestao', 'calendario', 'individual']);
  }

  irParaMinhasAcoes(): void {
    this.router.navigate(['gestao', 'plano-entrega', 'minhas-acoes']);
  }

  irParaAgendaTarefas(): void {
    this.router.navigate(['gestao', 'calendario', 'individual']);
  }

  irParaMeusPlanos(): void {
    this.router.navigate(['gestao', 'plano-entrega', 'minhas-acoes']);
  }

  nomeMes(mes: number): string {
    const meses = [
      '', 'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho',
      'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'
    ];
    return meses[mes] || '';
  }

  formatarStatusPlano(status: string | null): string {
    if (!status) return 'Sem plano vigente';
    const mapa: Record<string, string> = {
      ATIVO: 'Em vigor',
      AGUARDANDO_ASSINATURA: 'Aguardando assinatura',
      INCLUIDO: 'Em elaboração',
      CONCLUIDO: 'Concluído',
      AVALIADO: 'Avaliado',
    };
    return mapa[status] || status;
  }

  irParaAssinaturasPE(): void {
    this.homeApi.getPlanosEntregaHomologacaoPendenteIds().subscribe((ids) => {
      const filter: Record<string, unknown> = { status: 'HOMOLOGANDO', meus_planos: false };
      if (ids.length) {
        filter['id'] = ids;
      }
      this.go.navigate({
        route: ['gestao', 'plano-entrega'],
        params: { filter },
      });
    });
  }

  irParaAssinaturasPT(): void {
    this.salvarFiltrosPT({ aguardando_minha_assinatura: true, meus_planos: false });
    this.router.navigate(['gestao', 'plano-trabalho-v2']);
  }

  irParaRegistrosExecucaoPE(): void {
    this.router.navigate(['gestao', 'plano-entrega', 'minha-unidade'], {
      queryParams: { filtro_situacao: 'SEM_CHECKIN' },
    });
  }

  irParaRegistrosExecucaoPT(): void {
    this.salvarFiltrosPT({ registro_execucao_atraso: true, meus_planos: true });
    this.router.navigate(['gestao', 'plano-trabalho-v2']);
  }

  irParaAvaliacoesPT(): void {
    this.salvarFiltrosPT({ aguardando_minha_avaliacao: true, meus_planos: false });
    this.router.navigate(['gestao', 'plano-trabalho-v2']);
  }

  irParaAvaliacoesPE(): void {
    this.homeApi.getPlanosEntregaAvaliacaoPendenteIds().subscribe((ids) => {
      const filter: Record<string, unknown> = { status: 'CONCLUIDO', meus_planos: false };
      if (ids.length) {
        filter['id'] = ids;
      }
      this.go.navigate({
        route: ['gestao', 'plano-entrega'],
        params: { avaliacao: true, filter },
      });
    });
  }

  private salvarFiltrosPT(filtros: Record<string, unknown>): void {
    const userId = this.auth.usuario?.id;
    const key = userId ? `plano-trabalho-v2:filters:${userId}` : 'plano-trabalho-v2:filters';
    this.filterStorage.save(key, filtros);
  }
}
