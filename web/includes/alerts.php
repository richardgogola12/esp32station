<?php
declare(strict_types=1);

/**
 * Hlásenia (upozornenia) podľa umiestnenia zariadenia.
 *
 * Stav sa vyhodnocuje pri každom zápise merania. Hlásenie sa „zdvihne“ (zobrazí, pošle do widgetov),
 * až keď stav trvá dlhšie ako persist minút podľa profilu – krátke výkyvy (sprcha, varenie,
 * otvorené dvere) tak nespôsobia falošný poplach. Keď sa stav vráti do normy, hlásenie sa uzavrie.
 */

const ALERT_LEVELS = ['danger' => 3, 'warning' => 2, 'info' => 1];

/** Zoznam aktívnych podmienok pre meranie. */
function alert_conditions(array $p, float $t, float $h, ?float $trend = null): array
{
    $c = [];
    $f1 = fn(float $v) => number_format($v, 1, ',', ' ');
    $add = function (string $code, string $level, string $title, string $msg, float $val) use (&$c) {
        $c[$code] = ['code' => $code, 'level' => $level, 'title' => $title, 'message' => $msg, 'value' => $val];
    };

    if (is_outdoor($p)) {
        if ($t <= 0) {
            $add('frost', $t <= -10 ? 'warning' : 'info', $t <= -10 ? 'Silný mráz' : 'Mráz', 'Vonku je ' . $f1($t) . ' °C – pozor na poľadovicu', $t);
        } elseif ($t <= 3 && $h >= 85) {
            $add('ice', 'warning', 'Riziko námrazy', $f1($t) . ' °C pri vlhkosti ' . round($h) . ' % – šmykľavé cesty', $t);
        }
        if (!$p['sun'] && $t >= 32) {
            $add('heat', $t >= 35 ? 'danger' : 'warning', 'Horúčava', 'Vonku je ' . $f1($t) . ' °C', $t);
        }
        return array_values($c);
    }

    [$tmin, $tmax] = $p['t'];
    [$hmin, $hmax] = $p['h'];
    $dew = dew_point($t, $h);

    if ($p['frost'] && $t <= 2) {
        $add('frost', 'danger', $p['kind'] === 'greenhouse' ? 'Mráz v skleníku' : 'Hrozí zamrznutie', 'Teplota klesla na ' . $f1($t) . ' °C', $t);
    } elseif ($tmin !== null && $t < $tmin) {
        $add('temp_low', $t < $tmin - 3 ? 'danger' : 'warning', is_living($p) ? 'Chladno' : 'Príliš nízka teplota',
            $f1($t) . ' °C (norma od ' . $f1($tmin) . ' °C)', $t);
    }
    if ($tmax !== null && $t > $tmax) {
        $danger = $t > $tmax + 3 || in_array($p['kind'], ['tech', 'fridge'], true);
        $title = match ($p['kind']) {
            'tech' => 'Prehriatie techniky',
            'fridge' => 'Chladnička nechladí',
            'greenhouse' => 'Prehriatie skleníka',
            default => is_living($p) ? 'Teplo' : 'Príliš vysoká teplota',
        };
        $add('temp_high', $danger ? 'danger' : 'warning', $title, $f1($t) . ' °C (norma do ' . $f1($tmax) . ' °C)', $t);
    }
    if ($hmax !== null && $h > $hmax) {
        $add($p['mold'] ? 'mold' : 'hum_high', $h > $hmax + 10 ? 'danger' : 'warning', $p['mold'] ? 'Riziko plesne' : 'Vysoká vlhkosť',
            round($h) . ' % (norma do ' . round($hmax) . ' %)', $h);
    } elseif ($hmin !== null && $h < $hmin) {
        $add('hum_low', 'info', 'Suchý vzduch', round($h) . ' % (norma od ' . round($hmin) . ' %)', $h);
    }
    if ($dew !== null && $t - $dew < 2 && in_array($p['kind'], ['living', 'sleep', 'kids', 'bath', 'work', 'cellar', 'pantry', 'conservatory'], true)) {
        $add('condensation', 'warning', 'Kondenzácia vlhkosti', 'Rosný bod ' . $f1($dew) . ' °C je blízko teploty ' . $f1($t) . ' °C', $t - $dew);
    }
    if ($trend !== null && abs($trend) >= 4 && $p['kind'] !== 'fridge') {
        $add('rapid', 'info', $trend < 0 ? 'Rýchly pokles teploty' : 'Rýchly nárast teploty',
            ($trend > 0 ? '+' : '') . $f1($trend) . ' °C za hodinu – otvorené okno alebo porucha kúrenia?', $trend);
    }
    return array_values($c);
}

/** Vyhodnotí hlásenia po novom meraní zariadenia. */
function alerts_evaluate(array $dev, float $t, float $h): void
{
    $al = t('alerts');
    $pdo = db();
    $now = now();
    $id = (int)$dev['id'];
    $p = device_profile($dev);

    // nové meranie = zariadenie je online
    $pdo->prepare("UPDATE `$al` SET resolved_at = ? WHERE device_id = ? AND code = 'offline' AND resolved_at IS NULL")->execute([$now, $id]);

    $conds = [];
    if ($p['alerts']) {
        $st = $pdo->prepare('SELECT temperature FROM ' . t('readings') . ' WHERE device_id = ? AND created_at <= ? ORDER BY created_at DESC LIMIT 1');
        $st->execute([$id, date('Y-m-d H:i:s', time() - 3600)]);
        $old = $st->fetchColumn();
        $trend = $old !== false ? $t - (float)$old : null;
        foreach (alert_conditions($p, $t, $h, $trend) as $c) {
            $conds[$c['code']] = $c;
        }
    }

    $st = $pdo->prepare("SELECT * FROM `$al` WHERE device_id = ? AND resolved_at IS NULL AND code <> 'offline'");
    $st->execute([$id]);
    $open = [];
    foreach ($st->fetchAll() as $r) {
        $open[$r['code']] = $r;
    }

    $persist = max(0, (int)$p['persist']) * 60;
    foreach ($conds as $code => $c) {
        $persistThis = $c['level'] === 'danger' ? min($persist, 600) : $persist;
        if ($code === 'rapid') {
            $persistThis = 0;
        }
        if (isset($open[$code])) {
            $r = $open[$code];
            $raise = $r['raised_at'] === null && strtotime($r['started_at']) <= time() - $persistThis;
            $pdo->prepare("UPDATE `$al` SET level = ?, title = ?, message = ?, value = ?, last_at = ?" . ($raise ? ', raised_at = ?' : '') . ' WHERE id = ?')
                ->execute($raise ? [$c['level'], $c['title'], $c['message'], $c['value'], $now, $now, $r['id']]
                                 : [$c['level'], $c['title'], $c['message'], $c['value'], $now, $r['id']]);
        } else {
            $pdo->prepare("INSERT INTO `$al` (user_id, device_id, code, level, title, message, value, started_at, raised_at, last_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([(int)$dev['user_id'], $id, $code, $c['level'], $c['title'], $c['message'], $c['value'], $now, $persistThis === 0 ? $now : null, $now]);
        }
    }
    foreach ($open as $code => $r) {
        if (isset($conds[$code])) {
            continue;
        }
        if ($r['raised_at'] === null) {
            $pdo->prepare("DELETE FROM `$al` WHERE id = ?")->execute([$r['id']]);   // nikdy sa nezobrazilo
        } else {
            $pdo->prepare("UPDATE `$al` SET resolved_at = ? WHERE id = ?")->execute([$now, $r['id']]);
        }
    }

    if (random_int(1, 300) === 1) {
        $pdo->prepare("DELETE FROM `$al` WHERE resolved_at IS NOT NULL AND resolved_at < ?")->execute([date('Y-m-d H:i:s', time() - 90 * 86400)]);
    }
}

/** Hlásenia o nedostupných zariadeniach (volá sa pri zobrazení – nepotrebuje cron). */
function alerts_check_offline(array $devices): void
{
    if (!$devices) {
        return;
    }
    $al = t('alerts');
    $pdo = db();
    $now = now();
    $st = $pdo->prepare("SELECT id FROM `$al` WHERE device_id = ? AND code = 'offline' AND resolved_at IS NULL LIMIT 1");
    foreach ($devices as $d) {
        if (!(int)$d['is_active'] || empty($d['last_seen_at'])) {
            continue;
        }
        $st->execute([(int)$d['id']]);
        $openId = $st->fetchColumn();
        $off = !device_online($d);
        $enabled = !isset($d['alerts_enabled']) || (int)$d['alerts_enabled'] === 1;
        if ($off && $enabled && !$openId) {
            $pdo->prepare("INSERT INTO `$al` (user_id, device_id, code, level, title, message, started_at, raised_at, last_at) VALUES (?, ?, 'offline', 'warning', ?, ?, ?, ?, ?)")
                ->execute([(int)$d['user_id'], (int)$d['id'], 'Zariadenie neodpovedá', 'Posledné meranie ' . date('j. n. H:i', strtotime($d['last_seen_at'])) . ' – skontroluj napájanie a WiFi', $d['last_seen_at'], $now, $now]);
        } elseif ((!$off || !$enabled) && $openId) {
            $pdo->prepare("UPDATE `$al` SET resolved_at = ? WHERE id = ?")->execute([$now, $openId]);
        }
    }
}

/** Aktívne (zobrazené) hlásenia používateľa. */
function alerts_active(int $uid, ?array $deviceIds = null): array
{
    $al = t('alerts');
    $sql = "SELECT a.*, d.name device_name, d.placement, d.color FROM `$al` a JOIN " . t('devices') . " d ON d.id = a.device_id
            WHERE a.user_id = ? AND a.raised_at IS NOT NULL AND a.resolved_at IS NULL";
    $params = [$uid];
    if ($deviceIds !== null) {
        if (!$deviceIds) {
            return [];
        }
        $sql .= ' AND a.device_id IN (' . implode(',', array_fill(0, count($deviceIds), '?')) . ')';
        $params = array_merge($params, array_map('intval', $deviceIds));
    }
    $st = db()->prepare($sql . ' ORDER BY a.raised_at DESC');
    $st->execute($params);
    $rows = $st->fetchAll();
    usort($rows, fn($a, $b) => (ALERT_LEVELS[$b['level']] ?? 0) <=> (ALERT_LEVELS[$a['level']] ?? 0));
    return $rows;
}

function alerts_history(int $uid, int $days = 30, int $limit = 200): array
{
    $al = t('alerts');
    $st = db()->prepare("SELECT a.*, d.name device_name, d.placement, d.color FROM `$al` a JOIN " . t('devices') . " d ON d.id = a.device_id
        WHERE a.user_id = ? AND a.raised_at IS NOT NULL AND a.raised_at >= ? ORDER BY a.raised_at DESC LIMIT " . (int)$limit);
    $st->execute([$uid, date('Y-m-d H:i:s', time() - $days * 86400)]);
    return $st->fetchAll();
}

function alerts_count(int $uid): int
{
    static $cache = [];
    if (!isset($cache[$uid])) {
        try {
            $st = db()->prepare('SELECT COUNT(*) FROM ' . t('alerts') . ' WHERE user_id = ? AND raised_at IS NOT NULL AND resolved_at IS NULL');
            $st->execute([$uid]);
            $cache[$uid] = (int)$st->fetchColumn();
        } catch (PDOException $e) {
            $cache[$uid] = 0;
        }
    }
    return $cache[$uid];
}

/** Verejná podoba hlásenia pre API / widgety. */
function alert_public(array $a): array
{
    $p = placement($a['placement'] ?? null);
    return [
        'id' => (int)$a['id'], 'device_id' => (int)$a['device_id'], 'device' => $a['device_name'], 'emoji' => $p['emoji'],
        'code' => $a['code'], 'level' => $a['level'], 'title' => $a['title'], 'message' => $a['message'],
        'since' => $a['raised_at'], 'since_h' => time_ago($a['started_at']),
    ];
}

function alert_icon(string $code): string
{
    return [
        'frost' => 'bi-snow', 'ice' => 'bi-snow2', 'heat' => 'bi-thermometer-sun', 'temp_high' => 'bi-thermometer-high',
        'temp_low' => 'bi-thermometer-low', 'mold' => 'bi-droplet-fill', 'hum_high' => 'bi-droplet-fill', 'hum_low' => 'bi-droplet',
        'condensation' => 'bi-cloud-drizzle', 'rapid' => 'bi-lightning-charge', 'offline' => 'bi-wifi-off',
    ][$code] ?? 'bi-exclamation-triangle';
}
