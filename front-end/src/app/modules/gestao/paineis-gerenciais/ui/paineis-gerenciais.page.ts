import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { Router } from '@angular/router';
import { CommonModule } from '@angular/common';
import { BreadcrumbComponent } from 'src/app/v2/components/breadcrumb/breadcrumb.component';
import { AuthService } from 'src/app/services/auth.service';

interface PainelItem {
  titulo: string;
  rota: string;
  icon: string;
  autorizado?: () => boolean;
}

@Component({
  selector: 'paineis-gerenciais-page',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, BreadcrumbComponent],
  templateUrl: './paineis-gerenciais.page.html',
  styleUrls: ['./paineis-gerenciais.page.scss'],
})
export class PaineisGerenciaisPage {
  private readonly router = inject(Router);
  private readonly auth = inject(AuthService);

  private readonly todosPaineis: PainelItem[] = [
    { titulo: 'Cockpit do Gabinete', rota: 'cockpit-gabinete', icon: 'bi bi-speedometer2', autorizado: () => this.auth.canViewCockpitGabinete() },
    { titulo: 'Metas e Entregas', rota: 'metas-entregas', icon: 'bi bi-graph-up-arrow' },
    { titulo: 'Conformidade', rota: 'conformidade', icon: 'bi bi-clipboard2-check' },
    { titulo: 'Projetos', rota: 'projetos', icon: 'bi bi-kanban', autorizado: () => this.auth.canViewProjetosPainel() },
    { titulo: 'Monitoramento & Repactuação', rota: 'repactuacoes', icon: 'bi bi-clock-history' },
    { titulo: 'Gestão de Riscos', rota: 'riscos', icon: 'bi bi-shield-exclamation', autorizado: () => this.auth.canViewPlanejamentoModulo() },
  ];

  get paineis(): PainelItem[] {
    return this.todosPaineis.filter(
      p => !p.autorizado || p.autorizado(),
    );
  }

  navegarPara(rota: string): void {
    this.router.navigate(['gestao', 'paineis-gerenciais', rota]);
  }
}
