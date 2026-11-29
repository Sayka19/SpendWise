<?php
/* Spending analysis for one user: monthly totals, next-month forecast and rule-based insights.
 * Every query is limited to the given user id; nothing here is visible to other users or the admin. */
require_once __DIR__ . '/ml.php';

/* Totals of COMPLETED calendar months, oldest first, gaps filled with 0, at most the last 12.
 * Returns [['2026-06', 11800.0], ...] (empty if the user has no completed month yet). */
function insights_monthly_totals($pdo, $uid) {
    $current = date('Y-m-01');
    $st = $pdo->prepare("SELECT DATE_FORMAT(expense_date,'%Y-%m') ym, SUM(amount) total
                         FROM expenses WHERE user_id = ? AND expense_date < ? GROUP BY ym ORDER BY ym");
    $st->execute([$uid, $current]);
    $by = [];
    foreach ($st->fetchAll() as $r) $by[$r['ym']] = (float)$r['total'];
    if (!$by) return [];
    $cursor = new DateTimeImmutable(array_key_first($by) . '-01');
    $last   = new DateTimeImmutable($current);
    $out = [];
    while ($cursor < $last) {
        $k = $cursor->format('Y-m');
        $out[] = [$k, $by[$k] ?? 0.0];
        $cursor = $cursor->modify('+1 month');
    }
    return array_slice($out, -12);
}

/* Next month's expense forecast. Uses the Python regression model; if Python is unavailable it falls back
 * to a plain average and says so. The model result is cached in the session while the monthly totals are
 * unchanged, so the dashboard does not start Python on every page view. */
function insights_forecast($pdo, $uid) {
    $months = insights_monthly_totals($pdo, $uid);
    $recent = array_slice($months, -6);
    $target = date('Y-m', strtotime('first day of next month'));
    $res = ['enough_data' => false, 'months_used' => count($recent), 'months' => $recent, 'target_month' => $target];
    if (count($recent) < 3) return $res;

    $key = sha1(json_encode(['calendar-v2', $uid, $target, $recent]));
    $cached = $_SESSION['forecast_cache'] ?? null;
    if (is_array($cached) && ($cached['key'] ?? '') === $key && is_array($cached['res'] ?? null)) {
        return $cached['res'] + ['months' => $recent];
    }

    $ml = ml_forecast($recent, $target);
    if ($ml && !empty($ml['enough_data']) && ($ml['target_month'] ?? null) === $target) {
        $res = $ml + ['months' => $recent, 'fallback' => false];
        $_SESSION['forecast_cache'] = ['key' => $key, 'res' => $ml + ['fallback' => false]];
    } else {
        $vals = array_column($recent, 1);
        $avg  = array_sum($vals) / count($vals);
        $sd   = sqrt(array_sum(array_map(fn($v) => ($v - $avg) ** 2, $vals)) / count($vals));
        $res  = ['ok' => true, 'enough_data' => true, 'months_used' => count($recent), 'prediction' => round($avg, 2),
                 'low' => round(max(0, $avg - $sd), 2), 'high' => round($avg + $sd, 2),
                 'method' => 'average of recent months (prediction engine unavailable)', 'months' => $recent, 'target_month' => $target, 'fallback' => true];
    }
    return $res;
}

function insights_one($pdo, $sql, $args) {
    $st = $pdo->prepare($sql); $st->execute($args); return $st->fetchColumn();
}
function insights_all($pdo, $sql, $args) {
    $st = $pdo->prepare($sql); $st->execute($args); return $st->fetchAll();
}

/* Robust, category-specific spending threshold. */
function insights_median(array $values) {
    sort($values, SORT_NUMERIC);
    $n = count($values);
    $i = intdiv($n, 2);
    return $n % 2 ? $values[$i] : ($values[$i - 1] + $values[$i]) / 2;
}

function insights_anomaly_threshold(array $history) {
    if (count($history) < 5) return null;
    $median = insights_median($history);
    $mad = insights_median(array_map(fn($v) => abs($v - $median), $history));
    return ['median' => $median, 'limit' => $median + max(100, 0.5 * $median, 3 * 1.4826 * $mad)];
}

/* Rows sorted by date. Only strictly earlier dates form the baseline;
 * same-day transactions are excluded because their order is unknown. */
function insights_anomalies(array $rows, DateTimeImmutable $today) {
    $end = $today->format('Y-m-d');
    $recent = $today->modify('-30 days')->format('Y-m-d');
    $history = []; $alerts = [];
    foreach ($rows as $r) {
        $date = $r['expense_date'];
        if ($date > $end) continue;
        $cat = $r['category_id'];
        $amount = (float)$r['amount'];
        $start = (new DateTimeImmutable($date))->modify('-90 days')->format('Y-m-d');
        $history[$cat] = array_values(array_filter($history[$cat] ?? [], fn($v) => $v[0] >= $start));
        if ($date >= $recent) {
            $baseline = array_column(array_filter($history[$cat], fn($v) => $v[0] < $date), 1);
            $stats = insights_anomaly_threshold($baseline);
            if ($stats !== null && $amount > $stats['limit']) {
                $alerts[] = $r + ['median' => $stats['median'], 'limit' => $stats['limit']];
            }
        }
        $history[$cat][] = [$date, $amount];
    }
    usort($alerts, fn($a, $b) => ($b['amount'] - $b['limit']) <=> ($a['amount'] - $a['limit']));
    return array_slice($alerts, 0, 3);
}

/* Rule-based insights from the user's own records. Each item: [type(success|info|warning), icon, title, text]. */
function insights_build($pdo, $uid) {
    $out   = [];
    $today = new DateTimeImmutable('today');
    $d     = (int)$today->format('j');                 // days elapsed this month (incl. today)
    $dim   = (int)$today->format('t');
    $m0    = $today->format('Y-m-01');
    $m1    = $today->modify('first day of next month')->format('Y-m-01');
    $p0    = $today->modify('first day of last month')->format('Y-m-01');
    $pSame = $today->modify('first day of last month')->modify('+' . ($d - 1) . ' days')->format('Y-m-d'); // same day last month
    $pEnd  = $today->modify('first day of last month')->modify('last day of this month')->format('Y-m-d');
    if ($pSame > $pEnd) $pSame = $pEnd;

    $cur  = (float)insights_one($pdo, "SELECT COALESCE(SUM(amount),0) FROM expenses WHERE user_id=? AND expense_date>=? AND expense_date<?", [$uid, $m0, $m1]);
    $prevSame = (float)insights_one($pdo, "SELECT COALESCE(SUM(amount),0) FROM expenses WHERE user_id=? AND expense_date>=? AND expense_date<=?", [$uid, $p0, $pSame]);
    $total = (int)insights_one($pdo, "SELECT COUNT(*) FROM expenses WHERE user_id=?", [$uid]);
    if ($total === 0) {
        return [['info', 'bi-lightbulb', 'No expenses yet', 'Add a few expenses and personalised insights will appear here.']];
    }

    // 1. This month vs the same point last month
    if ($prevSame > 0) {
        $pct = ($cur - $prevSame) / $prevSame * 100;
        $word = $pct >= 0 ? 'more' : 'less';
        $out[] = [abs($pct) >= 20 && $pct > 0 ? 'warning' : ($pct <= -10 ? 'success' : 'info'), 'bi-graph-up-arrow',
            'Month-to-date spending',
            sprintf('You have spent %s so far this month, %d%% %s than the same period last month (%s).', money($cur), round(abs($pct)), $word, money($prevSame))];
    } elseif ($cur > 0) {
        $out[] = ['info', 'bi-graph-up-arrow', 'Month-to-date spending', 'You have spent ' . money($cur) . ' so far this month. There is no spending in the same period last month to compare with.'];
    } else {
        $out[] = ['info', 'bi-graph-up-arrow', 'Month-to-date spending', 'No expenses recorded yet this month.'];
    }

    // 2. Top category this month + biggest increase vs same period last month
    $cats = insights_all($pdo, "SELECT c.name, SUM(e.amount) total FROM expenses e JOIN categories c ON c.id=e.category_id
                                WHERE e.user_id=? AND e.expense_date>=? AND e.expense_date<? GROUP BY c.id,c.name ORDER BY total DESC", [$uid, $m0, $m1]);
    if ($cats && $cur > 0) {
        $top = $cats[0];
        $out[] = ['info', 'bi-pie-chart', 'Biggest category', sprintf('%s is your biggest category this month: %s (%d%% of spending).', $top['name'], money($top['total']), round($top['total'] / $cur * 100))];
        $prevCats = [];
        foreach (insights_all($pdo, "SELECT c.name, SUM(e.amount) total FROM expenses e JOIN categories c ON c.id=e.category_id
                                     WHERE e.user_id=? AND e.expense_date>=? AND e.expense_date<=? GROUP BY c.id,c.name", [$uid, $p0, $pSame]) as $r) $prevCats[$r['name']] = (float)$r['total'];
        $best = null;
        foreach ($cats as $c) {
            $p = $prevCats[$c['name']] ?? 0;
            $diff = $c['total'] - $p;
            if ($p > 0 && $diff >= 500 && $diff / $p >= 0.3 && (!$best || $diff > $best['diff'])) $best = ['name' => $c['name'], 'diff' => $diff, 'pct' => $diff / $p * 100, 'prev' => $p, 'cur' => $c['total']];
        }
        if ($best) $out[] = ['warning', 'bi-arrow-up-right-circle', $best['name'] . ' is rising', sprintf('%s spending is up %d%% (%s vs %s in the same period last month).', $best['name'], round($best['pct']), money($best['cur']), money($best['prev']))];
    }

    // 3. Budget risk
    $budgets = insights_all($pdo, "SELECT c.name, b.limit_amount, COALESCE(SUM(e.amount),0) spent FROM budgets b JOIN categories c ON c.id=b.category_id
                                   LEFT JOIN expenses e ON e.user_id=b.user_id AND e.category_id=b.category_id AND e.expense_date>=? AND e.expense_date<?
                                   WHERE b.user_id=? AND b.month=? AND b.year=? GROUP BY b.id,c.name,b.limit_amount",
                                   [$m0, $m1, $uid, (int)$today->format('n'), (int)$today->format('Y')]);
    $risky = 0;
    foreach ($budgets as $b) {
        $limit = (float)$b['limit_amount']; $spent = (float)$b['spent'];
        if ($limit <= 0) continue;
        if ($spent >= $limit) {
            $risky++; $out[] = ['warning', 'bi-exclamation-triangle', $b['name'] . ' budget exceeded', sprintf('You have spent %s of your %s budget (%s over).', money($spent), money($limit), money($spent - $limit))];
        } elseif ($d >= 5 && $spent / $d * $dim > $limit) {
            $risky++; $proj = $spent / $d * $dim;
            $out[] = ['warning', 'bi-exclamation-triangle', $b['name'] . ' budget at risk', sprintf('At this pace you will spend about %s this month, over your %s budget by about %s.', money($proj), money($limit), money($proj - $limit))];
        }
    }
    if ($budgets && !$risky) $out[] = ['success', 'bi-check-circle', 'Budgets on track', 'All your budgets for this month are on track at the current spending pace.'];
    if (!$budgets) $out[] = ['info', 'bi-bullseye', 'No budgets this month', 'Set category budgets to get early warnings when spending runs ahead of plan.'];

    // 4. Savings rate this month
    $inc = (float)insights_one($pdo, "SELECT COALESCE(SUM(amount),0) FROM income WHERE user_id=? AND income_date>=? AND income_date<?", [$uid, $m0, $m1]);
    if ($inc > 0) {
        $rate = ($inc - $cur) / $inc * 100;
        if ($rate < 0) $out[] = ['warning', 'bi-wallet2', 'Spending exceeds income', sprintf('You have spent %s more than you earned this month (income %s, expenses %s).', money($cur - $inc), money($inc), money($cur))];
        elseif ($rate >= 20) $out[] = ['success', 'bi-piggy-bank', 'Healthy savings rate', sprintf('You are keeping %d%% of this month\'s income (%s). A common target is 20%% or more.', round($rate), money($inc - $cur))];
        else $out[] = ['info', 'bi-piggy-bank', 'Savings rate', sprintf('You are keeping %d%% of this month\'s income (%s). Aim for 20%% if you can.', round($rate), money($inc - $cur))];
    }

    // 5. Category-aware unusual spending (robust median and MAD).
    $since = $today->modify('-90 days')->format('Y-m-d');
    $end = $today->format('Y-m-d');
    $rows = insights_all($pdo, "SELECT e.id, e.category_id, c.name category, e.description, e.amount, e.expense_date
        FROM expenses e JOIN categories c ON c.id=e.category_id
        WHERE e.user_id=? AND e.expense_date>=? AND e.expense_date<=? ORDER BY e.expense_date,e.id",
        [$uid, $today->modify('-120 days')->format('Y-m-d'), $end]);
    foreach (insights_anomalies($rows, $today) as $b) {
        $out[] = ['warning', 'bi-search', 'Unusually large expense', sprintf('"%s" (%s on %s) is unusually high for %s. Your typical recorded expense in this category is %s; alert threshold is %s.', $b['description'], money($b['amount']), date('d M', strtotime($b['expense_date'])), $b['category'], money($b['median']), money($b['limit']))];
    }
    $stat = ['n' => count(array_filter($rows, fn($r) => $r['expense_date'] >= $since))];

    // 6. Weekday pattern (last 90 days)
    if ((int)$stat['n'] >= 14) {
        $days = ['', 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        $w = insights_all($pdo, "SELECT DAYOFWEEK(expense_date) dow, SUM(amount) total FROM expenses WHERE user_id=? AND expense_date>=? AND expense_date<=? GROUP BY dow ORDER BY total DESC", [$uid, $since, $end]);
        $all = array_sum(array_column($w, 'total'));
        if ($w && $all > 0 && $w[0]['total'] / $all >= 0.25) $out[] = ['info', 'bi-calendar-week', 'Weekday pattern', sprintf('%d%% of your spending in the last 90 days happened on %ss.', round($w[0]['total'] / $all * 100), $days[(int)$w[0]['dow']])];
    }

    // 7. Many small purchases
    $small = insights_all($pdo, "SELECT COUNT(*) n, COALESCE(SUM(amount),0) total FROM expenses WHERE user_id=? AND expense_date>=? AND expense_date<=? AND amount<300", [$uid, $today->modify('-30 days')->format('Y-m-d'), $end])[0];
    if ((int)$small['n'] >= 15) $out[] = ['info', 'bi-cart', 'Small purchases add up', sprintf('%d purchases under %s added up to %s in the last 30 days.', (int)$small['n'], money(300), money($small['total']))];

    return $out;
}
