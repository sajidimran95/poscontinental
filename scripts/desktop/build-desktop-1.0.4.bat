@echo off
rem Builds desktop installer v1.0.4 into dist\ (double-click to run).
rem 1.0.4 = 1.0.3 + Sales Transactions page + Stock Status inventory journals.
cd /d "%~dp0..\.."
echo Setting NATIVEPHP_APP_VERSION=1.0.4 in .env.desktop ...
powershell -NoProfile -ExecutionPolicy Bypass -Command "$f='.env.desktop'; $c=Get-Content $f; if ($c -match '^NATIVEPHP_APP_VERSION=') { $c=$c -replace '^NATIVEPHP_APP_VERSION=.*','NATIVEPHP_APP_VERSION=1.0.4' } else { $c+='NATIVEPHP_APP_VERSION=1.0.4' }; [IO.File]::WriteAllLines((Resolve-Path $f), [string[]]$c, (New-Object Text.UTF8Encoding $false))"
echo Building web assets (npm run build) so the newest screens have their styles ...
call npm run build > storage\logs\desktop-build-1.0.4-assets.log 2>&1
if errorlevel 1 (
  echo ASSET BUILD FAILED - see storage\logs\desktop-build-1.0.4-assets.log
  pause
  exit /b 1
)
echo Building... this can take 5-15 minutes.
powershell -NoProfile -ExecutionPolicy Bypass -File scripts\desktop\build.ps1 > storage\logs\desktop-build-1.0.4.log 2>&1
if errorlevel 1 (
  echo BUILD FAILED - see storage\logs\desktop-build-1.0.4.log
) else (
  echo BUILD DONE - installer is in the dist folder.
)
pause
