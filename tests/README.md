# Tests de bout en bout

1. Base MySQL locale + `config.php` avec `mail.driver = 'log'`.
2. `php -S 127.0.0.1:8099` à la racine, et `php -S 127.0.0.1:8098 tests/fake-connector.php` (faux connecteur).
3. `mkdir -p tests/tmp && echo a > tests/tmp/variant && node tests/e2e.js` (Playwright requis).

Le scénario crée un compte, des activités, importe le faux connecteur (dimanche ignoré, correction à la source),
saisit entrées, dépenses, retrait du bénéfice, transfert, change les pourcentages, corrige une opération,
exporte en Excel et en PDF, et vérifie le code de connexion.
