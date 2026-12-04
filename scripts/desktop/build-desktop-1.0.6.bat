@echo off
rem Builds desktop installer v1.0.6 into dist\ (double-click to run).
rem 1.0.6 = 1.0.5 + faster start (no full re-optimize on every start, bundled MySQL started before migrate) + Customer Groups fixes.
cd /d "%~dp0..\.."
echo Setting NATIVEPHP_APP_VERSION=1.0.6 in .env.desktop ...
powershell -NoProfile -ExecutionPolicy Bypass -Command "$f='.env.desktop'; $c=Get-Content -Encoding UTF8 $f; if ($c -match '^NATIVEPHP_APP_VERSION=') { $c=$c -replace '^NATIVEPHP_APP_VERSION=.*','NATIVEPHP_APP_VERSION=1.0.6' } else { $c+='NATIVEPHP_APP_VERSION=1.0.6' }; [IO.File]::WriteAllLines((Resolve-Path $f), [string[]]$c, (New-Object Text.UTF8Encoding $false))"
echo Building web assets (npm run build) so the newest screens have their styles ...
call npm run build > storage\logs\desktop-build-1.0.6-assets.log 2>&1
if errorlevel 1 (
  echo ASSET BUILD FAILED - see storage\logs\desktop-build-1.0.6-assets.log
  pause
  exit /b 1
)
echo Building... this can take 5-15 minutes.
powershell -NoProfile -ExecutionPolicy Bypass -File scripts\desktop\build.ps1 > storage\logs\desktop-build-1.0.6.log 2>&1
if errorlevel 1 (
  echo BUILD FAILED - see storage\logs\desktop-build-1.0.6.log
) else (
  echo BUILD DONE - installer is in the dist folder.
)
pause
