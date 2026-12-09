<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Http\Controllers\ControllerBase;
use App\Services\SystemLogsService;
use App\Exceptions\Contracts\IBaseException;
use App\Exceptions\ServerException;
use App\V2\Dev\DevModuleAuthorization;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * @property SystemLogsService $service
 */
class SystemLogsController extends ControllerBase
{
    public function checkPermissions($action, $request, $service, $unidade, $usuario) {
        app(DevModuleAuthorization::class)->exigirIntegrantePgaae($usuario);
    }

    /**
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        try {
            $usuario = app(DevModuleAuthorization::class)->exigirIntegrantePgaae($request->user());
            return response()->json($this->service->index($request->all(), tenant('id'), $usuario));
        } catch (IBaseException $e) {
            return response()->json(['error' => $e->getMessage()], Response::HTTP_FORBIDDEN);
        }
    }

    /**
     * Download log file
     * 
     * @param Request $request
     * @param string $tenantId
     * @param string $file
     * @return \Symfony\Component\HttpFoundation\Response
     */
    public function download(Request $request, string $tenantId, string $file)
    {
        try {
            $usuario = app(DevModuleAuthorization::class)->exigirIntegrantePgaae($request->user());
            $result = $this->service->downloadLog($file, tenant('id'), $usuario);

            if ($result['type'] === 'file') {
                 return response()->download($result['data'], $result['filename']);
            }

            return response()->make($result['data'], Response::HTTP_OK, [
                'Content-Type' => 'text/plain',
                'Content-Disposition' => 'attachment; filename="' . $result['filename'] . '"'
            ]);
        } catch (ServerException $e) {
            $status = str_starts_with($e->getMessage(), 'Usuário não tem permissão')
                ? Response::HTTP_FORBIDDEN
                : Response::HTTP_BAD_REQUEST;
            return response()->json(['error' => $e->getMessage()], $status);
        } catch (\Throwable $e) {
            Log::error('Erro no download de log: ' . $e->getMessage());
            return response()->json(['error' => 'Ocorreu um erro inesperado.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}
