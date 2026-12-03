<?php $title = 'Format du connecteur'; $back = url('activites'); ?>
<div class="card">
<p>Chaque application qui veut envoyer son chiffre d'affaires doit fournir une adresse qui répond à :</p>
<pre style="white-space:pre-wrap;background:var(--bg);padding:12px;border-radius:12px;font-size:12.5px">GET &lt;adresse&gt;?depuis=AAAA-MM-JJ
En-tête : X-Cle: &lt;clé secrète&gt;

Réponse JSON :
{
  "activite": "Suivi Motos",
  "devise": "FC",
  "lignes": [
    {"id": "motos-2026-12-01", "date": "2026-12-01",
     "montant": 150000, "libelle": "Versements du jour (12 motos)"}
  ]
}</pre>
<ul>
<li>L'<b>id</b> de chaque ligne doit être unique et stable : il évite les doublons.</li>
<li>Si une ligne déjà importée change (montant, date, libellé), l'entrée est mise à jour et la correction est notée au journal.</li>
<li>L'import relit les 7 derniers jours à chaque passage, pour attraper les corrections.</li>
<li>Option « Ignorer les dimanches » : les lignes datées d'un dimanche ne sont pas importées.</li>
<li><b>devise</b> : « FC » (ou « CDF ») ou « USD ». Une ligne peut aussi préciser sa propre devise.</li>
</ul>
</div>
