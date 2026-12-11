<?php

declare(strict_types=1);

use App\V2\PainelGerencial\AlinhamentoDesempenho\DataProviders\AvaliacoesPlanoEntregaDataProvider;
use App\V2\PainelGerencial\AlinhamentoDesempenho\DataProviders\AvaliacoesPlanoTrabalhoDataProvider;
use App\V2\PainelGerencial\Conformidade\DataProviders\AvaliacaoPEDataProvider;
use App\V2\PainelGerencial\Conformidade\DataProviders\AvaliacaoPTDataProvider;
use App\V2\PainelGerencial\Conformidade\DataProviders\RegistroExecucaoPEDataProvider;
use App\V2\PainelGerencial\Conformidade\DataProviders\RegistroExecucaoPTDataProvider;
use App\V2\PainelGerencial\Projetos\ProjetosDataProvider;

describe('Painéis Gerenciais - contratos e ausência de dados fabricados', function () {

    test('segmentos dos data providers de Metas e Entregas refletem execução e delegação reais', function () {
        $refExec = new ReflectionClass(AvaliacoesPlanoEntregaDataProvider::class);
        $refDeleg = new ReflectionClass(AvaliacoesPlanoTrabalhoDataProvider::class);

        expect($refExec->getConstant('SEGMENTOS'))->toBe([
            'Concluída (100%)',
            'Em andamento (1%–99%)',
            'Não iniciada (0%)',
        ]);

        expect($refDeleg->getConstant('SEGMENTOS'))->toBe([
            'Com responsável individual',
            'Sob gestão da unidade',
        ]);
    });

    test('segmentos dos data providers de Conformidade refletem check-in, fluxo, corregedoria e prazos reais', function () {
        expect((new ReflectionClass(RegistroExecucaoPEDataProvider::class))->getConstant('SEGMENTOS'))->toBe([
            'Com check-in / concluída',
            'Sem check-in no período',
        ]);

        expect((new ReflectionClass(AvaliacaoPEDataProvider::class))->getConstant('SEGMENTOS'))->toBe([
            'Ativo / Homologado',
            'Em Homologação',
            'Concluído / Avaliado',
            'Em Elaboração',
        ]);

        expect((new ReflectionClass(RegistroExecucaoPTDataProvider::class))->getConstant('SEGMENTOS'))->toBe([
            'Assinado / Homologado',
            'Em Rascunho',
        ]);

        expect((new ReflectionClass(AvaliacaoPTDataProvider::class))->getConstant('SEGMENTOS'))->toBe([
            'Concluída (100%)',
            'No prazo',
            'Atrasada',
        ]);
    });

    test('ProjetosDataProvider normaliza status real de projetos com prioridade sobre texto SGPE', function () {
        $ref = new ReflectionClass(ProjetosDataProvider::class);
        $provider = $ref->newInstanceWithoutConstructor();
        $method = $ref->getMethod('normalizarStatusCodigo');
        $method->setAccessible(true);

        expect($method->invoke($provider, 'INICIADO', 'Em Elaboração'))->toBe('EXECUCAO');
        expect($method->invoke($provider, 'CONCLUIDO', '100% Espelhado nas 41 Planilhas'))->toBe('CONCLUIDO');
        expect($method->invoke($provider, 'PLANEJADO', 'Em Validação'))->toBe('PLANEJADO');
        expect($method->invoke($provider, null, 'Em Execução Prioritária'))->toBe('EXECUCAO');
    });
});
