<?php

namespace App\Services;

use App\Enums\StatusEnum;
use App\Exceptions\ServerException;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoEntregaEntregaProgresso;
use App\Repository\PlanoEntregaEntregaProgressoRepository;
use App\Repository\PlanoEntregaEntregaRepository;
use App\V2\PlanoEntrega\Execucao\ProgressoEntregaHelper;

class PlanoEntregaEntregaProgressoService extends ServiceBase
{
  protected PlanoEntregaEntregaRepository $entregaRepository;
  protected PlanoEntregaEntregaProgressoRepository $progressoRepository;

  public function __construct(
    $collection = null,
    ?PlanoEntregaEntregaRepository $entregaRepository = null,
    ?PlanoEntregaEntregaProgressoRepository $progressoRepository = null
  ) {
    parent::__construct($collection);
    $this->entregaRepository = $entregaRepository ?? app(PlanoEntregaEntregaRepository::class);
    $this->progressoRepository = $progressoRepository ?? app(PlanoEntregaEntregaProgressoRepository::class);
  }

  public function validateStore($data, $unidade, $action)
  {
    $this->validatePlanoEntregaAtivo($data['plano_entrega_entrega_id']);
    if (array_key_exists('link_evidencia', $data)) {
      ProgressoEntregaHelper::normalizarLinkEvidencia($data['link_evidencia']);
    }
  }

  public function proxyStore(&$data, $unidade, $action)
  {
    if (array_key_exists('link_evidencia', $data)) {
      $data['link_evidencia'] = ProgressoEntregaHelper::normalizarLinkEvidencia($data['link_evidencia']);
    }
    if (isset($data['processo_sei'])) {
      $sei = trim((string) $data['processo_sei']);
      $data['processo_sei'] = $sei !== '' ? $sei : null;
    }

    return $data;
  }

  public function extraStore($entity, $unidade, $action)
  {
    $this->updateEntrega($entity, true);
  }

  public function extraUpdate($entity, $unidade)
  {
    $this->validatePlanoEntregaAtivo($entity['plano_entrega_entrega_id']);
    $this->updateEntrega($entity, true);
  }

  public function extraDestroy($data){
    $this->validatePlanoEntregaAtivo($data['plano_entrega_entrega_id']);
    $this->updateEntrega($data);
  }

  private function validatePlanoEntregaAtivo(string $planoEntregaEntregaId): void
  {
    $status = $this->statusPlanoEntrega($planoEntregaEntregaId);
    if ($status !== StatusEnum::ATIVO->value) {
      throw new ServerException("ValidatePlanoEntrega", "O progresso só pode ser alterado quando o Plano de Entregas estiver com status ATIVO.");
    }
  }

  private function statusPlanoEntrega(string $planoEntregaEntregaId): ?string
  {
    $entrega = $this->findEntrega($planoEntregaEntregaId);
    return $entrega?->planoEntrega?->status;
  }

  protected function findEntrega(string $id): ?PlanoEntregaEntrega
  {
    return $this->entregaRepository->findById($id);
  }

  protected function dadosSincronizacaoEntrega(PlanoEntregaEntregaProgresso $progresso, bool $incluirRealizado = false): array
  {
    return ProgressoEntregaHelper::dadosSincronizacaoEntrega($progresso, $incluirRealizado);
  }

  protected function updateEntrega($data, bool $incluirRealizado = false)
  {
    $entrega = $this->findEntrega($data["plano_entrega_entrega_id"]);
    if ($entrega === null) {
      return;
    }

    $progresso = $this->progressoRepository->findLatestByEntregaId($entrega->id);
    if ($progresso === null) {
      return;
    }

    $this->entregaRepository->update($entrega->id, $this->dadosSincronizacaoEntrega($progresso, $incluirRealizado));
  }

}
