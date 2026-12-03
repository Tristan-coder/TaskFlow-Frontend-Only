@echo off
setlocal
cd /d "%~dp0"
docker compose version >nul 2>nul
if errorlevel 1 (
  echo Install and start Docker Desktop, then run this again.
  pause
  exit /b 1
)
if not exist .env copy .env.example .env >nul
docker compose up -d --wait db mail || goto err
docker compose build app worker scheduler || goto err
docker compose run --rm app composer install --no-interaction --prefer-dist || goto err
findstr /R "^APP_KEY=base64:" .env >nul
if errorlevel 1 (
  docker compose run --rm app php artisan key:generate || goto err
)
docker compose run --rm app php artisan migrate --force || goto err
docker compose run --rm app php artisan wayfinder:generate --with-form || goto err
docker compose run --rm assets || goto err
docker compose up -d app worker scheduler || goto err
start "" "http://localhost:8080"
echo Verification and invitation emails: http://127.0.0.1:8025
pause
exit /b 0
:err
echo TaskFlow setup did not complete. See the command error above.
pause
exit /b 1
