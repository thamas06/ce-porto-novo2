@echo off
title CE Porto-Novo
cd /d "%~dp0"
if exist "C:\xampp\php\php.exe" set "PATH=%PATH%;C:\xampp\php"

where php >nul 2>nul || (echo PHP est introuvable. Installez XAMPP avec PHP 8.3 ou plus. & goto erreur)
where npm >nul 2>nul || (echo Node.js est introuvable : https://nodejs.org & goto erreur)
php -r "exit(PHP_VERSION_ID < 80300 ? 1 : 0);" || (echo Votre version de PHP est trop ancienne : il faut PHP 8.3 ou plus. & goto erreur)

cd backend
set "NOUVEAU="
if not exist ".env" goto creer_env
findstr /b "SMS_DRIVER" ".env" >nul && goto env_ok
echo Ancien fichier .env garde sous le nom .env.ancien
move /y ".env" ".env.ancien" >nul
:creer_env
copy ".env.example" ".env" >nul
set "NOUVEAU=1"
:env_ok
if exist "vendor\autoload.php" goto vendor_ok
where composer >nul 2>nul || (echo Composer est introuvable : https://getcomposer.org & goto erreur)
echo Installation de l'API...
call composer install || goto erreur
:vendor_ok
findstr /b "APP_KEY=base64" ".env" >nul || php artisan key:generate || goto erreur
php artisan config:clear >nul
echo Mise a jour de la base, sans effacer vos donnees...
php artisan migrate --force || (echo Verifiez que MySQL est demarre dans XAMPP. & goto erreur)
if not defined NOUVEAU goto demo_ok
choice /c ON /m "Ajouter des donnees d'exemple pour essayer"
if errorlevel 2 goto demo_ok
php artisan db:seed --force
:demo_ok

cd ..\frontend
echo Installation du site...
call npm install || goto erreur
cd ..

rem Limites relevees pour accepter les longs messages audio.
start "Eglise - API" /min /D "%~dp0backend\public" cmd /k php -d upload_max_filesize=200M -d post_max_size=210M -S 127.0.0.1:8000 ..\vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php
start "Eglise - Envois" /min /D "%~dp0backend" cmd /k php artisan queue:work
start "Eglise - Horaires" /min /D "%~dp0backend" cmd /k php artisan schedule:work
start "Eglise - Site" /min /D "%~dp0frontend" cmd /k npm run dev -- --host
timeout /t 8 >nul
start "" http://localhost:3000
echo.
echo Le site est ouvert : http://localhost:3000
echo Laissez les fenetres "Eglise" ouvertes pendant l'utilisation.
echo Pour l'application mobile, double-cliquez ensuite sur demarrer-mobile.bat
pause
exit /b 0

:erreur
echo.
echo Le lancement s'est arrete. Copiez le message ci-dessus pour obtenir de l'aide.
pause
exit /b 1
