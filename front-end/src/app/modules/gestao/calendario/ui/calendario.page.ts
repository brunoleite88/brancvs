import { CommonModule } from '@angular/common';
import { ChangeDetectionStrategy, Component, DestroyRef, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router } from '@angular/router';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { Subscription, combineLatest } from 'rxjs';
import { NavigateService } from 'src/app/services/navigate.service';
import {
  CalendarioApiClient,
  CalendarioEscopo,
  CalendarioEvento,
  CalendarioResponse,
  CalendarioTipo,
} from '../infra/calendario-api.client';

export type CalendarioVisao = 'MES' | 'SEMANA' | 'DIA';

export interface CelulaDiaCalendario {
  dataIso: string;
  diaNumero: number;
  diaSemanaCurto: string;
  mesCurto: string;
  mesAtual: boolean;
  isHoje: boolean;
  isFimSemana: boolean;
  eventos: CalendarioEvento[];
}

@Component({
  selector: 'app-calendario-page',
  standalone: true,
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [CommonModule, FormsModule],
  templateUrl: './calendario.page.html',
  styleUrls: ['./calendario.page.scss'],
})
export class CalendarioPage implements OnInit {
  private readonly api = inject(CalendarioApiClient);
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);
  private readonly go = inject(NavigateService);
  private readonly destroyRef = inject(DestroyRef);

  readonly diasSemana = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
  private readonly nomesMeses = [
    'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho',
    'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro',
  ];
  private readonly nomesMesesCurtos = [
    'Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun',
    'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez',
  ];
  private readonly nomesDiasCompletos = [
    'Domingo', 'Segunda-feira', 'Terça-feira', 'Quarta-feira',
    'Quinta-feira', 'Sexta-feira', 'Sábado',
  ];

  readonly tiposDisponiveis: Array<{ key: CalendarioTipo; label: string }> = [
    { key: 'ACAO', label: 'Ações Setoriais' },
    { key: 'PROJETO', label: 'Projetos e Marcos' },
    { key: 'TAREFA', label: 'Tarefas' },
    { key: 'CORREGEDORIA', label: 'Corregedoria' },
  ];

  readonly escopo = signal<CalendarioEscopo>('SETORIAL');
  readonly visao = signal<CalendarioVisao>('MES');
  readonly dataReferencia = signal<Date>(this.normalizarDataLocal(new Date()));

  readonly unidadeId = signal<string>('');
  readonly incluirSubordinadas = signal<boolean>(false);
  readonly busca = signal<string>('');
  readonly tipoFiltro = signal<'TODOS' | CalendarioTipo>('TODOS');
  readonly filtroVisivel = signal<boolean>(true);

  readonly faixaAproximadosAberta = signal<boolean>(true);
  readonly mostrarTodosAproximados = signal<boolean>(false);

  readonly carregando = signal<boolean>(false);
  readonly erroMensagem = signal<string | null>(null);
  readonly dados = signal<CalendarioResponse | null>(null);
  readonly eventoDetalhe = signal<CalendarioEvento | null>(null);

  private readonly hojeIso = this.formatarIso(new Date());
  private reqSub?: Subscription;

  readonly janelaAtual = computed<{ inicio: Date; fim: Date; inicioIso: string; fimIso: string }>(() => {
    const ref = this.dataReferencia();
    const modo = this.visao();

    if (modo === 'DIA') {
      const d = this.normalizarDataLocal(ref);
      const iso = this.formatarIso(d);
      return { inicio: d, fim: d, inicioIso: iso, fimIso: iso };
    }

    if (modo === 'SEMANA') {
      const inicio = this.inicioSemana(ref);
      const fim = this.adicionarDias(inicio, 6);
      return { inicio, fim, inicioIso: this.formatarIso(inicio), fimIso: this.formatarIso(fim) };
    }

    // MES: busca toda a grade visível (domingo da 1ª semana até sábado da última)
    const primeiroMes = new Date(ref.getFullYear(), ref.getMonth(), 1);
    const ultimoMes = new Date(ref.getFullYear(), ref.getMonth() + 1, 0);
    const inicio = this.inicioSemana(primeiroMes);
    const fim = this.adicionarDias(this.inicioSemana(ultimoMes), 6);
    return { inicio, fim, inicioIso: this.formatarIso(inicio), fimIso: this.formatarIso(fim) };
  });

  readonly tituloPeriodo = computed<string>(() => {
    const ref = this.dataReferencia();
    const modo = this.visao();
    if (modo === 'MES') {
      return `${this.nomesMeses[ref.getMonth()]} de ${ref.getFullYear()}`;
    }
    if (modo === 'SEMANA') {
      const { inicio, fim } = this.janelaAtual();
      return `${this.formatarBr(inicio)} a ${this.formatarBr(fim)}`;
    }
    return `${this.nomesDiasCompletos[ref.getDay()]}, ${ref.getDate()} de ${this.nomesMeses[ref.getMonth()]} de ${ref.getFullYear()}`;
  });

  readonly eventosPorDia = computed<Map<string, CalendarioEvento[]>>(() => {
    const mapa = new Map<string, CalendarioEvento[]>();
    for (const ev of this.dados()?.eventos ?? []) {
      if (ev.precisao !== 'EXATA' || !ev.data_iso) continue;
      const lista = mapa.get(ev.data_iso) ?? [];
      lista.push(ev);
      mapa.set(ev.data_iso, lista);
    }
    return mapa;
  });

  readonly mesesVisiveisChaves = computed<Set<string>>(() => {
    const modo = this.visao();
    const ref = this.dataReferencia();
    const set = new Set<string>();
    if (modo === 'MES' || modo === 'DIA') {
      set.add(`${ref.getFullYear()}-${String(ref.getMonth() + 1).padStart(2, '0')}`);
      return set;
    }
    const { inicio, fim } = this.janelaAtual();
    set.add(`${inicio.getFullYear()}-${String(inicio.getMonth() + 1).padStart(2, '0')}`);
    set.add(`${fim.getFullYear()}-${String(fim.getMonth() + 1).padStart(2, '0')}`);
    return set;
  });

  readonly rotuloMesesAproximados = computed<string>(() => {
    const chaves = Array.from(this.mesesVisiveisChaves()).sort();
    return chaves
      .map((c) => {
        const [ano, mes] = c.split('-').map(Number);
        return `${this.nomesMesesCurtos[(mes || 1) - 1]}/${ano}`;
      })
      .join(' e ');
  });

  readonly eventosMesAproximado = computed<CalendarioEvento[]>(() => {
    const meses = this.mesesVisiveisChaves();
    return (this.dados()?.eventos ?? []).filter(
      (ev) => ev.precisao === 'MES_APROXIMADO' && meses.has(ev.mes_referencia)
    );
  });

  readonly eventosAproximadosVisiveis = computed<CalendarioEvento[]>(() => {
    const todos = this.eventosMesAproximado();
    return this.mostrarTodosAproximados() ? todos : todos.slice(0, 8);
  });

  readonly celulasMes = computed<CelulaDiaCalendario[]>(() => {
    const { inicio, fim } = this.janelaAtual();
    const mesRef = this.dataReferencia().getMonth();
    const mapa = this.eventosPorDia();
    const celulas: CelulaDiaCalendario[] = [];

    let cursor = this.normalizarDataLocal(inicio);
    while (cursor <= fim) {
      const iso = this.formatarIso(cursor);
      celulas.push({
        dataIso: iso,
        diaNumero: cursor.getDate(),
        diaSemanaCurto: this.diasSemana[cursor.getDay()],
        mesCurto: this.nomesMesesCurtos[cursor.getMonth()],
        mesAtual: cursor.getMonth() === mesRef,
        isHoje: iso === this.hojeIso,
        isFimSemana: cursor.getDay() === 0 || cursor.getDay() === 6,
        eventos: mapa.get(iso) ?? [],
      });
      cursor = this.adicionarDias(cursor, 1);
    }

    return celulas;
  });

  readonly celulasSemana = computed<CelulaDiaCalendario[]>(() => {
    const inicio = this.inicioSemana(this.dataReferencia());
    const mapa = this.eventosPorDia();
    const celulas: CelulaDiaCalendario[] = [];

    for (let i = 0; i < 7; i++) {
      const d = this.adicionarDias(inicio, i);
      const iso = this.formatarIso(d);
      celulas.push({
        dataIso: iso,
        diaNumero: d.getDate(),
        diaSemanaCurto: this.diasSemana[d.getDay()],
        mesCurto: this.nomesMesesCurtos[d.getMonth()],
        mesAtual: true,
        isHoje: iso === this.hojeIso,
        isFimSemana: d.getDay() === 0 || d.getDay() === 6,
        eventos: mapa.get(iso) ?? [],
      });
    }

    return celulas;
  });

  readonly eventosDoDiaSelecionado = computed<CalendarioEvento[]>(() => {
    const iso = this.formatarIso(this.dataReferencia());
    return this.eventosPorDia().get(iso) ?? [];
  });

  ngOnInit(): void {
    combineLatest([this.route.data, this.route.queryParamMap])
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe(([data, params]) => {
        const escopoParam = (params.get('escopo') || data['escopo'] || 'SETORIAL').toUpperCase();
        const novoEscopo: CalendarioEscopo = escopoParam === 'INDIVIDUAL' ? 'INDIVIDUAL' : 'SETORIAL';
        this.escopo.set(novoEscopo);

        const unidadeParam = params.get('unidade_id');
        if (unidadeParam) {
          this.unidadeId.set(unidadeParam);
        }

        const visaoParam = (params.get('visao') || '').toUpperCase();
        if (visaoParam === 'MES' || visaoParam === 'SEMANA' || visaoParam === 'DIA') {
          this.visao.set(visaoParam);
        }

        const dataParam = params.get('data');
        if (dataParam && /^\d{4}-\d{2}-\d{2}$/.test(dataParam)) {
          const [y, m, d] = dataParam.split('-').map(Number);
          this.dataReferencia.set(new Date(y, m - 1, d));
        }

        this.carregar();
      });
  }

  carregar(): void {
    const { inicioIso, fimIso } = this.janelaAtual();
    this.reqSub?.unsubscribe();
    this.carregando.set(true);
    this.erroMensagem.set(null);

    const tipo = this.tipoFiltro();
    const tipos: CalendarioTipo[] = tipo === 'TODOS'
      ? ['ACAO', 'PROJETO', 'TAREFA', 'CORREGEDORIA']
      : [tipo];

    this.reqSub = this.api
      .obterCalendario({
        escopo: this.escopo(),
        data_inicio: inicioIso,
        data_fim: fimIso,
        unidade_id: this.escopo() === 'SETORIAL' ? (this.unidadeId() || undefined) : undefined,
        incluir_subordinadas: this.escopo() === 'SETORIAL' && this.incluirSubordinadas(),
        tipos,
        busca: this.busca(),
      })
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (resp) => {
          this.dados.set(resp);
          if (resp.escopo === 'SETORIAL' && resp.unidade_selecionada_id && !this.unidadeId()) {
            this.unidadeId.set(resp.unidade_selecionada_id);
          }
          this.carregando.set(false);
        },
        error: (err) => {
          const msg = err?.error?.error || err?.message || 'Falha ao carregar eventos do calendário.';
          this.erroMensagem.set(msg);
          this.carregando.set(false);
        },
      });
  }

  definirEscopo(novo: CalendarioEscopo): void {
    if (this.escopo() === novo) return;
    this.escopo.set(novo);
    this.mostrarTodosAproximados.set(false);
    this.carregar();
  }

  definirVisao(nova: CalendarioVisao): void {
    if (this.visao() === nova) return;
    this.visao.set(nova);
    this.mostrarTodosAproximados.set(false);
    this.carregar();
  }

  navegarPeriodo(delta: number): void {
    const ref = this.dataReferencia();
    const modo = this.visao();
    if (modo === 'MES') {
      this.dataReferencia.set(new Date(ref.getFullYear(), ref.getMonth() + delta, 1));
    } else if (modo === 'SEMANA') {
      this.dataReferencia.set(this.adicionarDias(ref, delta * 7));
    } else {
      this.dataReferencia.set(this.adicionarDias(ref, delta));
    }
    this.mostrarTodosAproximados.set(false);
    this.carregar();
  }

  irParaHoje(): void {
    this.dataReferencia.set(this.normalizarDataLocal(new Date()));
    this.mostrarTodosAproximados.set(false);
    this.carregar();
  }

  abrirDia(dataIso: string): void {
    const [y, m, d] = dataIso.split('-').map(Number);
    this.dataReferencia.set(new Date(y, m - 1, d));
    this.visao.set('DIA');
    this.carregar();
  }

  onTipoFiltroChange(valor: 'TODOS' | CalendarioTipo): void {
    this.tipoFiltro.set(valor);
    this.carregar();
  }

  onUnidadeChange(valor: string): void {
    this.unidadeId.set(valor);
    this.carregar();
  }

  onSubordinadasChange(valor: boolean): void {
    this.incluirSubordinadas.set(valor);
    this.carregar();
  }

  limparFiltros(): void {
    this.busca.set('');
    this.incluirSubordinadas.set(false);
    this.tipoFiltro.set('TODOS');
    this.carregar();
  }

  abrirNovaTarefa(): void {
    this.go.navigate(
      { route: ['gestao', 'atividade', 'new'] },
      {
        modal: true,
        modalClose: () => this.carregar(),
      }
    );
  }

  abrirDetalhe(evento: CalendarioEvento, ev?: Event): void {
    ev?.stopPropagation();
    this.eventoDetalhe.set(evento);
  }

  fecharDetalhe(): void {
    this.eventoDetalhe.set(null);
  }

  irParaOrigem(evento: CalendarioEvento): void {
    this.fecharDetalhe();
    if (!evento.rota?.length) return;
    this.router.navigate(evento.rota, {
      queryParams: evento.query_params && Object.keys(evento.query_params).length ? evento.query_params : undefined,
    });
  }

  rotuloAcaoOrigem(evento: CalendarioEvento): string {
    switch (evento.tipo) {
      case 'ACAO':
        return 'Abrir na Execução / Check-in';
      case 'PROJETO':
        return 'Abrir Projetos Estruturantes';
      case 'TAREFA':
        return 'Abrir Lista de Tarefas';
      case 'CORREGEDORIA':
        return 'Abrir Relatório Mensal';
    }
  }

  classeTipo(tipo: CalendarioTipo): string {
    switch (tipo) {
      case 'ACAO':
        return 'cal-tipo-acao';
      case 'PROJETO':
        return 'cal-tipo-projeto';
      case 'TAREFA':
        return 'cal-tipo-tarefa';
      case 'CORREGEDORIA':
        return 'cal-tipo-corregedoria';
    }
  }

  private normalizarDataLocal(data: Date): Date {
    return new Date(data.getFullYear(), data.getMonth(), data.getDate());
  }

  private inicioSemana(data: Date): Date {
    const d = this.normalizarDataLocal(data);
    d.setDate(d.getDate() - d.getDay());
    return d;
  }

  private adicionarDias(data: Date, dias: number): Date {
    const d = this.normalizarDataLocal(data);
    d.setDate(d.getDate() + dias);
    return d;
  }

  private formatarIso(data: Date): string {
    const y = data.getFullYear();
    const m = String(data.getMonth() + 1).padStart(2, '0');
    const d = String(data.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
  }

  private formatarBr(data: Date): string {
    const d = String(data.getDate()).padStart(2, '0');
    const m = String(data.getMonth() + 1).padStart(2, '0');
    return `${d}/${m}/${data.getFullYear()}`;
  }
}
