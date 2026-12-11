import { CommonModule } from '@angular/common';
import { ChangeDetectionStrategy, Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router } from '@angular/router';
import { firstValueFrom } from 'rxjs';
import { AuthService } from 'src/app/services/auth.service';
import { BreadcrumbComponent } from 'src/app/v2/components/breadcrumb/breadcrumb.component';
import { MessageService } from 'src/app/v2/services/message.service';
import {
  EntregaCatalogoItem,
  GestaoRiscosFiltros,
  GestaoRiscosPainel,
  MatrizCelula,
  MatrizPICelula,
  NecessidadeAtuacao,
  NivelRisco,
  OrientacaoDocumentoRisco,
  PlanejamentoRiscoOption,
  RelevanciaRisco,
  RiscoConsequenciaItem,
  RiscoContingenciaItem,
  RiscoEntregaItem,
  RiscoFatorItem,
  RiscoItem,
  RiscoMedidaItem,
  RiscoObjetivoItem,
  RiscoPayload,
  RiscoProcessoItem,
  RiscoProjetoItem,
  RiscoUnidadeItem,
  StatusContingencia,
  StatusRisco,
  TipoDocumentoRisco,
} from '../domain/gestao-riscos.types';
import { GestaoRiscosApiClient } from '../infra/gestao-riscos-api.client';

interface FormRiscoModel {
  id: string | null;
  codigo: string;
  titulo: string;
  descricao_evento: string;
  categoria: string;
  origem_diagnostico: 'LIVRE' | 'SWOT' | 'PESTAL';
  origem_referencia_texto: string;
  planejamento_id: string;
  unidade_gestora_id: string;
  relevancia: RelevanciaRisco;
  necessidade_atuacao: NecessidadeAtuacao;
  probabilidade: number;
  impacto: number;
  nivel_residual: NivelRisco;
  status: StatusRisco;
  proxima_revisao_em: string;
  numero_processo_sei: string;
  fatores: RiscoFatorItem[];
  consequencias: RiscoConsequenciaItem[];
  medidas_adotadas: RiscoMedidaItem[];
  providencias_sugeridas: RiscoMedidaItem[];
  contingencias: RiscoContingenciaItem[];
  unidades: RiscoUnidadeItem[];
  objetivos: RiscoObjetivoItem[];
  entregas: RiscoEntregaItem[];
  projetos: RiscoProjetoItem[];
  processos: RiscoProcessoItem[];
}

type AbaFichaType = 'GERAL' | 'BOWTIE' | 'ESTRATEGIA' | 'MEDIDAS' | 'CONTINGENCIAS' | 'REVISOES';
type AbaModalType = 'GERAL' | 'CAUSAS_EFEITOS' | 'MEDIDAS' | 'ESTRATEGIA' | 'CONTINGENCIAS';

@Component({
  selector: 'app-gestao-riscos',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, FormsModule, BreadcrumbComponent],
  templateUrl: './gestao-riscos.page.html',
  styleUrls: ['./gestao-riscos.page.scss'],
})
export class GestaoRiscosPage implements OnInit {
  private readonly api = inject(GestaoRiscosApiClient);
  private readonly auth = inject(AuthService);
  private readonly message = inject(MessageService);
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);
  private queryParamsConsumidos = false;

  readonly carregando = signal<boolean>(true);
  readonly salvando = signal<boolean>(false);
  readonly sincronizandoAlertas = signal<boolean>(false);
  readonly documentoSelecionado = signal<TipoDocumentoRisco>('PLANO_RISCOS');
  readonly orientacaoDocumento = signal<OrientacaoDocumentoRisco>('paisagem');
  readonly matrizAtiva = signal<'RELEVANCIA_ATUACAO' | 'PROBABILIDADE_IMPACTO'>('RELEVANCIA_ATUACAO');
  readonly exportando = signal<'pdf' | 'docx' | null>(null);
  readonly erroMensagem = signal<string | null>(null);
  readonly painel = signal<GestaoRiscosPainel | null>(null);

  readonly riscoSelecionado = signal<RiscoItem | null>(null);
  readonly abaFicha = signal<AbaFichaType>('GERAL');

  // Filtros
  readonly filtroBusca = signal<string>('');
  readonly filtroCategoria = signal<string>('');
  readonly filtroStatus = signal<string>('');
  readonly filtroUnidadeId = signal<string>('');
  readonly filtroPlanejamentoId = signal<string>('');
  readonly filtroEixoId = signal<string>('');
  readonly filtroObjetivoId = signal<string>('');
  readonly filtroRelevancia = signal<string>('');
  readonly filtroAtuacao = signal<string>('');
  readonly filtroProbabilidade = signal<string>('');
  readonly filtroImpacto = signal<string>('');

  // Modal Cadastro/Edição Bow-Tie
  readonly modalFormAberta = signal<boolean>(false);
  readonly abaModal = signal<AbaModalType>('GERAL');
  formModel: FormRiscoModel = this.criarFormVazio();
  novaUnidadeCoId = '';
  novaUnidadeCoPapel: 'CORRESPONSAVEL' | 'CONTINGENCIA' = 'CORRESPONSAVEL';

  // Seletores Estratégia (Fase 2)
  novoObjetivoId = '';
  novoObjetivoVinculo: 'EXPOSICAO_KR' | 'MITIGACAO_KR' = 'EXPOSICAO_KR';
  buscaEntregaUnidadeId = '';
  buscaEntregaTexto = '';
  novoEntregaPapel: 'MEDIDA_ADOTADA' | 'ACAO_PLANEJADA' = 'MEDIDA_ADOTADA';
  readonly entregasCatalogo = signal<EntregaCatalogoItem[]>([]);
  readonly buscandoEntregas = signal<boolean>(false);
  novoProjetoId = '';
  novoProjetoPapel: 'ESTRUTURANTE' | 'CONTINGENCIA' = 'ESTRUTURANTE';
  novoProcessoId = '';

  // Modal Reavaliação
  readonly modalRevisaoAberta = signal<boolean>(false);
  revisaoModel = {
    relevancia: 'MODERADA' as RelevanciaRisco,
    necessidade_atuacao: 'MEDIA' as NecessidadeAtuacao,
    probabilidade: 3,
    impacto: 3,
    nivel_residual: 'MEDIO' as NivelRisco,
    status_risco: 'EM_TRATAMENTO' as StatusRisco,
    proxima_revisao_em: '',
    parecer_ciclo: '',
  };

  // Modal Incidente
  readonly modalIncidenteAberta = signal<boolean>(false);
  incidenteModel = {
    data_ocorrencia: new Date().toISOString().slice(0, 10),
    contingencia_id: '',
    descricao: '',
    impacto_real: '',
  };

  // Modal Converter Providência em Ação Setorial (Fase 2)
  readonly modalConverterAberta = signal<boolean>(false);
  readonly medidaParaConverter = signal<RiscoMedidaItem | null>(null);
  converterModel = {
    unidade_id: '',
    data_inicio: new Date().toISOString().slice(0, 10),
    data_fim: `${new Date().getFullYear()}-12-31`,
    descricao_entrega: '',
  };

  readonly permissoes = computed(() => {
    const p = this.painel()?.permissoes;
    if (p) return p;
    const canEdit = this.auth.canEditPlanejamento();
    return {
      consultar: this.auth.canViewPlanejamentoModulo(),
      incluir: canEdit,
      editar: canEdit,
      revisar: canEdit,
      contingencia: canEdit,
      excluir: canEdit,
    };
  });

  readonly planejamentoSelecionadoNoForm = computed<PlanejamentoRiscoOption | null>(() => {
    const id = this.formModel.planejamento_id;
    if (!id) return null;
    return (this.painel()?.catalogos.planejamentos ?? []).find((p) => p.id === id) ?? null;
  });

  ngOnInit(): void {
    void this.carregarPainel().then(() => this.aplicarAtalhoDerivacaoQuery());
  }

  private aplicarAtalhoDerivacaoQuery(): void {
    if (this.queryParamsConsumidos) return;
    const qp = this.route.snapshot.queryParams;
    if (qp['novo_risco'] !== '1') return;

    this.queryParamsConsumidos = true;
    if (this.permissoes().incluir) {
      this.abrirNovoRisco();
      const plId = String(qp['planejamento_id'] || '').trim();
      const orig = String(qp['origem'] || '').trim().toUpperCase();
      const ref = String(qp['referencia'] || '').trim();
      if (plId) {
        this.formModel.planejamento_id = plId;
      }
      if (orig === 'SWOT' || orig === 'PESTAL') {
        this.formModel.origem_diagnostico = orig;
      }
      if (ref) {
        this.formModel.origem_referencia_texto = ref;
      }
    }

    void this.router.navigate([], {
      relativeTo: this.route,
      queryParams: {
        novo_risco: null,
        planejamento_id: null,
        origem: null,
        referencia: null,
      },
      queryParamsHandling: 'merge',
      replaceUrl: true,
    });
  }

  async sincronizarAlertasAgora(): Promise<void> {
    if (this.sincronizandoAlertas()) return;
    this.sincronizandoAlertas.set(true);
    try {
      const res = await firstValueFrom(this.api.sincronizarAlertas());
      if (res.incidentes_gerados > 0 || res.contingencias_alertadas > 0) {
        this.message.success(
          `Alertas sincronizados: ${res.incidentes_gerados} incidente(s) de desvio e ${res.contingencias_alertadas} contingência(s) sinalizada(s).`
        );
      } else {
        this.message.info('Nenhum novo desvio ou pedido de repactuação pendente detectado nas entregas vinculadas.');
      }
      await this.carregarPainel(true);
    } catch {
      this.message.error('Não foi possível sincronizar os alertas dinâmicos.');
    } finally {
      this.sincronizandoAlertas.set(false);
    }
  }

  async carregarPainel(preservarSelecao = true): Promise<void> {
    this.carregando.set(true);
    this.erroMensagem.set(null);
    try {
      const data = await firstValueFrom(this.api.obterPainel(this.filtrosAtuais()));
      this.painel.set(data);

      const selId = preservarSelecao ? this.riscoSelecionado()?.id : null;
      if (selId) {
        const atualizado = data.riscos.find((r) => r.id === selId) ?? null;
        this.riscoSelecionado.set(atualizado);
      } else if (data.riscos.length > 0 && !this.riscoSelecionado()) {
        this.riscoSelecionado.set(data.riscos[0]);
      } else if (data.riscos.length === 0) {
        this.riscoSelecionado.set(null);
      }
    } catch {
      this.erroMensagem.set('Não foi possível carregar os dados de Gestão de Riscos Institucionais.');
    } finally {
      this.carregando.set(false);
    }
  }

  aplicarFiltros(): void {
    void this.carregarPainel(true);
  }

  limparFiltros(): void {
    this.filtroBusca.set('');
    this.filtroCategoria.set('');
    this.filtroStatus.set('');
    this.filtroUnidadeId.set('');
    this.filtroPlanejamentoId.set('');
    this.filtroEixoId.set('');
    this.filtroObjetivoId.set('');
    this.filtroRelevancia.set('');
    this.filtroAtuacao.set('');
    this.filtroProbabilidade.set('');
    this.filtroImpacto.set('');
    void this.carregarPainel(true);
  }

  limparFiltroCelulaMatriz(): void {
    this.filtroRelevancia.set('');
    this.filtroAtuacao.set('');
    this.filtroProbabilidade.set('');
    this.filtroImpacto.set('');
    void this.carregarPainel(true);
  }

  possuiFiltroMatrizAtivo(): boolean {
    return !!(
      this.filtroRelevancia() ||
      this.filtroAtuacao() ||
      this.filtroProbabilidade() ||
      this.filtroImpacto()
    );
  }

  alternarEixo(eixoId: string): void {
    this.filtroEixoId.set(this.filtroEixoId() === eixoId ? '' : eixoId);
    void this.carregarPainel(true);
  }

  alternarCelulaMatriz(cel: MatrizCelula): void {
    const mesmo =
      this.filtroRelevancia() === cel.relevancia &&
      this.filtroAtuacao() === cel.necessidade_atuacao;
    this.filtroProbabilidade.set('');
    this.filtroImpacto.set('');
    if (mesmo) {
      this.filtroRelevancia.set('');
      this.filtroAtuacao.set('');
    } else {
      this.filtroRelevancia.set(cel.relevancia);
      this.filtroAtuacao.set(cel.necessidade_atuacao);
    }
    void this.carregarPainel(true);
  }

  celulaSelecionada(cel: MatrizCelula): boolean {
    return (
      this.filtroRelevancia() === cel.relevancia &&
      this.filtroAtuacao() === cel.necessidade_atuacao
    );
  }

  alternarCelulaMatrizPI(cel: MatrizPICelula): void {
    const pStr = String(cel.probabilidade);
    const iStr = String(cel.impacto);
    const mesmo =
      this.filtroProbabilidade() === pStr &&
      this.filtroImpacto() === iStr;
    this.filtroRelevancia.set('');
    this.filtroAtuacao.set('');
    if (mesmo) {
      this.filtroProbabilidade.set('');
      this.filtroImpacto.set('');
    } else {
      this.filtroProbabilidade.set(pStr);
      this.filtroImpacto.set(iStr);
    }
    void this.carregarPainel(true);
  }

  celulaPISelecionada(cel: MatrizPICelula): boolean {
    return (
      this.filtroProbabilidade() === String(cel.probabilidade) &&
      this.filtroImpacto() === String(cel.impacto)
    );
  }

  classesCelulaHeatmap(nivel: NivelRisco | string, intensidade: number | undefined, ativa: boolean): string[] {
    const n = String(nivel || 'MEDIO').toLowerCase();
    const grau = Math.max(0, Math.min(3, Number(intensidade ?? 0)));
    const classes = ['text-center', 'align-middle', 'matriz-celula', `hm-${n}-${grau}`];
    if (grau === 0) {
      classes.push('hm-vazia');
    }
    if (ativa) {
      classes.push('matriz-ativa');
    }
    return classes;
  }

  selecionarRisco(risco: RiscoItem, aba?: AbaFichaType): void {
    this.riscoSelecionado.set(risco);
    if (aba) {
      this.abaFicha.set(aba);
    }
  }

  abrirNovoRisco(): void {
    const planejamentos = this.painel()?.catalogos.planejamentos ?? [];
    this.formModel = this.criarFormVazio();
    if (planejamentos.length > 0) {
      this.formModel.planejamento_id = planejamentos[0].id;
    }
    this.resetarSeletoresEstrategia();
    this.abaModal.set('GERAL');
    this.modalFormAberta.set(true);
  }

  abrirEditarRisco(risco: RiscoItem): void {
    this.formModel = {
      id: risco.id,
      codigo: risco.codigo,
      titulo: risco.titulo,
      descricao_evento: risco.descricao_evento,
      categoria: risco.categoria,
      origem_diagnostico: risco.origem_diagnostico,
      origem_referencia_texto: risco.origem_referencia_texto ?? '',
      planejamento_id: risco.planejamento_id ?? '',
      unidade_gestora_id: risco.unidade_gestora_id ?? '',
      relevancia: risco.relevancia,
      necessidade_atuacao: risco.necessidade_atuacao,
      probabilidade: risco.probabilidade,
      impacto: risco.impacto,
      nivel_residual: risco.nivel_residual,
      status: risco.status,
      proxima_revisao_em: risco.proxima_revisao_em ?? '',
      numero_processo_sei: risco.numero_processo_sei ?? '',
      fatores: risco.fatores.map((f) => ({ ...f })),
      consequencias: risco.consequencias.map((c) => ({ ...c })),
      medidas_adotadas: risco.medidas_adotadas.map((m) => ({ ...m })),
      providencias_sugeridas: risco.providencias_sugeridas.map((p) => ({ ...p })),
      contingencias: risco.contingencias.map((cg) => ({ ...cg })),
      unidades: risco.unidades
        .filter((u) => u.papel !== 'DONO')
        .map((u) => ({ ...u })),
      objetivos: (risco.objetivos ?? []).map((o) => ({ ...o })),
      entregas: (risco.entregas ?? []).map((e) => ({ ...e })),
      projetos: (risco.projetos ?? []).map((pr) => ({ ...pr })),
      processos: (risco.processos ?? []).map((pc) => ({ ...pc })),
    };
    this.resetarSeletoresEstrategia(risco.unidade_gestora_id ?? '');
    this.abaModal.set('GERAL');
    this.modalFormAberta.set(true);
  }

  fecharModalForm(): void {
    this.modalFormAberta.set(false);
  }

  selecionarAbaModal(aba: AbaModalType): void {
    this.abaModal.set(aba);
    if (aba === 'ESTRATEGIA' && this.entregasCatalogo().length === 0) {
      void this.pesquisarEntregas();
    }
  }

  objetivosDoCatalogoFiltrados() {
    const lista = this.painel()?.catalogos.objetivos_krs ?? [];
    const plId = this.formModel.planejamento_id;
    if (!plId) return lista;
    return lista.filter((o) => !o.planejamento_id || o.planejamento_id === plId);
  }

  adicionarFator(): void {
    this.formModel.fatores.push({
      tipo: 'OPERACIONAL',
      titulo: '',
      descricao: '',
      peso_causal: 'MEDIO',
      controlavel: true,
    });
  }

  removerFator(idx: number): void {
    this.formModel.fatores.splice(idx, 1);
  }

  adicionarConsequencia(): void {
    this.formModel.consequencias.push({
      titulo: '',
      descricao: '',
      dimensao: 'MISSAO',
      severidade: 'MEDIA',
    });
  }

  removerConsequencia(idx: number): void {
    this.formModel.consequencias.splice(idx, 1);
  }

  adicionarMedidaAdotada(): void {
    this.formModel.medidas_adotadas.push({
      categoria: '',
      titulo: '',
      descricao: '',
      prioridade: 'MEDIA',
      status: 'EM_ANDAMENTO',
    });
  }

  removerMedidaAdotada(idx: number): void {
    this.formModel.medidas_adotadas.splice(idx, 1);
  }

  adicionarProvidenciaSugerida(): void {
    this.formModel.providencias_sugeridas.push({
      categoria: '',
      titulo: '',
      descricao: '',
      prioridade: 'MEDIA',
      status: 'PLANEJADA',
    });
  }

  removerProvidenciaSugerida(idx: number): void {
    this.formModel.providencias_sugeridas.splice(idx, 1);
  }

  adicionarContingencia(): void {
    this.formModel.contingencias.push({
      titulo: '',
      gatilho: '',
      acao_contingencial: '',
      unidade_responsavel_id: this.formModel.unidade_gestora_id || null,
      status: 'PRONTO',
    });
  }

  removerContingencia(idx: number): void {
    this.formModel.contingencias.splice(idx, 1);
  }

  adicionarUnidadeCo(): void {
    if (!this.novaUnidadeCoId) return;
    const jaExiste = this.formModel.unidades.some(
      (u) => u.unidade_id === this.novaUnidadeCoId && u.papel === this.novaUnidadeCoPapel
    );
    if (jaExiste) return;

    const unit = (this.painel()?.catalogos.unidades ?? []).find((u) => u.id === this.novaUnidadeCoId);
    this.formModel.unidades.push({
      unidade_id: this.novaUnidadeCoId,
      sigla: unit?.sigla,
      nome: unit?.nome,
      papel: this.novaUnidadeCoPapel,
    });
    this.novaUnidadeCoId = '';
  }

  removerUnidadeCo(idx: number): void {
    this.formModel.unidades.splice(idx, 1);
  }

  adicionarObjetivo(): void {
    if (!this.novoObjetivoId) return;
    if (this.formModel.objetivos.some((o) => o.planejamento_objetivo_id === this.novoObjetivoId)) {
      return;
    }
    const obj = (this.painel()?.catalogos.objetivos_krs ?? []).find((o) => o.id === this.novoObjetivoId);
    if (!obj) return;

    this.formModel.objetivos.push({
      planejamento_objetivo_id: obj.id,
      nome: obj.nome,
      integra_okr: obj.integra_okr,
      eixo_id: obj.eixo_tematico_id,
      eixo_nome: obj.eixo_nome,
      eixo_cor: obj.eixo_cor,
      objetivo_pai_nome: obj.objetivo_pai_nome,
      tipo_vinculo: this.novoObjetivoVinculo,
      tipo_vinculo_label:
        this.novoObjetivoVinculo === 'EXPOSICAO_KR' ? 'Ameaça / Exposição ao KR' : 'Mitigado pelo KR',
    });
    this.novoObjetivoId = '';
  }

  removerObjetivo(idx: number): void {
    this.formModel.objetivos.splice(idx, 1);
  }

  async pesquisarEntregas(): Promise<void> {
    this.buscandoEntregas.set(true);
    try {
      const lista = await firstValueFrom(
        this.api.buscarEntregasCatalogo(
          this.buscaEntregaUnidadeId || undefined,
          this.buscaEntregaTexto.trim() || undefined
        )
      );
      this.entregasCatalogo.set(lista);
    } catch {
      this.message.error('Não foi possível consultar entregas setoriais.');
    } finally {
      this.buscandoEntregas.set(false);
    }
  }

  entregaJaVinculada(entregaId: string): boolean {
    return this.formModel.entregas.some((e) => e.plano_entrega_entrega_id === entregaId);
  }

  vincularEntrega(item: EntregaCatalogoItem): void {
    if (this.entregaJaVinculada(item.id)) return;
    this.formModel.entregas.push({
      plano_entrega_entrega_id: item.id,
      plano_entrega_id: item.plano_entrega_id,
      plano_nome: item.plano_nome,
      unidade_id: item.unidade_id,
      unidade_sigla: item.unidade_sigla,
      unidade_nome: item.unidade_nome,
      descricao: item.descricao,
      progresso_esperado: item.progresso_esperado,
      progresso_realizado: item.progresso_realizado,
      data_fim: item.data_fim,
      papel: this.novoEntregaPapel,
      papel_label:
        this.novoEntregaPapel === 'MEDIDA_ADOTADA'
          ? 'Medida Adotada / Contínua'
          : 'Ação Corretiva / Planejada',
    });
  }

  removerEntrega(idx: number): void {
    this.formModel.entregas.splice(idx, 1);
  }

  adicionarProjeto(): void {
    if (!this.novoProjetoId) return;
    if (this.formModel.projetos.some((p) => p.projeto_id === this.novoProjetoId)) {
      return;
    }
    const pr = (this.painel()?.catalogos.projetos ?? []).find((p) => p.id === this.novoProjetoId);
    if (!pr) return;

    this.formModel.projetos.push({
      projeto_id: pr.id,
      nome: pr.nome,
      status: pr.status,
      progresso: pr.progresso,
      papel: this.novoProjetoPapel,
      papel_label:
        this.novoProjetoPapel === 'ESTRUTURANTE' ? 'Iniciativa Estruturante' : 'Apoio à Contingência',
    });
    this.novoProjetoId = '';
  }

  removerProjeto(idx: number): void {
    this.formModel.projetos.splice(idx, 1);
  }

  adicionarProcesso(): void {
    if (!this.novoProcessoId) return;
    if (this.formModel.processos.some((pc) => pc.cadeia_valor_processo_id === this.novoProcessoId)) {
      return;
    }
    const proc = (this.painel()?.catalogos.processos ?? []).find((p) => p.id === this.novoProcessoId);
    if (!proc) return;

    this.formModel.processos.push({
      cadeia_valor_processo_id: proc.id,
      nome: proc.nome,
      cadeia_valor_nome: proc.cadeia_valor_nome,
    });
    this.novoProcessoId = '';
  }

  removerProcesso(idx: number): void {
    this.formModel.processos.splice(idx, 1);
  }

  preencherReferenciaDiagnostico(texto: string): void {
    if (!texto) return;
    this.formModel.origem_referencia_texto = texto;
  }

  async salvarRisco(): Promise<void> {
    if (!this.formModel.titulo.trim() || !this.formModel.descricao_evento.trim()) {
      this.message.error('Informe o título e a descrição do evento ("O que é") do risco.');
      return;
    }

    this.salvando.set(true);
    try {
      const payload: RiscoPayload = {
        codigo: this.formModel.codigo.trim() || undefined,
        titulo: this.formModel.titulo.trim(),
        descricao_evento: this.formModel.descricao_evento.trim(),
        categoria: this.formModel.categoria,
        origem_diagnostico: this.formModel.origem_diagnostico,
        origem_referencia_texto: this.formModel.origem_referencia_texto.trim() || null,
        planejamento_id: this.formModel.planejamento_id || null,
        unidade_gestora_id: this.formModel.unidade_gestora_id || null,
        relevancia: this.formModel.relevancia,
        necessidade_atuacao: this.formModel.necessidade_atuacao,
        probabilidade: Number(this.formModel.probabilidade) || 3,
        impacto: Number(this.formModel.impacto) || 3,
        nivel_residual: this.formModel.nivel_residual,
        status: this.formModel.status,
        proxima_revisao_em: this.formModel.proxima_revisao_em || null,
        numero_processo_sei: this.formModel.numero_processo_sei.trim() || null,
        fatores: this.formModel.fatores.filter((f) => f.titulo.trim() !== ''),
        consequencias: this.formModel.consequencias.filter((c) => c.titulo.trim() !== ''),
        medidas_adotadas: this.formModel.medidas_adotadas.filter((m) => m.titulo.trim() !== ''),
        providencias_sugeridas: this.formModel.providencias_sugeridas.filter((p) => p.titulo.trim() !== ''),
        contingencias: this.formModel.contingencias.filter(
          (cg) => cg.titulo.trim() !== '' && cg.gatilho.trim() !== '' && cg.acao_contingencial.trim() !== ''
        ),
        unidades: this.formModel.unidades,
        objetivos: this.formModel.objetivos,
        entregas: this.formModel.entregas,
        projetos: this.formModel.projetos,
        processos: this.formModel.processos,
      };

      const salvo = this.formModel.id
        ? await firstValueFrom(this.api.atualizarRisco(this.formModel.id, payload))
        : await firstValueFrom(this.api.criarRisco(payload));

      this.modalFormAberta.set(false);
      this.riscoSelecionado.set(salvo);
      this.message.success('Risco institucional salvo com sucesso.');
      await this.carregarPainel(true);
    } catch {
      this.message.error('Não foi possível salvar o risco institucional.');
    } finally {
      this.salvando.set(false);
    }
  }

  async excluirRisco(risco: RiscoItem): Promise<void> {
    if (!window.confirm(`Deseja excluir o risco ${risco.codigo} — ${risco.titulo}?`)) {
      return;
    }

    this.salvando.set(true);
    try {
      await firstValueFrom(this.api.excluirRisco(risco.id));
      if (this.riscoSelecionado()?.id === risco.id) {
        this.riscoSelecionado.set(null);
      }
      this.message.success('Risco institucional excluído.');
      await this.carregarPainel(false);
    } catch {
      this.message.error('Não foi possível excluir o risco institucional.');
    } finally {
      this.salvando.set(false);
    }
  }

  abrirModalRevisao(risco: RiscoItem): void {
    this.riscoSelecionado.set(risco);
    this.revisaoModel = {
      relevancia: risco.relevancia,
      necessidade_atuacao: risco.necessidade_atuacao,
      probabilidade: risco.probabilidade,
      impacto: risco.impacto,
      nivel_residual: risco.nivel_residual,
      status_risco: risco.status,
      proxima_revisao_em: risco.proxima_revisao_em ?? '',
      parecer_ciclo: '',
    };
    this.modalRevisaoAberta.set(true);
  }

  async salvarRevisao(): Promise<void> {
    const risco = this.riscoSelecionado();
    if (!risco) return;

    this.salvando.set(true);
    try {
      const atualizado = await firstValueFrom(this.api.registrarRevisao(risco.id, this.revisaoModel));
      this.riscoSelecionado.set(atualizado);
      this.modalRevisaoAberta.set(false);
      this.abaFicha.set('REVISOES');
      this.message.success('Reavaliação registrada no histórico do risco.');
      await this.carregarPainel(true);
    } catch {
      this.message.error('Falha ao registrar reavaliação do risco.');
    } finally {
      this.salvando.set(false);
    }
  }

  async alterarStatusContingencia(risco: RiscoItem, contingencia: RiscoContingenciaItem, status: StatusContingencia): Promise<void> {
    if (!contingencia.id) return;
    let obs: string | null = null;
    if (status === 'ACIONADO') {
      const informado = window.prompt('Observação para acionamento do plano de contingência (opcional):', '');
      if (informado === null) return;
      obs = informado;
    }

    this.salvando.set(true);
    try {
      const atualizado = await firstValueFrom(
        this.api.atualizarContingencia(risco.id, contingencia.id, { status, observacao_acionamento: obs })
      );
      this.riscoSelecionado.set(atualizado);
      this.message.success('Status da contingência atualizado.');
      await this.carregarPainel(true);
    } catch {
      this.message.error('Não foi possível atualizar a contingência.');
    } finally {
      this.salvando.set(false);
    }
  }

  abrirModalIncidente(risco: RiscoItem): void {
    this.riscoSelecionado.set(risco);
    this.incidenteModel = {
      data_ocorrencia: new Date().toISOString().slice(0, 10),
      contingencia_id: '',
      descricao: '',
      impacto_real: '',
    };
    this.modalIncidenteAberta.set(true);
  }

  async salvarIncidente(): Promise<void> {
    const risco = this.riscoSelecionado();
    if (!risco || !this.incidenteModel.descricao.trim()) {
      this.message.error('Descreva a ocorrência do incidente.');
      return;
    }

    this.salvando.set(true);
    try {
      const atualizado = await firstValueFrom(
        this.api.registrarIncidente(risco.id, {
          data_ocorrencia: this.incidenteModel.data_ocorrencia,
          contingencia_id: this.incidenteModel.contingencia_id || null,
          descricao: this.incidenteModel.descricao.trim(),
          impacto_real: this.incidenteModel.impacto_real.trim() || null,
        })
      );
      this.riscoSelecionado.set(atualizado);
      this.modalIncidenteAberta.set(false);
      this.abaFicha.set('CONTINGENCIAS');
      this.message.success('Incidente registrado com sucesso.');
      await this.carregarPainel(true);
    } catch {
      this.message.error('Falha ao registrar incidente.');
    } finally {
      this.salvando.set(false);
    }
  }

  abrirModalConverterMedida(risco: RiscoItem, medida: RiscoMedidaItem): void {
    this.riscoSelecionado.set(risco);
    this.medidaParaConverter.set(medida);
    const unidades = this.painel()?.catalogos.unidades ?? [];
    this.converterModel = {
      unidade_id: risco.unidade_gestora_id || (unidades[0]?.id ?? ''),
      data_inicio: new Date().toISOString().slice(0, 10),
      data_fim: `${new Date().getFullYear()}-12-31`,
      descricao_entrega: medida.descricao || medida.titulo,
    };
    this.modalConverterAberta.set(true);
  }

  async confirmarConverterMedida(): Promise<void> {
    const medida = this.medidaParaConverter();
    if (!medida?.id || !this.converterModel.unidade_id) {
      this.message.error('Selecione a unidade responsável por executar a ação setorial.');
      return;
    }

    this.salvando.set(true);
    try {
      const atualizado = await firstValueFrom(
        this.api.converterMedidaEmEntrega(medida.id, {
          unidade_id: this.converterModel.unidade_id,
          data_inicio: this.converterModel.data_inicio || null,
          data_fim: this.converterModel.data_fim || null,
          descricao_entrega: this.converterModel.descricao_entrega.trim() || null,
        })
      );
      this.modalConverterAberta.set(false);
      this.riscoSelecionado.set(atualizado);
      this.abaFicha.set('ESTRATEGIA');
      this.message.success('Providência convertida em entrega setorial e vinculada ao risco.');
      await this.carregarPainel(true);
    } catch {
      this.message.error('Não foi possível converter a providência em ação setorial.');
    } finally {
      this.salvando.set(false);
    }
  }

  async exportar(formato: 'pdf' | 'docx'): Promise<void> {
    if (this.exportando() !== null) return;
    this.exportando.set(formato);
    try {
      const filtros = this.filtrosAtuais();
      const tipoDoc = this.documentoSelecionado();
      const orientacao = this.orientacaoDocumento();
      const blob = await firstValueFrom(
        formato === 'pdf'
          ? this.api.baixarPdf(filtros, tipoDoc, orientacao)
          : this.api.baixarDocx(filtros, tipoDoc, orientacao)
      );
      const unitId = this.filtroUnidadeId();
      const unitSigla = unitId
        ? (this.painel()?.catalogos.unidades.find((u) => u.id === unitId)?.sigla ?? 'unidade')
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '-')
        : 'institucional';
      const prefixo = tipoDoc === 'PLANO_CONTINGENCIAS' ? 'plano-contingencias' : 'plano-gestao-riscos';
      const url = window.URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = `${prefixo}-${unitSigla}.${formato}`;
      a.click();
      window.URL.revokeObjectURL(url);
    } catch {
      this.message.error(`Não foi possível exportar o documento em ${formato.toUpperCase()}.`);
    } finally {
      this.exportando.set(null);
    }
  }

  badgeNivelClasse(nivel: NivelRisco | string): string {
    switch (nivel) {
      case 'CRITICO':
        return 'badge-risco badge-critico';
      case 'ALTO':
        return 'badge-risco badge-alto';
      case 'MEDIO':
        return 'badge-risco badge-medio';
      default:
        return 'badge-risco badge-baixo';
    }
  }

  itensDiagnosticoDisponiveis(): { label: string; valor: string }[] {
    const pl = this.planejamentoSelecionadoNoForm();
    if (!pl) return [];
    if (this.formModel.origem_diagnostico === 'SWOT' && pl.swot) {
      return [
        { label: 'Fraquezas (SWOT)', valor: String(pl.swot['fraquezas'] ?? '').trim() },
        { label: 'Ameaças (SWOT)', valor: String(pl.swot['ameacas'] ?? '').trim() },
      ].filter((x) => x.valor !== '');
    }
    if (this.formModel.origem_diagnostico === 'PESTAL' && pl.pestal) {
      return [
        { label: 'Político', valor: String(pl.pestal['politico'] ?? '').trim() },
        { label: 'Econômico', valor: String(pl.pestal['economico'] ?? '').trim() },
        { label: 'Social', valor: String(pl.pestal['social'] ?? '').trim() },
        { label: 'Tecnológico', valor: String(pl.pestal['tecnologico'] ?? '').trim() },
        { label: 'Ambiental', valor: String(pl.pestal['ambiental'] ?? '').trim() },
        { label: 'Legal / Jurídico', valor: String(pl.pestal['legal'] ?? '').trim() },
      ].filter((x) => x.valor !== '');
    }
    return [];
  }

  private filtrosAtuais(): GestaoRiscosFiltros {
    return {
      busca: this.filtroBusca(),
      categoria: this.filtroCategoria(),
      status: this.filtroStatus(),
      unidade_id: this.filtroUnidadeId(),
      planejamento_id: this.filtroPlanejamentoId(),
      eixo_tematico_id: this.filtroEixoId(),
      planejamento_objetivo_id: this.filtroObjetivoId(),
      relevancia: this.filtroRelevancia(),
      necessidade_atuacao: this.filtroAtuacao(),
      probabilidade: this.filtroProbabilidade(),
      impacto: this.filtroImpacto(),
    };
  }

  private resetarSeletoresEstrategia(unidadePadrao = ''): void {
    this.novoObjetivoId = '';
    this.novoObjetivoVinculo = 'EXPOSICAO_KR';
    this.buscaEntregaUnidadeId = unidadePadrao;
    this.buscaEntregaTexto = '';
    this.novoEntregaPapel = 'MEDIDA_ADOTADA';
    this.entregasCatalogo.set([]);
    this.novoProjetoId = '';
    this.novoProjetoPapel = 'ESTRUTURANTE';
    this.novoProcessoId = '';
  }

  private criarFormVazio(): FormRiscoModel {
    return {
      id: null,
      codigo: '',
      titulo: '',
      descricao_evento: '',
      categoria: 'OPERACIONAL',
      origem_diagnostico: 'LIVRE',
      origem_referencia_texto: '',
      planejamento_id: '',
      unidade_gestora_id: '',
      relevancia: 'MODERADA',
      necessidade_atuacao: 'MEDIA',
      probabilidade: 3,
      impacto: 3,
      nivel_residual: 'MEDIO',
      status: 'IDENTIFICADO',
      proxima_revisao_em: '',
      numero_processo_sei: '',
      fatores: [],
      consequencias: [],
      medidas_adotadas: [],
      providencias_sugeridas: [],
      contingencias: [],
      unidades: [],
      objetivos: [],
      entregas: [],
      projetos: [],
      processos: [],
    };
  }
}
