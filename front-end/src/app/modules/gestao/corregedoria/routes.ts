import { inject } from '@angular/core';
import { Router, Routes } from '@angular/router';
import { provideHttpClient, withInterceptors } from '@angular/common/http';
import { authTenantVersionInterceptor, errorInterceptor } from 'src/app/v2/infra/http/interceptors';
import { BreadcrumbService } from 'src/app/v2/components/breadcrumb/breadcrumb.service';
import { AuthService } from 'src/app/services/auth.service';
import { DialogService } from 'src/app/services/dialog.service';
import { CorregedoriaApiClient } from './infra/corregedoria-api.client';

export const routes: Routes = [
  {
    path: '',
    providers: [
      provideHttpClient(withInterceptors([authTenantVersionInterceptor, errorInterceptor])),
      BreadcrumbService,
      CorregedoriaApiClient,
    ],
    children: [
      {
        path: 'meu-relatorio',
        data: { breadcrumb: 'Relatório Mensal' },
        loadComponent: () =>
          import('./ui/corregedoria-meu-relatorio.component').then(m => m.CorregedoriaMeuRelatorioComponent),
      },
      {
        path: 'painel',
        data: { breadcrumb: 'Corregedoria' },
        canActivate: [() => {
          const auth = inject(AuthService);
          if (auth.canViewCorregedoriaPainel()) return true;
          inject(DialogService).alert('Permissão negada', 'Acesso restrito a integrantes da unidade Corregedoria-Geral (CG).');
          return inject(Router).parseUrl('/home-v2');
        }],
        loadComponent: () =>
          import('./ui/corregedoria-painel.component').then(m => m.CorregedoriaPainelComponent),
      },
      {
        path: '',
        redirectTo: 'meu-relatorio',
        pathMatch: 'full',
      },
    ],
  },
];
