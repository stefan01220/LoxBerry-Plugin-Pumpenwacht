<?php
/**
 * Pumpenwacht - der Rechenkern
 *
 * Hier steht ausschliesslich Rechnung. Kein Netz, keine Datei, keine Uhr,
 * die nicht uebergeben wurde. Deshalb laesst sich dieser Teil ohne Pumpe,
 * ohne Wasser und ohne Steckdose pruefen.
 *
 * WAS DIESES PLUGIN NICHT KANN, UND WARUM:
 * Die Grundfos SCALA1 hat genau eine Datenschnittstelle, naemlich Bluetooth
 * LE fuer die App "Grundfos GO Remote". Kein Ethernet, kein Modbus, kein
 * GENIbus-Anschluss - die Montage- und Betriebsanleitung fuehrt unter
 * "Elektrische Daten" nichts dergleichen, und der Schaltplan kennt nur
 * Stromeingang, Schwimmerschalter und Dreiwegeventil. Ein offenes
 * BLE-Protokoll ist fuer die SCALA nicht veroeffentlicht; es gibt eines fuer
 * die Alpha3 Model B, und Grundfos schreibt dort ausdruecklich, dass schon
 * die Alpha2 und die Alpha3 Model A ein ANDERES Protokoll sprechen. Von der
 * einen auf die andere zu schliessen waere Verdacht, kein Befund.
 *
 * Deshalb misst dieses Plugin UM die Pumpe herum, naemlich an der
 * LEISTUNGSAUFNAHME. Eine Kreiselpumpe verraet ihren Zustand daran.
 *
 * Bis 0.9.7 nannte dieser Kopf auch Druck und Durchfluss, und pw_schritt()
 * fuehrte "druck" und "fluss" in seiner Parameterliste. Ausgewertet wurde
 * beides nie. Am 28.08.2026 gestrichen: der Betreiber dieser Anlage hat
 * keinen Druck- und keinen Durchflussgeber, und eine Zusage im Kommentar,
 * die der Code nicht haelt, ist eine Falschaussage. Kommt ein Geber dazu,
 * wird die Auswertung gebaut UND der Satz wieder hingeschrieben - in dieser
 * Reihenfolge.
 *
 * Kompatibel mit PHP 7.4 und PHP 8.x.
 */

define('PW_KERN', '1.4.0');

/* Die Befunde. Diese Woerter erscheinen uebersetzt in der Oberflaeche; wer
 * hier eines hinzufuegt, muss es in beiden Sprachdateien unter [BEFUND]
 * nachtragen UND in pw_befund_zahl() sowie in der Namenstabelle des Reiters
 * "Einbindung in Loxone". Der Reiter Test zaehlt die drei Stellen
 * gegeneinander. */
define('PW_OK',          'ok');
define('PW_SCHALTSPIEL', 'schaltspiel');
define('PW_DAUERLAUF',   'dauerlauf');
define('PW_TROCKEN',     'trockenlauf');
define('PW_UEBERLAST',   'ueberlast');
define('PW_STILL',       'still');
/* Neu in 0.9.8: die Pumpe ist angefordert und nimmt trotzdem keine Leistung
 * auf - blockiertes Laufrad, defekter Kondensator, ausgefallener Schuetz.
 * Der Befund ist nur erreichbar, wenn Loxone die Anforderung meldet
 * (aktion=anforderung); ohne sie bleibt der Zweig aus. */
define('PW_KEIN_ANLAUF', 'kein_anlauf');

/* Seit langem kein Lauf mehr.
 *
 * Der achte Befund, und der einzige, der einen STILLSTAND meldet. Alle
 * anderen setzen voraus, dass die Pumpe laeuft; PW_KEIN_ANLAUF braucht ein
 * Anforderungssignal aus Loxone. Fuer eine schwimmergesteuerte Pumpe - eine
 * Sumpfpumpe etwa - gibt es beides nicht, und dort ist "sie laeuft gar nicht
 * mehr" der eigentliche Schadensfall: Pumpe defekt, FI gefallen, stromlos,
 * und der Sumpf fuellt sich. */
define('PW_RUHT', 'ruht');

function pw_zahl($wert, $vorgabe = 0.0)
{
    if (is_bool($wert) || $wert === null) { return (float) $vorgabe; }
    if (is_int($wert) || is_float($wert)) {
        return is_finite((float) $wert) ? (float) $wert : (float) $vorgabe;
    }
    $s = str_replace(',', '.', trim((string) $wert));
    if ($s === '' || !is_numeric($s)) { return (float) $vorgabe; }
    $f = (float) $s;
    return is_finite($f) ? $f : (float) $vorgabe;
}

/**
 * Die Werte aus dem Datenblatt - NICHT geraten.
 *
 * Sie stammen aus Abschnitt 8.3 "Elektrische Daten" und 8.1
 * "Betriebsbedingungen" der Montage- und Betriebsanleitung. Sie dienen
 * ausschliesslich als VORSCHLAG fuer die Schwellen; wer misst, traegt seine
 * eigenen Zahlen ein. Die Schalthaeufigkeit von 25 je Stunde ist die vom
 * Hersteller angegebene zulaessige, nicht eine von mir gewaehlte Grenze.
 */
/**
 * Die Pumpenarten - sie entscheiden, WELCHE Befunde ueberhaupt gelten.
 *
 * Zwei Pumpen im selben Haus stellen verschiedene Fragen, nicht dieselbe
 * Frage mit anderen Zahlen:
 *
 *   hauswasser    Gefahr ist, dass sie FALSCH laeuft. Trockenlauf zerstoert
 *                 die Wellendichtung in Minuten, Dauerlauf heisst Leck,
 *                 Schaltspiel heisst Mikroleck. Sperren schuetzt die Pumpe.
 *
 *   entwaesserung Gefahr ist, dass sie GAR NICHT laeuft. Trockenlauf ist
 *                 hier der Normalfall - am Ende jedes Zyklus ist der Sumpf
 *                 leer und die Pumpe zieht Luft. Und Sperren waere ein
 *                 Wasserschaden, kein Schutz.
 *
 * 'sperrt' ist deshalb keine Vorgabe, sondern eine Zusicherung: pw_sperrt()
 * fragt sie, bevor es die Konfiguration ueberhaupt ansieht.
 */
function pw_arten()
{
    return array(
        'hauswasser' => array(
            'sperrt'      => true,
            'name'        => 'ART.HAUSWASSER',
            /* Vorgaben, die der Artwechsel in der Oberflaeche eintraegt. */
            'trocken_ein' => true,
            'ruht_s'      => 0,
        ),
        'entwaesserung' => array(
            'sperrt'      => false,
            'name'        => 'ART.ENTWAESSERUNG',
            'trocken_ein' => false,
            'ruht_s'      => 172800,   // 48 h - die Frist der Anlage
        ),
    );
}

/** Die Art einer Pumpe, mit Rueckfall auf die bisherige Bedeutung. */
function pw_art($cfg)
{
    $a = isset($cfg['art']) ? (string) $cfg['art'] : '';
    $arten = pw_arten();
    /* Eine Konfiguration ohne 'art' ist eine aus der Zeit vor 1.0. Sie
     * beschrieb immer ein Hauswasserwerk - das war die einzige Bauform, die
     * pw_modelle() kannte. Der Rueckfall ist damit keine Annahme, sondern
     * die Lesart des alten Formats. */
    return isset($arten[$a]) ? $a : 'hauswasser';
}

function pw_modelle()
{
    return array(
        'frei'   => array('p1' => 0,   'standby' => 0.0, 'starts_h' => 25, 'name' => 'MODELL.FREI'),
        '3-35'   => array('p1' => 720, 'standby' => 1.5, 'starts_h' => 25, 'name' => 'MODELL.3_35'),
        '3-45'   => array('p1' => 910, 'standby' => 1.5, 'starts_h' => 25, 'name' => 'MODELL.3_45'),
    );
}

/**
 * Laeuft die Pumpe?
 *
 * Rueckgabe: 1 laeuft, 0 steht, -1 unbekannt.
 *
 * -1 ist kein Schoenheitsfehler, sondern der wichtigste der drei Werte: ohne
 * Messwert ist NICHT bekannt, dass die Pumpe steht. Wer hier 0 zurueckgibt,
 * meldet nach einem Ausfall des Zwischenzaehlers eine ruhende Anlage - und
 * niemand sieht mehr nach.
 */
function pw_laeuft($watt, $schwelle_w)
{
    if ($watt === null || $watt === '') { return -1; }
    return (pw_zahl($watt, 0.0) >= max(0.5, pw_zahl($schwelle_w, 20.0))) ? 1 : 0;
}

/**
 * Wie viele Starts liegen im Fenster?
 *
 * $starts ist eine Liste von Zeitstempeln, aufsteigend.
 *
 * DIE UNTERE SCHRANKE IST PFLICHT. Bis 0.9.7 hiess die Bedingung nur
 * "$jetzt - $t < $fenster_s". Liegt ein Startzeitpunkt in der ZUKUNFT - und
 * das passiert, sobald die Uhr zurueckspringt (NTP-Korrektur, falsch
 * gestellte Echtzeituhr, Neustart ohne Netz) -, ist die Differenz negativ und
 * damit immer kleiner als das Fenster. Es zaehlten dann ALLE gespeicherten
 * Starts als "in der letzten Stunde".
 *
 * Gemessen am 28.08.2026: 40 Starts im Abstand von 65 Minuten, vorher 0 im
 * Fenster und Befund "ok"; nach einem Ruecksprung um 100000 s meldete
 * derselbe Bestand 26 Starts, Befund "schaltspiel", Sperre gesetzt. Mit
 * Quittungspflicht (Vorgabe) haette die Pumpe bis zum Eingriff von Hand
 * gesperrt gestanden.
 */
function pw_starts_im_fenster($starts, $jetzt, $fenster_s = 3600)
{
    $n = 0;
    foreach ((array) $starts as $t) {
        $d = $jetzt - pw_zahl($t, 0.0);
        if ($d >= 0 && $d < $fenster_s) { $n++; }
    }
    return $n;
}

/**
 * Zeitstempel, die in der Zukunft liegen - der Nachweis eines Uhrsprungs.
 *
 * Eine Sekunde Spielraum, damit ein Start, der im selben Augenblick
 * eingetragen wurde, nicht als Sprung gilt.
 */
function pw_zeitsprung($starts, $jetzt)
{
    $n = 0;
    foreach ((array) $starts as $t) {
        if (pw_zahl($t, 0.0) - $jetzt > 1.0) { $n++; }
    }
    return $n;
}

/**
 * Die Liste der Startzeitpunkte kurz halten - sie steht in einer Datei.
 *
 * Zeitstempel aus der Zukunft bleiben ausdruecklich STEHEN: sie werden von
 * pw_starts_im_fenster() nicht gezaehlt und von pw_zeitsprung() gemeldet.
 * Wer sie hier wegwuerfe, verloere nach einem Uhrsprung den ganzen Bestand -
 * und damit die Schaltspielerkennung fuer die naechsten zwei Tage.
 */
function pw_starts_stutzen($starts, $jetzt, $behalten_s = 172800, $hoechstens = 400)
{
    $out = array();
    foreach ((array) $starts as $t) {
        $t = pw_zahl($t, 0.0);
        if ($t > 0 && $jetzt - $t <= $behalten_s) { $out[] = $t; }
    }
    sort($out);
    if (count($out) > $hoechstens) { $out = array_slice($out, -$hoechstens); }
    return $out;
}

/**
 * Wie viele Startzeitpunkte muss die Liste fassen, damit die eingestellte
 * Grenze ueberhaupt erreichbar ist?
 *
 * Bis 0.9.7 galt fest 400, waehrend die Oberflaeche bis 1000 zuliess: jeder
 * eingetragene Wert zwischen 401 und 1000 schaltete den Schaltspiel-Befund
 * still ab. Gemessen 28.08.2026: 600 Starts geliefert, 400 gespeichert,
 * starts_h=500 ergab Befund "ok". Ein stiller Vorgabewert, der genau dann
 * bedient, wenn er nicht soll.
 */
function pw_starts_deckel($cfg)
{
    $g = (int) pw_zahl(isset($cfg['starts_h']) ? $cfg['starts_h'] : 0, 0.0);
    return max(400, $g + 50);
}

/**
 * 1.0.27: Die Mindestdauer der Ueberlast in Sekunden (ueberlast_s).
 *
 * 0 heisst sofort - so verhielt sich die Pumpenwacht bis 1.0.26, und so steht
 * es ab Werk. Die Modelltabelle traegt dafuer keine Vorgabe.
 */
function pw_ueberlast_s($cfg)
{
    return max(0.0, pw_zahl(isset($cfg['ueberlast_s']) ? $cfg['ueberlast_s'] : 0, 0.0));
}

/**
 * 1.0.27: Die Leistung eines Laufs als Zeitanteile je Wattwert.
 *
 * $seg ist eine Liste von array(Watt, Sekunden). Ein Wert gilt, bis der
 * naechste kommt (wie in pw_verarbeiten); die Sekunden kommen aus den
 * Zeitstempeln. Hoechstens 60 Eintraege: ueber 60 werden die zwei mit dem
 * kleinsten Abstand zusammengelegt (gewichtet), damit der Zustand klein
 * bleibt, auch bei einem Lauf ueber Stunden.
 */
function pw_lauf_seg_dazu($seg, $w, $d)
{
    $aus = array();
    foreach ((array) $seg as $x) {
        if (is_array($x) && count($x) === 2) { $aus[] = array((float) $x[0], (float) $x[1]); }
    }
    $w = round((float) $w);
    foreach ($aus as $i => $x) {
        if ($x[0] == $w) { $aus[$i][1] += (float) $d; return $aus; }
    }
    $aus[] = array($w, (float) $d);
    if (count($aus) > 60) {
        usort($aus, function ($a, $b) { return $a[0] < $b[0] ? -1 : ($a[0] > $b[0] ? 1 : 0); });
        $best = 1;
        $abst = INF;
        for ($i = 1; $i < count($aus); $i++) {
            if ($aus[$i][0] - $aus[$i - 1][0] < $abst) { $abst = $aus[$i][0] - $aus[$i - 1][0]; $best = $i; }
        }
        $a = $aus[$best - 1];
        $b = $aus[$best];
        $s = $a[1] + $b[1];
        $mw = $s > 0 ? round(($a[0] * $a[1] + $b[0] * $b[1]) / $s) : $a[0];
        array_splice($aus, $best - 1, 2, array(array($mw, $s)));
    }
    return $aus;
}

/** 1.0.27: Der Median der Leistung ueber die Laufzeit (zeitgewichtet); 0 = nichts gemessen. */
function pw_lauf_median($seg)
{
    $l = array();
    $summe = 0.0;
    foreach ((array) $seg as $x) {
        if (is_array($x) && count($x) === 2 && (float) $x[1] > 0) { $l[] = array((float) $x[0], (float) $x[1]); $summe += (float) $x[1]; }
    }
    if ($summe <= 0) { return 0.0; }
    usort($l, function ($a, $b) { return $a[0] < $b[0] ? -1 : ($a[0] > $b[0] ? 1 : 0); });
    $bis = 0.0;
    foreach ($l as $x) {
        $bis += $x[1];
        if ($bis >= $summe / 2.0) { return $x[0]; }
    }
    return $l[count($l) - 1][0];
}

/**
 * 1.0.27: Passt die gemessene Leistung der letzten Laeufe zur Ueberlast-Grenze?
 *
 * Anlass (Hausherr 21.11.2026): an einer Anlage stand fuer eine Sumpfpumpe
 * das Modell SCALA1 3-45 - die Grenze 1092 W kam aus dem Datenblatt einer
 * anderen Pumpe. Eine Auskunft, kein Befund: sie aendert nichts am Verhalten.
 * Passt nicht, wenn die typische Leistung (Median der Laeufe) ueber 90 % der
 * Grenze liegt oder die Spitze in mindestens der Haelfte von mindestens zwei
 * Laeufen ueber der Grenze lag. Grenze 0 = aus: nichts zu vergleichen.
 *
 * Rueckgabe: n, typisch, spitze, reissen (Laeufe ueber der Grenze), passt.
 */
function pw_leistung_urteil($laeufe, $grenze)
{
    $grenze = pw_zahl($grenze, 0.0);
    $med = array();
    $spitze = 0.0;
    $reissen = 0;
    foreach ((array) $laeufe as $l) {
        if (!is_array($l)) { continue; }
        $m = pw_zahl(isset($l['median']) ? $l['median'] : 0, 0.0);
        $sp = pw_zahl(isset($l['spitze']) ? $l['spitze'] : 0, 0.0);
        if ($m <= 0) { continue; }
        $med[] = $m;
        $spitze = max($spitze, $sp);
        if ($grenze > 0 && $sp > $grenze) { $reissen++; }
    }
    $n = count($med);
    sort($med);
    $typ = $n === 0 ? 0.0 : (($n % 2) ? $med[intdiv($n, 2)] : ($med[$n / 2 - 1] + $med[$n / 2]) / 2.0);
    $passt = !($grenze > 0 && $n > 0 && ($typ > 0.9 * $grenze || ($n >= 2 && $reissen * 2 >= $n)));
    return array('n' => $n, 'typisch' => $typ, 'spitze' => $spitze, 'reissen' => $reissen, 'passt' => $passt);
}

/**
 * Den Befund stellen.
 *
 * Rueckgabe: (Befund, Beiwert). Der Beiwert ist die Zahl, die den Befund
 * traegt - Starts je Stunde, Laufsekunden, Watt -, damit die Oberflaeche
 * nicht nur sagt, DASS etwas ist, sondern woran es festgemacht wurde. Seit
 * 0.9.8 geht er auch nach Loxone hinaus.
 *
 * Die Reihenfolge ist Absicht: Trockenlauf zuerst, denn er zerstoert die
 * Wellendichtung innerhalb von Minuten. Dauerlauf danach, Schaltspiel
 * zuletzt - ein Mikroleck kostet Wasser, kein Bauteil.
 *
 * $anfrage: array('seit' => Zeitpunkt der Anforderung, 0 = keine) - nur
 * belegt, wenn Loxone die Anforderung meldet.
 *
 * $ueber (1.0.27): die Ueberschreitung der Ueberlast-Grenze, wie pw_schritt()
 * sie aus den Zeitstempeln fuehrt - 'seit_s' wie lange sie ununterbrochen
 * anhaelt (0 = gerade begonnen oder nicht bekannt), 'zu_s' die Dauer einer
 * Ueberschreitung, die in diesem Schritt endete und noch keinen Befund hatte
 * (-1 = keine), 'spitze_w' deren hoechster Wert. Ohne $ueber gilt 0 s: mit
 * ueberlast_s = 0 (Vorgabe) wie bis 1.0.26 sofort, sonst kein Befund.
 */
function pw_befund($mess, $cfg, $lauf_s, $starts, $jetzt, $anfrage = null,
                   $ruhe = null, $ueber = null)
{
    $laeuft = isset($mess['laeuft']) ? (int) $mess['laeuft'] : -1;
    $watt = isset($mess['watt']) ? $mess['watt'] : null;

    if ($laeuft < 0) { return array(PW_STILL, 0.0); }

    /* Angefordert und nimmt keine Leistung auf: blockiertes Laufrad,
     * defekter Kondensator, ausgefallener Schuetz. Der Zweig ist nur
     * erreichbar, wenn eine Anforderung gemeldet wurde UND anlauf_s > 0
     * eingestellt ist - ab Werk ist beides nicht der Fall. */
    $anlauf_s = pw_zahl(isset($cfg['anlauf_s']) ? $cfg['anlauf_s'] : 0, 0.0);
    $anf_seit = pw_zahl(isset($anfrage['seit']) ? $anfrage['seit'] : 0, 0.0);
    if ($laeuft === 0 && $anlauf_s > 0 && $anf_seit > 0
        && ($jetzt - $anf_seit) >= $anlauf_s) {
        return array(PW_KEIN_ANLAUF, $jetzt - $anf_seit);
    }

    /* Seit langem kein Lauf.
     *
     * Nur wenn die Pumpe MESSBAR steht (0, nicht -1): ohne Messwert weiss
     * niemand, ob sie laeuft, und aus fehlender Auskunft wird hier keine
     * Behauptung.
     *
     * Und nur, wenn ueberhaupt schon einmal ein Lauf gesehen wurde. Nach
     * einer Neuinstallation raeumt postupgrade.sh den Zustand ab; ohne diese
     * Bedingung meldete jede frische Installation nach Ablauf der Frist
     * einen Schaden, den es nicht gibt. Ein Waechter, der beim Einschalten
     * Alarm gibt, wird abgeschaltet - und dann fehlt er, wenn es zaehlt. */
    $ruht_s = pw_zahl(isset($cfg['ruht_s']) ? $cfg['ruht_s'] : 0, 0.0);
    $ruhe_seit = pw_zahl(isset($ruhe['seit_s']) ? $ruhe['seit_s'] : -1, -1.0);
    $je_gelaufen = !empty($ruhe['je_gelaufen']);
    if ($laeuft === 0 && $ruht_s > 0 && $je_gelaufen
        && $ruhe_seit >= $ruht_s) {
        return array(PW_RUHT, $ruhe_seit);
    }

    /* 1.0.27: Mindestdauer der Ueberlast. Endete in diesem Schritt eine
     * Ueberschreitung, die so lange ununterbrochen anhielt wie verlangt, ohne
     * dass ein Schritt waehrend ihr es sah, gilt sie als Ueberlast - mit
     * ihrer Spitze als Beiwert (siehe pw_schritt). */
    $ueber_w = pw_zahl(isset($cfg['ueberlast_w']) ? $cfg['ueberlast_w'] : 0, 0.0);
    $ueber_s = pw_ueberlast_s($cfg);
    $ueber_seit = pw_zahl(isset($ueber['seit_s']) ? $ueber['seit_s'] : 0, 0.0);
    $ueber_zu = pw_zahl(isset($ueber['zu_s']) ? $ueber['zu_s'] : -1, -1.0);
    $ueber_vorbei = ($ueber_w > 0 && $ueber_s > 0 && $ueber_zu >= $ueber_s);
    $ueber_spitze = pw_zahl(isset($ueber['spitze_w']) ? $ueber['spitze_w'] : 0, 0.0);

    if ($laeuft === 1) {
        $w = pw_zahl($watt, 0.0);
        $trocken_w = pw_zahl(isset($cfg['trocken_w']) ? $cfg['trocken_w'] : 0, 0.0);
        $trocken_s = max(5.0, pw_zahl(isset($cfg['trocken_s']) ? $cfg['trocken_s'] : 30, 30.0));
        /* Eine Kreiselpumpe, die Luft statt Wasser foerdert, nimmt WENIGER
         * Leistung auf, nicht mehr: es ist nichts da, was beschleunigt
         * werden muesste. Das ist der eine Fall, in dem eine ungewoehnlich
         * niedrige Zahl die schlimmere Nachricht ist. */
        if ($trocken_w > 0 && $w > 0 && $w < $trocken_w && $lauf_s >= $trocken_s) {
            return array(PW_TROCKEN, $w);
        }
        /* 1.0.27: erst nach ueberlast_s Sekunden ununterbrochener
         * Ueberschreitung (0 = sofort, wie bis 1.0.26 - die Vorgabe). Anlass,
         * gemessen am Geraet 20./21.11.2026 (alarm.json): zwei Ueberlast-Alarme
         * beim gewoehnlichen Abpumpen, 1212 W ueber 1092 W fuer 22 und 17 s. */
        if ($ueber_w > 0 && $w > $ueber_w && $lauf_s >= 10 && $ueber_seit >= $ueber_s) {
            return array(PW_UEBERLAST, $w);
        }
        if ($ueber_vorbei) {
            return array(PW_UEBERLAST, $ueber_spitze);
        }
        $dauer_s = pw_zahl(isset($cfg['dauerlauf_s']) ? $cfg['dauerlauf_s'] : 0, 0.0);
        if ($dauer_s > 0 && $lauf_s >= $dauer_s) {
            return array(PW_DAUERLAUF, $lauf_s);
        }
    }
    /* 1.0.27: die Pumpe ging mit der Ueberschreitung aus - auch dann zaehlt sie. */
    if ($laeuft === 0 && $ueber_vorbei) {
        return array(PW_UEBERLAST, $ueber_spitze);
    }

    $grenze = (int) pw_zahl(isset($cfg['starts_h']) ? $cfg['starts_h'] : 0, 0.0);
    if ($grenze > 0) {
        $n = pw_starts_im_fenster($starts, $jetzt, 3600);
        if ($n >= $grenze) { return array(PW_SCHALTSPIEL, (float) $n); }
    }

    return array(PW_OK, 0.0);
}

/** Soll dieser Befund die Pumpe sperren? */
function pw_sperrt($befund, $cfg)
{
    if ($befund === PW_OK || $befund === PW_STILL) { return false; }
    /* Eine Entwaesserungspumpe wird NIE gesperrt - und zwar unabhaengig
     * davon, was in der Konfiguration steht. Das ist der Unterschied
     * zwischen einer Vorgabe und einer Zusicherung: eine Vorgabe kann man
     * versehentlich umstellen, und eine abgeschaltete Sumpfpumpe ist ein
     * Wasserschaden, kein Schutz.
     *
     * Die Haken im Reiter Einstellungen bleiben sichtbar, damit niemand
     * raetselt, wo sie hin sind - die Oberflaeche sagt daneben, dass sie
     * fuer diese Art nicht greifen. */
    $arten = pw_arten();
    $art = pw_art($cfg);
    if (empty($arten[$art]['sperrt'])) { return false; }
    $k = 'sperre_' . $befund;
    return !empty($cfg['sperren_ein']) && !empty($cfg[$k]);
}

/**
 * Ein Durchlauf: Zustand fortschreiben und Befund stellen.
 *
 * $mess:  watt, tag (Datum als Text), tagbeginn (Unix-Sekunde von 00:00 des
 *         Tages, aus dem die Uhr kommt - der Kern hat selbst keine)
 * $cfg:   an_w, trocken_w, trocken_s, ueberlast_w, ueberlast_s, dauerlauf_s, starts_h,
 *         anlauf_s, sperren_ein, sperre_<befund>, quittung_noetig
 * $alt:   der Stand des letzten Durchlaufs
 *
 * Rueckgabe: der neue Stand. Endet ein Tag, traegt der neue Stand
 * zusaetzlich 'vortag' mit den abgeschlossenen Tageszahlen - die Bibliothek
 * legt sie in die Tagesbilanz und entfernt den Schluessel wieder.
 * Endet ein Lauf, in dem die Leistung kuerzer als ueberlast_s ueber der
 * Ueberlast-Grenze lag, traegt er 'ueber_meldung' (1.0.27) - die Bibliothek
 * schreibt daraus EINE Protokollzeile und entfernt den Schluessel.
 */
function pw_schritt($mess, $cfg, $alt, $jetzt)
{
    $laeuft = pw_laeuft(isset($mess['watt']) ? $mess['watt'] : null,
                        isset($cfg['an_w']) ? $cfg['an_w'] : 20);

    $alt_laeuft = isset($alt['laeuft']) ? (int) $alt['laeuft'] : -1;
    $seit = pw_zahl(isset($alt['seit']) ? $alt['seit'] : 0, 0.0);
    $starts = isset($alt['starts']) ? (array) $alt['starts'] : array();
    $vorher = pw_zahl(isset($alt['zeit']) ? $alt['zeit'] : 0, 0.0);
    $tagbeginn = pw_zahl(isset($mess['tagbeginn']) ? $mess['tagbeginn'] : 0, 0.0);

    $neu = array(
        'zeit'          => $jetzt,
        'laeuft'        => $laeuft,
        'seit'          => $seit > 0 ? $seit : $jetzt,
        'starts'        => $starts,
        'lauf_s'        => pw_zahl(isset($alt['lauf_s']) ? $alt['lauf_s'] : 0, 0.0),
        'letzter_lauf_s'=> pw_zahl(isset($alt['letzter_lauf_s']) ? $alt['letzter_lauf_s'] : -1, -1.0),
        'lauf_s_tag'    => pw_zahl(isset($alt['lauf_s_tag']) ? $alt['lauf_s_tag'] : 0, 0.0),
        'starts_tag'    => (int) pw_zahl(isset($alt['starts_tag']) ? $alt['starts_tag'] : 0, 0.0),
        'laengster_tag' => pw_zahl(isset($alt['laengster_tag']) ? $alt['laengster_tag'] : 0, 0.0),
        'lauf_s_gesamt' => pw_zahl(isset($alt['lauf_s_gesamt']) ? $alt['lauf_s_gesamt'] : 0, 0.0),
        'starts_gesamt' => (int) pw_zahl(isset($alt['starts_gesamt']) ? $alt['starts_gesamt'] : 0, 0.0),
        'tag'           => isset($alt['tag']) ? $alt['tag'] : (isset($mess['tag']) ? $mess['tag'] : ''),
        'befund'        => PW_OK,
        'beiwert'       => 0.0,
        'sperre'        => !empty($alt['sperre']) ? 1 : 0,
        'sperrgrund'    => isset($alt['sperrgrund']) ? $alt['sperrgrund'] : '',
        'quittung'      => !empty($alt['quittung']) ? 1 : 0,
        'anfrage_seit'  => pw_zahl(isset($alt['anfrage_seit']) ? $alt['anfrage_seit'] : 0, 0.0),
        'zeitsprung'    => 0,
        /* C3 (1.0.4): der Stand VOR einer Messluecke - Zustand (0/1), der
         * Zeitpunkt, ab dem nichts mehr gemessen war, und die Laufzeit bis
         * dahin. -1 / 0 heisst: es liegt keine Luecke an. */
        'vor_luecke'    => isset($alt['vor_luecke']) ? (int) $alt['vor_luecke'] : -1,
        'luecke_ab'     => pw_zahl(isset($alt['luecke_ab']) ? $alt['luecke_ab'] : 0, 0.0),
        'luecke_lauf_s' => pw_zahl(isset($alt['luecke_lauf_s']) ? $alt['luecke_lauf_s'] : 0, 0.0),
        /* 1.0.27: die offene Ueberschreitung der Ueberlast-Grenze (ueber_ab 0 = keine), was davon heute zu sehen
         * war (ueber_tag_*: Anzahl, davon ohne Befund, die laengste mit ihrer Spitze) und in diesem Lauf
         * (ueber_lauf_*: nur die ohne Befund, fuer die eine Protokollzeile am Laufende). */
        'ueber_ab'       => pw_zahl(isset($alt['ueber_ab']) ? $alt['ueber_ab'] : 0, 0.0),
        'ueber_w'        => pw_zahl(isset($alt['ueber_w']) ? $alt['ueber_w'] : 0, 0.0),
        'ueber_gemeldet' => !empty($alt['ueber_gemeldet']) ? 1 : 0,
        'ueber_tag_n'    => (int) pw_zahl(isset($alt['ueber_tag_n']) ? $alt['ueber_tag_n'] : 0, 0.0),
        'ueber_tag_kurz' => (int) pw_zahl(isset($alt['ueber_tag_kurz']) ? $alt['ueber_tag_kurz'] : 0, 0.0),
        'ueber_tag_s'    => pw_zahl(isset($alt['ueber_tag_s']) ? $alt['ueber_tag_s'] : 0, 0.0),
        'ueber_tag_w'    => pw_zahl(isset($alt['ueber_tag_w']) ? $alt['ueber_tag_w'] : 0, 0.0),
        'ueber_lauf_n'   => (int) pw_zahl(isset($alt['ueber_lauf_n']) ? $alt['ueber_lauf_n'] : 0, 0.0),
        'ueber_lauf_s'   => pw_zahl(isset($alt['ueber_lauf_s']) ? $alt['ueber_lauf_s'] : 0, 0.0),
        'ueber_lauf_w'   => pw_zahl(isset($alt['ueber_lauf_w']) ? $alt['ueber_lauf_w'] : 0, 0.0),
        /* 1.0.27: die Leistung des laufenden Laufs (Zeitanteile je Wattwert, Spitze, letzter Wert) und die
         * letzten 20 abgeschlossenen Laeufe - Grundlage der Zeile "Passt die gemessene Leistung ..." im Reiter Test. */
        'lauf_seg'       => (isset($alt['lauf_seg']) && is_array($alt['lauf_seg'])) ? $alt['lauf_seg'] : array(),
        'lauf_spitze'    => pw_zahl(isset($alt['lauf_spitze']) ? $alt['lauf_spitze'] : 0, 0.0),
        'lauf_letzt_w'   => pw_zahl(isset($alt['lauf_letzt_w']) ? $alt['lauf_letzt_w'] : 0, 0.0),
        'laeufe'         => (isset($alt['laeufe']) && is_array($alt['laeufe'])) ? array_values($alt['laeufe']) : array(),
    );

    /* Ein Uhrsprung wird GEMELDET, nicht verrechnet. Der Reiter Test zeigt
     * ihn, und die Startliste bleibt unangetastet - sie wird nur nicht
     * gezaehlt (siehe pw_starts_im_fenster). */
    $neu['zeitsprung'] = pw_zeitsprung($starts, $jetzt);

    /* Wieviel Zeit eines Schrittes darf als GEMESSENE Laufzeit gelten?
     *
     * lauf_s ist die einzige der drei Laufzeiten, die HANDELT: an ihr
     * haengen Dauerlauf und damit die Sperre. lauf_s_tag und lauf_s_gesamt
     * sind Statistik und behalten ihren bisherigen Deckel von 3600 s.
     *
     * Deshalb bekommt lauf_s nur Zeit gutgeschrieben, die wirklich zwischen
     * zwei Messungen lag - hoechstens die Veraltungsgrenze des Plugins
     * (stale_s, Vorgabe 300 s). Ein groesserer Schritt heisst: es wurde
     * laenger nichts gemessen, als das Plugin selbst noch "bekannt" nennt.
     * Was die Pumpe in dieser Zeit tat, weiss niemand - und geraten wird
     * hier nicht.
     *
     * Der Anlass ist der Uhrsprung nach VORN: fake-hwclock setzt beim Start
     * eine alte Zeit, NTP korrigiert Minuten spaeter. Der RUECKsprung war
     * seit 0.9.8 abgefangen (pw_zeitsprung, pw_starts_im_fenster), der
     * Vorwaertssprung nie. Gemessen 31.08.2026 an 0.9.10: 60 s Lauf, dann
     * +3 h -> lauf_s 10860, Befund dauerlauf, Sperre gesetzt, zeitsprung 0.
     * Mit Quittungspflicht - der Vorgabe - stand die Anlage danach bis zum
     * Eingriff von Hand gesperrt.
     *
     * Ein Deckel von 3600 s haette hier NICHT genuegt: er liegt ueber der
     * Dauerlauf-Vorgabe von 1800 s. Beim ersten Versuch stand er da, und
     * der Selbsttest hat ihn umgeworfen. */
    $pw_stale_s = max(30.0, pw_zahl(isset($cfg['stale_s']) ? $cfg['stale_s'] : 300, 300.0));
    $gemessen = function ($von, $bis) use ($pw_stale_s) {
        $d = $bis - $von;
        return ($d > 0 && $d <= $pw_stale_s) ? (float) $d : 0.0;
    };

    /* Tageswechsel: die Tageszahlen beginnen von vorn. Das Datum kommt von
     * aussen herein, damit der Kern keine Uhr braucht und die Zeitzone dort
     * bleibt, wo sie hingehoert.
     *
     * Bis 0.9.7 lief der Ruecksetzblock VOR dem Fortschreiben, und das
     * angebrochene Intervall landete vollstaendig auf dem NEUEN Tag.
     * Gemessen 28.08.2026 mit 300-s-Takt und Tageswechsel 120 s vor dem
     * Takt: der neue Tag begann mit lauf_s_tag = 300 statt 120. Seit 0.9.8
     * wird am Tagesbeginn geteilt - dazu muss der Aufrufer 'tagbeginn'
     * mitgeben. Fehlt die Angabe, faellt es auf das alte Verhalten zurueck,
     * und der Reiter Test sagt es. */
    $tag_neu = isset($mess['tag']) ? (string) $mess['tag'] : $neu['tag'];
    $tagwechsel = ($tag_neu !== '' && $tag_neu !== $neu['tag'] && $neu['tag'] !== '');
    $anrechnen_ab = $vorher;
    if ($tag_neu !== '' && $neu['tag'] === '') { $neu['tag'] = $tag_neu; }
    if ($tagwechsel) {
        /* Der Anteil VOR Mitternacht gehoert auf den alten Tag - und in
         * die Gesamtlaufzeit. Bis 0.9.10 stand hier nur lauf_s_tag;
         * lauf_s_gesamt (und damit betrieb_h und beide Wartungszaehler)
         * verlor jede Mitternacht einen ganzen Takt. Gemessen 31.08.2026,
         * 60-s-Takt, zehn Tage Dauerlauf: 863940 statt 864540 s.
         *
         * Und die Bedingung verlangte zusaetzlich "$laeuft === 1". Ging die
         * Pumpe in genau dem Takt aus, der Mitternacht ueberschritt, fiel
         * der Anteil vor Mitternacht GANZ weg - aus der Tagesbilanz UND aus
         * der Gesamtlaufzeit (gemessen: 300 s von 700 verloren). Ob sie
         * JETZT noch laeuft, sagt nichts darueber, ob sie es VOR Mitternacht
         * tat; dafuer steht $alt_laeuft da. */
        if ($alt_laeuft === 1 && $vorher > 0
            && $tagbeginn > $vorher && $tagbeginn <= $jetzt) {
            $zu = max(0.0, min(3600.0, $tagbeginn - $vorher));
            $neu['lauf_s_tag'] += $zu;
            $neu['lauf_s_gesamt'] += $zu;
            /* Der Lauf selbst kennt keine Tagesgrenze. */
            $neu['lauf_s'] += $gemessen($vorher, $tagbeginn);
        }
        /* Den abgeschlossenen Tag herausreichen, BEVOR er geleert wird. */
        $neu['vortag'] = array(
            'tag'       => $neu['tag'],
            'lauf_s'    => round($neu['lauf_s_tag'], 1),
            'starts'    => $neu['starts_tag'],
            'laengster' => round($neu['laengster_tag'], 1),
        );
        $neu['tag'] = $tag_neu;
        $neu['lauf_s_tag'] = 0.0;
        $neu['starts_tag'] = 0;
        $neu['laengster_tag'] = 0.0;
        $neu['ueber_tag_n'] = 0;          // 1.0.27
        $neu['ueber_tag_kurz'] = 0;
        $neu['ueber_tag_s'] = 0.0;
        $neu['ueber_tag_w'] = 0.0;
        $anrechnen_ab = ($tagbeginn > $vorher && $tagbeginn <= $jetzt) ? $tagbeginn : $jetzt;
    }

    /* Zustandswechsel.
     *
     * "unbekannt" (-1) ist KEIN Zustand der Pumpe, sondern eine Luecke in
     * der Messung. Ein Uebergang von oder zu -1 darf deshalb weder einen
     * Start buchen noch einen Lauf beenden. Bis 0.9.10 tat er beides:
     * gemessen 31.08.2026 an durchlaufender Pumpe mit zehn Ausfaellen des
     * Zwischenzaehlers - starts_gesamt 12 statt 1, dazu zehn erfundene
     * letzter_lauf_s. Betroffen waren starts_tag, starts_gesamt, das
     * Schaltspielfenster, beide Wartungszaehler und die Tagesbilanz; ein
     * flackerndes WLAN sah danach aus wie ein wasserschlagendes Ventil.
     *
     * Das widersprach dem eigenen Grundsatz des Plugins (siehe pw_laeuft):
     * unbekannt ist nicht null. Aus fehlender Auskunft wurde hier eine
     * positive Behauptung.
     *
     * Der ERSTE Messwert ueberhaupt ist dagegen keine Luecke, sondern der
     * Anfang der Buchfuehrung: dort gab es nie eine Auskunft, die
     * verlorengehen konnte ($vorher === 0). Ohne diese Unterscheidung
     * bliebe der erste Lauf nach jedem Dienststart ungezaehlt - der
     * Kernselbsttest hat das sofort gemeldet, 19 statt 20 Starts. */
    $luecke = ($laeuft < 0 || ($alt_laeuft < 0 && $vorher > 0));
    if ($laeuft !== $alt_laeuft && $luecke) {
        /* EINE LUECKE UNTERBRICHT DIE MESSUNG, NICHT DIE FRIST (C3, 1.0.4).
         *
         * Bis 1.0.3 setzte jeder Uebergang in die Luecke hinein und aus ihr
         * heraus seit und lauf_s zurueck. Gemessen (Pruefbericht code C3):
         * sechs Minuten ohne Messwert nach 24 h Stillstand -> ruht_s sprang
         * von 86521 auf 61, der Ruhe-Alarm kam bis Stunde 72 nicht; ein
         * Dauerlauf mit einer 6-min-Luecke alle 25 min stellte in 6 h nie
         * "dauerlauf". Beides sind die Alarme einer Sumpfpumpe.
         *
         * Jetzt: in der Luecke ist der Zustand "unbekannt" (laeuft -1,
         * Befund still - Entscheidung 12), aber der Stand davor wird gemerkt.
         * Kommt derselbe Zustand zurueck, laufen seit (Stillstand) und lauf_s
         * (Lauf, samt der Lueckenzeit) weiter. Kommt ein anderer zurueck,
         * wird wie bisher nichts gebucht - kein Start, kein Laufende -, aber
         * nach einem Lauf gilt fuer die Ruhefrist der letzte GESEHENE Lauf. */
        if ($laeuft < 0) {
            if ($alt_laeuft >= 0) {
                $neu['vor_luecke'] = $alt_laeuft;
                $neu['luecke_ab'] = $anrechnen_ab > 0 ? $anrechnen_ab : $jetzt;
                $neu['luecke_lauf_s'] = $neu['lauf_s'];
            }
        } else {
            $war = (int) $neu['vor_luecke'];
            $ab = (float) $neu['luecke_ab'];
            $ab_gilt = ($ab > 0 && $ab <= $jetzt);
            if ($ab_gilt && $war === $laeuft) {
                if ($laeuft === 1) {
                    /* Die Lueckenzeit zaehlt als Laufzeit - die Pumpe lief
                     * davor und danach. lauf_s ist die Groesse, an der der
                     * Dauerlauf haengt; die Tageszahlen bekommen denselben
                     * Anteil (hoechstens eine Stunde, wie jeder Schritt),
                     * ab Mitternacht, wenn die Luecke darueber ging. */
                    /* 1.0.20 (PW-1): nur eine KURZE Luecke zaehlt mit, bis zur halben Dauerlauf-Grenze, mindestens
                     * stale_s. Bis 1.0.19 auch drei Stunden: 60 s Lauf, drei Stunden kein Messwert, Pumpe laeuft
                     * zufaellig gerade wieder -> lauf_s 10740, Dauerlauf und Sperre an einer gesunden Pumpe, und der
                     * oben abgefangene Uhrsprung kam ueber die Luecke zurueck. Was in einer langen Luecke geschah,
                     * weiss niemand: die Laufzeit beginnt neu, der Dauerlauf braucht eine gemessene Spanne. */
                    $pw_luecke_s = $jetzt - $ab;
                    $pw_luecke_max = max($pw_stale_s, pw_zahl(isset($cfg['dauerlauf_s']) ? $cfg['dauerlauf_s'] : 0, 0.0) / 2.0);
                    $neu['lauf_s'] = $pw_luecke_s <= $pw_luecke_max
                        ? (float) $neu['luecke_lauf_s'] + min(86400.0, $pw_luecke_s) : 0.0;
                    $von = ($tagbeginn > $ab && $tagbeginn <= $jetzt) ? $tagbeginn : $ab;
                    $zu = max(0.0, min(3600.0, $jetzt - $von));
                    $neu['lauf_s_tag'] += $zu;
                    $neu['lauf_s_gesamt'] += $zu;
                }
                /* seit bleibt stehen - die Frist laeuft weiter. */
            } elseif ($ab_gilt && $war === 1 && $laeuft === 0) {
                /* Der Lauf endete irgendwann in der Luecke. Fuer die Ruhefrist
                 * zaehlt der letzte gesehene Lauf - lieber einmal zu frueh
                 * melden als einmal zu spaet. */
                $neu['seit'] = $ab;
                $neu['lauf_s'] = 0.0;
            } else {
                $neu['seit'] = $jetzt;
                $neu['lauf_s'] = 0.0;
            }
            $neu['vor_luecke'] = -1;
            $neu['luecke_ab'] = 0.0;
            $neu['luecke_lauf_s'] = 0.0;
        }
    } elseif ($laeuft !== $alt_laeuft) {
        if ($laeuft === 1) {
            $starts[] = $jetzt;
            $neu['starts_tag']++;
            $neu['starts_gesamt']++;
            $neu['anfrage_seit'] = 0.0;   // die Anforderung ist erfuellt
            $neu['lauf_s'] = 0.0;
            /* 1.0.27: ein neuer Lauf beginnt seine Zaehlung von vorn. */
            $neu['ueber_lauf_n'] = 0;
            $neu['ueber_lauf_s'] = 0.0;
            $neu['ueber_lauf_w'] = 0.0;
            $neu['lauf_seg'] = array();
            $neu['lauf_spitze'] = 0.0;
        } elseif ($alt_laeuft === 1) {
            /* Ein Lauf ist zu Ende - seine Dauer wird festgehalten. Sie
             * kommt aus der SUMMIERTEN Laufzeit, nicht mehr aus
             * (jetzt - seit): sonst zaehlte ein Uhrsprung mit.
             *
             * NUR wenn vorher gelaufen wurde (B6, 1.0.4). Bis 1.0.3 kam
             * auch der ERSTE Messwert ueberhaupt hierher, wenn die Pumpe
             * stand: letzter_lauf_s wurde 0 statt -1 ("noch nie"), und
             * laengster_tag die Sekunden seit Mitternacht - gemessen 36000
             * um 10:00 UTC. */
            $dauer = $neu['lauf_s']
                   + ($anrechnen_ab > 0 ? $gemessen($anrechnen_ab, $jetzt) : 0.0);
            $neu['letzter_lauf_s'] = $dauer;
            /* Der laengste Lauf DES TAGES zaehlt nur den Teil, der in diesem
             * Tag lag. Sonst waere laengster_tag nach einem Lauf ueber
             * Mitternacht groesser als lauf_s_tag - arithmetisch unmoeglich,
             * und beides steht nebeneinander in Loxone. */
            $imtag = $dauer;
            if ($tagbeginn > 0 && $seit < $tagbeginn) {
                $imtag = max(0.0, min(86400.0, $jetzt - $tagbeginn));
            }
            $neu['laengster_tag'] = max($neu['laengster_tag'], $imtag);
            /* Das ANGEBROCHENE Intervall gehoert zur Tageslaufzeit. Bis
             * 0.9.7 wurde nur fortgeschrieben, wenn BEIDE Takte "laeuft"
             * sahen - der Takt, in dem die Pumpe ausgeht, zaehlte gar nicht.
             * Bei Laeufen, die zwischen zwei Takte fallen, blieb "Laufzeit
             * heute" damit auf 0, waehrend "laengster Lauf heute" eine Zahl
             * trug. Gemessen 28.08.2026: 60-s-Takt, 20 Laeufe,
             * starts_tag=20, lauf_s_tag=0. */
            if ($anrechnen_ab > 0) {
                $zu = max(0.0, min(3600.0, $jetzt - $anrechnen_ab));
                $neu['lauf_s_tag'] += $zu;
                $neu['lauf_s_gesamt'] += $zu;
            }
        }
        /* Sonst: der erste Messwert ueberhaupt, und die Pumpe steht - nur
         * der Beginn der Buchfuehrung. */
        $neu['seit'] = $jetzt;
    }
    $neu['starts'] = pw_starts_stutzen($starts, $jetzt, 172800, pw_starts_deckel($cfg));

    if ($laeuft === 1) {
        // Laufzeit des Tages fortschreiben - anhand des Abstands zum letzten
        // Durchlauf, nicht anhand des Takts: ein ausgefallener Durchlauf
        // soll die Bilanz nicht verfaelschen.
        if ($anrechnen_ab > 0 && $alt_laeuft === 1) {
            $zu = max(0.0, min(3600.0, $jetzt - $anrechnen_ab));
            $neu['lauf_s_tag'] += $zu;
            $neu['lauf_s_gesamt'] += $zu;
            $neu['lauf_s'] += $gemessen($anrechnen_ab, $jetzt);
        }
    } else {
        $neu['lauf_s'] = 0.0;
    }

    /* Wie lange steht die Pumpe schon? $neu['seit'] traegt beim Stillstand
     * den Zeitpunkt, an dem der letzte Lauf endete - der Zustandswechsel
     * setzt ihn. Bei laufender Pumpe ist die Frage gegenstandslos. */
    /* Eine lange Luecke im Lauf rechnet lauf_s bis zu einem Tag an, die
     * Tageszahlen hoechstens eine Stunde. Der laengste Lauf des Tages
     * bleibt trotzdem nie groesser als die Laufzeit des Tages (C3). */
    if ($neu['laengster_tag'] > $neu['lauf_s_tag']) {
        $neu['laengster_tag'] = $neu['lauf_s_tag'];
    }
    $ruhe_seit = ($laeuft === 0 && $neu['seit'] > 0)
               ? max(0.0, $jetzt - $neu['seit']) : -1.0;

    /* 1.0.27: WIE LANGE liegt die Leistung schon ueber der Ueberlast-Grenze?
     *
     * Bis 1.0.26 stellte pw_befund() die Ueberlast im ersten Schritt mit einem
     * Wert ueber ueberlast_w (nach 10 s Laufzeit). Am Geraet gab das am
     * 20./21.11.2026 zwei Alarme beim gewoehnlichen Abpumpen (1212 W ueber
     * 1092 W fuer 22 und 17 s). Seit 1.0.27 verlangt ueberlast_s (0 = sofort,
     * die Vorgabe), dass die Ueberschreitung so lange UNUNTERBROCHEN anhaelt.
     *
     * Die Dauer kommt aus den Zeitstempeln der Schritte, nicht aus ihrer Zahl.
     * Sie beginnt mit dem ersten Schritt, der unter der bisherigen Regel eine
     * Ueberlast gewesen waere (Wert ueber der Grenze, lauf_s >= 10) - frueher
     * ist nichts gemessen. Sie endet mit dem ersten Schritt darunter: ein Wert
     * gilt im Plugin, bis der naechste kommt (pw_verarbeiten). Eine Luecke
     * unterbricht sie - ein Schritt ohne Messwert (laeuft -1) oder ein Abstand
     * ueber stale_s zum vorigen; was dazwischen war, weiss niemand, und danach
     * beginnt sie neu.
     *
     * Endet eine Ueberschreitung, ohne dass ein Schritt waehrend ihr die
     * Mindestdauer sah (ein Shelly meldet bei Aenderung und einmal je Minute),
     * stellt der Schritt den Befund, der ihr Ende sieht - sonst fiele eine
     * 45-s-Ueberlast mit je einem Messwert an Anfang und Ende durch. Kuerzere
     * Ueberschreitungen geben keinen Befund; sie werden gezaehlt (Reiter Test)
     * und am Laufende EINMAL ins Protokoll gegeben (ueber_meldung). */
    $pw_ue_grenze = pw_zahl(isset($cfg['ueberlast_w']) ? $cfg['ueberlast_w'] : 0, 0.0);
    $pw_ue_w = ($laeuft === 1) ? pw_zahl(isset($mess['watt']) ? $mess['watt'] : null, 0.0) : 0.0;
    $pw_ue_jetzt = ($pw_ue_grenze > 0 && $laeuft === 1 && $pw_ue_w > $pw_ue_grenze && $neu['lauf_s'] >= 10);
    $pw_ue_ab = (float) $neu['ueber_ab'];
    $pw_ue_d = $jetzt - $vorher;
    $pw_ue_durch = ($pw_ue_ab > 0 && $vorher > 0 && $pw_ue_ab <= $vorher && $laeuft >= 0
                    && $pw_ue_d >= 0 && $pw_ue_d <= $pw_stale_s);
    $pw_ue_zu = null;     // endet in diesem Schritt: array(Dauer, Spitze, mit Befund)
    $ueber = array('seit_s' => 0.0, 'zu_s' => -1.0, 'spitze_w' => 0.0);
    if ($pw_ue_ab > 0 && (!$pw_ue_jetzt || !$pw_ue_durch)) {
        /* Sie endet - mit dem Wert dieses Schritts oder an einer Luecke; dann
         * gilt nur, was bis zum vorigen Schritt gemessen war. */
        $pw_ue_zu = array($pw_ue_durch ? $jetzt - $pw_ue_ab : max(0.0, $vorher - $pw_ue_ab),
                          (float) $neu['ueber_w'], !empty($neu['ueber_gemeldet']));
        if ($pw_ue_durch && !$pw_ue_zu[2]) {
            $ueber['zu_s'] = $pw_ue_zu[0];
            $ueber['spitze_w'] = $pw_ue_zu[1];
        }
        $neu['ueber_ab'] = 0.0;
        $neu['ueber_w'] = 0.0;
        $neu['ueber_gemeldet'] = 0;
    }
    if ($pw_ue_jetzt) {
        if ($neu['ueber_ab'] <= 0) { $neu['ueber_ab'] = $jetzt; }
        $neu['ueber_w'] = max((float) $neu['ueber_w'], $pw_ue_w);
        $ueber['seit_s'] = $jetzt - $neu['ueber_ab'];
    }

    list($befund, $beiwert) = pw_befund(
        array('laeuft' => $laeuft, 'watt' => isset($mess['watt']) ? $mess['watt'] : null),
        $cfg, $neu['lauf_s'], $neu['starts'], $jetzt,
        array('seit' => $neu['anfrage_seit']),
        array('seit_s' => $ruhe_seit,
              'je_gelaufen' => $neu['starts_gesamt'] > 0 ? 1 : 0),
        $ueber);
    $neu['befund'] = $befund;
    $neu['beiwert'] = $beiwert;

    /* 1.0.27: die Ueberschreitung buchen. */
    if ($befund === PW_UEBERLAST) {
        if ($neu['ueber_ab'] > 0) { $neu['ueber_gemeldet'] = 1; }
        elseif ($pw_ue_zu !== null) { $pw_ue_zu[2] = true; }
    }
    if ($pw_ue_zu !== null) {
        $neu['ueber_tag_n']++;
        if ($neu['ueber_tag_n'] === 1 || $pw_ue_zu[0] > $neu['ueber_tag_s']) {
            $neu['ueber_tag_s'] = round($pw_ue_zu[0], 1);
            $neu['ueber_tag_w'] = round($pw_ue_zu[1], 1);
        }
        if (!$pw_ue_zu[2]) {
            $neu['ueber_tag_kurz']++;
            $neu['ueber_lauf_n']++;
            if ($neu['ueber_lauf_n'] === 1 || $pw_ue_zu[0] > $neu['ueber_lauf_s']) {
                $neu['ueber_lauf_s'] = round($pw_ue_zu[0], 1);
                $neu['ueber_lauf_w'] = round($pw_ue_zu[1], 1);
            }
        }
    }

    /* 1.0.27: die Leistung des Laufs - Zeitanteile aus den Zeitstempeln, wie
     * lauf_s nur ueber gemessene Abstaende (hoechstens stale_s). */
    $pw_lw_alt = (float) $neu['lauf_letzt_w'];
    if ($alt_laeuft === 1 && $pw_lw_alt > 0) {
        $pw_lw_d = $gemessen($vorher, $jetzt);
        if ($pw_lw_d > 0) { $neu['lauf_seg'] = pw_lauf_seg_dazu($neu['lauf_seg'], $pw_lw_alt, $pw_lw_d); }
    }
    if ($laeuft === 1) {
        $pw_lw = pw_zahl(isset($mess['watt']) ? $mess['watt'] : null, 0.0);
        $neu['lauf_letzt_w'] = $pw_lw;
        $neu['lauf_spitze'] = max((float) $neu['lauf_spitze'], $pw_lw);
    } else {
        $neu['lauf_letzt_w'] = 0.0;
    }
    if ($alt_laeuft === 1 && $laeuft !== 1) {
        /* Der Lauf ist zu Ende (oder die Messung riss ab): ablegen, wenn
         * etwas gemessen war - hoechstens die letzten 20. */
        $pw_ls = 0.0;
        foreach ($neu['lauf_seg'] as $pw_x) { $pw_ls += (float) $pw_x[1]; }
        if ($pw_ls > 0) {
            $neu['laeufe'][] = array('ende' => $jetzt, 's' => round($pw_ls, 1),
                                     'spitze' => round((float) $neu['lauf_spitze'], 1),
                                     'median' => round(pw_lauf_median($neu['lauf_seg']), 1));
            if (count($neu['laeufe']) > 20) { $neu['laeufe'] = array_slice($neu['laeufe'], -20); }
        }
        $neu['lauf_seg'] = array();
        $neu['lauf_spitze'] = 0.0;
        if ($neu['ueber_lauf_n'] > 0) {
            $neu['ueber_meldung'] = array('anzahl' => $neu['ueber_lauf_n'], 'dauer_s' => $neu['ueber_lauf_s'],
                                          'spitze_w' => $neu['ueber_lauf_w'], 'mindest_s' => pw_ueberlast_s($cfg));
        }
        $neu['ueber_lauf_n'] = 0;
        $neu['ueber_lauf_s'] = 0.0;
        $neu['ueber_lauf_w'] = 0.0;
    }

    /* Sperren und Freigeben.
     *
     * Gesperrt wird, sobald ein sperrender Befund vorliegt. Aufgehoben wird
     * NICHT von selbst, wenn "quittieren" verlangt ist - genau so haelt es
     * die SCALA1 mit ihrem Alarm "maximale Laufzeit ueberschritten", und aus
     * gutem Grund: ein Trockenlauf, der sich von selbst zurueckstellt,
     * wiederholt sich, bis die Wellendichtung hin ist.
     *
     * Freigegeben wird NUR bei ausdruecklicher Entwarnung, also wenn ein
     * Messwert vorliegt UND er unauffaellig ist (PW_OK). Nicht schon dann,
     * wenn gerade kein sperrender Befund gestellt werden KANN: sonst gaebe
     * ausgerechnet der Ausfall des Zwischenzaehlers die Pumpe wieder frei.
     *
     * Bis 0.9.7 wurde 'quittung' NUR im Sperrzweig gesetzt. Wer den Haken
     * nachtraeglich entfernte, behielt das geerbte quittung=1 - und die
     * Selbstfreigabe war fuer immer blockiert, waehrend die Hilfe das
     * Gegenteil versprach. Seit 0.9.8 wird die Quittungspflicht in JEDEM
     * Durchlauf aus der Konfiguration abgeleitet. Gemessen 28.08.2026.
     *
     * Eine Art, die nie sperrt, traegt auch keine GEERBTE Sperre. Ohne diese
     * Zeile blieb die Sperre aus der Zeit als Hauswasserwerk stehen, wenn die
     * Pumpe auf "Entwaesserungspumpe" umgestellt wurde - mit Quittungspflicht
     * (Vorgabe) bis zum Eingriff von Hand. */
    $pw_arten = pw_arten();
    if ($neu['sperre'] && empty($pw_arten[pw_art($cfg)]['sperrt'])) {
        $neu['sperre'] = 0;
        $neu['sperrgrund'] = '';
    }
    if (pw_sperrt($befund, $cfg)) {
        if (!$neu['sperre']) {
            $neu['sperre'] = 1;
            $neu['sperrgrund'] = $befund;
        }
    } elseif ($neu['sperre'] && empty($cfg['quittung_noetig']) && $befund === PW_OK) {
        $neu['sperre'] = 0;
        $neu['sperrgrund'] = '';
    }
    $neu['quittung'] = ($neu['sperre'] && !empty($cfg['quittung_noetig'])) ? 1 : 0;

    return $neu;
}

/** Die Sperre von Hand aufheben. */
function pw_quittieren($stand)
{
    $stand['sperre'] = 0;
    $stand['sperrgrund'] = '';
    $stand['quittung'] = 0;
    return $stand;
}

/** Loxone meldet, dass die Pumpe angefordert wurde (optional, siehe oben). */
function pw_anfordern($stand, $an, $jetzt)
{
    $stand['anfrage_seit'] = $an ? (float) $jetzt : 0.0;
    return $stand;
}

/* ==================================================================
 * Selbsttest
 * ================================================================== */

function pw_selbsttest($ausgabe = true)
{
    $n = 0; $f = 0;
    $pruef = function ($name, $ist, $soll, $genau = 0.5) use (&$n, &$f, $ausgabe) {
        $n++;
        $ok = is_string($soll) ? ($ist === $soll) : (abs($ist - $soll) <= $genau);
        if (!$ok) { $f++; }
        if ($ausgabe) {
            echo ($ok ? '[ OK ] ' : '[FEHL] ') . $name;
            if (!$ok) { echo '  -> ist ' . var_export($ist, true) . ', soll ' . var_export($soll, true); }
            echo "\n";
        }
    };

    // ---- Laeuft die Pumpe? ----
    $pruef('600 W: laeuft', pw_laeuft(600, 20), 1);
    $pruef('1,5 W Standby: steht', pw_laeuft(1.5, 20), 0);
    $pruef('kein Messwert: unbekannt, nicht "steht"', pw_laeuft(null, 20), -1);
    $pruef('Leerstring: unbekannt', pw_laeuft('', 20), -1);
    $pruef('Text als Zahl', pw_laeuft('612,5', 20), 1);

    // ---- Starts zaehlen ----
    $j = 100000.0;
    $st = array($j - 7100, $j - 1800, $j - 600, $j - 60);
    $pruef('Starts in der letzten Stunde', pw_starts_im_fenster($st, $j, 3600), 3);
    $pruef('Starts in den letzten zwei Stunden', pw_starts_im_fenster($st, $j, 7200), 4);
    $pruef('alte Starts fallen heraus', count(pw_starts_stutzen($st, $j, 3600)), 3);
    // Der Rand gehoert NICHT mehr dazu - sonst zaehlte ein Start je nach
    // Rundung der Uhr mal mit und mal nicht, und die Grenze waere zufaellig.
    $pruef('genau am Rand zaehlt nicht mehr', pw_starts_im_fenster(array($j - 3600), $j, 3600), 0);
    $pruef('eine Sekunde davor zaehlt', pw_starts_im_fenster(array($j - 3599), $j, 3600), 1);

    // ---- Uhrsprung (0.9.8) ----
    $zukunft = array($j + 100, $j + 200, $j + 300);
    $pruef('Starts aus der Zukunft zaehlen NICHT im Fenster',
           pw_starts_im_fenster($zukunft, $j, 3600), 0);
    $pruef('und werden als Zeitsprung gemeldet', pw_zeitsprung($zukunft, $j), 3);
    $pruef('ohne Sprung meldet der Zaehler nichts', pw_zeitsprung($st, $j), 0);
    $pruef('Starts aus der Zukunft bleiben in der Liste',
           count(pw_starts_stutzen($zukunft, $j)), 3);

    // ---- Deckel der Startliste (0.9.8) ----
    $pruef('Deckel bei kleiner Grenze', pw_starts_deckel(array('starts_h' => 25)), 400);
    $pruef('Deckel waechst mit der Grenze', pw_starts_deckel(array('starts_h' => 900)), 950);

    $cfg = array('an_w' => 20, 'trocken_w' => 300, 'trocken_s' => 30, 'ueberlast_w' => 1100,
                 'dauerlauf_s' => 1800, 'starts_h' => 25, 'sperren_ein' => 1,
                 'sperre_trockenlauf' => 1, 'sperre_dauerlauf' => 0,
                 'sperre_schaltspiel' => 0, 'sperre_ueberlast' => 0,
                 'sperre_kein_anlauf' => 1, 'anlauf_s' => 0, 'quittung_noetig' => 1);

    // ---- Befunde ----
    list($b, $w) = pw_befund(array('laeuft' => 1, 'watt' => 600), $cfg, 60, array(), $j);
    $pruef('normaler Lauf', $b, PW_OK);
    list($b, $w) = pw_befund(array('laeuft' => 1, 'watt' => 180), $cfg, 60, array(), $j);
    $pruef('wenig Leistung, lange genug: Trockenlauf', $b, PW_TROCKEN);
    /* Der Anlaufaugenblick zaehlt nicht: beim Ansaugen ist die Leistung
     * niedrig, ohne dass etwas kaputt waere. Das Handbuch raeumt der Pumpe
     * dafuer bis zu fuenf Minuten ein. */
    list($b, $w) = pw_befund(array('laeuft' => 1, 'watt' => 180), $cfg, 10, array(), $j);
    $pruef('wenig Leistung, aber gerade erst an: kein Befund', $b, PW_OK);
    list($b, $w) = pw_befund(array('laeuft' => 1, 'watt' => 1300), $cfg, 60, array(), $j);
    $pruef('zu viel Leistung: Ueberlast', $b, PW_UEBERLAST);
    list($b, $w) = pw_befund(array('laeuft' => 1, 'watt' => 600), $cfg, 2000, array(), $j);
    $pruef('lange ununterbrochen: Dauerlauf', $b, PW_DAUERLAUF);
    $pruef('Dauerlauf nennt die Sekunden', $w, 2000);

    $viele = array();
    for ($i = 0; $i < 26; $i++) { $viele[] = $j - $i * 100; }
    list($b, $w) = pw_befund(array('laeuft' => 0, 'watt' => 1.5), $cfg, 0, $viele, $j);
    $pruef('26 Starts in der Stunde: Schaltspiel', $b, PW_SCHALTSPIEL);
    $pruef('Schaltspiel nennt die Anzahl', $w, 26);

    list($b, $w) = pw_befund(array('laeuft' => -1, 'watt' => null), $cfg, 0, $viele, $j);
    $pruef('ohne Messwert kein Befund, sondern Stille', $b, PW_STILL);

    // Trockenlauf geht vor Dauerlauf - er zerstoert schneller.
    list($b, $w) = pw_befund(array('laeuft' => 1, 'watt' => 180), $cfg, 3000, array(), $j);
    $pruef('Trockenlauf vor Dauerlauf', $b, PW_TROCKEN);

    // ---- Anlaufueberwachung (0.9.8) ----
    $cfg_an = array_merge($cfg, array('anlauf_s' => 20));
    list($b, $w) = pw_befund(array('laeuft' => 0, 'watt' => 1.5), $cfg_an, 0, array(), $j,
                             array('seit' => $j - 30));
    $pruef('angefordert und laeuft nicht an', $b, PW_KEIN_ANLAUF);
    list($b, $w) = pw_befund(array('laeuft' => 0, 'watt' => 1.5), $cfg_an, 0, array(), $j,
                             array('seit' => $j - 5));
    $pruef('kurz nach der Anforderung noch kein Befund', $b, PW_OK);
    list($b, $w) = pw_befund(array('laeuft' => 0, 'watt' => 1.5), $cfg, 0, array(), $j,
                             array('seit' => $j - 300));
    $pruef('ohne anlauf_s bleibt der Zweig aus', $b, PW_OK);
    list($b, $w) = pw_befund(array('laeuft' => 0, 'watt' => 1.5), $cfg_an, 0, array(), $j,
                             array('seit' => 0));
    $pruef('ohne Anforderung bleibt der Zweig aus', $b, PW_OK);

    // ---- Zustandsfolge ----
    $stand = array();
    $t = 1000.0;
    $stand = pw_schritt(array('watt' => 1.5, 'tag' => '2026-08-11'), $cfg, $stand, $t);
    $pruef('erster Durchlauf: steht', $stand['laeuft'], 0);
    $pruef('noch kein Start gezaehlt', $stand['starts_tag'], 0);

    $t += 10;
    $stand = pw_schritt(array('watt' => 600, 'tag' => '2026-08-11'), $cfg, $stand, $t);
    $pruef('Pumpe laeuft an', $stand['laeuft'], 1);
    $pruef('ein Start gezaehlt', $stand['starts_tag'], 1);
    $pruef('Laufzeit beginnt bei null', $stand['lauf_s'], 0);

    $t += 120;
    $stand = pw_schritt(array('watt' => 600, 'tag' => '2026-08-11'), $cfg, $stand, $t);
    $pruef('nach 120 s laeuft sie 120 s', $stand['lauf_s'], 120);
    $pruef('Tageslaufzeit waechst mit', $stand['lauf_s_tag'], 120);
    $pruef('kein zweiter Start', $stand['starts_tag'], 1);

    $t += 30;
    $stand = pw_schritt(array('watt' => 1.5, 'tag' => '2026-08-11'), $cfg, $stand, $t);
    $pruef('Pumpe geht aus', $stand['laeuft'], 0);
    $pruef('Dauer des letzten Laufs festgehalten', $stand['letzter_lauf_s'], 150);
    $pruef('laengster Lauf des Tages', $stand['laengster_tag'], 150);
    /* Der abschliessende Takt zaehlt seit 0.9.8 mit: bis dahin blieb die
     * Tageslaufzeit bei 120, waehrend der laengste Lauf 150 meldete. */
    $pruef('Tageslaufzeit enthaelt den letzten Takt', $stand['lauf_s_tag'], 150);
    $pruef('laengster Lauf ist nie groesser als die Tageslaufzeit',
           $stand['laengster_tag'] <= $stand['lauf_s_tag'] ? 1 : 0, 1);
    $pruef('Gesamtlaufzeit mitgefuehrt', $stand['lauf_s_gesamt'], 150);
    $pruef('Gesamtstarts mitgefuehrt', $stand['starts_gesamt'], 1);

    /* Zwanzig Laeufe, die je zwischen zwei Takte fallen. Bis 0.9.7 ergab das
     * lauf_s_tag = 0 bei starts_tag = 20 - "Laufzeit heute: 0 s" an einem Tag
     * mit zwanzig Laeufen. Gemessen 28.08.2026. */
    $s20 = array(); $t20 = 200000.0;
    for ($i = 0; $i < 20; $i++) {
        $s20 = pw_schritt(array('watt' => 600, 'tag' => '2026-08-11'), $cfg, $s20, $t20); $t20 += 60;
        $s20 = pw_schritt(array('watt' => 1.5, 'tag' => '2026-08-11'), $cfg, $s20, $t20); $t20 += 60;
    }
    $pruef('20 kurze Laeufe: 20 Starts', $s20['starts_tag'], 20);
    $pruef('20 kurze Laeufe: Tageslaufzeit 1200 s', $s20['lauf_s_tag'], 1200);

    // Ein ausgefallener Durchlauf darf die Bilanz nicht sprengen.
    $stand2 = pw_schritt(array('watt' => 600, 'tag' => '2026-08-11'), $cfg, $stand, $t + 10);
    $stand3x = pw_schritt(array('watt' => 600, 'tag' => '2026-08-11'), $cfg, $stand2, $t + 100000);
    $pruef('Luecke wird auf eine Stunde gedeckelt',
           $stand3x['lauf_s_tag'] - $stand2['lauf_s_tag'], 3600);

    // Tageswechsel
    $stand3 = pw_schritt(array('watt' => 1.5, 'tag' => '2026-08-12'), $cfg, $stand, $t + 200);
    $pruef('neuer Tag: Laufzeit zurueckgesetzt', $stand3['lauf_s_tag'], 0);
    $pruef('neuer Tag: Starts zurueckgesetzt', $stand3['starts_tag'], 0);
    $pruef('neuer Tag: Startliste bleibt (sie traegt das Schaltspiel)',
           count($stand3['starts']), count($stand['starts']));
    $pruef('neuer Tag: der alte wird herausgereicht',
           isset($stand3['vortag']) ? $stand3['vortag']['tag'] : '', '2026-08-11');
    $pruef('der herausgereichte Tag traegt seine Laufzeit',
           isset($stand3['vortag']) ? $stand3['vortag']['lauf_s'] : -1, 150);
    $pruef('Gesamtlaufzeit ueberlebt den Tageswechsel', $stand3['lauf_s_gesamt'], 150);

    /* Tageswechsel MITTEN im Lauf: nur der Teil nach Mitternacht gehoert auf
     * den neuen Tag. Bis 0.9.7 wanderte das ganze Intervall hinueber -
     * gemessen 300 statt 120. */
    $sw = array(); $tw = 500000.0;    // Mitternacht liegt bei 500700
    $mitte = 500700.0;
    $sw = pw_schritt(array('watt' => 1.5, 'tag' => '2026-08-11', 'tagbeginn' => 400000.0), $cfg, $sw, $tw);
    $tw += 300; $sw = pw_schritt(array('watt' => 600, 'tag' => '2026-08-11', 'tagbeginn' => 400000.0), $cfg, $sw, $tw);
    $tw += 300; $sw = pw_schritt(array('watt' => 600, 'tag' => '2026-08-11', 'tagbeginn' => 400000.0), $cfg, $sw, $tw);
    $pruef('vor Mitternacht: 300 s auf dem alten Tag', $sw['lauf_s_tag'], 300);
    $tw += 300;   // jetzt 500900, also 200 s nach Mitternacht
    $sw = pw_schritt(array('watt' => 600, 'tag' => '2026-08-12', 'tagbeginn' => $mitte), $cfg, $sw, $tw);
    $pruef('nach Mitternacht: nur der Anteil des neuen Tages', $sw['lauf_s_tag'], 200);
    $pruef('der alte Tag bekam seinen Anteil',
           isset($sw['vortag']) ? $sw['vortag']['lauf_s'] : -1, 400);

    /* Ein Lauf, der ueber Mitternacht geht und im NEUEN Tag endet.
     *
     * Der laengste Lauf DES TAGES darf nur den Anteil zaehlen, der in
     * diesem Tag lag - sonst waere laengster_tag groesser als lauf_s_tag,
     * und das ist fuer echte Groessen unmoeglich. Beide stehen in Loxone
     * nebeneinander.
     *
     * Diese Zeilen fehlten bis zur Eichung vom 28.08.2026: der Rueckbau
     * der Korrektur liess den Selbsttest GRUEN. Eine Korrektur ohne eine
     * Zeile, die ihren Rueckbau merkt, ist keine gepruefte Korrektur.
     * Die Dauer des LETZTEN Laufs bleibt dagegen die volle - sie gehoert
     * keinem Tag, sondern dem Lauf. */
    $M = 600000.0;                       // Mitternacht
    $sn = array();
    $sn = pw_schritt(array('watt' => 1.5, 'tag' => '2026-08-11', 'tagbeginn' => $M - 86400), $cfg, $sn, $M - 600);
    $sn = pw_schritt(array('watt' => 600, 'tag' => '2026-08-11', 'tagbeginn' => $M - 86400), $cfg, $sn, $M - 300);
    $sn = pw_schritt(array('watt' => 600, 'tag' => '2026-08-12', 'tagbeginn' => $M), $cfg, $sn, $M + 100);
    $sn = pw_schritt(array('watt' => 1.5, 'tag' => '2026-08-12', 'tagbeginn' => $M), $cfg, $sn, $M + 200);
    $pruef('Lauf ueber Mitternacht: die volle Dauer als letzter Lauf',
           $sn['letzter_lauf_s'], 500);
    $pruef('Lauf ueber Mitternacht: nur der Anteil im neuen Tag',
           $sn['laengster_tag'], 200);
    $pruef('Lauf ueber Mitternacht: Tageslaufzeit passt dazu',
           $sn['lauf_s_tag'], 200);
    $pruef('Lauf ueber Mitternacht: laengster nie groesser als die Tageslaufzeit',
           $sn['laengster_tag'] <= $sn['lauf_s_tag'] ? 1 : 0, 1);

    // ---- Sperren ----
    $s = array('laeuft' => 1, 'seit' => 5000, 'starts' => array(), 'zeit' => 5000);
    $s = pw_schritt(array('watt' => 180, 'tag' => '2026-08-11'), $cfg, $s, 5100);
    $pruef('Trockenlauf sperrt', $s['sperre'], 1);
    $pruef('Sperrgrund wird genannt', $s['sperrgrund'], PW_TROCKEN);
    // Sie bleibt gesperrt, auch wenn der Befund verschwindet - sonst liefe
    // sie wieder trocken, sobald sie kurz Wasser bekommt.
    $s = pw_schritt(array('watt' => 600, 'tag' => '2026-08-11'), $cfg, $s, 5200);
    $pruef('Sperre bleibt bis zum Quittieren', $s['sperre'], 1);
    $s = pw_quittieren($s);
    $pruef('nach dem Quittieren frei', $s['sperre'], 0);
    $s = pw_schritt(array('watt' => 600, 'tag' => '2026-08-11'), $cfg, $s, 5300);
    $pruef('bleibt frei, solange nichts anliegt', $s['sperre'], 0);

    // Ohne Quittungspflicht loest sich die Sperre von selbst.
    $cfg2 = array_merge($cfg, array('quittung_noetig' => 0));
    $s = array('laeuft' => 1, 'seit' => 5000, 'starts' => array(), 'zeit' => 5000);
    $s = pw_schritt(array('watt' => 180, 'tag' => '2026-08-11'), $cfg2, $s, 5100);
    $pruef('sperrt auch ohne Quittungspflicht', $s['sperre'], 1);
    $s = pw_schritt(array('watt' => 600, 'tag' => '2026-08-11'), $cfg2, $s, 5200);
    $pruef('und gibt von selbst wieder frei', $s['sperre'], 0);

    /* Die Quittungspflicht NACHTRAEGLICH abschalten. Bis 0.9.7 blieb die
     * Sperre danach fuer immer stehen, weil quittung=1 aus dem Altstand
     * geerbt und nie neu abgeleitet wurde. Die Hilfe versprach das
     * Gegenteil. Gemessen 28.08.2026. */
    $s = array('laeuft' => 1, 'seit' => 5000, 'starts' => array(), 'zeit' => 5000);
    $s = pw_schritt(array('watt' => 180, 'tag' => '2026-08-11'), $cfg, $s, 5100);
    $pruef('erst mit Quittungspflicht gesperrt', $s['quittung'], 1);
    $s = pw_schritt(array('watt' => 600, 'tag' => '2026-08-11'), $cfg2, $s, 5200);
    $pruef('Haken entfernt: Quittung faellt weg', $s['quittung'], 0);
    $pruef('Haken entfernt: Sperre loest sich', $s['sperre'], 0);

    // Ein abgeschaltetes Sperren sperrt nicht.
    $cfg3 = array_merge($cfg, array('sperren_ein' => 0));
    $s = array('laeuft' => 1, 'seit' => 5000, 'starts' => array(), 'zeit' => 5000);
    $s = pw_schritt(array('watt' => 180, 'tag' => '2026-08-11'), $cfg3, $s, 5100);
    $pruef('Sperren aus: Befund ja, Sperre nein', $s['befund'], PW_TROCKEN);
    $pruef('Sperren aus: nicht gesperrt', $s['sperre'], 0);

    /* Der gefaehrlichste Fall: der Zwischenzaehler faellt aus, waehrend die
     * Pumpe gesperrt ist. Ohne Messwert darf die Sperre NICHT von selbst
     * fallen - sonst gibt ausgerechnet ein Ausfall die Pumpe frei. */
    $s = array('laeuft' => 1, 'seit' => 5000, 'starts' => array(), 'zeit' => 5000);
    $s = pw_schritt(array('watt' => 180, 'tag' => '2026-08-11'), $cfg, $s, 5100);
    $s = pw_schritt(array('watt' => null, 'tag' => '2026-08-11'), $cfg, $s, 5200);
    $pruef('Messwert faellt aus: Sperre bleibt', $s['sperre'], 1);
    $pruef('Messwert faellt aus: Zustand unbekannt', $s['laeuft'], -1);
    // Und auch ohne Quittungspflicht gibt eine Stoerung nicht frei.
    $s = array('laeuft' => 1, 'seit' => 5000, 'starts' => array(), 'zeit' => 5000);
    $s = pw_schritt(array('watt' => 180, 'tag' => '2026-08-11'), $cfg2, $s, 5100);
    $s = pw_schritt(array('watt' => null, 'tag' => '2026-08-11'), $cfg2, $s, 5200);
    $pruef('Stoerung gibt auch ohne Quittungspflicht nicht frei', $s['sperre'], 1);

    // ---- Uhrsprung im Durchlauf (0.9.8) ----
    $sz = array(); $tz = 1000000.0;
    for ($i = 0; $i < 40; $i++) {
        $sz = pw_schritt(array('watt' => 600, 'tag' => '2026-08-11'), $cfg, $sz, $tz); $tz += 60;
        $sz = pw_schritt(array('watt' => 1.5, 'tag' => '2026-08-11'), $cfg, $sz, $tz); $tz += 3840;
    }
    $pruef('40 Starts im 65-Minuten-Abstand: kein Schaltspiel', $sz['befund'], PW_OK);
    $szz = pw_schritt(array('watt' => 1.5, 'tag' => '2026-08-11'), $cfg, $sz, $tz - 100000.0);
    $pruef('Uhrsprung erzeugt KEIN Schaltspiel', $szz['befund'], PW_OK);
    $pruef('Uhrsprung wird gemeldet', $szz['zeitsprung'] > 0 ? 1 : 0, 1);

    /* ---- Uhrsprung VORWAERTS (0.9.11) ----
     *
     * Der Regelfall auf einem Raspberry ohne Echtzeituhr: fake-hwclock setzt
     * beim Start eine alte Zeit, NTP korrigiert Minuten spaeter. Bis 0.9.10
     * war nur der Ruecksprung abgefangen; der Sprung nach vorn traf lauf_s
     * ungebremst und stellte Dauerlauf samt Sperre. */
    $cfgv = array('an_w' => 20, 'trocken_w' => 0, 'ueberlast_w' => 0,
                  'dauerlauf_s' => 1800, 'starts_h' => 0, 'stale_s' => 300,
                  'sperren_ein' => 1, 'sperre_dauerlauf' => 1,
                  'quittung_noetig' => 1);
    $sv = array(); $tv = 2000000.0;
    $sv = pw_schritt(array('watt' => 600, 'tag' => '2026-08-11'), $cfgv, $sv, $tv);
    $sv = pw_schritt(array('watt' => 600, 'tag' => '2026-08-11'), $cfgv, $sv, $tv + 60);
    $pruef('Vorwaertssprung: vorher ein normaler Lauf', $sv['befund'], PW_OK);
    $sv = pw_schritt(array('watt' => 600, 'tag' => '2026-08-11'), $cfgv, $sv,
                     $tv + 60 + 10800);
    $pruef('Uhrsprung +3 h erzeugt KEINEN Dauerlauf', $sv['befund'], PW_OK);
    $pruef('Uhrsprung +3 h sperrt die Pumpe NICHT', $sv['sperre'], 0);
    $pruef('Uhrsprung: lauf_s bleibt im zugesagten Bereich',
           $sv['lauf_s'] <= 86400 ? 1 : 0, 1);
    /* GEGENPROBE: ein echter langer Lauf muss weiterhin Dauerlauf stellen -
     * sonst haette die Korrektur den Befund abgeschafft statt geheilt. */
    $se = array(); $te = 2000000.0;
    for ($i = 0; $i < 40; $i++) {
        $se = pw_schritt(array('watt' => 600, 'tag' => '2026-08-11'), $cfgv, $se, $te);
        $te += 60;
    }
    $pruef('GEGENPROBE echter Lauf ueber 1800 s: Dauerlauf', $se['befund'],
           PW_DAUERLAUF);
    $pruef('GEGENPROBE: lauf_s zaehlt dabei richtig', $se['lauf_s'], 2340);

    /* ---- Eine Messluecke ist kein Pumpenstart (0.9.11) ----
     *
     * Faellt der Zwischenzaehler aus, waehrend die Pumpe laeuft, meldet
     * pw_laeuft() richtig -1. Bis 0.9.10 buchte pw_schritt() den Weg zurueck
     * nach 1 als zusaetzlichen Start und beendete beim Hinweg den Lauf mit
     * einer erfundenen Dauer. Gemessen: zehn Ausfaelle -> 12 Starts statt 1. */
    $cfgl = array('an_w' => 20, 'trocken_w' => 0, 'ueberlast_w' => 0,
                  'dauerlauf_s' => 0, 'starts_h' => 0, 'stale_s' => 300);
    $sl = array(); $tl = 3000000.0;
    $sl = pw_schritt(array('watt' => 600, 'tag' => '2026-08-11'), $cfgl, $sl, $tl);
    $pruef('Luecke: der ERSTE Messwert zaehlt als Start', $sl['starts_gesamt'], 1);
    for ($i = 0; $i < 10; $i++) {
        $tl += 60;
        $sl = pw_schritt(array('watt' => null, 'tag' => '2026-08-11'), $cfgl, $sl, $tl);
        $tl += 60;
        $sl = pw_schritt(array('watt' => 600, 'tag' => '2026-08-11'), $cfgl, $sl, $tl);
    }
    $pruef('zehn Messluecken: KEIN zusaetzlicher Start', $sl['starts_gesamt'], 1);
    $pruef('zehn Messluecken: auch nicht in der Tagesbilanz', $sl['starts_tag'], 1);
    $pruef('zehn Messluecken: kein erfundener letzter Lauf',
           $sl['letzter_lauf_s'], -1);
    /* GEGENPROBE: ein echtes Aus und Wieder-an zaehlt weiterhin. */
    $tl += 60;
    $sl = pw_schritt(array('watt' => 1.5, 'tag' => '2026-08-11'), $cfgl, $sl, $tl);
    $tl += 60;
    $sl = pw_schritt(array('watt' => 600, 'tag' => '2026-08-11'), $cfgl, $sl, $tl);
    $pruef('GEGENPROBE echtes Aus/Ein: zweiter Start', $sl['starts_gesamt'], 2);

    /* ---- Mitternacht verliert nichts mehr (0.9.11) ----
     *
     * Bis 0.9.10 buchte der Tageswechsel den Anteil vor Mitternacht nur auf
     * lauf_s_tag, nie auf lauf_s_gesamt - ein Takt Verlust je Mitternacht.
     * Und er verlangte, dass die Pumpe JETZT noch laeuft; ging sie in genau
     * diesem Takt aus, fiel der Anteil ganz weg. */
    $cfgm = array('an_w' => 20, 'trocken_w' => 0, 'ueberlast_w' => 0,
                  'dauerlauf_s' => 0, 'starts_h' => 0, 'stale_s' => 300);
    $mn = 4000000.0;                       // "Mitternacht"
    /* Ein Lauf, der um mn-600 begann; neun Takte sind gebucht, der Takt von
     * mn-60 auf mn+40 ueberschreitet Mitternacht. */
    $vor = array('laeuft' => 1, 'seit' => $mn - 600, 'zeit' => $mn - 60,
                 'starts' => array(), 'tag' => '2026-08-11',
                 'lauf_s' => 540.0, 'lauf_s_tag' => 540.0,
                 'lauf_s_gesamt' => 540.0);
    /* a) Die Pumpe geht in genau diesem Takt aus. */
    $sm = pw_schritt(array('watt' => 1.5, 'tag' => '2026-08-12',
                           'tagbeginn' => $mn), $cfgm, $vor, $mn + 40);
    $pruef('Mitternachtstakt mit Abschalten: der alte Tag bekam 600 s',
           $sm['vortag']['lauf_s'], 600);
    $pruef('Mitternachtstakt mit Abschalten: der neue Tag bekam 40 s',
           $sm['lauf_s_tag'], 40);
    $pruef('Mitternachtstakt mit Abschalten: Gesamtlaufzeit 640 s',
           $sm['lauf_s_gesamt'], 640);
    $pruef('Mitternachtstakt mit Abschalten: letzter Lauf 640 s',
           $sm['letzter_lauf_s'], 640);
    /* GEGENPROBE: alter Tag + neuer Tag ergeben die Gesamtlaufzeit. */
    $pruef('GEGENPROBE Mitternacht: Vortag + heute = gesamt',
           $sm['vortag']['lauf_s'] + $sm['lauf_s_tag'], $sm['lauf_s_gesamt']);
    /* b) Dieselbe Mitternacht mit durchlaufender Pumpe. */
    $sd = pw_schritt(array('watt' => 600, 'tag' => '2026-08-12',
                           'tagbeginn' => $mn), $cfgm, $vor, $mn + 40);
    $pruef('Mitternacht im Lauf: Gesamtlaufzeit 640 s', $sd['lauf_s_gesamt'], 640);
    $pruef('Mitternacht im Lauf: der Lauf kennt keine Tagesgrenze',
           $sd['lauf_s'], 640);
    $pruef('Mitternacht im Lauf: der neue Tag zaehlt nur 40 s',
           $sd['lauf_s_tag'], 40);

    /* ---- Die Pumpenart (1.0.0) ---- */
    $pruef('Art: ohne Angabe gilt Hauswasserwerk', pw_art(array()), 'hauswasser');
    $pruef('Art: eine unbekannte Angabe faellt zurueck',
           pw_art(array('art' => 'quatsch')), 'hauswasser');
    $pruef('Art: Entwaesserung wird erkannt',
           pw_art(array('art' => 'entwaesserung')), 'entwaesserung');
    $pruef('Art: es gibt genau zwei', count(pw_arten()), 2);

    /* Das Sperrverbot ist eine Zusicherung, keine Vorgabe: die Konfiguration
     * verlangt hier ausdruecklich zu sperren. */
    $cfg_sp = array('sperren_ein' => 1, 'sperre_trockenlauf' => 1,
                    'sperre_dauerlauf' => 1);
    $pruef('Hauswasserwerk sperrt bei Trockenlauf',
           pw_sperrt(PW_TROCKEN, array_merge($cfg_sp, array('art' => 'hauswasser'))) ? 1 : 0, 1);
    $pruef('Entwaesserungspumpe sperrt NIE, auch wenn die Konfiguration es will',
           pw_sperrt(PW_TROCKEN, array_merge($cfg_sp, array('art' => 'entwaesserung'))) ? 1 : 0, 0);
    $pruef('Entwaesserungspumpe sperrt auch bei Dauerlauf nicht',
           pw_sperrt(PW_DAUERLAUF, array_merge($cfg_sp, array('art' => 'entwaesserung'))) ? 1 : 0, 0);
    /* GEGENPROBE: ohne Art bleibt es beim bisherigen Verhalten. */
    $pruef('GEGENPROBE ohne Art: sperrt wie bisher',
           pw_sperrt(PW_TROCKEN, $cfg_sp) ? 1 : 0, 1);

    /* ---- Der Ruhebefund (1.0.0) ---- */
    $cfgr = array('an_w' => 20, 'trocken_w' => 0, 'ueberlast_w' => 0,
                  'dauerlauf_s' => 0, 'starts_h' => 0, 'stale_s' => 300,
                  'ruht_s' => 172800);
    $mess_steht = array('laeuft' => 0, 'watt' => 1.5);
    $gelaufen = array('seit_s' => 172800.0, 'je_gelaufen' => 1);

    list($b, $w) = pw_befund($mess_steht, $cfgr, 0, array(), 1000000, null, $gelaufen);
    $pruef('48 h kein Lauf: Befund ruht', $b, PW_RUHT);
    $pruef('48 h kein Lauf: der Beiwert traegt die Sekunden', $w, 172800);

    /* GEGENPROBE 1: kurz vor der Frist ist nichts. */
    list($b, ) = pw_befund($mess_steht, $cfgr, 0, array(), 1000000, null,
                           array('seit_s' => 172799.0, 'je_gelaufen' => 1));
    $pruef('GEGENPROBE eine Sekunde vor der Frist: ok', $b, PW_OK);

    /* GEGENPROBE 2: die Frist steht auf 0, also aus. */
    list($b, ) = pw_befund($mess_steht, array_merge($cfgr, array('ruht_s' => 0)),
                           0, array(), 1000000, null, $gelaufen);
    $pruef('GEGENPROBE Frist aus: auch nach 48 h ok', $b, PW_OK);

    /* Nie gelaufen heisst nicht vermisst - sonst meldet jede frische
     * Installation nach 48 h einen Schaden, den es nicht gibt. */
    list($b, ) = pw_befund($mess_steht, $cfgr, 0, array(), 1000000, null,
                           array('seit_s' => 172800.0, 'je_gelaufen' => 0));
    $pruef('nie gelaufen: kein Ruhebefund', $b, PW_OK);

    /* Ohne Messwert wird nichts behauptet. */
    list($b, ) = pw_befund(array('laeuft' => -1, 'watt' => null), $cfgr, 0,
                           array(), 1000000, null, $gelaufen);
    $pruef('ohne Messwert: Stille, kein Ruhebefund', $b, PW_STILL);

    /* Und eine laufende Pumpe ruht nicht. */
    list($b, ) = pw_befund(array('laeuft' => 1, 'watt' => 600), $cfgr, 10,
                           array(), 1000000, null, $gelaufen);
    $pruef('laufende Pumpe: kein Ruhebefund', $b, PW_OK);

    /* ---- Der Ruhebefund im ganzen Durchlauf ---- */
    $cfgd = array('an_w' => 20, 'trocken_w' => 0, 'ueberlast_w' => 0,
                  'dauerlauf_s' => 0, 'starts_h' => 0, 'stale_s' => 300,
                  'ruht_s' => 172800, 'art' => 'entwaesserung',
                  'sperren_ein' => 1, 'sperre_ruht' => 1, 'quittung_noetig' => 1);
    $td = 5000000.0;
    $sr = array();
    $sr = pw_schritt(array('watt' => 600, 'tag' => '2026-09-08'), $cfgd, $sr, $td);
    $sr = pw_schritt(array('watt' => 1.5, 'tag' => '2026-09-08'), $cfgd, $sr, $td + 60);
    $pruef('Durchlauf: ein Lauf ist gezaehlt', $sr['starts_gesamt'], 1);
    $pruef('Durchlauf: direkt danach kein Ruhebefund', $sr['befund'], PW_OK);
    /* 48 h spaeter, immer noch stehend. */
    $sr = pw_schritt(array('watt' => 1.5, 'tag' => '2026-09-10'),
                     $cfgd, $sr, $td + 60 + 172800);
    $pruef('Durchlauf: nach 48 h Stillstand kommt der Ruhebefund',
           $sr['befund'], PW_RUHT);
    $pruef('Durchlauf: und die Entwaesserungspumpe wird NICHT gesperrt',
           $sr['sperre'], 0);
    /* GEGENPROBE: dieselbe Lage als Hauswasserwerk sperrt sehr wohl. */
    $cfgh = array_merge($cfgd, array('art' => 'hauswasser'));
    $sh = array();
    $sh = pw_schritt(array('watt' => 600, 'tag' => '2026-09-08'), $cfgh, $sh, $td);
    $sh = pw_schritt(array('watt' => 1.5, 'tag' => '2026-09-08'), $cfgh, $sh, $td + 60);
    $sh = pw_schritt(array('watt' => 1.5, 'tag' => '2026-09-10'),
                     $cfgh, $sh, $td + 60 + 172800);
    $pruef('GEGENPROBE Hauswasserwerk: derselbe Befund', $sh['befund'], PW_RUHT);
    $pruef('GEGENPROBE Hauswasserwerk: und es sperrt', $sh['sperre'], 1);

    /* Dieselbe, schon GESPERRTE Pumpe wird auf Entwaesserung umgestellt: die
     * geerbte Sperre faellt sofort - auch mit Quittungspflicht, auch solange
     * der Befund noch ansteht und auch ohne Messwert. */
    $su = pw_schritt(array('watt' => 1.5, 'tag' => '2026-09-10'),
                     $cfgd, $sh, $td + 60 + 172860);
    $pruef('Umgestellt auf Entwaesserung: die geerbte Sperre faellt', $su['sperre'], 0);
    $pruef('Umgestellt auf Entwaesserung: kein Sperrgrund mehr', $su['sperrgrund'], '');
    $pruef('Umgestellt auf Entwaesserung: nichts zu quittieren', $su['quittung'], 0);
    $pruef('Umgestellt auf Entwaesserung: der Befund bleibt', $su['befund'], PW_RUHT);
    $su = pw_schritt(array('watt' => null, 'tag' => '2026-09-10'),
                     $cfgd, $sh, $td + 60 + 172860);
    $pruef('Umgestellt auf Entwaesserung: die Sperre faellt auch ohne Messwert', $su['sperre'], 0);
    $su = pw_schritt(array('watt' => 1.5, 'tag' => '2026-09-10'),
                     $cfgh, $sh, $td + 60 + 172860);
    $pruef('GEGENPROBE nicht umgestellt: die Sperre bleibt', $su['sperre'], 1);

    /* ---- Luecken setzen Fristen nicht zurueck (C3, 1.0.4) ----
     *
     * Bis 1.0.3 begann die Ruhefrist nach jeder Messluecke neu, und ein
     * flackernder Zaehler verhinderte den Dauerlauf-Befund auf Dauer. */
    $cfgk = array('an_w' => 20, 'trocken_w' => 0, 'ueberlast_w' => 0,
                  'dauerlauf_s' => 1800, 'starts_h' => 0, 'stale_s' => 180,
                  'ruht_s' => 172800, 'art' => 'entwaesserung');
    $tk = 6000000.0;
    $sk = array();
    $sk = pw_schritt(array('watt' => 300, 'tag' => '2026-09-01'), $cfgk, $sk, $tk);
    $sk = pw_schritt(array('watt' => 0, 'tag' => '2026-09-01'), $cfgk, $sk, $tk + 60);
    $ende_lauf = $sk['seit'];
    for ($i = 1; $i <= 6; $i++) {
        $sk = pw_schritt(array('watt' => null, 'tag' => '2026-09-01'), $cfgk, $sk, $tk + 60 + 3600 * 24 + 60 * $i);
    }
    $pruef('Luecke im Stillstand: waehrenddessen unbekannt', $sk['laeuft'], -1);
    $sk = pw_schritt(array('watt' => 0, 'tag' => '2026-09-02'), $cfgk, $sk, $tk + 60 + 3600 * 24 + 420);
    $pruef('Luecke im Stillstand: die Ruhefrist laeuft weiter (seit bleibt)', $sk['seit'], $ende_lauf);
    $sk = pw_schritt(array('watt' => 0, 'tag' => '2026-09-03'), $cfgk, $sk, $tk + 60 + 172800);
    $pruef('Luecke im Stillstand: der Ruhebefund kommt nach 48 h wie ohne Luecke', $sk['befund'], PW_RUHT);
    /* GEGENPROBE: ein echter Lauf nach der Luecke setzt die Frist zurueck. */
    $sk2 = pw_schritt(array('watt' => 300, 'tag' => '2026-09-03'), $cfgk, $sk, $tk + 60 + 172860);
    $sk2 = pw_schritt(array('watt' => 0, 'tag' => '2026-09-03'), $cfgk, $sk2, $tk + 60 + 172920);
    $pruef('GEGENPROBE echter Lauf: danach kein Ruhebefund', $sk2['befund'], PW_OK);

    $sd = array(); $td = 7000000.0;
    $sd = pw_schritt(array('watt' => 300, 'tag' => '2026-09-01'), $cfgk, $sd, $td);
    for ($m = 1; $m <= 40; $m++) {
        $w = (($m % 25) >= 19) ? null : 300;
        $sd = pw_schritt(array('watt' => $w, 'tag' => '2026-09-01'), $cfgk, $sd, $td + 60 * $m);
        if ($m === 22) { $pruef('Lauf mit Luecke: in der Luecke unbekannt', $sd['laeuft'], -1); }
    }
    $pruef('Lauf mit Luecken alle 25 min: lauf_s laeuft ueber die Luecke weiter', $sd['lauf_s'], 2400);
    $pruef('Lauf mit Luecken alle 25 min: der Dauerlauf-Befund kommt', $sd['befund'], PW_DAUERLAUF);
    $pruef('Lauf mit Luecke: kein zusaetzlicher Start', $sd['starts_gesamt'], 1);
    $pruef('Lauf mit Luecke: laengster nie groesser als die Tageslaufzeit',
           $sd['laengster_tag'] <= $sd['lauf_s_tag'] ? 1 : 0, 1);
    /* 1.0.20 (PW-1): eine lange Luecke ist keine Laufzeit. */
    $cfgl = array('an_w' => 20, 'trocken_w' => 0, 'ueberlast_w' => 0, 'dauerlauf_s' => 1800, 'starts_h' => 0, 'stale_s' => 300,
                  'sperren_ein' => 1, 'sperre_dauerlauf' => 1, 'quittung_noetig' => 1);
    $sl1 = array(); $tl = 8000000.0;
    $sl1 = pw_schritt(array('watt' => 300, 'tag' => '2026-09-01'), $cfgl, $sl1, $tl);
    $sl1 = pw_schritt(array('watt' => 300, 'tag' => '2026-09-01'), $cfgl, $sl1, $tl + 60);
    $sl1 = pw_schritt(array('watt' => null, 'tag' => '2026-09-01'), $cfgl, $sl1, $tl + 120);
    $sl1 = pw_schritt(array('watt' => 300, 'tag' => '2026-09-01'), $cfgl, $sl1, $tl + 10800);
    $pruef('Lange Luecke (PW-1): 3 h zaehlen nicht als Laufzeit', $sl1['lauf_s'], 0);
    $pruef('Lange Luecke (PW-1): kein Dauerlauf', $sl1['befund'], PW_OK);
    for ($m = 1; $m <= 31; $m++) {
        $sl1 = pw_schritt(array('watt' => 300, 'tag' => '2026-09-01'), $cfgl, $sl1, $tl + 10800 + 60 * $m);
    }
    $pruef('Lange Luecke (PW-1): laeuft sie danach gemessen durch, kommt der Dauerlauf', $sl1['befund'], PW_DAUERLAUF);
    $sl2 = array();
    $sl2 = pw_schritt(array('watt' => 300, 'tag' => '2026-09-01'), $cfgl, $sl2, $tl);
    $sl2 = pw_schritt(array('watt' => null, 'tag' => '2026-09-01'), $cfgl, $sl2, $tl + 60);
    $sl2 = pw_schritt(array('watt' => 300, 'tag' => '2026-09-01'), $cfgl, $sl2, $tl + 660);
    $pruef('Kurze Luecke (PW-1): 10 min zaehlen weiter mit', $sl2['lauf_s'], 660);

    /* Nach einem Lauf, der in der Luecke endete, zaehlt die Ruhefrist ab dem
     * letzten gesehenen Lauf - nicht ab dem Ende der Luecke. */
    $se = array(); $te = 8000000.0;
    $se = pw_schritt(array('watt' => 300, 'tag' => '2026-09-01'), $cfgk, $se, $te);
    $se = pw_schritt(array('watt' => 300, 'tag' => '2026-09-01'), $cfgk, $se, $te + 60);
    $se = pw_schritt(array('watt' => null, 'tag' => '2026-09-01'), $cfgk, $se, $te + 120);
    $se = pw_schritt(array('watt' => 0, 'tag' => '2026-09-01'), $cfgk, $se, $te + 3720);
    $pruef('Lauf endete in der Luecke: seit ist der letzte gesehene Lauf', $se['seit'], $te + 60);
    $pruef('Lauf endete in der Luecke: kein erfundener letzter Lauf', $se['letzter_lauf_s'], -1);

    /* ---- Der erste Wert ueberhaupt (B6, 1.0.4) ----
     * Bis 1.0.3 lief er bei stehender Pumpe in den Zweig "Lauf zu Ende":
     * laengster_tag = Sekunden seit Mitternacht, letzter_lauf_s = 0. */
    $sf = pw_schritt(array('watt' => 0, 'tag' => '2026-09-30', 'tagbeginn' => 9000000.0),
                     $cfgk, array(), 9000000.0 + 36000);
    $pruef('erster Wert, Pumpe steht: laengster Lauf heute 0, nicht die Uhrzeit', $sf['laengster_tag'], 0);
    $pruef('erster Wert, Pumpe steht: letzter Lauf -1 (noch nie)', $sf['letzter_lauf_s'], -1);
    $pruef('erster Wert, Pumpe steht: kein Start', $sf['starts_gesamt'], 0);
    /* GEGENPROBE: ein echtes Laufende setzt beide. */
    $sf = pw_schritt(array('watt' => 300, 'tag' => '2026-09-30', 'tagbeginn' => 9000000.0),
                     $cfgk, $sf, 9000000.0 + 36060);
    $sf = pw_schritt(array('watt' => 0, 'tag' => '2026-09-30', 'tagbeginn' => 9000000.0),
                     $cfgk, $sf, 9000000.0 + 36120);
    $pruef('GEGENPROBE echtes Laufende: letzter Lauf 60 s', $sf['letzter_lauf_s'], 60);
    $pruef('GEGENPROBE echtes Laufende: laengster Lauf heute 60 s', $sf['laengster_tag'], 60);

    /* ---- Mindestdauer der Ueberlast (1.0.27) ----
     *
     * Nachgebildet nach zwei Laeufen am Geraet (alarm.json, 20./21.11.2026):
     * Start, 900 W, ab 11 bzw. 13 s 1212 W fuer 22 bzw. 17 s, dann 900 W,
     * Laufende nach 36 s; Grenze 1092 W. Je Sekunde ein Messwert, ausser wo
     * "bei Aenderung" steht. Die 900 W sind angenommen, nicht gemessen. */
    $cfgu = array_merge($cfg, array('trocken_w' => 228, 'ueberlast_w' => 1092, 'starts_h' => 0,
                                    'stale_s' => 180, 'sperre_ueberlast' => 1));
    $ue_reihe = function ($cfgx, $punkte, $tag = '2026-11-21') {
        $t0 = 7000000.0;
        $s = pw_schritt(array('watt' => 1.5, 'tag' => $tag), $cfgx, array(), $t0 - 10);
        $alle = array();
        foreach ($punkte as $p) {
            $s = pw_schritt(array('watt' => $p[1], 'tag' => $tag), $cfgx, $s, $t0 + $p[0]);
            $alle[] = array($p[0], $s);
        }
        return $alle;
    };
    $ue_sek = function ($ab, $dauer, $ende, $luecke = -1) {
        $p = array();
        for ($t = 0; $t <= $ende; $t++) {
            $w = ($t >= $ende) ? 1.5 : (($t >= $ab && $t < $ab + $dauer) ? 1212 : 900);
            $p[] = array($t, $t === $luecke ? null : $w);
        }
        return $p;
    };
    $ue_erst = function ($alle) {
        foreach ($alle as $a) { if ($a[1]['befund'] === PW_UEBERLAST) { return $a[0]; } }
        return -1;
    };
    $ue_wechsel = function ($alle) {
        $n = 0;
        $vor = PW_OK;
        foreach ($alle as $a) {
            if ($a[1]['befund'] === PW_UEBERLAST && $vor !== PW_UEBERLAST) { $n++; }
            $vor = $a[1]['befund'];
        }
        return $n;
    };
    $ue_letzt = function ($alle) { $a = end($alle); return $a[1]; };
    $ue_meldung = function ($alle) {
        foreach ($alle as $a) { if (isset($a[1]['ueber_meldung'])) { return $a[1]['ueber_meldung']; } }
        return null;
    };

    $r = $ue_reihe($cfgu, $ue_sek(13, 17, 36));
    $pruef('Ueberlast ohne Mindestdauer: Befund mit dem ersten Wert ueber der Grenze', $ue_erst($r), 13);
    $pruef('Ueberlast ohne Mindestdauer: ein Alarm', $ue_wechsel($r), 1);
    $r = $ue_reihe(array_merge($cfgu, array('ueberlast_s' => 0)), $ue_sek(13, 17, 36));
    $pruef('Mindestdauer 0 heisst sofort', $ue_erst($r), 13);
    $pruef('Mindestdauer 0: die Ueberschreitung ist gezaehlt', $ue_letzt($r)['ueber_tag_n'], 1);
    $pruef('Mindestdauer 0: keine ohne Befund', $ue_letzt($r)['ueber_tag_kurz'], 0);
    $pruef('Mindestdauer 0: keine Protokollmeldung einer Spitze', $ue_meldung($r) === null ? 1 : 0, 1);

    $c30 = array_merge($cfgu, array('ueberlast_s' => 30));
    $r = $ue_reihe($c30, $ue_sek(13, 17, 36));
    $pruef('Spitze 17 s, Mindestdauer 30 s: kein Befund', $ue_wechsel($r), 0);
    $pruef('Spitze 17 s: keine Sperre', $ue_letzt($r)['sperre'], 0);
    $pruef('Spitze 17 s: gezaehlt als kuerzer als die Mindestdauer', $ue_letzt($r)['ueber_tag_kurz'], 1);
    $pruef('Spitze 17 s: Dauer aus den Zeitstempeln', $ue_letzt($r)['ueber_tag_s'], 17);
    $pruef('Spitze 17 s: ihre Spitze', $ue_letzt($r)['ueber_tag_w'], 1212);
    $um = $ue_meldung($r);
    $pruef('Spitze 17 s: eine Protokollmeldung am Laufende', $um === null ? -1 : $um['dauer_s'], 17);
    $pruef('Spitze 17 s: die Meldung nennt die Mindestdauer', $um === null ? -1 : $um['mindest_s'], 30);
    $r = $ue_reihe($c30, $ue_sek(11, 22, 36));
    $pruef('Spitze 22 s, Mindestdauer 30 s: kein Befund', $ue_wechsel($r), 0);
    $r = $ue_reihe(array_merge($cfgu, array('ueberlast_s' => 20)), $ue_sek(11, 22, 36));
    $pruef('Spitze 22 s, Mindestdauer 20 s: Befund nach 20 s', $ue_erst($r), 31);
    $r = $ue_reihe($c30, $ue_sek(12, 45, 70));
    $pruef('Ueberlast 45 s, Mindestdauer 30 s: Befund nach 30 s', $ue_erst($r), 42);
    $pruef('Ueberlast 45 s: ein Alarm', $ue_wechsel($r), 1);
    $pruef('Ueberlast 45 s: Sperre gesetzt', $ue_letzt($r)['sperre'], 1);
    $pruef('Ueberlast 45 s: nicht als kurz gezaehlt', $ue_letzt($r)['ueber_tag_kurz'], 0);
    $pruef('Ueberlast 45 s: laengste des Tages 45 s', $ue_letzt($r)['ueber_tag_s'], 45);

    $r = $ue_reihe($c30, array(array(0, 900), array(12, 1212), array(57, 900), array(70, 1.5)));
    $pruef('bei Aenderung, 45 s: Befund mit dem Wert, der das Ende zeigt', $ue_erst($r), 57);
    $pruef('bei Aenderung, 45 s: Beiwert ist die Spitze', $r[2][1]['beiwert'], 1212);
    $pruef('bei Aenderung, 45 s: danach wieder ok', $r[3][1]['befund'], PW_OK);
    $r = $ue_reihe($c30, array(array(0, 900), array(13, 1212), array(30, 900), array(36, 1.5)));
    $pruef('bei Aenderung, 17 s: kein Befund', $ue_wechsel($r), 0);
    $r = $ue_reihe($c30, array(array(0, 900), array(12, 1212), array(57, 1.5)));
    $pruef('Pumpe geht mit der Ueberschreitung aus: Befund', $ue_erst($r), 57);

    $r = $ue_reihe($c30, $ue_sek(12, 68, 90, 30));
    $pruef('Luecke ohne Messwert: die Dauer beginnt danach neu', $ue_erst($r), 61);
    $r = $ue_reihe($c30, $ue_sek(12, 14, 40, 26));
    $pruef('Luecke am Ende: Dauer nur bis zum letzten Messwert davor', $ue_letzt($r)['ueber_tag_s'], 13);
    $r = $ue_reihe($c30, array(array(0, 900), array(12, 1212), array(212, 1212), array(230, 1212),
                               array(231, 900), array(240, 1.5)));
    $pruef('Abstand laenger als stale_s: nicht durchgehend, kein Befund', $ue_wechsel($r), 0);
    $r = $ue_reihe($c30, array(array(0, 1300), array(5, 1300), array(9, 1300), array(10, 900), array(36, 1.5)));
    $pruef('Anlaufspitze vor 10 s Laufzeit: keine Ueberschreitung', $ue_letzt($r)['ueber_tag_n'], 0);
    $r = $ue_reihe($c30, $ue_sek(13, 17, 36));
    $sx = pw_schritt(array('watt' => 1.5, 'tag' => '2026-11-22'), $c30, $ue_letzt($r), 7000000.0 + 100);
    $pruef('neuer Tag: Ueberschreitungen von vorn', $sx['ueber_tag_n'], 0);
    $pruef('neuer Tag: laengste von vorn', $sx['ueber_tag_s'], 0);
    list($b, ) = pw_befund(array('laeuft' => 1, 'watt' => 1300), $c30, 60, array(), $j);
    $pruef('pw_befund ohne Dauer, Mindestdauer 30 s: kein Befund', $b, PW_OK);
    list($b, ) = pw_befund(array('laeuft' => 1, 'watt' => 1300), $c30, 60, array(), $j, null, null,
                           array('seit_s' => 30));
    $pruef('pw_befund nach 30 s Ueberschreitung: Ueberlast', $b, PW_UEBERLAST);

    /* ---- Leistung der letzten Laeufe (1.0.27) ---- */
    $r = $ue_reihe($cfgu, $ue_sek(13, 17, 36));
    $sx = $ue_letzt($r);
    $pruef('Laufstatistik: ein Lauf abgelegt', count($sx['laeufe']), 1);
    $pruef('Laufstatistik: Spitze 1212 W', $sx['laeufe'][0]['spitze'], 1212);
    $pruef('Laufstatistik: Median ueber die Laufzeit 900 W (19 s zu 17 s)', $sx['laeufe'][0]['median'], 900);
    $pruef('Laufstatistik: Laufzeit 36 s aus den Zeitstempeln', $sx['laeufe'][0]['s'], 36);
    $r = $ue_reihe($cfgu, array(array(0, 900), array(13, 1212), array(30, 900), array(36, 1.5)));
    $sx = $ue_letzt($r);
    $pruef('Laufstatistik bei Aenderung: Laufzeit 36 s aus vier Messwerten', $sx['laeufe'][0]['s'], 36);
    $pruef('Laufstatistik bei Aenderung: Median 900 W nach Zeitanteil, nicht nach Zahl der Werte', $sx['laeufe'][0]['median'], 900);
    $sx = array();
    for ($i = 0; $i < 25; $i++) {
        $sx = pw_schritt(array('watt' => 900, 'tag' => '2026-11-21'), $cfgu, $sx, 8000000.0 + $i * 100);
        $sx = pw_schritt(array('watt' => 1.5, 'tag' => '2026-11-21'), $cfgu, $sx, 8000000.0 + $i * 100 + 30);
    }
    $pruef('Laufstatistik: hoechstens 20 Laeufe', count($sx['laeufe']), 20);
    $seg = array();
    for ($i = 0; $i < 100; $i++) { $seg = pw_lauf_seg_dazu($seg, 800 + $i, 1); }
    $pruef('Laufstatistik: hoechstens 60 Wattwerte je Lauf', count($seg), 60);
    $pruef('Laufstatistik: dabei geht keine Sekunde verloren', array_sum(array_map(function ($x) { return $x[1]; }, $seg)), 100);
    $u = pw_leistung_urteil(array(array('median' => 900, 'spitze' => 1212), array('median' => 905, 'spitze' => 950),
                                  array('median' => 910, 'spitze' => 960)), 1092);
    $pruef('Urteil: typisch 905 W, eine Spitze ueber 1092 W - passt', $u['passt'] ? 1 : 0, 1);
    $pruef('Urteil: typisch ist der Median der Laeufe', $u['typisch'], 905);
    $u = pw_leistung_urteil(array(array('median' => 1000, 'spitze' => 1050)), 1092);
    $pruef('Urteil: typisch ueber 90 % der Grenze - passt nicht', $u['passt'] ? 1 : 0, 0);
    $u = pw_leistung_urteil(array(array('median' => 900, 'spitze' => 1212), array('median' => 900, 'spitze' => 1250),
                                  array('median' => 900, 'spitze' => 950)), 1092);
    $pruef('Urteil: Spitze in 2 von 3 Laeufen ueber der Grenze - passt nicht', $u['passt'] ? 1 : 0, 0);
    $u = pw_leistung_urteil(array(array('median' => 1500, 'spitze' => 1600)), 0);
    $pruef('Urteil: Grenze 0 (aus) - nichts zu vergleichen', $u['passt'] ? 1 : 0, 1);

    if ($ausgabe) {
        echo sprintf("\nPumpenwacht-Kern %s: %d Faelle geprueft, %d Fehlschlaege.\n",
                     PW_KERN, $n, $f);
    }
    return array($n, $f);
}

/* Nur beim direkten Aufruf. Wird die Datei eingebunden, passiert nichts. */
if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === realpath(__FILE__)) {
    list($n, $f) = pw_selbsttest(true);
    exit($f === 0 ? 0 : 1);
}
