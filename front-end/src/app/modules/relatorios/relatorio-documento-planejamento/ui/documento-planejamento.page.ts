import { CommonModule } from '@angular/common';
import { ChangeDetectionStrategy, Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { firstValueFrom } from 'rxjs';
import { AuthService } from 'src/app/services/auth.service';
import { NavigateService } from 'src/app/services/navigate.service';
import { BreadcrumbComponent } from 'src/app/v2/components/breadcrumb/breadcrumb.component';
import { MessageService } from 'src/app/v2/services/message.service';
import {
  AnaliseBlocoItem,
  DocumentoCapituloMeta,
  DocumentoEditorialTexto,
  DocumentoOrientacao,
  DocumentoPlanejamentoParams,
  DocumentoPlanejamentoPayload,
  DocumentoSubsecaoMeta,
  PlanoDisponivelOption,
} from '../domain/documento-planejamento.types';
import { DocumentoPlanejamentoApiClient } from '../infra/documento-planejamento-api.client';

@Component({
  selector: 'app-relatorio-documento-planejamento',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, FormsModule, BreadcrumbComponent],
  templateUrl: './documento-planejamento.page.html',
  styleUrls: ['./documento-planejamento.page.scss'],
})
export class RelatorioDocumentoPlanejamentoPage implements OnInit {
  private readonly api = inject(DocumentoPlanejamentoApiClient);
  private readonly auth = inject(AuthService);
  private readonly go = inject(NavigateService);
  private readonly message = inject(MessageService);

  readonly planos = signal<PlanoDisponivelOption[]>([]);
  readonly planejamentoId = signal<string>('');
  readonly incluirSwot = signal<boolean>(true);
  readonly incluirPestal = signal<boolean>(true);
  readonly incluirObjetivosMetas = signal<boolean>(true);
  readonly incluirPlanosAcao = signal<boolean>(true);
  readonly incluirProjetosEstruturantes = signal<boolean>(true);
  readonly incluirRiscosEstrategicos = signal<boolean>(true);
  readonly orientacao = signal<DocumentoOrientacao>('paisagem');

  readonly carregandoPlanos = signal<boolean>(true);
  readonly carregandoDocumento = signal<boolean>(false);
  readonly exportandoFormato = signal<'pdf' | 'docx' | null>(null);
  readonly erroMensagem = signal<string | null>(null);
  readonly documento = signal<DocumentoPlanejamentoPayload | null>(null);

  readonly podeEditarPlanejamento = computed(() => this.auth.hasPermissionTo('MOD_PLAN_INST_EDT'));

  readonly dimensoesPestal = computed<AnaliseBlocoItem[]>(() => {
    const pestal = this.documento()?.secoes.analises.pestal;
    if (!pestal) return [];
    return [
      pestal.politico,
      pestal.economico,
      pestal.social,
      pestal.tecnologico,
      pestal.ambiental,
      pestal.legal,
    ];
  });

  readonly capitulos = computed<DocumentoCapituloMeta[]>(() => this.documento()?.estrutura_capitulos ?? []);

  readonly subsecoesPorChave = computed<Record<string, DocumentoSubsecaoMeta>>(() => {
    const mapa: Record<string, DocumentoSubsecaoMeta> = {};
    for (const cap of this.capitulos()) {
      for (const sub of cap.subsecoes) {
        mapa[sub.chave] = sub;
      }
    }
    return mapa;
  });

  readonly secoesContextoEditorial = computed<
    Array<{ sub: DocumentoSubsecaoMeta; texto: DocumentoEditorialTexto; notaPadrao: string; primeira: boolean }>
  >(() => {
    const doc = this.documento();
    const subs = this.subsecoesPorChave();
    if (!doc) return [];

    const defs: Array<{ chave: 'introducao' | 'historico' | 'infraestrutura'; notaPadrao: string; primeira: boolean }> = [
      {
        chave: 'introducao',
        notaPadrao: 'Texto institucional padrão aplicado (este plano ainda não possui texto específico cadastrado na aba Documento Institucional).',
        primeira: true,
      },
      {
        chave: 'historico',
        notaPadrao: 'Texto institucional padrão aplicado (este plano ainda não possui histórico específico cadastrado na aba Documento Institucional).',
        primeira: false,
      },
      {
        chave: 'infraestrutura',
        notaPadrao: 'Texto institucional padrão aplicado (este plano ainda não possui infraestrutura física cadastrada na aba Documento Institucional).',
        primeira: false,
      },
    ];

    const lista: Array<{ sub: DocumentoSubsecaoMeta; texto: DocumentoEditorialTexto; notaPadrao: string; primeira: boolean }> = [];
    for (const def of defs) {
      const sub = subs[def.chave];
      const texto = doc.secoes[def.chave];
      if (sub && texto) {
        lista.push({ sub, texto, notaPadrao: def.notaPadrao, primeira: def.primeira });
      }
    }
    return lista;
  });

  readonly numeracaoQuadrosTabelas = computed<{ quadros: Record<string, number>; tabelasInicioObjetivos: number; tabelaPlanos: number; tabelaRiscos: number }>(() => {
    const doc = this.documento();
    const quadros: Record<string, number> = {};
    let q = 0;
    let t = 0;

    if (doc?.opcoes.incluir_swot && doc.secoes.analises.possui_swot) {
      q++;
      quadros['swot'] = q;
    }
    if (doc?.opcoes.incluir_pestal && doc.secoes.analises.possui_pestal) {
      q++;
      quadros['pestal'] = q;
    }

    const tabelasInicioObjetivos = t + 1;
    if (doc?.opcoes.incluir_objetivos_metas) {
      t += doc.secoes.plano_objetivos_metas.length;
    }

    let tabelaPlanos = 0;
    if (doc?.opcoes.incluir_planos_acao && doc.secoes.sintese_planos_acao.planos.length > 0) {
      t++;
      tabelaPlanos = t;
    }

    if (doc?.opcoes.incluir_projetos_estruturantes && doc.secoes.projetos_estruturantes.projetos.length > 0) {
      q++;
      quadros['projetos'] = q;
    }

    let tabelaRiscos = 0;
    if (doc?.opcoes.incluir_riscos_estrategicos && doc.secoes.riscos_estrategicos) {
      t++;
      tabelaRiscos = t;
      if (doc.secoes.riscos_estrategicos.riscos.length > 0) {
        q++;
        quadros['riscos'] = q;
      }
    }

    return { quadros, tabelasInicioObjetivos, tabelaPlanos, tabelaRiscos };
  });

  fonteRodape(): string {
    const plano = this.documento()?.plano;
    if (!plano) return '';
    const orgao = plano.entidade_sigla || plano.entidade_nome;
    const ano = plano.ano_emissao || new Date().getFullYear().toString();
    return `Fonte: ${orgao} / SIGMA (${ano}).`;
  }

  ngOnInit(): void {
    void this.carregarPlanosIniciais();
  }

  async carregarPlanosIniciais(): Promise<void> {
    this.carregandoPlanos.set(true);
    this.erroMensagem.set(null);
    try {
      const lista = await firstValueFrom(this.api.listarPlanos());
      this.planos.set(lista);
      if (lista.length > 0) {
        const vigente = lista.find((p) => p.vigente) ?? lista[0];
        this.planejamentoId.set(vigente.id);
        await this.carregarDocumento();
      }
    } catch {
      this.erroMensagem.set('Não foi possível carregar os planejamentos cadastrados.');
    } finally {
      this.carregandoPlanos.set(false);
    }
  }

  async carregarDocumento(): Promise<void> {
    const id = this.planejamentoId();
    if (!id) {
      this.documento.set(null);
      return;
    }

    this.carregandoDocumento.set(true);
    this.erroMensagem.set(null);
    try {
      const doc = await firstValueFrom(this.api.obterDocumento(this.paramsAtuais()));
      this.documento.set(doc);
    } catch {
      this.erroMensagem.set('Não foi possível gerar a visualização do Documento Final.');
    } finally {
      this.carregandoDocumento.set(false);
    }
  }

  async onPlanoChange(novoId: string): Promise<void> {
    this.planejamentoId.set(novoId);
    await this.carregarDocumento();
  }

  async onOpcaoChange(): Promise<void> {
    await this.carregarDocumento();
  }

  async exportar(formato: 'pdf' | 'docx'): Promise<void> {
    const doc = this.documento();
    if (!doc || this.exportandoFormato() !== null) return;

    this.exportandoFormato.set(formato);
    try {
      const params = this.paramsAtuais();
      const blob = await firstValueFrom(
        formato === 'pdf' ? this.api.baixarPdf(params) : this.api.baixarDocx(params)
      );
      const nomeBase = this.slugify(doc.plano.nome) || 'planejamento-estrategico';
      this.dispararDownload(blob, `documento-final-${nomeBase}.${formato}`);
    } catch {
      this.message.error(`Não foi possível exportar o arquivo ${formato.toUpperCase()}.`);
    } finally {
      this.exportandoFormato.set(null);
    }
  }

  imprimir(): void {
    window.print();
  }

  editarTextosPlanejamento(): void {
    const id = this.planejamentoId();
    if (!id) return;
    this.go.navigate(
      { route: ['gestao', 'planejamento', id, 'edit'] },
      {
        modal: true,
        modalClose: (result) => {
          if (result) {
            void this.carregarDocumento();
          }
        },
      }
    );
  }

  scrollPara(secaoId: string): void {
    document.getElementById(secaoId)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  formatarRotuloPlano(plano: PlanoDisponivelOption): string {
    const sufixo = plano.unidade_sigla ? ` · ${plano.unidade_sigla}` : '';
    return `${plano.nome} (${plano.periodo_formatado}) — ${plano.situacao_ciclo}${sufixo}`;
  }

  private paramsAtuais(): DocumentoPlanejamentoParams {
    return {
      planejamento_id: this.planejamentoId(),
      incluir_swot: this.incluirSwot(),
      incluir_pestal: this.incluirPestal(),
      incluir_objetivos_metas: this.incluirObjetivosMetas(),
      incluir_planos_acao: this.incluirPlanosAcao(),
      incluir_projetos_estruturantes: this.incluirProjetosEstruturantes(),
      incluir_riscos_estrategicos: this.incluirRiscosEstrategicos(),
      orientacao: this.orientacao(),
    };
  }

  private dispararDownload(blob: Blob, filename: string): void {
    const url = window.URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    link.click();
    window.URL.revokeObjectURL(url);
  }

  private slugify(texto: string): string {
    return texto
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .toLowerCase()
      .replace(/[^a-z0-9]+/g, '-')
      .replace(/^-+|-+$/g, '');
  }
}
