<?php

declare(strict_types=1);

use App\V2\Calendario\CalendarioPrazoParser;
use Carbon\Carbon;

describe('CalendarioPrazoParser', function () {
    test('identifica data exata dd/mm/yyyy dentro da janela', function () {
        $res = CalendarioPrazoParser::resolverOcorrenciasNoPeriodo(
            'Entrega até 15/12/2026',
            Carbon::parse('2026-12-01'),
            Carbon::parse('2026-12-31'),
        );

        expect($res)->toHaveCount(1)
            ->and($res[0]['precisao'])->toBe('EXATA')
            ->and($res[0]['data_iso'])->toBe('2026-12-15')
            ->and($res[0]['mes_referencia'])->toBe('2026-12');
    });

    test('identifica data exata yyyy-mm-dd fora da janela como vazio', function () {
        $res = CalendarioPrazoParser::resolverOcorrenciasNoPeriodo(
            '2027-02-10',
            Carbon::parse('2026-12-01'),
            Carbon::parse('2026-12-31'),
        );

        expect($res)->toBe([]);
    });

    test('interpreta mês/ano por extenso e numérico como MES_APROXIMADO', function () {
        $extenso = CalendarioPrazoParser::resolverOcorrenciasNoPeriodo(
            'março/2027',
            Carbon::parse('2027-03-01'),
            Carbon::parse('2027-03-31'),
        );

        $numerico = CalendarioPrazoParser::resolverOcorrenciasNoPeriodo(
            '03/2027',
            Carbon::parse('2027-03-01'),
            Carbon::parse('2027-03-31'),
        );

        expect($extenso)->toHaveCount(1)
            ->and($extenso[0]['precisao'])->toBe('MES_APROXIMADO')
            ->and($extenso[0]['data_iso'])->toBeNull()
            ->and($extenso[0]['mes_referencia'])->toBe('2027-03')
            ->and($numerico)->toHaveCount(1)
            ->and($numerico[0]['mes_referencia'])->toBe('2027-03');
    });

    test('interpreta prazo em dias e faixas de dias a partir da data âncora', function () {
        $ancora = Carbon::parse('2026-12-04');

        $trinta = CalendarioPrazoParser::resolverOcorrenciasNoPeriodo(
            '30 dias para ato formal / Contínuo até 2030',
            Carbon::parse('2027-01-01'),
            Carbon::parse('2027-01-31'),
            $ancora,
        );

        $faixa = CalendarioPrazoParser::resolverOcorrenciasNoPeriodo(
            '90 a 120 dias',
            Carbon::parse('2027-04-01'),
            Carbon::parse('2027-04-30'),
            $ancora,
        );

        expect($trinta)->toHaveCount(1)
            ->and($trinta[0]['precisao'])->toBe('MES_APROXIMADO')
            ->and($trinta[0]['mes_referencia'])->toBe('2027-01')
            ->and($faixa)->toHaveCount(1)
            ->and($faixa[0]['mes_referencia'])->toBe('2027-04');
    });

    test('interpreta Imediato no mês da âncora', function () {
        $ancora = Carbon::parse('2026-12-04');

        $res = CalendarioPrazoParser::resolverOcorrenciasNoPeriodo(
            'Imediato / Contínuo 2027–2030',
            Carbon::parse('2026-12-01'),
            Carbon::parse('2026-12-31'),
            $ancora,
        );

        expect($res)->toHaveCount(1)
            ->and($res[0]['precisao'])->toBe('MES_APROXIMADO')
            ->and($res[0]['mes_referencia'])->toBe('2026-12');
    });

    test('interpreta cadência semestral e trimestral dentro dos limites anuais', function () {
        $semestral = CalendarioPrazoParser::resolverOcorrenciasNoPeriodo(
            'Semestral (2027–2030)',
            Carbon::parse('2027-06-01'),
            Carbon::parse('2027-06-30'),
            Carbon::parse('2026-12-04'),
        );

        $foraAno = CalendarioPrazoParser::resolverOcorrenciasNoPeriodo(
            'Semestral (2027–2030)',
            Carbon::parse('2026-12-01'),
            Carbon::parse('2026-12-31'),
            Carbon::parse('2026-12-04'),
        );

        $trimestral = CalendarioPrazoParser::resolverOcorrenciasNoPeriodo(
            'Trimestral até 2030',
            Carbon::parse('2026-12-01'),
            Carbon::parse('2026-12-31'),
            Carbon::parse('2026-12-04'),
        );

        expect($semestral)->toHaveCount(1)
            ->and($semestral[0]['mes_referencia'])->toBe('2027-06')
            ->and($foraAno)->toBe([])
            ->and($trimestral)->toHaveCount(1)
            ->and($trimestral[0]['mes_referencia'])->toBe('2026-12');
    });

    test('não gera ruído para prazo puramente contínuo sem cadência', function () {
        $res = CalendarioPrazoParser::resolverOcorrenciasNoPeriodo(
            'Contínuo até 2030',
            Carbon::parse('2026-12-01'),
            Carbon::parse('2026-12-31'),
            Carbon::parse('2026-12-04'),
        );

        expect($res)->toBe([]);
    });

    test('calcula corretamente o 5º dia útil do mês', function () {
        // Dezembro/2026: dia 1 é terça (1), 2 qua (2), 3 qui (3), 4 sex (4), 5 sáb, 6 dom, 7 seg (5º dia útil)
        $quinto = CalendarioPrazoParser::calcularQuintoDiaUtil(2026, 12);

        expect($quinto->format('Y-m-d'))->toBe('2026-12-07');
    });
});
