@echo off
title CE Porto-Novo - Application mobile
cd /d "%~dp0mobile"
where npm >nul 2>nul || (echo Node.js est introuvable : https://nodejs.org & pause & exit /b 1)
echo Installation de l'application...
call npm install || (echo L'installation a echoue. & pause & exit /b 1)
echo.
echo 1. Lancez d'abord demarrer.bat
echo 2. Mettez le telephone sur le meme Wi-Fi que cet ordinateur
echo 3. Scannez le code avec l'application Expo Go
echo    ou appuyez sur W pour l'ouvrir dans le navigateur
echo.
call npx expo start
pause
