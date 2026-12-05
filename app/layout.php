<?php
declare(strict_types=1);

function asset(string $path): string
{
    $file = ROOT . '/' . $path;
    return $path . (is_file($file) ? '?v=' . filemtime($file) : '');
}

function render_page(string $title, string $body, array $opts = []): void
{
    $user = current_user();
    $active = $opts['nav'] ?? '';
    $flash = flash();
    $back = $opts['back'] ?? null;
    header('Content-Type: text/html; charset=utf-8');
    ?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#065f46">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="Enveloppes">
<title><?= e($title) ?> · Mes enveloppes</title>
<link rel="manifest" href="manifest.webmanifest">
<link rel="icon" href="assets/icons/icon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="assets/icons/icon-192.png">
<link rel="stylesheet" href="<?= e(asset('assets/app.css')) ?>">
</head>
<body class="<?= $user ? 'app' : 'guest' ?>" data-ver="<?= e(app_version()) ?>"<?php if ($user): ?> data-rev="<?= data_rev((int) $user['id']) ?>"<?php endif; ?>>
<?php if ($user): ?>
<header class="topbar">
  <?php if ($back): ?><a class="iconbtn" href="<?= e($back) ?>" aria-label="Retour"><?= icon('back') ?></a><?php else: ?><span class="brand-dot"><?= icon('wallet') ?></span><?php endif; ?>
  <h1><?= e($title) ?></h1>
  <a class="iconbtn" href="<?= e(url('alertes')) ?>" aria-label="Alertes"><?= icon('alert') ?><?php
    $n = (int) scalar('SELECT COUNT(*) FROM alerts WHERE user_id = ? AND read_at IS NULL', [$user['id']]);
    if ($n) echo '<span class="badge">' . $n . '</span>'; ?></a>
</header>
<?php endif; ?>
<main class="<?= $user ? 'container page-' . e($opts['page'] ?? '') : 'auth' ?>">
<?php if ($flash): ?><div class="flash flash-<?= e($flash['type']) ?>"><?= icon($flash['type'] === 'ok' ? 'check' : 'alert') ?><span><?= e($flash['msg']) ?></span></div><?php endif; ?>
<?= $body ?>
</main>
<?php if ($user): ?>
<nav class="tabbar">
  <span class="side-only side-brand"><span class="brand-dot"><?= icon('wallet') ?></span>Mes enveloppes</span>
  <a href="<?= e(url('accueil')) ?>" class="<?= $active === 'accueil' ? 'on' : '' ?>"><?= icon('home') ?><span>Accueil</span></a>
  <a href="<?= e(url('operations')) ?>" class="<?= $active === 'operations' ? 'on' : '' ?>"><?= icon('list') ?><span>Opérations</span></a>
  <button type="button" class="fab" data-open="sheet-add" aria-label="Ajouter"><?= icon('plus') ?><span class="side-only">Ajouter</span></button>
  <a href="<?= e(url('engagements')) ?>" class="side-only"><?= icon('pie') ?><span>Budget</span></a>
  <a href="<?= e(url('conseiller')) ?>" class="side-only"><?= icon('sparkle') ?><span>Conseiller</span></a>
  <a href="<?= e(url('comptes')) ?>" class="side-only"><?= icon('bank') ?><span>Mes comptes</span></a>
  <a href="<?= e(url('rapports')) ?>" class="<?= $active === 'rapports' ? 'on' : '' ?>"><?= icon('chart') ?><span>Rapports</span></a>
  <a href="<?= e(url('plus')) ?>" class="<?= $active === 'plus' ? 'on' : '' ?>"><?= icon('menu') ?><span>Plus</span></a>
</nav>
<div class="sheet" id="sheet-add" hidden>
  <div class="sheet-panel">
    <div class="sheet-grip"></div>
    <h2>Ajouter</h2>
    <div class="sheet-grid">
      <a href="<?= e(url('entree')) ?>"><span class="tile tile-in"><?= icon('in') ?></span>Entrée d'argent</a>
      <a href="<?= e(url('depense')) ?>"><span class="tile tile-out"><?= icon('out') ?></span>Dépense</a>
      <a href="<?= e(url('transfert')) ?>"><span class="tile tile-swap"><?= icon('swap') ?></span>Transfert entre enveloppes</a>
      <a href="<?= e(url('mouvement')) ?>"><span class="tile tile-acc"><?= icon('bank') ?></span>Déplacer de l'argent (caisse, banque…)</a>
      <a href="<?= e(url('conseiller')) ?>"><span class="tile tile-neutral"><?= icon('sparkle') ?></span>Où prendre l'argent ? (conseiller)</a>
    </div>
    <button type="button" class="btn btn-ghost btn-block" data-close>Fermer</button>
  </div>
</div>
<?php endif; ?>
<script src="<?= e(asset('assets/app.js')) ?>" defer></script>
</body>
</html>
<?php
}

/** Grille d'actions façon application bancaire : [page, icône, libellé, couleur, paramètres]. */
/** Carte « Installer l'application » ; le JS l'affiche seulement si l'app n'est pas déjà installée. $mode : always (menu Plus) ou auto (accueil, connexion). */
function install_card(string $mode = 'auto'): string
{
    return '<div class="install-card" data-install="' . e($mode) . '" hidden><span class="tile">' . icon('download') . '</span>'
        . '<div class="grow"><strong>Installer l\'application</strong><br><small data-install-txt>Ajoutez Mes enveloppes à l\'écran d\'accueil : elle s\'ouvrira comme une vraie application.</small></div>'
        . '<button type="button" class="btn btn-primary btn-sm" data-install-btn hidden>Installer</button>'
        . ($mode === 'auto' ? '<button type="button" class="install-x" data-install-close aria-label="Fermer">×</button>' : '') . '</div>';
}

function action_grid(array $items, string $class = 'qa-grid'): string
{
    $h = '<nav class="' . $class . '">';
    foreach ($items as $it) {
        $h .= '<a href="' . e(url($it[0], $it[4] ?? []) . (isset($it[5]) ? '#' . $it[5] : '')) . '"><span class="qa-ic" style="--c:' . $it[3] . '">' . icon($it[1]) . '</span><span>' . e($it[2]) . '</span></a>';
    }
    return $h . '</nav>';
}

const MAIN_ACTIONS = [
    ['entree', 'in', 'Encaisser', '#10b981'],
    ['depense', 'out', 'Dépenser', '#f43f5e'],
    ['transfert', 'swap', 'Transférer', '#8b5cf6'],
    ['conseiller', 'sparkle', 'Conseiller', '#f59e0b'],
];

const SERVICE_ACTIONS = [
    ['engagements', 'pie', 'Budget', '#6366f1'],
    ['engagements', 'users', 'Équipe', '#0ea5e9', [], 'equipe'],
    ['comptes', 'bank', 'Mes comptes', '#0369a1'],
    ['activites', 'briefcase', 'Activités', '#334155'],
    ['rapports', 'chart', 'Rapports', '#059669'],
    ['mouvement', 'cash', 'Déplacer', '#14b8a6'],
    ['alertes', 'alert', 'Alertes', '#e11d48'],
    ['reglages', 'gear', 'Réglages', '#64748b'],
];

/* ---------- Petits composants de formulaire ---------- */

function field_select(string $name, string $label, array $options, mixed $selected = null, array $attrs = []): string
{
    $a = '';
    foreach ($attrs as $k => $v) {
        $a .= ' ' . e($k) . ($v === true ? '' : '="' . e($v) . '"');
    }
    $h = '<label class="field"><span>' . e($label) . '</span><select name="' . e($name) . '"' . $a . '>';
    foreach ($options as $value => $text) {
        if (is_array($text)) {
            $h .= '<option value="' . e($value) . '"' . ((string) $value === (string) $selected ? ' selected' : '');
            foreach ($text['data'] ?? [] as $dk => $dv) $h .= ' data-' . e($dk) . '="' . e($dv) . '"';
            $h .= '>' . e($text['label']) . '</option>';
        } else {
            $h .= '<option value="' . e($value) . '"' . ((string) $value === (string) $selected ? ' selected' : '') . '>' . e($text) . '</option>';
        }
    }
    return $h . '</select></label>';
}

function field_input(string $name, string $label, mixed $value = '', string $type = 'text', array $attrs = []): string
{
    $a = '';
    foreach ($attrs as $k => $v) {
        $a .= ' ' . e($k) . ($v === true ? '' : '="' . e($v) . '"');
    }
    return '<label class="field"><span>' . e($label) . '</span><input type="' . e($type) . '" name="' . e($name) . '" value="' . e($value) . '"' . $a . '></label>';
}

function field_amount(string $name, string $label, mixed $value = '', string $currencyName = 'currency', string $currency = 'FC'): string
{
    $h = '<label class="field"><span>' . e($label) . '</span><div class="amount-row">'
        . '<input class="amount" type="text" inputmode="decimal" autocomplete="off" name="' . e($name) . '" value="' . e($value) . '" placeholder="0" required>'
        . '<select name="' . e($currencyName) . '" class="cur">';
    foreach (CURRENCIES as $c => $l) {
        $h .= '<option value="' . $c . '"' . ($c === $currency ? ' selected' : '') . '>' . ($c === 'USD' ? '$' : 'FC') . '</option>';
    }
    return $h . '</select></div></label>';
}

function envelope_chip(string $code): string
{
    $env = ENVELOPES[$code] ?? null;
    if (!$env) return '';
    return '<span class="chip" style="--c:' . $env['color'] . '">' . icon($env['icon']) . e($env['label']) . '</span>';
}

function empty_state(string $icon, string $text, ?string $ctaUrl = null, ?string $ctaLabel = null): string
{
    return '<div class="empty">' . icon($icon) . '<p>' . e($text) . '</p>' . ($ctaUrl ? '<a class="btn btn-primary" href="' . e($ctaUrl) . '">' . e($ctaLabel) . '</a>' : '') . '</div>';
}

function op_row(array $op): string
{
    $icons = ['entree' => ['in', 'tile-in'], 'depense' => ['out', 'tile-out'], 'transfert' => ['swap', 'tile-swap']];
    [$ic, $cls] = $icons[$op['type']];
    if ($op['type'] === 'depense' && ($op['env_code'] ?? '') && isset(ENVELOPES[$op['env_code']])) {
        $ic = ENVELOPES[$op['env_code']]['icon'];
    }
    $amountCls = $op['type'] === 'entree' ? 'pos' : ($op['type'] === 'depense' ? 'neg' : '');
    return '<a class="op' . ($op['cancelled'] ? ' cancelled' : '') . '" href="' . e(url('operation', ['t' => $op['type'], 'id' => $op['id']])) . '">'
        . '<span class="tile ' . $cls . '">' . icon($ic) . '</span>'
        . '<span class="op-main"><strong>' . e($op['label']) . '</strong><small>' . e(date_fr($op['date']) . ' · ' . $op['activity'] . ($op['type'] !== 'entree' ? ' · ' . $op['envelope'] : '')) . '</small></span>'
        . '<span class="op-amt ' . $amountCls . '">' . money($op['amount'], $op['currency'], $op['type'] === 'entree') . ($op['cancelled'] ? '<small>annulée</small>' : '') . '</span></a>';
}

const DONUT_COLORS = ['#6366f1', '#f59e0b', '#10b981', '#ec4899', '#0ea5e9', '#8b5cf6', '#ef4444', '#14b8a6', '#84cc16', '#f97316'];

/**
 * Cercle de répartition et sa légende.
 * $parts : [['label' => …, 'pct' => %, 'color' => ?, 'note' => ?, 'href' => ?], …] ; ce qui manque pour 100 % est « $free » en gris.
 */
function donut(array $parts, string $center, string $sub = '', ?string $free = 'Libre', string $class = ''): string
{
    $segs = [];
    $at = 0.0;
    $legend = '';
    foreach (array_values($parts) as $i => $p) {
        $pct = max(0.0, (float) $p['pct']);
        $color = $p['color'] ?? DONUT_COLORS[$i % count(DONUT_COLORS)];
        $end = min(100.0, $at + $pct);
        if ($end > $at) $segs[] = $color . ' ' . round($at, 2) . '% ' . round($end, 2) . '%';
        $at += $pct;
        $inner = '<i style="background:' . e($color) . '"></i><span class="grow">' . e($p['label']) . (isset($p['note']) ? '<br><small class="muted">' . $p['note'] . '</small>' : '') . '</span><b>' . pct_txt($pct) . '</b>';
        $legend .= '<li>' . (isset($p['href']) ? '<a href="' . e($p['href']) . '">' . $inner . '</a>' : $inner) . '</li>';
    }
    if ($at < 99.995) {
        $segs[] = 'var(--line) ' . round($at, 2) . '% 100%';
        if ($free !== null) $legend .= '<li><i style="background:var(--line)"></i><span class="grow">' . e($free) . '</span><b>' . pct_txt(100 - $at) . '</b></li>';
    }
    if (!$segs) $segs[] = 'var(--line) 0% 100%';
    // « 475 000 FC » : le chiffre sur une ligne, la devise avec la légende dessous.
    if (preg_match('/^(.*\d)\x{00A0}(FC|\$)$/u', $center, $m)) {
        $center = $m[1];
        $sub = $m[2] . ($sub !== '' ? ' ' . $sub : '');
    }
    $len = mb_strlen($center);
    $class .= $len > 9 ? ' c-xs' : ($len > 6 ? ' c-sm' : '');
    $over = $at > 100.004 ? '<p class="neg" style="font-size:13px;margin:6px 0 0">Plus de 100 % prévu : à corriger.</p>' : '';
    return '<div class="donut-box ' . e($class) . '"><div class="rep-donut" style="background:conic-gradient(' . implode(',', $segs) . ')"><span><b>' . $center . '</b>'
        . ($sub !== '' ? '<small>' . e($sub) . '</small>' : '') . '</span></div><ul class="donut-legend">' . $legend . '</ul></div>' . $over;
}
