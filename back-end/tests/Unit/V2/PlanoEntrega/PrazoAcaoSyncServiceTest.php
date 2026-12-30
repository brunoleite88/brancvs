<?php

declare(strict_types=1);

namespace Tests\Unit\V2\PlanoEntrega;

use App\V2\Calendario\CalendarioPrazoParser;
use App\V2\PlanoEntrega\Prazo\PrazoAcaoSyncService;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class PrazoAcaoSyncServiceTest extends TestCase
{
    public function testResolveDatasDoNovoPadraoSgpe2027(): void
    {
        $inicio = Carbon::create(2027, 1, 1);
        $teto = Carbon::create(2030, 12, 31);

        $this->assertSame(
            '2027-04-30',
            PrazoAcaoSyncService::resolverDataFimDoTexto('Até abr/2027 (30 dias após lançamento)', $inicio, $teto)->format('Y-m-d')
        );
        $this->assertSame(
            '2027-06-30',
            PrazoAcaoSyncService::resolverDataFimDoTexto('Até jun/2027 (90 dias após lançamento)', $inicio, $teto)->format('Y-m-d')
        );
        $this->assertSame(
            '2027-05-31',
            PrazoAcaoSyncService::resolverDataFimDoTexto('Até mai/2027 (60 dias após lançamento) para edição da portaria; manutenção mensal até 2030', $inicio, $teto)->format('Y-m-d')
        );
        $this->assertSame(
            '2027-03-31',
            PrazoAcaoSyncService::resolverDataFimDoTexto('Nota técnica até 31/03/2027; apresentação ao Governo no 1º sem/2027; acompanhamento semestral até 2030', $inicio, $teto)->format('Y-m-d')
        );
        $this->assertSame(
            '2027-09-30',
            PrazoAcaoSyncService::resolverDataFimDoTexto('Semestral — 1ª até set/2027 (180 dias após lançamento)', $inicio, $teto)->format('Y-m-d')
        );
        $this->assertSame(
            '2029-12-31',
            PrazoAcaoSyncService::resolverDataFimDoTexto('Ciclo Anual até 2029', $inicio, $teto)->format('Y-m-d')
        );
        $this->assertSame(
            '2027-12-31',
            PrazoAcaoSyncService::resolverDataFimDoTexto('Final de 2027', $inicio, $teto)->format('Y-m-d')
        );
        $this->assertSame(
            '2030-12-31',
            PrazoAcaoSyncService::resolverDataFimDoTexto('Contínuo até 2030', $inicio, $teto)->format('Y-m-d')
        );
        $this->assertSame(
            '2030-12-31',
            PrazoAcaoSyncService::resolverDataFimDoTexto('Semestral', $inicio, $teto)->format('Y-m-d')
        );
        $this->assertSame(
            '2027-06-30',
            PrazoAcaoSyncService::resolverDataFimDoTexto('1º sem/2027', $inicio, $teto)->format('Y-m-d')
        );
    }

    public function testAtualizaSegmentoPrazoPreservandoDemaisMetadados(): void
    {
        $atual = 'Prazo: 90 dias | Papel: Líder | Coexecutores: PGAAJ, TIC | Processo SEI: 2026.11103.00010';
        $novo = PrazoAcaoSyncService::atualizarSegmentoPrazoDescricaoMeta($atual, 'Até jun/2027 (90 dias após lançamento)');

        $this->assertSame(
            'Prazo: Até jun/2027 (90 dias após lançamento) | Papel: Líder | Coexecutores: PGAAJ, TIC | Processo SEI: 2026.11103.00010',
            $novo
        );

        // Para entrega manual futura sem prefixo Prazo:
        $manual = PrazoAcaoSyncService::atualizarSegmentoPrazoDescricaoMeta('Entrega de relatório técnico', '30/09/2031');
        $this->assertSame('Prazo: 30/09/2031 | Entrega de relatório técnico', $manual);

        $manualVazio = PrazoAcaoSyncService::atualizarSegmentoPrazoDescricaoMeta('', '30/09/2031');
        $this->assertSame('Prazo: 30/09/2031', $manualVazio);
    }

    public function testAtualizaEtiquetaPrazoPreservandoOutrasEtiquetas(): void
    {
        $tags = [
            ['key' => 'pilar', 'value' => '1º P: Prazo', 'icon' => 'bi-flag', 'color' => '#334155'],
            ['key' => 'prazo', 'value' => '60 dias', 'icon' => 'bi-clock', 'color' => '#334155'],
        ];

        $atualizadas = PrazoAcaoSyncService::atualizarEtiquetaPrazo($tags, 'Até mai/2027 (60 dias após lançamento)');
        $this->assertCount(2, $atualizadas);
        $this->assertSame('1º P: Prazo', $atualizadas[0]['value']);
        $this->assertSame('Até mai/2027 (60 dias após lançamento)', $atualizadas[1]['value']);

        // Entrega manual nova sem tags
        $novas = PrazoAcaoSyncService::atualizarEtiquetaPrazo([], '15/08/2031');
        $this->assertCount(1, $novas);
        $this->assertSame('prazo', $novas[0]['key']);
        $this->assertSame('15/08/2031', $novas[0]['value']);
    }

    public function testCalendarioParserPreservaMarcoInicialERecorrenciaEmPrazoComposto(): void
    {
        $ocorrencias = CalendarioPrazoParser::resolverOcorrenciasNoPeriodo(
            'Até mai/2027 (60 dias após lançamento) para edição da portaria; manutenção mensal até 2030',
            Carbon::create(2027, 5, 1),
            Carbon::create(2027, 8, 31),
            Carbon::create(2027, 1, 1)
        );

        $meses = array_column($ocorrencias, 'mes_referencia');
        $this->assertSame(['2027-05', '2027-06', '2027-07', '2027-08'], $meses);

        // Nota técnica com data exata + acompanhamento semestral
        $occSemestral = CalendarioPrazoParser::resolverOcorrenciasNoPeriodo(
            'Nota técnica até 31/03/2027; apresentação ao Governo no 1º sem/2027; acompanhamento semestral até 2030',
            Carbon::create(2027, 1, 1),
            Carbon::create(2027, 12, 31),
            Carbon::create(2027, 1, 1)
        );
        $this->assertSame(['2027-03', '2027-06', '2027-12'], array_column($occSemestral, 'mes_referencia'));
        $this->assertSame('2027-03-31', $occSemestral[0]['data_iso']);
    }
}
