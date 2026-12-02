<?php
declare(strict_types=1);

/** Courbe SVG simple (aire + ligne) pour le bénéfice accumulé. */
function line_chart(array $points, string $currency, string $color = '#10b981'): string
{
    $w = 640; $h = 200; $pl = 8; $pr = 8; $pt = 16; $pb = 24;
    $vals = array_column($points, 'value');
    $max = max(1, ...$vals);
    $min = min(0, ...$vals);
    $n = count($points);
    $x = fn($i) => $pl + ($n > 1 ? $i * ($w - $pl - $pr) / ($n - 1) : 0);
    $y = fn($v) => $pt + ($h - $pt - $pb) * (1 - ($v - $min) / ($max - $min ?: 1));
    $line = '';
    foreach ($points as $i => $p) {
        $line .= ($i ? 'L' : 'M') . round($x($i), 1) . ' ' . round($y($p['value']), 1);
    }
    $area = $line . 'L' . round($x($n - 1), 1) . ' ' . round($y($min), 1) . 'L' . round($x(0), 1) . ' ' . round($y($min), 1) . 'Z';
    $svg = '<svg viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="Bénéfice accumulé"><defs><linearGradient id="g" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="' . $color . '" stop-opacity=".35"/><stop offset="1" stop-color="' . $color . '" stop-opacity="0"/></linearGradient></defs>';
    for ($g = 0; $g <= 3; $g++) {
        $gy = $pt + ($h - $pt - $pb) * $g / 3;
        $svg .= '<line class="grid" x1="' . $pl . '" x2="' . ($w - $pr) . '" y1="' . $gy . '" y2="' . $gy . '" stroke-dasharray="3 4"/>';
    }
    $svg .= '<path d="' . $area . '" fill="url(#g)"/><path d="' . $line . '" fill="none" stroke="' . $color . '" stroke-width="3" stroke-linejoin="round" stroke-linecap="round"/>';
    foreach ($points as $i => $p) {
        $svg .= '<text x="' . round($x($i), 1) . '" y="' . ($h - 6) . '" text-anchor="' . ($i === 0 ? 'start' : ($i === $n - 1 ? 'end' : 'middle')) . '">' . e($p['label']) . '</text>';
    }
    $last = end($points);
    $svg .= '<circle cx="' . round($x($n - 1), 1) . '" cy="' . round($y($last['value']), 1) . '" r="5" fill="' . $color . '" stroke="#fff" stroke-width="2"/>';
    return $svg . '</svg>';
}
