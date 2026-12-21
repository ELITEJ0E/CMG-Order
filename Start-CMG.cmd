@echo off
setlocal
cd /d "%~dp0"
where node >nul 2>nul
if errorlevel 1 (
 echo Install Node.js 22.12 or newer, then open this file again.
 pause
 exit /b 1
)
title CMG Order - local demo
set "HOST=127.0.0.1"
set "PORT=4173"
set "CMG_LAUNCH_DEMO=1"
node scripts/serve.mjs
if errorlevel 1 pause
