@echo off
setlocal EnableExtensions EnableDelayedExpansion

cd /d "%~dp0.."

echo [1/3] Building dashboard assets...
call npm run build
if errorlevel 1 (
    echo Build failed.
    exit /b 1
)

set "PLUGIN_SLUG=beky-cache-pilot"
set "VERSION=1.0.1"
set "DIST_DIR=dist"
set "STAGE_DIR=%DIST_DIR%\%PLUGIN_SLUG%"
set "ZIP_FILE=%DIST_DIR%\%PLUGIN_SLUG%-%VERSION%.zip"

echo [2/3] Staging release files...
if exist "%STAGE_DIR%" rmdir /s /q "%STAGE_DIR%"
if not exist "%DIST_DIR%" mkdir "%DIST_DIR%"
mkdir "%STAGE_DIR%"

robocopy . "%STAGE_DIR%" /E /NFL /NDL /NJH /NJS /NC /NS /NP ^
    /XD node_modules .git dist .cursor ^
    /XF *.zip REVIEW_REPLY.md .gitignore package-lock.json

if errorlevel 8 (
    echo Staging failed.
    exit /b 1
)

echo [3/3] Creating zip...
if exist "%ZIP_FILE%" del /f /q "%ZIP_FILE%"

powershell -NoProfile -Command "Compress-Archive -Path '%STAGE_DIR%' -DestinationPath '%ZIP_FILE%' -Force"

if errorlevel 1 (
    echo Zip failed.
    exit /b 1
)

rmdir /s /q "%STAGE_DIR%"

echo.
echo Release ready: %ZIP_FILE%
exit /b 0
