<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use App\Models\Entidade;
use App\Models\Unidade;
use App\Models\Cidade;
use App\Models\EixoTematico;
use App\Models\Planejamento;
use App\Models\PlanejamentoObjetivo;
use App\Models\PlanoEntregaEntregaObjetivo;
use App\Models\Projeto;
use App\Models\TipoProjeto;

class PgemaSgpeSeeder extends Seeder
{
    public function run()
    {
        $jsonPath = __DIR__ . '/data/dados_sgpe.json';
        if (!file_exists($jsonPath)) {
            $this->command->error("Arquivo de dados não encontrado em {$jsonPath}");
            return;
        }

        $this->command->info("Lendo dados do SGPE em {$jsonPath}...");
        $data = json_decode(file_get_contents($jsonPath), true);
        if (!$data) {
            $this->command->error("Falha ao decodificar JSON do SGPE.");
            return;
        }

        $now = now();

        // 1. Localizar Cidade de São Luís/MA (IBGE 2111300)
        $cidade = Cidade::where('codigo_ibge', '2111300')->first()
            ?? Cidade::where('uf', 'MA')->first()
            ?? Cidade::first();

        // 2. Atualizar Entidade existente para PGE-MA
        $entidade = Entidade::find('52d78c7d-e0c1-422b-b094-2ca5958d5ac1');
        if ($entidade) {
            $entidade->update([
                'sigla' => 'PGE-MA',
                'nome' => 'Procuradoria Geral do Estado do Maranhão',
                'abrangencia' => 'ESTADUAL',
                'uf' => 'MA',
                'codigo_ibge' => $cidade ? $cidade->codigo_ibge : '2111300',
                'cidade_id' => $cidade ? $cidade->id : null,
            ]);
        } else {
            $entidade = Entidade::create([
                'id' => '52d78c7d-e0c1-422b-b094-2ca5958d5ac1',
                'sigla' => 'PGE-MA',
                'nome' => 'Procuradoria Geral do Estado do Maranhão',
                'abrangencia' => 'ESTADUAL',
                'codigo_ibge' => $cidade ? $cidade->codigo_ibge : '2111300',
                'uf' => 'MA',
                'carga_horaria_padrao' => 8,
                'gravar_historico_processo' => 0,
                'layout_formulario_atividade' => 'COMPLETO',
                'forma_contagem_carga_horaria' => 'DIA',
                'cidade_id' => $cidade ? $cidade->id : null,
            ]);
        }
        $this->command->info("Entidade PGE-MA configurada.");

        // 3. Atualizar Unidade Raiz para PGE-MA
        $unidadeRaiz = Unidade::find('4f705d83-5808-4240-8b92-39ca88139076');
        if ($unidadeRaiz) {
            $unidadeRaiz->update([
                'sigla' => 'PGE-MA',
                'nome' => 'Procuradoria Geral do Estado do Maranhão (Sede)',
                'codigo' => 'PGE-001',
                'instituidora' => 1,
                'entidade_id' => $entidade->id,
                'cidade_id' => $cidade ? $cidade->id : null,
                'unidade_pai_id' => null,
            ]);
        } else {
            $unidadeRaiz = Unidade::create([
                'id' => '4f705d83-5808-4240-8b92-39ca88139076',
                'sigla' => 'PGE-MA',
                'nome' => 'Procuradoria Geral do Estado do Maranhão (Sede)',
                'codigo' => 'PGE-001',
                'instituidora' => 1,
                'entidade_id' => $entidade->id,
                'cidade_id' => $cidade ? $cidade->id : null,
                'unidade_pai_id' => null,
            ]);
        }
        $this->command->info("Unidade Raiz PGE-MA configurada.");

        // 4. Cadastrar e migrar Unidades Setoriais do SGPE
        $siglasMigradas = [
            'PGACG' => 'ASJUR',
            'P.SEDUC' => 'PEDU',
            'P.SES' => 'PSAU',
            'P.SSP' => 'PSP',
        ];
        $unidadesMap = ['PGE-MA' => $unidadeRaiz->id];
        $unidadesList = $data['overview']['unidades'] ?? [];

        foreach ($unidadesList as $index => $u) {
            $sigla = trim($u['sigla'] ?? '');
            $nome = trim($u['nome'] ?? $sigla);
            if (empty($sigla)) continue;

            $unidadeObj = Unidade::withTrashed()->where('sigla', $sigla)->first();
            if (!$unidadeObj && isset($siglasMigradas[$sigla])) {
                $unidadeObj = Unidade::withTrashed()->where('sigla', $siglasMigradas[$sigla])->first();
            }
            if ($unidadeObj) {
                $unidadeObj->restore();
                $unidadeObj->update([
                    'sigla' => $sigla,
                    'nome' => $nome,
                    'entidade_id' => $entidade->id,
                    'cidade_id' => $cidade ? $cidade->id : $unidadeObj->cidade_id,
                    'texto_complementar_plano' => $u['pauta_reuniao'] ?? $unidadeObj->texto_complementar_plano,
                ]);
            } else {
                $unidadeObj = Unidade::create([
                    'id' => (string) Str::uuid(),
                    'sigla' => $sigla,
                    'nome' => $nome,
                    'codigo' => sprintf('PGE-%03d', $index + 2),
                    'instituidora' => 0,
                    'entidade_id' => $entidade->id,
                    'unidade_pai_id' => $unidadeRaiz->id,
                    'cidade_id' => $cidade ? $cidade->id : null,
                    'texto_complementar_plano' => $u['pauta_reuniao'] ?? null,
                ]);
            }
            $unidadesMap[$sigla] = $unidadeObj->id;
        }
        $this->command->info(count($unidadesMap) . " unidades institucionais mapeadas.");

        // 5. Cadastrar os 9 Eixos Temáticos
        $coresEixos = [
            'E1' => ['#1E3A8A', 'bi bi-cash-stack'],
            'E2' => ['#047857', 'bi bi-gear-wide-connected'],
            'E3' => ['#B45309', 'bi bi-pie-chart-fill'],
            'E4' => ['#6D28D9', 'bi bi-emoji-smile'],
            'E5' => ['#2563EB', 'bi bi-check2-circle'],
            'E6' => ['#0284C7', 'bi bi-megaphone'],
            'E7' => ['#4F46E5', 'bi bi-cpu'],
            'E8' => ['#059669', 'bi bi-shield-check'],
            'E9' => ['#DB2777', 'bi bi-people'],
        ];

        $eixosMap = [];
        $eixosList = $data['overview']['por_eixo'] ?? [];

        foreach ($eixosList as $e) {
            $cod = trim($e['eixo_cod'] ?? '');
            $nome = trim($e['eixo'] ?? '');
            $corConfig = $coresEixos[$cod] ?? ['#3B82F6', 'bi bi-bookmark'];

            preg_match('/E(\d+)/i', $cod, $m);
            $num = $m[1] ?? null;

            $eixoObj = null;
            if ($num) {
                $eixoObj = EixoTematico::where('nome', 'like', "Eixo Estratégico {$num} %")
                    ->orWhere('nome', 'like', "Eixo Estratégico {$num} –%")
                    ->orWhere('descricao', 'like', "%[{$cod}]%")
                    ->first();
            }

            if (!$eixoObj) {
                $eixoObj = EixoTematico::where('nome', $nome)->first();
            }

            if ($eixoObj) {
                $eixoObj->update([
                    'nome' => $nome,
                    'cor' => $corConfig[0],
                    'icone' => $corConfig[1],
                    'descricao' => "{$nome} - PGE-MA (Ciclo 2026–2030) [{$cod}]"
                ]);
            } else {
                $eixoObj = EixoTematico::create([
                    'id' => (string) Str::uuid(),
                    'nome' => $nome,
                    'cor' => $corConfig[0],
                    'icone' => $corConfig[1],
                    'descricao' => "{$nome} - PGE-MA (Ciclo 2026–2030) [{$cod}]"
                ]);
            }
            $eixosMap[$cod] = $eixoObj->id;
        }
        $this->command->info(count($eixosMap) . " Eixos Temáticos sincronizados.");

        // 6. Localizar ou cadastrar o Planejamento Estratégico Institucional (preserva renomeações de ciclo e textos editoriais)
        $planejamento = Planejamento::withTrashed()
            ->where('entidade_id', $entidade->id)
            ->whereNull('planejamento_superior_id')
            ->where(function ($q) {
                $q->where('nome', 'like', 'Plano Estratégico Institucional PGE-MA%')
                  ->orWhere('nome', 'like', '%PGE-MA%');
            })
            ->orderByRaw('CASE WHEN deleted_at IS NULL THEN 0 ELSE 1 END')
            ->orderBy('created_at')
            ->first();

        if ($planejamento) {
            $planejamento->restore();
            $this->command->info("Planejamento Institucional localizado: {$planejamento->nome}");
        } else {
            $dadosPlano = self::dadosPlanejamentoInstitucionalPgema();
            $planejamento = Planejamento::create(array_merge($dadosPlano, [
                'id' => (string) Str::uuid(),
                'nome' => 'Plano Estratégico Institucional PGE-MA (Ciclo 2027–2030)',
                'data_inicio' => '2027-01-01 00:00:00',
                'data_fim' => '2030-12-31 23:59:59',
                'entidade_id' => $entidade->id,
                'unidade_id' => $unidadeRaiz->id,
            ]));
            $this->command->info("Planejamento Institucional criado: {$planejamento->nome}");
        }

        // 7. Cadastrar e Sincronizar Objetivos Estratégicos e KRs (Key Results / OKRs)
        $krsList = $data['overview']['krs'] ?? [];
        $objetivosMap = [];
        $objetivosAtivosIds = [];
        $seq = 1;

        foreach ($krsList as $kr) {
            $eixoTxt = $kr['eixo'] ?? '';
            $objTxt = $kr['objetivo'] ?? '';
            $krCod = trim($kr['kr_codigo'] ?? '');
            $krFull = $kr['kr_texto_completo'] ?? $krCod;

            // Extrair código do eixo (ex: E1)
            preg_match('/^Eixo Estratégico (\d+)/i', $eixoTxt, $m);
            $eixoCod = isset($m[1]) ? "E{$m[1]}" : 'E1';
            $eixoId = $eixosMap[$eixoCod] ?? (count($eixosMap) ? reset($eixosMap) : null);

            if (!$eixoId) continue;

            // Chave única para o Objetivo Pai
            $objKey = "{$eixoCod}_{$objTxt}";
            if (!isset($objetivosMap[$objKey])) {
                $objPai = PlanejamentoObjetivo::withTrashed()
                    ->where('planejamento_id', $planejamento->id)
                    ->where('integra_okr', 0)
                    ->where('nome', $objTxt)
                    ->first();

                // Caso tenha sido renomeado mantendo eixo e código (ex: O1:, O2:)
                if (!$objPai && preg_match('/^(O\d+):/i', $objTxt, $om)) {
                    $objCodPrefix = strtoupper($om[1]);
                    $objPai = PlanejamentoObjetivo::withTrashed()
                        ->where('planejamento_id', $planejamento->id)
                        ->where('integra_okr', 0)
                        ->where('eixo_tematico_id', $eixoId)
                        ->where('nome', 'like', "{$objCodPrefix}:%")
                        ->first();
                }

                // Fallback histórico (Objetivo 1 do Eixo 4)
                if (!$objPai && $eixoCod === 'E4') {
                    $objPai = PlanejamentoObjetivo::withTrashed()
                        ->where('planejamento_id', $planejamento->id)
                        ->where('integra_okr', 0)
                        ->where('eixo_tematico_id', $eixoId)
                        ->first();
                }

                if ($objPai) {
                    $objPai->restore();
                    $objPai->update([
                        'nome' => $objTxt,
                        'fundamentacao' => "Objetivo Estratégico vinculado ao {$eixoCod}",
                        'sequencia' => $seq++,
                        'eixo_tematico_id' => $eixoId,
                        'objetivo_pai_id' => null,
                    ]);
                } else {
                    $objPai = PlanejamentoObjetivo::create([
                        'id' => (string) Str::uuid(),
                        'planejamento_id' => $planejamento->id,
                        'nome' => $objTxt,
                        'fundamentacao' => "Objetivo Estratégico vinculado ao {$eixoCod}",
                        'sequencia' => $seq++,
                        'eixo_tematico_id' => $eixoId,
                        'integra_okr' => 0,
                        'objetivo_pai_id' => null,
                    ]);
                }
                $objetivosMap[$objKey] = $objPai->id;
                $objetivosAtivosIds[] = $objPai->id;
            }

            // Localizar ou criar o KR como Objetivo Filho com integra_okr = 1
            $fundamentacaoKr = "Key Result [{$krCod}] da PGE-MA";
            $krObj = PlanejamentoObjetivo::withTrashed()
                ->where('planejamento_id', $planejamento->id)
                ->where('integra_okr', 1)
                ->where(function ($q) use ($fundamentacaoKr, $krCod, $krFull) {
                    $q->where('fundamentacao', $fundamentacaoKr)
                      ->orWhere('nome', 'like', "[{$krCod}]%")
                      ->orWhere('nome', $krFull);
                })
                ->first();

            if ($krObj) {
                $krObj->restore();
                $krObj->update([
                    'nome' => $krFull,
                    'fundamentacao' => $fundamentacaoKr,
                    'sequencia' => $seq++,
                    'eixo_tematico_id' => $eixoId,
                    'integra_okr' => 1,
                    'objetivo_pai_id' => $objetivosMap[$objKey],
                ]);
            } else {
                $krObj = PlanejamentoObjetivo::create([
                    'id' => (string) Str::uuid(),
                    'planejamento_id' => $planejamento->id,
                    'nome' => $krFull,
                    'fundamentacao' => $fundamentacaoKr,
                    'sequencia' => $seq++,
                    'eixo_tematico_id' => $eixoId,
                    'integra_okr' => 1,
                    'objetivo_pai_id' => $objetivosMap[$objKey],
                ]);
            }
            $objetivosAtivosIds[] = $krObj->id;
        }

        // Remover KRs/Objetivos obsoletos que saíram do SGPE (ex: E7.O3.KR2 unificado em E9.O2.KR1)
        if (!empty($objetivosAtivosIds)) {
            $obsoletosIds = PlanejamentoObjetivo::withTrashed()
                ->where('planejamento_id', $planejamento->id)
                ->whereNotIn('id', $objetivosAtivosIds)
                ->pluck('id')
                ->toArray();

            if (!empty($obsoletosIds)) {
                PlanoEntregaEntregaObjetivo::withTrashed()
                    ->whereIn('planejamento_objetivo_id', $obsoletosIds)
                    ->forceDelete();

                PlanejamentoObjetivo::withTrashed()
                    ->whereIn('id', $obsoletosIds)
                    ->whereNotNull('objetivo_pai_id')
                    ->forceDelete();

                PlanejamentoObjetivo::withTrashed()
                    ->whereIn('id', $obsoletosIds)
                    ->whereNull('objetivo_pai_id')
                    ->forceDelete();

                $this->command->info(count($obsoletosIds) . " Objetivos/KRs obsoletos removidos.");
            }
        }
        $this->command->info(count($krsList) . " KRs e Objetivos Estratégicos sincronizados.");

        // 8. Cadastrar Grupos de Trabalho (GTs) como Projetos Estruturantes
        $tipoProjeto = TipoProjeto::firstOrCreate(
            ['nome' => 'Projeto Estruturante'],
            [
                'id' => (string) Str::uuid(),
                'icone' => 'bi bi-kanban',
                'cor' => '#0284C7'
            ]
        );

        $gtsList = $data['gts'] ?? [];
        foreach ($gtsList as $gt) {
            $codigo = trim($gt['codigo'] ?? '');
            $titulo = trim($gt['titulo'] ?? '');
            $objetivo = trim($gt['objetivo'] ?? '');
            $statusGt = trim($gt['status'] ?? '');

            // Mapear status do GT para enum do Petrvs
            $statusProjeto = 'PLANEJADO';
            if (stripos($statusGt, 'Execução') !== false || stripos($statusGt, 'Implantação') !== false) {
                $statusProjeto = 'INICIADO';
            } elseif (stripos($statusGt, '100%') !== false || stripos($statusGt, 'Concluído') !== false) {
                $statusProjeto = 'CONCLUIDO';
            }

            $nomeProjeto = mb_substr("[{$codigo}] {$titulo}", 0, 250);
            $projetoObj = Projeto::withTrashed()->where('nome', 'like', "[{$codigo}]%")->first();
            if ($projetoObj) {
                $projetoObj->restore();
                $projetoObj->update([
                    'nome' => $nomeProjeto,
                    'descricao' => mb_substr($objetivo, 0, 250),
                    'finalidade' => mb_substr("Metas e Entregáveis do {$codigo} da PGE-MA", 0, 250),
                    'status' => $statusProjeto,
                    'tipo_projeto_id' => $tipoProjeto->id,
                ]);
            } else {
                Projeto::create([
                    'id' => (string) Str::uuid(),
                    'nome' => $nomeProjeto,
                    'descricao' => mb_substr($objetivo, 0, 250),
                    'finalidade' => mb_substr("Metas e Entregáveis do {$codigo} da PGE-MA", 0, 250),
                    'status' => $statusProjeto,
                    'data_inicio' => '2026-01-01 00:00:00',
                    'data_fim' => '2028-12-31 23:59:59',
                    'duracao' => 730,
                    'progresso' => 0,
                    'calcula_custos' => 0,
                    'tempo_corrido' => 1,
                    'usa_horas' => 0,
                    'usa_baseline' => 1,
                    'calcula_intervalo' => 0,
                    'agrupador' => 0,
                    'soma_progresso_filhos' => 1,
                    'aloca_proprios_recursos' => 0,
                    'soma_recusos_alocados_filhos' => 0,
                    'custos_proprios' => 0,
                    'soma_custos_filhos' => 0,
                    'custo' => 0,
                    'tipo_projeto_id' => $tipoProjeto->id,
                ]);
            }
        }
        $this->command->info(count($gtsList) . " Projetos Estruturantes (GTs) sincronizados.");

        // 9. Sincronizar tabelas auxiliares sgpe_iniciativas e sgpe_projetos (Painéis, Home V2 e Corregedoria)
        DB::statement("CREATE TABLE IF NOT EXISTS `sgpe_iniciativas` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `sigla_unidade` varchar(50) NOT NULL,
            `ordem` int(11) DEFAULT 1,
            `eixo` varchar(255) DEFAULT NULL,
            `objetivo` varchar(255) DEFAULT NULL,
            `kr_codigo` varchar(50) NOT NULL,
            `kr_texto_completo` text DEFAULT NULL,
            `acao` text NOT NULL,
            `subacao` text DEFAULT NULL,
            `responsaveis` text DEFAULT NULL,
            `prazo` text DEFAULT NULL,
            `pilar_3ps` varchar(100) DEFAULT NULL,
            `papel_unidade` varchar(50) DEFAULT NULL,
            `unidades_parceiras` text DEFAULT NULL,
            `status_execucao` varchar(100) DEFAULT NULL,
            `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
            PRIMARY KEY (`id`),
            KEY `idx_sigla_unidade` (`sigla_unidade`),
            KEY `idx_kr_codigo` (`kr_codigo`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        DB::statement("CREATE TABLE IF NOT EXISTS `sgpe_projetos` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `codigo` varchar(20) NOT NULL,
            `titulo` varchar(255) NOT NULL,
            `tipo` varchar(100) DEFAULT NULL,
            `krs_vinculados` text DEFAULT NULL,
            `lider` varchar(255) DEFAULT NULL,
            `unidades_participantes` text DEFAULT NULL,
            `status` varchar(100) DEFAULT NULL,
            `prazo` varchar(100) DEFAULT NULL,
            `objetivo` text DEFAULT NULL,
            `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
            PRIMARY KEY (`id`),
            KEY `idx_codigo` (`codigo`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        DB::statement("ALTER TABLE `sgpe_iniciativas` MODIFY COLUMN `prazo` text DEFAULT NULL");
        DB::table('sgpe_iniciativas')->truncate();
        $acoesInsert = [];
        foreach ($data['acoes'] ?? [] as $acao) {
            $acoesInsert[] = [
                'sigla_unidade' => trim($acao['sigla_unidade'] ?? ''),
                'ordem' => (int) ($acao['ordem'] ?? 1),
                'eixo' => $acao['eixo'] ?? null,
                'objetivo' => $acao['objetivo'] ?? null,
                'kr_codigo' => trim($acao['kr_codigo'] ?? ''),
                'kr_texto_completo' => $acao['kr_texto_completo'] ?? null,
                'acao' => $acao['acao'] ?? '',
                'subacao' => $acao['subacao'] ?? null,
                'responsaveis' => $acao['responsaveis'] ?? null,
                'prazo' => $acao['prazo'] ?? null,
                'pilar_3ps' => $acao['pilar_3ps'] ?? null,
                'papel_unidade' => $acao['papel_unidade'] ?? null,
                'unidades_parceiras' => is_array($acao['unidades_parceiras'] ?? null)
                    ? implode(',', $acao['unidades_parceiras'])
                    : ($acao['unidades_parceiras'] ?? null),
                'status_execucao' => $acao['status_execucao'] ?? null,
            ];
            if (count($acoesInsert) >= 250) {
                DB::table('sgpe_iniciativas')->insert($acoesInsert);
                $acoesInsert = [];
            }
        }
        if (!empty($acoesInsert)) {
            DB::table('sgpe_iniciativas')->insert($acoesInsert);
        }

        DB::table('sgpe_projetos')->truncate();
        $gtsInsert = [];
        foreach ($gtsList as $gt) {
            $gtsInsert[] = [
                'codigo' => trim($gt['codigo'] ?? ''),
                'titulo' => trim($gt['titulo'] ?? ''),
                'tipo' => $gt['tipo'] ?? null,
                'krs_vinculados' => is_array($gt['krs_vinculados'] ?? null)
                    ? implode(', ', $gt['krs_vinculados'])
                    : ($gt['krs_vinculados'] ?? null),
                'lider' => $gt['lider'] ?? null,
                'unidades_participantes' => is_array($gt['unidades_participantes'] ?? null)
                    ? implode(', ', $gt['unidades_participantes'])
                    : ($gt['unidades_participantes'] ?? null),
                'status' => $gt['status'] ?? null,
                'prazo' => $gt['prazo'] ?? null,
                'objetivo' => $gt['objetivo'] ?? null,
            ];
        }
        if (!empty($gtsInsert)) {
            DB::table('sgpe_projetos')->insert($gtsInsert);
        }
        $this->command->info("Tabelas sgpe_iniciativas (" . count($data['acoes'] ?? []) . ") e sgpe_projetos (" . count($gtsList) . ") sincronizadas.");

        $this->command->info("=== Semeamento PGE-MA Concluído com Sucesso! ===");
    }

    /**
     * Retorna os textos editoriais, referencial estratégico e análise SWOT oficiais da PGE-MA.
     *
     * @return array<string, mixed>
     */
    public static function dadosPlanejamentoInstitucionalPgema(): array
    {
        return [
            'introducao' => implode("\n\n", [
                'A Procuradoria-Geral do Estado do Maranhão (PGE-MA) desempenha um papel fundamental na defesa jurídica do Estado, na promoção da legalidade e na proteção dos interesses públicos. Em um cenário de crescentes desafios administrativos e judiciais, aliado a avanços tecnológicos e demandas sociais mais complexas, torna-se fundamental estabelecer um planejamento estratégico sólido que oriente as ações institucionais para os próximos anos, alinhado com as diretrizes do governo para o futuro.',
                "As metodologias utilizadas neste Planejamento Estratégico englobam uma Análise SWOT dos fatores ambientais, criação e avaliação de Objetivos Estratégicos através de Balanced Scorecard e um detalhamento e acompanhamento de metas por meio de OKR's e KPI's.",
                'A análise SWOT é uma ferramenta de gestão que ajuda a identificar pontos fortes e fracos, oportunidades e ameaças de uma empresa, produto, indústria ou pessoa.',
                'O Balanced Scorecard é uma metodologia de medição e avaliação do desempenho organizacional criada pelos professores Robert S. Kaplan (Harvard Business School) e David P. Norton (presidente da Balanced Scorecard Collaborative, Inc.), que vem sendo exaustivamente utilizada no setor privado. Contudo, devido às diferenças na forma de atuação de um ente público e um privado, faz-se necessário adaptar esta metodologia para o setor público.',
                'Finalmente, OKR e KPI são ferramentas de gestão que ajudam a definir objetivos e medir o desempenho de uma organização. OKR é a sigla para Objectives and Key Results, que significa Objetivos e Resultados-chave.',
                'O período de 2025 a 2030 apresenta alguns desafios importantes, mas, também, oportunidades significativas para a modernização e fortalecimento da PGE-MA. Este Planejamento Estratégico foi concebido a partir da visão inovadora desta gestão da PGE-MA, que antecipou-se aos riscos de navegar por águas desconhecidas e decidiu traçar a melhor estratégia para seu propósito. Este documento também é fruto de uma ampla análise situacional, com contribuições coletadas diretamente dos procuradores, assessores e demais servidores, refletindo suas percepções, demandas e aspirações. Ele tem como objetivo não apenas aprimorar a eficiência e a eficácia das atividades institucionais, mas também alinhar todos os esforços à missão e visão da instituição.',
            ]),
            'historico' => implode("\n\n", [
                'A Procuradoria-Geral do Estado foi criada pela Lei Delegada nº 39, de 28 de novembro de 1969, com a atribuição específica de assistência jurídica, compreendendo a defesa e representação judicial do Estado, o assessoramento e consultoria aos Órgãos de Administração do Poder Executivo e a assistência judiciária aos necessitados.',
                'De início, o Procurador dos Feitos da Fazenda, o Consultor Jurídico e os Advogados do Estado passaram a integrar o Quadro da PGE, até que fosse fixado o Quadro próprio definitivo, estabelecido pela Lei Delegada nº 57, de 30 de abril de 1970.',
                'É de registrar-se a Lei nº 3543, de 22 de agosto de 1974, que reorganiza a PGE, e de outros diplomas legais que promoveram, em anos subsequentes, inclusive a estrutura organizacional desta Procuradoria, como o Decreto que aprova o Regimento Interno da PGE/MA. Hoje, a Procuradoria-Geral do Estado do Maranhão é regida pela Lei Complementar nº 20, de 30 de junho de 1994. Desde sua criação, a Procuradoria-Geral do Estado do Maranhão foi comandada por Advogados e Procuradores de Carreira de comprovada competência, como o Dr. José de Ribamar Teixeira de Araújo – 1º Procurador-Geral do Estado, substituído pelos Doutores Ernani Coutinho Nunes, Pedro Leonel Pinto de Carvalho, Nemias Nunes Carvalho, Gervásio Protásio dos Santos, Walber Carvalho de Matos, Jorge Rachid Mubárack Maluf, Ana Maria Dias Vieira, Raimundo Ferreira Marques, Ulisses César Martins de Sousa, Osvaldo Santos Cardoso (Procurador do Estado), José Cláudio Pavão Santana (Procurador do Estado) e Marcos Alessandro Coutinho Passos Lobo.',
            ]),
            'infraestrutura' => implode("\n\n", [
                'A Procuradoria-Geral do Estado do Maranhão (PGE-MA) dispõe de uma infraestrutura física e de recursos humanos estrategicamente distribuída para assegurar a defesa dos interesses do Estado em todas as suas dimensões, garantindo agilidade, eficiência e especialização na prestação de seus serviços jurídicos.',
                'A sede administrativa da PGE-MA está localizada na Avenida Presidente Juscelino Kubitschek, Quadra 22, Lote 25, no bairro Quintas do Calhau, em São Luís. Este posicionamento na capital maranhense facilita o acesso e a interação com os Poderes Executivo, Legislativo e Judiciário, otimizando a atuação do órgão no coração das decisões estaduais.',
                'Para além da capital, a PGE-MA demonstra sua capilaridade e compromisso com a interiorização de suas atividades por meio de suas Subprocuradorias Regionais, mantendo unidades em cidades polo de grande relevância econômica e social, como Imperatriz e Timon. Essa descentralização permite uma atuação mais próxima das demandas locais e uma representação judicial mais efetiva nas diversas comarcas do estado.',
                'Completando sua presença estratégica, a Procuradoria mantém um escritório de representação em Brasília-DF. Esta unidade é fundamental para a defesa dos interesses do Maranhão junto aos Tribunais Superiores, ao Congresso Nacional e aos demais órgãos da administração pública federal, garantindo que a voz do Estado seja ouvida nas mais altas esferas de decisão do país.',
                'Um dos pilares da atuação estratégica da PGE-MA reside na alocação de Procuradores do Estado para atuarem de forma especializada e direta junto a Secretarias de Estado de áreas consideradas nevrálgicas para o desenvolvimento e a segurança da população maranhense. Atualmente, a Procuradoria garante suporte jurídico qualificado e contínuo a pastas de alta complexidade e impacto, como:',
                implode("\n", [
                    '• Secretaria de Estado da Saúde (SES): Atuação focada na análise de contratos, licitações de medicamentos e equipamentos, defesa em ações de judicialização da saúde e consultoria para a implementação de políticas públicas sanitárias.',
                    '• Secretaria de Estado da Educação (SEDUC): Assessoramento em matéria de convênios, gestão de pessoal, licitações para infraestrutura e programas educacionais, e defesa do Estado em demandas relacionadas à educação.',
                    '• Secretaria de Estado da Fazenda (SEFAZ): Atuação crucial na consultoria tributária, no contencioso fiscal, na recuperação de ativos e na análise de projetos de lei que impactam a arrecadação e o equilíbrio fiscal do Estado.',
                    '• Secretaria de Estado da Segurança Pública (SSP): Suporte jurídico em licitações para aquisição de equipamentos e tecnologias, análise de procedimentos administrativos disciplinares, elaboração de pareceres em matéria de segurança e defesa do Estado em ações envolvendo as forças policiais.',
                ]),
            ]),
            'missao' => 'Representar judicial e extrajudicialmente o Estado, por meio das atividades de consultoria e assessoramento jurídico da Administração Pública estadual, suas autarquias e fundações, promovendo a uniformização da jurisprudência administrativa do Estado (Decreto nº 33.818/2018).',
            'visao' => 'Ser reconhecida regionalmente como órgão de excelência na representação judicial e extrajudicial, visando resguardar os interesses da administração pública e do cidadão (Decreto nº 33.818/2018).',
            'valores' => self::converterListaLookupItems([
                'Justiça',
                'Transparência',
                'Moralidade',
                'Ética',
                'Interesse Público',
                'Legalidade',
                'Publicidade',
                'Eficiência',
            ]),
            'resultados_institucionais' => self::converterListaLookupItems([
                'Arrecadação fiscal e recuperação da dívida ativa otimizadas',
                'Eficiência administrativa e redução contínua de despesas correntes',
                'Modernização digital com sustentabilidade e governança integrada',
            ]),
            'swot' => [
                'forcas' => implode("\n", [
                    'Capacidade de adaptação a mudanças na legislação',
                    'Equipe de procuradores competentes e bem treinados',
                    'Experiência consolidada em representação judicial e extrajudicial',
                    'Facilidade de colaboração com outras instituições públicas',
                    'Utilização de sistema de assistência de peticionamento',
                    'Equipe de apoio capacitada',
                    'Atuação pró-ativa de Comissão Permanente de Avaliação de Riscos Institucionais',
                    'Escola Superior da Advocacia Pública',
                    'Gestão Democrática e Participativa',
                ]),
                'fraquezas' => implode("\n", [
                    'Equipamentos defasados e tecnologia ultrapassada',
                    'Falta de continuidade de projetos de gestões anteriores',
                    'Falta de integração entre setores',
                    'Dificuldades em gerenciar informações, dados e estatísticas',
                    'Quantidade elevada de processos acumulados',
                    'Orçamento limitado para atuação',
                    'Dificuldade na atração e retenção de talentos (assessores)',
                    'Falta de visibilidade em ações de marketing e comunicação',
                    'Resistência à mudança por parte dos colaboradores',
                    'Carreira de servidores efetivos desestruturada',
                    'Falta de engajamento por parte dos procuradores',
                    'Ausência de programa de qualificação e treinamento',
                    'Ausência de técnicos especializados em áreas fora do campo do direito (engenharia, meio ambiente, segurança do trabalho...)',
                    'Ausência de programa de Integridade',
                    'Ausência de Programa de Prevenção de Litigiosidade',
                    'Dependência de Suporte de Contratada para Suporte em sistema essencial',
                ]),
                'oportunidades' => implode("\n", [
                    'Capacidade de atuar em diversas áreas do direito',
                    'A adoção da IA',
                    'Parceria com instituições públicas e privadas',
                    'Fundo de Inovação (FIDPGE)',
                    'Programas de Negociação e Parcelamento',
                    'Programas de Prevenção de Litígios',
                    'Convênios com ONGs para monitoramento de políticas ambientais',
                    'Integração do Laboratório de Inovação da PGE-MA com ferramentas de big data para priorização estratégica',
                    'Programa ou Comitê de Monitoramento Legislativo',
                    'Eventos culturais que impactam na economia',
                    'PROFISCO',
                ]),
                'ameacas' => implode("\n", [
                    'Flutuações no financiamento público',
                    'Crises econômicas',
                    'Instabilidade jurisprudencial',
                    'Ameaças à segurança cibernética',
                    'Criação da Seção de Direito Público no TJ-MA',
                    'Nova Lei de Licitações',
                    'Custos elevados com precatórios',
                    'Pressão social por políticas públicas',
                    'Licenciamento e execução de grandes obras',
                    'Programas de regularização fundiária',
                    'Possível mudança no comando do executivo estadual',
                    'Mudanças Demográficas na população do Maranhão',
                ]),
            ],
        ];
    }

    /**
     * Converte lista de textos em itens {key, value} compatíveis com input-multiselect do Petrvs.
     *
     * @param array<int, string> $itens
     * @return array<int, array{key: string, value: string}>
     */
    private static function converterListaLookupItems(array $itens): array
    {
        $comAcentos = [
            'À', 'Á', 'Â', 'Ã', 'Ä', 'Å', 'Æ', 'Ç', 'È', 'É', 'Ê', 'Ë', 'Ì', 'Í', 'Î', 'Ï',
            'Ð', 'Ñ', 'Ò', 'Ó', 'Ô', 'Õ', 'Ö', 'Ø', 'Ù', 'Ú', 'Û', 'Ü', 'Ý', 'Ŕ', 'Þ', 'ß',
            'à', 'á', 'â', 'ã', 'ä', 'å', 'æ', 'ç', 'è', 'é', 'ê', 'ë', 'ì', 'í', 'î', 'ï',
            'ð', 'ñ', 'ò', 'ó', 'ô', 'õ', 'ö', 'ø', 'ù', 'ú', 'û', 'ü', 'ý', 'þ', 'ÿ', 'ŕ',
        ];
        $semAcentos = [
            'A', 'A', 'A', 'A', 'A', 'A', 'AE', 'C', 'E', 'E', 'E', 'E', 'I', 'I', 'I', 'I',
            'D', 'N', 'O', 'O', 'O', 'O', 'O', 'O', 'U', 'U', 'U', 'U', 'Y', 'R', 's', 'B',
            'a', 'a', 'a', 'a', 'a', 'a', 'ae', 'c', 'e', 'e', 'e', 'e', 'i', 'i', 'i', 'i',
            'o', 'n', 'o', 'o', 'o', 'o', 'o', 'o', 'u', 'u', 'u', 'u', 'y', 'b', 'y', 'r',
        ];

        $resultado = [];
        foreach ($itens as $valor) {
            $limpo = trim($valor);
            if ($limpo === '') {
                continue;
            }
            $sem = str_replace($comAcentos, $semAcentos, mb_strtolower($limpo, 'UTF-8'));
            $resultado[] = [
                'key' => md5($sem),
                'value' => $limpo,
            ];
        }
        return $resultado;
    }
}
