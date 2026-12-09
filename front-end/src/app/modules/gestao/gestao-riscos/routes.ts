import { Routes } from '@angular/router';
import { provideHttpClient, withInterceptors } from '@angular/common/http';
import { AuthGuard } from 'src/app/guards/auth.guard';
import { planejamentoConsultaGuard } from 'src/app/guards/modulo-acesso.guards';
import { authTenantVersionInterceptor, errorInterceptor } from 'src/app/v2/infra/http/interceptors';
import { BreadcrumbService } from 'src/app/v2/components/breadcrumb/breadcrumb.service';
import { GestaoRiscosApiClient } from './infra/gestao-riscos-api.client';

export const routes: Routes = [
  {
    path: '',
    canActivate: [AuthGuard, planejamentoConsultaGuard],
    providers: [
      provideHttpClient(withInterceptors([authTenantVersionInterceptor, errorInterceptor])),
      BreadcrumbService,
      GestaoRiscosApiClient,
    ],
    children: [
      {
        path: '',
        data: { breadcrumb: 'Gestão de Riscos Institucionais', title: 'Gestão de Riscos Institucionais' },
        loadComponent: () =>
          import('./ui/gestao-riscos.page').then((m) => m.GestaoRiscosPage),
      },
    ],
  },
];
