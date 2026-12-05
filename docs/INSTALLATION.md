# Installer Mes enveloppes sur Hostinger

Durée : environ 15 minutes, une seule fois.

## 1. Le sous-domaine

hPanel > **Domaines** > **Sous-domaines** : créez `enveloppes` sur `mumbongo.com`.
Notez le dossier proposé, en général `public_html/enveloppes`.
Vérifiez que le **SSL** est actif pour `enveloppes.mumbongo.com` (hPanel > Sécurité > SSL).

## 2. La base de données

hPanel > **Bases de données** > **Gestion** : créez une base MySQL, par exemple `enveloppes`.
Hostinger ajoute un préfixe : notez le **nom complet de la base**, le **nom d'utilisateur** et le **mot de passe**.
Les tables se créent toutes seules au premier chargement de l'application.

## 3. La boîte d'envoi des e-mails

hPanel > **E-mails** : créez `noreply@mumbongo.com` (ou utilisez une boîte existante) et notez son mot de passe.
Elle sert à envoyer les codes de connexion et le rapport hebdomadaire.

## 4. Le fichier de configuration (secret, hors GitHub)

**Le plus simple** : une fois le code déployé (étape 5), ouvrez `https://enveloppes.mumbongo.com`.
Tant qu'aucune configuration n'existe, une **installation guidée** s'affiche : saisissez le mot de passe de la base,
elle vérifie la connexion et écrit le fichier `enveloppes-config.php` au-dessus de `public_html` (hors d'atteinte du web).

**À la main** : hPanel > **Gestionnaire de fichiers** : dans le dossier **parent** du site (par exemple `public_html`, juste au-dessus de `enveloppes`),
créez le fichier `enveloppes-config.php` en copiant le contenu de `config.example.php`, puis remplacez :

- `db.name`, `db.user`, `db.pass` par les informations de l'étape 2 (laissez `host` à `localhost`) ;
- `mail.user`, `mail.pass`, `mail.from` par la boîte de l'étape 3 ;
- `cron_secret` par une longue phrase au hasard.

Ce fichier n'est jamais envoyé sur GitHub. L'application le cherche automatiquement dans les dossiers parents.

## 5. Le déploiement automatique depuis GitHub

Deux possibilités. La première est la plus simple.

**A. Git intégré de hPanel (recommandé)**
1. hPanel > **Avancé** > **Git** (sur le site mumbongo.com).
2. Dépôt : `git@github.com:benkoffficiel-dotcom/enveloppe.git`, branche `main`, dossier : `public_html/enveloppes` (vide).
3. Le dépôt étant privé, hPanel affiche une **clé SSH** : ajoutez-la sur GitHub dans le dépôt > Settings > **Deploy keys** (lecture seule).
4. Cliquez **Créer**, puis **Déployer**.
5. Activez le **déploiement automatique** : hPanel donne une adresse *webhook* ; ajoutez-la sur GitHub > Settings > **Webhooks** (type `application/json`, événement *push*).

**B. GitHub Actions par FTP** (le fichier `.github/workflows/deploy.yml` est déjà prêt)
1. hPanel > **Fichiers** > **Comptes FTP** : notez l'hôte, l'utilisateur et le mot de passe.
2. Sur GitHub > dépôt > Settings > **Secrets and variables** > **Actions**, ajoutez :
   `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`, `FTP_SERVER_DIR` (par exemple `/domains/mumbongo.com/public_html/enveloppes/`).
3. Chaque push sur `main` déploie automatiquement.

## 6. La tâche planifiée (import quotidien + rapport hebdomadaire)

hPanel > **Avancé** > **Tâches Cron** : ajoutez une tâche **toutes les heures** (`0 * * * *`), type *PHP* :

```
/usr/bin/php /home/<votre-utilisateur>/domains/mumbongo.com/public_html/enveloppes/cron/run.php
```

(Le chemin exact du dossier est affiché en haut du Gestionnaire de fichiers.)
La tâche relit les connecteurs (Suivi Motos…) à chaque passage, et l'app les relit aussi en direct (au plus une fois par minute) tant qu'elle est ouverte. Elle envoie aussi à chacun son rapport le jour et à l'heure choisis.
Le journal est dans `storage/logs/cron.log`.

Si la tâche PHP n'est pas possible, utilisez une tâche « URL » :
`https://enveloppes.mumbongo.com/?p=cron&cle=<cron_secret>`.

## 7. Premier lancement

1. Ouvrez `https://enveloppes.mumbongo.com`, cliquez **Créer mon espace**, saisissez le code reçu par e-mail.
2. **Activités** : créez « Suivi Motos » (et vos autres activités).
3. **Où est mon argent** : ajoutez vos comptes (M-Pesa, Orange Money, banque…).
4. **Réglages** : adresse du rapport hebdomadaire, taux du dollar (facultatif), bénéficiaires de la rémunération.
5. Sur le téléphone : menu du navigateur > **Ajouter à l'écran d'accueil** pour installer l'application.

Si vous ne voulez pas que d'autres personnes créent un compte, mettez `'allow_signup' => false` dans le fichier de configuration.

## 8. Brancher Suivi Motos (plus tard)

Quand Suivi Motos fournira son point d'accès (format dans `docs/CONNECTEUR.md`) :
Activités > Suivi Motos > Connecteur : adresse + clé secrète, date de début, et cochez **Ignorer les dimanches**.
Le bouton **Importer maintenant** permet de tester tout de suite.
