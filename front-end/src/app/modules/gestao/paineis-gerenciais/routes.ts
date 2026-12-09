import { Routes } from '@angular/router';
import { provideHttpClient, withInterceptors } from '@angular/common/http';
import { authTenantVersionInterceptor, errorInterceptor } from 'src/app/v2/infra/http/interceptors';
import { BreadcrumbService } from 'src/app/v2/components/breadcrumb/breadcrumb.service';
import { UnidadeService } from 'src/app/v2/services/unidade.service';
import { PainelApiClient } from './infra/painel-api.client';
import { GestaoRiscosApiClient } from '../gestao-riscos/infra/gestao-riscos-api.client';
import {
  cockpitGabineteGuard,
  planejamentoConsultaGuard,
  projetosPainelGuard,
} from 'src/app/guards/modulo-acesso.guards';

export const routes: Routes = [
  {
    path: '',
    data: { breadcrumb: 'Painéis Gerenciais' },
    providers: [
      provideHttpClient(withInterceptors([authTenantVersionInterceptor, errorInterceptor])),
      BreadcrumbService,
      UnidadeService,
      PainelApiClient,
      GestaoRiscosApiClient,
    ],
    children: [
      {
        path: '',
        loadComponent: () =>
          import('./ui/paineis-gerenciais.page').then(m => m.PaineisGerenciaisPage),
      },
      {
        path: 'cockpit-gabinete',
        canActivate: [cockpitGabineteGuard],
        data: { breadcrumb: 'Cockpit do Gabinete' },
        loadComponent: () =>
          import('./ui/pages/cockpit-gabinete.page').then(m => m.CockpitGabinetePage),
      },
      {
        path: 'metas-entregas',
        data: { breadcrumb: 'Metas e Entregas' },
        loadComponent: () =>
          import('./ui/pages/alinhamento-desempenho.page').then(m => m.AlinhamentoDesempenhoPage),
      },
      {
        path: 'alinhamento-desempenho',
        redirectTo: 'metas-entregas',
        pathMatch: 'full',
      },
      {
        path: 'conformidade',
        data: { breadcrumb: 'Conformidade' },
        loadComponent: () =>
          import('./ui/pages/conformidade.page').then(m => m.ConformidadePage),
      },
      {
        path: 'projetos',
        canActivate: [projetosPainelGuard],
        data: { breadcrumb: 'Projetos' },
        loadComponent: () =>
          import('./ui/pages/projetos-painel.page').then(m => m.ProjetosPainelPage),
      },
      {
        path: 'repactuacoes',
        data: { breadcrumb: 'Monitoramento & Repactuação' },
        loadComponent: () =>
          import('./ui/pages/repactuacoes-painel.page').then(m => m.RepactuacoesPainelPage),
      },
      {
        path: 'riscos',
        canActivate: [planejamentoConsultaGuard],
        data: { breadcrumb: 'Gestão de Riscos Institucionais' },
        loadComponent: () =>
          import('../gestao-riscos/ui/gestao-riscos.page').then(m => m.GestaoRiscosPage),
      },
      {
        path: 'modalidades',
        redirectTo: 'projetos',
        pathMatch: 'full',
      },
      // {
      //   path: 'gestao-pgd',
      //   data: { breadcrumb: 'Abrangência do PGD' },
      //   loadComponent: () =>
      //     import('./ui/pages/gestao-pgd.page').then(m => m.GestaoPgdPage),
      // },
    ],
  },
];
