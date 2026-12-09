import { NgModule } from '@angular/core';
import { RouterModule, Routes } from '@angular/router';
import { AuthGuard } from 'src/app/guards/auth.guard';
import { devIntegracaoExecucaoGuard, devModuloGuard } from 'src/app/guards/modulo-acesso.guards';
import { ConfigResolver } from 'src/app/resolvies/config.resolver';
import { IntegracaoFormComponent } from './integracao/integracao-form/integracao-form.component';
import { IntegracaoListComponent } from './integracao/integracao-list/integracao-list.component';

const routes: Routes = [
  { path: 'integracao', component: IntegracaoListComponent, canActivate: [AuthGuard, devModuloGuard], resolve: { config: ConfigResolver }, runGuardsAndResolvers: 'always', data: { title: "Rotinas de Integração" } },
  { path: 'integracao/new', component: IntegracaoFormComponent, canActivate: [AuthGuard, devIntegracaoExecucaoGuard], resolve: { config: ConfigResolver }, runGuardsAndResolvers: 'always', data: { title: "Execução de Rotina de Integração", modal: true } },
  { path: 'integracao/:id/consult', component: IntegracaoFormComponent, canActivate: [AuthGuard, devModuloGuard], resolve: { config: ConfigResolver }, runGuardsAndResolvers: 'always', data: { title: "Consulta a Rotina de Integração", modal: true } }
];

@NgModule({
  imports: [RouterModule.forChild(routes)],
  exports: [RouterModule]
})
export class RotinaRoutingModule { }
