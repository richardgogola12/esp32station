<?php
declare(strict_types=1);

/**
 * Umiestnenia zariadení (20 profilov).
 *
 * Podľa umiestnenia sa v celom systéme mení:
 *  - čo je „v norme“ (rozsah teploty a vlhkosti) a ako sa hodnotí komfort,
 *  - aké tipy a odporúčania sa zobrazia (vetranie, pleseň, mráz, slnko…),
 *  - aké hlásenia sa vytvárajú a po akom čase,
 *  - či je zariadenie „Vnútri“ alebo „Vonku“ (súhrn, poradie, porovnanie vnútri/vonku),
 *  - odporúčaný interval merania a rady k umiestneniu senzora.
 *
 * Kľúče:
 *  group   indoor | semi | outdoor
 *  kind    living | sleep | kids | kitchen | bath | work | cellar | attic | unheated | pantry | tech | fridge
 *          | greenhouse | conservatory | weather
 *  t, h    rozsah „v norme“ [min, max] (null = bez limitu)
 *  sun     senzor môže byť na priamom slnku (hodnoty skreslené)
 *  covered je pod strechou / chránený pred dažďom
 *  frost   hlásiť mráz (teplota pri/pod nulou je problém)
 *  mold    hlásiť riziko plesne (dlhodobo vysoká vlhkosť)
 *  feels   zobrazovať pocitovú teplotu
 *  persist koľko minút musí stav trvať, kým vznikne hlásenie
 *  interval odporúčaný interval merania (s)
 */

const PLACEMENT_DEFAULT = 'obyvacka';

function placements(): array
{
    static $p = null;
    if ($p !== null) {
        return $p;
    }
    $p = [
        // ---------------------------------------------------------------- Vnútri – obytné
        'obyvacka' => ['name' => 'Obývačka / obytná izba', 'emoji' => '🛋️', 'icon' => 'bi-house-heart', 'group' => 'indoor', 'kind' => 'living',
            't' => [20, 24], 'h' => [40, 60], 'feels' => true, 'mold' => true, 'persist' => 20, 'interval' => 300,
            'note' => 'Senzor daj do výšky 1–1,5 m, mimo radiátora, okna a priameho slnka.'],
        'spalna' => ['name' => 'Spálňa', 'emoji' => '🛏️', 'icon' => 'bi-moon-stars', 'group' => 'indoor', 'kind' => 'sleep',
            't' => [17, 21], 'h' => [40, 60], 'feels' => true, 'mold' => true, 'persist' => 30, 'interval' => 300,
            'note' => 'Na spánok je ideálne 17–20 °C. Senzor nedávaj tesne k posteli ani na vonkajšiu stenu.'],
        'detska' => ['name' => 'Detská izba', 'emoji' => '🧸', 'icon' => 'bi-balloon-heart', 'group' => 'indoor', 'kind' => 'kids',
            't' => [19, 22], 'h' => [40, 60], 'feels' => true, 'mold' => true, 'persist' => 15, 'interval' => 300,
            'note' => 'Pre deti sú limity prísnejšie – hlásenia prídu skôr.'],
        'kuchyna' => ['name' => 'Kuchyňa', 'emoji' => '🍳', 'icon' => 'bi-cup-hot', 'group' => 'indoor', 'kind' => 'kitchen',
            't' => [19, 25], 'h' => [35, 65], 'feels' => true, 'mold' => true, 'persist' => 45, 'interval' => 300,
            'note' => 'Pri varení sú krátke výkyvy normálne – hlásenie príde až keď stav trvá dlhšie. Nedávaj senzor nad sporák.'],
        'kupelna' => ['name' => 'Kúpeľňa', 'emoji' => '🛁', 'icon' => 'bi-droplet-half', 'group' => 'indoor', 'kind' => 'bath',
            't' => [21, 26], 'h' => [40, 70], 'feels' => true, 'mold' => true, 'persist' => 60, 'interval' => 300,
            'note' => 'Po sprche je vysoká vlhkosť normálna. Hlásenie príde, ak vlhkosť neklesne do hodiny – riziko plesne.'],
        'pracovna' => ['name' => 'Pracovňa / kancelária', 'emoji' => '💻', 'icon' => 'bi-laptop', 'group' => 'indoor', 'kind' => 'work',
            't' => [20, 24], 'h' => [40, 60], 'feels' => true, 'mold' => true, 'persist' => 20, 'interval' => 300,
            'note' => 'Pri práci pomáha pravidelné vetranie. Senzor nedávaj k počítaču (hreje).'],

        // ---------------------------------------------------------------- Vnútri – technické
        'pivnica' => ['name' => 'Pivnica', 'emoji' => '🍷', 'icon' => 'bi-box-seam', 'group' => 'indoor', 'kind' => 'cellar',
            't' => [5, 15], 'h' => [50, 75], 'frost' => true, 'mold' => true, 'persist' => 60, 'interval' => 900,
            'note' => 'Sleduje riziko plesne a mrazu. Vetraj, len keď je vonku sušší vzduch – systém ti to povie.'],
        'povala' => ['name' => 'Povala / podkrovie', 'emoji' => '🏚️', 'icon' => 'bi-house-up', 'group' => 'indoor', 'kind' => 'attic',
            't' => [-10, 40], 'h' => [30, 80], 'frost' => true, 'mold' => true, 'persist' => 60, 'interval' => 900,
            'note' => 'V lete sa povala prehrieva, v zime hrozí zamrznutie rozvodov vody.'],
        'garaz' => ['name' => 'Garáž / dielňa (nevykurovaná)', 'emoji' => '🚗', 'icon' => 'bi-tools', 'group' => 'indoor', 'kind' => 'unheated',
            't' => [2, 30], 'h' => [30, 75], 'frost' => true, 'mold' => true, 'persist' => 30, 'interval' => 600,
            'note' => 'Upozorní na mráz (voda, batérie, farby) a vysokú vlhkosť (hrdzavenie náradia).'],
        'spajza' => ['name' => 'Špajza / sklad potravín', 'emoji' => '🥫', 'icon' => 'bi-basket', 'group' => 'indoor', 'kind' => 'pantry',
            't' => [5, 18], 'h' => [50, 70], 'frost' => true, 'mold' => true, 'persist' => 60, 'interval' => 900,
            'note' => 'Na skladovanie zeleniny a ovocia je ideálne chladno a mierne vlhko.'],
        'technicka' => ['name' => 'Technická miestnosť / kotolňa / serverovňa', 'emoji' => '🖥️', 'icon' => 'bi-hdd-rack', 'group' => 'indoor', 'kind' => 'tech',
            't' => [10, 28], 'h' => [20, 60], 'frost' => true, 'persist' => 10, 'interval' => 120,
            'note' => 'Prehriatie techniky hlási rýchlo (po 10 min). Interval merania je kratší.'],
        'chladnicka' => ['name' => 'Chladnička / chladiaci box', 'emoji' => '🧊', 'icon' => 'bi-snow', 'group' => 'indoor', 'kind' => 'fridge',
            't' => [1, 6], 'h' => [null, null], 'persist' => 20, 'interval' => 300,
            'note' => 'DHT11 meria od 0 °C – do mrazničky použi senzor DS18B20. Vlhkosť sa tu nevyhodnocuje.'],

        // ---------------------------------------------------------------- Polootvorené
        'sklenik' => ['name' => 'Skleník / fóliovník', 'emoji' => '🌱', 'icon' => 'bi-flower1', 'group' => 'semi', 'kind' => 'greenhouse',
            't' => [10, 32], 'h' => [50, 85], 'sun' => true, 'frost' => true, 'persist' => 15, 'interval' => 300,
            'note' => 'Upozorní na mráz (zakry rastliny) a prehriatie (otvor vetračky). Senzor daj do tieňa medzi rastliny.'],
        'zimna_zahrada' => ['name' => 'Zimná záhrada / presklená veranda', 'emoji' => '🪴', 'icon' => 'bi-tree', 'group' => 'semi', 'kind' => 'conservatory',
            't' => [10, 27], 'h' => [40, 70], 'sun' => true, 'frost' => true, 'mold' => true, 'feels' => true, 'persist' => 20, 'interval' => 300,
            'note' => 'Cez deň sa presklený priestor rýchlo prehrieva slnkom – hodnoty kolíšu viac ako v izbe.'],
        'terasa_kryta' => ['name' => 'Terasa / balkón – krytý, v tieni', 'emoji' => '⛱️', 'icon' => 'bi-umbrella', 'group' => 'outdoor', 'kind' => 'weather',
            'covered' => true, 'feels' => true, 'persist' => 15, 'interval' => 300,
            'note' => 'Dobré miesto pre vonkajší senzor. Pozor na teplo od steny domu – drž ho aspoň 10 cm od steny.'],
        'terasa_slnko' => ['name' => 'Terasa / balkón – otvorený, na slnku', 'emoji' => '☀️', 'icon' => 'bi-sun', 'group' => 'outdoor', 'kind' => 'weather',
            'sun' => true, 'feels' => true, 'persist' => 15, 'interval' => 300,
            'note' => 'Na slnku ukazuje senzor aj o 5–10 °C viac. Odporúčame radiačný štít alebo presun do tieňa.'],

        // ---------------------------------------------------------------- Vonku
        'vonku_tien' => ['name' => 'Vonku – v tieni (severná strana)', 'emoji' => '🌳', 'icon' => 'bi-cloud-sun', 'group' => 'outdoor', 'kind' => 'weather',
            'feels' => true, 'persist' => 15, 'interval' => 300,
            'note' => 'Najlepšie miesto pre vonkajšiu teplotu bez meteo krytu. Chráň senzor pred dažďom.'],
        'vonku_slnko' => ['name' => 'Vonku – na priamom slnku', 'emoji' => '🌞', 'icon' => 'bi-brightness-high', 'group' => 'outdoor', 'kind' => 'weather',
            'sun' => true, 'feels' => true, 'persist' => 15, 'interval' => 300,
            'note' => 'Cez deň budú hodnoty výrazne vyššie ako skutočná teplota vzduchu. Na meranie počasia daj senzor do tieňa.'],
        'strecha' => ['name' => 'Strecha – otvorený priestor', 'emoji' => '🏠', 'icon' => 'bi-wind', 'group' => 'outdoor', 'kind' => 'weather',
            'sun' => true, 'feels' => true, 'persist' => 15, 'interval' => 300,
            'note' => 'Vietor a slnko. Bez radiačného štítu je cez deň teplota nadhodnotená. Dobré miesto pre zrážkomer.'],
        'meteo_stit' => ['name' => 'Záhrada / otvorený priestor – meteo štít', 'emoji' => '🌦️', 'icon' => 'bi-cloud-rain', 'group' => 'outdoor', 'kind' => 'weather',
            'feels' => true, 'persist' => 15, 'interval' => 300, 'reference' => true,
            'note' => 'Najpresnejšie meranie počasia (2 m nad trávou, v radiačnom štíte). Používa sa ako hlavná vonkajšia teplota.'],
    ];
    foreach ($p as $k => &$v) {
        $v += ['key' => $k, 't' => [null, null], 'h' => [null, null], 'sun' => false, 'covered' => false, 'frost' => false,
            'mold' => false, 'feels' => false, 'reference' => false];
    }
    unset($v);
    return $p;
}

function placement(?string $key): array
{
    $all = placements();
    return $all[$key ?? ''] ?? $all[PLACEMENT_DEFAULT];
}

function placement_groups(): array
{
    return ['indoor' => 'Vnútri', 'semi' => 'Polootvorené', 'outdoor' => 'Vonku'];
}

/** Profil zariadenia spojený s vlastnými limitmi zariadenia (ak sú nastavené). */
function device_profile(array $d): array
{
    $p = placement($d['placement'] ?? null);
    foreach (['t_min' => ['t', 0], 't_max' => ['t', 1], 'h_min' => ['h', 0], 'h_max' => ['h', 1]] as $col => [$k, $i]) {
        if (isset($d[$col]) && $d[$col] !== null && $d[$col] !== '') {
            $p[$k][$i] = (float)$d[$col];
        }
    }
    $p['alerts'] = !isset($d['alerts_enabled']) || (int)$d['alerts_enabled'] === 1;
    return $p;
}

function is_outdoor(array $p): bool
{
    return $p['group'] === 'outdoor';
}

/** Ľudské bývanie – tu má zmysel „komfort“. */
function is_living(array $p): bool
{
    return in_array($p['kind'], ['living', 'sleep', 'kids', 'kitchen', 'bath', 'work', 'conservatory'], true);
}

/** Popis počasia pre vonkajšie umiestnenie. */
function weather_label(float $t, float $h): string
{
    $dew = dew_point($t, $h);
    if ($t <= -10) return 'Silný mráz';
    if ($t <= 0) return 'Mráz';
    if ($t <= 3 && $h >= 85) return 'Riziko námrazy';
    if ($dew !== null && $t - $dew <= 1.5 && $h >= 93) return 'Hmla / rosa';
    if ($t >= 32) return 'Horúco';
    if ($t >= 25) return 'Teplo';
    if ($t >= 15) return 'Príjemne';
    if ($t >= 5) return 'Chladno';
    return 'Zima';
}

/**
 * Hodnotenie stavu podľa profilu.
 * Vracia ['label' => …, 'state' => ok|warn|bad]
 */
function profile_comfort(array $p, float $t, float $h): array
{
    if (is_outdoor($p)) {
        $l = weather_label($t, $h);
        $state = in_array($l, ['Silný mráz', 'Riziko námrazy', 'Horúco'], true) ? 'warn' : 'ok';
        return ['label' => $l, 'state' => $state];
    }
    [$tmin, $tmax] = $p['t'];
    [$hmin, $hmax] = $p['h'];
    $okWord = match ($p['kind']) {
        'greenhouse' => 'Ideálne pre rastliny',
        'living', 'sleep', 'kids', 'kitchen', 'bath', 'work', 'conservatory' => 'Príjemne',
        default => 'V norme',
    };
    if ($p['frost'] && $t <= 2) return ['label' => $t <= 0 ? 'Mráz' : 'Hrozí mráz', 'state' => 'bad'];
    if ($tmin !== null && $t < $tmin) return ['label' => is_living($p) ? 'Chladno' : 'Príliš chladno', 'state' => $t < $tmin - 3 ? 'bad' : 'warn'];
    if ($tmax !== null && $t > $tmax) return ['label' => is_living($p) ? 'Teplo' : 'Príliš teplo', 'state' => $t > $tmax + 3 ? 'bad' : 'warn'];
    if ($hmax !== null && $h > $hmax) return ['label' => $p['mold'] ? 'Vlhko – pleseň' : 'Vlhko', 'state' => $h > $hmax + 10 ? 'bad' : 'warn'];
    if ($hmin !== null && $h < $hmin) return ['label' => 'Suchý vzduch', 'state' => 'warn'];
    return ['label' => $okWord, 'state' => 'ok'];
}

/**
 * Tip / odporúčanie podľa profilu a (ak je k dispozícii) vonkajšieho vzduchu.
 * $out = ['t' => …, 'abs' => …] referenčné vonkajšie meranie, alebo null.
 */
function profile_tip(array $p, float $t, float $h, ?array $out = null, bool $daytime = true, ?float $trend = null): array
{
    $dew = dew_point($t, $h);
    $abs = abs_humidity($t, $h);

    if (is_outdoor($p)) {
        if ($p['sun'] && $daytime && $trend !== null && $trend >= 2) {
            return ['icon' => '☀️', 'text' => 'Senzor zrejme hreje slnko – skutočná teplota vzduchu je nižšia'];
        }
        if ($t <= 0) return ['icon' => '🧊', 'text' => 'Mráz – pozor na poľadovicu, chráň rastliny a vodu'];
        if ($t <= 3 && $h >= 85) return ['icon' => '❄️', 'text' => 'Hrozí námraza a šmykľavé cesty'];
        if ($h >= 95) return ['icon' => '🌧️', 'text' => 'Veľmi vlhko – pravdepodobne prší alebo je hmla'];
        if ($t >= 30) return ['icon' => '🥵', 'text' => 'Horúco – pi vodu, polievaj až večer'];
        if ($t >= 15 && $t <= 25 && $h < 80) return ['icon' => '🌤️', 'text' => 'Príjemne vonku'];
        if ($t < 5) return ['icon' => '🧥', 'text' => 'Chladno – obleč sa teplo'];
        return ['icon' => '🌡️', 'text' => 'Bežné vonkajšie podmienky'];
    }

    // Vnútri / polootvorené
    [$tmin, $tmax] = $p['t'];
    [$hmin, $hmax] = $p['h'];
    $outDrier = $out !== null && $out['abs'] !== null && $out['abs'] < $abs - 1;
    $outWetter = $out !== null && $out['abs'] !== null && $out['abs'] > $abs + 0.5;
    $outCooler = $out !== null && $out['t'] !== null && $out['t'] < $t - 2;

    if ($p['frost'] && $t <= 2) {
        return ['icon' => '🧊', 'text' => $p['kind'] === 'greenhouse' ? 'Hrozí mráz – zakry rastliny alebo prikúr' : 'Hrozí zamrznutie – chráň vodu a citlivé veci'];
    }
    if ($p['kind'] === 'greenhouse' && $tmax !== null && $t > $tmax) {
        return ['icon' => '🪟', 'text' => 'Prehriatie – otvor vetračky alebo zatieň'];
    }
    if ($hmax !== null && $h > $hmax) {
        if ($outDrier) return ['icon' => '🪟', 'text' => 'Vyvetraj – vonku je sušší vzduch (' . fmt_num($out['abs']) . ' vs ' . fmt_num($abs) . ' g/m³)'];
        if ($outWetter) return ['icon' => '🚫', 'text' => 'Nevetraj – vonku je vlhkejšie. Pomôže odvlhčovač alebo kúrenie'];
        return ['icon' => '🪟', 'text' => $p['mold'] ? 'Vysoká vlhkosť – riziko plesne, vyvetraj' : 'Vysoká vlhkosť – vyvetraj'];
    }
    if ($dew !== null && $t - $dew < 3 && in_array($p['kind'], ['living', 'sleep', 'kids', 'bath', 'work', 'cellar', 'pantry', 'conservatory'], true)) {
        return ['icon' => '💧', 'text' => 'Riziko kondenzácie na studených stenách a oknách'];
    }
    if ($tmax !== null && $t > $tmax) {
        if ($outCooler) return ['icon' => '🪟', 'text' => 'Teplo – vonku je o ' . fmt_num($t - $out['t'], 0) . ' °C chladnejšie, vyvetraj'];
        return ['icon' => '🌡️', 'text' => $p['kind'] === 'tech' ? 'Prehrieva sa – skontroluj vetranie/klímu' : 'Teplo – zatieň a vetraj, keď sa ochladí'];
    }
    if ($tmin !== null && $t < $tmin) {
        return ['icon' => '🧣', 'text' => is_living($p) ? 'Chladno – prikúr' : 'Príliš chladno pre toto miesto'];
    }
    if ($hmin !== null && $h < $hmin) {
        return ['icon' => '🏜️', 'text' => 'Suchý vzduch – zvlhči miestnosť alebo daj vodu na radiátor'];
    }
    if ($p['kind'] === 'sleep' && $t <= 20 && $t >= 17) return ['icon' => '😴', 'text' => 'Ideálne na spánok'];
    if ($p['kind'] === 'greenhouse') return ['icon' => '🌱', 'text' => 'Ideálne podmienky pre rastliny'];
    return ['icon' => '👌', 'text' => is_living($p) ? 'Ideálne podmienky' : 'V norme'];
}

/** Vyberie hlavné vonkajšie meranie (meteo štít > tieň > krytá terasa > ostatné, slnečné až nakoniec). */
function pick_outdoor(array $summaries): ?array
{
    $best = null;
    $bestScore = -1;
    foreach ($summaries as $s) {
        $p = $s['placement'];
        if (!is_outdoor($p) || $s['temperature'] === null || !$s['online']) {
            continue;
        }
        $score = $p['reference'] ? 4 : ($p['key'] === 'vonku_tien' ? 3 : ($p['covered'] ? 2 : ($p['sun'] ? 0 : 1)));
        if ($score > $bestScore) {
            $best = $s;
            $bestScore = $score;
        }
    }
    return $best;
}

/** Je deň? (hrubý odhad pre stredné Slovensko podľa mesiaca) */
function is_daytime(?int $ts = null): bool
{
    $ts ??= time();
    $m = (int)date('n', $ts);
    $h = (int)date('G', $ts);
    $rise = [1 => 8, 2 => 7, 3 => 6, 4 => 6, 5 => 5, 6 => 5, 7 => 5, 8 => 6, 9 => 7, 10 => 7, 11 => 7, 12 => 8][$m];
    $set = [1 => 16, 2 => 17, 3 => 18, 4 => 19, 5 => 20, 6 => 21, 7 => 20, 8 => 20, 9 => 19, 10 => 17, 11 => 16, 12 => 16][$m];
    return $h >= $rise && $h < $set;
}

/** Poradca vetrania: porovná vnútorné obytné priestory s vonkajškom. */
function ventilation_advice(array $summaries): ?array
{
    $out = pick_outdoor($summaries);
    if (!$out || $out['humidity'] === null) {
        return null;
    }
    $in = array_values(array_filter($summaries, function ($s) {
        $p = $s['placement'];
        return $s['temperature'] !== null && $s['online'] && in_array($p['group'], ['indoor', 'semi'], true) && $p['kind'] !== 'fridge';
    }));
    if (!$in) {
        return null;
    }
    $oAbs = abs_humidity((float)$out['temperature'], (float)$out['humidity']);
    $rooms = [];
    foreach ($in as $s) {
        $p = $s['placement'];
        $iAbs = abs_humidity((float)$s['temperature'], (float)$s['humidity']);
        $tooHumid = $p['h'][1] !== null && $s['humidity'] > $p['h'][1];
        $tooWarm = $p['t'][1] !== null && $s['temperature'] > $p['t'][1];
        $verdict = 'neutral';
        if ($tooHumid && $oAbs < $iAbs - 1) $verdict = 'yes';
        elseif ($tooHumid && $oAbs >= $iAbs) $verdict = 'no';
        elseif ($tooWarm && $out['temperature'] < $s['temperature'] - 2) $verdict = 'yes';
        $rooms[] = ['id' => $s['id'], 'name' => $s['name'], 'emoji' => $p['emoji'], 'verdict' => $verdict, 'abs' => $iAbs,
            'temperature' => $s['temperature'], 'humidity' => $s['humidity']];
    }
    $yes = array_values(array_filter($rooms, fn($r) => $r['verdict'] === 'yes'));
    $no = array_values(array_filter($rooms, fn($r) => $r['verdict'] === 'no'));
    if ($yes) {
        $text = 'Teraz sa oplatí vyvetrať: ' . implode(', ', array_column($yes, 'name')) . '.';
        $state = 'yes';
    } elseif ($no) {
        $text = 'Nevetraj – vonku je vlhkejší vzduch než v miestnosti ' . implode(', ', array_column($no, 'name')) . '.';
        $state = 'no';
    } else {
        $text = $out['temperature'] < 0 ? 'Vetraj len krátko a nárazovo – vonku mrzne.' : 'Všade je v norme – vetraj podľa potreby.';
        $state = 'neutral';
    }
    return [
        'state' => $state, 'text' => $text,
        'outdoor' => ['id' => $out['id'], 'name' => $out['name'], 'temperature' => $out['temperature'], 'humidity' => $out['humidity'], 'abs' => $oAbs],
        'rooms' => $rooms,
    ];
}

/** Krátky text normy, napr. „20–24 °C · 40–60 %“. */
function range_text(array $p): string
{
    if (is_outdoor($p)) {
        return 'počasie';
    }
    $r = function (array $x, string $u) {
        [$a, $b] = $x;
        if ($a === null && $b === null) return null;
        $f = fn($v) => rtrim(rtrim(number_format((float)$v, 1, ',', ''), '0'), ',');
        if ($a === null) return 'do ' . $f($b) . $u;
        if ($b === null) return 'od ' . $f($a) . $u;
        return $f($a) . '–' . $f($b) . $u;
    };
    return implode(' · ', array_filter([$r($p['t'], ' °C'), $r($p['h'], ' %')]));
}
