import { Injectable } from '@angular/core';
import { Observable, map } from 'rxjs';
import { TenantV2ResourceApiBase } from 'src/app/v2/infra/tenant-v2-resource-api.base';
import { CartilhaOpcoes, CartilhaPayload } from '../domain/types';

@Injectable({ providedIn: 'root' })
export class CartilhaAcoesSetoriaisApiClient extends TenantV2ResourceApiBase {
  protected readonly apiPath = '/api/v2/relatorios/cartilha-acoes-setoriais';

  opcoes(): Observable<CartilhaOpcoes> {
    return this.http
      .get<{ success: boolean; data: CartilhaOpcoes }>(this.resourceUrl('/opcoes'))
      .pipe(map((response) => response.data));
  }

  obter(params: Record<string, unknown>): Observable<CartilhaPayload> {
    return this.http
      .get<{ success: boolean; data: CartilhaPayload }>(this.resourceUrl(), { params: this.toParams(params) })
      .pipe(map((response) => response.data));
  }

  baixarPdf(params: Record<string, unknown>): Observable<Blob> {
    return this.http.get(this.resourceUrl('/pdf'), {
      params: this.toParams(params),
      responseType: 'blob',
    });
  }

  baixarDocx(params: Record<string, unknown>): Observable<Blob> {
    return this.http.get(this.resourceUrl('/docx'), {
      params: this.toParams(params),
      responseType: 'blob',
    });
  }

  private toParams(params: Record<string, unknown>): Record<string, string> {
    return Object.fromEntries(
      Object.entries(params)
        .filter(([, value]) => value !== null && value !== undefined && value !== '')
        .map(([key, value]) => [key, String(value)])
    );
  }
}
