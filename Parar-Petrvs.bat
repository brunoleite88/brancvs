@echo off
setlocal
title Parar Petrvs PGE-MA
cd /d "%~dp0"
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\local\petrvs-local.ps1" -Action Stop %*
if errorlevel 1 (
    echo.
    echo Falha ao encerrar os servicos.
    pause
    exit /b 1
)
powershell.exe -NoProfile -Command "Start-Sleep -Seconds 2" >nul 2>&1
exit /b 0
