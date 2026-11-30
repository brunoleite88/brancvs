@echo off
setlocal
title Iniciar Petrvs PGE-MA
cd /d "%~dp0"
powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\local\petrvs-local.ps1" -Action Start %*
if errorlevel 1 (
    echo.
    echo Falha ao iniciar o sistema. Verifique os logs em back-end\storage\logs\
    pause
    exit /b 1
)
powershell.exe -NoProfile -Command "Start-Sleep -Seconds 3" >nul 2>&1
exit /b 0
