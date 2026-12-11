<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Usuario;
use App\V2\GestaoRiscos\GestaoRiscosService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Popula as tabelas de Gestão de Riscos Institucionais com os 32 riscos oficiais do
 * "Relatório Prévio sobre Riscos Institucionais da PGE-MA" (Referência 2026 — 10/03/2026).
 *
 * Idempotente por código (`R-01` a `R-32`): atualiza se já existir, cria se ainda não existir.
 */
class RiscosInstitucionais2026Seeder extends Seeder
{
    public function run(): void
    {
        $db = DB::connection('tenant');
        $service = app(GestaoRiscosService::class);

        $planejamentoId = $db->table('planejamentos')
            ->whereNull('deleted_at')
            ->orderByDesc('data_inicio')
            ->value('id');

        $unidadesBySigla = $db->table('unidades')
            ->whereNull('deleted_at')
            ->pluck('id', 'sigla')
            ->mapWithKeys(fn($id, $sigla) => [strtoupper(trim((string) $sigla)) => (string) $id])
            ->all();

        $usuario = Usuario::query()
            ->whereNull('deleted_at')
            ->orderByRaw("CASE WHEN email = 'admin@pge.ma.gov.br' THEN 0 ELSE 1 END")
            ->first();

        if ($usuario === null) {
            throw new \RuntimeException('Nenhum usuário ativo encontrado no tenant para registrar os riscos.');
        }

        $riscos = $this->definicoesRiscos2026();
        $criados = 0;
        $atualizados = 0;

        foreach ($riscos as $def) {
            $existenteId = $db->table('riscos')
                ->where('codigo', $def['codigo'])
                ->whereNull('deleted_at')
                ->value('id');

            $siglas = $def['unidades'];
            $unidadeGestoraId = $unidadesBySigla[$siglas[0]] ?? null;
            $unidadesPayload = [];
            foreach ($siglas as $idx => $sigla) {
                $uId = $unidadesBySigla[$sigla] ?? null;
                if (!$uId) {
                    continue;
                }
                if ($idx === 0) {
                    continue; // sincronizarUnidades já inclui unidade_gestora_id como DONO
                }
                $unidadesPayload[] = [
                    'unidade_id' => $uId,
                    'papel' => 'CORRESPONSAVEL',
                ];
            }

            $probabilidade = match ($def['atuacao']) {
                'MAXIMA', 'ALTA' => 4,
                'MEDIA' => 3,
                default => 2,
            };
            $impacto = match ($def['relevancia']) {
                'MAXIMA' => 5,
                'ALTA' => 4,
                'MODERADA' => 3,
                default => 2,
            };
            $prioridadeSugerida = match ($def['atuacao']) {
                'MAXIMA' => 'MAXIMA',
                'ALTA' => 'ALTA',
                'MEDIA' => 'MEDIA',
                default => 'BAIXA',
            };

            $medidasAdotadas = array_map(fn(array $m) => [
                'categoria' => $m['categoria'] ?? 'Medida Institucional',
                'titulo' => $m['titulo'],
                'descricao' => $m['descricao'] ?? null,
                'prioridade' => $prioridadeSugerida,
                'status' => 'EM_ANDAMENTO',
            ], $def['adotadas']);

            $providenciasSugeridas = array_map(fn(string $texto) => [
                'categoria' => 'Providência Sugerida (2026)',
                'titulo' => mb_strlen($texto) > 220 ? mb_substr($texto, 0, 217) . '...' : $texto,
                'descricao' => mb_strlen($texto) > 220 ? $texto : null,
                'prioridade' => $prioridadeSugerida,
                'status' => 'PLANEJADA',
            ], $def['sugeridas']);

            $payload = [
                'codigo' => $def['codigo'],
                'titulo' => $def['titulo'],
                'descricao_evento' => $def['evento'],
                'categoria' => $def['categoria'],
                'origem_diagnostico' => 'LIVRE',
                'origem_referencia_texto' => "Relatório Prévio sobre Riscos Institucionais da PGE-MA (Referência 2026 — 10/03/2026; atualização do relatório de 10/10/2024). Responsáveis no relatório: {$def['responsaveis_texto']}.",
                'planejamento_id' => $planejamentoId,
                'unidade_gestora_id' => $unidadeGestoraId,
                'relevancia' => $def['relevancia'],
                'necessidade_atuacao' => $def['atuacao'],
                'probabilidade' => $probabilidade,
                'impacto' => $impacto,
                'status' => 'EM_TRATAMENTO',
                'proxima_revisao_em' => '2026-12-31',
                'medidas_adotadas' => $medidasAdotadas,
                'providencias_sugeridas' => $providenciasSugeridas,
                'unidades' => $unidadesPayload,
            ];

            $res = $service->salvarRisco($existenteId ? (string) $existenteId : null, $payload, $usuario);

            if ($existenteId) {
                $atualizados++;
            } else {
                $criados++;
                // Ajusta data da revisão inicial para a data oficial do relatório (10/03/2026)
                if (!empty($res['id'])) {
                    $db->table('riscos_revisoes')
                        ->where('risco_id', $res['id'])
                        ->update([
                            'data_revisao' => '2026-03-10 10:00:00',
                            'parecer_ciclo' => 'Carga inicial conforme Relatório Prévio sobre Riscos Institucionais da PGE-MA (10/03/2026 — Referência 2026).',
                        ]);
                }
            }
        }

        if ($this->command) {
            $this->command->info("Riscos Institucionais (Ref. 2026): {$criados} criados, {$atualizados} atualizados.");
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function definicoesRiscos2026(): array
    {
        return [
            [
                'codigo' => 'R-01',
                'titulo' => 'Perda de prazos',
                'evento' => 'Falta de prática do ato processual tempestivo na defesa do Estado.',
                'categoria' => 'OPERACIONAL',
                'relevancia' => 'ALTA',
                'atuacao' => 'MAXIMA',
                'unidades' => ['PGAAE', 'CG', 'PGAAJ'],
                'responsaveis_texto' => 'PGAAE, Corregedoria e Chefes das Procuradorias Especializadas',
                'adotadas' => [
                    ['categoria' => 'Monitoramento Ativo', 'titulo' => 'Monitoramento Ativo', 'descricao' => 'Manutenção de monitoramento constante com auxílio da PGAAE.'],
                    ['categoria' => 'Dashboards e Relatórios', 'titulo' => 'Dashboards e Relatórios', 'descricao' => 'Finalização e entrega de dashboards para as procuradorias especializadas para monitoramento de expedientes, atos processuais e prazos perdidos. Acompanhamentos mensais seguem sendo feitos, com envio de informações aos chefes.'],
                    ['categoria' => 'Proposta de PA', 'titulo' => 'Proposta de PA', 'descricao' => 'Sugestão de abertura de Processo Administrativo no SPA por atraso, fechado somente após justificativa.'],
                    ['categoria' => 'Treinamentos/Cobrança', 'titulo' => 'Treinamentos/Cobrança', 'descricao' => 'Realização de treinamentos em unidades como Judicial, Juizado Especial e Execuções.'],
                    ['categoria' => 'Encaminhamentos Recentes', 'titulo' => 'Encaminhamentos Recentes', 'descricao' => 'Definição de elaboração de catálogo de processos com eventuais prazos perdidos e envio de ofício ao TJMA sobre a gestão de prazos, devido a erros de integração SPA/PJe.'],
                ],
                'sugeridas' => [
                    'Correção das dashboards das Procuradorias Especializadas para que sejam informadas a quantidade de expedientes distribuídos, os atos praticados e os prazos perdidos, possibilitando o acompanhamento por parte dos chefes.',
                    'Promover treinamentos específicos e disponibilizar tutoriais acerca dos encerramentos de prazos no SPA.',
                    'Acompanhamento dos relatórios gerenciais do SPA, com envio de mensagens no WhatsApp e SMS aos procuradores de cada processo.',
                    'Alimentar e administrar o Monitor PGE 1.0 para processos estratégicos.',
                    'Realizar correições ordinárias e extraordinárias e elaborar plano de saneamento dos erros detectados.',
                ],
            ],
            [
                'codigo' => 'R-02',
                'titulo' => 'Problemas persistentes com o SPA',
                'evento' => 'Bugs e inconsistências no sistema de gestão de processos da PGE.',
                'categoria' => 'TECNOLOGICO',
                'relevancia' => 'ALTA',
                'atuacao' => 'MAXIMA',
                'unidades' => ['PGAAE'],
                'responsaveis_texto' => 'PGAAE',
                'adotadas' => [
                    ['categoria' => 'Capacitação de Gestores', 'titulo' => 'Capacitação de Gestores', 'descricao' => 'Avanço na capacitação de gestores, com treinamentos técnicos realizados pela COREPLAN.'],
                    ['categoria' => 'Limitações', 'titulo' => 'Limitações', 'descricao' => 'Foi reconhecida a limitação estrutural e a ausência de equipe própria de TI, que dificultam a internalização do conhecimento.'],
                    ['categoria' => 'Solicitação de Equipe Interna', 'titulo' => 'Solicitação de Equipe Interna', 'descricao' => 'Foi solicitada a formação de uma equipe interna (analista, técnico e estagiário) para suporte ao sistema.'],
                    ['categoria' => 'Ações Previstas', 'titulo' => 'Ações Previstas', 'descricao' => 'Ações como treinar gestores para autonomia e exigir o cumprimento da cláusula contratual de transferência de conhecimento.'],
                ],
                'sugeridas' => [
                    'Treinar gestores para obtenção de autonomia, a fim de sanar problemas de pequena dimensão.',
                    'Exigir cumprimento por parte da COREPLAN da cláusula contratual de transferência de conhecimento.',
                    'Formar equipe própria de TI para assumir a gestão do sistema.',
                ],
            ],
            [
                'codigo' => 'R-03',
                'titulo' => 'SPA não captura todos os expedientes do PJE',
                'evento' => 'Não captura de expedientes (intimações e citações) enviados pelo PJe.',
                'categoria' => 'TECNOLOGICO',
                'relevancia' => 'MAXIMA',
                'atuacao' => 'MEDIA',
                'unidades' => ['PGAAE'],
                'responsaveis_texto' => 'PGAAE',
                'adotadas' => [
                    ['categoria' => 'Rastreamento e Checagem', 'titulo' => 'Rastreamento e Checagem', 'descricao' => 'Desenvolvimento em andamento da funcionalidade "GPS do Expediente" (rastreamento de expedientes no SPA).'],
                    ['categoria' => 'Checagem Manual', 'titulo' => 'Checagem Manual', 'descricao' => 'A checagem manual dos dados extraídos tem sido feita para mitigar falhas na distribuição.'],
                    ['categoria' => 'Problema Recorrente', 'titulo' => 'Problema Recorrente', 'descricao' => 'Em setembro, foi discutido que os erros de integração entre SPA e PJe continuam causando defasagem de 5 a 7 dias úteis e duplicidade de intimações.'],
                ],
                'sugeridas' => [
                    'GPS do expediente – funcionalidade no SPA que demonstre o caminho de cada expediente, desde a chegada na PGE até o armazenamento.',
                    'Notificação diária do PJe sinalizando a quantidade de intimações emitidas para a Procuradoria, a fim de confrontar com os números recebidos pelo SPA.',
                ],
            ],
            [
                'codigo' => 'R-04',
                'titulo' => 'Risco de queda na arrecadação',
                'evento' => 'Redução da arrecadação na recuperação da dívida ativa.',
                'categoria' => 'ORCAMENTARIO',
                'relevancia' => 'ALTA',
                'atuacao' => 'MEDIA',
                'unidades' => ['PGAAE', 'PCF', 'PDA'],
                'responsaveis_texto' => 'PGAAE, Coordenador das Procuradorias Fiscais e Chefia da Procuradoria da Dívida Ativa',
                'adotadas' => [
                    ['categoria' => 'Cobrança Administrativa', 'titulo' => 'Cobrança Administrativa', 'descricao' => 'Implantação da cobrança administrativa via protesto está em fase final, com APIs da SEFAZ integradas. O protesto, retomado em Set/2024, gerou melhorias na recuperação de créditos.'],
                    ['categoria' => 'Integração de Sistemas', 'titulo' => 'Integração de Sistemas', 'descricao' => 'Convênio em andamento com a SEFAZ para integração de sistemas e facilitação da cobrança administrativa.'],
                    ['categoria' => 'SERASA e CADIN', 'titulo' => 'SERASA e CADIN', 'descricao' => 'Celebração de convênio com o SERASA para acesso direto ao sistema de negativação. Inscrição de devedores no CADIN concluída.'],
                    ['categoria' => 'Intercâmbio', 'titulo' => 'Intercâmbio', 'descricao' => 'Realizado intercâmbio com a PGE do Ceará para boas práticas.'],
                    ['categoria' => 'PROFISCO III', 'titulo' => 'PROFISCO III', 'descricao' => 'Ações para adesão ao PROFISCO III em fase conclusiva.'],
                    ['categoria' => 'Índice de Arrecadação', 'titulo' => 'Índice de Arrecadação', 'descricao' => 'O índice de arrecadação da dívida ativa é um dos mais altos do país (3,02%).'],
                ],
                'sugeridas' => [
                    'Considerar os impactos da Reforma Tributária e adotar medidas contingenciais.',
                    'Aperfeiçoar o fluxo de cobrança de honorários.',
                ],
            ],
            [
                'codigo' => 'R-05',
                'titulo' => 'Risco de deterioração do arquivo da PGE',
                'evento' => 'Perda documental no arquivo da PGE.',
                'categoria' => 'OPERACIONAL',
                'relevancia' => 'MODERADA',
                'atuacao' => 'MEDIA',
                'unidades' => ['ESAP'],
                'responsaveis_texto' => 'Diretoria da ESAP',
                'adotadas' => [
                    ['categoria' => 'Gestão Arquivística', 'titulo' => 'Contratação de arquivista', 'descricao' => 'Contratação de profissional arquivista para gestão documental.'],
                    ['categoria' => 'Acordo', 'titulo' => 'Acordo de cooperação com a FAPEMA', 'descricao' => 'Acordo de cooperação com a FAPEMA para auxílio na gestão documental.'],
                    ['categoria' => 'Digitalização', 'titulo' => 'Digitalização de processos administrativos', 'descricao' => 'Ênfase na necessidade de digitalizar processos administrativos e enviar documentos para o arquivo após o encerramento.'],
                ],
                'sugeridas' => [
                    'Busca de recursos para a estruturação material do arquivo.',
                    'Manutenção do convênio com a FAPEMA.',
                    'Aproximação da equipe do arquivo com a empresa contratada para melhorar a gestão arquivística.',
                ],
            ],
            [
                'codigo' => 'R-06',
                'titulo' => 'Riscos inerentes à falta de gestão de contratos Administrativos (legalidade, vigência, responsabilidade contratual e litígio)',
                'evento' => 'Risco de descontinuidade contratual que pode ensejar a interrupção de prestação de serviços, bem como o aumento da onerosidade dos contratos em razão da falta de gestão contratual.',
                'categoria' => 'JURIDICO',
                'relevancia' => 'MODERADA',
                'atuacao' => 'MINIMA',
                'unidades' => ['PGA', 'PGAAE'],
                'responsaveis_texto' => 'PGADJ/PGAAE',
                'adotadas' => [
                    ['categoria' => 'Acompanhamento', 'titulo' => 'Acompanhamento periódico de contratos', 'descricao' => 'Ações de acompanhamento periódico da execução e vigência dos contratos e designação de servidora para tarefas de conformidade.'],
                ],
                'sugeridas' => [
                    'Criar meios para dar impulso adequado à tramitação de processos administrativos, a fim de eliminar os prejuízos decorrentes de contratação tardia.',
                    'Elaborar fluxo do processo administrativo e destacar servidor para impulsionamento em cada etapa.',
                    'Desenvolver ferramenta de acompanhamento de vigência contratual.',
                ],
            ],
            [
                'codigo' => 'R-07',
                'titulo' => 'Risco de não execução do orçamento',
                'evento' => 'A não implementação das ações previstas no orçamento, o que acarreta a redução de recursos disponíveis para o ano seguinte.',
                'categoria' => 'ORCAMENTARIO',
                'relevancia' => 'MODERADA',
                'atuacao' => 'MINIMA',
                'unidades' => ['PGA', 'PGE-MA'],
                'responsaveis_texto' => 'PGADJ e PGE',
                'adotadas' => [
                    ['categoria' => 'Planejamento', 'titulo' => 'Renovação antecipada de contratos', 'descricao' => 'Necessidade de fazer pedidos de renovação de contratos de forma antecipada para evitar atrasos.'],
                    ['categoria' => 'Execução', 'titulo' => 'Impulsionar os processos em andamento para rápida conclusão', 'descricao' => null],
                    ['categoria' => 'Licitações', 'titulo' => 'Criar a rotina de início de processos licitatórios com antecedência', 'descricao' => null],
                    ['categoria' => 'Monitoramento', 'titulo' => 'Acompanhar mensalmente a execução das ações previstas nos programas da PGE no orçamento', 'descricao' => null],
                ],
                'sugeridas' => [
                    'Impulsionar os processos em andamento para rápida conclusão.',
                    'Criar a rotina de início de processos licitatórios com antecedência.',
                    'Acompanhar mensalmente a execução das ações previstas nos programas da PGE no orçamento.',
                ],
            ],
            [
                'codigo' => 'R-08',
                'titulo' => 'Falta de recursos para renovação de contrato (SPA)',
                'evento' => 'Com o fim do PROFISCO II, a PGE ficou desprovida de recursos para dar continuidade aos projetos importantes iniciados com as verbas do financiamento do BID.',
                'categoria' => 'ORCAMENTARIO',
                'relevancia' => 'MODERADA',
                'atuacao' => 'MEDIA',
                'unidades' => ['PGE-MA', 'PGAAE', 'PGA'],
                'responsaveis_texto' => 'PGE, PGAAE e PGADJ',
                'adotadas' => [
                    ['categoria' => 'Renovação', 'titulo' => 'Contrato renovado com apoio da SEFAZ', 'descricao' => 'O contrato foi renovado com o apoio da SEFAZ.'],
                    ['categoria' => 'Orçamento', 'titulo' => 'Garantia de verbas orçamentárias', 'descricao' => 'Garantir verbas no orçamento para que, no próximo ano, não se passe pelas mesmas dificuldades deste ano.'],
                    ['categoria' => 'Suplementação', 'titulo' => 'Ofício à SEPLAN solicitando suplementação orçamentária', 'descricao' => 'Encaminhar ofício à SEPLAN, pedindo suplementação orçamentária em janeiro, com o intuito de garantir o pagamento dos três últimos meses de contrato do próximo ano.'],
                ],
                'sugeridas' => [
                    'Garantir verbas no orçamento para que, no próximo ano, não se passe pelas mesmas dificuldades deste ano.',
                ],
            ],
            [
                'codigo' => 'R-09',
                'titulo' => 'Recursos Financeiros Reduzidos – contratos sem cobertura no orçamento',
                'evento' => 'O orçamento da PGE-MA é extremamente reduzido a ponto de pôr em risco o cumprimento razoável da sua missão institucional. Em comparação com outras PGEs do país, fica evidente o quanto são reduzidos os recursos destinados para esta instituição.',
                'categoria' => 'ORCAMENTARIO',
                'relevancia' => 'ALTA',
                'atuacao' => 'MAXIMA',
                'unidades' => ['PGE-MA', 'PGAAE', 'PGA'],
                'responsaveis_texto' => 'PGE, PGAAE e PGADJ',
                'adotadas' => [
                    ['categoria' => 'Constatação', 'titulo' => 'Constatação', 'descricao' => 'Não houve redução, exceto na manutenção predial.'],
                    ['categoria' => 'Busca de Recursos', 'titulo' => 'Busca de Recursos', 'descricao' => 'Recomendação de elaboração de projetos específicos com pedido de suplementação orçamentária.'],
                ],
                'sugeridas' => [
                    'Aprovar o PL do fundo.',
                    'Exigir o cumprimento do orçamento previsto no PPA.',
                    'Buscar novos recursos com projetos já elaborados previamente.',
                ],
            ],
            [
                'codigo' => 'R-10',
                'titulo' => 'Defasagem quanto à qualificação dos procuradores e queda na qualidade da consultoria e da defesa do Estado',
                'evento' => 'Desatualização quanto ao conhecimento jurídico dos procuradores, em face das mudanças legislativas e jurisprudenciais constantes.',
                'categoria' => 'PESSOAS',
                'relevancia' => 'ALTA',
                'atuacao' => 'MEDIA',
                'unidades' => ['ESAP'],
                'responsaveis_texto' => 'Diretoria da ESAP',
                'adotadas' => [
                    ['categoria' => 'Capacitação', 'titulo' => 'Oferta de diversos cursos e capacitações (Licitação, Oratória, IA, Tributária, Improbidade)', 'descricao' => null],
                    ['categoria' => 'Inovação', 'titulo' => 'Criação do INOVA-PGE', 'descricao' => null],
                ],
                'sugeridas' => [
                    'Criar políticas de incentivos voltadas ao aperfeiçoamento continuado.',
                    'Promover cursos de atualização de legislação, jurisprudência e novas tecnologias.',
                    'Investir em tecnologia e otimização na execução de atividades repetitivas.',
                    'Incentivar os procuradores e assessores a utilizar as ferramentas de IA.',
                    'Realizar workshops sobre temas relacionados à atividade diária na PGE.',
                    'Criar programa de recompensa por bom desempenho.',
                    'Criar programa de intercâmbio entre PGEs.',
                ],
            ],
            [
                'codigo' => 'R-11',
                'titulo' => 'Falta de Padronização na defesa processual do Estado',
                'evento' => 'Ausência de estratégia uniforme na atuação processual, sendo necessário disponibilizar mecanismos para que o conhecimento específico de um procurador seja compartilhado com os demais.',
                'categoria' => 'JURIDICO',
                'relevancia' => 'MODERADA',
                'atuacao' => 'MEDIA',
                'unidades' => ['PGAAE', 'PGAAJ', 'ESAP'],
                'responsaveis_texto' => 'PGAAE, Chefes das Procuradorias Especializadas, Diretoria da ESAP e PGAAJ',
                'adotadas' => [
                    ['categoria' => 'Assistente de Petição', 'titulo' => 'Assistente de Petição', 'descricao' => 'Implantação da primeira fase do Assistente de Petição, garantindo padronização.'],
                    ['categoria' => 'Uso', 'titulo' => 'Uso do Assistente de Petição', 'descricao' => 'Utilização do Assistente de Petição foi ressaltada, com mais de mil petições cadastradas em um mês no setor de Execuções.'],
                    ['categoria' => 'Incentivo', 'titulo' => 'Incentivo às chefias', 'descricao' => 'Chefias das especializadas são estimuladas a colaborar com o envio de modelos.'],
                ],
                'sugeridas' => [
                    'Estimular e dar apoio às chefias para que se efetue o cadastramento das peças de todas as especializadas no Assistente de Petição.',
                    'Implantar as fases seguintes do Assistente de Petição.',
                ],
            ],
            [
                'codigo' => 'R-12',
                'titulo' => 'Insegurança quanto à proteção de dados',
                'evento' => 'Não se tem o nível desejável de segurança de dados institucionais, tanto na questão dos autos dos processos judiciais quanto nas informações de terceiros sob posse da PGE.',
                'categoria' => 'TECNOLOGICO',
                'relevancia' => 'MODERADA',
                'atuacao' => 'MEDIA',
                'unidades' => ['PGE-MA', 'PGAAE', 'PGA', 'ESAP'],
                'responsaveis_texto' => 'PGE, PGAAE, PGADJ e Diretoria da ESAP',
                'adotadas' => [
                    ['categoria' => 'Aquisição de Equipamentos/Softwares', 'titulo' => 'Aquisição de Equipamentos/Softwares', 'descricao' => 'Início do processo de aquisição de softwares de proteção de dados e equipamentos de backup em andamento.'],
                    ['categoria' => 'Ferramentas Internas', 'titulo' => 'Ferramentas Internas', 'descricao' => 'Implementação de ferramentas internas como PDF-PGE e CHAT-PGE.'],
                    ['categoria' => 'Palestras', 'titulo' => 'Palestras sobre LGPD', 'descricao' => 'Proposta de palestras sobre a Lei Geral de Proteção de Dados Pessoais.'],
                    ['categoria' => 'Recursos', 'titulo' => 'Desafio orçamentário', 'descricao' => 'Falta de recursos financeiros é um desafio para a conclusão do processo de aquisição.'],
                ],
                'sugeridas' => [
                    'Adquirir equipamentos de informática para backup.',
                    'Palestras e debates sobre a Lei de Proteção de Dados.',
                    'Treinamentos dos procuradores e demais servidores para utilização da plataforma Procuradoria-PDF.',
                    'Adotar medidas para a PGE se enquadrar nas normas da LGPD.',
                ],
            ],
            [
                'codigo' => 'R-13',
                'titulo' => 'Arquivos dos processos administrativos',
                'evento' => 'Ausência de um acervo concentrado e consolidado na PGE dos arquivos referentes aos processos administrativos eletrônicos.',
                'categoria' => 'OPERACIONAL',
                'relevancia' => 'BAIXA',
                'atuacao' => 'MINIMA',
                'unidades' => ['ESAP', 'PGA'],
                'responsaveis_texto' => 'Diretoria da ESAP e PGADJ',
                'adotadas' => [
                    ['categoria' => 'SEI', 'titulo' => 'Criação no SEI de uma unidade denominada "Arquivo" (ARQ/PGE)', 'descricao' => null],
                    ['categoria' => 'Digitalização', 'titulo' => 'Orientação para digitalização de processos administrativos', 'descricao' => null],
                ],
                'sugeridas' => [
                    'Fazer download dos processos administrativos e armazená-los em uma unidade externa.',
                ],
            ],
            [
                'codigo' => 'R-14',
                'titulo' => 'Obsolescência de equipamentos de informática',
                'evento' => 'Perda da funcionalidade adequada dos equipamentos de informática pelo decurso do tempo.',
                'categoria' => 'TECNOLOGICO',
                'relevancia' => 'ALTA',
                'atuacao' => 'MEDIA',
                'unidades' => ['PGE-MA', 'PGA'],
                'responsaveis_texto' => 'PGE e PGADJ',
                'adotadas' => [
                    ['categoria' => 'Levantamento de Necessidades', 'titulo' => 'Levantamento de Necessidades', 'descricao' => 'Novo levantamento das necessidades de equipamentos em cada setor será realizado.'],
                    ['categoria' => 'Recursos Insuficientes', 'titulo' => 'Recursos Insuficientes', 'descricao' => 'Orçamento de R$ 100 mil é considerado insuficiente (cobre menos de 20 computadores), sendo proposta a busca por complementação orçamentária.'],
                    ['categoria' => 'Ações Previstas', 'titulo' => 'Ações Previstas', 'descricao' => 'Buscar recursos além dos orçamentários para demandas urgentes.'],
                ],
                'sugeridas' => [
                    'Aplicar adequadamente os recursos do BID.',
                ],
            ],
            [
                'codigo' => 'R-15',
                'titulo' => 'Falta de Pessoal de Tecnologia',
                'evento' => 'Ausência de equipe mínima para efetuar a manutenção do SPA, nem mesmo para a elaboração de projetos na área de tecnologia e inovação.',
                'categoria' => 'PESSOAS',
                'relevancia' => 'ALTA',
                'atuacao' => 'MAXIMA',
                'unidades' => ['PGA'],
                'responsaveis_texto' => 'PGADJ',
                'adotadas' => [
                    ['categoria' => 'Valorização', 'titulo' => 'Valorização de voluntários do INOVA', 'descricao' => 'Implementação de pequena gratificação via Hora Extra Especial para voluntários do INOVA.'],
                    ['categoria' => 'Sugestão de Contratação', 'titulo' => 'Sugestão de Contratação', 'descricao' => 'Sugestão de que a direção busque junto ao governador mais assessores específicos de TI, pois a contratação direta é inviável.'],
                    ['categoria' => 'Parceria', 'titulo' => 'Parceria com UEMA, UNDB e ATI', 'descricao' => 'Solicitado que membros com conhecimento técnico sugiram objetos de parceria com UEMA, UNDB e ATI.'],
                ],
                'sugeridas' => [
                    'Arregimentar procuradores voluntários para aprender a usar as ferramentas digitais.',
                    'Celebrar parceria com UEMA, UNDB e ATI.',
                    'Contratar mais profissionais da área de tecnologia.',
                ],
            ],
            [
                'codigo' => 'R-16',
                'titulo' => 'Conduta Imprópria de Servidores',
                'evento' => 'Prática de atos ou condutas indesejáveis na condição de servidor da PGE.',
                'categoria' => 'INTEGRIDADE',
                'relevancia' => 'ALTA',
                'atuacao' => 'MINIMA',
                'unidades' => ['ESAP', 'CG', 'OUV', 'SGA'],
                'responsaveis_texto' => 'Diretoria da ESAP, Corregedoria, Ouvidoria e SGA',
                'adotadas' => [
                    ['categoria' => 'Intranet', 'titulo' => 'Disponibilização da intranet como canal para recebimento de denúncias internas', 'descricao' => null],
                    ['categoria' => 'Ouvidoria', 'titulo' => 'Criação da Ouvidoria na PGE', 'descricao' => null],
                    ['categoria' => 'Integridade', 'titulo' => 'Criação de unidade gestora de integridade, sob coordenação da Corregedoria', 'descricao' => null],
                    ['categoria' => 'Divulgação', 'titulo' => 'Divulgação interna quanto à existência da Ouvidoria', 'descricao' => null],
                ],
                'sugeridas' => [
                    'Elaborar manual de boas práticas.',
                    'Incrementar medidas de letramento em parcerias com a Escola Superior da PGE e o Comitê de Equidade.',
                ],
            ],
            [
                'codigo' => 'R-17',
                'titulo' => 'Assédio moral',
                'evento' => 'Conduta abusiva, intencional e repetitiva que pode causar danos à integridade física ou psíquica de um servidor.',
                'categoria' => 'INTEGRIDADE',
                'relevancia' => 'ALTA',
                'atuacao' => 'MINIMA',
                'unidades' => ['CG', 'OUV', 'ASCOM', 'SGA'],
                'responsaveis_texto' => 'Corregedoria, Ouvidoria, ASCOM e SGA',
                'adotadas' => [
                    ['categoria' => 'Intranet', 'titulo' => 'Disponibilização da intranet como canal para recebimento de denúncias internas', 'descricao' => null],
                    ['categoria' => 'Ouvidoria', 'titulo' => 'Criação da Ouvidoria na PGE', 'descricao' => null],
                    ['categoria' => 'Integridade', 'titulo' => 'Criação de unidade gestora de integridade, sob coordenação da Corregedoria', 'descricao' => null],
                ],
                'sugeridas' => [
                    'Divulgação na Intranet de um canal interno de denúncias anônimas.',
                    'Promover campanhas educativas para inibir a prática e incentivar a denúncia por quem presenciar o assédio.',
                    'Fortalecer e divulgar internamente a existência de uma Ouvidoria.',
                    'Criar protocolo de atendimento e de escuta ativa dos denunciantes.',
                ],
            ],
            [
                'codigo' => 'R-18',
                'titulo' => 'Conflitos internos entre procuradores, procuradores e assessores',
                'evento' => 'Embates e pontos graves de divergências que prejudicam a boa convivência no ambiente de trabalho.',
                'categoria' => 'PESSOAS',
                'relevancia' => 'BAIXA',
                'atuacao' => 'MINIMA',
                'unidades' => ['PGA', 'OUV', 'CG'],
                'responsaveis_texto' => 'PGADJ, Ouvidoria e Corregedoria',
                'adotadas' => [
                    ['categoria' => 'Intranet', 'titulo' => 'Disponibilização da intranet para normas e engajamento', 'descricao' => 'Disponibilização da intranet como ferramenta para publicizar e facilitar o acesso às normas internas, bem como para divulgação de política de engajamento e união.'],
                ],
                'sugeridas' => [
                    'Realizar reuniões periódicas.',
                    'Promover uma gestão democrática.',
                    'Promover escuta ativa dos envolvidos para compreensão dos problemas.',
                    'Fortalecer e divulgar internamente a existência de uma Ouvidoria.',
                    'Adotar medidas para equalização e isonomia em relação à carga de trabalho dos procuradores.',
                ],
            ],
            [
                'codigo' => 'R-19',
                'titulo' => 'Comunicação Interna',
                'evento' => 'Necessidade de melhorias na transmissão e na circulação das informações de interesse dos administrados, bem como de coletar dados que representem o sentimento vivenciado na instituição pelos servidores.',
                'categoria' => 'IMAGEM',
                'relevancia' => 'MODERADA',
                'atuacao' => 'MINIMA',
                'unidades' => ['PGAAE', 'ASCOM', 'OUV'],
                'responsaveis_texto' => 'PGAAE, ASCOM e Ouvidoria',
                'adotadas' => [
                    ['categoria' => 'Intranet', 'titulo' => 'Intranet como meio oficial de comunicação', 'descricao' => 'Editada portaria tornando obrigatória a utilização da intranet como meio oficial de comunicação. Rotina mensal de atualização em operação.'],
                    ['categoria' => 'Reuniões Periódicas', 'titulo' => 'Reuniões Periódicas', 'descricao' => 'Sugestão de reuniões periódicas com chefias e adjuntos para melhorar a comunicação interna.'],
                ],
                'sugeridas' => [
                    'Ampliar a transparência da atuação da PGE/MA por meio da publicação de dados e informações.',
                    'Manter a intranet sempre atualizada.',
                ],
            ],
            [
                'codigo' => 'R-20',
                'titulo' => 'Falta de Diversidade e Inclusão',
                'evento' => 'Ausência de representatividade de grupos minoritários nos cargos de direção e nos assentos dos órgãos colegiados.',
                'categoria' => 'INTEGRIDADE',
                'relevancia' => 'MODERADA',
                'atuacao' => 'MINIMA',
                'unidades' => ['PGE-MA', 'ESAP', 'ASCOM', 'OUV', 'CEQUIDADE'],
                'responsaveis_texto' => 'PGE, Diretoria da ESAP, ASCOM e Ouvidoria',
                'adotadas' => [
                    ['categoria' => 'Paridade de Gênero', 'titulo' => 'Garantia de paridade de gênero nas eleições de 2024', 'descricao' => 'Garantia de paridade de gênero nas eleições de 2024 para possibilitar maior representatividade das mulheres no Conselho Superior da PGE.'],
                    ['categoria' => 'Conscientização', 'titulo' => 'Evento de conscientização sobre desigualdade de gênero', 'descricao' => 'Evento de conscientização e orientação quanto à necessidade de redução da desigualdade de gênero no serviço público.'],
                    ['categoria' => 'Governança', 'titulo' => 'Criação do Comitê de Equidade, Diversidade e Inclusão', 'descricao' => null],
                ],
                'sugeridas' => [
                    'Promover a diversidade nos cargos de direção.',
                    'Promover eventos e rodas de debates sobre o tema.',
                ],
            ],
            [
                'codigo' => 'R-21',
                'titulo' => 'Saúde mental / relacionamento',
                'evento' => 'Capacidade do servidor lidar com as exigências da vida, harmonizando seus desejos, emoções, ideias, capacidades e ambições.',
                'categoria' => 'PESSOAS',
                'relevancia' => 'MODERADA',
                'atuacao' => 'MEDIA',
                'unidades' => ['PGA', 'ESAP', 'OUV', 'ASCOM', 'SGA'],
                'responsaveis_texto' => 'PGADJ, Diretoria da ESAP, Ouvidoria, ASCOM e SGA',
                'adotadas' => [
                    ['categoria' => 'Palestras e Apoio', 'titulo' => 'Palestras e Apoio psicológico', 'descricao' => 'Planejamento para estabelecer parcerias com faculdades/entidades para palestras e programas de apoio psicológico.'],
                    ['categoria' => 'Campanha', 'titulo' => 'Campanha do Setembro Amarelo', 'descricao' => 'Realização da Campanha do Setembro Amarelo.'],
                    ['categoria' => 'Clima Organizacional', 'titulo' => 'Clima Organizacional', 'descricao' => 'Reuniões realizadas com procuradores e funcionários para abordar o clima de trabalho.'],
                ],
                'sugeridas' => [
                    'Firmar convênio com faculdade de psicologia para mapear o perfil psicológico e detectar problemas emocionais e mentais.',
                    'Capacitar os servidores para a identificação de casos de problemas de saúde mental no ambiente de trabalho.',
                    'Por meio da ESAP-PGE, firmar convênios e parcerias com entidades especializadas em prestar assistência psicológica e relações interpessoais.',
                ],
            ],
            [
                'codigo' => 'R-22',
                'titulo' => 'Higidez do ambiente de trabalho',
                'evento' => 'Garantia da saúde psicofísica dos servidores no meio ambiente de trabalho, envolvendo ergonomia, conforto e saúde.',
                'categoria' => 'PESSOAS',
                'relevancia' => 'MODERADA',
                'atuacao' => 'MEDIA',
                'unidades' => ['PGA'],
                'responsaveis_texto' => 'PGADJ',
                'adotadas' => [
                    ['categoria' => 'Ergonomia', 'titulo' => 'Parcerias para postura e adequação do ambiente', 'descricao' => 'Pactuada a necessidade de buscar parcerias para orientações sobre postura e adequação no ambiente de trabalho, além de considerar a necessidade de um espaço físico adequado para essas orientações.'],
                    ['categoria' => 'Infraestrutura', 'titulo' => 'Levantamento de melhorias nos imóveis e equipamentos', 'descricao' => 'Decidido que será levantada a necessidade de solicitar melhorias nos imóveis e equipamentos da procuradoria, incluindo a atualização dos equipamentos de informática, que estão obsoletos.'],
                ],
                'sugeridas' => [
                    'Adquirir novos mobiliários de acordo com padrões legais e ergonômicos.',
                ],
            ],
            [
                'codigo' => 'R-23',
                'titulo' => 'Desgaste de imagem institucional',
                'evento' => 'Depreciação do nome da PGE que pode ser relacionada a determinadas condutas indesejáveis de seus membros.',
                'categoria' => 'IMAGEM',
                'relevancia' => 'ALTA',
                'atuacao' => 'MEDIA',
                'unidades' => ['PGE-MA', 'PGAAE', 'ESAP', 'OUV', 'ASCOM'],
                'responsaveis_texto' => 'PGE, PGAAE, Diretoria da ESAP, Ouvidoria e ASCOM',
                'adotadas' => [
                    ['categoria' => 'Ações de Fortalecimento', 'titulo' => 'Ações de Fortalecimento', 'descricao' => 'Apontadas ações como palestras em universidades, participação em eventos, presença física no TJMA e elaboração de projeto REFIS.'],
                    ['categoria' => 'Comunicação', 'titulo' => 'Comunicação institucional', 'descricao' => 'Sugerida maior divulgação das iniciativas da PGE e uso de canais existentes, incluindo a produção de banner institucional com QR Code.'],
                    ['categoria' => 'Cautela', 'titulo' => 'Cautela na comunicação', 'descricao' => 'Destacada a necessidade de comunicação com cautela, especialmente em relação a decisões judiciais.'],
                ],
                'sugeridas' => [
                    'A PGE/MA deve fortalecer a comunicação com a sociedade para aumentar a transparência de suas ações e fortalecer sua imagem institucional.',
                    'Atuar de forma efetiva nas atividades de arrecadação da dívida ativa.',
                    'Reduzir as condenações judiciais do Estado e fazer campanhas publicitárias quanto aos bons resultados.',
                ],
            ],
            [
                'codigo' => 'R-24',
                'titulo' => 'Descontinuidade de projetos',
                'evento' => 'Interrupção dos bons projetos que estão em curso, por motivo da mudança da gestão.',
                'categoria' => 'ESTRATEGICO',
                'relevancia' => 'MODERADA',
                'atuacao' => 'MEDIA',
                'unidades' => ['PGE-MA', 'PGAAE'],
                'responsaveis_texto' => 'PGE e PGAAE',
                'adotadas' => [
                    ['categoria' => 'Planejamento', 'titulo' => 'Planejamento Estratégico', 'descricao' => 'Redação do planejamento estratégico em andamento.'],
                    ['categoria' => 'Reestruturação', 'titulo' => 'Reestruturação institucional', 'descricao' => 'Elaboração de minuta de anteprojeto de lei para reestruturação institucional, com previsão de envio.'],
                ],
                'sugeridas' => [
                    'Elaboração do planejamento estratégico com a consequente alteração do regimento interno da PGE.',
                    'Propor projeto de lei de reestruturação da PGE-MA (proteger comitê e laboratórios).',
                ],
            ],
            [
                'codigo' => 'R-25',
                'titulo' => 'Insatisfação de Assessores',
                'evento' => 'Descontentamento com a política de gestão de competência da PGE. A insatisfação pode estar associada à baixa remuneração, a cobranças excessivas, à falta de valorização e reconhecimento.',
                'categoria' => 'PESSOAS',
                'relevancia' => 'MAXIMA',
                'atuacao' => 'ALTA',
                'unidades' => ['PGE-MA', 'PGA'],
                'responsaveis_texto' => 'PGE e PGADJ',
                'adotadas' => [
                    ['categoria' => 'Remuneração', 'titulo' => 'Diagnóstico de teto remuneratório', 'descricao' => 'Insatisfação reconhecida, associada à política de pagamento limitada por lei a um teto salarial de R$ 3.000,00.'],
                    ['categoria' => 'Aumento de Gratificação', 'titulo' => 'Aumento de Gratificação', 'descricao' => 'Pedido de cota maior de gratificação encaminhado e avaliado, prevendo aumento para R$ 4.800,00.'],
                ],
                'sugeridas' => [
                    'Repensar a política de remuneração dos assessores e a forma de contratação.',
                    'Aumentar a quantidade de assessores (pelo menos um assessor para cada procurador).',
                ],
            ],
            [
                'codigo' => 'R-26',
                'titulo' => 'Fluxo documental confuso',
                'evento' => 'Ausência de regras claras acerca da tramitação de documentos na instituição, de modo que subsistem dúvidas quanto a procedimentos e atribuições no tratamento de processos administrativos.',
                'categoria' => 'OPERACIONAL',
                'relevancia' => 'MODERADA',
                'atuacao' => 'MEDIA',
                'unidades' => ['PGA', 'ESAP'],
                'responsaveis_texto' => 'PGADJ e Diretoria da ESAP',
                'adotadas' => [
                    ['categoria' => 'Mapeamento', 'titulo' => 'Mapeamento de demandas', 'descricao' => 'Trabalho para mapear todas as demandas em processos administrativos.'],
                ],
                'sugeridas' => [
                    'Editar portaria estabelecendo normas sobre fluxo documental interno.',
                ],
            ],
            [
                'codigo' => 'R-27',
                'titulo' => 'Ausência de concurso vigente',
                'evento' => 'Ausência de concurso vigente com candidatos aprovados para suprir a necessidade de preenchimento de cargos vagos em decorrência de exoneração e aposentadoria.',
                'categoria' => 'PESSOAS',
                'relevancia' => 'ALTA',
                'atuacao' => 'MEDIA',
                'unidades' => ['PGE-MA', 'CG'],
                'responsaveis_texto' => 'PGE e Corregedor',
                'adotadas' => [
                    ['categoria' => 'Autorização', 'titulo' => 'Autorização do concurso', 'descricao' => 'O Procurador-Geral informou que o governador já autorizou a realização do concurso, e a PGE está integrada à comissão central.'],
                    ['categoria' => 'Estudo e Planejamento', 'titulo' => 'Estudo de necessidade de novos procuradores', 'descricao' => 'Comissão está realizando estudo para avaliar a necessidade de novos procuradores e elaborar exposição de motivos fundamentada.'],
                    ['categoria' => 'Nomeações Anteriores', 'titulo' => 'Acordo para nomeação do concurso de 2017', 'descricao' => 'Construção de acordo para nomear 11 procuradores do concurso de 2017.'],
                ],
                'sugeridas' => [
                    'Obter autorização do governador para nomear o procurador que tem sentença no processo judicial e acordo já entabulado pela PGE.',
                    'Continuar o planejamento para se realizar novo concurso.',
                ],
            ],
            [
                'codigo' => 'R-28',
                'titulo' => 'Aumento potencial da demanda de processos',
                'evento' => 'Incremento do número de processos no acervo da Procuradoria, tanto no contencioso quanto no consultivo.',
                'categoria' => 'JURIDICO',
                'relevancia' => 'MODERADA',
                'atuacao' => 'MEDIA',
                'unidades' => ['PGE-MA', 'PGAAE', 'ESAP', 'PGAAJ'],
                'responsaveis_texto' => 'PGE, PGAAE, Diretoria da ESAP e PGAAJ',
                'adotadas' => [
                    ['categoria' => 'Automação', 'titulo' => 'Automação na distribuição processual', 'descricao' => 'Ampliação da automação na distribuição processual, em especializadas como Execuções e Dívida Ativa.'],
                    ['categoria' => 'Projetos', 'titulo' => 'Projetos de automação submetidos ao BID', 'descricao' => 'Projetos voltados à automação submetidos ao BID.'],
                ],
                'sugeridas' => [
                    'Firmar parceria com o TJ-MA para tratar os processos do Estado com o uso moderado de robôs.',
                    'Usar estratégia de prevenção de litigiosidade.',
                    'Aplicar outras estratégias para gerir as demandas de massa.',
                    'Implementar estratégias de resolução alternativa de conflitos.',
                    'Realizar novo concurso.',
                    'Ampliar a automatização na distribuição de processos em cada especializada.',
                    'Firmar parceria com a UEMA para obter a IA de precedentes judiciais.',
                ],
            ],
            [
                'codigo' => 'R-29',
                'titulo' => 'Processos judiciais de grande monta',
                'evento' => 'Processos bilionários, cujas condenações podem causar grande impacto nas contas do Estado.',
                'categoria' => 'JURIDICO',
                'relevancia' => 'MAXIMA',
                'atuacao' => 'MEDIA',
                'unidades' => ['PGE-MA', 'PGAAJ'],
                'responsaveis_texto' => 'PGE e PGAAJ',
                'adotadas' => [
                    ['categoria' => 'Monitoramento', 'titulo' => 'Monitor PGE 1.0', 'descricao' => null],
                    ['categoria' => 'Acompanhamento', 'titulo' => 'Reunião semanal para acompanhamento de novos atos processuais', 'descricao' => null],
                ],
                'sugeridas' => [
                    'Acompanhamento especial com procuradores designados.',
                    'Captura de Processo de Grande Monta para acompanhamento.',
                ],
            ],
            [
                'codigo' => 'R-30',
                'titulo' => 'Provável decisão na ADI nº 7506 que questiona a aplicação do princípio da unicidade da representação judicial no Estado do Maranhão',
                'evento' => 'ADI nº 7506 que tramita no STF tem o potencial de aumentar exponencialmente a necessidade do número de procuradores na PGE, visto que o Governo do Estado pode ser obrigado a substituir assessores lotados nas secretarias por Procuradores.',
                'categoria' => 'JURIDICO',
                'relevancia' => 'MODERADA',
                'atuacao' => 'MEDIA',
                'unidades' => ['PGE-MA', 'PGAAE', 'PGARI'],
                'responsaveis_texto' => 'PGE, PGAAE e PGAAI',
                'adotadas' => [
                    ['categoria' => 'Concurso', 'titulo' => 'Realizar novo concurso', 'descricao' => null],
                    ['categoria' => 'Estruturação', 'titulo' => 'Reestruturar a Adjunta Institucional para coordenar os procuradores lotados nas Secretarias Estaduais', 'descricao' => null],
                ],
                'sugeridas' => [
                    'Realizar novo concurso.',
                    'Reestruturar a Adjunta Institucional para coordenar os procuradores lotados nas Secretarias Estaduais.',
                ],
            ],
            [
                'codigo' => 'R-31',
                'titulo' => 'Alteração da operacionalização do pagamento de RPV',
                'evento' => 'A partir de 2025, a PGE será responsável por processar o pagamento do RPV, o que é uma atividade complexa e de grande volume. Por outro lado, não há servidor com experiência, nem treinamento para cumprir as atribuições dentro da instituição.',
                'categoria' => 'OPERACIONAL',
                'relevancia' => 'MODERADA',
                'atuacao' => 'ALTA',
                'unidades' => ['PGA', 'PGAAJ', 'PERJP'],
                'responsaveis_texto' => 'PGADJ, PGAAJ e Procuradoria de Execuções',
                'adotadas' => [
                    ['categoria' => 'Plano de Ação', 'titulo' => 'Preparar um plano de ação para implementar a estrutura administrativa e operacional para a gestão do pagamento do RPV em 2025', 'descricao' => null],
                    ['categoria' => 'Celeridade', 'titulo' => 'Acelerar o trâmite para diminuir quantidade de sequestros nas contas públicas', 'descricao' => null],
                ],
                'sugeridas' => [
                    'Preparar um plano de ação para implementar a estrutura administrativa e operacional para a gestão do pagamento do RPV em 2026.',
                    'Reuniões periódicas com o Procurador-Geral.',
                ],
            ],
            [
                'codigo' => 'R-32',
                'titulo' => 'Falta de um Planejamento Estratégico',
                'evento' => 'Ausência de estratégias claras para o cumprimento da missão institucional, bem como a falta de uma política coordenada voltada ao controle de riscos institucionais, à governança e à gestão eficiente.',
                'categoria' => 'ESTRATEGICO',
                'relevancia' => 'MODERADA',
                'atuacao' => 'ALTA',
                'unidades' => ['PGAAE'],
                'responsaveis_texto' => 'PGAAE',
                'adotadas' => [
                    ['categoria' => 'Comissão', 'titulo' => 'Comissão específica e workshop de engajamento', 'descricao' => 'Comissão específica foi constituída e promoveu workshop de engajamento institucional.'],
                    ['categoria' => 'Desafio', 'titulo' => 'Engajamento de procuradores', 'descricao' => 'A falta de participação de procuradores persiste como desafio.'],
                    ['categoria' => 'Parcerias', 'titulo' => 'Parcerias institucionais em articulação', 'descricao' => 'Parcerias com instituições como UEMA, SEPLAN, SEBRAE e Escola de Governo ainda não formalizadas devido à baixa adesão externa.'],
                    ['categoria' => 'Documentos', 'titulo' => 'Redação do planejamento estratégico e revisão do Regimento Interno', 'descricao' => 'Redação do planejamento estratégico e revisão do Regimento Interno em andamento.'],
                ],
                'sugeridas' => [
                    'Firmar parceria com a UEMA, Escola de Governo, SEPLAN, SEAD e SEBRAE para a construção do planejamento estratégico.',
                    'Elaborar memorando para requerer dos chefes os planos de ações.',
                ],
            ],
        ];
    }
}
