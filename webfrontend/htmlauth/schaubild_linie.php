<?php
/** Schaubild der Linie: was gezeigt und bedient wird. Zeichnen, Pruefen und Senden macht schaubild.php. */
if (!function_exists('pw_config')) {
    $pw_sbl = basename(dirname(__DIR__)) === 'plugins' ? dirname(__DIR__, 3) . '/html/plugins/' . basename(__DIR__) : dirname(__DIR__) . '/html';
    require_once $pw_sbl . '/pw_lib.php';
}
if (PHP_SAPI !== 'cli' && realpath((string) $_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) { http_response_code(403); exit; }

if (!function_exists('pw_schaubild')) {

function pw_schaubild_grenzen() { return array('trocken' => 'trocken_w', 'ueberlast' => 'ueberlast_w'); }

function pw_schaubild()
{
    $L = pw_schaubild_linie();
    $voll = pw_config(false);
    $ids = pw_pumpe_ids($voll);
    $regler = array();
    $teile = array();
    $stand = null;
    $alt = 0;
    foreach ($ids as $nr => $id) {
        $c = pw_pumpe($voll, $id);
        $s = pw_stand($id);
        $f = pw_felder($s, $c);
        $name = pw_pumpe_name($c);
        $vor = count($ids) > 1 ? $name . ': ' : '';
        $q = pw_zahl(isset($s['quelle_ts']) ? $s['quelle_ts'] : 0, 0.0);
        if ($q > 0) { $stand = $stand === null ? (int) $q : min($stand, (int) $q); }
        $alt = max($alt, (int) pw_zahl($c['stale_s'], 180.0));
        $tr = pw_zahl($c['trocken_w'], 0.0);
        $ue = pw_zahl($c['ueberlast_w'], 0.0);
        $balken = array();
        $punkte = array();
        $x = 1.0;
        $y = max(1.0, $tr, $ue);
        foreach (isset($s['laeufe']) && is_array($s['laeufe']) ? $s['laeufe'] : array() as $l) {
            if (!is_array($l) || !isset($l['ende'], $l['s'], $l['median']) || !is_numeric($l['ende']) || !is_numeric($l['s']) || !is_numeric($l['median'])) { continue; }
            $w = (float) $l['median'];
            $wann = date(schaubild_deutsch($L) ? 'j.n. H:i' : 'j M H:i', (int) ($l['ende'] - $l['s']));
            $text = $wann . ', ' . schaubild_dauer($l['s'], $L);
            if (isset($l['spitze']) && is_numeric($l['spitze'])) { $text .= ', ' . sprintf(pw_t('BILD.SPITZE'), schaubild_mit((float) $l['spitze'], array('einheit' => 'W'), $L)); }
            $art = $w < $tr ? 'schlecht' : ($ue > 0 && $w > $ue ? 'ernst' : '');
            $balken[] = array('name' => date(schaubild_deutsch($L) ? 'j.n.' : 'j M', (int) $l['ende']), 'text' => $text, 'wert' => $w, 'art' => $art);
            $punkte[] = array('name' => '', 'x' => $l['s'] / 60, 'y' => $w, 'art' => $art !== '' ? $art : 'plan', 'text' => $text . ': ' . schaubild_mit($w, array('einheit' => 'W'), $L));
            $x = max($x, $l['s'] / 60);
            $y = max($y, $w);
        }
        if ($f['laeuft'] === 1) {
            $punkte[] = array('name' => pw_t('BILD.JETZT'), 'x' => $f['lauf_s'] / 60, 'y' => $f['watt'], 'art' => 'gut');
            $x = max($x, $f['lauf_s'] / 60);
            $y = max($y, $f['watt']);
        }
        $linien = array();
        foreach (array(array('trocken', $tr, 'schlecht', 'BILD.TROCKEN', 'BILD.TROCKEN_AUS'), array('ueberlast', $ue, 'ernst', 'BILD.UEBERLAST', 'BILD.UEBERLAST_AUS')) as $g) {
            $linien[] = array('name' => pw_t($g[1] > 0 ? $g[3] : $g[4]), 'wert' => $g[1], 'art' => $g[2], 'regler' => $g[0] . '_' . $nr) + ($g[0] === 'trocken' ? array('zaehlen' => 'ueber') : array());
        }
        $teile[] = array('art' => 'balken', 'id' => 'laeufe_' . $nr, 'titel' => sprintf(pw_t('BILD.T_LAEUFE'), $name), 'text' => pw_t('BILD.X_LAEUFE'), 'einheit' => 'W', 'stellen' => 0,
            'min' => 0, 'max' => $y * 1.05, 'balken' => $balken, 'linien' => $linien, 'leer' => pw_t('BILD.LEER_LAEUFE'));
        $gerade = array();
        foreach ($linien as $g) { if ($g['wert'] > 0) { $gerade[] = array('name' => $g['name'], 'art' => $g['art'], 'punkte' => array(array(0, $g['wert']), array($x * 1.2, $g['wert'])), 'ort' => array($x, $g['wert'])); } }
        $teile[] = array('art' => 'plan', 'id' => 'dauer_' . $nr, 'titel' => sprintf(pw_t('BILD.T_DAUER'), $name), 'text' => pw_t('BILD.X_DAUER'), 'x' => array('name' => pw_t('BILD.LAUFZEIT'), 'einheit' => 'min', 'stellen' => 1, 'min' => 0, 'max' => $x * 1.05),
            'y' => array('name' => pw_t('BILD.LEISTUNG'), 'einheit' => 'W', 'stellen' => 0, 'min' => 0, 'max' => $y * 1.05), 'linien' => $gerade, 'punkte' => $punkte, 'leer' => pw_t('BILD.LEER_LAEUFE'));
        if (count($regler) > 9) { continue; }
        foreach (array('trocken' => array($tr, 'BILD.TROCKEN', 'BILD.H_TROCKEN'), 'ueberlast' => array($ue, 'BILD.UEBERLAST', 'BILD.H_UEBERLAST')) as $k => $g) {
            $hoch = (int) min(5000, max(100, ceil(max($y * 1.05, $g[0]) / 100) * 100));
            $regler[] = array('id' => $k . '_' . $nr, 'name' => $vor . pw_t($g[1]), 'einstellung' => true, 'art' => 'zahl', 'min' => 0, 'max' => $hoch, 'schritt' => 1, 'einheit' => 'W', 'wert' => $g[0], 'hilfe' => pw_t($g[2]));
        }
        if (preg_match('/^[a-z0-9_]{1,32}\z/', $id) === 1) {
            $regler[] = array('id' => 'quittieren_' . $nr, 'name' => $vor . pw_t('TEST.K_QUITTIEREN'), 'befehl' => '{pumpe}/quittieren', 'teile' => array('pumpe' => $id), 'rueckmeldung' => false, 'gefahr' => true,
                'frage' => sprintf(pw_t('BILD.F_QUITTIEREN'), $name), 'hilfe' => pw_t($f['sperre'] ? 'BILD.H_GESPERRT' : 'BILD.H_FREI')) + ((string) $c['aktionstoken'] === '' ? array() : array('http' => pw_endpunkt($c) . '&aktion=quittieren'));
        }
    }
    return array('stand' => $stand, 'alt_ab' => max(180, $alt), 'teile' => $teile, 'regler' => $regler);
}

function pw_schaubild_speichern($block)
{
    $c = pw_config(false);
    $c['schaubild'] = $block;
    return pw_config_speichern($c) ? true : sprintf(pw_t('EINST.FEHLER_SPEICHERN'), pw_paths()['config']);
}

function pw_schaubild_einstellen($id, $wert)
{
    $voll = pw_config(false);
    $ids = pw_pumpe_ids($voll);
    $g = pw_schaubild_grenzen();
    if (preg_match('/^(trocken|ueberlast)_([0-9]{1,3})\z/', $id, $m) !== 1 || !isset($ids[(int) $m[2]])) { return pw_t('PUMPE.UNBEKANNT'); }
    list($neu, $grund) = pw_wert_pruefen($g[$m[1]], $wert);
    if ($grund !== '') { return sprintf(pw_t('SICHERUNG.K_WERT'), $g[$m[1]]); }
    $c = pw_pumpe($voll, $ids[(int) $m[2]]);
    $c[$g[$m[1]]] = $neu;
    return pw_config_speichern(pw_pumpe_zurueck($voll, $c, $ids[(int) $m[2]])) ? true : sprintf(pw_t('EINST.FEHLER_SPEICHERN'), pw_paths()['config']);
}

function pw_schaubild_linie()
{
    static $L = null;
    if ($L !== null) { return $L; }
    $L = array(
        't' => 'pw_t',
        'titel' => 'Pumpenwächter',
        'bild' => 'pw_schaubild',
        'cfg' => function () { return pw_config(false); },
        'speichern' => 'pw_schaubild_speichern',
        'einstellen' => 'pw_schaubild_einstellen',
        'befehle' => function () {
            $f = pw_bruecke_datei();
            if ($f === '') { return array(); }
            $z = require dirname($f) . '/befehle_zuordnung.php';
            $z['befehle']['{pumpe}/quittieren']['tun'] = function ($w, $t) { return pw_befehl_bruecke(pw_befehl_ausfuehren('quittieren', array(), (string) $t['pumpe'], 'web')); };
            return $z;
        },
    );
    return $L;
}

}
return pw_schaubild_linie();
