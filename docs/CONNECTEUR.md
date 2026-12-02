# Format d'un connecteur

Toute application peut envoyer son chiffre d'affaires à Mes enveloppes en exposant une adresse :

```
GET <url>?depuis=AAAA-MM-JJ
En-tête : X-Cle: <clé secrète>
```

Réponse (HTTP 200, JSON) :

```json
{
  "activite": "Suivi Motos",
  "devise": "FC",
  "lignes": [
    {"id": "motos-2026-12-01", "date": "2026-12-01", "montant": 150000, "libelle": "Versements du jour (12 motos)"}
  ]
}
```

Règles appliquées par Mes enveloppes :

- La clé est vérifiée par l'application source ; une réponse autre que 200 est notée comme échec et crée une alerte.
- `id` doit être **unique et stable** pour l'activité : il empêche les doublons.
- L'import relit les **7 derniers jours** à chaque passage. Si une ligne déjà importée a changé (montant, date, devise, libellé),
  l'entrée est mise à jour et la correction est inscrite au **journal des corrections** (« Corrigé à la source »).
- Lignes avec un montant nul, une date invalide ou sans `id` : ignorées.
- Option **Ignorer les dimanches** (par activité) : les lignes datées d'un dimanche ne sont jamais importées.
  Pour Suivi Motos, l'argent des dimanches d'entretien reste dans la caisse d'entretien.
- `devise` accepte `FC`, `CDF` ou `USD` ; une ligne peut porter sa propre `devise`.
- Premier import : à partir de la date de début choisie (sinon les 30 derniers jours).

Exemple minimal en PHP côté source :

```php
<?php
if (!hash_equals('LA_CLE_SECRETE', $_SERVER['HTTP_X_CLE'] ?? '')) { http_response_code(401); exit; }
$depuis = $_GET['depuis'] ?? date('Y-m-d', strtotime('-30 days'));
// ... lire les versements des jours normaux depuis $depuis ...
header('Content-Type: application/json');
echo json_encode(['activite' => 'Suivi Motos', 'devise' => 'FC', 'lignes' => $lignes]);
```
