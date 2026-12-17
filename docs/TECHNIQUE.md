# Documentation technique

## Organisation
- **API** : Laravel 13, PHP 8.3+. Routes dans `backend/routes/api.php`, contrôleurs dans `app/Http/Controllers/Api`, réglages dans `config/eglise.php`.
- **Connexion** : jeton Bearer, seule son empreinte est enregistrée. Codes à 6 chiffres hachés, valables 10 minutes, 5 essais.
- **Fichiers** : stockés dans `storage/app/private`, servis par des adresses signées qui expirent, avec lecture partielle pour l'audio.
- **Tâches** : `eglise:publier` chaque minute (verset, annonces, rappels, anniversaires), `eglise:sauvegarder` à 2 h (base et fichiers).
- **Discussions** : l'application interroge l'API toutes les 4 secondes quand un groupe est ouvert. Il n'y a pas de WebSocket à installer.

Tests : `cd backend && php artisan test`. Types du mobile : `cd mobile && npm run typecheck`.

## Mise en ligne
1. Serveur avec PHP 8.3+, MySQL 8 ou MariaDB, un nom de domaine et **HTTPS** (obligatoire pour l'application mobile).
2. API : `composer install --no-dev`, copier `.env.example` en `.env`, puis régler `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, `FRONTEND_URL`, la base, l'envoi d'e-mails. Ensuite `php artisan key:generate` et `php artisan migrate --force`. Gardez une copie de `APP_KEY`.
3. Site : `cd frontend && npm ci && npm run build`, puis servir `frontend/dist`.
4. Le site et l'API partagent **la même adresse** : `/api` va vers Laravel, le reste vers `dist`.

```nginx
root /var/www/eglise/frontend/dist;
client_max_body_size 210M;
location / { try_files $uri /index.html; }
location /api {
    fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME /var/www/eglise/backend/public/index.php;
    fastcgi_read_timeout 300;
}
```

5. Deux processus permanents : le cron `* * * * * php /var/www/eglise/backend/artisan schedule:run`, et `php artisan queue:work` sous Supervisor ou systemd. Sans eux, ni publication programmée ni notification.
6. Derrière un proxy, remplir `TRUSTED_PROXIES`.
7. Copier régulièrement `storage/app/private/backups` **hors du serveur** et tester une restauration.

## Services à ouvrir
| Service | À quoi il sert | Où le régler |
|---|---|---|
| Twilio | SMS des codes | `SMS_DRIVER=twilio`, `TWILIO_*` |
| SMTP | Codes par e-mail | `MAIL_*` |
| Expo (EAS), Firebase et Apple | Notifications et fabrication de l'application | `eas init` dans `mobile/` |
| Google Play et App Store | Publication | comptes développeur |

## Fabriquer l'application
Remplacez d'abord `ADRESSE-DE-VOTRE-SITE` dans `mobile/eas.json`.
```bash
cd mobile
npx eas-cli login
npx eas-cli init
npx eas-cli build -p android --profile apk
npx eas-cli build -p all --profile production
```
`eas init` ajoute l'identifiant du projet dans `app.json` : les notifications en ont besoin. Sur Android, il faut aussi une clé Firebase (`google-services.json`) et l'envoyer avec `eas credentials`. L'identifiant `com.ceportonovo.app` ne peut plus changer après la première publication.

## Limites de cette version
- Pas de dons par Mobile Money.
- Le débit audio ne s'adapte pas à la connexion.
- Les fichiers sont sur le serveur, sans CDN.
- Les livres ePub et documents Word s'ouvrent dans une autre application du téléphone.
- Expo Go sur Android ne reçoit pas les notifications : il faut l'application fabriquée.
