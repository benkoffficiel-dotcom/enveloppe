<?php
// Copiez ce fichier SUR LE SERVEUR sous le nom « enveloppes-config.php »,
// dans le dossier PARENT du site (jamais dans le dépôt GitHub).
// Voir docs/INSTALLATION.md.
return [
    'app_url' => 'https://enveloppes.mumbongo.com',
    'db' => [
        'host' => 'localhost',
        'name' => 'u000000000_enveloppes',
        'user' => 'u000000000_enveloppes',
        'pass' => 'MOT_DE_PASSE_DE_LA_BASE',
    ],
    'mail' => [
        // 'smtp' (recommandé chez Hostinger), 'mail' (fonction PHP mail) ou 'log' (tests)
        'driver' => 'smtp',
        'host' => 'smtp.hostinger.com',
        'port' => 465,               // 465 = SSL
        'user' => 'noreply@mumbongo.com',
        'pass' => 'MOT_DE_PASSE_DE_LA_BOITE',
        'from' => 'noreply@mumbongo.com',
        'from_name' => 'Mes enveloppes',
    ],
    // Secret pour lancer la tâche planifiée par URL (si la tâche cron PHP n'est pas possible)
    'cron_secret' => 'UNE_LONGUE_CHAINE_ALEATOIRE',
    // Mettre à false pour fermer les inscriptions publiques
    'allow_signup' => true,
    'debug' => false,
];
