import { Injectable } from '@angular/core';
import { Observable, map } from 'rxjs';
import { TenantV2ResourceApiBase } from 'src/app/v2/infra/tenant-v2-resource-api.base';
import {
  EntregaCatalogoItem,
  GestaoRiscosFiltros,
  GestaoRiscosPainel,
  OrientacaoDocumentoRisco,
  RiscoItem,
  RiscoPayload,
  StatusContingencia,
  TipoDocumentoRisco,
} from '../domain/gestao-riscos.types';

@Injectable()
export class GestaoRiscosApiClient extends TenantV2ResourceApiBase {
  protected readonly apiPath = '/api/v2/gestao-riscos';

  obterPainel(filtros: GestaoRiscosFiltros = {}): Observable<GestaoRiscosPainel> {
    return this.http
      .get<{ success: boolean; data: GestaoRiscosPainel }>(this.resourceUrl(), {
        params: this.toQueryParams(filtros),
      })
      .pipe(map((r) => r.data));
  }

  buscarEntregasCatalogo(unidadeId?: string, busca?: string): Observable<EntregaCatalogoItem[]> {
    const params: Record<string, string> = {};
    if (unidadeId) params['unidade_id'] = unidadeId;
    if (busca) params['busca'] = busca;
    return this.http
      .get<{ success: boolean; data?: EntregaCatalogoItem[] }>(this.resourceUrl('/entregas'), { params })
      .pipe(map((r) => (Array.isArray(r?.data) ? r.data : [])));
  }

  obterRisco(id: string): Observable<RiscoItem> {
    return this.http
      .get<{ success: boolean; data: RiscoItem }>(this.resourceUrl(`/riscos/${id}`))
      .pipe(map((r) => r.data));
  }

  criarRisco(payload: RiscoPayload): Observable<RiscoItem> {
    return this.http
      .post<{ success: boolean; data: RiscoItem }>(this.resourceUrl('/riscos'), payload)
      .pipe(map((r) => r.data));
  }

  atualizarRisco(id: string, payload: RiscoPayload): Observable<RiscoItem> {
    return this.http
      .put<{ success: boolean; data: RiscoItem }>(this.resourceUrl(`/riscos/${id}`), payload)
      .pipe(map((r) => r.data));
  }

  excluirRisco(id: string): Observable<void> {
    return this.http
      .delete<{ success: boolean }>(this.resourceUrl(`/riscos/${id}`))
      .pipe(map(() => undefined));
  }

  registrarRevisao(
    riscoId: string,
    payload: {
      relevancia: string;
      necessidade_atuacao: string;
      probabilidade: number;
      impacto: number;
      nivel_residual: string;
      status_risco: string;
      proxima_revisao_em?: string | null;
      parecer_ciclo?: string | null;
    }
  ): Observable<RiscoItem> {
    return this.http
      .post<{ success: boolean; data: RiscoItem }>(this.resourceUrl(`/riscos/${riscoId}/revisoes`), payload)
      .pipe(map((r) => r.data));
  }

  atualizarContingencia(
    riscoId: string,
    contingenciaId: string,
    payload: { status: StatusContingencia; observacao_acionamento?: string | null }
  ): Observable<RiscoItem> {
    return this.http
      .post<{ success: boolean; data: RiscoItem }>(
        this.resourceUrl(`/riscos/${riscoId}/contingencias/${contingenciaId}/status`),
        payload
      )
      .pipe(map((r) => r.data));
  }

  registrarIncidente(
    riscoId: string,
    payload: {
      data_ocorrencia: string;
      descricao: string;
      impacto_real?: string | null;
      contingencia_id?: string | null;
    }
  ): Observable<RiscoItem> {
    return this.http
      .post<{ success: boolean; data: RiscoItem }>(this.resourceUrl(`/riscos/${riscoId}/incidentes`), payload)
      .pipe(map((r) => r.data));
  }

  converterMedidaEmEntrega(
    medidaId: string,
    payload: {
      unidade_id: string;
      data_inicio?: string | null;
      data_fim?: string | null;
      descricao_entrega?: string | null;
    }
  ): Observable<RiscoItem> {
    return this.http
      .post<{ success: boolean; data: RiscoItem }>(
        this.resourceUrl(`/medidas/${medidaId}/converter-entrega`),
        payload
      )
      .pipe(map((r) => r.data));
  }

  sincronizarAlertas(): Observable<{
    incidentes_gerados: number;
    contingencias_alertadas: number;
    riscos_afetados: number;
  }> {
    return this.http
      .post<{
        success: boolean;
        data: {
          incidentes_gerados: number;
          contingencias_alertadas: number;
          riscos_afetados: number;
        };
      }>(this.resourceUrl('/sincronizar-alertas'), {})
      .pipe(map((r) => r.data));
  }

  baixarPdf(
    filtros: GestaoRiscosFiltros = {},
    tipoDocumento: TipoDocumentoRisco = 'PLANO_RISCOS',
    orientacao: OrientacaoDocumentoRisco = 'paisagem'
  ): Observable<Blob> {
    return this.http.get(this.resourceUrl('/relatorio/pdf'), {
      params: this.toQueryParams({ ...filtros, tipo_documento: tipoDocumento, orientacao }),
      responseType: 'blob',
    });
  }

  baixarDocx(
    filtros: GestaoRiscosFiltros = {},
    tipoDocumento: TipoDocumentoRisco = 'PLANO_RISCOS',
    orientacao: OrientacaoDocumentoRisco = 'paisagem'
  ): Observable<Blob> {
    return this.http.get(this.resourceUrl('/relatorio/docx'), {
      params: this.toQueryParams({ ...filtros, tipo_documento: tipoDocumento, orientacao }),
      responseType: 'blob',
    });
  }

  private toQueryParams(filtros: GestaoRiscosFiltros): Record<string, string> {
    const out: Record<string, string> = {};
    Object.entries(filtros).forEach(([k, v]) => {
      if (v !== undefined && v !== null && String(v).trim() !== '') {
        out[k] = String(v).trim();
      }
    });
    return out;
  }
}
