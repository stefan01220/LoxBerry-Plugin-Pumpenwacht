<?php
/**
 * Pumpenwaechter - der Reiter "Uebersicht"
 *
 * Je Pumpe eine Karte: der Zustand auf der Leistungsskala, die Laeufe der
 * letzten 48 Stunden und die Laufzeit der letzten 14 Tage. Hier wird nur
 * GELESEN und angezeigt; Zustand, Befund und Schwellen kommen aus pw_lib.php
 * und pw_regel.php und werden hier nicht noch einmal entschieden.
 *
 * Kompatibel mit PHP 7.4 und PHP 8.x.
 */

/** Dezimalzahl in der Sprache der Oberflaeche, ohne Nachkomma-Null. */
function pw_u_zahl($z, $stellen = 1)
{
    $de = pw_sprache() !== 'en';
    $s = number_format((float) $z, $stellen, $de ? ',' : '.', $de ? '.' : ',');
    return $stellen > 0 ? preg_replace('/[.,]0+$/', '', $s) : $s;
}

/** Eine Dauer in Worten: 42 s, 13 min, 3 h 22 min, 2 Tage 4 h. */
function pw_u_dauer($s)
{
    $s = (int) max(0, round((float) $s));
    if ($s < 60) { return $s . ' s'; }
    if ($s < 3600) { return intdiv($s, 60) . ' min'; }
    if ($s < 86400) {
        $m = intdiv($s % 3600, 60);
        return intdiv($s, 3600) . ' h' . ($m > 0 ? ' ' . $m . ' min' : '');
    }
    $t = intdiv($s, 86400);
    $h = intdiv($s % 86400, 3600);
    return sprintf(pw_t($t === 1 ? 'UEBERSICHT.EIN_TAG' : 'UEBERSICHT.TAGE'), $t) . ($h > 0 ? ' ' . $h . ' h' : '');
}

/** "22.12." bzw. "22 Dec" - ohne Jahr, die Karte zeigt hoechstens zwei Wochen. */
function pw_u_tag($ts) { return pw_sprache() === 'en' ? date('j M', (int) $ts) : date('j.n.', (int) $ts); }

/** Ein Wort mit Zahl: "1 Start", "8 Starts". */
function pw_u_starts($n) { return sprintf(pw_t((int) $n === 1 ? 'UEBERSICHT.EIN_START' : 'UEBERSICHT.STARTS'), (int) $n); }

/**
 * Die Leistungsskala: die Schwellen dieser Pumpe als Zonen.
 *
 * Jede Zone bekommt einen festen Anteil der Breite, innerhalb einer Zone
 * laeuft die Skala gleichmaessig. Massstaeblich gezeichnet waeren "steht" und
 * "Trockenlauf" bei einer Ueberlast-Grenze von 1092 W nur wenige Pixel breit.
 *
 * Eine Schwelle auf 0 ist aus und bekommt keine Zone. Liegt die
 * Ueberlast-Grenze nicht ueber der vorigen Schwelle, beginnt die Ueberlast im
 * Rechenkern gleich dort - dann gibt es keinen Bereich "Betrieb".
 *
 * Rueckgabe: Liste von array(art, von, bis, links, breite) in Prozent.
 */
function pw_u_zonen($cfg, $hoechste)
{
    $an = max(0.5, pw_zahl(isset($cfg['an_w']) ? $cfg['an_w'] : 20, 20.0));
    $tr = pw_zahl(isset($cfg['trocken_w']) ? $cfg['trocken_w'] : 0, 0.0);
    $ue = pw_zahl(isset($cfg['ueberlast_w']) ? $cfg['ueberlast_w'] : 0, 0.0);
    $z = array(array('steht', 0.0, $an, 16));
    $ab = $an;
    if ($tr > $an) { $z[] = array('trocken', $an, $tr, 21); $ab = $tr; }
    if ($ue > $ab) {
        $z[] = array('betrieb', $ab, $ue, 41);
        $z[] = array('ueber', $ue, max($ue * 1.3, $hoechste * 1.05), 22);
    } elseif ($ue > 0) {
        $z[] = array('ueber', $ab, max($ab * 2.0, $hoechste * 1.05), 63);
    } else {
        $z[] = array('betrieb', $ab, max($ab * 2.0, $hoechste * 1.25), 63);
    }
    $summe = array_sum(array_column($z, 3));
    $aus = array();
    $links = 0.0;
    foreach ($z as $x) {
        $b = 100.0 * $x[3] / $summe;
        $aus[] = array('art' => $x[0], 'von' => $x[1], 'bis' => $x[2], 'links' => $links, 'breite' => $b);
        $links += $b;
    }
    return $aus;
}

/** Wo liegt $w auf der Skala? Rueckgabe: array(Prozent, Zonenart). */
function pw_u_stelle($zonen, $w)
{
    foreach ($zonen as $i => $z) {
        /* An der Grenze entscheidet der Rechenkern: ab an_w laeuft die Pumpe,
         * unter trocken_w ist es Trockenlauf, UEBER ueberlast_w Ueberlast. */
        $drin = $z['art'] === 'betrieb' && isset($zonen[$i + 1]) ? $w <= $z['bis'] : $w < $z['bis'];
        if ($drin || !isset($zonen[$i + 1])) {
            $a = $z['bis'] > $z['von'] ? ($w - $z['von']) / ($z['bis'] - $z['von']) : 0.0;
            return array($z['links'] + $z['breite'] * min(1.0, max(0.0, $a)), $z['art']);
        }
    }
    return array(0.0, 'steht');
}

/**
 * Die Laeufe der letzten 48 Stunden als Balken in Prozent der Breite.
 *
 * 'starts' reicht 48 Stunden zurueck, kennt aber keine Dauer. Die Dauer steht
 * seit 1.0.27 in 'laeufe', dort sind es hoechstens 20. Ein Start, dessen Dauer
 * nicht bekannt ist, wird deshalb als Strich gezeichnet und nicht geschaetzt.
 */
function pw_u_laeufe($stand, $laeuft, $jetzt, $fenster = 172800)
{
    $aus = array();
    $ab = $jetzt - $fenster;
    $erste = INF;
    foreach (isset($stand['laeufe']) && is_array($stand['laeufe']) ? $stand['laeufe'] : array() as $l) {
        if (!is_array($l) || !isset($l['ende'], $l['s']) || !is_scalar($l['ende']) || !is_scalar($l['s'])) { continue; }
        $e = pw_zahl($l['ende'], 0.0);
        $s = pw_zahl($l['s'], 0.0);
        if ($e <= $ab || $e > $jetzt + 5 || $s <= 0) { continue; }
        $erste = min($erste, $e - $s);
        $v = max($ab, $e - $s);
        $aus[] = array('von' => $v, 'links' => 100 * ($v - $ab) / $fenster, 'breite' => 100 * ($e - $v) / $fenster, 'art' => 'lauf',
                       'text' => sprintf(pw_t('UEBERSICHT.LAUF_TEXT'), date('H:i', (int) ($e - $s)), pw_u_dauer($s)));
    }
    if ($laeuft === 1) {
        $s = max(1.0, pw_zahl(isset($stand['lauf_s']) ? $stand['lauf_s'] : 0, 0.0));
        $erste = min($erste, $jetzt - $s);
        $v = max($ab, $jetzt - $s);
        $aus[] = array('von' => $v, 'links' => 100 * ($v - $ab) / $fenster, 'breite' => 100 * ($jetzt - $v) / $fenster, 'art' => 'jetzt',
                       'text' => sprintf(pw_t('UEBERSICHT.LAEUFT_SEIT'), pw_u_dauer($s)));
    }
    $n = 0;
    foreach (isset($stand['starts']) && is_array($stand['starts']) ? $stand['starts'] : array() as $t) {
        $t = is_scalar($t) ? pw_zahl($t, 0.0) : 0.0;
        if ($t <= $ab || $t > $jetzt) { continue; }
        $n++;
        if ($t >= $erste - 90) { continue; }
        $aus[] = array('von' => $t, 'links' => 100 * ($t - $ab) / $fenster, 'breite' => 0, 'art' => 'start',
                       'text' => sprintf(pw_t('UEBERSICHT.START_TEXT'), date('H:i', (int) $t)));
    }
    return array($aus, $n);
}

/** Die letzten 14 Kalendertage samt heute; ein Tag ohne Eintrag bleibt null. */
function pw_u_tage($id, $stand, $jetzt)
{
    $je = array();
    foreach (pw_tage(60, $id) as $t) {
        if (is_array($t) && isset($t['tag'], $t['lauf_s'], $t['starts'])) { $je[(string) $t['tag']] = $t; }
    }
    $heute = date('Y-m-d', (int) $jetzt);
    $je[$heute] = array('tag' => $heute,
        'lauf_s' => isset($stand['tag']) && $stand['tag'] === $heute ? pw_zahl(isset($stand['lauf_s_tag']) ? $stand['lauf_s_tag'] : 0, 0.0) : 0,
        'starts' => isset($stand['tag']) && $stand['tag'] === $heute ? (int) pw_zahl(isset($stand['starts_tag']) ? $stand['starts_tag'] : 0, 0.0) : 0,
        'laengster' => isset($stand['tag']) && $stand['tag'] === $heute ? pw_zahl(isset($stand['laengster_tag']) ? $stand['laengster_tag'] : 0, 0.0) : 0);
    $aus = array();
    for ($i = 13; $i >= 0; $i--) {
        /* Mittag, nicht Mitternacht: an den Tagen der Zeitumstellung fiele
         * sonst einer aus oder erschiene doppelt. */
        $ts = strtotime($heute . ' 12:00:00 -' . $i . ' days');
        $k = date('Y-m-d', $ts);
        $aus[] = array('ts' => $ts, 'heute' => $i === 0, 'wert' => isset($je[$k]) ? $je[$k] : null);
    }
    return $aus;
}

/** Was der Befund bedeutet, mit der Zahl und der Schwelle, an der er haengt. HTML. */
function pw_u_befund_text($befund, $f, $cfg, $stand)
{
    $b = max(0.0, (float) $f['beiwert']);
    $c = function ($k) use ($cfg) { return pw_zahl(isset($cfg[$k]) ? $cfg[$k] : 0, 0.0); };
    switch ($befund) {
        case 1: return pw_e(sprintf(pw_t('UEBERSICHT.B_SCHALTSPIEL'), (int) $b, (int) $c('starts_h')));
        case 2: return pw_e(sprintf(pw_t('UEBERSICHT.B_DAUERLAUF'), pw_u_dauer($b), pw_u_dauer($c('dauerlauf_s'))));
        case 3: return pw_e(sprintf(pw_t('UEBERSICHT.B_TROCKENLAUF'), pw_u_zahl($b), pw_u_zahl($c('trocken_w'))));
        case 4: return pw_e(sprintf(pw_t('UEBERSICHT.B_UEBERLAST'), pw_u_zahl($b), pw_u_zahl($c('ueberlast_w'))));
        case 6: return pw_e(sprintf(pw_t('UEBERSICHT.B_KEIN_ANLAUF'), pw_u_dauer($b)));
        case 7: return pw_e(sprintf(pw_t('UEBERSICHT.B_RUHT'), pw_u_dauer($b), pw_u_dauer($c('ruht_s'))));
    }
    /* "keine Meldung": der Grund steht schon in pw_unbekannt_grund() - die
     * Texte tragen Auszeichnung und werden dort fertig geliefert. */
    list(, $t) = pw_unbekannt_grund($cfg, $stand);
    return $t;
}

/** Das Laufrad: die Marke auf der Skala. Es dreht sich, solange die Pumpe laeuft. */
function pw_u_rad()
{
    $s = '';
    for ($i = 0; $i < 6; $i++) { $s .= '<path d="M0-6C7-8 11-13 10.5-19" transform="rotate(' . (60 * $i) . ')"/>'; }
    return '<svg viewBox="-24 -24 48 48" aria-hidden="true"><circle class="pw-rad-rand" r="22"/><g>' . $s
         . '<circle class="pw-rad-nabe" r="5"/></g></svg>';
}

/** Der Zustand in einem Satz: "Laeuft seit 13 min". */
function pw_u_satz($f, $stand)
{
    if ($f['laeuft'] === 1) { return sprintf(pw_t('UEBERSICHT.LAEUFT_SEIT'), pw_u_dauer($f['lauf_s'])); }
    if ($f['laeuft'] === 0) {
        return $f['ruht_s'] >= 0 ? sprintf(pw_t('UEBERSICHT.STEHT_SEIT'), pw_u_dauer($f['ruht_s'])) : pw_t('UEBERSICHT.STEHT');
    }
    return pw_t(pw_zahl(isset($stand['quelle_ts']) ? $stand['quelle_ts'] : 0, 0.0) > 0 ? 'UEBERSICHT.UNBEKANNT' : 'UEBERSICHT.NIE');
}

/** Die Karte EINER Pumpe. */
function pw_u_karte($cfg, $fmt, $jetzt)
{
    $id = (string) $cfg['id'];
    $stand = pw_stand($id);
    $f = pw_felder($stand, $cfg, $jetzt);
    $q = 'pumpe=' . rawurlencode($id);
    $namen = pw_befund_schluessel();
    $u = pw_leistung_urteil(isset($stand['laeufe']) ? $stand['laeufe'] : array(), isset($cfg['ueberlast_w']) ? $cfg['ueberlast_w'] : 0);
    $zonen = pw_u_zonen($cfg, max((float) $f['watt'], $u['spitze']));
    list($stelle, $zone) = pw_u_stelle($zonen, max(0.0, (float) $f['watt']));
    list($laeufe, $n48) = pw_u_laeufe($stand, $f['laeuft'], $jetzt);
    $tage = pw_u_tage($id, $stand, $jetzt);
    $je_wert = pw_zahl(isset($stand['quelle_ts']) ? $stand['quelle_ts'] : 0, 0.0) > 0;
    /* Ohne einen einzigen Messwert ist nichts in Unordnung - es fehlt nur
     * noch die Einrichtung (dieselbe Unterscheidung wie pw_ist_alarm()). */
    $lage = $f['befund'] === 0 ? 'gut' : ($je_wert ? 'alarm' : 'neu');

    $satz = pw_u_satz($f, $stand);
    $zonen_namen = array('steht' => pw_t('UEBERSICHT.Z_STEHT'), 'trocken' => pw_t('UEBERSICHT.Z_TROCKEN'),
                         'betrieb' => pw_t('UEBERSICHT.Z_BETRIEB'), 'ueber' => pw_t('UEBERSICHT.Z_UEBER'));

    ob_start(); ?>
<section class="pw-karte pw-<?= $lage ?><?= $f['laeuft'] === 1 ? ' pw-laeuft' : '' ?>" data-pumpe="<?= pw_e($id) ?>">
<header>
  <div><h2><?= pw_e(pw_pumpe_name($cfg)) ?></h2><p><?= pw_e($satz) ?></p></div>
  <strong class="pw-watt"><?= $f['watt'] >= 0 ? pw_e(pw_u_zahl($f['watt'], $f['watt'] < 100 ? 1 : 0)) . ' W' : '&ndash;' ?></strong>
</header>
<?php if ($lage !== 'gut' || $f['sperre']) { ?>
<div class="pw-lage">
<?php if ($lage !== 'gut') { ?>
  <p><b><?= pw_e($lage === 'neu' ? pw_t('UEBERSICHT.EINRICHTEN') : pw_t($namen[$f['befund']])) ?></b> <span><?= pw_u_befund_text($f['befund'], $f, $cfg, $stand) ?></span></p>
<?php } ?>
<?php if ($f['sperre']) { ?>
  <form action="index.php" method="post">
    <input data-role="none" type="hidden" name="fmt" value="<?= pw_e($fmt) ?>">
    <input data-role="none" type="hidden" name="pumpe" value="<?= pw_e($id) ?>">
    <input data-role="none" type="hidden" name="activetab" value="tab-uebersicht">
    <span><b><?= pw_e(pw_t('UEBERSICHT.GESPERRT')) ?></b> <?= $f['sperrgrund'] > 0 ? pw_e(sprintf(pw_t('UEBERSICHT.GESPERRT_GRUND'), pw_t($namen[$f['sperrgrund']]))) : '' ?></span>
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="quittieren" value="1"><?= pw_e(pw_t('TEST.K_QUITTIEREN')) ?></button>
  </form>
<?php } ?>
</div>
<?php } ?>

<div class="pw-skala<?= $f['watt'] < 0 ? ' pw-ohne' : '' ?>" role="img" aria-label="<?= pw_e($f['watt'] >= 0
    ? sprintf(pw_t('UEBERSICHT.SKALA_TEXT'), pw_u_zahl($f['watt']), $zonen_namen[$zone]) : pw_t('UEBERSICHT.SKALA_LEER')) ?>">
<?php foreach ($zonen as $i => $z) { ?>
  <span class="pw-zone pw-z-<?= $z['art'] ?><?= $f['watt'] >= 0 && $z['art'] === $zone ? ' pw-da' : '' ?>" style="left:<?= round($z['links'], 2) ?>%;width:<?= round($z['breite'], 2) ?>%"><?= pw_e($zonen_namen[$z['art']]) ?></span>
<?php if ($i > 0) { ?>  <small style="left:<?= round($z['links'], 2) ?>%"><?= pw_e(pw_u_zahl($z['von'])) ?> W</small>
<?php } } ?>
<?php if ($f['watt'] >= 0) { ?>  <i class="pw-rad" style="--x:<?= round($stelle, 2) ?>%"><?= pw_u_rad() ?></i>
<?php } ?>
</div>
<?php if ($lage !== 'neu') { /* Ohne einen einzigen Messwert waeren alle Diagramme leer. */ ?>

<h3><?= pw_e(pw_t('UEBERSICHT.H_48')) ?> <span><?= pw_e(pw_u_starts($n48)) ?></span></h3>
<div class="pw-strecke">
<?php foreach ($laeufe as $l) { ?>  <i class="pw-l-<?= $l['art'] ?>" title="<?= pw_e($l['text']) ?>" style="left:min(<?= round($l['links'], 3) ?>%, 100% - 3px);width:<?= round($l['breite'], 3) ?>%"></i>
<?php } ?>
<?php /* Eine Marke je Mitternacht, dazwischen der Mittag. */
    $ab = $jetzt - 172800;
    $wt = explode(',', pw_t('UEBERSICHT.WOCHENTAGE'));
    for ($t = strtotime(date('Y-m-d', (int) $ab) . ' 12:00:00'); $t < $jetzt; $t = strtotime(date('Y-m-d', $t) . (date('H', $t) === '12' ? ' +1 day 00:00' : ' 12:00'))) {
        $x = 100 * ($t - $ab) / 172800;
        if ($x < 0) { continue; } ?>
  <small class="<?= date('H', $t) === '12' ? 'pw-mittag' : '' ?><?= $x > 88 ? ' pw-eng' : '' ?>" style="left:<?= round($x, 2) ?>%"><?= pw_e(date('H', $t) === '12' ? pw_t('UEBERSICHT.MITTAG') : (isset($wt[(int) date('w', $t)]) ? $wt[(int) date('w', $t)] : '')) ?></small>
<?php } ?>
</div>

<h3><?= pw_e(pw_t('UEBERSICHT.H_14')) ?> <span><?= pw_e(sprintf(pw_t('UEBERSICHT.HEUTE'), pw_u_dauer($f['lauf_s_tag']), pw_u_starts($f['starts_tag']))) ?></span></h3>
<ol class="pw-tage">
<?php $max = 1.0;
    foreach ($tage as $t) { if ($t['wert'] !== null) { $max = max($max, pw_zahl($t['wert']['lauf_s'], 0.0)); } }
    foreach ($tage as $i => $t) {
        $w = $t['wert'];
        $txt = pw_u_tag($t['ts']) . ': ' . ($w === null ? pw_t('UEBERSICHT.TAG_LEER')
             : sprintf(pw_t('UEBERSICHT.TAG_TEXT'), pw_u_dauer($w['lauf_s']), pw_u_starts($w['starts']), pw_u_dauer(isset($w['laengster']) ? $w['laengster'] : 0))); ?>
  <li tabindex="0" class="<?= $t['heute'] ? 'pw-heute' : '' ?><?= $w === null ? ' pw-leer' : '' ?><?= $i > 8 ? ' pw-rechts' : ($i < 5 ? ' pw-links' : '') ?>" data-text="<?= pw_e($txt) ?>" aria-label="<?= pw_e($txt) ?>">
    <i style="--h:<?= $w === null ? 0 : round(100 * pw_zahl($w['lauf_s'], 0.0) / $max, 1) ?>"></i><small><?= (int) date('j', $t['ts']) ?></small></li>
<?php } ?>
</ol>

<?php $wart = pw_wartung($stand);
    $al = pw_alarm_lesen($id);
    $al = $al['aktuell']; ?>
<dl>
<?php if ($u['n'] > 0) { ?>  <div><dt><?= pw_e(pw_t('UEBERSICHT.D_UEBLICH')) ?></dt><dd><?= pw_e(pw_u_zahl($u['typisch'], $u['typisch'] < 100 ? 1 : 0)) ?> W</dd></div>
<?php } ?>
  <div><dt><?= pw_e(pw_t('KOPF.BETRIEB')) ?></dt><dd><?= pw_e(pw_u_zahl($wart['gesamt_h'])) ?></dd></div>
<?php if ($wart['wartung_ts'] > 0) { ?>  <div><dt><?= pw_e(pw_t('UEBERSICHT.D_WARTUNG')) ?></dt><dd><?= pw_e(pw_u_zahl($wart['seit_h'])) ?> h</dd></div>
<?php } ?>
  <div><dt><?= pw_e(pw_t('TEST.H_LETZTER_ALARM')) ?></dt><dd><?= $al === null ? pw_e(pw_t('UEBERSICHT.KEINER'))
      : pw_e(pw_t($namen[pw_befund_zahl($al['art'])]) . ', ' . pw_u_tag($al['beginn']) . ' ' . date('H:i', $al['beginn'])) ?></dd></div>
</dl>
<?php } ?>
<p class="pw-weiter"><a data-role="none" href="index.php?form=settings&amp;<?= pw_e($q) ?>"><?= pw_e(pw_t('REITER.EINSTELLUNGEN')) ?></a>
  <a data-role="none" href="index.php?form=bilanz&amp;<?= pw_e($q) ?>"><?= pw_e(pw_t('REITER.BILANZ')) ?></a>
<?php if ($lage === 'neu') { ?>  <a data-role="none" href="index.php?form=loxone&amp;<?= pw_e($q) ?>"><?= pw_e(pw_t('REITER.LOXONE')) ?></a>
<?php } ?></p>
</section>
<?php
    return (string) ob_get_clean();
}

/** Alle Karten. Dieselbe Ausgabe fuer die Seite und fuer das Nachladen (?teil=uebersicht). */
function pw_u_karten($voll, $fmt, $jetzt = null)
{
    $jetzt = $jetzt === null ? time() : $jetzt;
    $aus = '';
    foreach (pw_pumpe_ids($voll) as $id) { $aus .= pw_u_karte(pw_pumpe($voll, $id), $fmt, $jetzt); }
    return $aus;
}
