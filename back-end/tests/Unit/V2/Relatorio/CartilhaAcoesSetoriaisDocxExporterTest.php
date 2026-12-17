<?php

declare(strict_types=1);

use App\Exceptions\ServerException;
use App\Models\Perfil;
use App\Models\Unidade;
use App\Models\UnidadeIntegrante;
use App\Models\Usuario;
use App\Repository\UnidadeRepository;
use App\V2\Relatorio\CartilhaAcoesSetoriais\CartilhaAcoesSetoriaisAuthorization;
use App\V2\Relatorio\CartilhaAcoesSetoriais\CartilhaAcoesSetoriaisDataProvider;
use App\V2\Relatorio\CartilhaAcoesSetoriais\CartilhaAcoesSetoriaisDocxExporter;
use App\V2\Relatorio\CartilhaAcoesSetoriais\CartilhaAcoesSetoriaisPdfExporter;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Tests\TestCase;

uses(TestCase::class);

function cartilhaFixture(string $orientacao = 'paisagem'): array
{
    return [
        'titulo' => 'Cartilha de Ações Setoriais',
        'subtitulo' => 'PCF – Procuradoria do Contencioso Fiscal (Ciclo 2027–2030)',
        'entidade' => [
            'nome' => 'Procuradoria Geral do Estado do Maranhão',
            'sigla' => 'PGE-MA',
            'local_emissao' => 'São Luís – MA',
        ],
        'local_emissao' => 'São Luís – MA',
        'gerado_em' => '15/12/2026 10:30',
        'ano_emissao' => '2026',
        'periodo' => '01/01/2027 a 31/12/2030',
        'ciclo' => 'Ciclo 2027–2030',
        'abrangencia_label' => 'PCF – Procuradoria do Contencioso Fiscal',
        'filtros_aplicados' => ['Orientação: ' . ($orientacao === 'retrato' ? 'Retrato (A4)' : 'Paisagem (A4)')],
        'opcoes_documento' => ['orientacao' => $orientacao],
        'apresentacao' => 'Apresentação institucional da cartilha no padrão ABNT.',
        'orientacao' => 'Os dados refletem os registros oficiais mantidos no SIGMA.',
        'fonte' => 'Fonte: PGE-MA / SIGMA (2026).',
        'unidade_raiz' => [
            'id' => 'u-pcf',
            'sigla' => 'PCF',
            'nome' => 'Procuradoria do Contencioso Fiscal',
            'gestor' => 'Rogério Belo Pires Matos',
        ],
        'capitulos' => CartilhaAcoesSetoriaisDataProvider::estruturaCapitulos(),
        'totais' => [
            'unidades' => 1,
            'planos' => 1,
            'eixos' => 1,
            'metas' => 1,
            'acoes' => 1,
            'subacoes' => 2,
            'progresso_medio' => 25.0,
        ],
        'metas_por_eixo' => [[
            'id' => 'eixo-5',
            'nome' => 'Eixo Estratégico 5 – Eficiência Processual, Resolutividade e Defesa Estratégica',
            'cor' => '#0F2B4C',
            'qtd_metas' => 1,
            'qtd_acoes' => 1,
            'metas' => [[
                'id' => 'kr-1',
                'codigo' => 'E5.O6.KR1',
                'nome' => 'Manter em zero a perda de prazos processuais peremptórios até 2030',
                'nome_completo' => '[E5.O6.KR1] KR1: Manter em zero a perda de prazos processuais peremptórios até 2030',
                'sequencia' => 45,
                'objetivo_nome' => 'O6: Garantir o tratamento tempestivo das demandas',
                'qtd_acoes' => 1,
                'unidades_siglas' => 'PCF',
                'progresso_medio' => 25.0,
            ]],
        ]],
        'unidades' => [[
            'id' => 'u-pcf',
            'sigla' => 'PCF',
            'nome' => 'Procuradoria do Contencioso Fiscal',
            'gestor' => 'Rogério Belo Pires Matos',
            'planos' => [[
                'id' => 'p-15',
                'numero' => 15,
                'nome' => 'Plano de Ação Setorial (2027–2030) - PCF',
                'data_inicio' => '01/01/2027',
                'data_fim' => '31/12/2030',
                'vigencia' => '01/01/2027 a 31/12/2030',
                'qtd_acoes' => 1,
                'acoes' => [[
                    'id' => 'a-1',
                    'kr_codigo' => 'E5.O6.KR1',
                    'kr_nome' => 'Manter em zero a perda de prazos processuais peremptórios até 2030',
                    'eixo_nome' => 'Eixo Estratégico 5',
                    'acao' => 'Implantar conferência diária de prazos sob diretriz D-3',
                    'como' => 'Realizar dupla checagem diária das intimações judiciais no PJe, TJMA e TRF1.',
                    'quando' => 'Diário até 2030',
                    'data_inicio' => '01/01/2027',
                    'data_fim' => '31/12/2030',
                    'papel' => 'Coexecutor',
                    'coexecutores' => 'CG, SDD',
                    'coexecutores_lista' => ['CG', 'SDD'],
                    'responsavel' => 'Rogério Belo Pires Matos',
                    'com_quem' => 'PCF (Coexecutor) · Coexec.: CG, SDD · Gestor: Rogério Belo Pires Matos',
                    'processo_sei' => '2026.11103.08358',
                    'pilar' => '1º P: Prazo',
                    'status_execucao' => 'Planejado (2027–2030)',
                    'progresso_realizado' => 25.0,
                    'subacoes' => [[
                        'id' => 's-1',
                        'kr_codigo' => 'E5.O6.KR1',
                        'kr_nome' => '',
                        'eixo_nome' => '',
                        'acao' => 'Auditar painel diário D-3',
                        'como' => 'Conferência matinal com registro em ata',
                        'quando' => 'Mensal',
                        'subacoes' => [],
                    ]],
                ]],
            ]],
        ]],
        'governanca_unidades' => [[
            'id' => 'u-pcf',
            'sigla' => 'PCF',
            'nome' => 'Procuradoria do Contencioso Fiscal',
            'gestor' => 'Rogério Belo Pires Matos',
            'qtd_metas' => 1,
            'qtd_acoes' => 1,
            'progresso_medio' => 25.0,
            'coexecutores' => 'CG, SDD',
        ]],
    ];
}

test('gera cartilha ABNT em DOCX (paisagem e retrato) idêntica ao padrão do Documento Final', function (string $orientacao) {
    $path = (new CartilhaAcoesSetoriaisDocxExporter())->exportToTempFile(cartilhaFixture($orientacao));

    try {
        $zip = new ZipArchive();
        expect($zip->open($path))->toBeTrue();

        foreach ([
            '[Content_Types].xml',
            '_rels/.rels',
            'word/_rels/document.xml.rels',
            'word/document.xml',
            'word/styles.xml',
            'word/settings.xml',
            'word/header_abnt.xml',
            'word/header_vazio.xml',
        ] as $part) {
            $content = $zip->getFromName($part);
            expect($content)->toBeString()->not->toBeEmpty();
            expect((new DOMDocument())->loadXML($content))->toBeTrue();
        }

        $document = (string) $zip->getFromName('word/document.xml');
        $headerVazio = (string) $zip->getFromName('word/header_vazio.xml');
        $headerAbnt = (string) $zip->getFromName('word/header_abnt.xml');
        $styles = (string) $zip->getFromName('word/styles.xml');
        $zip->close();

        expect($headerVazio)->toContain('w:sz w:val="2"');
        expect($headerAbnt)->toContain(' PAGE ')->toContain('w:jc w:val="right"');
        expect($styles)->toContain('w:styleId="ChapterDividerTitle"')->toContain('w:styleId="TOC1"')->toContain('w:leader="dot"');

        expect($document)
            ->toContain('FICHA TÉCNICA DA CARTILHA DE AÇÕES SETORIAIS')
            ->toContain('<w:pgNumType w:start="0"/>')
            ->toContain('TOC \o "1-2" \h \z \u')
            ->toContain('CAPÍTULO 01')
            ->toContain('1 METAS PACTUADAS')
            ->toContain('CAPÍTULO 02')
            ->toContain('2 AÇÕES E SUBAÇÕES SUGERIDAS')
            ->toContain('E5.O6.KR1')
            ->toContain('Implantar conferência diária de prazos sob diretriz D-3')
            ->toContain('Auditar painel diário D-3')
            ->toContain('Diário até 2030')
            ->toContain('PCF (Coexecutor)')
            ->toContain('w:fill="0F2B4C"')
            ->toContain('w:color="6C90B8"')
            ->toContain('w:headerReference w:type="default" r:id="rId2"')
            ->toContain('w:headerReference w:type="default" r:id="rId5"')
            ->toContain('1 meta · 1 ação')
            ->toContain('1 plano em 1 unidade')
            ->toContain('<w:hyperlink w:anchor="kr_e5_o6_kr1"')
            ->toContain('w:name="kr_e5_o6_kr1"')
            ->not->toContain('Execução média:')
            ->not->toContain('Parâmetros e Filtros')
            ->not->toContain('Unidades Organizacionais Abrangidas')
            ->not->toContain('Planos de Ação Setorial Considerados')
            ->not->toContain('meta(s)')
            ->not->toContain('ação(ões)')
            ->not->toContain('<w:t xml:space="preserve">Unidades</w:t>');

        if ($orientacao === 'paisagem') {
            expect($document)
                ->toContain('w:orient="landscape"')
                ->toContain('w:trHeight w:val="2150" w:hRule="exact"')
                ->toContain('w:trHeight w:val="7450" w:hRule="exact"')
                ->toContain('w:trHeight w:val="1400" w:hRule="exact"');
        } else {
            expect($document)
                ->not->toContain('w:orient="landscape"')
                ->toContain('w:trHeight w:val="3000" w:hRule="exact"')
                ->toContain('w:trHeight w:val="11000" w:hRule="exact"')
                ->toContain('w:trHeight w:val="1800" w:hRule="exact"');
        }
    } finally {
        @unlink($path);
    }
})->with(['paisagem', 'retrato']);

test('exibe coluna Unidades na tabela de metas do DOCX quando há múltiplas unidades no escopo', function () {
    $fixture = cartilhaFixture('paisagem');
    $fixture['totais']['unidades'] = 2;
    $fixture['metas_por_eixo'][0]['metas'][0]['unidades_siglas'] = 'PCF, PGAAE';

    $path = (new CartilhaAcoesSetoriaisDocxExporter())->exportToTempFile($fixture);
    try {
        $zip = new ZipArchive();
        expect($zip->open($path))->toBeTrue();
        $document = (string) $zip->getFromName('word/document.xml');
        $zip->close();

        expect($document)
            ->toContain('<w:t xml:space="preserve">Unidades</w:t>')
            ->toContain('PCF, PGAAE');
    } finally {
        @unlink($path);
    }
});

test('faz parsing estruturado de descricao_meta com prazo, papel, coexecutores e SEI', function () {
    $repo = Mockery::mock(UnidadeRepository::class);
    $provider = new CartilhaAcoesSetoriaisDataProvider($repo);

    $parsed = $provider->parseDescricaoMeta('Prazo: Diário até 2030 | Papel: Coexecutor | Coexecutores: CG, SDD/PGAAJ | Processo SEI: 2026.11103.08358');

    expect($parsed['prazo'])->toBe('Diário até 2030');
    expect($parsed['papel'])->toBe('Coexecutor');
    expect($parsed['coexecutores'])->toBe(['CG', 'SDD', 'PGAAJ']);
    expect($parsed['sei'])->toBe('2026.11103.08358');
});

test('autorização concede escopo total à Comissão de Planejamento e bloqueia IDOR de usuário restrito', function () {
    $auth = new CartilhaAcoesSetoriaisAuthorization();
    $repo = Mockery::mock(UnidadeRepository::class);

    // Membro da Comissão de Planejamento (sigla CP)
    $unidadeCp = new Unidade(['sigla' => 'CP', 'nome' => 'Comissão de Planejamento']);
    $unidadeCp->id = 'u-cp';
    $areaCp = new UnidadeIntegrante(['unidade_id' => 'u-cp']);
    $areaCp->setRelation('unidade', $unidadeCp);

    $perfilComum = new Perfil(['nivel' => 5]);
    $perfilComum->setRelation('capacidades', new EloquentCollection());

    $usuarioCp = new Usuario();
    $usuarioCp->setRelation('perfil', $perfilComum);
    $usuarioCp->setRelation('areasTrabalho', new EloquentCollection([$areaCp]));

    expect($auth->podeConsultar($usuarioCp))->toBeTrue();
    expect($auth->temEscopoTotal($usuarioCp))->toBeTrue();
    expect($auth->unidadesPermitidasIds($usuarioCp, $repo))->toBeNull();
    // Não lança exceção ao consultar qualquer unidade
    $auth->validarAcessoUnidade($usuarioCp, 'u-outra-unidade', $repo);

    // Usuário restrito vinculado apenas à PCF
    $unidadePcf = new Unidade(['sigla' => 'PCF', 'nome' => 'Procuradoria do Contencioso Fiscal']);
    $unidadePcf->id = 'u-pcf';
    $areaPcf = new UnidadeIntegrante(['unidade_id' => 'u-pcf']);
    $areaPcf->setRelation('unidade', $unidadePcf);
    $areaPcf->setRelation('atribuicoes', new EloquentCollection());

    $usuarioComum = new Usuario();
    $usuarioComum->setRelation('perfil', $perfilComum);
    $usuarioComum->setRelation('areasTrabalho', new EloquentCollection([$areaPcf]));

    expect($auth->temEscopoTotal($usuarioComum))->toBeFalse();
    expect($auth->unidadesPermitidasIds($usuarioComum, $repo))->toBe(['u-pcf']);

    // Pode consultar a própria unidade
    $auth->validarAcessoUnidade($usuarioComum, 'u-pcf', $repo);

    // Deve bloquear tentativa de acessar outra unidade (IDOR)
    expect(fn () => $auth->validarAcessoUnidade($usuarioComum, 'u-pgaae', $repo))
        ->toThrow(ServerException::class);
});

test('gera PDF da cartilha com links clicáveis na coluna Ações apontando para a página exata da meta no Capítulo 2', function () {
    $pdfBytes = (new CartilhaAcoesSetoriaisPdfExporter())->render(cartilhaFixture('paisagem'));

    expect(substr($pdfBytes, 0, 5))->toBe('%PDF-')
        ->and($pdfBytes)->toContain('/Subtype /Link')
        ->and($pdfBytes)->toContain('/S /GoTo')
        ->and($pdfBytes)->toMatch('/\/S \/GoTo\s+\/D\s+\d+\s+0\s+R/');
});
