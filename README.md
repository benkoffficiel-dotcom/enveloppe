# Mes enveloppes

Application web privée (PWA, mobile d'abord, en français) pour gérer l'argent de plusieurs activités avec la **méthode des 4 enveloppes** :

| Enveloppe | Part par défaut | Règle |
|---|---|---|
| Bénéfice | 10 % | Seulement des dépôts. Retrait exceptionnel = raison écrite + alerte. |
| Rémunération | 50 % | Ce que vous vous versez, et vos associés (bénéficiaires). |
| Impôts et charges | 18 % | Taxes, vignettes, frais bancaires et Mobile Money… |
| Fonctionnement | 22 % | Carburant, réparations, salaires des gestionnaires… |

## Fonctions

- **Multi-comptes** : chacun crée son espace privé (e-mail + mot de passe + code reçu par e-mail).
- **Activités** illimitées, chacune avec ses soldes, plus une vue totale.
- **Entrées** (saisie ou import automatique) réparties aussitôt selon les pourcentages en vigueur à leur date.
- **Dépenses** avec enveloppe, catégorie (liste qui s'enrichit), bénéficiaire, photo du reçu. Jamais dans « Bénéfice ».
- **Transferts** entre enveloppes (raison obligatoire) ; **verrouillage** : toute correction exige une raison, l'ancienne et la nouvelle valeur sont gardées au **journal des corrections**.
- **Où est l'argent** : caisse, banque, Mobile Money, avec mouvements entre comptes.
- **FC et USD séparés**, affichage « tout converti » avec un taux saisi par l'utilisateur.
- **Tableau de bord** : soldes, mois en cours, prévu / dépensé, alertes (négatif, dépassement), courbe du bénéfice accumulé.
- **Rapports consolidés** (CA total, bénéfice, rémunérations versées par personne, par activité, par catégorie) et **exports Excel et PDF**.
- **Rapport hebdomadaire par e-mail** (adresse, jour et heure choisis dans les réglages).
- **Connecteurs** : import en temps réel (à l'ouverture de l'accueil et des rapports) sans doublon depuis vos autres applications (voir `docs/CONNECTEUR.md`).

## Technique

PHP 8.3 + MySQL, sans dépendance externe ni étape de compilation. Les migrations de base de données s'appliquent toutes seules.
Le mot de passe de la base et de la boîte e-mail est dans un fichier **hors du dépôt** (`enveloppes-config.php`).

Installation : voir **[docs/INSTALLATION.md](docs/INSTALLATION.md)**.

## Développement local

```bash
cp config.example.php config.php   # puis renseigner une base locale, mail.driver = 'log'
php -S 127.0.0.1:8099
```
Les codes de connexion sont alors écrits dans `storage/logs/mail.log`.
