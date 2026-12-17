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

        // 5. Cadastrar os 9 Eixos Temáticos (paleta diversificada BSC aprovada)
        $coresEixos = [
            'E1' => ['#7C1D25', 'bi bi-cash-stack'],
            'E2' => ['#137A3A', 'bi bi-gear-wide-connected'],
            'E3' => ['#B45309', 'bi bi-pie-chart-fill'],
            'E4' => ['#6B21A8', 'bi bi-emoji-smile'],
            'E5' => ['#1D429B', 'bi bi-check2-circle'],
            'E6' => ['#B44314', 'bi bi-megaphone'],
            'E7' => ['#0F6D85', 'bi bi-cpu'],
            'E8' => ['#4D7C0F', 'bi bi-shield-check'],
            'E9' => ['#9D174D', 'bi bi-people'],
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
                $q->where('nome', 'like', 'Plano Institucional%')
                  ->orWhere('nome', 'like', 'Plano Estratégico Institucional PGE-MA%')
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
                'nome' => 'Plano Institucional (Ciclo 2027–2030)',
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
                "As metodologias utilizadas neste Planejamento Estratégico englobam análises dos fatores ambientais internos e externos, criação e avaliação de Objetivos Estratégicos através de Balanced Scorecard e um detalhamento e acompanhamento de metas por meio de KR's (Metas) e Ações Setoriais.",
                'O Balanced Scorecard é uma metodologia de medição e avaliação do desempenho organizacional criada pelos professores Robert S. Kaplan (Harvard Business School) e David P. Norton (presidente da Balanced Scorecard Collaborative, Inc.), que vem sendo exaustivamente utilizada no setor privado. Contudo, devido às diferenças na forma de atuação de um ente público e um privado, faz-se necessário adaptar esta metodologia para o setor público. Em nosso mapa estratégico, definimos como pilares do BSC: 1. Sociedade e Resultado; 2. Processos Internos; 3. Governança e Orçamento; e 4. Pessoas, Tecnologia e Inovação.',
                'A construção deste Planejamento Estratégico resultou de um trabalho coletivo e contínuo desenvolvido entre 2025 e 2026, pautado pela escuta das unidades e pelo foco na realidade operacional da instituição. Em 2025, as atividades tiveram início com workshop voltado à apresentação da metodologia e à análise situacional, seguidos de reuniões com as chefias para a construção compartilhada dos indicadores e metas. Em 2026, o trabalho avançou por meio de reuniões presenciais e manifestações formalizadas em processos administrativos, promovendo o alinhamento de cenários necessário à elaboração dos cadernos de ações setoriais.',
                'Como fruto desse esforço integrado, a PGE-MA consolida três entregas complementares que aproximam a estratégia da rotina das equipes: este Documento do Planejamento Estratégico, que reúne as diretrizes e compromissos do ciclo; o software SIGMA (Sistema Integrado de Gestão de Metas e Ações), acompanhado de seu manual de usuários para viabilizar o acompanhamento contínuo da execução; e os Cadernos de Ações Setoriais, concebidos como guias práticos para orientar cada unidade sobre suas metas pactuadas e os caminhos para alcançá-las.',
                'O período de 2027 a 2030 apresenta alguns desafios importantes, mas, também, oportunidades significativas para a modernização e fortalecimento da PGE-MA. Este Planejamento Estratégico foi concebido a partir da visão inovadora da PGE-MA, que antecipou-se aos riscos e decidiu traçar a melhor estratégia para alcançar seus propósitos. Este documento também é fruto de uma ampla análise situacional, com contribuições coletadas diretamente dos procuradores, assessores e demais servidores, refletindo suas percepções, demandas e aspirações. Ele tem como objetivo não apenas aprimorar a eficiência e a eficácia das atividades institucionais, mas também alinhar todos os esforços à missão e visão da instituição.',
            ]),
            'historico' => implode("\n\n", [
                'A Procuradoria-Geral do Estado foi criada pela Lei Delegada nº 39, de 28 de novembro de 1969, com a atribuição específica de assistência jurídica, compreendendo a defesa e representação judicial do Estado, o assessoramento e consultoria aos Órgãos de Administração do Poder Executivo e a assistência judiciária aos necessitados.',
                'De início, o Procurador dos Feitos da Fazenda, o Consultor Jurídico e os Advogados do Estado passaram a integrar o Quadro da PGE, até que fosse fixado o Quadro próprio definitivo, estabelecido pela Lei Delegada nº 57, de 30 de abril de 1970.',
                'É de registrar-se a Lei nº 3543, de 22 de agosto de 1974, que reorganiza a PGE, e de outros diplomas legais que promoveram, em anos subsequentes, inclusive a estrutura organizacional desta Procuradoria, como o Decreto que aprova o Regimento Interno da PGE/MA. Hoje, a Procuradoria-Geral do Estado do Maranhão é regida pela Lei Complementar nº 20, de 30 de junho de 1994. Desde sua criação, a Procuradoria-Geral do Estado do Maranhão foi comandada por Advogados e Procuradores de Carreira de comprovada competência:',
                implode("\n", [
                    '• José de Ribamar Teixeira de Araújo (jan/1970 – mar/1975)',
                    '• Ernani Coutinho Nunes (mar/1975 – mar/1979)',
                    '• Pedro Leonel Pinto de Carvalho (mar/1979 – mar/1983)',
                    '• Nemias Nunes Carvalho (mar/1983 – mar/1987)',
                    '• Gervásio Protásio dos Santos (mar/1987 – jun/1987)',
                    '• Walber Carvalho de Matos (jun/1987 – mar/1991)',
                    '• Jorge Rachid Mubárack Maluf (mar/1991 – dez/1992)',
                    '• Ana Maria Dias Vieira (jan/1993 – fev/2005)',
                    '• Raimundo Ferreira Marques (fev/2005 – fev/2006)',
                    '• Ulisses César Martins de Sousa (fev/2006 – out/2006)',
                    '• Osvaldo Santos Cardoso (out/2006 – dez/2006)',
                    '• José Cláudio Pavão Santana (jan/2007 – abr/2009)',
                    '• Marcos Alessandro Coutinho Passos Lobo (abr/2009 – jul/2010)',
                    '• Helena Maria Cavalcanti Haickel (jul/2010 – dez/2014)',
                    '• Rodrigo Maia Rocha (jan/2015 – ago/2018)',
                    '• Bruno Tomé Fonseca (ago/2018 – out/2018)',
                    '• Rodrigo Maia Rocha (out/2018 – ago/2022)',
                    '• Valdenio Nogueira Caminha (ago/2022 – out/2025)',
                    '• Denílson Souza dos Reis Almeida (ago/2025 – dez/2026)',
                ]),
            ]),
            'infraestrutura' => implode("\n\n", [
                'A Procuradoria-Geral do Estado do Maranhão (PGE-MA) dispõe de uma infraestrutura física e de recursos humanos estrategicamente distribuída para assegurar a defesa dos interesses do Estado em todas as suas dimensões, garantindo agilidade, eficiência e especialização na prestação de seus serviços jurídicos.',
                'A sede administrativa da PGE-MA está localizada na Avenida Presidente Juscelino Kubitschek, Quadra 22, Lote 25, no bairro Quintas do Calhau, em São Luís. Este posicionamento na capital maranhense facilita o acesso e a interação com os Poderes Executivo, Legislativo e Judiciário, otimizando a atuação do órgão no coração das decisões estaduais.',
                'Para além da capital, a PGE-MA demonstra sua capilaridade e compromisso com a interiorização de suas atividades por meio de suas Subprocuradorias Regionais, mantendo unidades em cidades polo de grande relevância econômica e social, como Imperatriz e Timon. Essa descentralização permite uma atuação mais próxima das demandas locais e uma representação judicial mais efetiva nas diversas comarcas do estado.',
                'Completando sua presença estratégica, a Procuradoria mantém a Procuradoria Regional do Distrito Federal, sua representação em Brasília. Esta unidade é fundamental para a defesa dos interesses do Maranhão junto aos Tribunais Superiores e aos demais órgãos da administração pública federal.',
                'Um dos pilares da atuação estratégica da PGE-MA reside na alocação de Procuradores do Estado para atuarem de forma especializada e direta junto a Secretarias de Estado de áreas consideradas nevrálgicas para o desenvolvimento e a segurança da população maranhense. Atualmente, a Procuradoria garante suporte jurídico qualificado e contínuo a pastas de alta complexidade e impacto, como:',
                implode("\n", [
                    '• Secretaria de Estado da Saúde (SES): Atuação focada na análise de contratos, licitações de medicamentos e equipamentos, defesa em ações de judicialização da saúde e consultoria para a implementação de políticas públicas sanitárias.',
                    '• Secretaria de Estado da Educação (SEDUC): Assessoramento em matéria de convênios, gestão de pessoal, licitações para infraestrutura e programas educacionais, e defesa do Estado em demandas relacionadas à educação.',
                    '• Secretaria de Estado da Fazenda (SEFAZ): Atuação crucial na consultoria tributária, no contencioso fiscal, na recuperação de ativos e na análise de projetos de lei que impactam a arrecadação e o equilíbrio fiscal do Estado.',
                    '• Secretaria de Estado da Segurança Pública (SSP): Suporte jurídico em licitações para aquisição de equipamentos e tecnologias, análise de procedimentos administrativos disciplinares, elaboração de pareceres em matéria de segurança e defesa do Estado em ações envolvendo as forças policiais.',
                    '• PROCON e DETRAN: Presta consultoria e orientação jurídica em processos administrativos e representa as autarquias em demandas administrativas e judiciais.',
                ]),
                'Quanto à capacitação contínua, a Escola Superior de Advocacia Pública da Procuradoria Geral do Estado do Maranhão - ESAP é órgão auxiliar da Procuradoria Geral do Estado, cuja competência é promover o aprimoramento, atualização e capacitação profissional e cultural dos Procuradores do Estado e demais integrantes do seu quadro de pessoal, organizar e promover cursos de pós-graduação e de programa de residência jurídica, efetivar a organização sistemática de pareceres, trabalhos forenses, legislação, doutrina e jurisprudência, bem como buscar a melhoria das condições de trabalho, tudo nos termos da regulamentação editada em resolução do Conselho Superior da Procuradoria Geral do Estado. Integra a gestão da ESAP a Biblioteca Dr. Mário Coutinho, que compõe um espaço dedicado ao conhecimento e à cultura jurídica, além do Arquivo Jurídico da PGE-MA.',
            ]),
            'diagnostico_workshop' => implode("\n\n", [
                '### 2.1.1 Contexto e Propósito Institucional',
                'Em 23 de abril de 2025, a Procuradoria-Geral do Estado do Maranhão (PGE-MA) realizou o Workshop de Planejamento Estratégico, reunindo o Procurador-Geral do Estado, Procuradores-Chefes de Procuradorias Especializadas, Diretores Setoriais e lideranças das unidades de gestão e apoio técnico-administrativo.',
                'O evento constituiu o principal marco de governança participativa para o ciclo estratégico 2027-2030. Seu propósito central consistiu em engajar o corpo diretivo da instituição no processo de formulação estratégica, conectando as diretrizes globais de modernização e resolutividade à realidade material e operacional de cada setor. A condução dos trabalhos orientou-se pelo princípio de que o planejamento institucional não deve configurar um documento formal estático, mas um instrumento dinâmico e pactuado, capaz de guiar decisões orçamentárias, aperfeiçoar processos de trabalho, fortalecer a atuação jurídica preventiva e valorizar o capital humano da PGE-MA.',
                '### 2.1.2 Diagnóstico Situacional e Evidências Empíricas Apresentadas',
                'Como subsídio técnico prioritário para as discussões, foram apresentados os dados consolidados da “Pesquisa de Clima, Percepção e Gestão Interna da PGE-MA”, respondida por 95 integrantes do quadro pessoal, dentre os procuradores, assessores e servidores, através da intranet da instituição. Os achados quantitativos forneceram o diagnóstico de base sobre as principais forças e gargalos vivenciados no cotidiano da instituição:',
                implode("\n", [
                    '• Sobrecarga de Trabalho e Volume Processual: 64,2% dos respondentes identificaram o excesso de demanda como o maior desafio e obstáculo ao alcance da eficiência desejada, demonstrando a necessidade urgente de automatização de fluxos, padronização de peças e triagem inteligente.',
                    '• Disparidade de Percepção entre Carreiras: A pesquisa revelou uma assimetria sensível no sentimento de valorização profissional: enquanto 67,6% dos procuradores declararam sentir-se valorizados e reconhecidos, 62,8% dos servidores de apoio relataram desvalorização funcional. Essa evidência justificou a inclusão prioritária de metas voltadas à estruturação das carreiras de apoio, bem-estar institucional e retenção de talentos.',
                    '• Comunicação Interna e Fluxo de Decisões: 55,2% dos colaboradores classificaram a comunicação interna como ineficiente (índice composto por 57,3% dos servidores e 50,0% dos procuradores). Somado a isso, 54,0% relataram sentir-se insuficientemente informados acerca de decisões e transformações administrativas, indicando a premência de novos canais corporativos e maior transparência gerencial.',
                    '• Capacitação Contínua e Infraestrutura: Houve demanda unânime por cursos práticos promovidos pela Escola Superior da Advocacia Pública (ESAP), voltados a novas tecnologias e inteligência artificial, além da substituição de equipamentos defasados e institucionalização de governança de TIC.',
                ]),
            ]),
            'diagnostico_alinhamento' => implode("\n\n", [
                'Após a realização do Workshop de Planejamento Estratégico em 23 de abril de 2025, o processo de construção do Plano Estratégico da Procuradoria-Geral do Estado do Maranhão (PGE-MA) avançou da etapa de mobilização coletiva para a fase de validação tática e saneamento descentralizado nas unidades.',
                'A Procuradoria-Geral Adjunta para Assuntos Estratégicos conduziu durante todo o ano de 2025 e de 2026 rodadas bilaterais de alinhamento com as lideranças e chefias das unidades finalísticas e administrativas da instituição. O objetivo central dessa etapa consistiu em superar o risco de fixação de metas estritamente verticais (top-down), promovendo um processo de escuta ativa e calibragem pragmática dos objetivos, resultados-chave (OKRs/KRs) e matrizes de ação 5W2H, ajustando-os à realidade orçamentária, normativa, de pessoal e de infraestrutura de cada setor. As primeiras reuniões realizadas ainda em 2025 serviram para definir a abrangência dos Resultados-Chave, a partir do contexto específico de cada unidade. Indicadores de desempenho tradicionais precisaram ser ajustados ou suprimidos, para evitar impossibilidade material de mensuração de seu desempenho. As metas (KRs) pactuadas estão listadas no capítulo 3 deste documento.',
                'O ano de 2026 serviu para que a Procuradoria-Geral Adjunta para Assuntos Estratégicos realizasse novos encontros com os setores da PGE-MA. O objetivo dessas reuniões foi a coleta de subsídios para a formulação de cadernos de planos de ação próprios para as unidades. Os planos de ação construídos de forma conjunta servirão como iniciativas orientadoras para os gestores durante todo o ciclo do Planejamento da PGE-MA e estão disponíveis para gestores e demais servidores dentro da plataforma de acompanhamento de metas e ações setoriais.',
                'Ressalta-se que este Planejamento Estratégico não é um documento rígido e imutável. Seus elementos podem e devem ser acompanhados e reajustados conforme a percepção da direção da instituição. O realinhamento é exigido sempre que nos depararmos com barreiras que dificultem a execução das ações planejadas, ou quando nitidamente subestimadas por análise ambiental incompleta.',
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
                'Gestão eficaz e orientada a indicadores e projetos estruturantes',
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
            'pestal' => [
                'politico' => implode("\n", [
                    'Alinhamento estratégico com as prioridades e diretrizes do Governo do Estado do Maranhão;',
                    'Segurança jurídica e orientação preventiva para viabilização de grandes políticas públicas estaduais.',
                ]),
                'economico' => implode("\n", [
                    'Incremento da arrecadação direta da Dívida Ativa tributária e não tributária;',
                    'Otimização dos gastos públicos operacionais e contenção de passivos contingentes do Estado.',
                ]),
                'social' => implode("\n", [
                    'Melhoria contínua da experiência do usuário dos serviços prestados pela PGE-MA;',
                    'Aproximação da advocacia pública com a sociedade maranhense e fortalecimento da transparência ativa.',
                ]),
                'tecnologico' => implode("\n", [
                    'Transformação digital acelerada;',
                    'Implementação de novas ferramentas de IA generativa, automação e integração de dados fiscais.',
                ]),
                'ambiental' => implode("\n", [
                    'Fomento à sustentabilidade e práticas ESG na gestão administrativa da PGE-MA;',
                    'Desmobilização de bens inservíveis e redução sistemática do uso de papel e consumíveis.',
                ]),
                'legal' => 'Conformidade plena com a Nova Lei de Licitações (Lei nº 14.133/2021), CPC e precedentes vinculantes dos Tribunais Superiores (STF/STJ).',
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
