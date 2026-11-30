import { ChangeDetectorRef, Component, Input, OnChanges, SimpleChanges } from '@angular/core';
import {
  ComissaoValidacaoApiClient,
  JanelaElaboracaoItem,
} from 'src/app/modules/gestao/plano-entrega/comissao-validacao-api.client';
import { JanelaElaboracaoStatus } from 'src/app/models/planejamento-janela-elaboracao.model';
import { DialogService } from 'src/app/services/dialog.service';

@Component({
  selector: 'planejamento-janelas-elaboracao',
  templateUrl: './planejamento-janelas-elaboracao.component.html',
  standalone: false,
})
export class PlanejamentoJanelasElaboracaoComponent implements OnChanges {
  @Input() planejamentoId?: string | null;
  @Input() disabled: boolean = false;

  public carregando: boolean = false;
  public salvando: boolean = false;
  public janelas: JanelaElaboracaoItem[] = [];
  public podeGerir: boolean = false;
  public erroMensagem: string | null = null;
  public editandoId: string | null = null;
  public formVisivel: boolean = false;

  public formModel: {
    titulo: string;
    data_inicio_elaboracao: string;
    data_fim_elaboracao: string;
    data_fim_validacao: string;
    prazo_correcao_ressalvas: string;
    status: JanelaElaboracaoStatus;
    exige_validacao_comissao: boolean;
    permite_excecao: boolean;
    observacoes: string;
  } = this.novoModelo();

  constructor(
    private readonly api: ComissaoValidacaoApiClient,
    private readonly dialog: DialogService,
    private readonly cdRef: ChangeDetectorRef
  ) {}

  ngOnChanges(changes: SimpleChanges): void {
    if (changes['planejamentoId'] && this.planejamentoId) {
      this.carregar();
    }
  }

  private novoModelo() {
    const hoje = new Date();
    const daqui30 = new Date(hoje.getTime() + 30 * 86400000);
    const daqui45 = new Date(hoje.getTime() + 45 * 86400000);
    const daqui60 = new Date(hoje.getTime() + 60 * 86400000);
    const fmt = (d: Date) => d.toISOString().slice(0, 10);
    return {
      titulo: `Elaboração Setorial (${hoje.getFullYear()})`,
      data_inicio_elaboracao: fmt(hoje),
      data_fim_elaboracao: fmt(daqui30),
      data_fim_validacao: fmt(daqui45),
      prazo_correcao_ressalvas: fmt(daqui60),
      status: 'ABERTA' as JanelaElaboracaoStatus,
      exige_validacao_comissao: true,
      permite_excecao: false,
      observacoes: '',
    };
  }

  public carregar(): void {
    if (!this.planejamentoId) return;
    this.carregando = true;
    this.erroMensagem = null;
    this.api.janelasAtivasPorPlanejamento(this.planejamentoId).subscribe({
      next: (resp) => {
        this.janelas = resp.janelas || [];
        this.podeGerir = !!resp.permissoes?.gerir_janelas && !this.disabled;
        this.carregando = false;
        this.cdRef.detectChanges();
      },
      error: (err) => {
        this.erroMensagem = err?.error?.error || 'Não foi possível carregar as janelas de elaboração.';
        this.carregando = false;
        this.cdRef.detectChanges();
      },
    });
  }

  public novaJanela(): void {
    this.editandoId = null;
    this.formModel = this.novoModelo();
    this.formVisivel = true;
  }

  public editarJanela(j: JanelaElaboracaoItem): void {
    const toDateInput = (v?: string | Date | null) => (v ? String(v).slice(0, 10) : '');
    this.editandoId = j.id;
    this.formModel = {
      titulo: j.titulo,
      data_inicio_elaboracao: toDateInput(j.data_inicio_elaboracao),
      data_fim_elaboracao: toDateInput(j.data_fim_elaboracao),
      data_fim_validacao: toDateInput(j.data_fim_validacao),
      prazo_correcao_ressalvas: toDateInput(j.prazo_correcao_ressalvas),
      status: j.status,
      exige_validacao_comissao: !!j.exige_validacao_comissao,
      permite_excecao: !!j.permite_excecao,
      observacoes: j.observacoes || '',
    };
    this.formVisivel = true;
  }

  public cancelarFormulario(): void {
    this.formVisivel = false;
    this.editandoId = null;
  }

  public salvarJanela(): void {
    if (!this.planejamentoId || !this.formModel.titulo.trim()) {
      this.dialog.alert('Atenção', 'Informe o título da janela de elaboração.');
      return;
    }
    this.salvando = true;
    const payload: any = {
      planejamento_id: this.planejamentoId,
      titulo: this.formModel.titulo.trim(),
      data_inicio_elaboracao: `${this.formModel.data_inicio_elaboracao} 00:00:00`,
      data_fim_elaboracao: `${this.formModel.data_fim_elaboracao} 23:59:59`,
      data_fim_validacao: this.formModel.data_fim_validacao
        ? `${this.formModel.data_fim_validacao} 23:59:59`
        : null,
      prazo_correcao_ressalvas: this.formModel.prazo_correcao_ressalvas
        ? `${this.formModel.prazo_correcao_ressalvas} 23:59:59`
        : null,
      status: this.formModel.status,
      exige_validacao_comissao: this.formModel.exige_validacao_comissao,
      permite_excecao: this.formModel.permite_excecao,
      observacoes: this.formModel.observacoes || null,
    };

    const req$ = this.editandoId
      ? this.api.atualizarJanela(this.editandoId, payload)
      : this.api.criarJanela(payload);

    req$.subscribe({
      next: (janelas) => {
        this.janelas = janelas;
        this.salvando = false;
        this.formVisivel = false;
        this.editandoId = null;
        this.dialog.topAlert('Janela de elaboração salva com sucesso!', 4000);
        this.cdRef.detectChanges();
      },
      error: (err) => {
        this.salvando = false;
        this.dialog.alert('Erro', err?.error?.error || err?.message || 'Erro ao salvar janela.');
      },
    });
  }

  public alterarStatus(j: JanelaElaboracaoItem, novoStatus: JanelaElaboracaoStatus): void {
    const toDate = (v?: string | Date | null, fallbackEnd = true) =>
      v ? `${String(v).slice(0, 10)} ${fallbackEnd ? '23:59:59' : '00:00:00'}` : null;

    this.salvando = true;
    this.api
      .atualizarJanela(j.id, {
        planejamento_id: j.planejamento_id,
        titulo: j.titulo,
        data_inicio_elaboracao: toDate(j.data_inicio_elaboracao, false) as any,
        data_fim_elaboracao: toDate(j.data_fim_elaboracao, true) as any,
        data_fim_validacao: toDate(j.data_fim_validacao, true) as any,
        prazo_correcao_ressalvas: toDate(j.prazo_correcao_ressalvas, true) as any,
        status: novoStatus,
        exige_validacao_comissao: j.exige_validacao_comissao,
        permite_excecao: j.permite_excecao,
        observacoes: j.observacoes,
      })
      .subscribe({
        next: (janelas) => {
          this.janelas = janelas;
          this.salvando = false;
          this.dialog.topAlert(`Janela atualizada para ${novoStatus}.`, 3500);
          this.cdRef.detectChanges();
        },
        error: (err) => {
          this.salvando = false;
          this.dialog.alert('Erro', err?.error?.error || 'Não foi possível alterar o status da janela.');
        },
      });
  }

  public async excluirJanela(j: JanelaElaboracaoItem): Promise<void> {
    const ok = await this.dialog.confirm('Excluir janela?', `Deseja remover "${j.titulo}"?`);
    if (!ok) return;
    this.api.excluirJanela(j.id).subscribe({
      next: () => {
        this.dialog.topAlert('Janela removida.', 3000);
        this.carregar();
      },
      error: (err) => this.dialog.alert('Erro', err?.error?.error || 'Não foi possível excluir a janela.'),
    });
  }

  public statusBadgeClass(status: string): string {
    switch (status) {
      case 'ABERTA':
        return 'bg-success';
      case 'EM_ANALISE':
        return 'bg-warning text-dark';
      case 'ENCERRADA':
        return 'bg-secondary';
      default:
        return 'bg-info text-dark';
    }
  }
}
