<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\Tenant;
use App\V2\PlanoEntrega\Prazo\PrazoAcaoSyncService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SincronizarPrazosSgpeCommand extends Command
{
    protected $signature = 'sgpe:sync-prazos
        {--file= : Caminho alternativo do dados_sgpe.json (padrão: database/seeders/data/dados_sgpe.json)}
        {--tenant= : ID específico do tenant (se omitido, executa para todos os tenants)}
        {--dry-run : Simula as alterações sem gravar no banco}
        {--force-all : Recalcula data_fim/etiquetas/descricao_meta de todas as ações correspondentes, mesmo se o texto de prazo não mudou}';

    protected $description = 'Sincroniza prazos de ações setoriais do dados_sgpe.json com planos_entregas_entregas e sgpe_iniciativas sem alterar execução/check-ins.';

    public function handle(PrazoAcaoSyncService $syncService): int
    {
        $jsonPath = $this->option('file') ?: database_path('seeders/data/dados_sgpe.json');
        if (!is_file($jsonPath)) {
            $this->error("Arquivo não encontrado: {$jsonPath}");
            return self::FAILURE;
        }

        $decoded = json_decode((string) file_get_contents($jsonPath), true);
        if (!is_array($decoded) || !isset($decoded['acoes']) || !is_array($decoded['acoes'])) {
            $this->error('JSON inválido ou sem chave "acoes".');
            return self::FAILURE;
        }

        $acoesSgpe = $decoded['acoes'];
        $dryRun = (bool) $this->option('dry-run');
        $forceAll = (bool) $this->option('force-all');
        $tenantId = $this->option('tenant');

        $tenants = $tenantId
            ? Tenant::where('id', $tenantId)->get()
            : Tenant::all();

        if ($tenants->isEmpty()) {
            $this->error('Nenhum tenant encontrado.');
            return self::FAILURE;
        }

        // Indexar ações SGPE por sigla|acao normalizado (e manter lista para múltiplos KRs com mesma ação)
        $mapaSgpe = [];
        foreach ($acoesSgpe as $acao) {
            $sigla = mb_strtoupper(trim((string) ($acao['sigla_unidade'] ?? '')));
            $titulo = trim((string) ($acao['acao'] ?? ''));
            $prazo = trim((string) ($acao['prazo'] ?? ''));
            if ($sigla === '' || $titulo === '') {
                continue;
            }
            $chave = $sigla . '|' . mb_strtolower($titulo);
            $mapaSgpe[$chave] = [
                'sigla_unidade' => $sigla,
                'acao' => $titulo,
                'prazo' => $prazo,
                'kr_codigo' => trim((string) ($acao['kr_codigo'] ?? '')),
            ];
        }

        $this->info(sprintf(
            'Carregadas %d ações do SGPE (%d chaves únicas). Modo: %s%s',
            count($acoesSgpe),
            count($mapaSgpe),
            $dryRun ? 'DRY-RUN' : 'APLICAR',
            $forceAll ? ' + FORCE-ALL' : ''
        ));

        foreach ($tenants as $tenant) {
            $this->line('');
            $this->info("=== Tenant: {$tenant->id} ===");

            $tenant->run(function () use ($syncService, $mapaSgpe, $dryRun, $forceAll): void {
                $planos = PlanoEntrega::query()
                    ->whereNull('deleted_at')
                    ->with('unidade:id,sigla')
                    ->get(['id', 'unidade_id', 'data_inicio', 'data_fim']);

                $siglaPorPlano = [];
                foreach ($planos as $p) {
                    $siglaPorPlano[(string) $p->id] = mb_strtoupper(trim((string) ($p->unidade?->sigla ?? '')));
                }

                $entregas = PlanoEntregaEntrega::query()
                    ->whereNull('deleted_at')
                    ->with(['planoEntrega:id,unidade_id,data_inicio,data_fim', 'planoEntrega.unidade:id,sigla', 'unidade:id,sigla'])
                    ->get();

                $totalAnalisadas = 0;
                $totalCasadas = 0;
                $totalAlteradas = 0;
                $totalSgpeInic = 0;
                $amostra = [];

                foreach ($entregas as $entrega) {
                    $totalAnalisadas++;
                    $sigla = $siglaPorPlano[(string) $entrega->plano_entrega_id]
                        ?? mb_strtoupper(trim((string) ($entrega->unidade?->sigla ?? '')));
                    $titulo = trim((string) $entrega->descricao);
                    $chave = $sigla . '|' . mb_strtolower($titulo);

                    if (!isset($mapaSgpe[$chave])) {
                        continue;
                    }

                    $totalCasadas++;
                    $novoPrazo = $mapaSgpe[$chave]['prazo'];
                    $prazoAtual = PrazoAcaoSyncService::extrairPrazoTextoEntrega($entrega);
                    $dataFimAtual = $entrega->data_fim ? substr((string) $entrega->data_fim, 0, 10) : null;

                    $inicioCiclo = $entrega->data_inicio
                        ? \Carbon\Carbon::parse($entrega->data_inicio)
                        : ($entrega->planoEntrega?->data_inicio ? \Carbon\Carbon::parse($entrega->planoEntrega->data_inicio) : \Carbon\Carbon::create(2027, 1, 1));
                    $tetoCiclo = $entrega->planoEntrega?->data_fim
                        ? \Carbon\Carbon::parse($entrega->planoEntrega->data_fim)
                        : \Carbon\Carbon::create(2030, 12, 31);
                    $novaDataFim = PrazoAcaoSyncService::resolverDataFimDoTexto($novoPrazo, $inicioCiclo, $tetoCiclo)->format('Y-m-d');

                    $precisaAtualizar = $forceAll
                        || ($prazoAtual !== $novoPrazo)
                        || ($dataFimAtual !== $novaDataFim);

                    if (!$precisaAtualizar) {
                        continue;
                    }

                    $totalAlteradas++;
                    if (count($amostra) < 12) {
                        $amostra[] = [
                            $sigla,
                            mb_strimwidth($titulo, 0, 38, '...'),
                            mb_strimwidth($prazoAtual, 0, 26, '...'),
                            mb_strimwidth($novoPrazo, 0, 32, '...'),
                            ($dataFimAtual ?? '—') . ' → ' . $novaDataFim,
                        ];
                    }

                    if (!$dryRun) {
                        $res = $syncService->sincronizarPrazoEntrega($entrega, $novoPrazo);
                        $totalSgpeInic += $res['sgpe_iniciativas_atualizadas'];
                    }
                }

                // Garantir também atualização direta em sgpe_iniciativas para linhas que possam não estar em entregas
                if (!$dryRun && Schema::hasTable('sgpe_iniciativas')) {
                    foreach ($mapaSgpe as $item) {
                        DB::table('sgpe_iniciativas')
                            ->where('sigla_unidade', $item['sigla_unidade'])
                            ->where('acao', $item['acao'])
                            ->where('prazo', '!=', $item['prazo'])
                            ->update([
                                'prazo' => $item['prazo'],
                            ]);
                    }
                }

                $this->line("Entregas analisadas: {$totalAnalisadas} | Casadas com SGPE: {$totalCasadas} | Alteradas: {$totalAlteradas}");
                if (!$dryRun) {
                    $this->line("Linhas sincronizadas em sgpe_iniciativas (via entregas): {$totalSgpeInic}");
                }

                if (!empty($amostra)) {
                    $this->table(['Unidade', 'Ação', 'Prazo Anterior', 'Novo Prazo', 'data_fim'], $amostra);
                }
            });
        }

        $this->info($dryRun ? 'Simulação concluída sem gravar alterações.' : 'Sincronização de prazos concluída com sucesso.');
        return self::SUCCESS;
    }
}
