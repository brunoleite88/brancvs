<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Execucao;

use App\Exceptions\ValidateException;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoEntregaEntregaProgresso;
use Carbon\Carbon;

/**
 * Helpers puros de cálculo de progresso, evidências e sincronização da execução
 * compartilhados entre o fluxo legado de progressos e a API V2 de Execução da Unidade.
 */
final class ProgressoEntregaHelper
{
    public const STATUS_EXECUCAO_VALIDOS = [
        'NAO_INICIADO',
        'EM_ANDAMENTO',
        'CONCLUIDO',
        'BLOQUEADO',
    ];

    public static function extrairValorNumerico(mixed $valor): ?float
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        if (is_numeric($valor)) {
            return (float) $valor;
        }

        if (is_object($valor)) {
            $valor = get_object_vars($valor);
        }

        if (is_array($valor)) {
            foreach (['porcentagem', 'quantitativo', 'valor'] as $chave) {
                if (array_key_exists($chave, $valor) && $valor[$chave] !== null && $valor[$chave] !== '' && is_numeric($valor[$chave])) {
                    return (float) $valor[$chave];
                }
            }
        }

        return null;
    }

    public static function detectarChaveTipoIndicador(PlanoEntregaEntrega $entrega): string
    {
        $tipo = mb_strtoupper((string) ($entrega->entrega?->tipo_indicador ?? ''));
        if ($tipo === 'PORCENTAGEM') {
            return 'porcentagem';
        }
        if ($tipo === 'VALOR') {
            return 'valor';
        }
        if ($tipo === 'QUALITATIVO') {
            return 'qualitativo';
        }
        if ($tipo === 'QUANTIDADE') {
            return 'quantitativo';
        }

        $meta = self::paraArray($entrega->meta);
        foreach (['porcentagem', 'quantitativo', 'valor', 'qualitativo'] as $chave) {
            if (array_key_exists($chave, $meta)) {
                return $chave;
            }
        }

        return 'quantitativo';
    }

    public static function calcularProgressoRealizado(
        mixed $meta,
        mixed $realizado,
        ?float $progressoInformado = null,
    ): float {
        if ($progressoInformado !== null) {
            return round(min(100.0, max(0.0, $progressoInformado)), 2);
        }

        $metaNum = self::extrairValorNumerico($meta);
        $realizadoNum = self::extrairValorNumerico($realizado);

        if ($metaNum !== null && $metaNum > 0.0 && $realizadoNum !== null) {
            return round(min(100.0, max(0.0, ($realizadoNum / $metaNum) * 100.0)), 2);
        }

        return 0.0;
    }

    public static function montarValorRealizado(
        PlanoEntregaEntrega $entrega,
        mixed $valorRealizado,
        ?float $progressoRealizado,
    ): array {
        $chave = self::detectarChaveTipoIndicador($entrega);

        if (is_object($valorRealizado)) {
            return get_object_vars($valorRealizado);
        }

        if (is_array($valorRealizado)) {
            return $valorRealizado;
        }

        if ($valorRealizado !== null && $valorRealizado !== '') {
            if ($chave === 'qualitativo') {
                return ['qualitativo' => (string) $valorRealizado];
            }
            if (is_numeric($valorRealizado)) {
                $num = (float) $valorRealizado;
                return [$chave => $chave === 'quantitativo' ? (round($num) == $num ? (int) $num : round($num, 2)) : round($num, 2)];
            }
        }

        $metaNum = self::extrairValorNumerico($entrega->meta);
        if ($progressoRealizado !== null && $metaNum !== null && $metaNum > 0.0 && $chave !== 'qualitativo') {
            $calculado = ($metaNum * min(100.0, max(0.0, $progressoRealizado))) / 100.0;
            return [$chave => $chave === 'quantitativo' ? (int) round($calculado) : round($calculado, 2)];
        }

        return self::paraArray($entrega->realizado);
    }

    public static function normalizarLinkEvidencia(?string $link): ?string
    {
        if ($link === null) {
            return null;
        }

        $limpo = trim($link);
        if ($limpo === '') {
            return null;
        }

        if (!filter_var($limpo, FILTER_VALIDATE_URL)) {
            throw new ValidateException('O link de evidência informado não é uma URL válida.');
        }

        $scheme = mb_strtolower((string) parse_url($limpo, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new ValidateException('O link de evidência deve utilizar protocolo http:// ou https://.');
        }

        return $limpo;
    }

    public static function normalizarStatusExecucao(?string $status, float $progressoRealizado): string
    {
        $limpo = $status !== null ? mb_strtoupper(trim($status)) : '';
        if (in_array($limpo, self::STATUS_EXECUCAO_VALIDOS, true)) {
            return $limpo;
        }

        if ($progressoRealizado >= 100.0) {
            return 'CONCLUIDO';
        }
        if ($progressoRealizado > 0.0) {
            return 'EM_ANDAMENTO';
        }

        return 'NAO_INICIADO';
    }

    /**
     * Monta payload de sincronização para atualizar a entrega principal a partir de um registro de progresso.
     * Nunca altera `meta`.
     */
    public static function dadosSincronizacaoEntrega(
        PlanoEntregaEntregaProgresso $progresso,
        bool $incluirRealizado = true,
    ): array {
        $dataProgresso = $progresso->data_progresso;
        if ($dataProgresso !== null && !$dataProgresso instanceof Carbon && !is_string($dataProgresso)) {
            $dataProgresso = Carbon::instance($dataProgresso);
        }

        $payload = [
            'progresso_esperado' => $progresso->progresso_esperado,
            'data_inicio' => $progresso->data_inicio,
            'data_fim' => $progresso->data_fim,
            'ultimo_progresso_at' => $dataProgresso ?? now(),
            'ultimo_registro_execucao' => $progresso->registro_execucao,
            'ultima_evidencia_sei' => $progresso->processo_sei,
            'ultimo_link_evidencia' => $progresso->link_evidencia,
        ];

        if ($incluirRealizado) {
            $payload['realizado'] = self::paraArray($progresso->realizado);
            $payload['progresso_realizado'] = $progresso->progresso_realizado;
        }

        return $payload;
    }

    private static function paraArray(mixed $valor): array
    {
        if (is_array($valor)) {
            return $valor;
        }
        if (is_object($valor)) {
            return get_object_vars($valor);
        }

        return [];
    }
}
