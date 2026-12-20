<?php
declare(strict_types=1);

/**
 * Pourcentages de répartition actuels. Ils valent pour toutes les entrées, passées comprises :
 * quand on les change, tout est recalculé (voir set_rates()).
 */
function rate_for(int $uid): array
{
    $r = one('SELECT * FROM allocation_rates WHERE user_id = ? ORDER BY valid_from DESC, id DESC LIMIT 1', [$uid]);
    if (!$r) {
        $r = ['id' => null, 'pct_benefice' => 10, 'pct_remuneration' => 50, 'pct_impots' => 18, 'pct_fonctionnement' => 22];
    }
    return $r;
}

/** Répartit un montant ; l'arrondi est absorbé par la plus grosse enveloppe pour que la somme soit exacte. */
function split_amount(float $amount, array $rate, string $currency): array
{
    $decimals = $currency === 'USD' ? 2 : 0;
    $parts = [];
    foreach (array_keys(ENVELOPES) as $env) {
        $parts[$env] = round($amount * (float) $rate['pct_' . $env] / 100, $decimals);
    }
    $diff = round($amount - array_sum($parts), 2);
    if ($diff != 0.0) {
        $largest = array_search(max($parts), $parts, true);
        $parts[$largest] = round($parts[$largest] + $diff, 2);
    }
    return $parts;
}

/** Régénère les mouvements d'enveloppes d'une opération. */
function rebuild_movements(string $type, int $id): void
{
    q('DELETE FROM movements WHERE ref_type = ? AND ref_id = ?', [$type, $id]);
    $table = ['entree' => 'entries', 'depense' => 'expenses', 'transfert' => 'transfers'][$type];
    $op = one("SELECT * FROM $table WHERE id = ?", [$id]);
    if (!$op || $op['cancelled_at']) {
        return;
    }
    $base = ['user_id' => $op['user_id'], 'currency' => $op['currency'], 'op_date' => $op['op_date'], 'ref_type' => $type, 'ref_id' => $id];
    if ($type === 'entree') {
        $rate = rate_for((int) $op['user_id']);
        foreach (split_amount((float) $op['amount'], $rate, $op['currency']) as $env => $amt) {
            insert('movements', $base + ['activity_id' => $op['activity_id'], 'envelope' => $env, 'amount' => $amt, 'kind' => 'entree']);
        }
    } elseif ($type === 'depense') {
        insert('movements', $base + ['activity_id' => $op['activity_id'], 'envelope' => $op['envelope'], 'amount' => -(float) $op['amount'], 'kind' => $op['kind']]);
    } else {
        insert('movements', $base + ['activity_id' => $op['from_activity_id'], 'envelope' => $op['from_envelope'], 'amount' => -(float) $op['amount'], 'kind' => 'transfert']);
        insert('movements', $base + ['activity_id' => $op['to_activity_id'], 'envelope' => $op['to_envelope'], 'amount' => (float) $op['amount'], 'kind' => 'transfert']);
    }
}

/**
 * Recalcule la répartition de toutes les entrées d'un compte avec les pourcentages actuels,
 * y compris les entrées passées. Les dépenses et transferts ne bougent pas : ce sont des montants réels.
 */
function recalc_all_entries(int $uid): int
{
    return tx(function () use ($uid) {
        $rate = rate_for($uid);
        q("DELETE FROM movements WHERE user_id = ? AND ref_type = 'entree'", [$uid]);
        $rows = [];
        $n = 0;
        $flush = function () use (&$rows) {
            if (!$rows) return;
            $sql = 'INSERT INTO movements (user_id, activity_id, envelope, currency, op_date, amount, kind, ref_type, ref_id) VALUES '
                . implode(',', array_fill(0, count($rows), '(?,?,?,?,?,?,?,?,?)'));
            q($sql, array_merge(...$rows));
            $rows = [];
        };
        foreach (all('SELECT id, activity_id, op_date, amount, currency FROM entries WHERE user_id = ? AND cancelled_at IS NULL', [$uid]) as $e) {
            foreach (split_amount((float) $e['amount'], $rate, $e['currency']) as $env => $amt) {
                $rows[] = [$uid, $e['activity_id'], $env, $e['currency'], $e['op_date'], $amt, 'entree', 'entree', $e['id']];
            }
            $n++;
            if (count($rows) >= 400) $flush();
        }
        $flush();
        q('UPDATE entries SET rate_id = ? WHERE user_id = ?', [$rate['id'], $uid]);
        return $n;
    });
}

/** Enregistre de nouveaux pourcentages (total 100 %) et recalcule tout, passé compris. Renvoie le nombre d'entrées recalculées. */
function set_rates(int $uid, array $vals): int
{
    return tx(function () use ($uid, $vals) {
        q('DELETE FROM allocation_rates WHERE user_id = ?', [$uid]);
        insert('allocation_rates', ['user_id' => $uid, 'valid_from' => '2000-01-01', 'pct_benefice' => $vals['benefice'], 'pct_remuneration' => $vals['remuneration'],
            'pct_impots' => $vals['impots'], 'pct_fonctionnement' => $vals['fonctionnement']]);
        return recalc_all_entries($uid);
    });
}

/** Recalcul unique après la mise à jour qui a rendu les pourcentages valables pour tout le passé. */
function recalc_if_needed(int $uid, array $user): void
{
    if (empty($user['recalc_needed'])) return;
    tx(function () use ($uid) {
        recalc_all_entries($uid);
        q('UPDATE users SET recalc_needed = 0 WHERE id = ?', [$uid]);
    });
    bump_data_rev($uid);
}

function create_entry(int $uid, array $d): int
{
    return tx(function () use ($uid, $d) {
        $rate = rate_for($uid);
        $id = insert('entries', [
            'user_id' => $uid, 'activity_id' => $d['activity_id'], 'account_id' => $d['account_id'] ?? null,
            'op_date' => $d['op_date'], 'amount' => $d['amount'], 'currency' => $d['currency'], 'note' => $d['note'] ?? null,
            'source' => $d['source'] ?? 'manuel', 'source_ref' => $d['source_ref'] ?? null, 'rate_id' => $rate['id'],
        ]);
        rebuild_movements('entree', $id);
        return $id;
    });
}

function create_expense(int $uid, array $d): int
{
    return tx(function () use ($uid, $d) {
        $id = insert('expenses', ['user_id' => $uid] + $d);
        rebuild_movements('depense', $id);
        if (($d['kind'] ?? '') === 'retrait_benefice') {
            $act = one('SELECT name FROM activities WHERE id = ?', [$d['activity_id']]);
            add_alert($uid, 'Retrait exceptionnel du Bénéfice : ' . money($d['amount'], $d['currency']) . ' (' . ($act['name'] ?? '') . '). Raison : ' . $d['reason'], 'danger');
        }
        return $id;
    });
}

function create_transfer(int $uid, array $d): int
{
    return tx(function () use ($uid, $d) {
        $id = insert('transfers', ['user_id' => $uid] + $d);
        rebuild_movements('transfert', $id);
        if ($d['from_envelope'] === 'benefice') {
            add_alert($uid, 'Transfert sorti du Bénéfice : ' . money($d['amount'], $d['currency']) . '. Raison : ' . $d['reason'], 'danger');
        }
        return $id;
    });
}

const OP_TABLES = ['entree' => 'entries', 'depense' => 'expenses', 'transfert' => 'transfers', 'mouvement' => 'account_moves'];

/**
 * Modifie une opération verrouillée : raison obligatoire, ancienne et nouvelle valeur gardées au journal.
 */
function correct_operation(int $uid, string $type, int $id, array $changes, string $reason, string $action = 'modification'): void
{
    $table = OP_TABLES[$type];
    tx(function () use ($uid, $type, $id, $changes, $reason, $action, $table) {
        $old = one("SELECT * FROM $table WHERE id = ? AND user_id = ? FOR UPDATE", [$id, $uid]);
        if (!$old) {
            throw new RuntimeException('Opération introuvable.');
        }
        $diffOld = $diffNew = [];
        foreach ($changes as $k => $v) {
            if ((string) $old[$k] !== (string) $v) {
                $diffOld[$k] = $old[$k];
                $diffNew[$k] = $v;
            }
        }
        if (!$diffNew) {
            return;
        }
        update($table, $changes, $id);
        insert('corrections', [
            'user_id' => $uid, 'ref_type' => $type, 'ref_id' => $id, 'action' => $action, 'reason' => $reason,
            'old_json' => json_encode($diffOld, JSON_UNESCAPED_UNICODE), 'new_json' => json_encode($diffNew, JSON_UNESCAPED_UNICODE),
        ]);
        if ($type !== 'mouvement') {
            rebuild_movements($type, $id);
        }
    });
}

function cancel_operation(int $uid, string $type, int $id, string $reason): void
{
    $table = OP_TABLES[$type];
    tx(function () use ($uid, $type, $id, $reason, $table) {
        $old = one("SELECT * FROM $table WHERE id = ? AND user_id = ? AND cancelled_at IS NULL FOR UPDATE", [$id, $uid]);
        if (!$old) {
            return;
        }
        q("UPDATE $table SET cancelled_at = NOW() WHERE id = ?", [$id]);
        insert('corrections', [
            'user_id' => $uid, 'ref_type' => $type, 'ref_id' => $id, 'action' => 'annulation', 'reason' => $reason,
            'old_json' => json_encode($old, JSON_UNESCAPED_UNICODE), 'new_json' => json_encode(['cancelled_at' => date('Y-m-d H:i:s')]),
        ]);
        if ($type !== 'mouvement') {
            rebuild_movements($type, $id);
        }
    });
}

function add_alert(int $uid, string $message, string $level = 'warn'): void
{
    insert('alerts', ['user_id' => $uid, 'message' => mb_substr($message, 0, 500), 'level' => $level]);
}

/** Soldes [activity_id][currency][envelope] => montant */
function envelope_balances(int $uid, ?string $until = null): array
{
    $sql = 'SELECT activity_id, currency, envelope, SUM(amount) s FROM movements WHERE user_id = ?';
    $p = [$uid];
    if ($until) {
        $sql .= ' AND op_date <= ?';
        $p[] = $until;
    }
    $out = [];
    foreach (all($sql . ' GROUP BY activity_id, currency, envelope', $p) as $r) {
        $out[$r['activity_id']][$r['currency']][$r['envelope']] = (float) $r['s'];
    }
    return $out;
}

/** Solde de chaque compte (caisse, banque, Mobile Money). */
function account_balances(int $uid): array
{
    $bal = [];
    foreach (all('SELECT account_id id, SUM(amount) s FROM entries WHERE user_id = ? AND cancelled_at IS NULL AND account_id IS NOT NULL GROUP BY account_id', [$uid]) as $r) {
        $bal[$r['id']] = ($bal[$r['id']] ?? 0) + (float) $r['s'];
    }
    foreach (all('SELECT account_id id, SUM(amount) s FROM expenses WHERE user_id = ? AND cancelled_at IS NULL AND account_id IS NOT NULL GROUP BY account_id', [$uid]) as $r) {
        $bal[$r['id']] = ($bal[$r['id']] ?? 0) - (float) $r['s'];
    }
    foreach (all('SELECT from_account_id f, to_account_id t, amount a, amount_to b FROM account_moves WHERE user_id = ? AND cancelled_at IS NULL', [$uid]) as $r) {
        $bal[$r['f']] = ($bal[$r['f']] ?? 0) - (float) $r['a'];
        $bal[$r['t']] = ($bal[$r['t']] ?? 0) + (float) $r['b'];
    }
    return $bal;
}

/** Sommes non affectées à un compte, par devise (entrées - dépenses sans compte). */
function unassigned_money(int $uid): array
{
    $out = [];
    foreach (all('SELECT currency, SUM(amount) s FROM entries WHERE user_id = ? AND cancelled_at IS NULL AND account_id IS NULL GROUP BY currency', [$uid]) as $r) {
        $out[$r['currency']] = ($out[$r['currency']] ?? 0) + (float) $r['s'];
    }
    foreach (all('SELECT currency, SUM(amount) s FROM expenses WHERE user_id = ? AND cancelled_at IS NULL AND account_id IS NULL GROUP BY currency', [$uid]) as $r) {
        $out[$r['currency']] = ($out[$r['currency']] ?? 0) - (float) $r['s'];
    }
    return array_filter($out, fn($v) => abs($v) > 0.001);
}

function ensure_category(int $uid, string $envelope, string $name): ?int
{
    $name = trim($name);
    if ($name === '' || !isset(ENVELOPES[$envelope])) {
        return null;
    }
    $id = scalar('SELECT id FROM categories WHERE user_id = ? AND envelope = ? AND name = ?', [$uid, $envelope, $name]);
    return $id ? (int) $id : insert('categories', ['user_id' => $uid, 'envelope' => $envelope, 'name' => mb_substr($name, 0, 120)]);
}
