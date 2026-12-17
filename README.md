# CE Porto-Novo : application de gestion et de vie d'église

| Dossier | Contenu |
|---|---|
| `backend/` | API Laravel, base MySQL |
| `frontend/` | Panneau d'administration Vue, projection des paroles |
| `mobile/` | Application Android et iOS (Expo) |
| `docs/` | [Guide des membres](docs/GUIDE-MEMBRES.md), [manuel des administrateurs](docs/MANUEL-ADMINISTRATEURS.md), [documentation technique](docs/TECHNIQUE.md) |

## Essayer sur Windows

1. Installez XAMPP (PHP 8.3 ou plus), [Node.js](https://nodejs.org) et [Composer](https://getcomposer.org). Démarrez **MySQL** dans XAMPP.
2. Double-cliquez sur `demarrer.bat`. Il crée la base, installe tout et ouvre http://localhost:3000. Répondez **O** pour avoir des données d'exemple.
3. Pour l'application mobile, double-cliquez sur `demarrer-mobile.bat`, puis scannez le code avec **Expo Go**, téléphone et ordinateur sur le même Wi-Fi. Ou appuyez sur **W** pour l'essayer dans le navigateur.

Comptes d'exemple, mot de passe `password` :

| Compte | Rôle |
|---|---|
| `pasteur@eglise.local` | Super administrateur |
| `secretariat@eglise.local` | Administrateur |
| `leader@eglise.local` | Leader de la Chorale |
| `membre@eglise.local` | Membre |
| `visiteur@eglise.local` | Inscription en attente |

Les codes de connexion ne partent pas par SMS pendant les essais : `codes-sms.bat` les affiche.

## Votre vrai compte super administrateur

Dans `backend/.env`, remplissez `SUPER_ADMIN_EMAIL` et `SUPER_ADMIN_PASSWORD` (10 caractères au moins, entre guillemets), enregistrez, puis connectez-vous sur le site avec ces identifiants. Effacez ensuite le mot de passe du fichier.

Ne gardez jamais les comptes d'exemple sur un site en ligne.
