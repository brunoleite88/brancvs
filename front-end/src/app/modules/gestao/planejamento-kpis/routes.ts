import { Routes } from '@angular/router';
import { provideHttpClient, withInterceptors } from '@angular/common/http';
import { AuthGuard } from 'src/app/guards/auth.guard';
import { planejamentoConsultaGuard } from 'src/app/guards/modulo-acesso.guards';
import { authTenantVersionInterceptor, errorInterceptor } from 'src/app/v2/infra/http/interceptors';
import { BreadcrumbService } from 'src/app/v2/components/breadcrumb/breadcrumb.service';

export const routes: Routes = [
  {
    path: '',
    canActivate: [AuthGuard, planejamentoConsultaGuard],
    providers: [
      provideHttpClient(withInterceptors([authTenantVersionInterceptor, errorInterceptor])),
      BreadcrumbService,
    ],
    children: [
      {
        path: '',
        data: { breadcrumb: 'Indicadores e KPIs', title: 'Indicadores Estratégicos (KPIs & KRs)' },
        loadComponent: () =>
          import('./ui/planejamento-kpis.page').then((m) => m.PlanejamentoKpisPage),
      },
    ],
  },
];
