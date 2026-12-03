<?php
declare(strict_types=1);

/*
 * Conseiller : l'utilisateur décrit une situation (« 300 000 pour le loyer »),
 * le conseiller dit dans quelle enveloppe prendre l'argent, sur quelle activité et depuis quel compte,
 * vérifie que l'argent est là (solde, part du mois, engagements réservés) puis continue l'échange
 * (« et si je paie seulement 200 000 ? », « c'est pour ma maison », « oui »).
 * Tout est calculé ici, sans service extérieur.
 */

/** Mots-clés → enveloppe (texte sans accents, en minuscules). Les plus précis d'abord. */
const ADVISOR_KEYWORDS = [
    ['epargne|economiser|mettre de cote|garder de cote', 'benefice', 'vous voulez mettre de côté'],
    ['loyer (de |pour )?(la |ma |notre )?maison|loyer perso|ma maison|chez moi|pour la maison', 'remuneration', "c'est une dépense de la maison"],
    ['mon salaire|ma paie|ma paye|me payer|me verser|salaire perso|salaire personnel|pour moi', 'remuneration', "c'est votre propre paie"],
    ['nourriture|manger|ration|famille|enfants?|ecole|scolaire|minerval|hopital|sante|medicaments?|soins|habits?|vetements?|habillement|mariage|deuil|anniversaire|cadeau', 'remuneration', "c'est une dépense personnelle"],
    ['associe|ma part|sa part|leur part', 'remuneration', "c'est la part d'un associé"],
    ['frais (bancaires?|de banque|de retrait|mobile money|m-?pesa|orange money|airtel money)|commission', 'impots', 'ce sont des frais bancaires ou Mobile Money'],
    ['taxes?|impots?|vignettes?|patente|dgi|dgrad|cotisations?|cnss|inpp|onem|amendes?|contraventions?|plaques?|immatriculation|carte rose|permis|mairie|commune|parking|stationnement', 'impots', "c'est une taxe ou une charge officielle"],
    ['loyer|bureau|locaux|local|depot|entrepot', 'fonctionnement', "c'est le loyer d'un local de travail"],
    ['carburant|essence|gasoil|diesel|plein|petrole', 'fonctionnement', "c'est du carburant pour l'activité"],
    ['reparations?|pannes?|garage|mecanicien|pieces?|pneus?|chambre a air|huile|vidange|entretien|batterie|freins?|chaine|lavage', 'fonctionnement', "c'est de l'entretien ou une réparation"],
    ['assurance|controle technique', 'fonctionnement', "c'est une assurance ou un contrôle"],
    ['credit|unites|forfait|internet|wifi|hebergement|nom de domaine|logiciel|abonnement|electricite|snel|courant|regideso|facture', 'fonctionnement', "ce sont des frais pour faire tourner l'activité"],
    ['salaire|chauffeur|gestionnaire|motard|employes?|travailleurs?|prime|journalier', 'fonctionnement', "c'est le salaire ou la prime de quelqu'un qui travaille pour l'activité"],
    ['fournitures?|transport|materiel|outils?|equipement|achat (d.une |de )?moto|nouvelle moto|investir|investissement', 'fonctionnement', "c'est un achat pour faire tourner l'activité"],
];

const ADVISOR_ENV_WORDS = [
    'benefice' => 'benefice', 'remuneration' => 'remuneration', 'impot' => 'impots', 'charges' => 'impots',
    'fonctionnement' => 'fonctionnement',
];

function advisor_norm(string $s): string
{
    $s = mb_strtolower($s);
    $s = strtr($s, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'î' => 'i', 'ï' => 'i', 'í' => 'i', 'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u',
        'ÿ' => 'y', 'œ' => 'oe', '’' => "'", "\u{202F}" => ' ', "\u{00A0}" => ' ']);
    return preg_replace('/\s+/', ' ', trim($s));
}

/** Trouve un montant dans le texte : « 300 000 », « 300k », « 1,5 million », « 50 $ ». */
function advisor_amount(string $n): ?float
{
    if (!preg_match_all('/(?<![\d\/-])(\d{1,3}(?:[ .]\d{3})+|\d+(?:[.,]\d+)?)\s*(k|mille|millions?|m)?(?![\d\/%-])(?!\s*(?:%|pour ?cent|jours?|mois|ans?|h\b|heures?))/u', $n, $m, PREG_SET_ORDER)) {
        return null;
    }
    $best = null;
    foreach ($m as $g) {
        $raw = $g[1];
        if (preg_match('/^\d{1,3}([ .]\d{3})+$/', $raw)) {
            $v = (float) preg_replace('/[ .]/', '', $raw);
        } else {
            $v = (float) str_replace(',', '.', $raw);
        }
        $mult = $g[2] ?? '';
        if ($mult === 'k' || $mult === 'mille') $v *= 1000;
        if (str_starts_with($mult, 'm') && $mult !== 'mille') $v *= 1_000_000;
        if ($v > 0 && ($best === null || $v > $best)) $best = $v;
    }
    return $best;
}

function advisor_currency(string $n): ?string
{
    if (preg_match('/\$|\busd\b|dollars?/u', $n)) return 'USD';
    if (preg_match('/\bfc\b|francs?/u', $n)) return 'FC';
    return null;
}

function advisor_word(string $n, string $word): bool
{
    $w = advisor_norm($word);
    return mb_strlen($w) >= 3 && preg_match('/(?<![a-z0-9])' . preg_quote($w, '/') . '(?![a-z0-9])/u', $n) === 1;
}

/**
 * Comprend le sujet : enveloppe, engagement, catégorie, activité.
 * @return array{env:?string, why:?string, ben:?array, cat:?array, act:?int, explicit:bool}
 */
function advisor_subject(int $uid, string $n, array $acts): array
{
    $r = ['env' => null, 'why' => null, 'ben' => null, 'cat' => null, 'act' => null, 'explicit' => false];
    foreach ($acts as $id => $a) {
        if (advisor_word($n, $a['name'])) { $r['act'] = (int) $id; break; }
    }
    // Enveloppe nommée directement (« dans fonctionnement »)
    foreach (ADVISOR_ENV_WORDS as $w => $env) {
        if (preg_match('/(?<![a-z])' . $w . '/u', $n)) {
            $r['env'] = $env;
            $r['explicit'] = true;
            $r['why'] = 'vous avez choisi cette enveloppe';
        }
    }
    foreach (all('SELECT * FROM beneficiaries WHERE user_id = ? AND archived = 0', [$uid]) as $b) {
        if (advisor_word($n, $b['name']) || ($b['first_name'] && advisor_word($n, $b['first_name'])) || ($b['last_name'] && advisor_word($n, $b['last_name']))) {
            $r['ben'] = $b;
            if (!$r['explicit']) {
                $r['env'] = $b['envelope'];
                $r['why'] = $b['share_mode'] !== 'aucune' ? 'c\'est l\'engagement prévu pour ' . $b['name'] : $b['name'] . ' est rattaché à cette enveloppe';
            }
            break;
        }
    }
    if (!$r['env'] || !$r['ben']) {
        foreach (all('SELECT * FROM categories WHERE user_id = ? ORDER BY CHAR_LENGTH(name) DESC', [$uid]) as $c) {
            if (advisor_word($n, $c['name'])) {
                if ($r['env'] && $c['envelope'] !== $r['env']) continue;
                $r['cat'] = $c;
                if (!$r['env']) {
                    $r['env'] = $c['envelope'];
                    $r['why'] = 'vous classez « ' . $c['name'] . ' » dans cette enveloppe';
                }
                break;
            }
        }
    }
    if (!$r['env']) {
        foreach (ADVISOR_KEYWORDS as [$re, $env, $why]) {
            if (preg_match('/(?<![a-z])(' . $re . ')(?![a-z])/u', $n)) {
                $r['env'] = $env;
                $r['why'] = $why;
                break;
            }
        }
    }
    return $r;
}

/** Chiffres utiles pour décider : solde, part du mois, réservé aux engagements. */
function advisor_figures(int $uid, string $env, ?int $actId, string $cur, ?int $exceptBen = null): array
{
    $month = date('Y-m');
    $from = $month . '-01';
    $to = date('Y-m-t');
    $bal = (float) (movements_by_envelope($uid, $actId)[$env][$cur] ?? 0);
    $planned = (float) (movements_by_envelope($uid, $actId, $from, $to, ['entree'])[$env][$cur] ?? 0);
    $spent = -(float) (movements_by_envelope($uid, $actId, $from, $to, ['depense', 'retrait_benefice'])[$env][$cur] ?? 0);
    $reserved = [];
    foreach (shares_overview($uid, $month) as $it) {
        $b = $it['b'];
        if ($b['envelope'] !== $env || $it['s']['currency'] !== $cur || $it['s']['remaining'] <= 0.5) continue;
        if ($exceptBen && (int) $b['id'] === $exceptBen) continue;
        if (!line_covers($b, $actId)) continue;
        $reserved[] = ['name' => $b['name'], 'amount' => $it['s']['remaining']];
    }
    $res = array_sum(array_column($reserved, 'amount'));
    return ['balance' => $bal, 'planned' => $planned, 'spent' => $spent, 'reserved' => $reserved,
        'reserved_total' => $res, 'free' => $bal - $res];
}

/** Activité où l'enveloppe a le plus d'argent. */
function advisor_best_activity(int $uid, array $acts, string $env, string $cur): array
{
    $bals = envelope_balances($uid);
    $best = null;
    $all = [];
    foreach ($acts as $id => $a) {
        $v = (float) ($bals[$id][$cur][$env] ?? 0);
        $all[$id] = $v;
        if ($best === null || $v > $all[$best]) $best = $id;
    }
    return [$best, $all];
}

/** Compte d'où sortir l'argent : celui de l'engagement, sinon celui de la bonne devise qui a le plus. */
function advisor_account(int $uid, string $cur, float $amount, ?array $ben, ?array $act): ?array
{
    $accounts = array_filter(user_accounts($uid), fn($a) => $a['currency'] === $cur);
    if (!$accounts) return null;
    $bal = account_balances($uid);
    $pick = null;
    if ($ben && $ben['account_id'] && isset($accounts[$ben['account_id']])) $pick = (int) $ben['account_id'];
    if (!$pick && $act && $act['default_account_id'] && isset($accounts[$act['default_account_id']])
        && ($bal[$act['default_account_id']] ?? 0) >= $amount) {
        $pick = (int) $act['default_account_id'];
    }
    if (!$pick) {
        uasort($accounts, fn($x, $y) => ($bal[$y['id']] ?? 0) <=> ($bal[$x['id']] ?? 0));
        $pick = (int) array_key_first($accounts);
    }
    $out = ['id' => $pick, 'name' => $accounts[$pick]['name'], 'balance' => (float) ($bal[$pick] ?? 0), 'alt' => null];
    if ($out['balance'] < $amount) {
        foreach ($accounts as $a) {
            if (($bal[$a['id']] ?? 0) >= $amount) { $out['alt'] = ['id' => (int) $a['id'], 'name' => $a['name'], 'balance' => (float) $bal[$a['id']]]; break; }
        }
    }
    return $out;
}

function advisor_history(int $uid, int $limit = 60): array
{
    $rows = all('SELECT * FROM advisor_messages WHERE user_id = ? ORDER BY id DESC LIMIT ' . $limit, [$uid]);
    return array_reverse(array_map(function ($r) {
        $r['data'] = $r['data'] ? (json_decode($r['data'], true) ?: []) : [];
        return $r;
    }, $rows));
}

function advisor_context(int $uid): array
{
    $d = scalar("SELECT data FROM advisor_messages WHERE user_id = ? AND role = 'assistant' ORDER BY id DESC LIMIT 1", [$uid]);
    return $d ? (json_decode((string) $d, true)['ctx'] ?? []) : [];
}

/** Ajoute le message de l'utilisateur, calcule la réponse et l'enregistre. */
function advisor_talk(int $uid, array $user, string $text): array
{
    $text = mb_substr(trim($text), 0, 800);
    if ($text === '') return [];
    $ctx = advisor_context($uid);
    insert('advisor_messages', ['user_id' => $uid, 'role' => 'user', 'content' => $text]);
    $reply = advisor_reply($uid, $user, $text, $ctx);
    insert('advisor_messages', ['user_id' => $uid, 'role' => 'assistant', 'content' => $reply['text'],
        'data' => json_encode(['ctx' => $reply['ctx'], 'chips' => $reply['chips'] ?? [], 'action' => $reply['action'] ?? null], JSON_UNESCAPED_UNICODE)]);
    return $reply;
}

function advisor_reply(int $uid, array $user, string $text, array $ctx): array
{
    $n = advisor_norm($text);
    $acts = user_activities($uid);
    $first = explode(' ', trim($user['name']))[0];
    if (!$acts) {
        return ['text' => "Créez d'abord une activité et enregistrez une entrée d'argent : je pourrai alors vous dire où prendre l'argent.", 'ctx' => []];
    }
    $amount = advisor_amount($n);
    $curTxt = advisor_currency($n);
    $sub = advisor_subject($uid, $n, $acts);
    $hasEnv = !empty($ctx['env']);
    $hasCtx = $hasEnv || !empty($ctx['amount']);

    // Salutations / aide
    if (!$amount && !$sub['env'] && preg_match('/^(bonjour|bonsoir|salut|hello|coucou|aide|help|\?)\b/u', $n)) {
        return ['text' => "Bonjour $first ! Dites-moi ce que vous voulez payer et combien, par exemple **« 300 000 pour le loyer »** ou **« payer Justice 150 000 »**. Je vous dis dans quelle enveloppe prendre l'argent, si c'est raisonnable, et on en discute.",
            'ctx' => $ctx, 'chips' => ['Combien il me reste ?', '50 000 pour le carburant', '200 000 pour le loyer de la maison']];
    }

    // Combien il reste ?
    if (!$amount && preg_match('/(combien|qu.est.ce que).*(reste|ai|dispo)|solde|disponible|ou en suis/u', $n)) {
        return advisor_balances_reply($uid, $user, $acts, $sub['act'], $curTxt, $ctx);
    }

    // Confirmation
    if ($hasEnv && !$amount && !$sub['env'] && preg_match('/^(oui|ok|d.accord|vas.y|go|enregistre|valide|parfait|c.est bon|on y va|je paie|fais.le)/u', $n)) {
        if (($ctx['verdict'] ?? '') === 'no') {
            return ['text' => "Il n'y a pas assez d'argent pour " . money((float) $ctx['amount'], $ctx['currency'] ?? 'FC') . ' dans ' . env_label($ctx['env'])
                . '. Proposez-moi un montant plus petit, ou dites « dans Fonctionnement » (ou une autre enveloppe) pour voir si elle peut payer.',
                'ctx' => $ctx, 'chips' => ['Combien il me reste ?']];
        }
        if (!empty($ctx['amount'])) {
            return ['text' => 'Parfait. Touchez le bouton pour enregistrer la dépense : tout est déjà rempli, vérifiez et ajoutez une photo du reçu si vous en avez une.',
                'ctx' => $ctx, 'action' => advisor_action($ctx)];
        }
        return ['text' => 'Très bien. Quel montant voulez-vous sortir ?', 'ctx' => $ctx];
    }
    if ($hasEnv && !$amount && !$sub['env'] && preg_match('/^(non|pas maintenant|laisse|annule|stop)/u', $n)) {
        return ['text' => "D'accord, on laisse ça. Dites-moi s'il y a autre chose à payer.", 'ctx' => [], 'chips' => ['Combien il me reste ?']];
    }
    if ($hasEnv && !$amount && !$sub['env'] && preg_match('/pourquoi|explique/u', $n)) {
        $env = $ctx['env'];
        return ['text' => '**' . env_label($env) . '** : ' . ENVELOPES[$env]['hint'] . "\n\nJe l'ai choisie parce que " . ($ctx['why'] ?? 'cela correspond à votre demande')
            . ". Si ce n'est pas le bon cas, dites-moi par exemple « c'est pour la maison » ou « prends dans Fonctionnement ».", 'ctx' => $ctx];
    }

    // Nouveau sujet ou suite de la discussion
    // Suite de la même dépense : « et 50 000 ? », « seulement 20 000 », « sur Suivi Motos ». Sinon c'est un nouveau sujet.
    $rest = trim(preg_replace('/[\d .,]+|\$|\b(k|mille|millions?|fc|francs?|usd|dollars?)\b|[?!.]/u', ' ', $n));
    $isFollow = $hasCtx && !$sub['env'] && !$sub['ben']
        && ($rest === '' || $sub['act'] || str_word_count($rest) <= 2 || preg_match('/^(et|seulement|juste|plutot|si|alors|mais|non|ok|que|avec|maintenant)\b/u', $rest));
    $c = $isFollow ? $ctx : ['subject' => mb_substr($text, 0, 120)];
    if ($sub['env']) { $c['env'] = $sub['env']; $c['why'] = $sub['why']; }
    if ($sub['ben']) { $c['ben'] = (int) $sub['ben']['id']; }
    elseif (!$isFollow) { unset($c['ben']); }
    if ($sub['cat']) { $c['cat'] = (int) $sub['cat']['id']; }
    if ($sub['act']) { $c['act'] = $sub['act']; }
    if ($amount) { $c['amount'] = $amount; }
    if ($curTxt) { $c['currency'] = $curTxt; }
    // Précision sur la même dépense (« c'est pour ma maison », « dans Fonctionnement ») : on garde le montant.
    $isCorrection = $sub['explicit'] || preg_match('/^(c.est|en fait|plutot|non|mais|pour|dans|prends?|sur)\b/u', $n) || str_word_count($n) <= 5;
    if ($hasCtx && !$amount && !$sub['ben'] && !empty($ctx['amount']) && $isCorrection) {
        $c['amount'] = $ctx['amount'];
        $c['subject'] = $ctx['subject'] ?? $c['subject'];
        $c['ben'] = $ctx['ben'] ?? null;
    }
    $ben = !empty($c['ben']) ? find_owned('beneficiaries', (int) $c['ben'], $uid) : null;
    $c['currency'] ??= ($ben['share_currency'] ?? null) ?: 'FC';
    $cur = $c['currency'];

    if (empty($c['env'])) {
        $txt = $amount ? 'Pour ' . money($amount, $cur) . ', je ne sais pas encore à quoi sert cet argent.' : "Je n'ai pas bien compris.";
        return ['text' => $txt . " Dites-moi pour quoi c'est (loyer, carburant, taxe, salaire, famille…) ou choisissez l'enveloppe.",
            'ctx' => $c, 'chips' => ['Dans Fonctionnement', 'Dans Rémunération', 'Dans Impôts et charges']];
    }
    if ($c['env'] === 'benefice') {
        return ['text' => "Mettre de côté, c'est exactement le rôle du **Bénéfice** : 10 % de chaque entrée y va déjà automatiquement, et on n'y touche pas. Si vous voulez épargner plus, faites un **transfert** d'une autre enveloppe vers le Bénéfice, avec une raison.\n\nEt si vous pensiez à **retirer** du Bénéfice : c'est possible seulement en retrait exceptionnel, avec une raison écrite, et une alerte sera créée.",
            'ctx' => $c, 'chips' => ['Combien il me reste ?'], 'action' => ['url' => url('transfert'), 'label' => 'Faire un transfert']];
    }
    if (empty($c['amount'])) {
        $q = $ben ? advisor_ben_hint($uid, $ben) : '';
        return ['text' => 'Ça se prend dans **' . env_label($c['env']) . '**, parce que ' . $c['why'] . '.' . $q . "\n\nQuel montant voulez-vous sortir ?", 'ctx' => $c];
    }
    return advisor_evaluate($uid, $acts, $c, $ben);
}

function advisor_ben_hint(int $uid, array $ben): string
{
    if ($ben['share_mode'] === 'aucune') return '';
    foreach (shares_overview($uid, date('Y-m')) as $it) {
        if ((int) $it['b']['id'] === (int) $ben['id']) {
            return ' Il reste **' . money(max(0, $it['s']['remaining']), $it['s']['currency']) . '** à payer à ' . $ben['name'] . ' fin ' . month_fr(date('Y-m')) . '.';
        }
    }
    return '';
}

function advisor_evaluate(int $uid, array $acts, array $c, ?array $ben): array
{
    $env = $c['env'];
    $cur = $c['currency'];
    $amount = (float) $c['amount'];
    $envName = env_label($env);
    $lines = [];
    $chips = [];

    // Activité : celle citée, celle de l'engagement, ou celle qui a le plus dans cette enveloppe.
    $benActs = $ben ? line_activities($ben) : null;
    $actId = $c['act'] ?? ($benActs && count($benActs) === 1 ? $benActs[0] : null);
    if (!$actId && $benActs) $acts = array_intersect_key($acts, array_flip($benActs)) ?: $acts;
    $actNote = '';
    if (!$actId) {
        [$best, $perAct] = advisor_best_activity($uid, $acts, $env, $cur);
        $actId = $best;
        if (count($acts) > 1) {
            $actNote = ' sur **' . $acts[$actId]['name'] . '**, l\'activité qui a le plus dans cette enveloppe';
            $total = array_sum($perAct);
            if ($perAct[$actId] < $amount && $total >= $amount) {
                $actNote .= ' (une dépense ne va que sur une activité : il faudra peut-être la couper en deux)';
            }
        }
    } elseif (count($acts) > 1) {
        $actNote = ' sur **' . $acts[$actId]['name'] . '**';
    }
    $c['act'] = $actId;
    $f = advisor_figures($uid, $env, $actId, $cur, $ben ? (int) $ben['id'] : null);
    $after = $f['balance'] - $amount;

    $lines[] = 'Prenez ' . money($amount, $cur) . ' dans **' . $envName . '**' . $actNote . ', parce que ' . ($c['why'] ?? 'cela correspond') . '.';

    if ($f['balance'] <= 0) {
        $verdict = 'no';
        $lines[] = '❌ **Pas possible pour l\'instant** : ' . $envName . ' est à ' . money($f['balance'], $cur) . '. Il n\'y a rien à prendre.';
    } elseif ($amount > $f['balance'] + 0.004) {
        $verdict = 'no';
        $lines[] = '❌ **Le montant demandé est supérieur à ce que vous avez** : ' . $envName . ' n\'a que ' . money($f['balance'], $cur)
            . '. Il manque ' . money($amount - $f['balance'], $cur) . '.';
        $chips[] = 'Et ' . money_plain(floor($f['balance']), $cur) . ' ?';
    } elseif ($f['reserved'] && $amount > $f['free'] + 0.004) {
        $verdict = 'warn';
        $names = implode(', ', array_map(fn($r) => $r['name'] . ' (' . money($r['amount'], $cur) . ')', $f['reserved']));
        $lines[] = '⚠️ **Possible, mais ça touche l\'argent déjà promis** : il faut encore payer ' . $names . ' ce mois. Après cette dépense il resterait '
            . money($after, $cur) . ' pour ' . money($f['reserved_total'], $cur) . ' à payer.';
        if ($f['free'] > 0) {
            $lines[] = 'Sans toucher à ces engagements, vous pouvez sortir au plus ' . money($f['free'], $cur) . '.';
            $chips[] = 'Et ' . money_plain(floor($f['free']), $cur) . ' ?';
        }
    } elseif ($f['planned'] > 0 && $f['spent'] + $amount > $f['planned'] + 0.004) {
        $verdict = 'warn';
        $lines[] = '⚠️ **Possible, mais vous dépassez la part de ce mois** : ' . $envName . ' a reçu ' . money($f['planned'], $cur) . ' ce mois et '
            . money($f['spent'], $cur) . ' sont déjà sortis. Vous puisez dans les réserves des mois passés ; il restera ' . money($after, $cur) . '.';
    } elseif ($amount > $f['balance'] * 0.6) {
        $verdict = 'warn';
        $lines[] = '⚠️ **Possible, mais c\'est une grosse part** : ' . round($amount / $f['balance'] * 100) . ' % de ce qu\'il y a dans ' . $envName
            . '. Il restera ' . money($after, $cur) . '. Assurez-vous que rien d\'autre d\'important n\'arrive ce mois.';
    } else {
        $verdict = 'ok';
        $lines[] = '✅ **C\'est raisonnable.** ' . $envName . ' a ' . money($f['balance'], $cur) . ' ; après cette dépense il restera ' . money($after, $cur)
            . ($f['reserved'] ? ', dont ' . money($f['reserved_total'], $cur) . ' déjà promis à vos engagements.' : '.');
    }

    if ($ben && $ben['share_mode'] !== 'aucune') {
        foreach (shares_overview($uid, date('Y-m')) as $it) {
            if ((int) $it['b']['id'] !== (int) $ben['id']) continue;
            $rem = max(0, $it['s']['remaining']);
            if ($amount > $rem + 0.5 && $rem > 0.5) {
                array_unshift($chips, 'Et ' . money_plain(round($rem), $cur) . ' ?');
            }
            if ($amount > $rem + 0.5) {
                $lines[] = 'À noter : il ne reste que ' . money($rem, $cur) . ' à payer à ' . $ben['name'] . ' ce mois. Le reste serait une avance.';
            } else {
                $lines[] = 'Il reste ' . money($rem, $cur) . ' à payer à ' . $ben['name'] . ' ce mois ; après ce paiement : ' . money($rem - $amount, $cur) . '.';
            }
        }
    }

    $acc = advisor_account($uid, $cur, $amount, $ben, $acts[$actId] ?? null);
    if ($acc) {
        $c['account'] = $acc['id'];
        if ($acc['balance'] >= $amount) {
            $lines[] = 'Sortez l\'argent de **' . $acc['name'] . '** (' . money($acc['balance'], $cur) . ' dedans).';
        } elseif ($acc['alt']) {
            $c['account'] = $acc['alt']['id'];
            $lines[] = '**' . $acc['name'] . '** n\'a que ' . money($acc['balance'], $cur) . ' : prenez plutôt depuis **' . $acc['alt']['name'] . '** (' . money($acc['alt']['balance'], $cur) . ').';
        } else {
            $lines[] = 'Attention : aucun de vos comptes en ' . $cur . ' n\'a ' . money($amount, $cur) . ' (le plus garni, ' . $acc['name'] . ', a ' . money($acc['balance'], $cur) . ').';
        }
    }

    if ($verdict === 'no') {
        $others = [];
        $bals = movements_by_envelope($uid, $actId);
        foreach (['fonctionnement', 'remuneration', 'impots'] as $o) {
            if ($o !== $env && ($bals[$o][$cur] ?? 0) >= $amount - max(0, $f['balance'])) $others[] = env_label($o);
        }
        $lines[] = 'Vous pouvez attendre les prochaines entrées, payer une partie maintenant'
            . ($others ? ', ou faire un transfert depuis ' . implode(' ou ', $others) . ' (avec une raison écrite)' : '') . '. On ne touche pas au Bénéfice.';
        if ($others) $c['transfer_from'] = $others;
    } else {
        $lines[] = 'On l\'enregistre ?';
        array_unshift($chips, 'Oui, on l\'enregistre');
    }
    $chips[] = 'Pourquoi cette enveloppe ?';
    $c['verdict'] = $verdict;
    return ['text' => implode("\n\n", $lines), 'ctx' => $c, 'chips' => array_slice(array_unique($chips), 0, 3),
        'action' => $verdict === 'no' ? null : advisor_action($c)];
}

function money_plain(float $amount, string $cur): string
{
    return number_format($amount, $cur === 'USD' ? 2 : 0, ',', ' ') . ($cur === 'USD' ? ' $' : ' FC');
}

function advisor_action(array $c): array
{
    return ['url' => url('depense', array_filter([
        'envelope' => $c['env'] ?? null, 'amount' => isset($c['amount']) ? (string) $c['amount'] : null, 'currency' => $c['currency'] ?? null,
        'activity_id' => $c['act'] ?? null, 'account_id' => $c['account'] ?? null, 'beneficiary_id' => $c['ben'] ?? null,
        'category_id' => $c['cat'] ?? null, 'note' => isset($c['subject']) ? mb_substr($c['subject'], 0, 120) : null,
    ], fn($v) => $v !== null && $v !== '')), 'label' => 'Enregistrer cette dépense'];
}

function advisor_balances_reply(int $uid, array $user, array $acts, ?int $actId, ?string $cur, array $ctx): array
{
    $bals = movements_by_envelope($uid, $actId);
    $curs = $cur ? [$cur] : array_keys(CURRENCIES);
    $lines = ['Voici ce qu\'il y a dans vos enveloppes' . ($actId ? ' pour **' . $acts[$actId]['name'] . '**' : ', toutes activités confondues') . ' :'];
    $any = false;
    foreach ($curs as $c) {
        $row = [];
        foreach (ENVELOPES as $code => $env) {
            $v = (float) ($bals[$code][$c] ?? 0);
            if (abs($v) < 0.005) continue;
            $row[] = '• ' . $env['label'] . ' : **' . money($v, $c) . '**' . ($code === 'benefice' ? ' (on n\'y touche pas)' : '');
        }
        if ($row) { $any = true; $lines[] = implode("\n", $row); }
    }
    if (!$any) $lines = ['Vos enveloppes sont vides pour l\'instant. Enregistrez une entrée d\'argent et elle sera répartie automatiquement.'];
    $res = array_filter(shares_overview($uid, date('Y-m')), fn($it) => $it['s']['remaining'] > 0.5);
    if ($res) {
        $lines[] = 'Déjà promis ce mois : ' . implode(', ', array_map(fn($it) => $it['b']['name'] . ' ' . money($it['s']['remaining'], $it['s']['currency']), $res)) . '.';
    }
    $lines[] = 'Que voulez-vous payer ?';
    return ['text' => implode("\n\n", $lines), 'ctx' => $ctx];
}

/** Rendu d'un message : texte échappé, **gras**, retours à la ligne. */
function advisor_format(string $text): string
{
    $h = e($text);
    $h = preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $h);
    return nl2br($h);
}
