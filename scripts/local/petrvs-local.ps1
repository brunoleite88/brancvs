param(
    [ValidateSet('Start', 'Stop', 'Status')]
    [string]$Action = 'Start',
    [switch]$NoBrowser
)

$ErrorActionPreference = 'Stop'

$RepoRoot = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$BackEndDir = Join-Path $RepoRoot 'back-end'
$LogsDir = Join-Path $BackEndDir 'storage\logs'
$EnvFile = Join-Path $BackEndDir '.env'
$ToolsDir = Join-Path $env:USERPROFILE 'tools'

$MariaDbBin = Join-Path $ToolsDir 'mariadb\bin'
$MariaDbData = Join-Path $ToolsDir 'mariadb\data'
$MysqldExe = Join-Path $MariaDbBin 'mysqld.exe'
$MysqlAdminExe = Join-Path $MariaDbBin 'mysqladmin.exe'

$RedisDir = Join-Path $ToolsDir 'redis'
$RedisServerExe = Join-Path $RedisDir 'redis-server.exe'
$RedisCliExe = Join-Path $RedisDir 'redis-cli.exe'

$PhpDir = Join-Path $ToolsDir 'php'
$PhpExe = Join-Path $PhpDir 'php.exe'

function Read-EnvConfig {
    $cfg = @{
        DB_PORT     = 3308
        DB_USERNAME = 'root'
        DB_PASSWORD = ''
        REDIS_PORT  = 6379
        APP_PORT    = 8000
    }
    if (Test-Path $EnvFile) {
        foreach ($line in Get-Content $EnvFile) {
            $trimmed = $line.Trim()
            if (-not $trimmed -or $trimmed.StartsWith('#') -or -not $trimmed.Contains('=')) {
                continue
            }
            $parts = $trimmed.Split('=', 2)
            $key = $parts[0].Trim()
            $val = $parts[1].Trim().Trim('"').Trim("'")
            if ($key -in @('DB_PORT', 'REDIS_PORT') -and $val -match '^\d+$') {
                $cfg[$key] = [int]$val
            } elseif ($key -in @('DB_USERNAME', 'DB_PASSWORD')) {
                $cfg[$key] = $val
            }
        }
    }
    return $cfg
}

function Test-TcpPort([int]$Port) {
    $client = New-Object System.Net.Sockets.TcpClient
    try {
        $iar = $client.BeginConnect('127.0.0.1', $Port, $null, $null)
        if (-not $iar.AsyncWaitHandle.WaitOne(250, $false)) {
            return $false
        }
        $client.EndConnect($iar)
        return $true
    } catch {
        return $false
    } finally {
        $client.Dispose()
    }
}

function Wait-Condition([scriptblock]$Condition, [int]$TimeoutSeconds, [string]$TimeoutMessage) {
    $deadline = (Get-Date).AddSeconds($TimeoutSeconds)
    while ((Get-Date) -lt $deadline) {
        if (& $Condition) {
            return
        }
        Start-Sleep -Milliseconds 300
    }
    throw $TimeoutMessage
}

function Ensure-Binary([string]$Path, [string]$Label) {
    if (-not (Test-Path $Path)) {
        throw "Binario nao encontrado para $Label`: $Path"
    }
}

function Start-BackgroundProcess([string]$Name, [string]$FilePath, [string[]]$ArgumentList, [string]$WorkingDirectory) {
    if (-not (Test-Path $LogsDir)) {
        New-Item -ItemType Directory -Path $LogsDir -Force | Out-Null
    }
    $stdout = Join-Path $LogsDir "launcher-$Name-out.log"
    $stderr = Join-Path $LogsDir "launcher-$Name-err.log"
    Start-Process -FilePath $FilePath `
        -ArgumentList $ArgumentList `
        -WorkingDirectory $WorkingDirectory `
        -WindowStyle Hidden `
        -RedirectStandardOutput $stdout `
        -RedirectStandardError $stderr | Out-Null
}

function Test-LaravelHttp([int]$Port, [int]$RequestTimeoutSec = 8) {
    if (-not (Test-TcpPort $Port)) {
        return $false
    }
    try {
        $resp = Invoke-WebRequest -Uri "http://127.0.0.1:$Port" -UseBasicParsing -TimeoutSec $RequestTimeoutSec
        return ($resp.StatusCode -ge 200 -and $resp.StatusCode -lt 500)
    } catch {
        return $false
    }
}

function Ensure-MariaDb($Cfg) {
    $port = $Cfg.DB_PORT
    if (Test-TcpPort $port) {
        Write-Host "[OK] MariaDB ja esta ativo na porta $port" -ForegroundColor Green
        return
    }
    Ensure-Binary $MysqldExe 'MariaDB'
    if (-not (Test-Path $MariaDbData)) {
        throw "Diretorio de dados do MariaDB nao encontrado: $MariaDbData"
    }
    Write-Host "[..] Iniciando MariaDB (porta $port)..."
    Start-BackgroundProcess -Name 'mariadb' -FilePath $MysqldExe `
        -ArgumentList @("--datadir=`"$MariaDbData`"", "--port=$port", '--max_allowed_packet=64M') `
        -WorkingDirectory $MariaDbBin
    Wait-Condition -TimeoutSeconds 30 -TimeoutMessage "MariaDB nao respondeu na porta $port. Verifique launcher-mariadb-err.log." -Condition {
        if (-not (Test-TcpPort $port)) {
            return $false
        }
        if (-not (Test-Path $MysqlAdminExe)) {
            return $true
        }
        $pingArgs = @('-h', '127.0.0.1', '-P', "$port", '-u', $Cfg.DB_USERNAME)
        if ($Cfg.DB_PASSWORD) {
            $pingArgs += "--password=$($Cfg.DB_PASSWORD)"
        }
        $pingArgs += 'ping'
        $out = & $MysqlAdminExe @pingArgs 2>$null
        return ($LASTEXITCODE -eq 0 -or ($out -match 'alive'))
    }
    Write-Host "[OK] MariaDB iniciado (porta $port)" -ForegroundColor Green
}

function Ensure-Redis($Cfg) {
    $port = $Cfg.REDIS_PORT
    if (Test-TcpPort $port) {
        Write-Host "[OK] Redis ja esta ativo na porta $port" -ForegroundColor Green
        return
    }
    Ensure-Binary $RedisServerExe 'Redis'
    Write-Host "[..] Iniciando Redis (porta $port)..."
    Start-BackgroundProcess -Name 'redis' -FilePath $RedisServerExe `
        -ArgumentList @('--port', "$port") `
        -WorkingDirectory $RedisDir
    Wait-Condition -TimeoutSeconds 15 -TimeoutMessage "Redis nao respondeu na porta $port." -Condition {
        Test-TcpPort $port
    }
    Write-Host "[OK] Redis iniciado (porta $port)" -ForegroundColor Green
}

function Ensure-Laravel($Cfg) {
    $port = $Cfg.APP_PORT
    if (Test-TcpPort $port) {
        Write-Host "[OK] Laravel ja esta ativo (http://localhost:$port)" -ForegroundColor Green
        return
    }
    Ensure-Binary $PhpExe 'PHP'
    $env:PATH = "$MariaDbBin;$PhpDir;$env:PATH"
    Write-Host "[..] Iniciando servidor Laravel (porta $port)..."
    Start-BackgroundProcess -Name 'laravel' -FilePath $PhpExe `
        -ArgumentList @('artisan', 'serve', '--host=0.0.0.0', "--port=$port") `
        -WorkingDirectory $BackEndDir
    Wait-Condition -TimeoutSeconds 45 -TimeoutMessage "Laravel nao respondeu na porta $port. Verifique launcher-laravel-err.log." -Condition {
        Test-LaravelHttp $port 8
    }
    Write-Host "[OK] Laravel iniciado (http://localhost:$port)" -ForegroundColor Green
}

function Stop-ProcessesOnPort([int]$Port, [string]$ExpectedProcessName) {
    $conns = Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue
    if (-not $conns) {
        return
    }
    $pids = $conns | Select-Object -ExpandProperty OwningProcess -Unique
    foreach ($procId in $pids) {
        $proc = Get-Process -Id $procId -ErrorAction SilentlyContinue
        if ($proc -and $proc.ProcessName -eq $ExpectedProcessName) {
            Stop-Process -Id $procId -Force -ErrorAction SilentlyContinue
        }
    }
}

function Stop-MariaDb($Cfg) {
    $port = $Cfg.DB_PORT
    if (-not (Test-TcpPort $port)) {
        Write-Host "[--] MariaDB ja esta parado (porta $port)"
        return
    }
    Write-Host "[..] Parando MariaDB (porta $port)..."
    if (Test-Path $MysqlAdminExe) {
        $args = @('-h', '127.0.0.1', '-P', "$port", '-u', $Cfg.DB_USERNAME)
        if ($Cfg.DB_PASSWORD) {
            $args += "--password=$($Cfg.DB_PASSWORD)"
        }
        $args += 'shutdown'
        & $MysqlAdminExe @args 2>$null
    }
    $deadline = (Get-Date).AddSeconds(15)
    while ((Get-Date) -lt $deadline -and (Test-TcpPort $port)) {
        Start-Sleep -Milliseconds 300
    }
    if (Test-TcpPort $port) {
        Stop-ProcessesOnPort -Port $port -ExpectedProcessName 'mysqld'
    }
    Write-Host "[OK] MariaDB parado" -ForegroundColor Green
}

function Stop-Redis($Cfg) {
    $port = $Cfg.REDIS_PORT
    if (-not (Test-TcpPort $port)) {
        Write-Host "[--] Redis ja esta parado (porta $port)"
        return
    }
    Write-Host "[..] Parando Redis (porta $port)..."
    if (Test-Path $RedisCliExe) {
        & $RedisCliExe -h 127.0.0.1 -p "$port" shutdown 2>$null | Out-Null
    }
    $deadline = (Get-Date).AddSeconds(10)
    while ((Get-Date) -lt $deadline -and (Test-TcpPort $port)) {
        Start-Sleep -Milliseconds 250
    }
    if (Test-TcpPort $port) {
        Stop-ProcessesOnPort -Port $port -ExpectedProcessName 'redis-server'
    }
    Write-Host "[OK] Redis parado" -ForegroundColor Green
}

function Stop-Laravel($Cfg) {
    $port = $Cfg.APP_PORT
    $laravelProcs = Get-CimInstance Win32_Process -Filter "Name = 'php.exe'" -ErrorAction SilentlyContinue |
        Where-Object {
            $_.CommandLine -match 'artisan.*serve' -or
            $_.CommandLine -match "127\.0\.0\.1:$port|0\.0\.0\.0:$port"
        }

    if (-not (Test-TcpPort $port) -and -not $laravelProcs) {
        Write-Host "[--] Laravel ja esta parado (porta $port)"
        return
    }
    Write-Host "[..] Parando Laravel (porta $port)..."
    foreach ($proc in $laravelProcs) {
        Stop-Process -Id $proc.ProcessId -Force -ErrorAction SilentlyContinue
    }
    Stop-ProcessesOnPort -Port $port -ExpectedProcessName 'php'
    Wait-Condition -TimeoutSeconds 10 -TimeoutMessage "Porta $port ainda ocupada." -Condition {
        -not (Test-TcpPort $port)
    }
    Write-Host "[OK] Laravel parado" -ForegroundColor Green
}

$cfg = Read-EnvConfig

switch ($Action) {
    'Start' {
        Ensure-MariaDb $cfg
        Ensure-Redis $cfg
        Ensure-Laravel $cfg
        Write-Host ""
        Write-Host "Sistema Petrvs PGE-MA pronto em: http://localhost:$($cfg.APP_PORT)" -ForegroundColor Cyan
        if (-not $NoBrowser) {
            Start-Process "http://localhost:$($cfg.APP_PORT)" | Out-Null
        }
    }
    'Stop' {
        Stop-Laravel $cfg
        Stop-Redis $cfg
        Stop-MariaDb $cfg
        Write-Host ""
        Write-Host "Servicos locais do Petrvs encerrados." -ForegroundColor Cyan
    }
    'Status' {
        $m = if (Test-TcpPort $cfg.DB_PORT) { 'ATIVO' } else { 'PARADO' }
        $r = if (Test-TcpPort $cfg.REDIS_PORT) { 'ATIVO' } else { 'PARADO' }
        $l = if (Test-LaravelHttp $cfg.APP_PORT) { 'ATIVO' } else { 'PARADO' }
        Write-Host "MariaDB ($($cfg.DB_PORT)): $m"
        Write-Host "Redis   ($($cfg.REDIS_PORT)): $r"
        Write-Host "Laravel ($($cfg.APP_PORT)): $l"
    }
}
