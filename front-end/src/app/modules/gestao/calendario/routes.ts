import { Routes } from '@angular/router';
import { provideHttpClient, withInterceptors } from '@angular/common/http';
import { AuthGuard } from 'src/app/guards/auth.guard';
import { authTenantVersionInterceptor, errorInterceptor } from 'src/app/v2/infra/http/interceptors';
import { BreadcrumbService } from 'src/app/v2/components/breadcrumb/breadcrumb.service';
import { CalendarioApiClient } from './infra/calendario-api.client';

export const routes: Routes = [
  {
    path: '',
    canActivate: [AuthGuard],
    providers: [
      provideHttpClient(withInterceptors([authTenantVersionInterceptor, errorInterceptor])),
      BreadcrumbService,
      CalendarioApiClient,
    ],
    children: [
      {
        path: '',
        data: { breadcrumb: 'Calendário', title: 'Calendário', escopo: 'SETORIAL' },
        loadComponent: () =>
          import('./ui/calendario.page').then((m) => m.CalendarioPage),
      },
      {
        path: 'setorial',
        data: { breadcrumb: 'Calendário Setorial', title: 'Calendário Setorial', escopo: 'SETORIAL' },
        loadComponent: () =>
          import('./ui/calendario.page').then((m) => m.CalendarioPage),
      },
      {
        path: 'individual',
        data: { breadcrumb: 'Calendário Individual', title: 'Calendário Individual', escopo: 'INDIVIDUAL' },
        loadComponent: () =>
          import('./ui/calendario.page').then((m) => m.CalendarioPage),
      },
    ],
  },
];
