<?php

declare(strict_types=1);

namespace App\V2\Relatorio\DocumentoPlanejamento;

use App\V2\GestaoRiscos\GestaoRiscosCatalogos;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Consolida todos os dados reais do Planejamento selecionado para exibição, PDF e DOCX.
 */
class DocumentoPlanejamentoDataProvider
{
    private const PESTAL_DIMENSOES = [
        'politico' => 'Político',
        'economico' => 'Econômico',
        'social' => 'Social',
        'tecnologico' => 'Tecnológico',
        'ambiental' => 'Ambiental',
        'legal' => 'Legal / Jurídico',
    ];

    public function listarPlanosDisponiveis(): array
    {
        $rows = DB::connection('tenant')->table('planejamentos as p')
            ->join('entidades as e', 'e.id', '=', 'p.entidade_id')
            ->leftJoin('unidades as u', 'u.id', '=', 'p.unidade_id')
            ->whereNull('p.deleted_at')
            ->orderByRaw('CASE WHEN p.data_arquivamento IS NULL THEN 0 ELSE 1 END ASC')
            ->orderByDesc('p.data_inicio')
            ->orderBy('p.nome')
            ->get([
                'p.id',
                'p.nome',
                'p.data_inicio',
                'p.data_fim',
                'p.data_arquivamento',
                'e.nome as entidade_nome',
                'e.sigla as entidade_sigla',
                'u.nome as unidade_nome',
                'u.sigla as unidade_sigla',
            ]);

        $hoje = now();

        return $rows->map(function (object $row) use ($hoje) {
            $situacao = $this->resolverSituacaoCiclo($row, $hoje);

            return [
                'id' => $row->id,
                'nome' => $row->nome,
                'data_inicio' => $this->formatarDataIso($row->data_inicio),
                'data_fim' => $this->formatarDataIso($row->data_fim),
                'periodo_formatado' => $this->formatarPeriodo($row->data_inicio, $row->data_fim),
                'arquivado' => !empty($row->data_arquivamento),
                'vigente' => $situacao === 'Vigente',
                'situacao_ciclo' => $situacao,
                'entidade_nome' => $row->entidade_nome,
                'entidade_sigla' => $row->entidade_sigla,
                'unidade_nome' => $row->unidade_nome,
                'unidade_sigla' => $row->unidade_sigla,
            ];
        })->values()->all();
    }

    public function getDocumento(string $planejamentoId, array $opcoes = []): ?array
    {
        $plano = DB::connection('tenant')->table('planejamentos as p')
            ->join('entidades as e', 'e.id', '=', 'p.entidade_id')
            ->leftJoin('cidades as cid', 'cid.id', '=', 'e.cidade_id')
            ->leftJoin('unidades as u', 'u.id', '=', 'p.unidade_id')
            ->leftJoin('planejamentos as ps', 'ps.id', '=', 'p.planejamento_superior_id')
            ->where('p.id', $planejamentoId)
            ->whereNull('p.deleted_at')
            ->first([
                'p.*',
                'e.nome as entidade_nome',
                'e.sigla as entidade_sigla',
                'e.abrangencia as entidade_abrangencia',
                'e.uf as entidade_uf',
                'cid.nome as cidade_nome',
                'cid.uf as cidade_uf',
                'u.nome as unidade_nome',
                'u.sigla as unidade_sigla',
                'ps.nome as planejamento_superior_nome',
            ]);

        if ($plano === null) {
            return null;
        }

        $hoje = now();
        $incluirSwot = (bool) ($opcoes['incluir_swot'] ?? true);
        $incluirPestal = (bool) ($opcoes['incluir_pestal'] ?? true);
        $incluirObjetivosMetas = (bool) ($opcoes['incluir_objetivos_metas'] ?? true);
        $incluirPlanosAcao = (bool) ($opcoes['incluir_planos_acao'] ?? true);
        $incluirProjetosEstruturantes = (bool) ($opcoes['incluir_projetos_estruturantes'] ?? true);
        $incluirRiscosEstrategicos = (bool) ($opcoes['incluir_riscos_estrategicos'] ?? true);
        $orientacaoRaw = strtolower(trim((string) ($opcoes['orientacao'] ?? 'paisagem')));
        $orientacao = in_array($orientacaoRaw, ['paisagem', 'retrato'], true)
            ? $orientacaoRaw
            : 'paisagem';

        $introducao = $this->resolverTextoEditorial(
            $plano->introducao ?? null,
            $this->gerarIntroducaoPadrao($plano)
        );
        $historico = $this->resolverTextoEditorial(
            $plano->historico ?? null,
            $this->gerarHistoricoPadrao($plano)
        );
        $infraestrutura = $this->resolverTextoEditorial(
            $plano->infraestrutura ?? null,
            $this->gerarInfraestruturaPadrao($plano)
        );
        $diagnosticoWorkshop = $this->resolverTextoEditorialOpcional($plano->diagnostico_workshop ?? null);
        $diagnosticoAlinhamento = $this->resolverTextoEditorialOpcional($plano->diagnostico_alinhamento ?? null);

        $estruturaEstrategica = $this->carregarEstruturaEstrategica($plano->id);
        $sintesePlanos = $this->carregarSintesePlanosAcao($plano->id);
        $projetosEstruturantes = $this->carregarProjetosEstruturantes(
            $plano,
            $estruturaEstrategica['codigos_kr']
        );
        $riscosEstrategicos = $incluirRiscosEstrategicos
            ? $this->carregarRiscosEstrategicos($plano->id)
            : ['resumo' => ['total_riscos' => 0, 'criticos_altos' => 0, 'atuacao_maxima' => 0, 'contingencias_alerta' => 0, 'mitigacao_media_pct' => null], 'riscos' => []];

        $cidade = trim((string) ($plano->cidade_nome ?? ''));
        $uf = trim((string) ($plano->cidade_uf ?? $plano->entidade_uf ?? ''));
        $localEmissao = $cidade !== ''
            ? ($uf !== '' ? "{$cidade} – {$uf}" : $cidade)
            : $uf;

        $opcoes = [
            'incluir_swot' => $incluirSwot,
            'incluir_pestal' => $incluirPestal,
            'incluir_objetivos_metas' => $incluirObjetivosMetas,
            'incluir_planos_acao' => $incluirPlanosAcao,
            'incluir_projetos_estruturantes' => $incluirProjetosEstruturantes,
            'incluir_riscos_estrategicos' => $incluirRiscosEstrategicos,
            'orientacao' => $orientacao,
        ];

        $tituloDocumento = !empty($plano->entidade_sigla)
            ? "Planejamento Estratégico {$plano->entidade_sigla}"
            : 'Documento Final do Planejamento Estratégico';

        $mapaImagem = $this->resolverMapaEstrategicoImagem($plano);

        return [
            'titulo_documento' => $tituloDocumento,
            'plano' => [
                'id' => $plano->id,
                'nome' => $plano->nome,
                'data_inicio' => $this->formatarDataIso($plano->data_inicio),
                'data_fim' => $this->formatarDataIso($plano->data_fim),
                'periodo_formatado' => $this->formatarPeriodo($plano->data_inicio, $plano->data_fim),
                'arquivado' => !empty($plano->data_arquivamento),
                'situacao_ciclo' => $this->resolverSituacaoCiclo($plano, $hoje),
                'entidade_nome' => $plano->entidade_nome,
                'entidade_sigla' => $plano->entidade_sigla,
                'entidade_abrangencia' => $plano->entidade_abrangencia,
                'unidade_nome' => $plano->unidade_nome,
                'unidade_sigla' => $plano->unidade_sigla,
                'planejamento_superior_nome' => $plano->planejamento_superior_nome,
                'local_emissao' => $localEmissao !== '' ? $localEmissao : 'Brasil',
                'ano_emissao' => $hoje->format('Y'),
                'gerado_em' => $hoje->format('d/m/Y H:i'),
            ],
            'opcoes' => $opcoes,
            'estrutura_capitulos' => $this->montarEstruturaCapitulos(
                $opcoes,
                $diagnosticoWorkshop !== null,
                $diagnosticoAlinhamento !== null
            ),
            'secoes' => [
                'introducao' => $introducao,
                'historico' => $historico,
                'infraestrutura' => $infraestrutura,
                'diagnostico_workshop' => $diagnosticoWorkshop,
                'diagnostico_alinhamento' => $diagnosticoAlinhamento,
                'referencial' => [
                    'missao' => trim((string) ($plano->missao ?? '')),
                    'visao' => trim((string) ($plano->visao ?? '')),
                    'valores' => $this->normalizarListaJson($plano->valores ?? null),
                    'resultados_institucionais' => $this->normalizarListaJson($plano->resultados_institucionais ?? null),
                ],
                'analises' => $this->montarAnalisesAmbientais($plano->swot ?? null, $plano->pestal ?? null),
                'mapa_estrategico' => $estruturaEstrategica['eixos'],
                'mapa_estrategico_imagem' => $mapaImagem,
                'plano_objetivos_metas' => $estruturaEstrategica['eixos'],
                'sintese_planos_acao' => $sintesePlanos,
                'projetos_estruturantes' => $projetosEstruturantes,
                'riscos_estrategicos' => $riscosEstrategicos,
            ],
            'totais' => [
                'eixos' => count($estruturaEstrategica['eixos']),
                'objetivos' => $estruturaEstrategica['total_objetivos'],
                'krs' => $estruturaEstrategica['total_krs'],
                'entregas_vinculadas' => $estruturaEstrategica['total_entregas_vinculadas'],
                'planos_acao' => $sintesePlanos['resumo']['total_planos'],
                'entregas_planos' => $sintesePlanos['resumo']['total_entregas'],
                'unidades_executoras' => $sintesePlanos['resumo']['total_unidades'],
                'projetos_estruturantes' => $projetosEstruturantes['resumo']['total_projetos'],
                'riscos_estrategicos' => $riscosEstrategicos['resumo']['total_riscos'],
            ],
        ];
    }

    private function resolverSituacaoCiclo(object $plano, Carbon $hoje): string
    {
        if (!empty($plano->data_arquivamento)) {
            return 'Arquivado';
        }
        $inicio = !empty($plano->data_inicio) ? Carbon::parse($plano->data_inicio)->startOfDay() : null;
        $fim = !empty($plano->data_fim) ? Carbon::parse($plano->data_fim)->endOfDay() : null;

        if ($inicio && $hoje->lt($inicio)) {
            return 'Planejado';
        }
        if ($fim && $hoje->gt($fim)) {
            return 'Encerrado';
        }
        return 'Vigente';
    }

    private function resolverTextoEditorialOpcional(?string $valorBanco): ?array
    {
        $textoLimpo = trim((string) ($valorBanco ?? ''));
        if ($textoLimpo === '') {
            return null;
        }
        return $this->resolverTextoEditorial($textoLimpo, '');
    }

    private function resolverMapaEstrategicoImagem(object $plano): ?array
    {
        $caminho = base_path('resources/assets/images/mapa_estrategico_pge_ma_2027_2030.png');
        if (!is_file($caminho)) {
            return null;
        }

        $sigla = strtoupper(trim((string) ($plano->entidade_sigla ?? '')));
        if ($sigla !== '' && $sigla !== 'PGE-MA') {
            return null;
        }

        return [
            'url' => 'assets/images/mapa_estrategico_pge_ma_2027_2030.png',
            'path' => $caminho,
            'alt' => 'Mapa Estratégico da PGE-MA (2027–2030)',
        ];
    }

    private function resolverTextoEditorial(?string $valorBanco, string $textoPadrao): array
    {
        $textoLimpo = trim((string) ($valorBanco ?? ''));
        $cadastrado = $textoLimpo !== '';
        $final = $cadastrado ? $textoLimpo : $textoPadrao;
        $blocos = $this->quebrarBlocosEditorial($final);

        $paragrafos = [];
        foreach ($blocos as $bloco) {
            if ($bloco['tipo'] === 'lista') {
                foreach ($bloco['itens'] as $item) {
                    $paragrafos[] = "• {$item}";
                }
            } else {
                $paragrafos[] = $bloco['texto'];
            }
        }

        return [
            'texto' => $final,
            'paragrafos' => $paragrafos,
            'blocos' => $blocos,
            'origem' => $cadastrado ? 'cadastrado' : 'default',
        ];
    }

    private function gerarIntroducaoPadrao(object $plano): string
    {
        $orgao = $plano->entidade_nome ?: 'Instituição';
        $sigla = $plano->entidade_sigla ? " ({$plano->entidade_sigla})" : '';
        $periodo = $this->formatarPeriodo($plano->data_inicio, $plano->data_fim);
        $unidade = $plano->unidade_nome ? " com abrangência na unidade {$plano->unidade_nome}" : '';

        return implode("\n\n", [
            "O presente documento consolida o {$plano->nome}, elaborado no âmbito da {$orgao}{$sigla}{$unidade}, para o horizonte temporal de {$periodo}. Sua publicação estabelece a referência oficial de alinhamento entre a estratégia institucional, os objetivos estratégicos, os resultados-chave e os planos de ação setoriais.",
            "Estruturado sob metodologia de gestão por resultados e monitoramento contínuo de entregas, este instrumento orienta a alocação prioritária de esforços, a atuação integrada das unidades finalísticas e de suporte e a transparência institucional perante a sociedade e os órgãos de controle.",
        ]);
    }

    private function gerarHistoricoPadrao(object $plano): string
    {
        $orgao = $plano->entidade_nome ?: 'Instituição';
        $sigla = $plano->entidade_sigla ?: $orgao;
        $vinculoSuperior = !empty($plano->planejamento_superior_nome)
            ? " O presente ciclo articula-se diretamente às diretrizes do planejamento superior \"{$plano->planejamento_superior_nome}\"."
            : '';

        return implode("\n\n", [
            "A trajetória de planejamento estratégico da {$orgao} reflete o amadurecimento contínuo de sua governança institucional, consolidando instrumentos de gestão orientados à segurança jurídica, eficiência administrativa, transformação digital e valorização do corpo funcional.",
            "Ao longo dos ciclos recentes, a {$sigla} avançou na padronização de fluxos, na descentralização coordenada das entregas setoriais e na integração do monitoramento de desempenho em ambiente digital único.{$vinculoSuperior}",
        ]);
    }

    private function gerarInfraestruturaPadrao(object $plano): string
    {
        $orgao = $plano->entidade_nome ?: 'Instituição';
        $sigla = $plano->entidade_sigla ? " ({$plano->entidade_sigla})" : '';

        return "A estrutura física e de atendimento da {$orgao}{$sigla} organiza-se entre a sede administrativa e suas unidades setoriais e regionais, assegurando suporte técnico, jurídico e operacional contínuo às demandas institucionais do ciclo estratégico.";
    }

    private function quebrarBlocosEditorial(string $texto): array
    {
        $partes = preg_split("/\r\n\r\n|\n\n|\r\r/", trim($texto)) ?: [];
        $blocos = [];

        foreach ($partes as $parte) {
            $parteLimpa = trim($parte);
            if ($parteLimpa === '') {
                continue;
            }
            $linhas = preg_split("/\r\n|\n|\r/", $parteLimpa) ?: [];
            $bufferTexto = [];
            $bufferItens = [];

            $descarregarTexto = function () use (&$bufferTexto, &$blocos): void {
                if (!empty($bufferTexto)) {
                    $blocos[] = [
                        'tipo' => 'paragrafo',
                        'texto' => implode(' ', $bufferTexto),
                    ];
                    $bufferTexto = [];
                }
            };

            $descarregarItens = function () use (&$bufferItens, &$blocos): void {
                if (!empty($bufferItens)) {
                    $blocos[] = [
                        'tipo' => 'lista',
                        'itens' => $bufferItens,
                    ];
                    $bufferItens = [];
                }
            };

            foreach ($linhas as $linha) {
                $l = trim($linha);
                if ($l === '') {
                    continue;
                }
                if (preg_match('/^###\s+(.+)$/u', $l, $ms)) {
                    $descarregarTexto();
                    $descarregarItens();
                    $blocos[] = [
                        'tipo' => 'subtitulo',
                        'texto' => trim($ms[1]),
                    ];
                } elseif (preg_match('/^(?:•|-|\*)\s+(.+)$/u', $l, $m)) {
                    $descarregarTexto();
                    $bufferItens[] = trim($m[1]);
                } else {
                    $descarregarItens();
                    $bufferTexto[] = $l;
                }
            }

            $descarregarTexto();
            $descarregarItens();
        }

        return $blocos;
    }

    private function normalizarListaJson(mixed $valor): array
    {
        $decoded = $this->decodificarJson($valor);
        if (!is_array($decoded)) {
            return [];
        }

        $resultado = [];
        foreach ($decoded as $item) {
            if (is_string($item)) {
                $texto = trim($item);
                if ($texto !== '') {
                    $resultado[] = $texto;
                }
                continue;
            }
            if (is_array($item)) {
                $texto = trim((string) ($item['value'] ?? $item['nome'] ?? $item['label'] ?? ''));
                if ($texto !== '') {
                    $resultado[] = $texto;
                }
            }
        }

        return $resultado;
    }

    private function montarAnalisesAmbientais(mixed $swotRaw, mixed $pestalRaw): array
    {
        $swot = $this->decodificarJson($swotRaw);
        $pestal = $this->decodificarJson($pestalRaw);

        $quadrantesSwot = [
            'forcas' => $this->montarBlocoAnalise('Forças (Ambiente Interno)', $swot['forcas'] ?? ''),
            'fraquezas' => $this->montarBlocoAnalise('Fraquezas (Ambiente Interno)', $swot['fraquezas'] ?? ''),
            'oportunidades' => $this->montarBlocoAnalise('Oportunidades (Ambiente Externo)', $swot['oportunidades'] ?? ''),
            'ameacas' => $this->montarBlocoAnalise('Ameaças (Ambiente Externo)', $swot['ameacas'] ?? ''),
        ];

        $dimensoesPestal = [];
        foreach (self::PESTAL_DIMENSOES as $chave => $rotulo) {
            $dimensoesPestal[$chave] = $this->montarBlocoAnalise($rotulo, $pestal[$chave] ?? '');
        }

        $possuiSwot = collect($quadrantesSwot)->contains(fn(array $q) => $q['texto'] !== '');
        $possuiPestal = collect($dimensoesPestal)->contains(fn(array $d) => $d['texto'] !== '');

        return [
            'swot' => $quadrantesSwot,
            'pestal' => $dimensoesPestal,
            'possui_swot' => $possuiSwot,
            'possui_pestal' => $possuiPestal,
        ];
    }

    private function montarBlocoAnalise(string $titulo, mixed $textoRaw): array
    {
        $texto = trim((string) ($textoRaw ?? ''));
        return [
            'titulo' => $titulo,
            'texto' => $texto,
            'itens' => $this->quebrarItensLista($texto),
        ];
    }

    private function quebrarItensLista(string $texto): array
    {
        if ($texto === '') {
            return [];
        }
        $linhas = preg_split("/\r\n|\n|\r/", $texto) ?: [];
        $itens = [];
        foreach ($linhas as $linha) {
            $limpa = rtrim(trim($linha), ';.');
            if ($limpa !== '') {
                $itens[] = $limpa;
            }
        }
        return $itens;
    }

    private function carregarEstruturaEstrategica(string $planejamentoId): array
    {
        $objetivos = DB::connection('tenant')->table('planejamentos_objetivos as po')
            ->leftJoin('eixos_tematicos as et', function ($join) {
                $join->on('et.id', '=', 'po.eixo_tematico_id')->whereNull('et.deleted_at');
            })
            ->leftJoin('planejamentos_tipos_objetivos as pto', 'pto.id', '=', 'po.tipo_objetivo_id')
            ->where('po.planejamento_id', $planejamentoId)
            ->whereNull('po.deleted_at')
            ->orderBy('po.sequencia')
            ->orderBy('po.nome')
            ->get([
                'po.id',
                'po.sequencia',
                'po.nome',
                'po.fundamentacao',
                'po.eixo_tematico_id',
                'po.objetivo_pai_id',
                'po.integra_okr',
                'et.nome as eixo_nome',
                'et.cor as eixo_cor',
                'et.descricao as eixo_descricao',
                'pto.nome as tipo_objetivo_nome',
            ]);

        if ($objetivos->isEmpty()) {
            return [
                'eixos' => [],
                'total_objetivos' => 0,
                'total_krs' => 0,
                'total_entregas_vinculadas' => 0,
                'codigos_kr' => [],
            ];
        }

        $objetivoIds = $objetivos->pluck('id')->all();
        $indiceEntregas = $this->carregarEntregasPorObjetivos($objetivoIds);

        $codigosKr = [];
        $porEixo = [];
        foreach ($objetivos as $item) {
            if (preg_match_all('/\[(E\d+\.O\d+\.KR\d+)\]/i', (string) $item->nome, $matches)) {
                foreach ($matches[1] as $cod) {
                    $codigosKr[strtoupper($cod)] = true;
                }
            }
            $eixoKey = $item->eixo_tematico_id ?: '__sem_eixo__';
            if (!isset($porEixo[$eixoKey])) {
                $porEixo[$eixoKey] = [
                    'id' => $item->eixo_tematico_id ?: '__sem_eixo__',
                    'nome' => $item->eixo_nome ?: 'Sem Eixo Temático Vinculado',
                    'cor' => $item->eixo_cor ?: '#1351b4',
                    'descricao' => trim((string) ($item->eixo_descricao ?? '')),
                    'menor_sequencia' => (int) ($item->sequencia ?? 9999),
                    'objetivos_raiz' => [],
                    'krs_por_pai' => [],
                ];
            }

            if ($this->ehObjetivoEstrategico($item)) {
                $porEixo[$eixoKey]['objetivos_raiz'][$item->id] = $item;
            } else {
                $paiKey = !empty($item->objetivo_pai_id) ? $item->objetivo_pai_id : '__sem_pai__';
                $porEixo[$eixoKey]['krs_por_pai'][$paiKey][] = $item;
            }
        }

        uasort($porEixo, fn(array $a, array $b) => [$a['menor_sequencia'], $a['nome']] <=> [$b['menor_sequencia'], $b['nome']]);

        $eixosFormatados = [];
        $totalObjetivos = 0;
        $totalKrs = 0;
        $entregasGlobais = [];

        foreach ($porEixo as $grupo) {
            $objetivosLista = [];
            $krsPorPai = $grupo['krs_por_pai'];
            $entregasEixo = [];
            $krsEixo = 0;

            foreach ($grupo['objetivos_raiz'] as $objId => $obj) {
                $filhos = $krsPorPai[$objId] ?? [];
                unset($krsPorPai[$objId]);
                $bloco = $this->formatarBlocoObjetivo($obj, $filhos, $indiceEntregas, $entregasEixo, $entregasGlobais);
                $objetivosLista[] = $bloco;
                $totalObjetivos++;
                $krsEixo += count($bloco['krs']);
            }

            foreach ($krsPorPai as $krsRestantes) {
                $sintetico = (object) [
                    'id' => '__sem_objetivo__',
                    'sequencia' => 0,
                    'nome' => 'Resultados-chave vinculados diretamente ao eixo',
                    'fundamentacao' => '',
                    'tipo_objetivo_nome' => null,
                ];
                $bloco = $this->formatarBlocoObjetivo($sintetico, $krsRestantes, $indiceEntregas, $entregasEixo, $entregasGlobais, false);
                $objetivosLista[] = $bloco;
                $krsEixo += count($bloco['krs']);
            }

            $totalKrs += $krsEixo;
            $eixosFormatados[] = [
                'id' => $grupo['id'],
                'nome' => $grupo['nome'],
                'cor' => $grupo['cor'],
                'descricao' => $grupo['descricao'],
                'qtd_objetivos' => count($grupo['objetivos_raiz']),
                'qtd_krs' => $krsEixo,
                'qtd_entregas' => count($entregasEixo),
                'objetivos' => $objetivosLista,
            ];
        }

        return [
            'eixos' => $eixosFormatados,
            'total_objetivos' => $totalObjetivos,
            'total_krs' => $totalKrs,
            'total_entregas_vinculadas' => count($entregasGlobais),
            'codigos_kr' => array_keys($codigosKr),
        ];
    }

    private function formatarBlocoObjetivo(
        object $obj,
        array $filhos,
        array $indiceEntregas,
        array &$entregasEixo,
        array &$entregasGlobais,
        bool $incluirProprias = true
    ): array {
        $entregasObj = $incluirProprias ? ($indiceEntregas[$obj->id]['entregas'] ?? []) : [];
        $unidadesObj = $incluirProprias ? ($indiceEntregas[$obj->id]['unidades'] ?? []) : [];
        $krs = [];

        foreach ($filhos as $kr) {
            $krEntregas = $indiceEntregas[$kr->id]['entregas'] ?? [];
            $krUnidades = $indiceEntregas[$kr->id]['unidades'] ?? [];
            $entregasObj += $krEntregas;
            $unidadesObj += $krUnidades;

            $krs[] = [
                'id' => $kr->id,
                'sequencia' => (int) ($kr->sequencia ?? 0),
                'nome' => $kr->nome,
                'fundamentacao' => $this->limparFundamentacaoRedundante($kr->fundamentacao ?? null),
                'tipo_nome' => $kr->tipo_objetivo_nome ?: 'Meta (KR)',
                'qtd_entregas' => count($krEntregas),
                'qtd_unidades' => count($krUnidades),
            ];
        }

        $entregasEixo += $entregasObj;
        $entregasGlobais += $entregasObj;

        return [
            'id' => $obj->id,
            'sequencia' => (int) ($obj->sequencia ?? 0),
            'nome' => $obj->nome,
            'fundamentacao' => $this->limparFundamentacaoRedundante($obj->fundamentacao ?? null),
            'tipo_nome' => $obj->tipo_objetivo_nome ?: 'Objetivo Estratégico',
            'qtd_entregas' => count($entregasObj),
            'qtd_unidades' => count($unidadesObj),
            'krs' => $krs,
        ];
    }

    /**
     * Remove rótulos boilerplate gerados automaticamente na carga inicial, preservando fundamentações reais.
     */
    private function limparFundamentacaoRedundante(?string $fundamentacao): string
    {
        $texto = trim((string) ($fundamentacao ?? ''));
        if ($texto === '') {
            return '';
        }
        if (preg_match('/^Objetivo\s+Estrat[eé]gico\s+vinculado\s+ao\s+E\d+\.?$/iu', $texto)) {
            return '';
        }
        if (preg_match('/^Key\s+Result\s+\[[^\]]+\]\s+da\s+PGE-MA\.?$/iu', $texto)) {
            return '';
        }
        return $texto;
    }

    private function ehObjetivoEstrategico(object $item): bool
    {
        $tipoNome = mb_strtolower((string) ($item->tipo_objetivo_nome ?? ''), 'UTF-8');
        if (str_contains($tipoNome, '(kr)') || str_contains($tipoNome, 'meta')) {
            return false;
        }
        return (int) $item->integra_okr === 0 || empty($item->objetivo_pai_id);
    }

    private function carregarEntregasPorObjetivos(array $objetivoIds): array
    {
        $links = DB::connection('tenant')->table('planos_entregas_entregas_objetivos as peeo')
            ->join('planos_entregas_entregas as pee', 'pee.id', '=', 'peeo.entrega_id')
            ->join('planos_entregas as pe', 'pe.id', '=', 'pee.plano_entrega_id')
            ->whereIn('peeo.planejamento_objetivo_id', $objetivoIds)
            ->whereNull('peeo.deleted_at')
            ->whereNull('pee.deleted_at')
            ->whereNull('pe.deleted_at')
            ->get([
                'peeo.planejamento_objetivo_id',
                'pee.id as entrega_id',
                'pe.unidade_id',
            ]);

        $mapa = [];
        foreach ($links as $row) {
            $objId = $row->planejamento_objetivo_id;
            $mapa[$objId]['entregas'][$row->entrega_id] = true;
            if (!empty($row->unidade_id)) {
                $mapa[$objId]['unidades'][$row->unidade_id] = true;
            }
        }
        return $mapa;
    }

    private function carregarSintesePlanosAcao(string $planejamentoId): array
    {
        $planos = DB::connection('tenant')->table('planos_entregas as pe')
            ->join('unidades as u', 'u.id', '=', 'pe.unidade_id')
            ->whereNull('pe.deleted_at')
            ->where(function ($query) use ($planejamentoId) {
                $query->where('pe.planejamento_id', $planejamentoId)
                    ->orWhereExists(function ($sub) use ($planejamentoId) {
                        $sub->selectRaw('1')
                            ->from('planos_entregas_entregas as pee')
                            ->join('planos_entregas_entregas_objetivos as peeo', 'peeo.entrega_id', '=', 'pee.id')
                            ->join('planejamentos_objetivos as po', 'po.id', '=', 'peeo.planejamento_objetivo_id')
                            ->whereColumn('pee.plano_entrega_id', 'pe.id')
                            ->where('po.planejamento_id', $planejamentoId)
                            ->whereNull('pee.deleted_at')
                            ->whereNull('peeo.deleted_at')
                            ->whereNull('po.deleted_at');
                    });
            })
            ->orderBy('u.sigla')
            ->orderBy('pe.nome')
            ->get([
                'pe.id',
                'pe.numero',
                'pe.nome',
                'pe.unidade_id',
                'pe.data_inicio',
                'pe.data_fim',
                'u.sigla as unidade_sigla',
                'u.nome as unidade_nome',
            ]);

        if ($planos->isEmpty()) {
            return [
                'resumo' => [
                    'total_planos' => 0,
                    'total_unidades' => 0,
                    'total_entregas' => 0,
                ],
                'planos' => [],
            ];
        }

        $planoIds = $planos->pluck('id')->all();
        $entregasStats = DB::connection('tenant')->table('planos_entregas_entregas')
            ->whereIn('plano_entrega_id', $planoIds)
            ->whereNull('deleted_at')
            ->groupBy('plano_entrega_id')
            ->get([
                'plano_entrega_id',
                DB::raw('COUNT(*) as qtd_entregas'),
            ])
            ->keyBy('plano_entrega_id');

        $gestores = $this->carregarGestoresPorUnidade();

        $unidadesSet = [];
        $totalEntregas = 0;
        $planosFormatados = [];

        foreach ($planos as $p) {
            $unidadesSet[$p->unidade_id] = true;
            $stat = $entregasStats->get($p->id);
            $qtdEntregas = $stat ? (int) $stat->qtd_entregas : 0;
            $totalEntregas += $qtdEntregas;

            $planosFormatados[] = [
                'id' => $p->id,
                'numero' => $p->numero,
                'nome' => $p->nome,
                'unidade_sigla' => $p->unidade_sigla,
                'unidade_nome' => $p->unidade_nome,
                'gestor' => $gestores[$p->unidade_id] ?? '—',
                'data_inicio' => $this->formatarDataBr($p->data_inicio),
                'data_fim' => $this->formatarDataBr($p->data_fim),
                'qtd_entregas' => $qtdEntregas,
            ];
        }

        return [
            'resumo' => [
                'total_planos' => $planos->count(),
                'total_unidades' => count($unidadesSet),
                'total_entregas' => $totalEntregas,
            ],
            'planos' => $planosFormatados,
        ];
    }

    /**
     * Carrega os projetos estruturantes e grupos transversais vinculados ao horizonte ou KRs do plano.
     */
    private function carregarProjetosEstruturantes(object $plano, array $codigosKrPlano): array
    {
        $temProjetos = Schema::connection('tenant')->hasTable('projetos');
        $temSgpe = Schema::connection('tenant')->hasTable('sgpe_projetos');
        if (!$temProjetos && !$temSgpe) {
            return [
                'resumo' => ['total_projetos' => 0, 'total_marcos' => 0],
                'projetos' => [],
            ];
        }

        $projetosGui = $temProjetos
            ? DB::connection('tenant')->table('projetos as pr')
                ->leftJoin('tipos_projetos as tp', 'tp.id', '=', 'pr.tipo_projeto_id')
                ->whereNull('pr.deleted_at')
                ->where('pr.status', '!=', 'CANCELADO')
                ->orderBy('pr.numero')
                ->get([
                    'pr.id',
                    'pr.numero',
                    'pr.nome',
                    'pr.descricao',
                    'pr.finalidade',
                    'pr.data_inicio',
                    'pr.data_fim',
                    'pr.numero_processo_sei',
                    'tp.nome as tipo_nome',
                ])
            : collect();

        $marcosPorProjeto = [];
        if ($projetosGui->isNotEmpty() && Schema::connection('tenant')->hasTable('projetos_tarefas')) {
            $marcosRows = DB::connection('tenant')->table('projetos_tarefas')
                ->whereIn('projeto_id', $projetosGui->pluck('id')->all())
                ->whereNull('deleted_at')
                ->groupBy('projeto_id')
                ->get(['projeto_id', DB::raw('COUNT(*) as total')]);
            foreach ($marcosRows as $m) {
                $marcosPorProjeto[$m->projeto_id] = (int) $m->total;
            }
        }

        $guiPorCodigo = [];
        $guiIdsUsados = [];
        foreach ($projetosGui as $pg) {
            if (preg_match('/\[(GT-\d+)\]/i', (string) $pg->nome, $m)) {
                $guiPorCodigo[strtoupper($m[1])] = $pg;
            }
        }

        $krSet = array_flip(array_map('strtoupper', $codigosKrPlano));
        $lista = [];
        $totalMarcos = 0;

        if ($temSgpe) {
            $sgpeRows = DB::connection('tenant')->table('sgpe_projetos')->orderBy('codigo')->get();
            foreach ($sgpeRows as $sp) {
                $codigoUpper = strtoupper((string) $sp->codigo);
                $gui = $guiPorCodigo[$codigoUpper] ?? null;

                if (!$this->sgpeProjetoPertenceAoPlano($sp, $gui, $krSet, $plano)) {
                    continue;
                }

                if ($gui) {
                    $guiIdsUsados[$gui->id] = true;
                }
                $qtdMarcos = $gui ? ($marcosPorProjeto[$gui->id] ?? 0) : 0;
                $totalMarcos += $qtdMarcos;

                $lista[] = [
                    'codigo' => $sp->codigo,
                    'titulo' => $sp->titulo,
                    'tipo' => $sp->tipo ?: 'Projeto Estruturante',
                    'objetivo' => trim((string) ($sp->objetivo ?: ($gui->finalidade ?? $gui->descricao ?? ''))),
                    'lider' => $sp->lider ?: '—',
                    'unidades_participantes' => $sp->unidades_participantes ?: '—',
                    'krs_vinculados' => $sp->krs_vinculados ?: '—',
                    'prazo' => $sp->prazo ?: ($gui ? $this->formatarPeriodo($gui->data_inicio, $gui->data_fim) : '—'),
                    'numero_processo_sei' => $gui?->numero_processo_sei,
                    'qtd_marcos' => $qtdMarcos,
                ];
            }
        }

        // Inclui projetos estruturantes cadastrados diretamente fora da tabela sgpe_projetos que intersectam o ciclo
        foreach ($projetosGui as $pg) {
            if (isset($guiIdsUsados[$pg->id])) {
                continue;
            }
            if (!$this->periodoIntersecta($pg->data_inicio, $pg->data_fim, $plano->data_inicio, $plano->data_fim)) {
                continue;
            }
            $qtdMarcos = $marcosPorProjeto[$pg->id] ?? 0;
            $totalMarcos += $qtdMarcos;

            $lista[] = [
                'codigo' => !empty($pg->numero) ? ('PRJ-' . str_pad((string) $pg->numero, 2, '0', STR_PAD_LEFT)) : 'PRJ',
                'titulo' => $pg->nome,
                'tipo' => $pg->tipo_nome ?: 'Projeto Estruturante',
                'objetivo' => trim((string) ($pg->finalidade ?: $pg->descricao ?: '')),
                'lider' => '—',
                'unidades_participantes' => '—',
                'krs_vinculados' => '—',
                'prazo' => $this->formatarPeriodo($pg->data_inicio, $pg->data_fim),
                'numero_processo_sei' => $pg->numero_processo_sei,
                'qtd_marcos' => $qtdMarcos,
            ];
        }

        return [
            'resumo' => [
                'total_projetos' => count($lista),
                'total_marcos' => $totalMarcos,
            ],
            'projetos' => $lista,
        ];
    }

    private function carregarRiscosEstrategicos(string $planejamentoId): array
    {
        $vazio = [
            'resumo' => [
                'total_riscos' => 0,
                'criticos_altos' => 0,
                'atuacao_maxima' => 0,
                'contingencias_alerta' => 0,
                'mitigacao_media_pct' => null,
                'riscos_com_acoes' => 0,
                'mitigacao_integral' => 0,
                'mitigacao_parcial' => 0,
                'total_acoes_vinculadas' => 0,
            ],
            'riscos' => [],
        ];

        $db = DB::connection('tenant');
        if (!Schema::connection('tenant')->hasTable('riscos')) {
            return $vazio;
        }

        $riscosRows = $db->table('riscos as r')
            ->leftJoin('unidades as ug', 'ug.id', '=', 'r.unidade_gestora_id')
            ->whereNull('r.deleted_at')
            ->where('r.status', '!=', 'ENCERRADO')
            ->where(function ($q) use ($planejamentoId, $db) {
                $q->where('r.planejamento_id', $planejamentoId)
                  ->orWhereNull('r.planejamento_id');
                if (Schema::connection('tenant')->hasTable('riscos_objetivos')) {
                    $idsPorObjetivo = $db->table('riscos_objetivos as ro')
                        ->join('planejamentos_objetivos as po', 'po.id', '=', 'ro.planejamento_objetivo_id')
                        ->whereNull('ro.deleted_at')
                        ->whereNull('po.deleted_at')
                        ->where('po.planejamento_id', $planejamentoId)
                        ->pluck('ro.risco_id')
                        ->all();
                    if (!empty($idsPorObjetivo)) {
                        $q->orWhereIn('r.id', $idsPorObjetivo);
                    }
                }
            })
            ->orderByRaw("CASE r.nivel_inerente WHEN 'CRITICO' THEN 1 WHEN 'ALTO' THEN 2 WHEN 'MEDIO' THEN 3 ELSE 4 END")
            ->orderBy('r.codigo')
            ->get([
                'r.id',
                'r.codigo',
                'r.titulo',
                'r.descricao_evento',
                'r.categoria',
                'r.relevancia',
                'r.necessidade_atuacao',
                'r.nivel_inerente',
                'r.nivel_residual',
                'r.status',
                'ug.sigla as unidade_gestora_sigla',
            ]);

        if ($riscosRows->isEmpty()) {
            return $vazio;
        }

        $riscoIds = $riscosRows->pluck('id')->all();
        $krsPorRisco = [];
        $progressosPorRisco = [];
        $acoesQtdPorRisco = [];
        $grausPorRisco = [];
        $contAlertaPorRisco = [];
        $unidadesPorRisco = [];

        if (Schema::connection('tenant')->hasTable('riscos_objetivos')) {
            $obs = $db->table('riscos_objetivos as ro')
                ->join('planejamentos_objetivos as po', 'po.id', '=', 'ro.planejamento_objetivo_id')
                ->whereNull('ro.deleted_at')
                ->whereNull('po.deleted_at')
                ->whereIn('ro.risco_id', $riscoIds)
                ->orderBy('po.nome')
                ->get(['ro.risco_id', 'po.nome']);
            foreach ($obs as $ob) {
                $rotulo = preg_match('/\[([A-Z0-9\.]+)\]/', (string) $ob->nome, $m) ? $m[1] : (string) $ob->nome;
                $krsPorRisco[$ob->risco_id][$rotulo] = $rotulo;
            }
        }

        if (Schema::connection('tenant')->hasTable('riscos_entregas')) {
            $ents = $db->table('riscos_entregas as re')
                ->join('planos_entregas_entregas as pee', 'pee.id', '=', 're.plano_entrega_entrega_id')
                ->whereNull('re.deleted_at')
                ->whereNull('pee.deleted_at')
                ->whereIn('re.risco_id', $riscoIds)
                ->get(['re.risco_id', 're.categoria_medida', 'pee.progresso_realizado']);
            foreach ($ents as $en) {
                $progressosPorRisco[$en->risco_id][] = (float) ($en->progresso_realizado ?? 0);
                $acoesQtdPorRisco[$en->risco_id] = ($acoesQtdPorRisco[$en->risco_id] ?? 0) + 1;
                $cat = mb_strtolower(trim((string) ($en->categoria_medida ?? '')), 'UTF-8');
                if (str_contains($cat, 'integral')) {
                    $grausPorRisco[$en->risco_id]['integral'] = true;
                } elseif (str_contains($cat, 'parcial')) {
                    $grausPorRisco[$en->risco_id]['parcial'] = true;
                }
            }
        }

        if (Schema::connection('tenant')->hasTable('riscos_projetos')) {
            $projs = $db->table('riscos_projetos as rp')
                ->join('projetos as p', 'p.id', '=', 'rp.projeto_id')
                ->whereNull('rp.deleted_at')
                ->whereNull('p.deleted_at')
                ->whereIn('rp.risco_id', $riscoIds)
                ->get(['rp.risco_id', 'p.progresso']);
            foreach ($projs as $pr) {
                $progressosPorRisco[$pr->risco_id][] = (float) ($pr->progresso ?? 0);
                $acoesQtdPorRisco[$pr->risco_id] = ($acoesQtdPorRisco[$pr->risco_id] ?? 0) + 1;
            }
        }

        if (Schema::connection('tenant')->hasTable('riscos_contingencias')) {
            $cgs = $db->table('riscos_contingencias')
                ->whereNull('deleted_at')
                ->whereIn('risco_id', $riscoIds)
                ->whereIn('status', ['EM_ALERTA', 'ACIONADO'])
                ->get(['risco_id']);
            foreach ($cgs as $cg) {
                $contAlertaPorRisco[$cg->risco_id] = ($contAlertaPorRisco[$cg->risco_id] ?? 0) + 1;
            }
        }

        if (Schema::connection('tenant')->hasTable('riscos_unidades')) {
            $uns = $db->table('riscos_unidades as ru')
                ->join('unidades as u', 'u.id', '=', 'ru.unidade_id')
                ->whereNull('ru.deleted_at')
                ->whereNull('u.deleted_at')
                ->whereIn('ru.risco_id', $riscoIds)
                ->orderBy('ru.papel')
                ->orderBy('u.sigla')
                ->get(['ru.risco_id', 'u.sigla']);
            foreach ($uns as $un) {
                $unidadesPorRisco[$un->risco_id][$un->sigla] = $un->sigla;
            }
        }

        $criticosAltos = 0;
        $atuacaoMaxima = 0;
        $contingenciasAlertaTotal = 0;
        $mitigacoesGlobais = [];
        $riscosComAcoes = 0;
        $mitigacaoIntegral = 0;
        $mitigacaoParcial = 0;
        $totalAcoesVinculadas = 0;
        $lista = [];

        foreach ($riscosRows as $r) {
            if (in_array($r->nivel_inerente, ['CRITICO', 'ALTO'], true)) {
                $criticosAltos++;
            }
            if ($r->necessidade_atuacao === 'MAXIMA') {
                $atuacaoMaxima++;
            }
            $contAlerta = $contAlertaPorRisco[$r->id] ?? 0;
            $contingenciasAlertaTotal += $contAlerta;

            $progs = $progressosPorRisco[$r->id] ?? [];
            $mitigacao = !empty($progs) ? round(array_sum($progs) / count($progs), 1) : null;
            if ($mitigacao !== null) {
                $mitigacoesGlobais[] = $mitigacao;
            }

            $qtdAcoes = $acoesQtdPorRisco[$r->id] ?? 0;
            $totalAcoesVinculadas += $qtdAcoes;
            if ($qtdAcoes > 0) {
                $riscosComAcoes++;
            }
            $grauMitigacao = null;
            if (!empty($grausPorRisco[$r->id]['integral'])) {
                $grauMitigacao = 'Integral';
                $mitigacaoIntegral++;
            } elseif (!empty($grausPorRisco[$r->id]['parcial'])) {
                $grauMitigacao = 'Parcial';
                $mitigacaoParcial++;
            }

            $siglas = array_values($unidadesPorRisco[$r->id] ?? []);
            if (empty($siglas) && !empty($r->unidade_gestora_sigla)) {
                $siglas = [$r->unidade_gestora_sigla];
            }

            $lista[] = [
                'codigo' => $r->codigo,
                'titulo' => $r->titulo,
                'descricao_evento' => $r->descricao_evento,
                'categoria' => GestaoRiscosCatalogos::labelDe(GestaoRiscosCatalogos::CATEGORIAS, $r->categoria),
                'relevancia' => GestaoRiscosCatalogos::labelDe(GestaoRiscosCatalogos::RELEVANCIAS, $r->relevancia),
                'atuacao' => GestaoRiscosCatalogos::labelDe(GestaoRiscosCatalogos::ATUACOES, $r->necessidade_atuacao),
                'nivel_inerente' => GestaoRiscosCatalogos::NIVEIS_LABELS[$r->nivel_inerente] ?? $r->nivel_inerente,
                'nivel_residual' => GestaoRiscosCatalogos::NIVEIS_LABELS[$r->nivel_residual] ?? $r->nivel_residual,
                'status' => GestaoRiscosCatalogos::labelDe(GestaoRiscosCatalogos::STATUS_RISCO, $r->status),
                'responsaveis' => implode(', ', $siglas) ?: '—',
                'krs_vinculados' => implode(', ', array_values($krsPorRisco[$r->id] ?? [])) ?: '—',
                'qtd_acoes' => $qtdAcoes,
                'grau_mitigacao' => $grauMitigacao,
                'indice_mitigacao_pct' => $mitigacao,
            ];
        }

        return [
            'resumo' => [
                'total_riscos' => count($lista),
                'criticos_altos' => $criticosAltos,
                'atuacao_maxima' => $atuacaoMaxima,
                'contingencias_alerta' => $contingenciasAlertaTotal,
                'mitigacao_media_pct' => !empty($mitigacoesGlobais) ? round(array_sum($mitigacoesGlobais) / count($mitigacoesGlobais), 1) : null,
                'riscos_com_acoes' => $riscosComAcoes,
                'mitigacao_integral' => $mitigacaoIntegral,
                'mitigacao_parcial' => $mitigacaoParcial,
                'total_acoes_vinculadas' => $totalAcoesVinculadas,
            ],
            'riscos' => $lista,
        ];
    }

    private function sgpeProjetoPertenceAoPlano(object $sp, ?object $gui, array $krSet, object $plano): bool
    {
        $krsRaw = trim((string) ($sp->krs_vinculados ?? ''));
        if ($krsRaw !== '' && !empty($krSet)) {
            $tokens = preg_split('/[\s,;]+/', strtoupper($krsRaw)) ?: [];
            foreach ($tokens as $tk) {
                if ($tk !== '' && isset($krSet[$tk])) {
                    return true;
                }
            }
            return false;
        }

        if ($gui !== null) {
            return $this->periodoIntersecta($gui->data_inicio, $gui->data_fim, $plano->data_inicio, $plano->data_fim);
        }

        return false;
    }

    private function periodoIntersecta(?string $aIni, ?string $aFim, ?string $bIni, ?string $bFim): bool
    {
        if (empty($aIni) || empty($bIni)) {
            return true;
        }
        $startA = Carbon::parse($aIni)->startOfDay();
        $endA = !empty($aFim) ? Carbon::parse($aFim)->endOfDay() : Carbon::create(2099, 12, 31);
        $startB = Carbon::parse($bIni)->startOfDay();
        $endB = !empty($bFim) ? Carbon::parse($bFim)->endOfDay() : Carbon::create(2099, 12, 31);

        return $startA->lte($endB) && $endA->gte($startB);
    }

    private function carregarGestoresPorUnidade(): array
    {
        if (!Schema::connection('tenant')->hasTable('unidades_integrantes')) {
            return [];
        }

        $rows = DB::connection('tenant')->table('unidades_integrantes as ui')
            ->join('unidades_integrantes_atribuicoes as uia', 'uia.unidade_integrante_id', '=', 'ui.id')
            ->join('usuarios as u', 'u.id', '=', 'ui.usuario_id')
            ->whereNull('ui.deleted_at')
            ->whereNull('uia.deleted_at')
            ->whereNull('u.deleted_at')
            ->whereRaw("FIND_IN_SET('GESTOR', uia.atribuicao) > 0")
            ->orderBy('u.nome')
            ->get(['ui.unidade_id', 'u.nome']);

        $mapa = [];
        foreach ($rows as $row) {
            if (!isset($mapa[$row->unidade_id])) {
                $mapa[$row->unidade_id] = $row->nome;
            }
        }
        return $mapa;
    }

    private function decodificarJson(mixed $valor): mixed
    {
        if (is_array($valor)) {
            return $valor;
        }
        if (is_string($valor) && trim($valor) !== '') {
            $decoded = json_decode($valor, true);
            return json_last_error() === JSON_ERROR_NONE ? $decoded : null;
        }
        return null;
    }

    private function formatarDataIso(?string $data): ?string
    {
        return !empty($data) ? Carbon::parse($data)->format('Y-m-d') : null;
    }

    private function formatarDataBr(?string $data): string
    {
        return !empty($data) ? Carbon::parse($data)->format('d/m/Y') : '—';
    }

    /**
     * Monta a estrutura canônica de capítulos e seções segundo as normas ABNT (NBR 6024).
     */
    private function montarEstruturaCapitulos(
        array $opcoes,
        bool $temWorkshop = false,
        bool $temAlinhamento = false
    ): array {
        $capitulos = [];
        $numCap = 1;

        $capitulos[] = [
            'numero' => $numCap,
            'codigo' => (string) $numCap,
            'rotulo' => 'CAPÍTULO ' . str_pad((string) $numCap, 2, '0', STR_PAD_LEFT),
            'chave' => 'contextualizacao',
            'id' => 'cap-contextualizacao',
            'titulo' => 'Contextualização e Referencial Estratégico',
            'subsecoes' => [
                ['codigo' => "{$numCap}.1", 'chave' => 'introducao', 'id' => 'sec-introducao', 'titulo' => 'Introdução'],
                ['codigo' => "{$numCap}.2", 'chave' => 'historico', 'id' => 'sec-historico', 'titulo' => 'Histórico Institucional'],
                ['codigo' => "{$numCap}.3", 'chave' => 'infraestrutura', 'id' => 'sec-infraestrutura', 'titulo' => 'Infraestrutura Física'],
                ['codigo' => "{$numCap}.4", 'chave' => 'referencial', 'id' => 'sec-referencial', 'titulo' => 'Referencial Estratégico'],
            ],
        ];
        $numCap++;

        $temDiagAnalises = !empty($opcoes['incluir_swot']) || !empty($opcoes['incluir_pestal']);
        if ($temWorkshop || $temAlinhamento || $temDiagAnalises) {
            $subs = [];
            $sub = 1;
            if ($temWorkshop) {
                $subs[] = ['codigo' => "{$numCap}.{$sub}", 'chave' => 'workshop', 'id' => 'sec-workshop', 'titulo' => 'Workshop de Planejamento Estratégico'];
                $sub++;
            }
            if ($temAlinhamento) {
                $subs[] = ['codigo' => "{$numCap}.{$sub}", 'chave' => 'alinhamento', 'id' => 'sec-alinhamento', 'titulo' => 'Reuniões de Alinhamento Setorial e Repactuação de Metas'];
                $sub++;
            }
            if ($temDiagAnalises) {
                if ($temWorkshop || $temAlinhamento) {
                    $subs[] = ['codigo' => "{$numCap}.{$sub}", 'chave' => 'diagnosticos_realizados', 'id' => 'sec-diagnosticos', 'titulo' => 'Diagnósticos Realizados'];
                } else {
                    if (!empty($opcoes['incluir_swot'])) {
                        $subs[] = ['codigo' => "{$numCap}.{$sub}", 'chave' => 'swot', 'id' => 'sec-swot', 'titulo' => 'Matriz SWOT / FOFA'];
                        $sub++;
                    }
                    if (!empty($opcoes['incluir_pestal'])) {
                        $subs[] = ['codigo' => "{$numCap}.{$sub}", 'chave' => 'pestal', 'id' => 'sec-pestal', 'titulo' => 'Diagnóstico Macroambiental (PESTAL)'];
                    }
                }
            }
            $capitulos[] = [
                'numero' => $numCap,
                'codigo' => (string) $numCap,
                'rotulo' => 'CAPÍTULO ' . str_pad((string) $numCap, 2, '0', STR_PAD_LEFT),
                'chave' => 'diagnostico',
                'id' => 'cap-diagnostico',
                'titulo' => 'Diagnóstico Estratégico',
                'subsecoes' => $subs,
            ];
            $numCap++;
        }

        $subsArq = [
            ['codigo' => "{$numCap}.1", 'chave' => 'mapa', 'id' => 'sec-mapa', 'titulo' => 'Mapa Estratégico'],
        ];
        if (!empty($opcoes['incluir_objetivos_metas'])) {
            $subsArq[] = ['codigo' => "{$numCap}.2", 'chave' => 'objetivos', 'id' => 'sec-objetivos', 'titulo' => 'Plano de Objetivos e Metas'];
        }
        $capitulos[] = [
            'numero' => $numCap,
            'codigo' => (string) $numCap,
            'rotulo' => 'CAPÍTULO ' . str_pad((string) $numCap, 2, '0', STR_PAD_LEFT),
            'chave' => 'arquitetura',
            'id' => 'cap-arquitetura',
            'titulo' => 'Arquitetura Estratégica, Objetivos e Metas',
            'subsecoes' => $subsArq,
        ];
        $numCap++;

        if (!empty($opcoes['incluir_planos_acao']) || !empty($opcoes['incluir_projetos_estruturantes'])) {
            $subsDesd = [];
            $sub = 1;
            if (!empty($opcoes['incluir_planos_acao'])) {
                $subsDesd[] = ['codigo' => "{$numCap}.{$sub}", 'chave' => 'planos', 'id' => 'sec-planos', 'titulo' => 'Síntese dos Planos de Ação Setoriais'];
                $sub++;
            }
            if (!empty($opcoes['incluir_projetos_estruturantes'])) {
                $subsDesd[] = ['codigo' => "{$numCap}.{$sub}", 'chave' => 'projetos', 'id' => 'sec-projetos', 'titulo' => 'Projetos Estruturantes e Grupos Transversais Sugeridos'];
            }
            $capitulos[] = [
                'numero' => $numCap,
                'codigo' => (string) $numCap,
                'rotulo' => 'CAPÍTULO ' . str_pad((string) $numCap, 2, '0', STR_PAD_LEFT),
                'chave' => 'desdobramento',
                'id' => 'cap-desdobramento',
                'titulo' => 'Desdobramento Setorial e Projetos Estruturantes',
                'subsecoes' => $subsDesd,
            ];
            $numCap++;
        }

        if (!empty($opcoes['incluir_riscos_estrategicos'])) {
            $capitulos[] = [
                'numero' => $numCap,
                'codigo' => (string) $numCap,
                'rotulo' => 'CAPÍTULO ' . str_pad((string) $numCap, 2, '0', STR_PAD_LEFT),
                'chave' => 'riscos',
                'id' => 'cap-riscos',
                'titulo' => 'Gestão de Riscos Estratégicos',
                'subsecoes' => [
                    ['codigo' => "{$numCap}.1", 'chave' => 'riscos_panorama', 'id' => 'sec-riscos-panorama', 'titulo' => 'Panorama Consolidado da Gestão de Riscos'],
                    ['codigo' => "{$numCap}.2", 'chave' => 'riscos_matriz', 'id' => 'sec-riscos', 'titulo' => 'Matriz de Riscos e Ações de Mitigação'],
                ],
            ];
        }

        return $capitulos;
    }

    private function formatarPeriodo(?string $inicio, ?string $fim): string
    {
        $ini = $this->formatarDataBr($inicio);
        $end = !empty($fim) ? $this->formatarDataBr($fim) : 'Indeterminado';
        return "{$ini} a {$end}";
    }
}
