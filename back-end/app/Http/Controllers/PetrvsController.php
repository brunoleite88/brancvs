<?php

namespace App\Http\Controllers;

use App\Exceptions\Contracts\IBaseException;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\View;
use App\Services\PetrvsService;
use App\Http\Controllers\ControllerBase;
use App\V2\Dev\DevModuleAuthorization;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Stancl\Tenancy\Database\Models\Domain;
use Throwable;

class PetrvsController extends ControllerBase
{
  /**
   * @param string $action
   * @param Request $request
   * @param mixed $service
   * @param mixed $unidade
   * @param mixed $usuario
   * @return void
   */
  public function checkPermissions($action, $request, $service, $unidade, $usuario)
  {
    app(DevModuleAuthorization::class)->exigirIntegrantePgaae($usuario);
  }

  /**
   * @param Request $request
   * @return \Illuminate\Http\Response
   */
  public function environmentConfig(Request $request)
  {

    //Get URL
    $parsedUrl = parse_url($request->url());

    // Obtém o host (domínio) do URL
    $domain = $parsedUrl['host'];

    if ($domain == "petrvs_php") $domain = "localhost";

    $tenant = Cache::remember('domain:domain:'.$domain, 900, fn() =>
      Domain::where('domain', $domain)->with('tenant')->first()
    );

    if (!$tenant) {
      $tenant = Cache::remember('domain:tenant:default', 900, fn() =>
        Domain::where('tenant_id', config('petrvs.entidade', 'pgema'))->with('tenant')->first()
      );
    }

    if (!$tenant) {
      $app_config = config("app");
      $petrvs_config = config("petrvs");
      $google_config = config("google");
      $scheme = $request->header('X-Forwarded-Proto') ?: $request->getScheme();
      if (str_starts_with($app_config['url'] ?? '', 'https://')) {
        $scheme = 'https';
      }
      $apiUrl = $scheme . '://' . ($request->header('X-Forwarded-Host') ?: $request->getHost());

      $config = json_encode([
        "api_url" => $apiUrl,
        "app_env" => $app_config["env"],
        "edicao" => "pgema",
        "entidade" => $petrvs_config["entidade"],
        "suporte_url" => $petrvs_config["suporte"],
        "logo_url" => $petrvs_config["logo"],
        "versao" => $app_config["version"],
        "login" => [
          "google_client_id" => $google_config["client_id"],
          "gsuit" => $petrvs_config["login"]["gsuit"],
          "azure" => $petrvs_config["login"]["azure"],
          "institucional" => $petrvs_config["login"]["institucional"],
          "firebase" => $petrvs_config["login"]["firebase"],
          "user_password" => $petrvs_config["login"]["user-password"],
          "login_unico" => $petrvs_config["login"]["login-unico"]
        ]
      ]);
      return response()->view('environment-config', ["config" => $config])
        ->header('Content-Type', 'application/javascript');
    }

    $tenant = json_decode($tenant['tenant'], true);

    // Obtém a URL do aplicativo do arquivo de configuração
    $appUrl = config('app.url');

    // Obtém o esquema (HTTP ou HTTPS) da URL ou do request proxy
    $protocol = $request->header('X-Forwarded-Proto') ?: parse_url($appUrl, PHP_URL_SCHEME);
    if (str_starts_with($appUrl ?? '', 'https://')) {
      $protocol = 'https';
    }
    $petrvs_config = config("petrvs");

    $configuredDomain = $tenant["dominio_url"] ?? $request->getHost();
    $dominioUrl = (!in_array($configuredDomain, ['localhost', '127.0.0.1']) || in_array($request->getHost(), ['localhost', '127.0.0.1']))
      ? $configuredDomain
      : $request->getHost();
    if ($request->getPort() && !in_array($request->getPort(), [80, 443]) && !str_contains($dominioUrl, ':')) {
      $dominioUrl .= ':' . $request->getPort();
    }

    $scheme = $request->header('X-Forwarded-Proto') ?: $request->getScheme();
    if (str_starts_with($appUrl ?? '', 'https://')) {
      $scheme = 'https';
    }
    $host = $request->header('X-Forwarded-Host') ?: $dominioUrl;
    $apiUrl = $scheme . '://' . $host;

    $config = json_encode([
      "api_url" => $apiUrl,
      "app_env" => config("app.env"),
      "edicao" => $tenant["edition"]?? $petrvs_config["edition"],
      "entidade" => $tenant["id"] ?? $tenant["entidade"] ?? $petrvs_config["entidade"] ?? "pgema",
      "suporte_url" => $tenant["dominio_url"],
      "logo_url" => null,
      "versao" => $tenant["version"] ?? "3.2.3",
      "login" => [
        "google_client_id" =>   $tenant["login_google_client_id"] ?? "",
        "gsuit" =>              $tenant["login_google"] ?? false,
        "azure" =>              $tenant["login_azure"] ?? false,
        "institucional" =>      false,
        "firebase" =>           $tenant["login_google"] ?? false,
        "user_password" =>      true,
        "login_unico" =>        $tenant["login_login_unico"] ?? false,
      ]
    ]);
    return response()->view('environment-config', ["config" => $config])
      ->header('Content-Type', 'application/javascript');
  }

  /**
   * @param Request $request
   * @return \Illuminate\Http\JsonResponse
   */
  public function showTables(Request $request)
  {
    try {
      app(DevModuleAuthorization::class)->exigirIntegrantePgaae($request->user());
      return response()->json([
        'success' => true,
        'tabelas' => $this->service->showTables()
      ]);
    } catch (IBaseException $e) {
      return response()->json(['error' => $e->getMessage()], Response::HTTP_FORBIDDEN);
  }
  catch (Throwable $e) {
      $dataError = throwableToArrayLog($e);
      Log::error($dataError);
      return response()->json(['error' => "Codigo ".$dataError['code'].": Ocorreu um erro inesperado."]);
  }
  }
}
