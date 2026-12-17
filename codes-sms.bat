@echo off
title Codes de connexion (essais)
echo Derniers codes envoyes, tant que les vrais SMS ne sont pas configures :
echo.
findstr /c:"Votre code" "%~dp0backend\storage\logs\laravel.log"
echo.
pause
