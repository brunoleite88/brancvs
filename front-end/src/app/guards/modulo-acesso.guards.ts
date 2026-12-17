import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { AuthService } from '../services/auth.service';
import { DialogService } from '../services/dialog.service';

function guardComAcesso(
  autorizado: (auth: AuthService) => boolean,
  mensagem: string,
): CanActivateFn {
  return () => {
    const auth = inject(AuthService);
    if (autorizado(auth)) {
      return true;
    }

    inject(DialogService).alert('Permissão negada', mensagem);
    return inject(Router).parseUrl('/home-v2');
  };
}

export const planejamentoConsultaGuard: CanActivateFn = guardComAcesso(
  (auth) => auth.canViewPlanejamentoModulo(),
  'Usuário sem permissão para consultar este módulo de planejamento.',
);

export const planejamentoEdicaoGuard: CanActivateFn = guardComAcesso(
  (auth) => auth.canEditPlanejamento(),
  'Inclusão e edição restritas a integrantes da unidade Comissão de Planejamento (CP).',
);

export const planejamentoCadastrosGuard: CanActivateFn = guardComAcesso(
  (auth) => auth.canAccessCadastrosPlanejamento(),
  'Acesso restrito a integrantes da unidade Comissão de Planejamento (CP).',
);

export const devModuloGuard: CanActivateFn = guardComAcesso(
  (auth) => auth.canAccessDevModule(),
  'Acesso ao Módulo Desenvolvedor restrito a integrantes da unidade PGAAE.',
);

export const devIntegracaoExecucaoGuard: CanActivateFn = guardComAcesso(
  (auth) => auth.canExecuteIntegracao(),
  'Execução de rotinas de integração restrita a integrantes técnicos da unidade PGAAE.',
);

export const devImpersonateGuard: CanActivateFn = guardComAcesso(
  (auth) => auth.canImpersonateUser(),
  'Personificação restrita a integrantes administradores da unidade PGAAE.',
);

export const painelGerencialGuard: CanActivateFn = guardComAcesso(
  (auth) => auth.canViewPainelGerencial(),
  'Acesso aos Painéis Gerenciais restrito a gestores de unidade, PGAAE e Comissão de Planejamento.',
);

export const cockpitGabineteGuard: CanActivateFn = guardComAcesso(
  (auth) => auth.canViewCockpitGabinete(),
  'Acesso ao Cockpit do Gabinete restrito à alta gestão (PGAAE).',
);

export const projetosPainelGuard: CanActivateFn = guardComAcesso(
  (auth) => auth.canViewProjetosPainel(),
  'Usuário sem permissão para consultar o painel de Projetos.',
);

export const configuracoesAdminGuard: CanActivateFn = (route) => {
  const auth = inject(AuthService);
  if (auth.canAccessConfiguracoes()) {
    return true;
  }

  // Permite apenas modais de seleção (lupa de pesquisa em formulários) para Unidade/Usuário
  const isLookupModal = route.queryParams?.['selectable'] === 'true' && route.queryParams?.['modal'] === 'true';
  const path = route.routeConfig?.path || '';
  if (isLookupModal && (path === 'configuracoes/usuario' || path === 'configuracoes/unidade')) {
    return true;
  }

  inject(DialogService).alert('Permissão negada', 'Acesso ao módulo Configurações restrito a administradores do sistema.');
  return inject(Router).parseUrl('/home-v2');
};
