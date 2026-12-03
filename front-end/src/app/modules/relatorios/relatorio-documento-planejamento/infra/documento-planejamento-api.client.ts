import { Injectable } from '@angular/core';
import { Observable, map } from 'rxjs';
import { TenantV2ResourceApiBase } from 'src/app/v2/infra/tenant-v2-resource-api.base';
import {
  DocumentoPlanejamentoParams,
  DocumentoPlanejamentoPayload,
  PlanoDisponivelOption,
} from '../domain/documento-planejamento.types';

@Injectable({
  providedIn: 'root',
})
export class DocumentoPlanejamentoApiClient extends TenantV2ResourceApiBase {
  protected readonly apiPath = '/api/v2/relatorios/documento-planejamento';

  listarPlanos(): Observable<PlanoDisponivelOption[]> {
    return this.http
      .get<{ success: boolean; data?: PlanoDisponivelOption[] }>(this.resourceUrl('/planos'))
      .pipe(map((r) => (Array.isArray(r?.data) ? r.data : [])));
  }

  obterDocumento(params: DocumentoPlanejamentoParams): Observable<DocumentoPlanejamentoPayload> {
    return this.http
      .get<{ success: boolean; data: DocumentoPlanejamentoPayload }>(this.resourceUrl(), {
        params: this.toQueryRecord(params),
      })
      .pipe(map((r) => r.data));
  }

  baixarPdf(params: DocumentoPlanejamentoParams): Observable<Blob> {
    return this.http.get(this.resourceUrl('/pdf'), {
      params: this.toQueryRecord(params),
      responseType: 'blob',
    });
  }

  baixarDocx(params: DocumentoPlanejamentoParams): Observable<Blob> {
    return this.http.get(this.resourceUrl('/docx'), {
      params: this.toQueryRecord(params),
      responseType: 'blob',
    });
  }

  private toQueryRecord(params: DocumentoPlanejamentoParams): Record<string, string> {
    return {
      planejamento_id: params.planejamento_id,
      incluir_swot: String(params.incluir_swot),
      incluir_pestal: String(params.incluir_pestal),
      incluir_objetivos_metas: String(params.incluir_objetivos_metas),
      incluir_planos_acao: String(params.incluir_planos_acao),
      incluir_projetos_estruturantes: String(params.incluir_projetos_estruturantes),
      incluir_riscos_estrategicos: String(params.incluir_riscos_estrategicos),
      orientacao: params.orientacao ?? 'paisagem',
    };
  }
}
