<?php
/**
 * Pumpenwaechter - gemeinsame Bibliothek
 *
 * Die Rechnung steht in pw_regel.php (der Kern, ohne Netz, Datei und Uhr).
 * Hier steht alles andere: Pfade, Konfiguration mit Zweitschrift und
 * Selbstheilung, Zustand, Wortzeichen, MQTT ueber den Gateway-Relay,
 * Sprache, Vorlagen, Selbstpruefung. Kompatibel mit PHP 7.4 und 8.x.
 */

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
require_once __DIR__ . '/pw_regel.php';
/* Gemeinsame Sprachausgabe (Abschrift von Werkzeuge/gemeinsam/sprachausgabe.php, Nr. 36 b; seit 1.0.15 Stamm 1.2.1
 * mit weiteren Ausgabezielen, pw_mit_zielen(), Welle Mehrfach-Ziele).
 * Liegt neben dieser Datei; die Datei schuetzt sich selbst gegen doppeltes Laden. */
require_once __DIR__ . '/sprachausgabe.php';
require_once __DIR__ . '/meldung.php';     // Statusmeldungen an SignalBot (seit 1.0.29)
/* 1.0.25: Gemeinsames Sicherungsmodul (Abschrift von Werkzeuge/gemeinsam/sicherung.php, Auftrag des Hausherrn
 * 18.11.2026 "Ja, umbauen"): Einstellungen sichern und zurueckspielen nach pw_sicherung_beschreibung(). Liegt
 * neben dieser Datei und schuetzt sich gegen doppeltes Laden. */
require_once __DIR__ . '/sicherung.php';
require_once __DIR__ . '/schaubild.php';
require_once __DIR__ . '/haus_bereiche.php';     // gemeinsame Bereiche unter haus/ (seit 1.0.29, Regeln/07)
require_once __DIR__ . '/gesund.php';

/**
 * Die laufende Fassung des Plugins - aus EINER Quelle.
 *
 * Erste Wahl ist LBSystem::pluginversion(): sie liest die
 * plugindatabase.json, also das, was LoxBerry TATSAECHLICH installiert
 * hat. Rueckfallebene ist die VERSION-Zeile der plugin.cfg, und die wird
 * ZEILENWEISE gelesen - parse_ini_file scheitert an der ganzen Datei,
 * weil LoxBerry '#'-Kommentare schreibt (PHP kennt seit 7.0 nur ';')
 * und in der zweiten Zeile ein Ausrufezeichen steht. Gemessen in
 * MGiSmart, von dort uebernommen.
 *
 * Findet sich keine Quelle, bleibt sie LEER. Das ist die ehrliche
 * Antwort; eine geratene Nummer waere von einer echten nicht zu
 * unterscheiden.
 *
 * Bis 0.9.8 stand die Nummer als Konstante hier - und blieb beim Wechsel
 * auf 0.9.9 zurueck: die Sicherungsdatei trug "_fassung": "0.9.8".
 * Werkzeuge/fassung_setzen.py kennt drei .cfg und die README, von dieser
 * vierten Stelle wusste es nichts. Eine Nummer, die an zwei Stellen steht,
 * steht frueher oder spaeter verschieden.
 */
function pw_fassung()
{
    /* 21.11.2026 (Fassung im Titel, Entscheidung des Hausherrn): aus dem gemeinsamen Stueck fassung.php,
     * fuer alle Linien gleich - LBSystem::pluginversion(<ordner>), Plugin-Datenbank ueber den Ordnernamen,
     * plugin.cfg des entpackten Archivs; nichts gefunden: ''. */
    require_once __DIR__ . '/fassung.php';
    return plugin_fassung(__DIR__);
}

function pw_e($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function pw_x($s) { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_XML1, 'UTF-8'); }

/** Den LoxBerry-Wurzelordner ohne festen Systempfad bestimmen. */
if (!function_exists('lb_wurzel_ermitteln')) {
    function lb_wurzel_ermitteln()
    {
        $d = __DIR__;
        for ($i = 0; $i < 8; $i++) {
            if (is_dir($d . '/config/plugins') && is_dir($d . '/webfrontend')) {
                return $d;
            }
            $eltern = dirname($d);
            if ($eltern === $d) { break; }
            $d = $eltern;
        }
        return '';
    }
}

function pw_paths()
{
    static $p = null;
    if ($p !== null) { return $p; }
    $home = getenv('LBHOMEDIR');
    if (!$home || !is_dir($home)) {
        foreach (array(lb_wurzel_ermitteln(), '/home/loxberry/loxberry') as $k) {
            if (is_dir($k)) { $home = $k; break; }
        }
    }
    $home = $home ? $home : lb_wurzel_ermitteln();
    // Der Pluginordner ergibt sich aus dem Ablageort, nicht aus einem
    // festen Namen - bei einer Zweitinstallation hiesse er pumpenwacht_01.
    // Installiert liegt diese Datei unter html/plugins/<ordner>/ - der
    // Ordnername ist also das ELTERNVERZEICHNIS der Datei (wie Weissware).
    $dir = basename(__DIR__);
    if ($dir === '' || $dir === 'html' || $dir === 'htmlauth' || $dir === 'plugins') {
        $dir = getenv('LBPPLUGINDIR') ?: 'pumpenwacht';
    }
    $p = array(
        'home'      => $home,
        'plugin'    => $dir,
        'configdir' => $home . '/config/plugins/' . $dir,
        'config'    => $home . '/config/plugins/' . $dir . '/pumpenwacht.json',
        // Zweitschrift NEBEN dem Ordner, nicht darin: beim Update kopiert der
        // Installer config/ aus dem Archiv darueber (Hausmuster Weissware/Kodi).
        // Entfernt wird sie von uninstall/uninstall - sie traegt das
        // Aktionstoken, und LoxBerry raeumt nur den Ordner weg.
        'sicherung' => $home . '/config/plugins/' . $dir . '.backup.json',
        'datadir'   => $home . '/data/plugins/' . $dir,
        'stand'     => $home . '/data/plugins/' . $dir . '/stand.json',
        'tage'      => $home . '/data/plugins/' . $dir . '/tage.json',
        'sperre'    => $home . '/data/plugins/' . $dir . '/stand.lock',
        'logdir'    => $home . '/log/plugins/' . $dir,
        'log'       => $home . '/log/plugins/' . $dir . '/pumpenwacht.log',
        /* O12 (1.0.4): die beiden Dateien des Minutentakts. Das
         * Startprotokoll traegt die Fehlerausgabe des Zuhoerers, cron.err
         * die Neustartfehler (cron/cron.01min). */
        'startlog'  => $home . '/log/plugins/' . $dir . '/pumpenwacht_start.log',
        'cronerr'   => $home . '/log/plugins/' . $dir . '/cron.err',
        'general'   => $home . '/config/system/general.json',
    );
    return $p;
}

function pw_json_lesen($pfad)
{
    $roh = is_file($pfad) ? (string) @file_get_contents($pfad) : '';
    $d = json_decode($roh, true);
    return is_array($d) ? $d : array();
}

/**
 * Unteilbar schreiben; json_encode-false wird abgewiesen, nie geleert.
 *
 * Der Name der Zwischendatei traegt die Prozessnummer. Bis 0.9.7 hiess sie
 * fest "<pfad>.neu": zwei gleichzeitige Aufrufe oeffneten dieselbe Datei mit
 * Abschneiden und schrieben ineinander. Das rename() war unteilbar, der
 * INHALT nicht - genau der Fall, der bei einem Miniserver mit Wiederholungen
 * und einem Minutentakt daneben auftritt.
 */
function pw_json_schreiben($pfad, $daten, $rechte = 0664)
{
    $json = json_encode($daten, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) { return false; }
    /* Geschrieben wird ueber pw_datei_schreiben(): Rechte vor Inhalt, Laenge
     * geprueft, erst dann umbenannt (C9, 1.0.4). */
    return pw_datei_schreiben($pfad, $json, $rechte);
}

/**
 * Zustand, Tagesbilanz und Alarme: laesst sich der Datenordner nicht beschreiben, fuehrt der Ersatz von meld_merker_schreiben().
 * Gelesen wird ohne meld_merker_lesen(): das schreibt zurueck, und Oberflaeche und Endpunkt lesen ohne die Sperre des Zustands.
 */
function pw_zustand_lesen($pfad)
{
    clearstatcache();
    $ersatz = meld_merker_ersatz($pfad);
    $d = json_decode(is_file($ersatz) ? (string) @file_get_contents($ersatz) : '', true);
    return is_array($d) ? $d : pw_json_lesen($pfad);
}

function pw_zustand_schreiben($pfad, $daten)
{
    $json = json_encode($daten, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) { return false; }
    clearstatcache();
    $vorher = is_file(meld_merker_ersatz($pfad));
    $wo = meld_merker_schreiben($pfad, $json, 0664);
    if ($wo === 'ersatz' && !$vorher) {
        pw_log('WARNUNG: ' . $pfad . ' laesst sich nicht schreiben - gefuehrt wird so lange ' . meld_merker_ersatz($pfad)
               . '; bei einem Neustart des LoxBerry geht das verloren.');
    } elseif ($wo === 'daten' && $vorher) {
        pw_log($pfad . ' laesst sich wieder schreiben.');
    }
    return $wo !== '';
}

/** Eine Sperrdatei oeffnen, bei nur lesbarem Datenordner im Zwischenordner. */
function pw_sperrdatei($pfad)
{
    return @fopen($pfad, 'c') ?: @fopen(meld_merker_ersatz($pfad), 'c');
}

/* ==================================================================
 * Die EINE Positivliste zulaessiger Werte
 * ==================================================================
 *
 * Sie wird an drei Stellen benutzt: vom Speichern-Handler der Oberflaeche,
 * von der Sicherung beim Zurueckspielen und von der Selbstpruefung. Eine
 * zweite Wahrheit ueber zulaessige Werte gibt es nicht.
 *
 * Bis 0.9.7 pruefte nur das Formular. Die damalige Lesefunktion der Sicherung uebernahm den
 * Wert ungeprueft - gemessen 28.08.2026 gingen stale_s = -999 (das Plugin
 * wird blind), an_w = "kein wert" (stiller Rueckfall auf 20 W) und ein
 * mqtt_topic mit Zeilenumbruch (siehe pw_mqtt_publish) anstandslos durch.
 *
 * art: 'zahl' mit (min, max) | 'haken' 0/1 | 'text' mit Muster | 'wahl'
 */
function pw_grenzen()
{
    return array(
        'modell'             => array('art' => 'wahl', 'werte' => array('frei', '3-35', '3-45')),
        /* Der Name steht in der Wahlleiste und sonst nirgends - er geht in
         * kein Thema und in keine Adresse. Erlaubt ist deshalb viel; was
         * nicht erlaubt ist, sind Steuerzeichen und eine Laenge, die die
         * Leiste sprengt. */
        'name'               => array('art' => 'text', 'muster' => '#^[^\x00-\x1f]{0,40}$#u'),
        'art'                => array('art' => 'wahl', 'werte' => array('hauswasser', 'entwaesserung')),
        'ruht_s'             => array('art' => 'zahl', 'min' => 0, 'max' => 2678400),
        'quelle'             => array('art' => 'wahl', 'werte' => array('loxone', 'mqtt')),
        /* Das Thema darf ein # oder + tragen - es ist ein Abo-Muster, kein
         * Veroeffentlichungsziel. Gesaeubert wird es trotzdem: es geht als
         * Argument an mosquitto_sub.
         *
         * DAS TRENNZEICHEN IST EINE TILDE, NICHT DIE RAUTE. Alle anderen
         * Muster hier stehen zwischen Rauten - dieses kann es nicht, weil
         * die Raute IM Muster vorkommt. Mit '#...#' sah PHP das # in der
         * Zeichenklasse als Ende des Musters und meldete
         * 'Unknown modifier ]'; preg_match gab false zurueck, jedes Thema
         * galt als unzulaessig, und die Sicherung liess sich nicht mehr
         * zurueckspielen. Gefunden von Werkzeuge/sicherung_wirkung.py, nicht
         * beim Lesen. */
        'quelle_topic'       => array('art' => 'text', 'muster' => '~^[\w/\-+#]{0,128}$~'),
        'an_w'               => array('art' => 'zahl', 'min' => 1,  'max' => 5000),
        'trocken_w'          => array('art' => 'zahl', 'min' => 0,  'max' => 5000),
        'trocken_s'          => array('art' => 'zahl', 'min' => 5,  'max' => 3600),
        'ueberlast_w'        => array('art' => 'zahl', 'min' => 0,  'max' => 5000),
        /* 1.0.27: Mindestdauer der Ueberlast in GANZEN Sekunden (0 = sofort). */
        'ueberlast_s'        => array('art' => 'zahl', 'min' => 0,  'max' => 600, 'ganz' => true),
        'dauerlauf_s'        => array('art' => 'zahl', 'min' => 0,  'max' => 86400),
        'starts_h'           => array('art' => 'zahl', 'min' => 0,  'max' => 1000),
        'anlauf_s'           => array('art' => 'zahl', 'min' => 0,  'max' => 3600),
        'stale_s'            => array('art' => 'zahl', 'min' => 30, 'max' => 86400),
        'sperren_ein'        => array('art' => 'haken'),
        'sperre_trockenlauf' => array('art' => 'haken'),
        'sperre_dauerlauf'   => array('art' => 'haken'),
        'sperre_schaltspiel' => array('art' => 'haken'),
        'sperre_ueberlast'   => array('art' => 'haken'),
        'sperre_kein_anlauf' => array('art' => 'haken'),
        'sperre_ruht'        => array('art' => 'haken'),
        'quittung_noetig'    => array('art' => 'haken'),
        'mqtt_ein'           => array('art' => 'haken'),
        'mqtt_topic'         => array('art' => 'text', 'muster' => '#^[\w/\-]{1,64}$#'),
        /* Gruppe 5 / MQTT (1.0.14): die beiden Haken der Befehlsbruecke (Entwurf pw 3.3). */
        'befehle_mqtt_ein'     => array('art' => 'haken'),
        'befehle_mqtt_steuern' => array('art' => 'haken'),
        'aktionstoken'       => array('art' => 'text', 'muster' => '#^[0-9a-f]{0,64}$#'),
        'formgeheim'         => array('art' => 'text', 'muster' => '#^[0-9a-f]{0,64}$#'),
        /* c1 (Verbesserungsbau 30.09.2026): Alarm zusaetzlich ueber SignalBot.
         * Ordner leer = Vorgabe "signalbot"; die Rufnummer in DERSELBEN Form,
         * die SignalBot selbst verlangt (sonst antwortet er 400), leer = alle
         * dort freigegebenen; das Token in der Form, die SignalBot erzeugt
         * (48 Hex-Zeichen), mit Spielraum wie bei Intercom 2.2.15. */
        'signal_ein'         => array('art' => 'haken'),
        'signal_dringend'    => array('art' => 'haken'),
        'signal_ordner'      => array('art' => 'text', 'muster' => '#^([a-z0-9][a-z0-9_\-]{0,39})?$#'),
        'signal_token'       => array('art' => 'text', 'muster' => '#^[A-Za-z0-9_.\-]{0,128}$#'),
        'signal_an'          => array('art' => 'text', 'muster' => '#^(\+[0-9]{6,20})?$#'),
        /* Nr. 36 b (Stufe 2): Ansage bei Alarm - je Alarmart abwaehlbar. Der Block 'tts' steht
         * NICHT hier: er ist ein Feld und wird mit den Regeln der gemeinsamen Sprachausgabe
         * geprueft (pw_config_speichern(), pw_sicherung_beschreibung()). */
        'ansage_trockenlauf'        => array('art' => 'haken'),
        'ansage_ueberlast'          => array('art' => 'haken'),
        'ansage_dauerlauf'          => array('art' => 'haken'),
        'ansage_schaltspiel'        => array('art' => 'haken'),
        'ansage_kein_anlauf'        => array('art' => 'haken'),
        'ansage_still'              => array('art' => 'haken'),
        'ansage_ruht'               => array('art' => 'haken'),
    );
}

/**
 * Taugt der Wert ueberhaupt fuer diese Konfiguration?
 *
 * Die erste von zwei Wachen (REGELN_2, "Jeder Wert der Sicherungsdatei wird
 * geprueft, nicht nur der Schluessel"). Sie fragt nicht, ob der Wert fachlich
 * passt, sondern ob er als Wert taugt: kein Feld, kein Objekt, nicht
 * uferlos, keine Steuerzeichen. Ein Zeilenumbruch in einem Wert erzeugt in
 * einer zeilenorientierten Datei - und im UDP-Datagramm des MQTT-Gateways -
 * eine zusaetzliche Zeile.
 */
function pw_wert_taugt($v)
{
    if (is_array($v) || is_object($v) || is_null($v)) { return false; }
    if (is_bool($v)) { return true; }
    $s = (string) $v;
    if (strlen($s) > 4096) { return false; }
    return preg_match('/[\x00-\x08\x0A-\x1F\x7F]/', $s) !== 1;
}

/**
 * Die zweite Wache: ist der Wert fuer DIESEN Schluessel zulaessig?
 *
 * Rueckgabe: array(bereinigter Wert, '') oder array(null, 'Grund').
 * Der Grund ist ein Sprachschluessel mit Platzhaltern, damit der Aufrufer
 * ihn uebersetzen kann.
 */
function pw_wert_pruefen($schluessel, $wert)
{
    $g = pw_grenzen();
    if (!isset($g[$schluessel])) { return array(null, 'unbekannt'); }
    if (!pw_wert_taugt($wert)) { return array(null, 'untauglich'); }
    $r = $g[$schluessel];
    if ($r['art'] === 'zahl') {
        $s = str_replace(',', '.', trim((string) $wert));
        if ($s === '' || !is_numeric($s)) { return array(null, 'keine_zahl'); }
        $f = (float) $s;
        if (!is_finite($f) || $f < $r['min'] || $f > $r['max']) {
            return array(null, 'bereich:' . $r['min'] . ':' . $r['max']);
        }
        /* 1.0.27: wo die Grenze ganze Zahlen verlangt (ueberlast_s), wird 12,5
         * abgewiesen und gemeldet, nicht gerundet. */
        if (!empty($r['ganz'])) {
            if (floor($f) !== $f) { return array(null, 'ganz:' . $r['min'] . ':' . $r['max']); }
            return array((int) $f, '');
        }
        return array($f, '');
    }
    if ($r['art'] === 'haken') {
        $s = trim((string) $wert);
        if (!in_array($s, array('0', '1', '', 'true', 'false'), true)) {
            return array(null, 'kein_haken');
        }
        return array(($s === '1' || $s === 'true') ? 1 : 0, '');
    }
    if ($r['art'] === 'wahl') {
        $s = trim((string) $wert);
        if (!in_array($s, $r['werte'], true)) { return array(null, 'keine_wahl'); }
        return array($s, '');
    }
    // text
    $s = trim((string) $wert);
    if (!preg_match($r['muster'], $s)) { return array(null, 'muster'); }
    return array($s, '');
}

/** Vorgaben. Die Zahlen der Modelle stehen im Kern (pw_modelle, Datenblatt). */
function pw_vorgaben()
{
    return array(
        'modell'          => 'frei',
        /* Ohne Angabe ein Hauswasserwerk - das war bis 0.9.14 die einzige
         * Bauform, die pw_modelle() kannte. */
        'art'             => 'hauswasser',
        /* 0 = aus. Der Ruhebefund meldet erst, wenn jemand eine Frist
         * eintraegt; ein Waechter, der ungefragt Alarm gibt, wird
         * abgeschaltet. */
        'ruht_s'          => 0,
        /* Woher der Messwert kommt.
         *
         * 'loxone' ist die Vorgabe und bleibt es: neue Funktionen ab Werk
         * aus. Wer aktualisiert, aendert damit nichts an einer laufenden
         * Anlage - der Weg ueber den Virtuellen Ausgang arbeitet weiter.
         *
         * 'mqtt' laesst das Plugin den Zwischenzaehler unmittelbar am
         * Broker mithoeren. Der Umweg ueber den Miniserver faellt damit
         * weg, und Spannung, Strom und Frequenz kommen mit. */
        'quelle'          => 'loxone',
        'quelle_topic'    => '',
        'an_w'            => 20,
        'trocken_w'       => 0,
        'trocken_s'       => 30,
        'ueberlast_w'     => 0,
        /* 1.0.27: 0 = sofort, wie bis 1.0.26 - neue Funktionen ab Werk aus. Die
         * Modelltabelle traegt dafuer keine Vorgabe. */
        'ueberlast_s'     => 0,
        'dauerlauf_s'     => 1800,
        'starts_h'        => 25,
        // 0 = aus. Die Anlaufueberwachung braucht ein Anforderungssignal aus
        // Loxone (aktion=anforderung); ohne sie bleibt der Zweig aus.
        // Neue Funktionen ab Werk aus (REGELN_1, Abschnitt 5).
        'anlauf_s'        => 0,
        'sperren_ein'     => 0,
        'sperre_trockenlauf' => 1,
        'sperre_dauerlauf'   => 0,
        'sperre_schaltspiel' => 0,
        'sperre_ueberlast'   => 1,
        'sperre_kein_anlauf' => 1,
        'sperre_ruht'     => 1,
        'quittung_noetig' => 1,
        // Nach so vielen Sekunden ohne Anlieferung gilt der Zustand als
        // unbekannt (Befund "still") - der Ausfall des Zwischenzaehlers
        // darf nie wie eine ruhende Anlage aussehen.
        /* C8 (1.0.4, Entscheidung 4): 180 s = 3 x Minutentakt. Bis 1.0.3
         * stand hier 300 (5 x Takt). Ein vom Anwender eingetragener Wert
         * bleibt - die Vorgabe greift nur, wo keiner gespeichert ist. */
        'stale_s'         => 180,
        'mqtt_ein'        => 1,
        'mqtt_topic'      => 'pumpe',
        /* Gruppe 5 / MQTT (1.0.14): die beiden Haken der Befehlsbruecke, ab Werk aus (Entwurf pw 3.3,
         * ENTSCHEIDUNGEN Gruppe 5 Punkt 4): "Befehle ueber MQTT annehmen" (Messwert, Anforderung, Quittieren)
         * und der zweite Haken "Sperre ueber MQTT quittieren" - ohne ihn quittiert die Bruecke das Quittieren
         * mit "abgelehnt: zweiter Haken aus". Sie gelten fuer das Plugin, nicht je Pumpe. */
        'befehle_mqtt_ein'     => 0,
        'befehle_mqtt_steuern' => 0,
        'aktionstoken'    => '',
        /* Grundlage des Formularmerkmals. Steht bewusst NEBEN dem
         * Aktionstoken und nicht an seiner Stelle: das Aktionstoken geht in
         * jede Loxone-Adresse, dieses hier geht nirgendwohin. */
        'formgeheim'      => '',
        /* c1 (Verbesserungsbau 30.09.2026): ab Werk AUS (vb_RAHMEN, D-Punkte) -
         * eine eingerichtete Anlage verhaelt sich nach dem Update wie vorher. */
        'signal_ein'      => 0,
        'signal_dringend' => 0,
        'signal_ordner'   => 'signalbot',
        'signal_token'    => '',
        'signal_an'       => '',
        /* Nr. 36 b (Stufe 2), seit 1.0.16 ab Werk EIN: ansage_werk_block() gilt nur fuer einen nie gespeicherten Block; die Anlaesse sind an. */
        'ansage_trockenlauf' => 1,
        'ansage_ueberlast'   => 1,
        'ansage_dauerlauf'   => 1,
        'ansage_schaltspiel' => 1,
        'ansage_kein_anlauf' => 1,
        'ansage_still'       => 1,
        'ansage_ruht'        => 1,
        'tts'             => ansage_werk_block(),
        'ansage_regeln'   => ansage_regeln_vorgaben(),
        'ansage_token_herkunft' => array(),
        'meldung'         => meld_vorgaben(pw_meld_haken_vorgabe(), pw_meld_haken_vorgabe()),     // 1.0.29: Meldungen an SignalBot, ab Werk aus
        'schaubild'       => schaubild_vorgaben(),
    );
}

/**
 * Konfiguration mit Selbstheilung aus der Zweitschrift (Hausmuster).
 *
 * $erzeugen = false schaltet die Selbstheilung ab. Der UNANGEMELDETE
 * Endpunkt ruft sie so: bis 0.9.7 lief die Heilung dort VOR der
 * Tokenpruefung, und eine einzige tokenlose Anfrage stellte die
 * Konfiguration aus der Zweitschrift wieder her. Gemessen 28.08.2026 -
 * Antwort korrekt 403, Datei trotzdem geschrieben. Siehe REGELN_2,
 * "Der unangemeldete Endpunkt legt auch nichts AN".
 */
/** Welche Schluessel gehoeren nach OBEN, welche zur Pumpe? */
function pw_global_schluessel()
{
    /* Die Geheimnisse gelten fuer das Plugin, nicht fuer eine Pumpe - sie
     * stehen in den Adressen, die der Miniserver aufruft. Und mqtt_ein ist
     * der Schalter "veroeffentlicht dieses Plugin ueberhaupt"; unter welchem
     * Praefix, entscheidet die Pumpe. */
    /* Die SignalBot-Kopplung (c1) gilt fuer das Plugin, nicht fuer eine
     * Pumpe: EIN Bot, EIN Empfaenger; die Nachricht nennt die Pumpe. */
    /* Gruppe 5 / MQTT (1.0.14): die Haken der Befehlsbruecke gelten fuer das Plugin - die Bruecke hoert unter
     * dem Praefix der ersten Pumpe auf die Befehle ALLER Pumpen. */
    return array('aktionstoken', 'formgeheim', 'mqtt_ein', 'befehle_mqtt_ein', 'befehle_mqtt_steuern',
                 'signal_ein', 'signal_dringend', 'signal_ordner', 'signal_token', 'signal_an',
                 /* Nr. 36 b: die Ansage gilt fuer das Plugin; der Satz nennt die Pumpe. */
                 'tts', 'ansage_regeln', 'ansage_token_herkunft', 'ansage_trockenlauf', 'ansage_ueberlast', 'ansage_dauerlauf', 'ansage_schaltspiel', 'ansage_kein_anlauf', 'ansage_still', 'ansage_ruht',
                 /* 1.0.29: der Block 'meldung' des gemeinsamen Moduls gilt fuer das Plugin. */
                 'meldung', 'schaubild');
}

/** Die Werksvorgaben EINER Pumpe. */
function pw_vorgaben_pumpe()
{
    $global = array_flip(pw_global_schluessel());
    $p = array_diff_key(pw_vorgaben(), $global);
    /* Kennung und Name gibt es erst seit 1.0.0. */
    return array_merge(array('id' => 'pumpe', 'name' => ''), $p);
}

/**
 * Die Wanderung: aus einer flachen Konfiguration wird eine mit Pumpenliste.
 *
 * Sie ist ein FESTPUNKT - zweimal angewandt kommt dasselbe heraus. Das
 * prueft `pw10_wanderung.py` ausdruecklich nach, weil eine Wanderung, die
 * bei jedem Aufruf noch einmal wandert, den Zustand langsam zerlegt.
 *
 * Drei Faelle:
 *   - es gibt schon 'pumpen'  -> nur Kennungen und Namen auffuellen
 *   - es gibt alte flache Schluessel -> genau EINE Pumpe daraus bauen
 *   - es gibt gar nichts -> eine Pumpe mit Werksvorgaben
 *
 * Der dritte Fall weicht bewusst von der Skizze ab, die dort eine LEERE
 * Liste vorsah. Eine frische Installation ohne Pumpe waere eine Oberflaeche
 * ohne Inhalt; bis 0.9.14 gab es immer genau eine, und dabei bleibt es.
 */
function pw_wandern($d, $vorgaben_fuellen = true)
{
    $d = is_array($d) ? $d : array();
    $global = pw_global_schluessel();

    if (isset($d['pumpen']) && is_array($d['pumpen'])) {
        $liste = array_values($d['pumpen']);
    } else {
        /* Alles, was nicht global ist, gehoert der einen alten Pumpe. Ein
         * unbekannter Schluessel wandert MIT - er wird an anderer Stelle
         * beanstandet, aber hier nicht stillschweigend weggeworfen. */
        $eine = array_diff_key($d, array_flip($global));
        /* OHNE $vorgaben_fuellen bleibt die Pumpe SPARSAM. Sie bekommt nur
         * das, was eine Pumpe ueberhaupt ansprechbar macht: eine Kennung.
         *
         * Der Unterschied ist beim Zurueckspielen alles: eine Sicherung aus
         * 0.9.14 mit einem einzigen Schluessel wurde sonst zu einer Pumpe
         * mit ALLEN Werksvorgaben aufgefuellt - und die sahen danach aus
         * wie Werte, die in der Datei standen. Modell, Trockenlaufschwelle
         * und Sperren fielen still auf Werk zurueck. */
        $vp_id = pw_vorgaben_pumpe();
        $grund = $vorgaben_fuellen ? pw_vorgaben_pumpe()
                                   : array('id' => $vp_id['id']);
        $liste = $eine ? array(array_merge($grund, $eine)) : array($grund);
    }

    /* Kennungen: vorhandene behalten, fehlende vergeben, doppelte aufloesen. */
    $vergeben = array();
    foreach ($liste as $i => $p) {
        $id = isset($p['id']) ? preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $p['id'])) : '';
        if ($id === '' || isset($vergeben[$id])) {
            $id = 'pumpe' . ($i + 1);
            $n = 2;
            while (isset($vergeben[$id])) { $id = 'pumpe' . ($i + 1) . '_' . $n++; }
        }
        $vergeben[$id] = true;
        $liste[$i]['id'] = $id;
        /* Auch hier: nur auffuellen, wenn das ausdruecklich gewollt ist.
         * Ein erfundener leerer Name ueberschriebe beim Zurueckspielen den
         * Namen, den die Pumpe traegt - und die Datei hatte dazu gar nichts
         * gesagt. */
        if ($vorgaben_fuellen) {
            if (!isset($liste[$i]['name']) || trim((string) $liste[$i]['name']) === '') {
                $liste[$i]['name'] = '';
            }
            $liste[$i] = array_merge(pw_vorgaben_pumpe(), $liste[$i]);
        }
    }

    $neu = array();
    $vorg = pw_vorgaben();
    foreach ($global as $g) {
        if (array_key_exists($g, $d)) {
            $neu[$g] = $d[$g];
        } elseif ($vorgaben_fuellen) {
            $neu[$g] = $vorg[$g];
        }
        /* Ohne $vorgaben_fuellen bleibt ein nicht genannter globaler
         * Schluessel ABWESEND. Fuer eine Sicherungsdatei ist das der
         * Unterschied zwischen "die Datei sagt dazu nichts" und "die Datei
         * sagt: leer" - und der zweite Fall loescht ein Geheimnis. */
    }
    $neu['pumpen'] = $liste;
    /* 1.0.25 (Bauform des Hausherrn 15.11.2026, Regeln/05 "Modul 1.2.4"): die Lesefunktion sortiert nichts
     * aus. Ein Schluessel oben, der weder global noch die Pumpenliste ist (etwa von Hand eingetragen), bleibt
     * stehen; bis 1.0.24 fiel er hier still weg. Die Konfigurationslage nennt ihn als fremd
     * (pw_cfg_vervollstaendigen()), und das Zurueckspielen einer Sicherung entfernt ihn und nennt ihn mit
     * Namen (Sicherungsmodul, K_JETZT_ENTFERNT). In der flachen Form vor 1.0.0 gehoert alles Nicht-Globale
     * der einen Pumpe - dort bleibt es wie bisher. */
    if (isset($d['pumpen']) && is_array($d['pumpen'])) {
        foreach ($d as $k => $v) {
            if (!array_key_exists($k, $neu)) { $neu[$k] = $v; }
        }
    }
    return $neu;
}

/**
 * Das Gegenstueck zu pw_pumpe(): eine flache Sicht wieder auseinanderlegen.
 *
 * Der Handler bearbeitet eine flache Konfiguration - so, wie er es immer
 * getan hat - und gibt sie hier zurueck. Globales geht nach oben, alles
 * andere in die genannte Pumpe. Schluessel, die weder das eine noch das
 * andere sind, werden verworfen: sie kaemen aus einem Formular und haetten
 * die Positivliste ohnehin nicht bestanden.
 *
 * Ohne Kennung trifft es die erste Pumpe - dasselbe wie bei pw_pumpe().
 */
function pw_pumpe_zurueck($cfg, $flach, $id = null)
{
    $global = pw_global_schluessel();
    $vp = pw_vorgaben_pumpe();
    $liste = isset($cfg['pumpen']) && is_array($cfg['pumpen'])
           ? array_values($cfg['pumpen']) : array();
    if (!$liste) { $liste = array(pw_vorgaben_pumpe()); }

    $i = 0;
    if ($id !== null) {
        foreach ($liste as $k => $p) {
            if (isset($p['id']) && (string) $p['id'] === (string) $id) { $i = $k; break; }
        }
    }

    foreach ($global as $g) {
        if (array_key_exists($g, $flach)) { $cfg[$g] = $flach[$g]; }
    }
    foreach ($flach as $k => $v) {
        if (in_array($k, $global, true)) { continue; }
        if ($k === 'id' || $k === 'name' || array_key_exists($k, $vp)) {
            $liste[$i][$k] = $v;
        }
    }
    $cfg['pumpen'] = $liste;
    return $cfg;
}

/**
 * Eine Pumpe anlegen.
 *
 * Die Kennung wird aus der Zahl der vorhandenen gebildet und so lange
 * hochgezaehlt, bis sie frei ist - "pumpe2", "pumpe3". Sie dient zugleich
 * als MQTT-Praefix: sie ist eindeutig, und pw_praefixe_pruefen() vergleicht
 * ABSCHNITTE, so dass "pumpe" und "pumpe2" einander nicht verschlucken.
 *
 * Die neue Pumpe steht auf Quelle "loxone" ohne Quell-Thema - ab Werk aus.
 * Wer ihr das Thema der angesehenen Pumpe mitgaebe, haette sofort zwei
 * Pumpen auf demselben Zaehler, und beide zaehlten.
 *
 * Rueckgabe: die Kennung der neuen Pumpe, oder null bei Schreibfehler.
 */
function pw_pumpe_anlegen($cfg = null, $name = null)
{
    $cfg = $cfg === null ? pw_config() : $cfg;
    $ids = pw_pumpe_ids($cfg);
    $n = count($ids) + 1;
    $id = 'pumpe' . $n;
    while (in_array($id, $ids, true)) { $id = 'pumpe' . (++$n); }

    $neu = pw_vorgaben_pumpe();
    $neu['id'] = $id;
    $neu['name'] = $name === null || trim((string) $name) === ''
                 ? 'Pumpe ' . $n : trim((string) $name);
    $neu['mqtt_topic'] = $id;
    $neu['quelle'] = 'loxone';
    $neu['quelle_topic'] = '';

    if (!isset($cfg['pumpen']) || !is_array($cfg['pumpen'])) {
        $cfg['pumpen'] = array();
    }
    $cfg['pumpen'][] = $neu;
    if (!pw_config_speichern($cfg)) { return null; }
    pw_log('Pumpe angelegt: ' . $id . ' (' . $neu['name'] . ').');
    return $id;
}

/**
 * Eine Pumpe entfernen - samt ihrem Zustand und ihrer Tagesbilanz.
 *
 * DIE LETZTE BLEIBT. Ohne Pumpe waere die Oberflaeche leer, und die
 * Wanderung legte beim naechsten Lesen ohnehin wieder eine an - das Loeschen
 * saehe aus wie ein Zuruecksetzen auf Werkseinstellung.
 *
 * Zustand und Tagesbilanz gehen MIT. Bliebe der Unterbaum liegen, so erbte
 * eine spaeter mit derselben Kennung angelegte Pumpe fremde Zaehlerstaende.
 *
 * Rueckgabe: true, oder ein Grund als Zeichenkette.
 */
function pw_pumpe_entfernen($id, $cfg = null)
{
    $cfg = $cfg === null ? pw_config() : $cfg;
    $ids = pw_pumpe_ids($cfg);
    if (!in_array((string) $id, $ids, true)) { return 'unbekannt'; }
    if (count($ids) < 2) { return 'letzte'; }

    $liste = array();
    foreach ($cfg['pumpen'] as $p) {
        if (isset($p['id']) && (string) $p['id'] === (string) $id) { continue; }
        $liste[] = $p;
    }
    $cfg['pumpen'] = $liste;
    if (!pw_config_speichern($cfg)) { return 'speichern'; }

    /* Zustand und Tagesbilanz nachziehen. Ein Fehlschlag hier ist KEIN
     * Fehlschlag des Entfernens - die Pumpe ist fort, und ein liegen
     * gebliebener Unterbaum ist ein Schoenheitsfehler, kein Datenverlust.
     * Er wird protokolliert, damit er auffaellt. */
    $voll = pw_stand_voll();
    if (isset($voll['pumpen'][$id])) {
        unset($voll['pumpen'][$id]);
        if (!pw_stand_voll_speichern($voll)) {
            pw_log('Pumpe ' . $id . ' entfernt, ihr Zustand blieb liegen.');
        }
    }
    $tv = pw_tage_voll();
    if (isset($tv['pumpen'][$id])) {
        unset($tv['pumpen'][$id]);
        if (!pw_zustand_schreiben(pw_paths()['tage'], $tv)) {
            pw_log('Pumpe ' . $id . ' entfernt, ihre Tagesbilanz blieb liegen.');
        }
    }
    /* b1: ihr letzter Alarm geht mit - eine spaeter mit derselben Kennung
     * angelegte Pumpe erbte ihn sonst. */
    $ad = pw_zustand_lesen(pw_alarm_datei());
    if (isset($ad['pumpen'][$id])) {
        unset($ad['pumpen'][$id]);
        if (!pw_zustand_schreiben(pw_alarm_datei(), $ad)) {
            pw_log('Pumpe ' . $id . ' entfernt, ihr letzter Alarm blieb liegen.');
        }
    }
    /* Was an ihr gemeldet war, gehoert nicht der naechsten Pumpe mit dieser Kennung. */
    $ohne = function ($st) use ($id) {
        $st = is_array($st) ? $st : array();
        foreach (array('pumpen', 'aus', 'ab', 'bremse', 'z', 'g', 'o', 'w', 's') as $f) {
            foreach (isset($st[$f]) && is_array($st[$f]) ? array_keys($st[$f]) : array() as $s) {
                if (strpos('|' . $s . '|', '|' . $id . '|') !== false) { unset($st[$f][$s]); }
            }
            if (empty($st[$f])) { unset($st[$f]); }
        }
        return array($st, null);
    };
    foreach (array(pw_ansage_datei(), pw_signal_datei()) as $f) {
        $m = meld_merker_lesen($f);
        if ($m !== '') { meld_merker_schreiben($f, json_encode($ohne(json_decode($m, true))[0]), 0600); }
    }
    meld_stand_aendern($ohne, pw_ansage_k());
    ansage_stand_aendern($ohne, pw_ansage_k());
    pw_log('Pumpe entfernt: ' . $id . '.');
    return true;
}

/**
 * Waechter: hier gehoert die FLACHE Sicht einer Pumpe hin.
 *
 * Wer die volle Konfiguration uebergibt, bekommt sonst keine Fehlermeldung -
 * in der vollen Form gibt es kein trocken_w, und die Funktion nimmt ihre
 * Vorgabe. Genau so schrieb die Loxone-Vorlage Werksvorgaben in eine Datei,
 * die der Anwender in Config einliest.
 *
 * Repariert wird, nicht abgebrochen: diese Funktionen haengen am
 * unangemeldeten Endpunkt, und ein Absturz dort waere schlimmer als eine
 * falsche Zahl. Protokolliert wird trotzdem - eine stille Reparatur ist
 * das, was die Falle teuer macht.
 */
function pw_flach($cfg, $wer = '')
{
    if (is_array($cfg) && isset($cfg['pumpen'])) {
        pw_log('BAUFEHLER: ' . $wer . ' bekam die volle Konfiguration statt der '
             . 'flachen Sicht einer Pumpe - es wurde die erste genommen.');
        return pw_pumpe($cfg);
    }
    return $cfg;
}

/** Die Kennungen aller Pumpen, in ihrer Reihenfolge. */
function pw_pumpe_ids($cfg)
{
    $aus = array();
    foreach (isset($cfg['pumpen']) ? $cfg['pumpen'] : array() as $p) {
        if (isset($p['id'])) { $aus[] = (string) $p['id']; }
    }
    return $aus;
}

/**
 * Die FLACHE Sicht einer Pumpe - genau das, was der Rechenkern erwartet.
 *
 * Globales wird hineingemischt, damit eine Funktion, die bisher
 * $cfg['aktionstoken'] las, unveraendert weiterlaeuft. Ohne Kennung kommt
 * die erste Pumpe; das ist der Weg, auf dem alle bisherigen Aufrufstellen
 * ohne Aenderung weiterarbeiten.
 */
function pw_pumpe($cfg, $id = null)
{
    $liste = isset($cfg['pumpen']) && is_array($cfg['pumpen']) ? $cfg['pumpen'] : array();
    $gewaehlt = null;
    if ($id !== null) {
        foreach ($liste as $p) {
            if (isset($p['id']) && (string) $p['id'] === (string) $id) { $gewaehlt = $p; break; }
        }
    }
    if ($gewaehlt === null) { $gewaehlt = $liste ? $liste[0] : pw_vorgaben_pumpe(); }
    $oben = array();
    foreach (pw_global_schluessel() as $g) {
        if (array_key_exists($g, $cfg)) { $oben[$g] = $cfg[$g]; }
    }
    return array_merge(pw_vorgaben_pumpe(), $gewaehlt, $oben);
}

/**
 * Verschlucken sich zwei Themenpraefixe?
 *
 * Verglichen werden ABSCHNITTE, nicht Zeichenketten: "pumpe" und "pumpe2"
 * sind verschieden, "pumpe" und "pumpe/a" nicht. Wer hier auf strpos()
 * prueft, verbietet dem Anwender einen Namen, der nie kollidieren wuerde.
 *
 * Rueckgabe: Liste von Beanstandungen (leer = in Ordnung).
 */
function pw_praefixe_pruefen($cfg)
{
    $mangel = array();
    $liste = isset($cfg['pumpen']) ? $cfg['pumpen'] : array();
    $n = count($liste);
    for ($i = 0; $i < $n; $i++) {
        for ($j = $i + 1; $j < $n; $j++) {
            $a = trim((string) (isset($liste[$i]['mqtt_topic']) ? $liste[$i]['mqtt_topic'] : ''));
            $b = trim((string) (isset($liste[$j]['mqtt_topic']) ? $liste[$j]['mqtt_topic'] : ''));
            if ($a === '' || $b === '') { continue; }
            if ($a === $b || strpos($a . '/', $b . '/') === 0
                          || strpos($b . '/', $a . '/') === 0) {
                $mangel[] = $a . ' / ' . $b;
            }
        }
    }
    return $mangel;
}

/**
 * Traegt diese Datei ueberhaupt etwas?
 *
 * Nicht "ist sie leer?", sondern "laesst sie sich als JSON-Objekt mit
 * mindestens einem Schluessel lesen?". Der Unterschied ist gemessen
 * (Bestand-2026-09-18/klasse-A, Fall kaputt, 18.09.2026): eine
 * abgeschnittene pumpenwacht.json ist weder leer noch ein leeres Objekt und
 * ging bis 1.0.2 an der Selbstheilung vorbei. json_decode gab null,
 * pw_json_lesen() daraus ein leeres Feld, die Oberflaeche wuerfelte ein
 * neues Aktionstoken und schrieb es samt Zweitschrift - danach beantwortet
 * der Endpunkt jede Loxone-Adresse mit dem alten Token mit HTTP 403, und
 * zurueckrechnen laesst sich das Token nicht.
 *
 * Rueckgabe: die gelesenen Daten oder null, wenn die Datei nichts traegt.
 * Bauart: Sprachsteuerung 0.11.8 sp_inhalt_oder_null(), Intercom 2.2.11.
 */
function pw_inhalt_oder_null($pfad)
{
    if (!is_file($pfad)) { return null; }
    $roh = trim((string) @file_get_contents($pfad));
    if ($roh === '') { return null; }
    $d = json_decode($roh, true);
    if (!is_array($d) || $d === array()) { return null; }
    return $d;
}

/**
 * Steht in der Datei etwas, das der Rede wert ist?
 *
 * Kein Text heisst: gar nichts, ein leeres Objekt oder ein leeres Feld. Nur
 * eine solche Datei darf ersetzt werden, ohne dass ihr Inhalt vorher
 * beiseitegelegt wird. Alles andere kann ein Rest sein, aus dem sich das
 * Aktionstoken noch von Hand herauslesen laesst.
 *
 * Die Frage steht bewusst POSITIV (!==) da, wie im Vorbild Sprachsteuerung
 * 0.11.8: die verneinte Form ist die Zeichenfolge, nach der die
 * Bestandssuche nach Formentscheiden fahndet, und ein Bauteil darf nicht
 * tragen, wonach ein Werkzeug sucht (Regeln/02).
 */
function pw_datei_hat_text($pfad)
{
    if (!is_file($pfad)) { return false; }
    $rest = preg_replace('/\s+/', '', (string) @file_get_contents($pfad));
    return $rest !== '' && $rest !== '{}' && $rest !== '[]';
}

/**
 * Traegt diese Konfiguration das, was nur sie tragen kann?
 *
 * Das Aktionstoken. Es steht in JEDER Loxone-Adresse dieses Plugins; geht es
 * verloren, scheitern alle virtuellen Eingaenge im Miniserver. Alles andere
 * - Schwellen, Themen, Namen - laesst sich in der Oberflaeche noch einmal
 * eintragen.
 *
 * Eine Konfiguration OHNE Token gibt es auf keinem Weg der Oberflaeche:
 * index.php fuellt es beim ersten Seitenaufbau. Steht dort keines, ist die
 * Datei nicht aus einem gespeicherten Stand hervorgegangen - dann wird
 * geheilt statt gewuerfelt.
 */
function pw_config_hat_inhalt($c)
{
    return is_array($c) && $c !== array()
        && trim((string) (isset($c['aktionstoken']) ? $c['aktionstoken'] : '')) !== '';
}

/**
 * Fehlt dem neuen Stand etwas, das in der Zweitschrift steht?
 *
 * Verglichen wird, ob ein SCHLUESSEL fehlt, nicht ob ein Wert leer ist: eine
 * geleerte Pumpenliste waere ein gewolltes Loeschen und wird nachgezogen,
 * ein fehlender Schluessel dagegen heisst, der neue Stand ist gar nicht aus
 * dem gespeicherten hervorgegangen. Ein leeres Aktionstoken gibt es auf
 * keinem Weg der Oberflaeche und gilt deshalb als fehlend.
 *
 * Rueckgabe: die Namen der fehlenden Felder (leer = die Zweitschrift darf
 * erneuert werden).
 */
function pw_zweitschrift_fehlt($sicherung, array $neu, array $felder)
{
    $z = pw_inhalt_oder_null($sicherung);
    if ($z === null) { return array(); }
    $fehlt = array();
    foreach ($felder as $feld) {
        if (!array_key_exists($feld, $z)) { continue; }
        $hat_z = is_string($z[$feld]) ? (trim($z[$feld]) !== '') : !empty($z[$feld]);
        if (!$hat_z) { continue; }
        $hat_n = array_key_exists($feld, $neu)
               && (is_string($neu[$feld]) ? (trim($neu[$feld]) !== '') : true);
        if (!$hat_n) { $fehlt[] = $feld; }
    }
    return $fehlt;
}

/**
 * Die Zweitschrift erneuern - oder begruendet nicht.
 *
 * Eine Zweitschrift MIT Inhalt darf nie durch einen Stand OHNE Inhalt
 * ersetzt werden. Das Speichern selbst wird dadurch nicht verhindert, nur
 * der einzige Rueckweg nicht zerstoert; das Protokoll sagt es.
 * Bauart: Sprachsteuerung 0.11.8, Intercom 2.2.11 (17.09.2026).
 */
function pw_zweitschrift_ziehen($quelle, $ziel, array $neu, array $felder, $rechte = null)
{
    $fehlt = pw_zweitschrift_fehlt($ziel, $neu, $felder);
    if ($fehlt) {
        pw_log('WARNUNG: Die Zweitschrift bleibt unveraendert - der gespeicherte Stand '
             . 'traegt nicht, was dort steht (' . implode(', ', $fehlt) . '): ' . $ziel);
        return false;
    }
    /* Rechte VOR dem Inhalt (C9, 1.0.4): die Zweitschrift traegt das
     * Aktionstoken. Bis 1.0.3 stand hier copy() und danach chmod() - beim
     * ersten Anlegen stand das Token kurz mit den Rechten der Umask da. */
    return pw_datei_kopieren($quelle, $ziel, $rechte === null ? 0600 : $rechte);
}

function pw_config($erzeugen = true)
{
    $p = pw_paths();
    /* Geheilt wird nach INHALT, nicht nach Form.
     *
     * Bis 1.0.2 stand hier ein Vergleich der ROHEN Zeichenkette gegen leer
     * und gegen das leere Objekt. Eine abgeschnittene Datei ist weder das
     * eine noch das andere - sie kam nie in diesen Zweig, und die
     * Oberflaeche wuerfelte danach ein neues Aktionstoken. Gemessen am
     * 18.09.2026 (Bestand-2026-09-18/klasse-A, Faelle kaputt und leer):
     * Konfiguration UND Zweitschrift standen hinterher auf Werkseinstellung,
     * aus drei Pumpen war eine geworden. */
    if ($erzeugen && !pw_config_hat_inhalt(pw_inhalt_oder_null($p['config']))) {
        /* NACHSEHEN statt das @ arbeiten lassen.
         *
         * Das @ unterdrueckt die AUSGABE, nicht das EREIGNIS - ein eigener
         * Fehler-Aufnehmer sieht die Warnung trotzdem, und auf dem LoxBerry
         * stuende sie dann mitten in einer fremden Seite. Im Normalfall
         * (Verzeichnis da, Konfiguration fehlt) loesten hier alle drei
         * Zeilen eine aus; gemessen von Werkzeuge/rendern.py am
         * 08.09.2026.
         *
         * Dieselbe Klasse wie bei pw_json_schreiben() und pw_log(). Das @
         * bleibt fuer den unvorhergesehenen Fall stehen, aber es ist nicht
         * mehr der Normalweg. */
        if (!is_dir($p['configdir'])) { @mkdir($p['configdir'], 0775, true); }
        /* Was dastand, wird nicht weggeworfen: es kann ein Rest sein, aus
         * dem sich das Aktionstoken noch von Hand herauslesen laesst. Rechte
         * 0600, denn genau deshalb hebt man ihn auf. Nur bei Bedarf kopiert -
         * sonst schriebe jeder Seitenaufbau die Datei neu, solange die
         * Konfiguration kaputt ist. */
        $kaputt = $p['config'] . '.kaputt';
        if (pw_datei_hat_text($p['config'])
            && (!is_file($kaputt)
                || (string) @file_get_contents($kaputt)
                   !== (string) @file_get_contents($p['config']))) {
            pw_datei_kopieren($p['config'], $kaputt, 0600);
        }
        /* Geheilt wird NUR aus einer Zweitschrift, die selbst Inhalt traegt.
         * Ein Stand ohne Inhalt darf keinen anderen ersetzen - in keine der
         * beiden Richtungen. */
        if (pw_config_hat_inhalt(pw_inhalt_oder_null($p['sicherung']))
            && pw_datei_kopieren($p['sicherung'], $p['config'], 0600)) {
            pw_log('Die Konfiguration trug kein Aktionstoken und wurde aus der '
                 . 'Zweitschrift wiederhergestellt: ' . $p['sicherung']
                 . (is_file($kaputt)
                    ? ' (der vorherige Inhalt liegt unter ' . $kaputt . ')' : '') . '.');
        }
    }
    /* Gewandert wird bei JEDEM Lesen - nicht nur beim Schreiben. Sonst
     * haenge die Form davon ab, ob zufaellig einmal gespeichert wurde. */
    return pw_wandern(pw_json_lesen($p['config']));
}

function pw_config_speichern($cfg, $lade_behalten = true)
{
    $p = pw_paths();
    /* 1.0.29 (Lade-Beanstandungen, Regeln/05, Entscheidung des Hausherrn "Dateiwert behalten"): ein beim Laden
     * beanstandetes Feld (die Kennung einer Pumpe), das der neue Stand nicht geaendert hat, behaelt seinen gespeicherten
     * Wert. Nicht beim Zurueckspielen und nicht beim Knopf "Angezeigte Werte uebernehmen" ($lade_behalten = false). */
    if ($lade_behalten && is_array($cfg)) { $cfg = pw_lade_behalten($cfg); }
    /* Fail closed: faellt EIN Wert durch, wird gar nichts geschrieben -
     * nicht "den einen weglassen".
     *
     * Seit 1.0.0 ist 'pumpen' ein Feld von Feldern, und pw_wert_taugt()
     * weist Felder ab. Ohne diese Unterscheidung haette der Schutz die
     * eigene neue Form abgelehnt - stumm, denn er gibt nur false zurueck.
     * Gefunden von pw10_wanderung.py, bevor es jemand am Geraet gemerkt
     * haette.
     *
     * Lockerer wird der Schutz dadurch NICHT: in einer Pumpe muss weiterhin
     * jeder Wert ein Skalar sein, eine zweite Verschachtelungsstufe faellt
     * durch, und ein 'pumpen', das gar kein Feld ist, ebenso.
     *
     * Die Schleifenvariable heisst $pumpe und NICHT $p: $p ist in dieser
     * Funktion pw_paths(). Beim ersten Versuch hiess sie $p, ueberschrieb
     * die Pfade, und danach lief $p['config'] ins Leere - "Undefined array
     * key config", und gespeichert wurde nichts. */
    $pw_bekannt = pw_vorgaben();
    foreach ($cfg as $k => $v) {
        /* 1.0.25: ein fremder Schluessel oben kommt nur aus der Datei selbst (pw_wandern() laesst ihn stehen;
         * Formular und Sicherung koennen keinen bringen: pw_pumpe_zurueck() und das Sicherungsmodul nehmen nur
         * bekannte). Er wird geschrieben, wie er dastand - sonst scheiterte jedes Speichern an einem von Hand
         * eingetragenen Feld. */
        if ($k !== 'pumpen' && !array_key_exists($k, $pw_bekannt)) { continue; }
        if ($k === 'ansage_regeln' || $k === 'ansage_token_herkunft') {     // 1.0.16: Felder des Stamms, geprueft beim Lesen
            if (!is_array($v)) { return false; }
            continue;
        }
        if ($k === 'meldung') {     // 1.0.29: der Block des gemeinsamen Moduls meldung.php, fail closed
            if (meld_block_pruefen($v, pw_meld_anlaesse())) { return false; }
            continue;
        }
        if ($k === 'schaubild') {
            if (!schaubild_block_ok($v)) { return false; }
            continue;
        }
        if ($k === 'tts') {
            /* Nr. 36 b: ein Feld aus Einzelwerten (ansage_wert_pruefen() prueft die Werte). */
            if (!is_array($v)) { return false; }
            foreach ($v as $tk => $tv) {
                /* Welle Mehrfach-Ziele (1.0.15): die Liste der weiteren Ziele - je Ziel ein Feld aus Einzelwerten
                 * (geprueft hat sie ansage_ziele_pruefen() im Modul). Ohne diese Ausnahme schrieb das Speichern einen
                 * Block mit Zielen gar nicht (gemessen mz-Probe mzd2: S1-S3, Z4 "gut" abgewiesen). */
                if ($tk === 'ziele' && is_array($tv)) {
                    foreach ($tv as $tz) {
                        if (!is_array($tz)) { return false; }
                        foreach ($tz as $tzw) {
                            if (!pw_wert_taugt($tzw)) { return false; }
                        }
                    }
                    continue;
                }
                if (!pw_wert_taugt($tv)) { return false; }
            }
            continue;
        }
        if ($k === 'pumpen') {
            if (!is_array($v)) { return false; }
            foreach ($v as $pumpe) {
                if (!is_array($pumpe)) { return false; }
                foreach ($pumpe as $pv) {
                    if (!pw_wert_taugt($pv)) { return false; }
                }
            }
            continue;
        }
        if (!pw_wert_taugt($v)) { return false; }
    }
    if (!pw_json_schreiben($p['config'], $cfg, 0600)) { return false; }
    /* Die Zweitschrift traegt dasselbe Geheimnis wie die Konfiguration und
     * bekommt deshalb dieselben Rechte. Bis 0.9.7 entstand sie durch copy()
     * mit den Vorgaberechten des Systems - ueblicherweise 0644.
     *
     * Und sie wird NICHT erneuert, wenn der neue Stand das Aktionstoken
     * nicht traegt, das dort steht. Bis 1.0.2 war das eine unbedingte Kopie:
     * ein einziger Aufruf von pw_cfg_vervollstaendigen() mit einer nicht
     * lesbaren Konfiguration hat damit den einzigen Rueckweg ueberschrieben
     * (gemessen 18.09.2026, Fall wache). Gespeichert wird trotzdem - nur der
     * Rueckweg bleibt stehen, und das Protokoll sagt es. */
    pw_zweitschrift_ziehen($p['config'], $p['sicherung'], (array) $cfg,
                           array('aktionstoken'), 0600);
    return true;
}

/**
 * Die Konfiguration VERVOLLSTAENDIGEN, nicht nur beim Lesen ergaenzen.
 *
 * array_merge() beim Lesen macht "fehlt" von "steht auf dem Vorgabewert"
 * ununterscheidbar, und eine Umbenennung waere still. Diese Funktion
 * schreibt fehlende Schluessel EINMAL in die Datei und sagt es im Protokoll;
 * die Selbstpruefung zeigt danach "vollstaendig: 19 von 19".
 *
 * Rueckgabe: array(Konfiguration, fehlten[], fremd[]).
 */
/* ==================================================================
 * Lade-Beanstandungen (1.0.29; Regeln/05, Sicherungsmodul 1.3.0)
 *
 * pw_wandern() macht aus einer Kennung, die nicht passt, eine passende (sie steht in Eingangsnamen der Loxone-Vorlage
 * und im Dateinamen des Endpunktspeichers). Das bleibt - aber es wird gemeldet (Reiter Test rot, Seite gelb, einmal ins
 * Protokoll) und nie in die Datei zurueckgeschrieben.
 * ================================================================== */

/** Die rohen Werte der Konfigurationsdatei (ohne jede Normierung), null = keine lesbare Datei. Schreibt nichts. */
function pw_lade_roh()
{
    $d = pw_inhalt_oder_null(pw_paths()['config']);
    return is_array($d) ? $d : null;
}

/** Die Beschreibung fuer die Lade-Beanstandungen; geheim sind formgeheim, signal_token und die Sprechtoken
 *  (aktionstoken immer). $maskiert = false fuer Tabelle und Meldungen (die Seite maskiert bei der Ausgabe). */
function pw_lade_b($maskiert = true)
{
    $b = pw_sicherung_beschreibung();
    $b['geheim'] = array_merge(array('formgeheim', 'signal_token'), array_map(function ($n) { return 'tts.' . $n; }, ansage_geheim()));
    $b['e'] = $maskiert ? 'pw_e' : function ($s) { return (string) $s; };
    return $b;
}

/** Der verwendete Stand mit dem Sprachblock, wie er im Betrieb gilt (ein ungueltiger als 'aus'). */
function pw_lade_verwendet($cfg = null)
{
    if (!is_array($cfg)) { $cfg = pw_config(false); }
    if (is_array($cfg) && array_key_exists('tts', $cfg)) { $cfg['tts'] = pw_tts($cfg); }
    return $cfg;
}

/** Die Lade-Beanstandungen: rohe Dateiwerte gegen den verwendeten Stand ($cfg, sonst pw_config(false)). */
function pw_lade_beanstandungen($cfg = null, $maskiert = true)
{
    $d = pw_lade_roh();
    if ($d === null) { return array(); }
    return sicherung_lade_beanstandungen(pw_lade_b($maskiert), $d, pw_lade_verwendet($cfg));
}

/** Vor dem Schreiben: jedes beanstandete Feld, das $cfg nicht geaendert hat, bekommt seinen Dateiwert zurueck. */
function pw_lade_behalten(array $cfg)
{
    $d = pw_lade_roh();
    if ($d === null) { return $cfg; }
    $v = pw_lade_verwendet();
    list($cfg, ) = sicherung_lade_behalten($cfg, $d, $v, sicherung_lade_beanstandungen(pw_lade_b(false), $d, $v));
    return $cfg;
}

/** Einmal je Aenderung ins Protokoll (nur Namen und Gruende, nie Werte). */
function pw_lade_melden(array $beanst)
{
    $d = pw_paths()['datadir'];
    if ($d === '' || !is_dir($d)) { return; }
    if (sicherung_lade_melden_faellig($beanst, $d . '/lade_beanstandungen.merk')) {
        pw_log(sicherung_lade_protokollzeile($beanst));
    }
}

function pw_cfg_vervollstaendigen()
{
    $p = pw_paths();
    /* ZUERST die Selbstheilung anstossen. Diese Funktion liest die Datei
     * unmittelbar - sie muss das tun, denn nur die rohe Datei sagt, welcher
     * Schluessel FEHLT und welcher auf seinem Vorgabewert steht. Bis 1.0.2
     * ging sie damit an pw_config() und seiner Heilung vorbei: im
     * Aktualisierungsfall (Datei da, Inhalt nur ein leeres Objekt - der
     * Zustand jeder bestehenden Anlage nach einem Upgrade) hielt sie alle
     * Schluessel fuer fehlend und schrieb die Werksvorgaben, samt frisch
     * gewuerfeltem Token, ueber Konfiguration UND Zweitschrift. Gemessen am
     * 18.09.2026, Fall leer. Der Aufruf hier ist keine Zierde: ohne ihn ist
     * die Heilung auf dem Weg ueber die Oberflaeche wirkungslos. */
    pw_config();
    $roh = pw_json_lesen($p['config']);
    $fehlten = array();
    $fremd = array();
    /* Global und je Pumpe getrennt zaehlen. Ein Schluessel, der bei Pumpe 2
     * fehlt, ist etwas anderes als einer, der oben fehlt - und "19 von 19"
     * waere eine Zahl ohne Aussage, wenn sie beides vermengte. */
    $cfg = pw_wandern($roh);
    foreach (pw_global_schluessel() as $g) {
        if (!array_key_exists($g, $roh)) { $fehlten[] = $g; }
    }
    $vp = pw_vorgaben_pumpe();
    $alt_flach = !isset($roh['pumpen']);
    /* Die Schleifenvariable heisst $pumpe, NICHT $p: $p ist in dieser
     * Funktion pw_paths(). Ich habe genau diesen Fehler in derselben Runde
     * ZWEIMAL gemacht - hier und in pw_config_speichern(). Beide Male lief
     * danach $p['config'] ins Leere, beide Male hat ein Werkzeug es
     * gefunden und nicht ich. */
    foreach ($cfg['pumpen'] as $i => $pumpe) {
        $quelle = $alt_flach ? $roh : (isset($roh['pumpen'][$i]) ? $roh['pumpen'][$i] : array());
        foreach ($vp as $k => $v) {
            if (!array_key_exists($k, $quelle)) { $fehlten[] = $pumpe['id'] . '.' . $k; }
        }
        foreach ($quelle as $k => $v) {
            if (!array_key_exists($k, $vp) && !in_array($k, pw_global_schluessel(), true)) {
                $fremd[] = $pumpe['id'] . '.' . $k;
            }
        }
    }
    if (!$alt_flach) {
        foreach ($roh as $k => $v) {
            if ($k !== 'pumpen' && !in_array($k, pw_global_schluessel(), true)) {
                $fremd[] = $k;
            }
        }
    }
    /* Geschrieben wird nur ueber eine Datei, die entweder lesbar ist oder
     * nachweislich nichts traegt. Eine unlesbare Datei, fuer die es keine
     * Zweitschrift gibt, wird NICHT mit den Werksvorgaben ueberschrieben -
     * sie bleibt liegen, und daneben liegt ihr Inhalt als .kaputt. */
    if ($fehlten && is_file($p['config'])) {
        if (pw_inhalt_oder_null($p['config']) !== null
            || !pw_datei_hat_text($p['config'])) {
            if (pw_config_speichern($cfg)) {
                pw_log('Konfiguration vervollstaendigt: ' . implode(', ', $fehlten));
            }
        } else {
            pw_log('Die Konfiguration ist nicht lesbar und wurde NICHT '
                 . 'vervollstaendigt: ' . $p['config']);
        }
    }
    return array($cfg, $fehlten, $fremd);
}

/**
 * Die Kennung der ERSTEN Pumpe - der Ort, an den ein alter flacher Zustand
 * wandert. Faellt auf 'pumpe' zurueck, wenn noch keine Konfiguration da ist.
 */
function pw_erste_id()
{
    $ids = pw_pumpe_ids(pw_config(false));
    return $ids ? $ids[0] : 'pumpe';
}

/**
 * Einen Zustandsbaum wandern: flach -> nach Pumpen getrennt.
 *
 * Festpunkt: was schon 'pumpen' traegt, bleibt unangetastet. Ein flacher
 * Zustand landet VOLLSTAENDIG unter der ersten Pumpe - er traegt laufende
 * Zahlen, die sich nicht rekonstruieren lassen.
 */
function pw_zustand_wandern($d, $erste = null)
{
    $d = is_array($d) ? $d : array();
    if (isset($d['pumpen']) && is_array($d['pumpen'])) { return $d; }
    if (!$d) { return array('pumpen' => array()); }
    $erste = $erste === null ? pw_erste_id() : $erste;
    return array('pumpen' => array($erste => $d));
}

/** Der ganze Zustandsbaum, alle Pumpen. */
function pw_stand_voll()
{
    return pw_zustand_wandern(pw_zustand_lesen(pw_paths()['stand']));
}

function pw_stand_voll_speichern($voll)
{
    $p = pw_paths();
    $ok = pw_zustand_schreiben($p['stand'], $voll);
    if (!is_file(meld_merker_ersatz($p['stand']))) {
        foreach (array($p['tage'], pw_alarm_datei()) as $f) {
            if (is_file(meld_merker_ersatz($f))) { pw_zustand_schreiben($f, pw_zustand_lesen($f)); }
        }
    }
    return $ok;
}

/**
 * Der FLACHE Zustand einer Pumpe - genau das, was der Rechenkern erwartet.
 *
 * Eine Pumpe ohne Unterbaum bekommt einen LEEREN Zustand, nicht den einer
 * anderen. Das ist die Eigenschaft, auf die es ankommt: sonst zaehlten zwei
 * Pumpen auf denselben Zaehler, und niemand saehe es.
 */
function pw_stand($id = null)
{
    $voll = pw_stand_voll();
    $id = $id === null ? pw_erste_id() : $id;
    return isset($voll['pumpen'][$id]) && is_array($voll['pumpen'][$id])
         ? $voll['pumpen'][$id] : array();
}

/**
 * Den flachen Zustand einer Pumpe zurueckschreiben.
 *
 * Liest die ganze Datei, legt den eigenen Unterbaum hinein, schreibt sie
 * zurueck. Der Aufrufer haelt dabei die Sperre - dieselbe wie bisher, denn
 * es ist dieselbe Datei.
 */
function pw_stand_speichern($stand, $id = null)
{
    $voll = pw_stand_voll();
    $id = $id === null ? pw_erste_id() : $id;
    if (!isset($voll['pumpen']) || !is_array($voll['pumpen'])) {
        $voll['pumpen'] = array();
    }
    $voll['pumpen'][$id] = $stand;
    return pw_stand_voll_speichern($voll);
}

/* ==================================================================
 * Sperre um lesen-rechnen-schreiben
 * ==================================================================
 *
 * Bis 0.9.7 las der Endpunkt den Stand, rechnete und schrieb zurueck - ohne
 * jede Sperre. Zwei Anlieferungen, die denselben Ausgangsstand lesen: die
 * eine setzt eine Trockenlaufsperre, die andere loescht sie, weil sie den
 * alten Stand fortschreibt. Und weil das Protokoll nur beim WECHSEL
 * schreibt, steht dort "SPERRE gesetzt" und nichts ueber ihr Verschwinden.
 *
 * Nicht blockierend nach dem Hausmuster (fer_sperre): wer nicht drankommt,
 * geht kommentarlos wieder - der naechste Takt kommt ohnehin gleich.
 */
function pw_sperre_holen()
{
    $p = pw_paths();
    if (!is_dir($p['datadir'])) { @mkdir($p['datadir'], 0775, true); }
    $fh = pw_sperrdatei($p['sperre']);
    if (!$fh) {
        /* Bis 0.9.10 stand hier "return null" - und beide Aufrufer pruefen
         * nur auf === false. Bei null lief das ganze Lesen-Rechnen-Schreiben
         * OHNE Sperre durch.
         *
         * Seit 0.9.11 gab es hier dasselbe false wie bei einer belegten
         * Sperre - und genau das war der naechste Fehler (C5, 1.0.4): der
         * Takt las "eine Anlieferung schreibt gerade", endete mit rc=0 und
         * schickte GAR NICHTS, auch kein Lebenszeichen. Loxone behielt
         * status_ok=1 (gemessen, Pruefbericht code C5: 0 Datagramme).
         *
         * Jetzt: null heisst "nicht zu oeffnen", und BEIDE Aufrufer
         * unterscheiden es von false ("belegt"). Sie schreiben nichts, aber
         * das Lebenszeichen geht mit status_ok=0 hinaus. EINE Zeile im
         * Protokoll je Prozess, denn stumm bleiben darf das nicht. */
        static $gemeldet = false;
        if (!$gemeldet) {
            $gemeldet = true;
            pw_log('SPERRE nicht zu oeffnen: ' . $p['sperre']
                   . ' - weder im Datenordner noch im Zwischenordner.'
                   . ' Es wird NICHTS geschrieben, solange das so ist; nach Loxone geht status_ok=0.');
        }
        return null;
    }
    if (!@flock($fh, LOCK_EX | LOCK_NB)) { @fclose($fh); return false; }
    return $fh;
}

function pw_sperre_geben($fh)
{
    if (is_resource($fh)) { @flock($fh, LOCK_UN); @fclose($fh); }
}

/**
 * Einen Messwert verarbeiten - lesen, rechnen, schreiben, unter Sperre.
 *
 * $watt === null heisst "kein neuer Messwert" (der Minutentakt). Dann wird
 * der letzte bekannte Wert fortgeschrieben, solange er nicht veraltet ist -
 * und sonst faellt der Zustand auf "unbekannt", und GENAU DAS geht dann auch
 * hinaus. Bis 0.9.7 wirkte das Veralten nur beim Lesen; in Loxone stand
 * weiter laeuft=1, befund=0.
 *
 * Gerechnet, gesendet und geschrieben wird HIER - unter EINER Sperre und
 * in EINEM Schreibvorgang. Bis zur Messung vom 28.08.2026 gab
 * pw_publizieren() die Signatur nur zurueck, und allein der Minutentakt
 * schrieb sie in den Zustand; am Endpunkt war sie deshalb bei jedem Aufruf
 * leer, und der Doppelt-senden-Filter griff nie. Gemessen: Lauf 1 20
 * Themen, Lauf 2 mit demselben Wert wieder 20.
 *
 * Rueckgabe: array(neuer Stand|null, 'grund', versucht, gescheitert)
 */
function pw_verarbeiten($watt, $cfg, $jetzt = null, $quelle = 'endpunkt',
                        $erzwingen = false, $neben = array())
{
    $cfg = pw_flach($cfg, 'pw_verarbeiten');
    $jetzt = $jetzt === null ? time() : $jetzt;
    /* C7 (1.0.4): ein Wert, der keine Leistung sein kann - unter -5 W, NaN,
     * unendlich -, ist KEINE Messung. Bis 1.0.3 galt -50 W als "Pumpe steht"
     * mit status_ok=1, und 1e999 ging als "watt INF" nach Loxone. Die
     * Aufrufer pruefen selbst (Endpunkt 400, Zuhoerer zaehlt); diese Zeile
     * ist die Wache dahinter. */
    if ($watt !== null && !pw_watt_gueltig($watt)) {
        return array(null, 'watt', 0, 0);
    }
    /* Entscheidung 13: -5 W bis 0 W ist Messrauschen einer stehenden Pumpe
     * und gilt als 0 ("steht"); darunter ist es keine Messung (oben). */
    if ($watt !== null) {
        $watt = max(0.0, (float) str_replace(',', '.', trim((string) $watt)));
    }
    $fh = pw_sperre_holen();
    if ($fh === null) {
        /* C5 (1.0.4): weder Datenordner noch Zwischenordner beschreibbar -
         * nichts schreiben, aber das Lebenszeichen mit status_ok=0 schicken. */
        list($v, $f) = pw_lebenszeichen_stoerung($cfg, $jetzt);
        return array(null, 'datenordner', $v, $f);
    }
    if ($fh === false) { return array(null, 'belegt', 0, 0); }
    try {
        /* Die Kennung kommt aus der flachen Sicht - pw_pumpe() legt sie
         * hinein. Ohne sie schriebe jeder Durchlauf in die ERSTE Pumpe, und
         * zwei Pumpen zaehlten auf denselben Zaehler. */
        $pw_pid = isset($cfg['id']) ? (string) $cfg['id'] : null;
        $alt = pw_stand($pw_pid);
        $stale = (float) pw_zahl(isset($cfg['stale_s']) ? $cfg['stale_s'] : 180, 180.0);
        $letzte = min((float) $jetzt, pw_zahl(isset($alt['quelle_ts']) ? $alt['quelle_ts'] : 0, 0.0));     // auch nach einer zurueckgestellten Uhr

        if ($watt === null) {
            /* Kein neuer Messwert. Der letzte gilt weiter, solange er nicht
             * veraltet ist - damit laufen Laufzeit, Dauerlauf und
             * Trockenlauf auch dann weiter, wenn Loxone nur bei Aenderung
             * sendet. Ist er veraltet, wird NICHTS behauptet. */
            $frisch = ($letzte > 0 && ($jetzt - $letzte) <= $stale);
            $mess_watt = $frisch && isset($alt['watt']) ? $alt['watt'] : null;
        } else {
            $mess_watt = $watt;
        }

        $mess = array(
            'watt'      => $mess_watt,
            'tag'       => date('Y-m-d', (int) $jetzt),
            'tagbeginn' => (float) strtotime(date('Y-m-d', (int) $jetzt) . ' 00:00:00'),
        );
        $neu = pw_schritt($mess, $cfg, $alt, $jetzt);

        /* pw_schritt() baut den Zustand FRISCH auf und uebernimmt aus dem
         * alten nur, was es zum Rechnen braucht. Die Buchhaltung wird hier
         * hinweggerettet, wo beide Staende nebeneinanderliegen (seit
         * 28.08.2026). Seit 1.0.4 gehoeren dazu der Merker der zuletzt
         * gesendeten Werte (mqtt_letzte, mqtt_voll_ts, mqtt_praefix - B2/B3),
         * die Meldung "UDP-Eingang fehlt" (C6) und der Zeitpunkt des letzten
         * Minutentakts (takt_ts, B8). mqtt_sig aus 1.0.3 faellt weg. */
        foreach (array('wartung_ts', 'wartung_lauf_s', 'wartung_starts',
                       'status_zaehler', 'takt_ts', 'takt_ab',
                       'mqtt_letzte', 'mqtt_voll_ts', 'mqtt_praefix', 'mqtt_port_fehlt',
                       'volt', 'ampere', 'hertz', 'quelle_online') as $pw_bk) {
            if (isset($alt[$pw_bk])) { $neu[$pw_bk] = $alt[$pw_bk]; }
        }
        if ($quelle === 'takt') {
            /* takt_ab: seit wann der Minutentakt ohne Pause laeuft (pw_stumm()). */
            $pw_pause = $jetzt - pw_zahl(isset($alt['takt_ts']) ? $alt['takt_ts'] : 0, 0.0);
            if (empty($alt['takt_ab']) || $pw_pause < 0 || $pw_pause > 180) { $neu['takt_ab'] = (int) $jetzt; }
            $neu['takt_ts'] = (int) $jetzt;
        }

        /* Nebenwerte des MQTT-Weges. Sie kommen nur mit, wenn sie
         * mitgeschickt wurden - ein fehlender Wert loescht den bisherigen
         * NICHT. Der Shelly schickt in manchen Meldungen nur die Zaehler. */
        foreach (array($neben) as $pw_nb) {
            if (!is_array($pw_nb)) { continue; }
            foreach (array('volt', 'ampere', 'hertz', 'quelle_online') as $pw_k) {
                if (isset($pw_nb[$pw_k]) && $pw_nb[$pw_k] !== null) {
                    $neu[$pw_k] = $pw_nb[$pw_k];
                }
            }
        }
        if ($watt !== null) {
            $neu['watt'] = (float) $watt;
            $neu['quelle_ts'] = (float) $jetzt;
            $neu['anlieferungen'] = pw_anlieferung_merken(
                isset($alt['anlieferungen']) ? $alt['anlieferungen'] : array(), $jetzt);
        } else {
            $neu['watt'] = isset($alt['watt']) ? $alt['watt'] : null;
            $neu['quelle_ts'] = $letzte;
            /* Auch ohne neue Anlieferung wird die Liste ausgeduennt (0.9.11). */
            $neu['anlieferungen'] = pw_anlieferung_stutzen(
                isset($alt['anlieferungen']) ? $alt['anlieferungen'] : array(), $jetzt);
        }
        /* Einen abgeschlossenen Tag in die Bilanz legen und den Schluessel
         * wieder entfernen - er gehoert nicht in den laufenden Zustand. */
        if (isset($neu['vortag'])) {
            pw_tag_ablegen($neu['vortag'], isset($cfg['id']) ? $cfg['id'] : null);
            unset($neu['vortag']);
        }
        /* 1.0.27: kuerzere Ueberschreitungen der Ueberlast-Grenze als die Mindestdauer - EINE Zeile je Lauf,
         * am Laufende, mit der laengsten (pw_schritt, ueber_meldung). Der Schluessel gehoert nicht in den Zustand. */
        if (isset($neu['ueber_meldung'])) {
            $pw_um = (array) $neu['ueber_meldung'];
            $pw_umn = (int) pw_zahl(isset($pw_um['anzahl']) ? $pw_um['anzahl'] : 0, 0.0);
            pw_log(sprintf('Ueberlast-Spitze %d W fuer %d s, unter der Mindestdauer von %d s - kein Befund%s',
                           (int) round(pw_zahl(isset($pw_um['spitze_w']) ? $pw_um['spitze_w'] : 0, 0.0)),
                           (int) round(pw_zahl(isset($pw_um['dauer_s']) ? $pw_um['dauer_s'] : 0, 0.0)),
                           (int) round(pw_zahl(isset($pw_um['mindest_s']) ? $pw_um['mindest_s'] : 0, 0.0)),
                           $pw_umn > 1 ? sprintf(' (%d Spitzen in diesem Lauf, genannt die laengste)', $pw_umn) : ''));
            unset($neu['ueber_meldung']);
        }
        /* Protokoll: Befundwechsel und Sperren, wie bisher - und seit 0.9.8
         * auch das VERSCHWINDEN einer Sperre und ein Uhrsprung. */
        $alt_b = isset($alt['befund']) ? $alt['befund'] : '';
        if ($neu['befund'] !== $alt_b && $neu['befund'] !== PW_OK) {
            pw_log('Befund: ' . $neu['befund'] . ' (Beiwert ' . round($neu['beiwert'], 1)
                   . ', ' . ($mess_watt === null ? 'kein Messwert' : $mess_watt . ' W') . ')');
        }
        if (!empty($neu['sperre']) && empty($alt['sperre'])) {
            pw_log('SPERRE gesetzt: ' . $neu['sperrgrund']);
        }
        if (empty($neu['sperre']) && !empty($alt['sperre'])) {
            $pw_arten = pw_arten();
            pw_log(empty($pw_arten[pw_art($cfg)]['sperrt'])
                   ? 'Sperre aufgehoben (diese Pumpenart wird nie gesperrt).'
                   : 'Sperre aufgehoben (Befund unauffaellig, keine Quittungspflicht).');
        }
        if (!empty($neu['zeitsprung']) && empty($alt['zeitsprung'])) {
            pw_log('Zeitsprung erkannt: ' . (int) $neu['zeitsprung']
                   . ' Startzeitpunkt(e) liegen in der Zukunft. Die Schaltspielzaehlung '
                   . 'laesst sie aus, bis die Uhr sie eingeholt hat.');
        }
        /* Senden, BEVOR geschrieben wird - der Merker der gesendeten Werte
         * und der Zaehler gehoeren in denselben Schreibvorgang. */
        list($versucht, $fehl, $meta) = pw_publizieren($neu, $cfg, $jetzt, $erzwingen);
        $neu = array_merge($neu, $meta);
        if (!pw_stand_speichern($neu, $pw_pid)) { return array(null, 'speichern', $versucht, $fehl); }
        /* b1 (Verbesserungsbau 30.09.2026): den letzten Alarm festhalten -
         * noch unter derselben Sperre, nach dem gespeicherten Zustand. Ein
         * Fehlschlag hier ist kein Fehlschlag des Durchlaufs (Protokoll). */
        pw_alarm_merken($pw_pid === null ? pw_erste_id() : $pw_pid, $neu, $jetzt, $cfg);
        return array($neu, '', $versucht, $fehl);
    } finally {
        pw_sperre_geben($fh);
    }
}

/**
 * Den Zustand unter Sperre aendern und das Ergebnis veroeffentlichen.
 *
 * Fuer Quittieren, Anforderung und Wartung: sie liefern keinen Messwert,
 * aendern aber den Zustand - und wer den Zustand aendert, sendet auch. Ohne
 * das stuende in Loxone bis zum naechsten Minutentakt eine Sperre, die
 * gerade aufgehoben wurde.
 *
 * $aendern bekommt den alten Stand und gibt den neuen zurueck.
 */
function pw_zustand_aendern($aendern, $cfg, $erzwingen = true, $jetzt = null)
{
    $jetzt = $jetzt === null ? time() : $jetzt;
    $fh = pw_sperre_holen();
    if ($fh === null) {
        /* C5 (1.0.4): siehe pw_verarbeiten(). */
        list($v, $f) = pw_lebenszeichen_stoerung($cfg, $jetzt);
        return array(null, 'datenordner', $v, $f);
    }
    if ($fh === false) { return array(null, 'belegt', 0, 0); }
    try {
        $pw_pid = isset($cfg['id']) ? (string) $cfg['id'] : null;
        $neu = call_user_func($aendern, pw_stand($pw_pid));
        if (!is_array($neu)) { return array(null, 'speichern', 0, 0); }
        list($versucht, $fehl, $meta) = pw_publizieren($neu, $cfg, $jetzt, $erzwingen);
        $neu = array_merge($neu, $meta);
        unset($neu['mqtt_sig']);
        if (!pw_stand_speichern($neu, $pw_pid)) { return array(null, 'speichern', $versucht, $fehl); }
        return array($neu, '', $versucht, $fehl);
    } finally {
        pw_sperre_geben($fh);
    }
}

/**
 * Die Liste der Anlieferungen ausduennen, ohne eine neue einzutragen.
 *
 * Getrennt von pw_anlieferung_merken(), damit der Taktweg sie ebenfalls
 * kurz haelt - siehe dort.
 */
function pw_anlieferung_stutzen($liste, $jetzt, $hoechstens = 120)
{
    $aus = array();
    foreach ((array) $liste as $t) {
        $z = pw_zahl($t, 0.0);
        if ($z > 0 && ($jetzt - $z) <= 86400 && $z <= $jetzt + 1) { $aus[] = $z; }
    }
    if (count($aus) > $hoechstens) { $aus = array_slice($aus, -$hoechstens); }
    return $aus;
}

/** Die letzten Anlieferungszeitpunkte - Grundlage der Taktmessung. */
function pw_anlieferung_merken($liste, $jetzt, $hoechstens = 120)
{
    $out = array();
    foreach ((array) $liste as $t) {
        $t = pw_zahl($t, 0.0);
        if ($t > 0 && $t <= $jetzt && ($jetzt - $t) <= 86400) { $out[] = $t; }
    }
    $out[] = (float) $jetzt;
    sort($out);
    if (count($out) > $hoechstens) { $out = array_slice($out, -$hoechstens); }
    return $out;
}

/**
 * Wie liefert Loxone an - zyklisch oder bei Aenderung?
 *
 * Diese Frage laesst sich in Loxone Config nur muehsam beantworten, und eine
 * Zahl in einer Anleitung waere geraten. Deshalb misst das Plugin sie selbst
 * (REGELN_1: "statt einer Zahl in der Anleitung gehoert ein Knopf in die
 * Oberflaeche, der misst").
 *
 * Rueckgabe: anzahl, spanne_s, kuerzester, laengster, mittlerer (Median),
 * urteil ('zyklisch' | 'bei_aenderung' | 'zu_wenig').
 */
function pw_takt($stand = null)
{
    $stand = $stand === null ? pw_stand() : $stand;
    $l = array();
    foreach ((array) (isset($stand['anlieferungen']) ? $stand['anlieferungen'] : array()) as $t) {
        $t = pw_zahl($t, 0.0);
        if ($t > 0) { $l[] = $t; }
    }
    sort($l);
    $aus = array('anzahl' => count($l), 'spanne_s' => 0, 'kuerzester' => 0,
                 'laengster' => 0, 'mittlerer' => 0, 'urteil' => 'zu_wenig');
    if (count($l) < 5) { return $aus; }
    $abst = array();
    for ($i = 1; $i < count($l); $i++) { $abst[] = $l[$i] - $l[$i - 1]; }
    sort($abst);
    $aus['spanne_s']   = (int) round($l[count($l) - 1] - $l[0]);
    $aus['kuerzester'] = (int) round($abst[0]);
    $aus['laengster']  = (int) round($abst[count($abst) - 1]);
    $aus['mittlerer']  = (int) round($abst[intdiv(count($abst), 2)]);
    /* Das Urteil ist eine Faustregel, KEINE Messung - deshalb stehen die
     * drei Zahlen immer daneben, und der Anwender kann sie selbst lesen.
     * Zyklisch heisst: der laengste Abstand ist nicht wesentlich groesser
     * als der mittlere. */
    $m = max(1, $aus['mittlerer']);
    $aus['urteil'] = ($aus['laengster'] <= 2 * $m) ? 'zyklisch' : 'bei_aenderung';
    return $aus;
}

/* ---------------- Tagesbilanz ---------------- */

/**
 * Die Tageszahlen eines abgeschlossenen Tages ablegen, 60 Tage lang.
 *
 * Fuer eine Pumpe ist die Reihe ueber Wochen die eigentliche Auskunft: eine
 * Laufzeit, die langsam steigt, ist ein Mikroleck; eine Startzahl, die
 * steigt, ein wasserschlagendes Ventil.
 */
/** Die Tagesbilanz aller Pumpen, gewandert wie der Zustand. */
function pw_tage_voll()
{
    $d = pw_zustand_lesen(pw_paths()['tage']);
    if (isset($d['pumpen']) && is_array($d['pumpen'])) { return $d; }
    /* Alte Form: { "tage": [ ... ] } - sie gehoert der ersten Pumpe. */
    if (isset($d['tage']) && is_array($d['tage'])) {
        return array('pumpen' => array(pw_erste_id() => array('tage' => $d['tage'])));
    }
    return array('pumpen' => array());
}

function pw_tag_ablegen($vortag, $id = null, $hoechstens = 60)
{
    if (!is_array($vortag) || !isset($vortag['tag']) || $vortag['tag'] === '') { return false; }
    $p = pw_paths();
    $voll = pw_tage_voll();
    $id = $id === null ? pw_erste_id() : $id;
    $liste = isset($voll['pumpen'][$id]['tage']) && is_array($voll['pumpen'][$id]['tage'])
           ? $voll['pumpen'][$id]['tage'] : array();
    $ersetzt = false;
    foreach ($liste as $i => $e) {
        if (isset($e['tag']) && $e['tag'] === $vortag['tag']) {
            $liste[$i] = $vortag;
            $ersetzt = true;
            break;
        }
    }
    if (!$ersetzt) {
        $liste[] = $vortag;
        usort($liste, function ($a, $b) {
            return strcmp((string) $a['tag'], (string) $b['tag']);
        });
        if (count($liste) > $hoechstens) {
            $liste = array_slice($liste, -$hoechstens);
        }
    }
    $voll['pumpen'][$id] = array('tage' => $liste);
    return pw_zustand_schreiben($p['tage'], $voll);
}

function pw_tage($anzahl = 14, $id = null)
{
    $voll = pw_tage_voll();
    $id = $id === null ? pw_erste_id() : $id;
    $l = isset($voll['pumpen'][$id]['tage']) && is_array($voll['pumpen'][$id]['tage'])
       ? $voll['pumpen'][$id]['tage'] : array();
    return array_slice(array_reverse($l), 0, $anzahl);
}

function pw_vortag($gestern = null, $id = null)
{
    $l = pw_tage(1, $id);
    if (!$l) { return null; }
    $v = $l[0];
    /* Ohne Datumsangabe wie bisher: der juengste gespeicherte Tag. Mit
     * Datumsangabe wird geprueft, ob er wirklich gestern ist - solange der
     * Cron laeuft, wird taeglich ein Satz abgelegt und beides faellt
     * zusammen; nach einem Stillstand von Tagen nicht mehr. */
    if ($gestern !== null
        && (string) (isset($v['tag']) ? $v['tag'] : '') !== (string) $gestern) {
        return null;
    }
    return $v;
}

/* ---------------- Wartung ---------------- */

/**
 * Die Wartungsmarken setzen - unter der Sperre, ueber pw_zustand_aendern.
 *
 * Ohne die Sperre koennte ein Minutentakt dazwischenschreiben und die
 * Marke sofort wieder ueberschreiben. Und veroeffentlicht wird auch: die
 * Betriebsstunden gehen nach Loxone, und wer sie zurueckstellt, will das
 * dort sehen und nicht erst in einer Minute.
 */
function pw_wartung_setzen($cfg = null)
{
    $cfg = $cfg === null ? pw_pumpe(pw_config()) : $cfg;
    list($neu, ) = pw_zustand_aendern(function ($s) {
        $s['wartung_ts'] = time();
        $s['wartung_lauf_s'] = pw_zahl(isset($s['lauf_s_gesamt']) ? $s['lauf_s_gesamt'] : 0, 0.0);
        $s['wartung_starts'] = (int) pw_zahl(isset($s['starts_gesamt']) ? $s['starts_gesamt'] : 0, 0.0);
        return $s;
    }, $cfg);
    return $neu !== null;
}

function pw_wartung($stand = null)
{
    $s = $stand === null ? pw_stand() : $stand;
    $ges_s = pw_zahl(isset($s['lauf_s_gesamt']) ? $s['lauf_s_gesamt'] : 0, 0.0);
    $ges_n = (int) pw_zahl(isset($s['starts_gesamt']) ? $s['starts_gesamt'] : 0, 0.0);
    $ab_s  = pw_zahl(isset($s['wartung_lauf_s']) ? $s['wartung_lauf_s'] : 0, 0.0);
    $ab_n  = (int) pw_zahl(isset($s['wartung_starts']) ? $s['wartung_starts'] : 0, 0.0);
    return array(
        'gesamt_h'     => round($ges_s / 3600.0, 1),
        'gesamt_starts'=> $ges_n,
        'seit_h'       => round(max(0.0, $ges_s - $ab_s) / 3600.0, 1),
        'seit_starts'  => max(0, $ges_n - $ab_n),
        'wartung_ts'   => (int) pw_zahl(isset($s['wartung_ts']) ? $s['wartung_ts'] : 0, 0.0),
    );
}

/* ---------------- Protokoll ---------------- */

function pw_log($text)
{
    $p = pw_paths();
    /* Fragen statt anlegen - dieselbe Stelle wie in pw_json_schreiben(),
     * dort seit 0.9.11 behoben. Ein mkdir auf einen vorhandenen Ordner
     * meldet "File exists"; das @ unterdrueckt die ANZEIGE, ein eigener
     * Fehler-Aufnehmer sieht sie trotzdem. Hier fiel es nie auf, weil
     * pw_log() beim Rendern nicht lief - erst der Umbau auf mehrere Pumpen
     * hat die Zeile erreicht, und rendern.py hat sie sofort gemeldet. */
    if (!is_dir($p['logdir'])) { @mkdir($p['logdir'], 0775, true); }
    /* Kappung nach dem Hausmuster (fer_log, FerienFeiertage): ab 500 KiB
     * bleiben die letzten 200 Zeilen stehen. Ohne sie waechst die Datei
     * unbegrenzt - auf einem LoxBerry mit SD-Karte ist das kein
     * Schoenheitsfehler. */
    clearstatcache(true, $p['log']);
    if (is_file($p['log']) && filesize($p['log']) > 512000) {
        $rest = array_slice(file($p['log'], FILE_IGNORE_NEW_LINES) ?: array(), -200);
        @file_put_contents($p['log'], implode("\n", $rest) . "\n");
    }
    @file_put_contents($p['log'], '[' . date('Y-m-d H:i:s') . '] ' . $text . "\n", FILE_APPEND);
}

/* Der Name traegt "log_lesen", damit hausstandard_pruefen.py die Leseseite
 * erkennt - bis 0.9.7 hiess sie pw_log_ende(), und die Spalte "log" stand
 * deshalb auf einem Strich, obwohl geschrieben UND angezeigt wurde. Ein
 * Strich sieht aus wie eine Kleinigkeit. */
function pw_log_lesen($anzahl = 300)
{
    $p = pw_paths();
    /* is_file dazu (1.0.4): liegt an der Stelle ein Ordner, meldete file()
     * eine Warnung mitten in der Seite (gefunden bei der Probe zu O9). */
    if (!is_file($p['log']) || !is_readable($p['log'])) { return array(); }
    $z = file($p['log'], FILE_IGNORE_NEW_LINES) ?: array();
    return array_slice(array_reverse($z), 0, $anzahl);
}

/* ---------------- Wortzeichen ---------------- */

function pw_token_erzeugen() { return bin2hex(random_bytes(12)); }

/** fail-closed; hash_equals gegen Zeitmessung (Hausstandard). */
function pw_token_ok($cfg)
{
    $soll = isset($cfg['aktionstoken']) ? (string) $cfg['aktionstoken'] : '';
    /* Klasse 12 (Verbesserungsbau 30.09.2026): eine Liste ist kein Token. Bis
     * 1.0.5 machte (string) daraus "Array" samt PHP-Warnung vor dem 403 - mit
     * display_errors stand der Serverpfad in der Antwort, und der Code blieb
     * 200 (headers already sent). */
    $ist  = (isset($_GET['token']) && is_string($_GET['token'])) ? $_GET['token'] : '';
    if ($soll === '' || $ist === '') { return false; }
    return hash_equals($soll, $ist);
}

/* ==================================================================
 * Der Wachposten am Formular
 * ==================================================================
 *
 * Der angemeldete Bereich ist durch die Anmeldung des LoxBerry geschuetzt -
 * gegen eine fremde Seite schuetzt das nicht: der Browser schickt die
 * hinterlegten Zugangsdaten bei einer Anfrage von aussen mit.
 *
 * Bis 0.9.7 hatte dieses Plugin KEINEN Wachposten, obwohl der Kommentar ueber
 * dem Handlerblock einen zusicherte. Gemessen am 28.08.2026 an einem echten
 * Webserver: ein POST ohne jedes Merkmal hat das Protokoll geleert und die
 * vollstaendige Konfiguration SAMT AKTIONSTOKEN als Datei geliefert.
 *
 * Einen einzelnen Handler kann man beim Erweitern vergessen, einen
 * Wachposten am Eingang nicht.
 */
function pw_formtoken($cfg = null)
{
    if ($cfg === null) { $cfg = pw_pumpe(pw_config()); }
    /* Das Merkmal haengt an einem EIGENEN Geheimnis, nicht mehr am
     * Aktionstoken.
     *
     * Bis 0.9.10 stand hier hash_hmac(..., $cfg['aktionstoken']) - eine
     * reine Funktion des Aktionstokens. Dasselbe Aktionstoken steht aber in
     * JEDER Adresse, die der Miniserver aufruft, also alle paar Sekunden im
     * Klartext im LAN, ausserdem im Loxone-Projekt, in beiden erzeugten
     * Vorlagen und in der Sicherungsdatei. Der Wachposten schuetzte damit
     * gegen jeden, der den am breitesten gestreuten Wert des Plugins NICHT
     * kennt.
     *
     * Gemessen 31.08.2026 gegen einen laufenden Webserver: Merkmal aus dem
     * Aktionstoken nachgerechnet, POST damit -> HTTP 200 und die
     * vollstaendige Konfiguration samt Token als Download.
     *
     * Das Geheimnis geht nie hinaus: es steht in keiner Adresse, in keiner
     * Vorlage und wird auf der Seite nicht angezeigt. Fehlt es (alte
     * Konfiguration), faellt der Wachposten auf das Aktionstoken zurueck -
     * das ist der bisherige Stand und immer noch besser als gar nichts;
     * die Oberflaeche legt beim ersten Aufruf eines an. */
    $grund = isset($cfg['formgeheim']) ? (string) $cfg['formgeheim'] : '';
    if ($grund === '') {
        $grund = isset($cfg['aktionstoken']) ? (string) $cfg['aktionstoken'] : '';
    }
    if ($grund === '') { return ''; }
    return hash_hmac('sha256', 'formular-v1', $grund);
}

function pw_formtoken_ok($cfg = null)
{
    $soll = pw_formtoken($cfg);
    $ist = isset($_POST['fmt']) && is_string($_POST['fmt']) ? (string) $_POST['fmt'] : '';
    return ($soll !== '' && hash_equals($soll, $ist));
}

/* ---------------- MQTT (Regelweg) ---------------- */

/**
 * Zustand und FASSUNG des LoxBerry-MQTT-Gateways - EINE Funktion.
 *
 * Bis 0.9.7 lasen zwei Funktionen dieselbe Datei auf zwei verschiedenen
 * Wegen. REGELN_2 verlangt ausdruecklich, die Autostart-Pruefung auf
 * dieselbe Funktion zu ziehen; MGiSmart 1.1.3 macht es so
 * (mg_mqtt_gateway_info).
 *
 * Die Fassung steht als Mqtt.Gatewayversion in config/system/general.json
 * (ab Werk 1) und entscheidet, was der Anwender eintragen muss:
 *   V1  Das Abo wird von Hand eingetragen - ohne den Eintrag kommt am
 *       Miniserver nichts an. Das ist die haeufigste Fehlerursache ueberhaupt.
 *   V2  Das Gateway erkennt die Themengruppe selbst; in den Subscriptions
 *       werden nur noch die gewuenschten Datenpunkte angehakt.
 *
 * 'gefunden' = false heisst "nicht feststellbar" - dann wird KEINE der
 * beiden Fassungen behauptet.
 */
function pw_mqtt_gateway_info()
{
    /* Der Zwischenspeicher bekommt eine Verfallszeit.
     *
     * Bis 0.9.10 galt er prozessweit. Fuer die kurzlebigen Prozesse (Web,
     * Cron-Takt) ist das richtig; der Zuhoerer lebt aber bis zu 86400 s.
     * Aendert sich dort der UDP-Eingang des Gateways oder wird das Gateway
     * abgeschaltet, veroeffentlichte er bis zum geplanten Tagesende weiter
     * an den alten Port - und meldete dabei fehl = 0, weil ein fwrite auf
     * ein UDP-Datagramm immer gelingt. Die Wache des Zuhoerers half nicht:
     * sie beobachtet pumpenwacht.json, nicht general.json. */
    static $m = null;
    static $bis = 0;
    if ($m !== null && time() < $bis) { return $m; }
    $bis = time() + 60;
    $p = pw_paths();
    $m = array('gefunden' => false, 'udpport' => 0, 'autostart' => false, 'fassung' => 0);
    if (!is_file($p['general'])) { return $m; }
    $d = json_decode((string) @file_get_contents($p['general']), true);
    if (!is_array($d)) { return $m; }
    $ab = null;
    foreach (array('Mqtt', 'mqtt') as $k) {
        if (isset($d[$k]) && is_array($d[$k])) { $ab = $d[$k]; break; }
    }
    if ($ab === null) { return $m; }
    $m['gefunden'] = true;
    $m['udpport'] = isset($ab['Udpinport']) ? (int) $ab['Udpinport'] : 0;
    // NICHT 'Autostart' - den Schluessel gibt es nicht (Fehlerklasse ACTiKamera 1.9.2).
    $m['autostart'] = gesund_autostart(isset($ab['Gatewayautostart']) ? $ab['Gatewayautostart'] : null);
    foreach (array('Gatewayversion', 'gatewayversion') as $sl) {
        if (isset($ab[$sl]) && (string) $ab[$sl] !== '') { $m['fassung'] = (int) $ab[$sl]; break; }
    }
    return $m;
}

/* pw_mqtt_zustand() gab es bis 0.9.7 als zweiten Leser derselben Datei. Sie
 * ist ersatzlos entfallen, nicht als Alias stehengeblieben: ein Helfer, den
 * niemand ruft, ist ein Zweig, den kein Fall erreicht - und beim naechsten
 * Lesen fragt sich jemand, welcher der beiden Leser der richtige ist. */
function pw_gateway_fassung() { $m = pw_mqtt_gateway_info(); return $m['fassung']; }

/** Zeilenumbrueche und Tabulatoren zerlegen den Gateway-UDP-Weg (Hausstandard). */
function pw_mqtt_wert_saeubern($v)
{
    $w = str_replace(array("\r\n", "\r", "\n", "\t"), ' ', (string) $v);
    return trim(preg_replace('/ {2,}/', ' ', $w));
}

/**
 * Das Thema saeubern - an EINER Stelle, und die ist hier.
 *
 * Bis 0.9.7 saeuberte nur der Speichern-Handler der Oberflaeche. Ueber eine
 * zurueckgespielte Sicherung ging ein Thema mit Zeilenumbruch durch, und das
 * UDP-Datagramm des Gateways enthielt danach drei Zeilen statt einer -
 * gemessen am 28.08.2026 mit einem echten UDP-Horcher:
 *
 *     publish pumpe/x
 *     steuerung/pumpe/schalten 1
 *     q/laeuft 1
 *
 * Die mittlere ist ein vollwertiger publish-Befehl auf ein frei gewaehltes
 * Thema. Wer eine Wache fuer die eine Haelfte einer Zeile baut, baut sie fuer
 * die andere gleich mit (REGELN_2).
 */
function pw_mqtt_thema_saeubern($t)
{
    $s = preg_replace('#[^\w/\-]#', '', (string) $t);
    $s = trim((string) $s, '/');
    return $s !== '' ? substr($s, 0, 64) : 'pumpe';
}

function pw_mqtt_thema($cfg = null)
{
    $cfg = $cfg === null ? pw_pumpe(pw_config()) : $cfg;
    return pw_mqtt_thema_saeubern(isset($cfg['mqtt_topic']) ? $cfg['mqtt_topic'] : 'pumpe');
}

/**
 * Ueber den UDP-Eingang des Gateways veroeffentlichen.
 *
 * OHNE socket_create(). Die Erweiterung sockets ist auf einem LoxBerry nicht
 * zugesichert, und ein fehlendes socket_create() ist KEIN abfangbarer
 * Fehler, sondern ein toedlicher: "Call to undefined function". Das @ davor
 * hilft nicht.
 *
 * Gemessen am 28.08.2026: derselbe Endpunktaufruf antwortete ohne die
 * Erweiterung mit HTTP 500 und 0 Byte, mit ihr mit OK=1. Ein Virtueller
 * Ausgang wertet die Antwort nicht aus - der Ausfall waere still, und zwar
 * auf dem Weg, der die Messwerte traegt.
 *
 * stream_socket_client() gehoert zum Kern und tut dasselbe (REGELN_2,
 * "socket_* nur mit php-sockets in dpkg/apt - besser gar nicht").
 *
 * Rueckgabe: array(versucht, gescheitert) - der Aufrufer zaehlt beides, und
 * die Schlussmeldung nennt beides getrennt.
 */
function pw_mqtt_publish($paare, $cfg = null, $folge = null)
{
    $cfg = $cfg === null ? pw_pumpe(pw_config()) : $cfg;
    if (empty($cfg['mqtt_ein'])) { return array(0, 0, null); }
    /* $folge: die Reihenfolge der Datagramme, Wiederholungen erlaubt (B2/B3,
     * 1.0.4 - die Alarmwege gehen im Alarm mehrfach hinaus). Ohne Angabe
     * einmal jedes Paar. Eine leere Nutzlast geht nie hinaus: mit retain
     * loeschte sie das Thema (Entscheidung 3). */
    if ($folge === null) { $folge = array_keys($paare); }
    $liste = array();
    foreach ($folge as $k) {
        if (array_key_exists($k, $paare) && $paare[$k] !== null && $paare[$k] !== '') { $liste[] = $k; }
    }
    $m = pw_mqtt_gateway_info();
    if (!$m['udpport']) {
        /* C6 (1.0.4): ohne UDP-Eingang kommt NICHTS an - das ist ein
         * Fehlschlag, kein "0 gesendet, 0 gescheitert". Bis 1.0.3 meldete
         * der Takt hier Erfolg (rc=0, keine Protokollzeile). Die Meldung je
         * Wechsel schreibt pw_publizieren(). */
        return array(0, count($liste), null);
    }
    $topic = pw_mqtt_thema($cfg);
    $fp = @stream_socket_client('udp://127.0.0.1:' . (int) $m['udpport'],
                                $errno, $errstr, 2);
    if (!$fp) { return array(0, count($liste), null); }
    @stream_set_timeout($fp, 2);
    /* B1 (1.0.4, Entscheidung 3): Zustaende retained - ueber den UDP-Eingang
     * des Gateways mit dem Befehl "retain" statt "publish" (Regeln/07). */
    $retain = array_flip(pw_retain_liste());
    $versucht = 0; $fehl = 0; $gesendet = array();
    foreach ($liste as $i => $k) {
        /* 5 ms zwischen zwei Datagrammen (B3, Hausmass Fensterbilanz 0.12.9,
         * BatterieBMS 0.9.21): ein Stoss ohne Pause kam am Geraet zu 0-7 %
         * an (Regeln/07). */
        if ($i > 0) { usleep(PW_UDP_PAUSE_US); }
        $msg = (isset($retain[$k]) ? 'retain ' : 'publish ') . $topic . '/'
             . pw_mqtt_wert_saeubern($k) . ' ' . pw_mqtt_wert_saeubern($paare[$k]);
        $versucht++;
        $n = @fwrite($fp, $msg);
        if (!is_int($n) || $n < strlen($msg)) { $fehl++; } else { $gesendet[$k] = true; }
    }
    @fclose($fp);
    return array($versucht, $fehl, array_keys($gesendet));
}

/**
 * Welche Themen sind retained? (B1, 1.0.4, Entscheidung 3 und 12)
 *
 * Zustaende retained: laeuft, befund, sperre, sperrgrund, quittung und die
 * Anwesenheit der Quelle. Nie retained: Messwerte mit Zeitbezug (watt,
 * volt, ampere, hertz, beiwert, lauf_s, ruht_s, letzter_lauf_s), Tageswerte
 * (*_tag, *_vortag), betrieb_h, zeitsprung und das Lebenszeichen samt
 * status_ok (Regeln/07: nie retained - ein zurueckbehaltenes ok=1 bliebe
 * nach dem Tod des Plugins stehen). EINE Liste fuer Sender, Oberflaeche und
 * Deinstallation.
 */
function pw_retain_liste()
{
    return array('laeuft', 'befund', 'sperre', 'sperrgrund', 'quittung', 'quelle_online');
}

/**
 * Die Alarmwege - sie gehen in JEDEM Durchgang hinaus, geaendert oder nicht
 * (B2/B3, 1.0.4). Zusammen mit status_ok aus dem Lebenszeichen tragen sie
 * den Alarm; laeuft=-1/befund=5 beim Ausfall der Messquelle (Entscheidung 12)
 * gehoert dazu. Bis 1.0.3 hing die Wiederholung an einem Nebeneffekt
 * (lauf_s/ruht_s in der Signatur), und der Uebergang auf "unbekannt" ging
 * genau EINMAL hinaus (Pruefbericht mqtt B2).
 */
function pw_alarm_themen()
{
    return array('laeuft', 'befund', 'sperre');
}

/**
 * Werte, die sich in jedem Takt aendern. Sie stehen NICHT im Vergleich
 * "hat sich etwas geaendert?" (sonst ginge wie bis 1.0.3 jeder Takt voll
 * hinaus - Pruefbericht mqtt B3: 25 von 25 je Takt und je Anlieferung),
 * sondern gehen mit, wenn ohnehin gesendet wird, und im Vollversand.
 */
function pw_zeit_themen()
{
    return array('lauf_s', 'ruht_s', 'lauf_s_tag', 'beiwert', 'betrieb_h', 'volt', 'ampere', 'hertz');
}

/* Vollversand alle 30 min (Regeln/07 Z. 97), Pause zwischen zwei Datagrammen
 * (B3), und wie oft die Alarmwege im Alarm je Durchgang hinausgehen. Die
 * Wiederholung ist gegen Verlust am UDP-Eingang gebaut (am Geraet 17-70 %):
 * im Pruefstand des mqtt-Pruefers kam der Uebergang auf "unbekannt" bei 70 %
 * Verlust sonst in einem Teil der Laeufe nie an. */
if (!defined('PW_VOLLVERSAND_S')) { define('PW_VOLLVERSAND_S', 1800); }
if (!defined('PW_UDP_PAUSE_US')) { define('PW_UDP_PAUSE_US', 5000); }
if (!defined('PW_ALARM_WIEDERHOLUNG')) { define('PW_ALARM_WIEDERHOLUNG', 3); }

/**
 * Veroeffentlichen: Alarmwege immer, der Rest bei Aenderung, alles alle 30 min.
 *
 * Bis 1.0.3 stand hier ein Doppelt-senden-Filter ueber eine Signatur aller
 * Werte. Er wirkte im Betrieb nie (lauf_s und ruht_s aendern sich jede
 * Minute), und der Alarm-Uebergang auf "unbekannt" ging genau einmal
 * hinaus (Pruefbericht mqtt B2/B3). Seit 1.0.4: Alarmwege in jedem
 * Durchgang (im Alarm mehrfach), der Rest je Thema bei Aenderung, alles
 * alle 30 min; Rueckgabe array(versucht, gescheitert, Merker fuer den
 * Zustand).
 *
 * Bis 0.9.7 ging bei JEDER Anlieferung der volle Satz hinaus - bei
 * 10-Sekunden-Takt rund 95000 Nachrichten am Tag.
 *
 * Das Lebenszeichen geht bei JEDEM Durchgang hinaus, auch unveraendert: ein
 * virtueller Eingang behaelt seinen letzten Wert, bei MQTT mit Retain sogar
 * ueber jeden Neustart des Miniservers hinweg. Stirbt der Takt, steht in
 * Loxone weiter der Zustand vom Zeitpunkt des Ausfalls - das ist keine
 * fehlende Auskunft, sondern eine Falschaussage, und sie sieht aus wie eine
 * richtige (REGELN_2).
 *
 * Ueber MQTT gibt es KEIN Alter, nur einen Zeitstempel. Bis 0.9.7 ging ein
 * Thema "alter" hinaus, und weil pw_schritt() 'zeit' auf denselben
 * Augenblick setzt, trug es rechnerisch IMMER 0 - gemessen am 28.08.2026:
 * "publish pumpe/alter 0". Gruppe 5 (1.0.14): auch eine Altersrechnung in Loxone aus status_ts (Systemzeit
 * minus ts) ist verworfen - der Miniserver rechnet in Ortszeit. Den Ausfall zeigt status_zaehler an einer
 * Analogwertvalidierung (Musterseite #10).
 */
function pw_publizieren($stand, $cfg, $jetzt = null, $erzwingen = false)
{
    $jetzt = $jetzt === null ? time() : $jetzt;
    $felder = pw_felder($stand, $cfg, $jetzt);
    $zaehler = ((int) pw_zahl(isset($stand['status_zaehler']) ? $stand['status_zaehler'] : -1, -1.0) + 1) % 1000;
    $praefix = pw_mqtt_thema($cfg);
    // 1.0.29: Praefix dieser Pumpe im gemeinsamen Bereich? melden (je Pumpe eine Merkdatei), nicht anhalten
    pw_praefix_haus_melden(array('pumpen' => array($cfg)), pw_paths()['datadir'] . '/praefix_haus_gemeldet_'
        . preg_replace('/[^A-Za-z0-9_-]/', '_', isset($cfg['id']) ? (string) $cfg['id'] : 'pumpe') . '.txt');
    $letzte = (isset($stand['mqtt_letzte']) && is_array($stand['mqtt_letzte'])) ? $stand['mqtt_letzte'] : array();
    $voll_ts = pw_zahl(isset($stand['mqtt_voll_ts']) ? $stand['mqtt_voll_ts'] : 0, 0.0);
    $alt_praefix = isset($stand['mqtt_praefix']) ? (string) $stand['mqtt_praefix'] : '';
    /* VOLLVERSAND (B2, 1.0.4): erzwungen (Speichern im Reiter MQTT, Knopf,
     * nach einem Update), wenn noch nie gesendet wurde oder der Merker
     * verworfen ist (MQTT war aus, der UDP-Eingang fehlte), nach einem
     * Praefixwechsel und spaetestens alle 30 min. Bis 1.0.3 ging nach einem
     * Praefixwechsel und nach "MQTT ein" in ruhenden Zustaenden nur das
     * Lebenszeichen hinaus (Pruefbericht mqtt B2, Fall W). */
    $voll = $erzwingen || !$letzte || $alt_praefix !== $praefix || $voll_ts <= 0
          || ($jetzt - $voll_ts) >= PW_VOLLVERSAND_S || $jetzt < $voll_ts;

    $leben = array(
        'status_ts'        => (int) $jetzt,
        'status_zaehler'   => $zaehler,
        'status_ok'        => ($felder['laeuft'] === -1) ? 0 : 1,
        'status_quelle_ts' => (int) pw_zahl(isset($stand['quelle_ts']) ? $stand['quelle_ts'] : 0, 0.0),
    );
    $alarm = pw_alarm_themen();
    $zeit = array_flip(pw_zeit_themen());
    /* Die Alarmwege zuerst - in jedem Durchgang. */
    $folge = $alarm;
    if ($voll) {
        foreach (array_keys($felder) as $k) {
            if (!in_array($k, $alarm, true)) { $folge[] = $k; }
        }
    } else {
        $geaendert = array();
        foreach ($felder as $k => $v) {
            if (in_array($k, $alarm, true) || isset($zeit[$k])) { continue; }
            if (!array_key_exists($k, $letzte) || (string) $letzte[$k] !== (string) $v) { $geaendert[] = $k; }
        }
        if ($geaendert) {
            foreach (array_keys($felder) as $k) {
                if (in_array($k, $geaendert, true) || isset($zeit[$k])) { $folge[] = $k; }
            }
        }
    }
    /* Das Lebenszeichen - immer. */
    foreach (array_keys($leben) as $k) { $folge[] = $k; }
    /* Im Alarm - Befund, Sperre oder "unbekannt" - gehen die Alarmwege
     * samt status_ok mehrfach hinaus, jeweils hinter den uebrigen
     * Datagrammen (5 ms Abstand). */
    $im_alarm = ($felder['laeuft'] === -1 || $felder['befund'] !== 0 || $felder['sperre'] === 1);
    if ($im_alarm) {
        for ($i = 1; $i < PW_ALARM_WIEDERHOLUNG; $i++) {
            foreach ($alarm as $k) { $folge[] = $k; }
            $folge[] = 'status_ok';
        }
    }
    $werte = array_merge($felder, $leben);
    list($versucht, $fehl, $gesendet) = pw_mqtt_publish($werte, $cfg, $folge);

    $meta = array('status_zaehler' => $zaehler);
    /* C6 (1.0.4): ein fehlender UDP-Eingang wird je WECHSEL einmal
     * protokolliert, nicht jede Minute. */
    $gw = pw_mqtt_gateway_info();
    $port_fehlt = (!empty($cfg['mqtt_ein']) && !$gw['udpport']) ? 1 : 0;
    if ($port_fehlt !== (!empty($stand['mqtt_port_fehlt']) ? 1 : 0)) {
        pw_log($port_fehlt
            ? 'WARNUNG: In der general.json steht kein UDP-Eingang des MQTT-Gateways (Mqtt.Udpinport) - '
              . 'es geht NICHTS nach Loxone, auch kein Alarm. Der Takt endet mit Rueckgabewert 1.'
            : 'MQTT: der UDP-Eingang des Gateways ist wieder eingetragen - es wird wieder gesendet.');
    }
    $meta['mqtt_port_fehlt'] = $port_fehlt;
    if ($gesendet === null) {
        /* Nichts gesendet (MQTT aus, kein Eingang): der Merker wird NICHT
         * fortgeschrieben, sondern verworfen - sobald wieder gesendet wird,
         * geht der volle Satz hinaus (B2). */
        $meta['mqtt_letzte'] = array();
        $meta['mqtt_voll_ts'] = 0;
        $meta['mqtt_praefix'] = '';
    } else {
        $neu_letzte = ($alt_praefix === $praefix) ? $letzte : array();
        foreach ($gesendet as $k) {
            if (array_key_exists($k, $felder)) { $neu_letzte[$k] = (string) $felder[$k]; }
        }
        $meta['mqtt_letzte'] = $neu_letzte;
        $meta['mqtt_voll_ts'] = ($voll && $fehl === 0) ? $jetzt : $voll_ts;
        $meta['mqtt_praefix'] = $praefix;
        /* B9: jedes Praefix, unter dem je retained gesendet wurde, merkt sich
         * das Plugin - die Deinstallation raeumt unter allen ab. */
        if ($alt_praefix !== $praefix) { pw_mqtt_praefix_merken($praefix); }
    }
    return array($versucht, $fehl, $meta);
}

/** Befund als Zahl fuer Loxone. Die Zuordnung steht im Reiter "Einbindung". */
function pw_befund_zahl($befund)
{
    $map = array(PW_OK => 0, PW_SCHALTSPIEL => 1, PW_DAUERLAUF => 2,
                 PW_TROCKEN => 3, PW_UEBERLAST => 4, PW_STILL => 5,
                 PW_KEIN_ANLAUF => 6, PW_RUHT => 7);
    return isset($map[$befund]) ? $map[$befund] : 5;
}

/** Umgekehrt: die Zahl auf den Sprachschluessel. EINE Quelle fuer beides. */
function pw_befund_schluessel()
{
    return array(0 => 'BEFUND.OK', 1 => 'BEFUND.SCHALTSPIEL', 2 => 'BEFUND.DAUERLAUF',
                 3 => 'BEFUND.TROCKENLAUF', 4 => 'BEFUND.UEBERLAST',
                 5 => 'BEFUND.STILL', 6 => 'BEFUND.KEIN_ANLAUF',
                 7 => 'BEFUND.RUHT');
}

/* ==================================================================
 * Die Feldliste - EINE Quelle fuer MQTT, Textzeilen, Vorlage und Tabelle
 * ==================================================================
 *
 * Bis 0.9.7 stand sie dreimal: in pw_felder(), noch einmal als Literal in
 * pw_vorlage_vi() und ein drittes Mal als HTML-Tabelle in der Oberflaeche.
 * Alle drei stimmten ueberein - aber ein zwoelftes Feld waere weder in der
 * Vorlage noch in der Tabelle erschienen, und der Kommentar behauptete "eine
 * Quelle". Der Reiter Test zaehlt die Uebereinstimmung jetzt nach.
 *
 * Je Feld: signed (fuer die Vorlage), min, max, einheit, Sprachschluessel
 * der Bedeutung.
 */
function pw_felderliste()
{
    return array(
        'laeuft'         => array('signed' => true,  'min' => -1, 'max' => 1,          'einheit' => '<v.0>',     'bed' => 'LOX.B_LAEUFT'),
        'befund'         => array('signed' => false, 'min' => 0,  'max' => 7,          'einheit' => '<v.0>',     'bed' => 'LOX.B_BEFUND'),
        'beiwert'        => array('signed' => true,  'min' => -1, 'max' => 2678400,    'einheit' => '<v.1>',     'bed' => 'LOX.B_BEIWERT'),
        'sperre'         => array('signed' => false, 'min' => 0,  'max' => 1,          'einheit' => '<v.0>',     'bed' => 'LOX.B_SPERRE'),
        'sperrgrund'     => array('signed' => false, 'min' => 0,  'max' => 7,          'einheit' => '<v.0>',     'bed' => 'LOX.B_SPERRGRUND'),
        'quittung'       => array('signed' => false, 'min' => 0,  'max' => 1,          'einheit' => '<v.0>',     'bed' => 'LOX.B_QUITTUNG'),
        'watt'           => array('signed' => true,  'min' => -1, 'max' => 5000,       'einheit' => '<v.1> W',   'bed' => 'LOX.B_WATT'),
        /* Gruppe 5 (1.0.14, Entwurf pw 2.3, E16): -1 = unbekannt, solange kein frischer Messwert vorliegt. */
        'lauf_s'         => array('signed' => true,  'min' => -1, 'max' => 86400,      'einheit' => '<v.0> s',   'bed' => 'LOX.B_LAUF_S'),
        'letzter_lauf_s' => array('signed' => true,  'min' => -1, 'max' => 86400,      'einheit' => '<v.0> s',   'bed' => 'LOX.B_LETZTER'),
        'lauf_s_tag'     => array('signed' => false, 'min' => 0,  'max' => 86400,      'einheit' => '<v.0> s',   'bed' => 'LOX.B_TAG'),
        'starts_tag'     => array('signed' => false, 'min' => 0,  'max' => 1000,       'einheit' => '<v.0>',     'bed' => 'LOX.B_STARTS'),
        'laengster_tag'  => array('signed' => false, 'min' => 0,  'max' => 86400,      'einheit' => '<v.0> s',   'bed' => 'LOX.B_LAENGSTER'),
        'lauf_s_vortag'  => array('signed' => true,  'min' => -1, 'max' => 86400,      'einheit' => '<v.0> s',   'bed' => 'LOX.B_TAG_VOR'),
        'starts_vortag'  => array('signed' => true,  'min' => -1, 'max' => 1000,       'einheit' => '<v.0>',     'bed' => 'LOX.B_STARTS_VOR'),
        'betrieb_h'      => array('signed' => false, 'min' => 0,  'max' => 200000,     'einheit' => '<v.1> h',   'bed' => 'LOX.B_BETRIEB'),
        'zeitsprung'     => array('signed' => false, 'min' => 0,  'max' => 1000,       'einheit' => '<v.0>',     'bed' => 'LOX.B_ZEITSPRUNG'),
        /* Die drei kommen NUR ueber den MQTT-Weg mit - auf dem Weg ueber
         * Loxone traegt die Anlieferung nur Watt. Sie stehen dann auf -1,
         * und -1 heisst hier wie ueberall 'nicht bekannt', nicht 'null'.
         * Eine Unterspannung ist ein eigener Grund, warum eine Pumpe nicht
         * anlaeuft - und ohne diese Zahl waere er nicht zu sehen. */
        'volt'           => array('signed' => true,  'min' => -1, 'max' => 500,        'einheit' => '<v.1> V',   'bed' => 'LOX.B_VOLT'),
        'ampere'         => array('signed' => true,  'min' => -1, 'max' => 100,        'einheit' => '<v.2> A',   'bed' => 'LOX.B_AMPERE'),
        'hertz'          => array('signed' => true,  'min' => -1, 'max' => 100,        'einheit' => '<v.2> Hz',  'bed' => 'LOX.B_HERTZ'),
        'quelle_online'  => array('signed' => true,  'min' => -1, 'max' => 1,          'einheit' => '<v.0>',     'bed' => 'LOX.B_QUELLE_ONLINE'),
        /* NEU in 1.0.0, und ausdruecklich ANS ENDE: ein neues Feld in der
         * Mitte verschiebt die Reihenfolge in der Statuszeile, und jede beim
         * Anwender eingetragene Befehlserkennung zeigte danach auf den
         * falschen Wert (REGELN_2).
         *
         * -1 heisst "noch nie einen Lauf gesehen" - nicht "null Sekunden".
         * Genau diese Unterscheidung entscheidet, ob nach einer frischen
         * Installation ein Alarm kommt, den es nicht gibt. */
        'ruht_s'         => array('signed' => true,  'min' => -1, 'max' => 2678400,    'einheit' => '<v.0> s',   'bed' => 'LOX.B_RUHT_S'),
    );
}

/** Die Themen des Lebenszeichens - eigene Liste, eigene Vorlagenzeilen. */
function pw_statusliste()
{
    return array(
        'status_ok'        => array('signed' => false, 'min' => 0, 'max' => 1,          'einheit' => '<v.0>',   'bed' => 'LOX.B_ST_OK'),
        'status_ts'        => array('signed' => false, 'min' => 0, 'max' => 2147483647, 'einheit' => '<v.0>',   'bed' => 'LOX.B_ST_TS'),
        'status_zaehler'   => array('signed' => false, 'min' => 0, 'max' => 999,        'einheit' => '<v.0>',   'bed' => 'LOX.B_ST_ZAEHLER'),
        'status_quelle_ts' => array('signed' => false, 'min' => 0, 'max' => 2147483647, 'einheit' => '<v.0>',   'bed' => 'LOX.B_ST_QUELLE'),
    );
}

/** Die Felder, die nach aussen gehen. Namen und Reihenfolge aus pw_felderliste(). */
function pw_felder($stand, $cfg, $jetzt = null)
{
    $jetzt = $jetzt === null ? time() : $jetzt;
    $quelle = pw_zahl(isset($stand['quelle_ts']) ? $stand['quelle_ts']
                      : (isset($stand['zeit']) ? $stand['zeit'] : 0), 0.0);
    $alter = $quelle > 0 ? (int) ($jetzt - $quelle) : -1;
    /* Nachtrag vb_pw2 (30.09.2026, Offen 7): ein Messwert bis 5 s "aus der
     * Zukunft" ist frisch - ein kleiner Uhrruecksprung zwischen Anlieferung
     * und Lesen (gemessen in WSL: rund 1 s) machte ihn sonst "unbekannt",
     * waehrend pw_verarbeiten() ihn als frisch fortschreibt. Nie ein Wert
     * (quelle_ts 0) und alles weiter in der Zukunft bleiben unbekannt. */
    $veraltet = ($quelle <= 0 || $alter < -5
                 || $alter > (int) pw_zahl(isset($cfg['stale_s']) ? $cfg['stale_s'] : 300, 300.0));
    // Veraltet heisst unbekannt - nie "steht" (siehe Kern, pw_laeuft).
    $laeuft = $veraltet ? -1 : (isset($stand['laeuft']) ? (int) $stand['laeuft'] : -1);
    $befund = $veraltet ? PW_STILL : (isset($stand['befund']) ? (string) $stand['befund'] : PW_STILL);
    $grund  = isset($stand['sperrgrund']) ? (string) $stand['sperrgrund'] : '';
    /* "Gestern" ist gestern - nicht der juengste gespeicherte Tag. Stand
     * der LoxBerry mehrere Tage, meldete LAUF_S_VORTAG bis 0.9.10 einen
     * alten Tag als gestrigen, ohne dass irgendwo etwas darauf hinwies. */
    /* MIT Kennung. Ohne sie kaeme die Tagesbilanz der ERSTEN Pumpe - und
     * in der Zeile der Sumpfpumpe stuende der gestrige Lauf des
     * Hauswasserwerks. Eine plausible Zahl am falschen Ort ist teurer als
     * gar keine: sie faellt nie auf. */
    $vt = pw_vortag(date('Y-m-d', (int) $jetzt - 86400),
                    isset($cfg['id']) ? (string) $cfg['id'] : null);
    /* Und ein Satz, dem die Werte fehlen, ist kein Satz: (int) null waere 0,
     * also "gestern 0 s, 0 Starts" statt "unbekannt". Unter PHP 8 kam dazu
     * ein "Undefined array key" - und weil error_reporting nur E_NOTICE
     * maskiert, seit PHP 8.0 aber E_WARNING gemeldet wird, stand der
     * Warntext MITTEN in der Antwortzeile fuer Loxone. Gemessen 31.08.2026
     * an aktion=zeile mit einem unvollstaendigen tage.json. */
    $vt_ok = (is_array($vt) && isset($vt['lauf_s']) && isset($vt['starts']));
    $w = pw_wartung($stand);
    return array(
        'laeuft'         => $laeuft,
        'befund'         => pw_befund_zahl($befund),
        'beiwert'        => $veraltet ? -1 : round(pw_zahl(isset($stand['beiwert']) ? $stand['beiwert'] : 0, 0.0), 1),
        'sperre'         => !empty($stand['sperre']) ? 1 : 0,
        'sperrgrund'     => $grund === '' ? 0 : pw_befund_zahl($grund),
        'quittung'       => !empty($stand['quittung']) ? 1 : 0,
        'watt'           => ($veraltet || !isset($stand['watt']) || $stand['watt'] === null)
                            ? -1 : round((float) $stand['watt'], 1),
        /* Gruppe 5 (1.0.14, Entwurf pw 2.3, E16): -1 statt 0, solange der Zustand unbekannt ist - ueber MQTT, in
         * der HTTP-Zeile und im JSON. pw_schritt() setzt lauf_s bei laeuft != 1 auf 0 (pw_regel.php); 0 s hiesse
         * "laeuft nicht", gemeint ist "unbekannt". Intern (stand.json) aendert sich nichts. */
        'lauf_s'         => $veraltet ? -1 : (isset($stand['lauf_s']) ? (int) $stand['lauf_s'] : 0),
        'letzter_lauf_s' => isset($stand['letzter_lauf_s']) ? (int) $stand['letzter_lauf_s'] : -1,
        'lauf_s_tag'     => isset($stand['lauf_s_tag']) ? (int) $stand['lauf_s_tag'] : 0,
        'starts_tag'     => isset($stand['starts_tag']) ? (int) $stand['starts_tag'] : 0,
        'laengster_tag'  => isset($stand['laengster_tag']) ? (int) $stand['laengster_tag'] : 0,
        'lauf_s_vortag'  => $vt_ok ? (int) $vt['lauf_s'] : -1,
        'starts_vortag'  => $vt_ok ? (int) $vt['starts'] : -1,
        'betrieb_h'      => $w['gesamt_h'],
        'zeitsprung'     => isset($stand['zeitsprung']) ? (int) $stand['zeitsprung'] : 0,
        'volt'           => ($veraltet || !isset($stand['volt']) || $stand['volt'] === null)
                            ? -1 : round((float) $stand['volt'], 1),
        'ampere'         => ($veraltet || !isset($stand['ampere']) || $stand['ampere'] === null)
                            ? -1 : round((float) $stand['ampere'], 2),
        'hertz'          => ($veraltet || !isset($stand['hertz']) || $stand['hertz'] === null)
                            ? -1 : round((float) $stand['hertz'], 2),
        /* Die Anwesenheit der QUELLE - nicht des Messwerts. Sie veraltet
         * ausdruecklich NICHT mit: der Shelly meldet sein 'online'
         * aufbewahrt, und genau darin liegt der Wert. 'Seit Minuten kein
         * Messwert' heisst etwas anderes, wenn das Geraet sich
         * abgemeldet hat. -1 = keine Auskunft (Weg ueber Loxone). */
        'quelle_online'  => isset($stand['quelle_online']) ? (int) $stand['quelle_online'] : -1,
        /* O4 (1.0.4): ruht_s steht wie in pw_felderliste() am Ende. Bis
         * 1.0.3 standen die beiden Zeilen hier vertauscht, und der Reiter
         * Test zeigte auf jeder Anlage ein Kreuz "Feldliste". */
        /* Sekunden seit dem letzten Lauf. -1 = es wurde noch nie einer
         * gesehen; dann kann auch keiner vermisst werden. */
        'ruht_s'         => (isset($stand['starts_gesamt']) && (int) $stand['starts_gesamt'] > 0
                             && isset($stand['seit']) && $stand['seit'] > 0
                             && (int) $laeuft === 0)
                            ? (int) max(0, $jetzt - $stand['seit']) : -1,
    );
}

/**
 * Textzeilen fuer die Befehlserkennung.
 *
 * Mit fuehrendem Semikolon je Feld. Ohne es traefe der Suchtext "LAUF_S="
 * auch "LAUF_S_TAG=" - dieselbe Klasse, die in REGELN_3 unter A11 steht. Der
 * Reiter Test prueft die Eindeutigkeit an der ECHTEN Antwortzeile nach, nicht
 * am Feldnamen.
 */
function pw_zeilen($felder)
{
    $aus = '';
    foreach ($felder as $k => $v) { $aus .= ';' . strtoupper($k) . '=' . $v . "\n"; }
    return $aus;
}

/**
 * Der Suchtext eines Feldes - EINE Stelle.
 *
 * REGELN_3, A11: "Es gibt deshalb EINE Funktion, und alle Stellen rufen
 * sie." Bis 0.9.10 entstand der Suchtext an drei Stellen unabhaengig
 * voneinander (Vorlage, pw_eine_zeile, pw_suchtext_stimmig). Alle drei
 * stimmten ueberein - aber die naechste Aenderung haette sie auseinander
 * laufen lassen, und die Pruefung haette es nicht gemerkt, weil sie ihren
 * eigenen Text baut.
 *
 * Das fuehrende Semikolon ist kein Schmuck: ohne es traefe LAUF_S= auch
 * LETZTER_LAUF_S=. Gemessen an der echten Antwortzeile.
 */
function pw_check($feld)
{
    return ';' . strtoupper($feld) . '=\v';
}

/** Eine Zeile, in der jedes Feld genau einmal vorkommt - fuer einen VI mit
 *  Befehlserkennung (HTTP-Weg ohne MQTT-Gateway). */
function pw_eine_zeile($felder)
{
    $aus = '';
    foreach ($felder as $k => $v) {
        /* substr(pw_check(), 0, -2) schneidet das  ab - der Rest ist der
         * Suchtext, den Loxone in der Zeile findet. Eine Stelle, drei
         * Benutzer: Vorlage, Antwortzeile, Pruefung. */
        $aus .= substr(pw_check($k), 0, -2) . $v;
    }
    return $aus . ';';
}

/* ---------------- Adressen: EINE Quelle ---------------- */

/**
 * Die Adresse des Endpunkts.
 *
 * Bis 0.9.7 entstand sie zweimal: die Anzeige aus $_SERVER['HTTP_HOST'], die
 * VO-Vorlage aus gethostname(). Gemessen am 28.08.2026 lief das auseinander
 * ("http://127.0.0.1:9013/..." gegen "http://<rechnername>"). Der Anwender
 * sah in Schritt 1 eine Adresse und bekam in der Vorlage eine andere.
 * Heimkino hat denselben Fehler schon behoben und aufgeschrieben.
 *
 * $host = null nimmt HTTP_HOST, faellt auf gethostname() zurueck und nennt
 * beides nicht, wenn keines zu haben ist.
 */
function pw_host($host = null)
{
    if ($host !== null && $host !== '') { return (string) $host; }
    if (isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] !== '') {
        return (string) $_SERVER['HTTP_HOST'];
    }
    $h = gethostname();
    return $h ? $h : 'loxberry';
}

function pw_endpunkt($cfg = null, $host = null)
{
    $cfg = $cfg === null ? pw_pumpe(pw_config()) : $cfg;
    $p = pw_paths();
    /* Die Kennung gehoert IN die Adresse. Sonst zeigt jede Vorlage und jede
     * Zeile auf der Seite auf die erste Pumpe, gleich welche gewaehlt ist -
     * und der Anwender traegt sie so in den Miniserver ein. */
    $id = isset($cfg['id']) ? trim((string) $cfg['id']) : '';
    return 'http://' . pw_host($host) . '/plugins/' . $p['plugin']
         . '/index.php?token=' . rawurlencode((string) $cfg['aktionstoken'])
         . ($id === '' ? '' : '&pumpe=' . rawurlencode($id));
}

/* ---------------- Vorlagen fuer Loxone Config ---------------- */

/**
 * Die kurze Beschriftung eines Feldes - der Name, unter dem der Baustein in
 * Loxone Config erscheint.
 *
 * Sie entsteht aus dem FELDNAMEN, nicht aus einer zweiten getippten Liste:
 * pw_felderliste() bleibt die eine Quelle. Fehlt der Schluessel, faellt es
 * auf den Feldnamen zurueck - das ist immer noch eine Beschriftung und nie
 * ein Fliesstext.
 */
function pw_kurz($feld, $texte = null)
{
    $sl = 'LOX.K_' . strtoupper($feld);
    $s = $texte ? $texte($sl) : $sl;
    return ($s === $sl) ? $feld : $s;
}

/** Eine Zeile <VirtualInHttpCmd> nach der Form einer echten Config-Ausfuhr.
 *
 *  $kommentar ist eine BESCHRIFTUNG, kein Fliesstext: Loxone Config zeigt
 *  ihn unter Visualisierung -> Anzeigename, das Feld Dokumentation bleibt
 *  leer (REGELN_2, am Geraet gemessen 18.08.2026). Bis 0.9.10 stand hier
 *  der volle Erklaertext der Sprachdatei - sieben der 24 Befehle trugen
 *  einen Namen von ueber 60 Zeichen, der laengste 202. */
function pw_vi_zeile($titel, $kommentar, $r, $check = ' ')
{
    return "\t" . '<VirtualInHttpCmd Title="' . pw_x($titel) . '" '
         . 'Comment="' . pw_x($kommentar) . '" Check="' . pw_x($check) . '" '
         . 'Signed="' . ($r['signed'] ? 'true' : 'false') . '" Analog="true" '
         . 'SourceValLow="0" DestValLow="0" SourceValHigh="1" DestValHigh="1" '
         . 'DefVal="0" MinVal="' . $r['min'] . '" MaxVal="' . $r['max'] . '" '
         . 'Unit="' . pw_x($r['einheit']) . '" HintText=""/>' . "\r\n";
}

/** Gruppe 5 / MQTT (1.0.14, Entwurf pw 2.6, Gruppe 1 Nachtrag 2): diese Vorlage bietet die Oberflaeche nicht mehr an
 *  - fuer Gateway-Werte legt man einfache Virtuelle Eingaenge an (Namenstabelle, pw_mqtt_namen()). Die Funktion
 *  bleibt fuer die Selbstpruefung (Vorlagen wohlgeformt, Beschriftungen, Feldliste).
 *
 *  Vorlage der Gateway-Eingaenge nach dem Heimkino-Kunstgriff (12.08.2026):
 *  VirtualInHttp mit Dummy-Adresse http://localhost und Abfragezyklus 604800 s,
 *  nur damit Loxone die richtig benannten Eingaenge anlegt - die Werte kommen
 *  vom MQTT-Gateway. Format wie Original-Export aus Loxone Config 17.1.
 *
 *  Unit steht als ATTRIBUT. Das <Display Unit="..." StateOnly="true"/>, das
 *  man in einer Projektdatei sieht, baut Config daraus selbst. */
function pw_vorlage_vi($cfg = null, $texte = null)
{
    /* ALLE Pumpen in EINER Datei. Das geht hier, weil die Eingangsnamen das
     * Themenpraefix der Pumpe tragen - "pumpe_watt" und "sumpfpumpe_watt"
     * sind von sich aus verschieden. Und es MUSS so gehen: das MQTT-Gateway
     * schickt alle Themen an denselben Miniserver, und zwei Dateien mit
     * demselben Titel liest Config uebereinander. */
    $pumpen = pw_vorlage_pumpen($cfg);
    $themen = array();
    foreach ($pumpen as $p) { $themen[] = pw_mqtt_thema($p) . '/#'; }
    $crlf = "\r\n";
    $o  = '<?xml version="1.0" encoding="utf-8"?>' . $crlf;
    /* Welle Bild 15 (1.0.12, Sprachregel 13.10.2026): der Kommentar kommt aus der Sprachdatei (LOX.VK_VI),
     * der Titel bleibt fest deutsch. Deutsch wortgleich mit dem bisherigen festen Text. */
    $o .= '<VirtualInHttp HintText="" Title="Pumpenwächter" Comment="' . pw_x(sprintf(pw_t('LOX.VK_VI'), date('d.m.Y'), implode(' ', $themen))) . '" Address="http://localhost" PollingTime="604800">' . $crlf;
    $o .= "\t" . '<Info templateType="2" minVersion="17010727"/>' . $crlf;
    foreach ($pumpen as $p) {
        $topic = pw_mqtt_thema($p);
        /* Der Pumpenname steht im KOMMENTAR, nicht im Eingangsnamen: der
         * Name geht in Config in die Peripherie und muss kurz bleiben, das
         * Themenpraefix unterscheidet ohnehin schon. Bei nur einer Pumpe
         * gar kein Zusatz - dann ist die Datei dieselbe wie bisher. */
        $zusatz = count($pumpen) > 1 ? ' (' . pw_pumpe_name($p) . ')' : '';
        foreach (array_merge(pw_felderliste(), pw_statusliste()) as $k => $r) {
            /* B5 (1.0.4): der Name, den das Gateway daraus macht - '/' wird
             * '_' auch INNERHALB des Praefixes. Bis 1.0.3 entstand bei
             * 'haus/sumpf' der Eingang 'haus/sumpf_laeuft', das Gateway
             * schreibt nach 'haus_sumpf_laeuft' (gemessen 0 von 25 gleich). */
            $o .= pw_vi_zeile(pw_eingangsname($topic, $k), pw_kurz($k, $texte) . $zusatz, $r);
        }
    }
    $o .= '</VirtualInHttp>' . $crlf;
    return array('VI_pumpenwaechter.xml', $o);
}

/**
 * Vorlage fuer den HTTP-Weg OHNE MQTT-Gateway.
 *
 * Der Endpunkt liefert die Zeile ohnehin; wer kein laufendes Gateway hat,
 * konnte das Plugin bis 0.9.7 gar nicht einbinden. Echte Adresse, echter
 * Abfragetakt, je Feld ein Check-Suchtext mit fuehrendem Semikolon.
 */
function pw_vorlage_vi_http($cfg = null, $host = null, $texte = null)
{
    /* JE PUMPE EINE DATEI. Ein VirtualInHttp hat GENAU EINE Abfrageadresse,
     * und die steht an der Wurzel - mehrere Pumpen brauchen mehrere
     * Wurzeln, und XML hat eine. Deshalb bekommt diese Vorlage eine flache
     * Sicht und baut genau sie.
     *
     * Die Adresse kommt aus pw_endpunkt() und NICHT mehr von Hand: dort
     * steht seit 1.0.0 das &pumpe=. Von Hand gebaut fragte jede Datei die
     * erste Pumpe ab, egal welche gemeint war. */
    $liste = pw_vorlage_pumpen($cfg);
    $cfg = $liste[0];
    $mehrere = count(pw_pumpe_ids(pw_config())) > 1;
    $id = isset($cfg['id']) ? preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $cfg['id'])) : '';
    $adr = pw_endpunkt($cfg, $host) . '&aktion=zeile';
    /* Dateiname, Titel und Eingangsnamen tragen die Kennung, sobald es mehr
     * als eine Pumpe gibt. Ohne das hiessen die Eingaenge beider Dateien
     * "pw_watt", und Config liesse sie im Projekt nicht nebeneinander
     * stehen. Bei einer Pumpe bleibt alles wie in 0.9.14. */
    $vor = $mehrere && $id !== '' ? 'pw_' . $id . '_' : 'pw_';
    $titel = 'Pumpenwächter (HTTP)' . ($mehrere ? ' - ' . pw_pumpe_name($cfg) : '');
    $name = 'VI_pumpenwaechter_http' . ($mehrere && $id !== '' ? '_' . $id : '') . '.xml';
    $crlf = "\r\n";
    $o  = '<?xml version="1.0" encoding="utf-8"?>' . $crlf;
    /* Welle Bild 15 (1.0.12): Kommentar aus der Sprachdatei (LOX.VK_VIHTTP), Titel fest. */
    $o .= '<VirtualInHttp HintText="" Title="' . pw_x($titel) . '" Comment="' . pw_x(sprintf(pw_t('LOX.VK_VIHTTP'), date('d.m.Y'))) . '" Address="' . pw_x($adr) . '" PollingTime="30">' . $crlf;
    $o .= "\t" . '<Info templateType="2" minVersion="17010727"/>' . $crlf;
    foreach (array_merge(pw_felderliste(), pw_statusliste()) as $k => $r) {
        $o .= pw_vi_zeile($vor . $k, pw_kurz($k, $texte), $r, pw_check($k));
    }
    $o .= '</VirtualInHttp>' . $crlf;
    return array($name, $o);
}

/** VO-Vorlage (Steuerbefehle) nach dem Heimkino-Muster: templateType 3,
 *  Wortzeichen eingesetzt.
 *
 *  Ein ANALOGER VirtualOutCmd traegt vier Attribute mehr als ein digitaler:
 *  SourceValLow, DestValLow, SourceValHigh, DestValHigh zwischen RepeatRate
 *  und HintText. Gemessen an der echten Config-Ausfuhr
 *  "VQU_Govee UDP-Ausgang_Test.xml": Zeile 5 (analog) traegt sie, Zeile 4
 *  (digital) nicht. Bis 0.9.7 fehlten sie am Watt-Befehl - also ausgerechnet
 *  an dem einen Befehl, der den Messwert traegt. */
function pw_vorlage_vo($cfg = null, $host = null)
{
    /* ALLE Pumpen in EINER Datei: ein VirtualOut hat eine Adresse, und
     * jeder Befehl traegt den vollen Pfad - der unterscheidet sich nur im
     * &pumpe= am Ende. */
    $pumpen = pw_vorlage_pumpen($cfg);
    $crlf = "\r\n";
    $skala = 'SourceValLow="0" DestValLow="0" SourceValHigh="1" DestValHigh="1" ';
    $o  = '<?xml version="1.0" encoding="utf-8"?>' . $crlf;
    /* Welle Bild 15 (1.0.12, Sprachregel): die Kommentare der Wurzel und der drei Befehle kommen aus der
     * Sprachdatei (LOX.VK_VO, VK_VO_WATT, VK_VO_QUITT, VK_VO_ANF); Titel und Befehle bleiben fest. */
    $o .= '<VirtualOut HintText="" Title="Pumpenwächter (LoxBerry-Plugin)" Comment="' . pw_x(sprintf(pw_t('LOX.VK_VO'), date('d.m.Y'))) . '" Address="http://' . pw_x(pw_host($host)) . '" CmdInit="" CloseAfterSend="true" CmdSep="">' . $crlf;
    $o .= "\t" . '<Info templateType="3" minVersion="17010727"/>' . $crlf;
    foreach ($pumpen as $p) {
        $basis = substr(pw_endpunkt($p, $host), strlen('http://' . pw_host($host)));
        /* Bei einer Pumpe bleiben die Befehlsnamen genau die von 0.9.14 -
         * ein Zusatz erscheint erst, wenn es etwas zu unterscheiden gibt. */
        $zusatz = count($pumpen) > 1 ? ' - ' . pw_pumpe_name($p) : '';
        $o .= "\t" . '<VirtualOutCmd Title="Messwert liefern (Watt)' . pw_x($zusatz) . '" Comment="' . pw_x(pw_t('LOX.VK_VO_WATT') . $zusatz) . '" ';
        $o .= 'CmdOnMethod="GET" CmdOffMethod="GET" CmdOn="' . pw_x($basis . '&aktion=wert&watt=<v>') . '" CmdOnHTTP="" CmdOnPost="" ';
        $o .= 'CmdOff="" CmdOffHTTP="" CmdOffPost="" CmdAnswer="" Analog="true" Repeat="0" RepeatRate="0" ' . $skala . 'HintText=""/>' . $crlf;
        $o .= "\t" . '<VirtualOutCmd Title="Sperre quittieren' . pw_x($zusatz) . '" Comment="' . pw_x(pw_t('LOX.VK_VO_QUITT') . $zusatz) . '" ';
        $o .= 'CmdOnMethod="GET" CmdOffMethod="GET" CmdOn="' . pw_x($basis . '&aktion=quittieren') . '" CmdOnHTTP="" CmdOnPost="" ';
        $o .= 'CmdOff="" CmdOffHTTP="" CmdOffPost="" CmdAnswer="" Analog="false" Repeat="0" RepeatRate="0" HintText=""/>' . $crlf;
        $o .= "\t" . '<VirtualOutCmd Title="Pumpe angefordert' . pw_x($zusatz) . '" Comment="' . pw_x(pw_t('LOX.VK_VO_ANF') . $zusatz) . '" ';
        $o .= 'CmdOnMethod="GET" CmdOffMethod="GET" CmdOn="' . pw_x($basis . '&aktion=anforderung&an=1') . '" CmdOnHTTP="" CmdOnPost="" ';
        $o .= 'CmdOff="' . pw_x($basis . '&aktion=anforderung&an=0') . '" CmdOffHTTP="" CmdOffPost="" CmdAnswer="" Analog="false" Repeat="0" RepeatRate="0" HintText=""/>' . $crlf;
    }
    $o .= '</VirtualOut>' . $crlf;
    return array('VQ_pumpenwaechter.xml', $o);
}

/* ---------------- Baustein-Liste (Reiter Einbindung in Loxone) ---------------- */

/**
 * Die Baustein-Listen (Welle Bild 15, 1.0.12): ZWEI Seiten wie im LoxBerry-Plugins Musterprojekt,
 * "Pumpenwacht" (28 Zeilen: Waechter, Sperre, Meldung, Messwert aus Loxone mit Sendetakt) und
 * "Pumpenwacht Betrieb" (25 Zeilen: Lauf, Tagesbilanz, Netz und Zaehler). Deutsch wortgleich mit
 * Musterprojekt/baustein_listen.txt (Stand 17.10.2026); Plugin-Liste und Musterliste tragen DIESELBEN
 * Nummern (Entwurf Welle 15 pw, Entscheidung 2) - bis 1.0.11 rechnete diese Funktion die Nummern beim
 * Einfuegen, und 7 der 17 Zeilen hatten im Musterprojekt keine Entsprechung.
 *
 * Die Namen der Eingaenge kommen weiter aus pw_eingangsname() - derselben Quelle wie pw_vorlage_vi() -,
 * die Befehle kommen seit 1.0.14 aus der Befehlsbruecke (pw_bb_befehle(): Name wie im Musterprojekt, Befehl
 * "publish <praefix>/befehl/..." am gemeinsamen Ausgang "LoxBerry MQTT-Gateway"; Gruppe 5, Entwurf pw 2.6).
 * Die Spalte "Eingaenge verbinden
 * mit" steht in der Schreibweise von Werkzeuge/leitungen_setzen.py ("Eingang = Ausgang von pumpe_sperre
 * (#1)", "I1 = #11, I2 = #25", "En = #18"). Ein ODER/UND hat zwei Eingaenge (Regeln/09).
 *
 * $cfg ist die flache Sicht der gewaehlten Pumpe. Rueckgabe: 'text' (Einleitung, HTML aus der
 * Sprachdatei) und 'seiten' - je Seite 'seite' (Name = Ueberschrift), 'bild', 'zeilen' (Nummer, Typ,
 * Name, Parameter, Eingaenge - REINER TEXT), 'schritte' und 'hinweise' (reiner Text) sowie 'zu'
 * (Erlaeuterungen, HTML aus der Sprachdatei).
 */
function pw_bausteinliste($cfg)
{
    $felder = array_merge(pw_felderliste(), pw_statusliste());
    $thema = pw_mqtt_thema($cfg);
    /* Name eines Eingangs fuer die gewaehlte Pumpe - dieselbe Quelle wie pw_vorlage_vi(). */
    $vi = function ($feld) use ($felder, $thema) {
        return isset($felder[$feld]) ? pw_eingangsname($thema, $feld) : '?' . $feld;
    };
    /* Gruppe 5 / MQTT (1.0.14): die drei Befehle DIESER Pumpe aus der Befehlsbruecke - Name wie im
     * Musterprojekt (bei mehreren Pumpen mit " - <Name>"), Befehl unter dem Praefix der ersten Pumpe, fuer
     * jede weitere mit ihrer Kennung (pw_bb_befehle()). Bis 1.0.13 las diese Funktion die Titel aus der
     * HTTP-Vorlage pw_vorlage_vo(); die bleibt fuer bestehende Anlagen. */
    $bef = pw_bb_befehle($cfg);

    /* Zeile: array(Nr, Typ, Name, Parameter, Eingaenge) - reiner Text, die Oberflaeche maskiert.
     * Nummern FEST wie im Musterprojekt (Entscheidung 2): Vorwaertsverweise (#7 -> #21, #10 -> #18,
     * #12 -> #26) sind damit kein Sonderfall mehr. */
    $seiten = array();
    $seiten[] = array(
        'seite' => pw_t('LOX.P1_SEITE'),
        'bild' => 'einbindung_loxone.png',
        'zeilen' => array(
            array(1, pw_t('LOX.BT_VI'), $vi('sperre'),
                  pw_t('LOX.P1_01_PARAM'),
                  pw_t('LOX.BS_E_IMPORT')),
            array(2, pw_t('LOX.BT_VI'), $vi('befund'),
                  pw_t('LOX.P1_02_PARAM'),
                  pw_t('LOX.BS_E_IMPORT')),
            array(3, pw_t('LOX.BT_VI'), $vi('status_zaehler'),
                  pw_t('LOX.P1_03_PARAM'),
                  pw_t('LOX.BS_E_IMPORT')),
            array(4, pw_t('LOX.BT_VI'), $vi('lauf_s_tag'),
                  pw_t('LOX.P1_04_PARAM'),
                  pw_t('LOX.BS_E_IMPORT')),
            array(5, pw_t('LOX.BT_VI'), $vi('starts_tag'),
                  pw_t('LOX.P1_05_PARAM'),
                  pw_t('LOX.BS_E_IMPORT')),
            array(6, pw_t('LOX.BT_SWS'), pw_t('LOX.P1_06_NAME'),
                  pw_t('LOX.P1_06_PARAM'),
                  sprintf(pw_t('LOX.BS_E_EINGANG'), sprintf(pw_t('LOX.BS_AUSGANG_VON'), $vi('sperre'), '#1'))),
            array(7, pw_t('LOX.BT_NICHT'), pw_t('LOX.P1_07_NAME'),
                  pw_t('LOX.P1_07_PARAM'),
                  'I = #21'),
            array(8, pw_t('LOX.BT_VE'), pw_t('LOX.P1_08_NAME'),
                  pw_t('LOX.P1_08_PARAM'),
                  '–'),
            array(9, pw_t('LOX.BT_STATUS'), pw_t('LOX.P1_09_NAME'),
                  pw_t('LOX.P1_09_PARAM'),
                  'V1 = ' . sprintf(pw_t('LOX.BS_AUSGANG_VON'), $vi('befund'), '#2') . ', ' . 'V2 = ' . '#22'),
            array(10, pw_t('LOX.BT_VALID'), pw_t('LOX.P1_10_NAME'),
                  pw_t('LOX.P1_10_PARAM'),
                  'V = ' . sprintf(pw_t('LOX.BS_AUSGANG_VON'), $vi('status_zaehler'), '#3') . ', ' . 'En = ' . '#18'),
            array(11, pw_t('LOX.BT_ODER'), pw_t('LOX.P1_11_NAME'),
                  '–',
                  'I1 = ' . sprintf(pw_t('LOX.BS_AUSGANG_VON'), $vi('sperre'), '#1') . ', ' . 'I2 = ' . sprintf(pw_t('LOX.BS_AUSGANG_X'), 'E', '#10')),
            array(12, pw_t('LOX.BT_BENACHR'), pw_t('LOX.P1_12_NAME'),
                  pw_t('LOX.P1_12_PARAM'),
                  sprintf(pw_t('LOX.BS_E_NUR'), '#26')),
            array(13, pw_t('LOX.BT_VE_TASTE'), pw_t('LOX.P1_13_NAME'),
                  pw_t('LOX.P1_13_PARAM'),
                  '–'),
            array(14, pw_t('LOX.BT_VQ'), $bef['quittieren'][0],
                  sprintf(pw_t('LOX.P1_14_PARAM'), $bef['quittieren'][1]),
                  sprintf(pw_t('LOX.BS_E_EINGANG'), '#13')),
            array(15, pw_t('LOX.BT_IMPULS'), pw_t('LOX.P1_15_NAME'),
                  pw_t('LOX.P1_15_PARAM'),
                  '–'),
            array(16, pw_t('LOX.BT_FORMEL'), pw_t('LOX.P1_16_NAME'),
                  pw_t('LOX.P1_16_PARAM'),
                  'I1 = ' . '#8' . ', ' . 'I2 = ' . sprintf(pw_t('LOX.BS_AUSGANG_X'), 'Q', '#15')),
            array(17, pw_t('LOX.BT_VQ'), $bef['watt'][0],
                  sprintf(pw_t('LOX.P1_17_PARAM'), $bef['watt'][1]),
                  sprintf(pw_t('LOX.BS_E_EINGANG'), '#16')),
            array(18, pw_t('LOX.BT_KONST'), pw_t('LOX.P1_18_NAME'),
                  pw_t('LOX.P1_18_PARAM'),
                  '–'),
            array(19, pw_t('LOX.BT_VE_SCHALTER'), pw_t('LOX.P1_19_NAME'),
                  pw_t('LOX.P1_19_PARAM'),
                  '–'),
            array(20, pw_t('LOX.BT_VQ'), $bef['anforderung'][0],
                  sprintf(pw_t('LOX.P1_20_PARAM'), $bef['anforderung'][1], $bef['anforderung'][2]),
                  sprintf(pw_t('LOX.BS_E_EINGANG'), '#19')),
            array(21, pw_t('LOX.BT_EVZ'), pw_t('LOX.P1_21_NAME'),
                  pw_t('LOX.P1_21_PARAM'),
                  sprintf(pw_t('LOX.BS_E_EINGANG'), '#6')),
            array(22, pw_t('LOX.BT_VI'), $vi('beiwert'),
                  pw_t('LOX.P1_22_PARAM'),
                  pw_t('LOX.BS_E_IMPORT')),
            array(23, pw_t('LOX.BT_VI'), $vi('quittung'),
                  pw_t('LOX.P1_23_PARAM'),
                  pw_t('LOX.BS_E_IMPORT')),
            array(24, pw_t('LOX.BT_SWS'), pw_t('LOX.P1_24_NAME'),
                  pw_t('LOX.P1_24_PARAM'),
                  sprintf(pw_t('LOX.BS_E_EINGANG'), '#2')),
            array(25, pw_t('LOX.BT_EVZ'), pw_t('LOX.P1_25_NAME'),
                  pw_t('LOX.P1_25_PARAM'),
                  sprintf(pw_t('LOX.BS_E_EINGANG'), '#24')),
            array(26, pw_t('LOX.BT_ODER'), pw_t('LOX.P1_26_NAME'),
                  '–',
                  'I1 = #11, I2 = #25'),
            array(27, pw_t('LOX.BT_VI'), $vi('sperrgrund'),
                  pw_t('LOX.P1_27_PARAM'),
                  pw_t('LOX.BS_E_IMPORT')),
            array(28, pw_t('LOX.BT_STATUS'), pw_t('LOX.P1_28_NAME'),
                  pw_t('LOX.P1_28_PARAM'),
                  'V1 = ' . sprintf(pw_t('LOX.BS_AUSGANG_VON'), $vi('sperre'), '#1') . ', ' . 'V2 = ' . '#27' . ', ' . 'V3 = ' . '#23'),
        ),
        'schritte' => array(
            pw_t('LOX.P1_SCHRITT1'),
            sprintf(pw_t('LOX.P1_SCHRITT2'), pw_eingangsname($thema, '…')),
            sprintf(pw_t('LOX.P1_SCHRITT3'), $thema),
            pw_t('LOX.P1_SCHRITT4'),
            pw_t('LOX.P1_SCHRITT5'),
            sprintf(pw_t('LOX.P1_SCHRITT6'), $vi('lauf_s_tag'), $vi('starts_tag')),
            pw_t('LOX.P1_SCHRITT7'),
            sprintf(pw_t('LOX.P1_SCHRITT8'), $vi('watt')),
        ),
        'hinweise' => array(
            pw_t('LOX.P1_H1'),
            pw_t('LOX.P1_H2'),
            pw_t('LOX.P1_H3'),
            pw_t('LOX.P1_H4'),
            pw_t('LOX.P1_H5'),
            pw_t('LOX.P1_H6'),
        ),
        'zu' => array(
            pw_t('LOX.BSP_ZU1'),
            pw_t('LOX.BSP_ZU4'),
            sprintf(pw_t('LOX.BSP_ZU6'), '#10'),
        ),
    );
    $seiten[] = array(
        'seite' => pw_t('LOX.P2_SEITE'),
        'bild' => 'einbindung_loxone_betrieb.png',
        'zeilen' => array(
            array(1, pw_t('LOX.BT_VI'), $vi('laeuft'),
                  pw_t('LOX.P2_01_PARAM'),
                  pw_t('LOX.BS_E_IMPORT')),
            array(2, pw_t('LOX.BT_VI'), $vi('watt'),
                  pw_t('LOX.P2_02_PARAM'),
                  pw_t('LOX.BS_E_IMPORT')),
            array(3, pw_t('LOX.BT_VI'), $vi('lauf_s'),
                  pw_t('LOX.P2_03_PARAM'),
                  pw_t('LOX.BS_E_IMPORT')),
            array(4, pw_t('LOX.BT_VI'), $vi('letzter_lauf_s'),
                  pw_t('LOX.P2_04_PARAM'),
                  pw_t('LOX.BS_E_IMPORT')),
            array(5, pw_t('LOX.BT_VI'), $vi('lauf_s_tag'),
                  pw_t('LOX.P2_05_PARAM'),
                  pw_t('LOX.BS_E_IMPORT')),
            array(6, pw_t('LOX.BT_VI'), $vi('starts_tag'),
                  pw_t('LOX.P2_06_PARAM'),
                  pw_t('LOX.BS_E_IMPORT')),
            array(7, pw_t('LOX.BT_VI'), $vi('laengster_tag'),
                  pw_t('LOX.P2_07_PARAM'),
                  pw_t('LOX.BS_E_IMPORT')),
            array(8, pw_t('LOX.BT_VI'), $vi('lauf_s_vortag'),
                  pw_t('LOX.P2_08_PARAM'),
                  pw_t('LOX.BS_E_IMPORT')),
            array(9, pw_t('LOX.BT_VI'), $vi('starts_vortag'),
                  pw_t('LOX.P2_09_PARAM'),
                  pw_t('LOX.BS_E_IMPORT')),
            array(10, pw_t('LOX.BT_VI'), $vi('betrieb_h'),
                  pw_t('LOX.P2_10_PARAM'),
                  pw_t('LOX.BS_E_IMPORT')),
            array(11, pw_t('LOX.BT_VI'), $vi('ruht_s'),
                  pw_t('LOX.P2_11_PARAM'),
                  pw_t('LOX.BS_E_IMPORT')),
            array(12, pw_t('LOX.BT_VI'), $vi('zeitsprung'),
                  pw_t('LOX.P2_12_PARAM'),
                  pw_t('LOX.BS_E_IMPORT')),
            array(13, pw_t('LOX.BT_VI'), $vi('volt'),
                  pw_t('LOX.P2_13_PARAM'),
                  pw_t('LOX.BS_E_IMPORT')),
            array(14, pw_t('LOX.BT_VI'), $vi('ampere'),
                  pw_t('LOX.P2_14_PARAM'),
                  pw_t('LOX.BS_E_IMPORT')),
            array(15, pw_t('LOX.BT_VI'), $vi('hertz'),
                  pw_t('LOX.P2_15_PARAM'),
                  pw_t('LOX.BS_E_IMPORT')),
            array(16, pw_t('LOX.BT_VI'), $vi('quelle_online'),
                  pw_t('LOX.P2_16_PARAM'),
                  pw_t('LOX.BS_E_IMPORT')),
            array(17, pw_t('LOX.BT_VI'), $vi('sperre'),
                  pw_t('LOX.P2_17_PARAM'),
                  pw_t('LOX.BS_E_IMPORT')),
            array(18, pw_t('LOX.BT_STATUS'), pw_t('LOX.P2_18_NAME'),
                  pw_t('LOX.P2_18_PARAM'),
                  'V1 = #1, V2 = #2, V3 = #3, V4 = #11, V5 = #17, V6 = #4'),
            array(19, pw_t('LOX.BT_STATUS'), pw_t('LOX.P2_19_NAME'),
                  pw_t('LOX.P2_19_PARAM'),
                  'V1 = #5, V2 = #6, V3 = #7, V4 = #8, V5 = #9, V6 = #10'),
            array(20, pw_t('LOX.BT_STATUS'), pw_t('LOX.P2_20_NAME'),
                  pw_t('LOX.P2_20_PARAM'),
                  'V1 = #13, V2 = #14, V3 = #15, V4 = #16, V5 = #12'),
            array(21, pw_t('LOX.BT_SWS'), pw_t('LOX.P2_21_NAME'),
                  pw_t('LOX.P2_21_PARAM'),
                  sprintf(pw_t('LOX.BS_E_EINGANG'), '#13')),
            array(22, pw_t('LOX.BT_SWS'), pw_t('LOX.P2_22_NAME'),
                  pw_t('LOX.P2_22_PARAM'),
                  sprintf(pw_t('LOX.BS_E_EINGANG'), '#13')),
            array(23, pw_t('LOX.BT_UND'), pw_t('LOX.P2_23_NAME'),
                  '–',
                  'I1 = #21, I2 = #22'),
            array(24, pw_t('LOX.BT_EVZ'), pw_t('LOX.P2_24_NAME'),
                  pw_t('LOX.P2_24_PARAM'),
                  sprintf(pw_t('LOX.BS_E_EINGANG'), '#23')),
            array(25, pw_t('LOX.BT_BENACHR'), pw_t('LOX.P2_25_NAME'),
                  pw_t('LOX.P2_25_PARAM'),
                  sprintf(pw_t('LOX.BS_E_EINGANG'), '#24')),
        ),
        'schritte' => array(
            pw_t('LOX.P2_SCHRITT1'),
            sprintf(pw_t('LOX.P2_SCHRITT2'), $vi('lauf_s_tag'), $vi('starts_tag'), $vi('sperre'), $vi('watt')),
            pw_t('LOX.P2_SCHRITT3'),
            pw_t('LOX.P2_SCHRITT4'),
            pw_t('LOX.P2_SCHRITT5'),
        ),
        'hinweise' => array(
            pw_t('LOX.P2_H1'),
            pw_t('LOX.P2_H2'),
            pw_t('LOX.P2_H3'),
            pw_t('LOX.P2_H4'),
        ),
        'zu' => array(
        ),
    );
    return array('text' => pw_t('LOX.S7_TEXT'), 'seiten' => $seiten);
}

/* ---------------- Sprache ---------------- */

function pw_sprache()
{
    $s = 'de';
    if (class_exists('LBSystem', false) && method_exists('LBSystem', 'lblanguage')) {
        $s = strtolower(substr((string) LBSystem::lblanguage(), 0, 2)) ?: 'de';
    } elseif (getenv('LBLANG')) {
        $s = strtolower(substr((string) getenv('LBLANG'), 0, 2));
    }
    return $s === 'en' ? 'en' : 'de';
}

function pw_langdir()
{
    $p = pw_paths();
    foreach (array(
        $p['home'] . '/templates/plugins/' . $p['plugin'] . '/lang',
        dirname(dirname(__DIR__)) . '/templates/lang',
    ) as $k) {
        if (is_dir($k) && is_file($k . '/language_de.ini')) { return $k; }
    }
    return '';
}

function pw_sprache_fehlt() { return pw_langdir() === ''; }

/**
 * Der EINE Satz, der ohne Sprachdatei lesbar sein muss.
 *
 * Bis 0.9.7 holte die Warnung "Sprachdateien fehlen" ihren Text aus der
 * Sprachdatei, die gerade fehlt - im Warnkasten stand woertlich
 * "ALLG.SPRACHE_FEHLT", und auf der Seite standen 85 weitere rohe Schluessel.
 * Gemessen am 28.08.2026 mit leerem Sprachordner.
 */
function pw_sprache_notfall()
{
    return pw_sprache() === 'en'
        ? 'The language files were not found &mdash; the page shows the raw keys. Please reinstall the plugin.'
        : 'Die Sprachdateien wurden nicht gefunden &mdash; angezeigt werden die Schl&uuml;ssel. Bitte das Plugin neu installieren.';
}

function pw_t($schluessel)
{
    static $texte = null;
    if ($texte === null) {
        $texte = array();
        $dir = pw_langdir();
        if ($dir !== '') {
            $de = @parse_ini_file($dir . '/language_de.ini', true, INI_SCANNER_RAW) ?: array();
            $en = @parse_ini_file($dir . '/language_en.ini', true, INI_SCANNER_RAW) ?: array();
            // Englisch als Rueckfallebene unter Deutsch mischen
            $texte = (pw_sprache() === 'en') ? array_replace_recursive($de, $en) : array_replace_recursive($en, $de);
        }
    }
    list($a, $s) = array_pad(explode('.', $schluessel, 2), 2, '');
    return isset($texte[$a][$s]) ? $texte[$a][$s] : $schluessel;
}

/**
 * Der Hinweis zum MQTT-Abo - in der Fassung, die zum GATEWAY passt.
 *
 * Drei Ausgaenge: ist die Fassung nicht feststellbar, werden BEIDE Faelle
 * genannt statt einer behauptet. Bis 0.9.7 hing nur der Fliesstext daran;
 * Ueberschrift und Abo-Kasten forderten auch unter V2 zum Eintragen auf.
 * Seit 0.9.8 haengen alle drei an dieser einen Funktion.
 */
function pw_abo_lage()
{
    $m = pw_mqtt_gateway_info();
    $f = $m['fassung'];
    if (!$m['gefunden'] || $f <= 0) { return 'unbekannt'; }
    return $f >= 2 ? 'v2' : 'v1';
}

function pw_abo_text()
{
    $lage = pw_abo_lage();
    if ($lage === 'unbekannt') { return pw_t('LOX.ABO_UNBEKANNT'); }
    $f = pw_gateway_fassung();
    $gemessen = ' <span class="sm-mono">'
              . sprintf(pw_t('LOX.ABO_GEMESSEN'), $f) . '</span>';
    return pw_t($lage === 'v2' ? 'LOX.ABO_V2' : 'LOX.S2_TEXT') . $gemessen;
}

function pw_abo_titel()
{
    /* Drei Lagen, drei Ueberschriften - nicht zwei.
     *
     * Bis 0.9.11 fiel die Lage "unbekannt" auf S2_TITEL zurueck, also auf
     * "Schritt 2: Abo im MQTT-Gateway EINTRAGEN". Der Text darunter
     * (ABO_UNBEKANNT) nennt in diesem Fall ausdruecklich BEIDE Faelle -
     * "Fassung 1: ohne den Eintrag ... / Fassung 2: einzutragen ist nichts" -,
     * waehrend die Ueberschrift schon eine Anweisung gab. Fuer jede Anlage
     * mit Gateway V2, deren Fassung sich nicht lesen liess, stand dort das
     * Falsche, und zwar in der groesseren Schrift.
     *
     * Eine EINE neutrale Ueberschrift fuer alle drei Lagen waere die
     * schlechtere Antwort gewesen: bei bekannter Fassung darf und soll der
     * Reiter deutlich sein. Neutral wird nur der Fall, in dem wirklich
     * nichts bekannt ist. */
    $lage = pw_abo_lage();
    if ($lage === 'v2')        { return pw_t('LOX.S2_TITEL_V2'); }
    if ($lage === 'unbekannt') { return pw_t('LOX.S2_TITEL_UNBEKANNT'); }
    return pw_t('LOX.S2_TITEL');
}

/* ==================================================================
 * Sicherung
 * ================================================================== */

/**
 * Die Sicherungsdatei bauen - ueber das gemeinsame Sicherungsmodul.
 *
 * 1.0.25: Kopf und Inhalt baut sicherung_bauen() (webfrontend/html/sicherung.php,
 * Abschrift der Stammfassung, Auftrag des Hausherrn 18.11.2026 "Ja, umbauen") aus
 * der Beschreibung pw_sicherung_beschreibung(). Wie bisher: der Kopf traegt das
 * Kennzeichen _plugin = pumpenwacht (seit 0.9.8, Namensform, bleibt), _fassung und
 * _stand; die Datei traegt die VOLLE Konfiguration samt Aktionstoken, SignalBot-Token
 * und aller Pumpen - ohne das Geheimnis des Formularmerkmals (O5, 1.0.4), ohne die
 * Sprechtoken und ohne den Vermerk ansage_token_herkunft ('nie_aus_datei', 'sichern').
 * Wuerde das eigene Zurueckspielen die Datei abweisen, sagt es der Kopf _warnung, nur
 * mit Namen.
 *
 * Rueckgabe: der Text der Datei oder false.
 */
function pw_sicherung_bauen($cfg = null)
{
    $cfg = $cfg === null ? pw_config() : $cfg;
    $js = sicherung_json(sicherung_bauen(pw_sicherung_beschreibung(), is_array($cfg) ? $cfg : array()));
    return $js === '' ? false : $js;
}

/**
 * 1.0.25: Die Vorgaben der Sicherung - die globalen Schluessel in der Reihenfolge von
 * pw_global_schluessel() und die Pumpenliste mit EINER Pumpe nach pw_vorgaben_pumpe(),
 * so wie pw_wandern() eine frische Konfiguration bildet. Die Schluessel einer Pumpe
 * stehen NICHT oben: oben standen sie nur in der flachen Form bis 0.9.14.
 */
function pw_sicherung_vorgaben()
{
    $v = pw_vorgaben();
    $aus = array();
    foreach (pw_global_schluessel() as $g) {
        if (array_key_exists($g, $v)) { $aus[$g] = $v[$g]; }
    }
    $aus['pumpen'] = array(pw_vorgaben_pumpe());
    return $aus;
}

/**
 * 1.0.25: Die Schluessel oben, die eine aeltere Sicherung dieser Linie noch nicht
 * kennen konnte. Fehlen sie, behalten sie den geltenden Wert, und die Meldung nennt
 * sie (Regeln/05, Welle 1 Nr. 6). Gemessen 18.11.2026 an pw_vorgaben() und
 * pw_global_schluessel() aller Archive 0.9.9 bis 1.0.24: SignalBot seit 1.0.5, die
 * Ansage (tts und die sieben Anlaesse) seit 1.0.7, die Haken der Befehlsbruecke seit
 * 1.0.14, "Wann gesprochen wird" seit 1.0.16. aktionstoken und mqtt_ein schreibt jede
 * Fassung mit Kopf; die Pumpenliste jede ab 1.0.0 (davor: pw_sicherung_flach()).
 *
 * Bis 1.0.24 setzte eine Sicherung ohne die Haken der Befehlsbruecke beide auf 0;
 * seit 1.0.25 behalten sie den geltenden Wert wie jeder spaetere Schluessel.
 */
function pw_sicherung_spaete_schluessel()
{
    return array('signal_ein', 'signal_dringend', 'signal_ordner', 'signal_token', 'signal_an',
                 'tts', 'ansage_trockenlauf', 'ansage_ueberlast', 'ansage_dauerlauf', 'ansage_schaltspiel',
                 'ansage_kein_anlauf', 'ansage_still', 'ansage_ruht',
                 'befehle_mqtt_ein', 'befehle_mqtt_steuern', 'ansage_regeln',
                 'meldung',      // 1.0.29: aeltere Sicherungen kennen den Block nicht - er behaelt den geltenden Wert
                 'schaubild');
}

/**
 * 1.0.27: Die Schluessel EINER Pumpe, die eine aeltere Sicherung dieser Linie noch nicht
 * kennen konnte. Fehlen sie in einer Pumpe der Datei, behalten sie den geltenden Wert
 * dieser Pumpe, und die Meldung nennt sie; eine Pumpe, die es hier nicht gibt, bekommt
 * beim naechsten Lesen die Vorgabe (pw_cfg_vervollstaendigen()). ueberlast_s seit 1.0.27.
 */
function pw_sicherung_spaete_pumpenschluessel()
{
    return array('ueberlast_s');
}

/**
 * 1.0.25: Die Beschreibung dieser Linie fuer das gemeinsame Sicherungsmodul.
 *
 * - Kennzeichen pumpenwacht (seit 0.9.8 im Kopf jeder Sicherung, Namensform).
 * - Oben die globalen Schluessel; jeder Wert geht durch pw_wert_pruefen(), dieselbe
 *   Positivliste wie im Formular, und wird in dessen Normalform uebernommen.
 * - pumpen: eine Liste, zugeordnet ueber die Kennung id (Regel 3 des Moduls je Pumpe).
 *   Jede Pumpe traegt jeden Schluessel aus pw_vorgaben_pumpe() - so schreibt es jede
 *   Fassung seit 1.0.0 -, sonst wird die Datei abgewiesen ('pflicht'); ausgenommen die
 *   spaeten Schluessel einer Pumpe (pw_sicherung_spaete_pumpenschluessel(), 1.0.27). Kennung,
 *   Doppel, Praefixe und Rueckkopplung des Quell-Themas wie bis 1.0.24 geprueft.
 * - tts: der Block der gemeinsamen Sprachausgabe ohne Sprechtoken; traegt die Datei
 *   eines, wird sie abgewiesen. ansage_regeln: geprueft mit ansage_regeln_wert().
 * - Vermerke, die nie aus einer Datei kommen und ihren geltenden Wert behalten:
 *   formgeheim (Geheimnis des Formularmerkmals, gehoert nicht in eine Sicherung) und
 *   ansage_token_herkunft.
 * - 'alt': die Schluessel einer Pumpe, wie sie die flache Form bis 0.9.14 oben trug;
 *   aus ihnen baut pw_sicherung_flach() die eine Pumpe (Uebergang, Regel 19 des Moduls).
 *   Nur fuer eine Datei OHNE Pumpenliste: $roh ist die Datei, die zurueckgespielt wird.
 *   Traegt sie 'pumpen' (jede Sicherung seit 1.0.0), ist ein Schluessel einer Pumpe oben
 *   unbekannt - er wird verworfen und mit Namen genannt (Regel 2 des Moduls; Frage 25
 *   der Nacht 18.11.2026, Entscheidung des Hausherrn 18.11.2026 "Ich folge deinen
 *   Empfehlungen"). Die erste Bauform von 1.0.25 (unveroeffentlicht) uebersprang ihn auch
 *   dort still ueber 'alt'; 1.0.24 wies die ganze Datei ab (SICH_FREMD). Ohne $roh (Sichern,
 *   Haken, Meldungen) bleibt 'alt' wie fuer die flache Form; sicherung_bauen() schreibt
 *   ohnehin keinen Schluessel aus 'alt'.
 * Eine Sicherung ganz ohne Kopf (bis 0.9.7) wird abgewiesen (Regeln/05 Regel 1); bis
 * 1.0.24 wurde sie angenommen.
 */
function pw_sicherung_beschreibung($roh = null)
{
    $alt = array_keys(pw_vorgaben_pumpe());
    if (is_string($roh)) {
        /* Dieselbe Lesung wie im Modul (sicherung_lesen(): eine UTF-8-BOM vorn faellt weg), nur um die Form zu
         * erkennen; geprueft wird die Datei danach vom Modul. */
        $d = json_decode(substr($roh, 0, 3) === "\xEF\xBB\xBF" ? substr($roh, 3) : $roh, true);
        if (is_array($d) && array_key_exists('pumpen', $d)) {
            $alt = array();
        }
    }
    $werk = array_keys(ansage_werk_block());
    $tts_knoten = array('ziele' => sicherung_liste(array('art', 'wo', 'laut', 'sprache', 'ein'))
                                   + array('fehlt' => 'behalten'));
    foreach (array_diff($werk, ansage_geheim()) as $n) {
        if (!isset($tts_knoten[$n])) { $tts_knoten[$n] = array('art' => 'wert', 'fehlt' => 'behalten'); }
    }
    $rg_knoten = array();
    foreach (array_keys(ansage_regeln_vorgaben()) as $n) {
        $rg_knoten[$n] = array('art' => 'wert', 'fehlt' => 'behalten');
    }
    $pk = array();
    foreach (array_keys(pw_vorgaben_pumpe()) as $n) {
        /* 1.0.27: ein Schluessel einer Pumpe, den aeltere Sicherungen noch nicht kennen konnten, behaelt seinen
         * geltenden Wert (Regeln/05, Regel 6) - sonst wiese 1.0.27 jede Sicherung bis 1.0.26 ab. */
        $pk[$n] = array('art' => 'wert',
                        'fehlt' => in_array($n, pw_sicherung_spaete_pumpenschluessel(), true) ? 'behalten' : 'pflicht');
    }
    $schluessel = array(
        'pumpen' => sicherung_liste(array_keys(pw_vorgaben_pumpe()), 'id', $pk)
                    + array('pruefen' => 'pw_sicherung_pumpen_pruefen', 'wandeln' => 'pw_sicherung_pumpen_wandeln'),
        'tts' => sicherung_block(array_merge($werk, ansage_geheim()), $tts_knoten)
                 + array(
                     'sichern' => 'ansage_sicherung_bereinigen',
                     'pruefen' => function ($w, $k = '', $neu = null, $roh = null) {
                         /* Gemessen am Block der DATEI: Regel 3 des Moduls setzt ein leeres Feld vorher
                          * auf den geltenden Wert. */
                         $tm = ansage_sicherung_mangel($roh);
                         if ($tm) { return sprintf(pw_t('DURCHSAGE.SICH_TOKEN'), implode(', ', $tm)); }
                         $g = '';
                         if (!is_array($w) || ansage_wert_pruefen(ansage_sicherung_bereinigen($w), $g, pw_ansage_modi()) === null) {
                             return sprintf(pw_t('DURCHSAGE.SICH_WERT'), ansage_kennung_text($g, pw_ansage_k()));
                         }
                         return '';
                     },
                     'wandeln' => function ($w) {
                         $g = '';
                         return ansage_wert_pruefen(ansage_sicherung_bereinigen($w), $g, pw_ansage_modi());
                     }),
        'ansage_regeln' => sicherung_block(array_keys(ansage_regeln_vorgaben()), $rg_knoten)
                 + array(
                     'pruefen' => function ($w) {
                         $g = '';
                         if (ansage_regeln_wert($w, $g) === null) {
                             return sprintf(pw_t('DURCHSAGE.SICH_WERT'),
                                            ansage_kennung_text($g !== '' ? $g : 'M_R_BLOCK', pw_ansage_k()));
                         }
                         return '';
                     },
                     'wandeln' => function ($w) {
                         $g = '';
                         return ansage_regeln_wert($w, $g);
                     }),
        'meldung' => meld_sicherung_knoten(pw_meld_anlaesse(), pw_meld_k()),     // 1.0.29
        'schaubild' => schaubild_sicherung_knoten(array('t' => 'pw_t')),
    );
    /* Normalform wie im Formular: der Wert, den pw_wert_pruefen() zurueckgibt. */
    foreach (array_keys(pw_grenzen()) as $k) {
        if (!in_array($k, pw_global_schluessel(), true) || isset($schluessel[$k])) { continue; }
        $schluessel[$k] = array('art' => 'wert', 'wandeln' => function ($w) use ($k) {
            $e = pw_wert_pruefen($k, $w);
            return $e[0];
        });
    }
    foreach (pw_sicherung_spaete_schluessel() as $s) {
        if (!isset($schluessel[$s])) { $schluessel[$s] = array('art' => 'wert'); }
        $schluessel[$s]['fehlt'] = 'behalten';
    }
    return array(
        'kennzeichen' => 'pumpenwacht',
        'hinweis' => 'Sicherung des LoxBerry-Plugins Pumpenwaechter. '
                   . 'Sie enthaelt das Aktionstoken und gegebenenfalls das Token fuer '
                   . 'SignalBot - wie ein Kennwort behandeln. Die Sprechtoken der Sprachausgabe '
                   . 'sind nie enthalten.',
        /* _fassung aus der Plugin-Datenbank bzw. plugin.cfg ueber den Leser dieser Linie - keine Zahl im Code. */
        'fassung' => 'pw_fassung',
        'vorgaben' => pw_sicherung_vorgaben(),
        'schluessel' => $schluessel,
        'alt' => $alt,
        'nie_aus_datei' => array('formgeheim', 'ansage_token_herkunft'),
        'pruefen' => function ($k, $w) {
            $e = pw_wert_pruefen((string) $k, $w);
            return $e[1] === '' ? '' : sprintf(pw_t('SICHERUNG.K_WERT'), (string) $k);
        },
        'quer' => 'pw_sicherung_quer',
        'vorbehandeln' => 'pw_sicherung_flach',
        'vorbereiten' => 'pw_sicherung_vorbereiten',
        'jetzt' => 'pw_config',
        't' => 'pw_t',
        'e' => 'pw_e',
    );
}

/**
 * 1.0.25: Die Pumpenliste einer Sicherung pruefen - wie bis 1.0.24: jede Pumpe ein Feld,
 * die Kennung wie die Oberflaeche sie vergibt (O6, pw_kennung_gueltig()), keine Kennung
 * doppelt, jeder Wert durch pw_wert_pruefen() (auch der Name). Eine leere Liste ist keine
 * Konfiguration - ohne Pumpe waere die Oberflaeche leer. Rueckgabe: Liste der
 * Beanstandungen mit Namen (pumpen[N].feld), nie mit Werten.
 */
function pw_sicherung_pumpen_pruefen($w, $k = 'pumpen', $neu = null, $roh = null)
{
    if (!is_array($w) || $w === array() || array_keys($w) !== range(0, count($w) - 1)) {
        return sprintf(pw_t('SICHERUNG.K_WERT'), 'pumpen');
    }
    $aus = array();
    $ids = array();
    foreach ($w as $i => $p) {
        $n = 'pumpen[' . ($i + 1) . ']';
        if (!is_array($p)) {
            $aus[] = sprintf(pw_t('SICHERUNG.K_WERT'), $n);
            continue;
        }
        foreach ($p as $f => $v) {
            if ($f === 'id') {
                if (!pw_kennung_gueltig($v) || isset($ids[$v])) {
                    $aus[] = sprintf(pw_t('SICHERUNG.K_WERT'), $n . '.id');
                } else {
                    $ids[$v] = true;
                }
                continue;
            }
            $e = pw_wert_pruefen((string) $f, $v);
            if ($e[1] !== '') { $aus[] = sprintf(pw_t('SICHERUNG.K_WERT'), $n . '.' . $f); }
        }
    }
    return $aus;
}

/** 1.0.25: Die Pumpenliste in die Normalform des Formulars bringen (nach bestandener Pruefung). */
function pw_sicherung_pumpen_wandeln($w)
{
    foreach ($w as $i => $p) {
        foreach ($p as $f => $v) {
            if ($f === 'id') { continue; }
            $e = pw_wert_pruefen((string) $f, $v);
            if ($e[1] === '') { $w[$i][$f] = $e[0]; }
        }
    }
    return $w;
}

/**
 * 1.0.25: Pruefungen ueber die ganze Datei, wie bis 1.0.24: zwei Pumpen mit demselben
 * oder einem verschachtelten Themenpraefix, und ein Quell-Thema, das die eigenen Themen
 * trifft (B4) - beides weist die Datei ab.
 */
function pw_sicherung_quer($neu, $r = null, $daten = null)
{
    $aus = array();
    if (!is_array($neu)) { return $aus; }
    foreach (pw_praefixe_pruefen($neu) as $d) { $aus[] = array('pumpen', sprintf(pw_t('EINST.SICH_PRAEFIX'), $d)); }
    /* 1.0.29: kein Praefix auf einem gemeinsamen Bereich unter haus/ (Regeln/07) - wie im Formular. */
    foreach ((isset($neu['pumpen']) && is_array($neu['pumpen'])) ? $neu['pumpen'] : array() as $pw_p) {
        if (is_array($pw_p) && isset($pw_p['mqtt_topic']) && is_string($pw_p['mqtt_topic'])
            && hb_bereich(pw_mqtt_thema_saeubern($pw_p['mqtt_topic'])) !== '') {
            $aus[] = array('pumpen', pw_e($pw_p['mqtt_topic']) . ': ' . pw_e(sprintf(pw_t('HAUSBEREICH.SICH_W'),
                hb_bereich(pw_mqtt_thema_saeubern($pw_p['mqtt_topic'])))));
        }
    }
    foreach (pw_quelle_kollisionen($neu) as $d) { $aus[] = array('pumpen', sprintf(pw_t('EINST.SICH_ECHO'), $d)); }
    return $aus;
}

/**
 * 1.0.25: Uebergangsregel fuer die flache Form (Sicherungen 0.9.8 bis 0.9.14, Kopf mit
 * _plugin = pumpenwacht, aber noch ohne Pumpenliste): die Schluessel der einen Pumpe
 * standen oben. Wie pw_wandern() und wie bis 1.0.24 wird daraus EINE Pumpe mit der
 * Kennung aus pw_vorgaben_pumpe(); was die Datei nicht nennt, behaelt den Wert der
 * Pumpe mit dieser Kennung (sonst die Vorgabe), ein leerer Wert ueberschreibt keinen
 * gefuellten. Die Werte gehen danach durch dieselbe Pruefung wie jede Pumpenliste. Die
 * Meldung nennt pumpen als "nach einer Uebergangsregel abgeleitet" (Regel 19 des Moduls).
 * Traegt die Datei eine Pumpenliste oder keinen Schluessel einer Pumpe, aendert sich
 * nichts.
 */
function pw_sicherung_flach($bereit, $jetzt, $daten)
{
    if (!is_array($daten) || array_key_exists('pumpen', $daten)) { return $bereit; }
    $vp = pw_vorgaben_pumpe();
    $eine = array();
    foreach ($daten as $k => $w) {
        $k = (string) $k;
        if ($k !== 'id' && array_key_exists($k, $vp)) { $eine[$k] = $w; }
    }
    if (!$eine) { return $bereit; }
    $id = (string) $vp['id'];
    $ziel = null;
    foreach ((is_array($jetzt) && isset($jetzt['pumpen']) && is_array($jetzt['pumpen'])) ? $jetzt['pumpen'] : array() as $p) {
        if (is_array($p) && isset($p['id']) && (string) $p['id'] === $id) { $ziel = $p; break; }
    }
    $pumpe = array('id' => $id);
    foreach ($vp as $f => $v) {
        if ($f === 'id') { continue; }
        $j = ($ziel !== null && array_key_exists($f, $ziel)) ? $ziel[$f] : $v;
        $pumpe[$f] = (array_key_exists($f, $eine) && !sicherung_leer_bleibt($eine[$f], $j)) ? $eine[$f] : $j;
    }
    $bereit['pumpen'] = array($pumpe);
    return $bereit;
}

/**
 * 1.0.25: Vor dem Speichern - der Block der Sprachausgabe in seiner Normalform, die
 * geltenden Sprechtoken bleiben (sie stehen nie in einer Sicherung). Behaelt der Block
 * als Ganzes den geltenden Wert (Sicherung vor 1.0.7), bleibt er, wie er ist.
 */
function pw_sicherung_vorbereiten($neu, $jetzt, $r)
{
    if (!in_array('tts', $r['fehlt_behalten'], true) && isset($neu['tts']) && is_array($neu['tts'])) {
        $jt = (is_array($jetzt) && isset($jetzt['tts']) && is_array($jetzt['tts'])) ? $jetzt['tts'] : array();
        list($tv) = ansage_vervollstaendigen($neu['tts'], 'aus');
        $neu['tts'] = ansage_sicherung_tokens_behalten($tv, $jt);
    }
    return $neu;
}

/**
 * Warum ist der Zustand "unbekannt"? - die naechste Ursache, nicht die erste.
 *
 * "unbekannt" heisst immer dasselbe: es liegt kein brauchbarer Messwert vor.
 * WARUM keiner vorliegt, ist aber bekannt, und der Anwender kann es der Seite
 * bisher nicht ansehen. Am 29.08.2026 hat jemand daraus auf einen Fehler in
 * der Modellauswahl geschlossen - die Modellauswahl traegt nur Schwellen ein
 * und hat mit dem Messwert nichts zu tun.
 *
 * Rueckgabe: array($schluessel, $fertigerText) - oder array('', ''), wenn es
 * nichts zu erklaeren gibt.
 *
 * Der Text wird HIER fertiggestellt und nicht beim Aufrufer: ein
 * sprintf(pw_t($veraenderlich), ...) kann
 * Werkzeuge/sprachplatzhalter_pruefen.py nicht lesen - es versteht nur einen
 * festen Schluessel. Was ein Werkzeug nicht lesen kann, ist nicht geprueft,
 * und "es stimmt trotzdem" ist keine Messung. Der Schluessel steht daneben,
 * damit Pruefstuecke die Lage benennen koennen.
 *
 * Sie wird NUR gerufen, wenn wirklich "unbekannt" angezeigt wird - dann kostet
 * das command -v fuer mosquitto_sub einmal je Seitenaufbau, und nur in der
 * Lage, in der die Antwort zaehlt.
 */
function pw_unbekannt_grund($cfg = null, $stand = null, $jetzt = null)
{
    $cfg = $cfg === null ? pw_pumpe(pw_config()) : $cfg;
    $stand = $stand === null ? pw_stand() : $stand;
    $jetzt = $jetzt === null ? time() : $jetzt;

    $quelle = (string) $cfg['quelle'];
    $mqtt = ($quelle === 'mqtt');
    $thema = trim((string) $cfg['quelle_topic']);

    /* Die Frist WIRD NICHT ZWEITAUSGERECHNET: dieselbe Zeile wie in
     * pw_felder(), samt des Rueckfalls auf 'zeit'. Rechnen beide getrennt,
     * koennen sie auseinanderlaufen - und ein Text, der etwas anderes sagt
     * als die Kachel darueber, ist schlimmer als gar keiner. */
    $letzte = pw_zahl(isset($stand['quelle_ts']) ? $stand['quelle_ts']
                      : (isset($stand['zeit']) ? $stand['zeit'] : 0), 0.0);
    $alt = $letzte > 0 ? (int) ($jetzt - $letzte) : -1;
    $frist = (int) pw_zahl(isset($cfg['stale_s']) ? $cfg['stale_s'] : 300, 300.0);
    $veraltet = ($alt < 0 || $alt > $frist);

    /* Liegt ein frischer Messwert vor, gibt es NICHTS zu erklaeren - dann
     * schweigt sie. Der erste Wurf erfand hier einen Grund ("seit 11
     * Sekunden kein Messwert"), obwohl der Wert 11 Sekunden alt und damit
     * tadellos frisch war. Eine Erklaerung, die es sich notfalls ausdenkt,
     * ist schlimmer als keine. Gefunden von pw99_grund.py. */
    if (!$veraltet) { return array('', ''); }

    /* ---- 1. Es kam noch NIE etwas. Das ist eine Einrichtungsfrage. ---- */
    if ($letzte <= 0) {
        if (!$mqtt) {
            return array('GRUND.NIE_LOXONE', pw_t('GRUND.NIE_LOXONE'));
        }
        if ($thema === '') {
            return array('GRUND.NIE_THEMA', pw_t('GRUND.NIE_THEMA'));
        }
        if (!pw_hat_mosquitto()) {
            return array('GRUND.NIE_MOSQUITTO', pw_t('GRUND.NIE_MOSQUITTO'));
        }
        if (pw_dienst_alter() < 0) {
            return array('GRUND.NIE_ZUHOERER', pw_t('GRUND.NIE_ZUHOERER'));
        }
        return array('GRUND.NIE_WARTEN',
                 sprintf(pw_t('GRUND.NIE_WARTEN'), pw_e($thema)));
    }

    /* ---- 2. Es kam lange nichts mehr. Das ist eine Betriebsfrage. ---- */
    $alt = (int) max(0, $alt);
    if (!$mqtt) {
        return array('GRUND.ALT_LOXONE',
                 sprintf(pw_t('GRUND.ALT_LOXONE'), (string) $alt));
    }
    /* Die Abmeldung des Zaehlers zuerst: sie ist die naehere Ursache. Ein
     * Zuhoerer, der laeuft, aber nichts hoert, weil das Geraet weg ist, ist
     * kein Fehler des Zuhoerers. */
    if (isset($stand['quelle_online']) && (int) $stand['quelle_online'] === 0) {
        return array('GRUND.ALT_ABGEMELDET',
                 sprintf(pw_t('GRUND.ALT_ABGEMELDET'), (string) $alt));
    }
    if (pw_dienst_alter() < 0) {
        return array('GRUND.ALT_ZUHOERER',
                 sprintf(pw_t('GRUND.ALT_ZUHOERER'), (string) $alt));
    }
    return array('GRUND.ALT_MQTT',
                 sprintf(pw_t('GRUND.ALT_MQTT'), (string) $alt));
}


/* ==================================================================
 * Selbstpruefung - beantwortet OHNE Loxone, ob die Einrichtung traegt
 * ==================================================================
 *
 * ok = 1 Haken, 0 Kreuz, 2 Strich ("nicht feststellbar"). Ein Strich ist
 * ausdruecklich KEIN Haken: was nicht gemessen werden konnte, sagt das. Und
 * die Zusammenfassung darf nicht besser aussehen als ihr schlechtester
 * Punkt - sie zaehlt Haken, Kreuze UND Striche getrennt.
 *
 * Die URSACHE steht vor der WIRKUNG: "Kommt ueberhaupt etwas an?" erklaert
 * das Ergebnis aller folgenden Zeilen und steht deshalb oben.
 */
function pw_selbstpruefung($cfg = null)
{
    $cfg = $cfg === null ? pw_pumpe(pw_config()) : $cfg;
    /* Der Zustand DIESER Pumpe. Ohne Kennung waere es der der ersten - und
     * bei der Sumpfpumpe stuende dann die Anlieferung des Hauswasserwerks:
     * ein gruener Haken, waehrend die Sumpfpumpe seit Tagen still ist.
     * Gefunden von pw10_reiter_test.py, nicht beim Lesen. */
    $stand = pw_stand(isset($cfg['id']) ? (string) $cfg['id'] : null);
    $m = pw_mqtt_gateway_info();
    $p = pw_paths();
    $z = array();
    $add = function ($schl, $ok, $text = '') use (&$z) {
        $z[] = array('bez' => $schl, 'ok' => (int) $ok, 'text' => (string) $text);
    };

    /* --- Ursache zuerst --- */
    $quelle = pw_zahl(isset($stand['quelle_ts']) ? $stand['quelle_ts'] : 0, 0.0);
    $alter = $quelle > 0 ? (int) (time() - $quelle) : -1;
    $stale = (int) pw_zahl($cfg['stale_s'], 300.0);
    /* Die wichtigste Zeile der Tabelle darf ihre Spalte nicht leer
     * lassen: ein Kreuz ohne Zahl laesst offen, ob nie ein Messwert kam
     * oder der letzte zu alt ist. Am Geraet stand am 28.08.2026 genau
     * das - Kreuz, Spalte leer. */
    $add('PRUEF.ANLIEFERUNG', $alter < 0 ? 0 : ($alter <= $stale ? 1 : 0),
         $alter < 0 ? pw_t('PRUEF.NIE')
                    : ($alter . ' s / ' . $stale . ' s'));

    $takt = pw_takt($stand);
    $add('PRUEF.TAKT', $takt['urteil'] === 'zyklisch' ? 1 : ($takt['urteil'] === 'zu_wenig' ? 2 : 0),
         $takt['urteil'] === 'zu_wenig' ? (string) $takt['anzahl']
             : ($takt['mittlerer'] . ' s / ' . $takt['laengster'] . ' s'));

    /* --- Der eigene Endpunkt --- */
    $add('PRUEF.TOKEN', trim((string) $cfg['aktionstoken']) !== '' ? 1 : 0, '');
    list($ok_e, $txt_e) = pw_endpunkt_probe($cfg);
    $add('PRUEF.ENDPUNKT', $ok_e, $txt_e);

    /* --- MQTT --- */
    $add('PRUEF.GATEWAY', $m['gefunden'] ? 1 : 2,
         $m['gefunden'] ? ('V' . ($m['fassung'] > 0 ? $m['fassung'] : '?')) : '');
    $add('PRUEF.AUTOSTART', !$m['gefunden'] ? 2 : ($m['autostart'] ? 1 : 0), '');
    /* C6 (1.0.4): ist die Veroeffentlichung an und fehlt der Port, ist das
     * ein Kreuz - ohne ihn kommt in Loxone nichts an. Bis 1.0.3 stand
     * ohne Mqtt-Abschnitt ein Strich, und der Takt meldete Erfolg. */
    $add('PRUEF.UDP', $m['udpport'] > 0 ? 1 : (($m['gefunden'] || !empty($cfg['mqtt_ein'])) ? 0 : 2),
         $m['udpport'] > 0 ? (string) $m['udpport'] : '');
    $add('PRUEF.MQTT_EIN', !empty($cfg['mqtt_ein']) ? 1 : 2, pw_mqtt_thema($cfg));

    /* --- Die Pumpen gegeneinander ---
     *
     * Diese Zeile gilt fuer ALLE Pumpen, nicht fuer die gewaehlte: zwei
     * gleiche Themenpraefixe sind kein Mangel EINER Pumpe. Sie steht
     * trotzdem in jeder Tabelle - wer sie nur unter einer Pumpe zeigte,
     * versteckte sie vor dem, der zufaellig eine andere ansieht.
     *
     * pw_praefixe_pruefen() gab es seit dem Umbau, gefragt hat sie
     * niemand. Ein Praefix, das ein anderes verschluckt ("pumpe" und
     * "pumpe/sumpf"), faellt hier auf - in Loxone faellt es nicht auf,
     * dort steht dann ein Wert, der mal von der einen und mal von der
     * anderen Pumpe kommt. */
    $pw_kollision = pw_praefixe_pruefen(pw_config());
    $add('PRUEF.PRAEFIXE', $pw_kollision ? 0 : 1, implode('; ', $pw_kollision));
    // 1.0.29: faellt ein Themen-Praefix auf einen gemeinsamen Bereich unter haus/ (Regeln/07)?
    $pw_hb = pw_pruef_praefix_haus(pw_config());
    $add('HAUSBEREICH.F_TEST', $pw_hb[0] === -1 ? 2 : $pw_hb[0], $pw_hb[1]);

    /* Gehoert JEDE eintreffende Zeile einer Pumpe?
     *
     * Der Zuhoerer zaehlt die Zeilen, die zu keinem Quell-Thema passen.
     * Ohne seinen Bericht ist das ein STRICH: er laeuft nicht, oder er hat
     * noch nichts geschrieben. "Keine Auskunft" ist ausdruecklich nicht
     * "null fremde" - dieselbe Regel wie bei der Anwesenheit. */
    $pw_ber = pw_dienst_bericht();
    if (!$pw_ber) {
        $add('PRUEF.ZUORDNUNG', 2, '');
    } else {
        $pw_fremd_n = (int) pw_zahl(isset($pw_ber['fremd']) ? $pw_ber['fremd'] : 0, 0.0);
        $add('PRUEF.ZUORDNUNG', $pw_fremd_n > 0 ? 0 : 1,
             $pw_fremd_n > 0
             ? sprintf(pw_t('PRUEF.Z_FREMD'), $pw_fremd_n)
             : ((int) pw_zahl(isset($pw_ber['gesehen']) ? $pw_ber['gesehen'] : 0, 0.0)
                + (int) pw_zahl(isset($pw_ber['uebergangen']) ? $pw_ber['uebergangen'] : 0, 0.0))
               . ' ' . pw_t('PRUEF.Z_ZEILEN'));
    }

    /* --- Die Messwertquelle ---
     *
     * Steht sie auf "Loxone", sind die drei Zeilen ein STRICH, kein Haken:
     * sie treffen dann nicht zu. Ein Strich ist ausdruecklich kein Haken.
     * Ein Kreuz waere hier falsch - es gaebe nichts zu beheben. */
    $quelle = (string) $cfg['quelle'];
    $add('PRUEF.QUELLE', 1, pw_t($quelle === 'mqtt' ? 'PRUEF.Q_MQTT' : 'PRUEF.Q_LOXONE'));
    if ($quelle === 'mqtt') {
        $add('PRUEF.MOSQUITTO', pw_hat_mosquitto() ? 1 : 0,
             pw_hat_mosquitto() ? 'mosquitto_sub' : 'mosquitto-clients');
        $pid = pw_dienst_pid();
        $dalter = pw_dienst_alter();
        /* Ein Prozess kann dastehen und nichts tun. Deshalb wird nicht nur
         * die PID gefragt, sondern auch, wann er zuletzt etwas getan hat. */
        $add('PRUEF.ZUHOERER',
             ($pid > 0 && $dalter >= 0 && $dalter <= 180) ? 1 : ($pid > 0 ? 2 : 0),
             $pid > 0 ? ('PID ' . $pid . ', ' . ($dalter >= 0 ? $dalter . ' s' : '?')) : '');
        /* Das Quell-Thema durch DIESELBE Pruefung schicken, die auch das
         * Formular und die Sicherung benutzen. Ist das Muster selbst
         * kaputt, gibt preg_match false zurueck und hier steht ein Kreuz -
         * unabhaengig davon, was eingetragen wurde. Genau das ist am
         * 28.08.2026 passiert: die Raute stand als Trennzeichen UND in der
         * Zeichenklasse, jedes Thema galt als unzulaessig, und die
         * Sicherung liess sich nicht mehr zurueckspielen. */
        $th = trim((string) $cfg['quelle_topic']);
        list($th_wert, $th_grund) = pw_wert_pruefen('quelle_topic', $th);
        $add('PRUEF.Q_THEMA',
             ($th !== '' && $th_grund === '') ? 1 : 0,
             $th === '' ? pw_t('PRUEF.Q_LEER') : ($th_grund === '' ? $th : $th_grund));
        $add('PRUEF.QUELLE_ONLINE',
             isset($stand['quelle_online']) ? ((int) $stand['quelle_online'] === 1 ? 1 : 0) : 2,
             trim((string) $cfg['quelle_topic']));
    }

    /* --- Konfiguration --- */
    list(, $fehlten, $fremd) = pw_cfg_vervollstaendigen();
    $add('PRUEF.CFG_VOLL', ($fehlten || $fremd) ? 0 : 1,
         (count(pw_vorgaben()) - count($fehlten)) . '/' . count(pw_vorgaben())
         . ($fremd ? (' + ' . count($fremd) . ' ' . pw_t('PRUEF.T_FREMD') . ': '
                      . implode(', ', $fremd)) : ''));
    $add('PRUEF.ZWEITSCHRIFT', is_readable($p['sicherung']) ? 1 : 0, '');

    /* --- Schwellen, die einander widersprechen ---
     *
     * ACHTUNG, die Richtung ist nicht die, die man beim ersten Hinsehen
     * erwartet. Ein Trockenlauf wird gestellt, wenn die Pumpe LAEUFT
     * (watt >= an_w) und dabei WENIGER als trocken_w aufnimmt. Der
     * Bereich, in dem der Befund ueberhaupt erreichbar ist, lautet also
     *
     *        an_w  <=  watt  <  trocken_w
     *
     * und setzt trocken_w GROESSER als an_w voraus. trocken_w = 228 bei
     * an_w = 20 ist der Normalfall - genau das traegt der Modellknopf
     * fuer die SCALA1 3-45 selbst ein.
     *
     * Bis zur Messung am Geraet stand hier die umgekehrte Bedingung, und
     * die Selbstpruefung meldete auf einer richtig eingerichteten Anlage
     * ein Kreuz - und beanstandete damit, was der Knopf daneben einsetzt.
     * Ein rotes Kreuz, das nichts bedeutet, ist schlimmer als keine
     * Pruefung: man sucht dann dort. Gefunden hat es der Betreiber am
     * Bildschirm, nicht die Pruefkette. */
    $an = pw_zahl($cfg['an_w'], 20.0);
    $tr = pw_zahl($cfg['trocken_w'], 0.0);
    $ue = pw_zahl($cfg['ueberlast_w'], 0.0);
    $widerspruch = array();
    if ($tr > 0 && $tr <= $an) { $widerspruch[] = 'trocken_w <= an_w'; }
    if ($ue > 0 && $ue <= $an) { $widerspruch[] = 'ueberlast_w <= an_w'; }
    if ($tr > 0 && $ue > 0 && $tr >= $ue) { $widerspruch[] = 'trocken_w >= ueberlast_w'; }
    /* 1.0.27: eine Mindestdauer ohne Grenze wirkt nicht. */
    if (pw_ueberlast_s($cfg) > 0 && $ue <= 0) { $widerspruch[] = 'ueberlast_s ohne ueberlast_w'; }
    $add('PRUEF.SCHWELLEN', $widerspruch ? 0 : 1, implode(', ', $widerspruch));

    /* 1.0.27: Ueberschreitungen der Ueberlast-Grenze heute (pw_schritt, ueber_tag_*), damit sich die
     * Mindestdauer an der eigenen Anlage einstellen laesst. Eine Auskunft, kein Urteil: Haken bei
     * eingeschalteter Erkennung, Strich bei Grenze 0. Gezaehlt sind abgeschlossene Ueberschreitungen. */
    $pw_heute = (isset($stand['tag']) && (string) $stand['tag'] === date('Y-m-d'));
    $pw_un = $pw_heute ? (int) pw_zahl(isset($stand['ueber_tag_n']) ? $stand['ueber_tag_n'] : 0, 0.0) : 0;
    $pw_us = (int) pw_ueberlast_s($cfg);
    if ($ue <= 0) {
        $add('PRUEF.UEBERLAST_SPITZE', 2, pw_t('PRUEF.UE_AUS'));
    } elseif ($pw_un === 0) {
        $add('PRUEF.UEBERLAST_SPITZE', 1, pw_t('PRUEF.UE_KEINE'));
    } else {
        $pw_ul = (int) round(pw_zahl(isset($stand['ueber_tag_s']) ? $stand['ueber_tag_s'] : 0, 0.0));
        $pw_uw = (int) round(pw_zahl(isset($stand['ueber_tag_w']) ? $stand['ueber_tag_w'] : 0, 0.0));
        $pw_uk = (int) pw_zahl(isset($stand['ueber_tag_kurz']) ? $stand['ueber_tag_kurz'] : 0, 0.0);
        $add('PRUEF.UEBERLAST_SPITZE', 1, $pw_us > 0
             ? sprintf(pw_t('PRUEF.UE_HEUTE'), $pw_un, $pw_ul, $pw_uw, $pw_uk, $pw_us)
             : sprintf(pw_t('PRUEF.UE_SOFORT'), $pw_un, $pw_ul, $pw_uw));
    }

    /* 1.0.27: Passt die gemessene Leistung der letzten Laeufe zur Grenze (pw_leistung_urteil())?
     * Kreuz nur als Hinweis - am Verhalten aendert die Zeile nichts. Anlass: eine Sumpfpumpe mit dem
     * Modell einer anderen Pumpe eingetragen (Hausherr, 21.11.2026). */
    $pw_lu = pw_leistung_urteil(isset($stand['laeufe']) ? $stand['laeufe'] : array(), $ue);
    if ($pw_lu['n'] === 0) {
        $add('PRUEF.LEISTUNG', 2, pw_t('PRUEF.LS_KEINE'));
    } else {
        $add('PRUEF.LEISTUNG', $pw_lu['passt'] ? 1 : 0,
             sprintf(pw_t('PRUEF.LS_TEXT'), $pw_lu['n'], (int) round($pw_lu['typisch']), (int) round($pw_lu['spitze']),
                     $ue > 0 ? ((int) round($ue) . ' W') : pw_t('PRUEF.LS_AUS'), $pw_lu['reissen'])
             . ($pw_lu['passt'] ? '' : ' ' . pw_t('PRUEF.LS_HINWEIS')));
    }

    $grenze = (int) pw_zahl($cfg['starts_h'], 0.0);
    $add('PRUEF.STARTS_DECKEL', ($grenze <= pw_starts_deckel($cfg)) ? 1 : 0,
         $grenze . ' / ' . pw_starts_deckel($cfg));

    /* --- Zustand in sich stimmig --- */
    $sperre = !empty($stand['sperre']);
    $grund = isset($stand['sperrgrund']) ? (string) $stand['sperrgrund'] : '';
    $add('PRUEF.ZUSTAND', ($sperre === ($grund !== '')) ? 1 : 0,
         $sperre ? $grund : '');
    $add('PRUEF.ZEITSPRUNG', empty($stand['zeitsprung']) ? 1 : 0,
         (string) (int) (isset($stand['zeitsprung']) ? $stand['zeitsprung'] : 0));

    /* --- Die eigenen Vorlagen --- */
    if (function_exists('simplexml_load_string')) {
        $gut = 1; $schlecht = array();
        foreach (array('vi', 'vihttp', 'vo') as $art) {
            list($name, $inhalt) = pw_vorlage($art, $cfg);
            $vorher = libxml_use_internal_errors(true);
            if (@simplexml_load_string($inhalt) === false) { $gut = 0; $schlecht[] = $name; }
            libxml_clear_errors();
            libxml_use_internal_errors($vorher);
        }
        $add('PRUEF.VORLAGEN', $gut, implode(', ', $schlecht));
    } else {
        $add('PRUEF.VORLAGEN', 2, 'simplexml');
    }

    /* --- Reiter, Feldliste und Befunde gegeneinander --- */
    list($rok, $rtext) = pw_reiter_stimmig();
    $add('PRUEF.REITER', $rok, $rtext);
    $add('PRUEF.FELDER', pw_felder_stimmig($cfg) ? 1 : 0, (string) count(pw_felderliste()));
    $add('PRUEF.BEFUNDE', pw_befunde_stimmig() ? 1 : 0, (string) count(pw_befund_schluessel()));
    $add('PRUEF.SUCHTEXT', pw_suchtext_stimmig($cfg) ? 1 : 0, '');

    /* Tragen ALLE Formulare das Merkmal des Wachpostens?
     *
     * Alle dreizehn tun es - und genau deshalb faellt das Fehlen dieser
     * Zeile nicht auf. Sie steht wegen der NAECHSTEN Aenderung da: ein
     * Formular vergisst man beim Erweitern, einen Wachposten am Eingang
     * nicht (REGELN_2, "was in den Reiter Test gehoert", 20.08.2026). */
    list($fok, $ftext) = pw_formulare_stimmig();
    $add('PRUEF.FORMULAR', $fok, $ftext);

    /* Sind die Beschriftungen der Vorlagen kurz genug, um als NAME zu
     * taugen? Loxone Config zeigt den Comment eines Befehls unter
     * Visualisierung -> Anzeigename. Bis 0.9.10 waren sieben der 24
     * Kommentare Fliesstext, der laengste 202 Zeichen. */
    list($bok, $btext) = pw_beschriftung_stimmig($cfg);
    $add('PRUEF.BESCHRIFTUNG', $bok, $btext);

    /* --- Der Takt --- */
    /* O13 (1.0.4): an ALLEN Cron-Orten suchen (Regeln/04, Raumklima
     * 0.11.8). Ist das Plugin installiert und findet sich nichts, ist das
     * ein Kreuz - ohne Takt geht in Loxone kein Ausfall hinaus. Bis 1.0.3
     * stand dann ein Strich. */
    list($pw_cok, $pw_ctext) = pw_cron_lage();
    $add('PRUEF.CRON', $pw_cok, $pw_ctext);

    /* c1 (Verbesserungsbau 30.09.2026): traegt die Kopplung an SignalBot?
     * Aus: Strich. An: der Selbsttest von SignalBot (loest dort nichts aus)
     * und das Ergebnis der letzten Meldung. Ein Kreuz heisst: die Meldung
     * ueber Signal traegt nicht - der Weg nach Loxone ist davon unberuehrt. */
    list($pw_sok, $pw_stext) = pw_pruefe_signal($cfg);
    $add('PRUEF.SIGNAL', $pw_sok, $pw_stext);
    /* Nr. 36 b: die Ansage bei Alarm (Ausgabeart, Erreichbarkeit, letzte Ansage). */
    list($pw_aok, $pw_atext) = pw_pruefe_ansage($cfg);
    $add('DURCHSAGE.PRUEF', $pw_aok, $pw_atext);

    /* --- Gruppe 5 / MQTT (1.0.14): Namenstabelle und Befehlsbruecke ---
     * Die Namen der Einbindung in Loxone gegen die gesendeten Themen (Entwurf pw 2.4); die Bruecke gemessen am
     * Erzeugnis wie im Waechter, mit der letzten Quittung (Entwurf gemeinsam 2.11), dazu ihre Einrichtungspruefung
     * (--pruefen). Aus (Haken) ist ein Strich, kein Kreuz. */
    list($pw_nok, $pw_ntext) = pw_mqtt_namen_probe($cfg);
    $add('PRUEF.NAMEN', $pw_nok, $pw_ntext);
    /* Nachtwelle N6 (1.0.15): stehen unter MQTT-Gateway V2 die Haken der Hakenliste dieser Pumpe mit dem richtigen
     * Noncached? Liest config/system/subscriptions.json; unter V1 und bei ausgeschaltetem MQTT ein Strich (2). */
    list($pw_v2s, $pw_v2t) = pw_v2_haken_lage($cfg);
    $add('PRUEF.V2_HAKEN', $pw_v2s, $pw_v2t);
    list($pw_bok, $pw_btext) = pw_pruef_bruecke();
    $add('PRUEF.BRUECKE', $pw_bok, $pw_btext);
    list($pw_eok, $pw_etext) = pw_pruef_bruecke_einrichtung();
    $add('PRUEF.BRUECKE_PRUEFEN', $pw_eok, $pw_etext);

    /* --- Der Kern --- */
    list($kn, $kf) = pw_selbsttest(false);
    $add('PRUEF.KERN', $kf === 0 ? 1 : 0, $kn . ' / ' . $kf);
    /* 1.0.29: Lade-Beanstandungen (Regeln/05, Sicherungsmodul 1.3.0) - rot, solange ein gespeicherter Wert beim Laden
     * nicht so gilt, wie er gespeichert ist. */
    $pw_lb = pw_lade_b(false);
    $pw_ladea = pw_lade_beanstandungen(null, false);
    $add('SICHERUNG.K_LADE_FRAGE', $pw_ladea ? 0 : 1,
        $pw_ladea ? implode(' ', sicherung_lade_saetze($pw_lb, $pw_ladea)) : sicherung_t('K_LADE_KEINE', $pw_lb));

    return $z;
}

/**
 * Antwortet der eigene Endpunkt?
 *
 * Ein Aufruf auf 127.0.0.1 - auf dem Geraet bedient EIN Webserver beide
 * Baeume. Findet er die Bibliothek nicht, endet er mit HTTP 500, und genau
 * diese Klasse sieht keine Leseprufung.
 *
 * Das Ergebnis wird 300 s zwischengespeichert, damit das Aufschlagen des
 * Reiters nicht bei jedem Klick eine Anfrage ausloest. Und der Aufruf
 * loest NICHTS aus: aktion=selftest schreibt nicht.
 */
function pw_endpunkt_probe($cfg = null, $puffer_s = 300)
{
    $cfg = $cfg === null ? pw_pumpe(pw_config()) : $cfg;
    $p = pw_paths();
    /* Je Pumpe ein Zwischenspeicher: die Probe prueft die Adresse DIESER
     * Pumpe, und eine gemeinsame Datei liesse die zuletzt geprueften fuenf
     * Minuten lang fuer alle gelten. */
    $pid = isset($cfg['id']) ? preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $cfg['id'])) : '';
    $datei = $p['datadir'] . '/endpunkt' . ($pid === '' ? '' : '_' . $pid) . '.json';
    $alt = pw_json_lesen($datei);
    /* Alle drei Schluessel, nicht nur der Zeitstempel: ein halb
     * geschriebener Zwischenspeicher ergab sonst ok = 0, also ein rotes
     * Kreuz "Endpunkt antwortet nicht", ohne dass irgendetwas gemessen
     * worden waere. Unter PHP 8 dazu zwei Warnungen in der Seite. */
    if (isset($alt['ts'], $alt['ok'], $alt['text'])
        && abs(time() - (int) $alt['ts']) < $puffer_s) {
        return array((int) $alt['ok'], (isset($alt['schl']) && is_string($alt['schl']) && $alt['schl'] !== '')
                                       ? pw_t($alt['schl']) : (string) $alt['text']);
    }
    if (trim((string) $cfg['aktionstoken']) === '') { return array(2, ''); }
    /* Der Port wird GELESEN, nicht angenommen: 80 ist die Vorgabe des
     * LoxBerry, aber eben nur die Vorgabe. */
    $d = pw_json_lesen($p['general']);
    $port = 80;
    if (isset($d['Webserver']['Port']) && (int) $d['Webserver']['Port'] > 0) {
        $port = (int) $d['Webserver']['Port'];
    }
    /* Erst die TCP-Verbindung mit EINER Sekunde Schranke. Ohne sie wartet
     * das Aufschlagen des Reiters Test drei Sekunden vor einer halb
     * gerenderten Seite - und zwar genau dann, wenn etwas nicht stimmt.
     * Und file_get_contents() meldet in diesem Fall eine Warnung, die ein
     * eigener Fehler-Aufnehmer trotz @ sieht (gefunden von rendern.py).
     *
     * Dasselbe gilt fuer stream_socket_client selbst: das @ unterdrueckt
     * die AUSGABE, nicht das Ereignis. Auf dem LoxBerry hiesse das, dass
     * bei nicht erreichbarem Webserver eine PHP-Warnung mitten in der
     * Seite steht - genau dort, wo 'Endpunkt nicht erreichbar' stehen
     * soll. Deshalb fuer diese beiden Aufrufe ein Aufnehmer, der
     * schweigt; er wird unmittelbar danach wieder abgeraeumt, damit er
     * nichts verschluckt, was ihn nichts angeht. */
    set_error_handler(function () { return true; });
    $fp = stream_socket_client('tcp://127.0.0.1:' . $port, $e1, $e2, 1);
    restore_error_handler();
    if (!$fp) {
        pw_json_schreiben($datei, array('ts' => time(), 'ok' => 2,
                                        'text' => pw_t('PRUEF.T_PORT') . ' ' . $port));
        return array(2, pw_t('PRUEF.T_PORT') . ' ' . $port);
    }
    @fclose($fp);
    $adr = 'http://127.0.0.1:' . $port . '/plugins/' . $p['plugin']
         . '/index.php?token=' . rawurlencode((string) $cfg['aktionstoken'])
         . (isset($cfg['id']) && trim((string) $cfg['id']) !== ''
            ? '&pumpe=' . rawurlencode((string) $cfg['id']) : '')
         . '&aktion=selftest';
    $ktx = stream_context_create(array('http' => array(
        'timeout' => 3, 'ignore_errors' => true, 'method' => 'GET')));
    set_error_handler(function () { return true; });
    $antwort = file_get_contents($adr, false, $ktx);
    restore_error_handler();
    $ok = 2; $text = ''; $schl = '';
    if ($antwort === false) {
        $ok = 2; $text = pw_t('PRUEF.T_KEINE_ANTWORT'); $schl = 'PRUEF.T_KEINE_ANTWORT';
    } elseif (strpos($antwort, 'SELFTEST;OK=1') !== false) {
        $ok = 1;
    } else {
        $ok = 0;
        $text = substr(trim(preg_replace('/\s+/', ' ', $antwort)), 0, 60);
    }
    /* O11 (1.0.4): der Zwischenspeicher traegt den SPRACHSCHLUESSEL, nicht
     * den Text - sonst zeigte die englische Seite fuenf Minuten lang, was
     * die deutsche hineingeschrieben hat. */
    pw_json_schreiben($datei, array('ts' => time(), 'ok' => $ok, 'text' => $text, 'schl' => $schl));
    return array($ok, $text);
}

/**
 * Tragen alle Formulare der Oberflaeche das Merkmal des Wachpostens?
 *
 * Gezaehlt wird in der EIGENEN Datei, nicht behauptet: jedes <form> mit
 * method="post" braucht ein verstecktes Feld name="fmt". Rueckgabe wie bei
 * den anderen Zeilen: 1 = alle, 0 = es fehlt eines, 2 = Datei nicht lesbar
 * (ein Strich, kein Haken).
 */
function pw_formulare_stimmig()
{
    $datei = pw_oberflaechendatei();
    if ($datei === '') { return array(2, ''); }
    $q = (string) @file_get_contents($datei);
    if ($q === '') { return array(2, ''); }
    /* Nur die abschickenden Formulare zaehlen; ein GET-Formular kann keinen
     * Zustand aendern und braucht kein Merkmal. */
    $stuecke = preg_split('/<form\b/i', $q);
    array_shift($stuecke);
    $alle = 0; $ohne = 0;
    foreach ($stuecke as $s) {
        $ende = strpos($s, '</form>');
        $s = ($ende === false) ? $s : substr($s, 0, $ende);
        if (stripos($s, 'method="post"') === false) { continue; }
        $alle++;
        if (strpos($s, 'name="fmt"') === false) { $ohne++; }
    }
    return array($ohne === 0 ? 1 : 0, ($alle - $ohne) . '/' . $alle);
}

/**
 * Taugen die Beschriftungen der Vorlagen als NAME?
 *
 * Loxone Config zeigt den Comment eines Befehls unter Visualisierung ->
 * Anzeigename; das Feld Dokumentation bleibt leer (REGELN_2, am Geraet
 * gemessen 18.08.2026). Gezaehlt wird an den WIRKLICH erzeugten Dateien,
 * nicht an der Sprachdatei - sonst prueft man das Muster und nicht die
 * Aussage. Der Kommentar des WURZELelements ist ausgenommen: dort gehoert
 * die Erklaerung hin.
 */
function pw_beschriftung_stimmig($cfg = null, $hoechstens = 60)
{
    $lang = 0; $laengste = 0; $anzahl = 0;
    foreach (array('vi', 'vihttp', 'vo') as $art) {
        list(, $xml) = pw_vorlage($art, $cfg, null, 'pw_t');
        /* Das erste Comment= gehoert zum Wurzelelement und wird uebergangen. */
        if (!preg_match_all('/Comment="([^"]*)"/', $xml, $m)) { continue; }
        foreach (array_slice($m[1], 1) as $s) {
            $anzahl++;
            $n = function_exists('mb_strlen') ? mb_strlen(html_entity_decode(
                     $s, ENT_QUOTES, 'UTF-8'), 'UTF-8')
                 : strlen($s);
            if ($n > $laengste) { $laengste = $n; }
            if ($n > $hoechstens) { $lang++; }
        }
    }
    return array($lang === 0 ? 1 : 0,
                 $anzahl . ' / ' . $laengste . ' ' . pw_t('PRUEF.T_ZEICHEN'));
}

/** Alle Vorlagen ueber EINEN Namen - so kann die Selbstpruefung sie zaehlen. */
/**
 * Die Pumpen, aus denen eine Vorlage gebaut wird - als FLACHE Sichten.
 *
 * Drei Faelle, und der mittlere ist der, der jede alte Aufrufstelle am
 * Leben haelt:
 *
 *   null            -> alle Pumpen der Konfiguration
 *   volle Form      -> alle Pumpen darin
 *   flache Sicht    -> genau diese eine
 *
 * Der dritte Fall ist nicht Nachsicht, sondern Absicht:
 * pw_beschriftung_stimmig() misst die drei Vorlagen fuer EINE bestimmte
 * Pumpe, und der Reiter Test tut dasselbe.
 */
function pw_vorlage_pumpen($cfg = null)
{
    if ($cfg === null) { $cfg = pw_config(); }
    if (isset($cfg['pumpen']) && is_array($cfg['pumpen'])) {
        $aus = array();
        foreach (pw_pumpe_ids($cfg) as $id) { $aus[] = pw_pumpe($cfg, $id); }
        return $aus ? $aus : array(pw_pumpe($cfg));
    }
    return array($cfg);
}

/**
 * Der Anzeigename einer Pumpe - Name, sonst Kennung.
 *
 * Eine namenlose Pumpe darf nicht als leerer Zusatz erscheinen: "Messwert
 * liefern (Watt) - " waere in Config nicht von "Messwert liefern (Watt) - "
 * einer anderen namenlosen zu unterscheiden.
 */
function pw_pumpe_name($p)
{
    $n = isset($p['name']) ? trim((string) $p['name']) : '';
    if ($n !== '') { return $n; }
    return isset($p['id']) ? (string) $p['id'] : 'Pumpe';
}

function pw_vorlage($art, $cfg = null, $host = null, $texte = null)
{
    if ($art === 'vo')     { return pw_vorlage_vo($cfg, $host); }
    if ($art === 'vihttp') { return pw_vorlage_vi_http($cfg, $host, $texte); }
    return pw_vorlage_vi($cfg, $texte);
}

/**
 * Stimmen Positivliste, Reiterleiste und Bereiche ueberein?
 *
 * Ausschreiben allein genuegt nicht: dazu gehoert eine Pruefzeile, die die
 * drei Stellen GEGENEINANDER zaehlt und sie aus derselben Datei liest -
 * sonst gibt es eine zweite Stelle, die man mitpflegen muss (REGELN_2).
 *
 * Der erklaerende Kommentar in index.php darf die gesuchte Form nicht im
 * Wortlaut enthalten; sonst zaehlt die Pruefung ihn mit. Deshalb steht dort
 * "siehe PRUEF.REITER" und kein Beispiel.
 *
 * Rueckgabe: array(1|0|2, 'Text'). 2 heisst "Datei nicht lesbar" - ein
 * Strich, kein Haken.
 */
function pw_oberflaechendatei()
{
    $kand = array();
    $home = pw_paths();
    if ($home['home'] !== '') {
        $kand[] = $home['home'] . '/webfrontend/htmlauth/plugins/'
                . $home['plugin'] . '/index.php';
    }
    /* Der installierte Zustand: die Bibliothek liegt in
     * <lbhome>/webfrontend/html/plugins/<ordner>/, die Oberflaeche in
     * <lbhome>/webfrontend/htmlauth/plugins/<ordner>/. */
    $kand[] = dirname(dirname(__DIR__)) . '/htmlauth/plugins/'
            . basename(__DIR__) . '/index.php';
    /* Der entpackte Archivbaum: <wurzel>/webfrontend/html/ neben
     * <wurzel>/webfrontend/htmlauth/. Bis 0.9.10 stand hier eine Ebene zu
     * viel (dirname(dirname(__DIR__)) . '/htmlauth/...'), und der Kandidat
     * zeigte auf <wurzel>/htmlauth/index.php - eine Datei, die es nie gab.
     * Beide Pruefungen, die diesen Weg benutzen, zeigten deshalb einen
     * STRICH statt eines Hakens; gemerkt hat es niemand, weil ein Strich
     * nicht rot ist. */
    $kand[] = dirname(__DIR__) . '/htmlauth/index.php';
    foreach ($kand as $k) { if (is_file($k)) { return $k; } }
    return '';
}

function pw_reiter_stimmig()
{
    $datei = pw_oberflaechendatei();
    if ($datei === '') { return array(2, ''); }
    $txt = (string) @file_get_contents($datei);
    if ($txt === '') { return array(2, ''); }

    /* Die Positivliste: der Inhalt des array(...) hinter $pw_reiter. */
    $liste = array();
    if (preg_match('/\$pw_reiter\s*=\s*array\((.*?)\);/s', $txt, $m)) {
        preg_match_all('/[\'"](tab-[a-z0-9\-]+)[\'"]/', $m[1], $mm);
        $liste = $mm[1];
    }
    /* Die Leiste: jedes data-ziel. */
    preg_match_all('/data-ziel="(tab-[a-z0-9\-]+)"/', $txt, $mb);
    $leiste = $mb[1];
    /* Die Bereiche: jede id einer sm-seite. */
    preg_match_all('/class="sm-seite[^"]*"\s+id="(tab-[a-z0-9\-]+)"/', $txt, $ms);
    $bereiche = $ms[1];

    sort($liste); sort($leiste); sort($bereiche);
    $gleich = ($liste === $leiste && $leiste === $bereiche && count($liste) > 0);
    return array($gleich ? 1 : 0,
                 count($liste) . '/' . count($leiste) . '/' . count($bereiche));
}

/** Stimmen Feldliste, erzeugte Vorlage und Namenstabelle ueberein? */
function pw_felder_stimmig($cfg = null)
{
    $cfg = $cfg === null ? pw_pumpe(pw_config()) : $cfg;
    $liste = array_keys(array_merge(pw_felderliste(), pw_statusliste()));
    $felder = array_keys(pw_felder(pw_stand(isset($cfg['id']) ? (string) $cfg['id'] : null), $cfg));
    // pw_felder liefert die Nutzfelder; die Statusthemen kommen erst beim
    // Veroeffentlichen dazu. Seit 1.0.4 (O4) in derselben Reihenfolge.
    if ($felder !== array_keys(pw_felderliste())) { return false; }
    list(, $xml) = pw_vorlage_vi($cfg);
    $topic = pw_mqtt_thema($cfg);
    foreach ($liste as $k) {
        /* Der Name, den das Gateway bildet (B5). */
        if (strpos($xml, 'Title="' . pw_x(pw_eingangsname($topic, $k)) . '"') === false) { return false; }
    }
    return true;
}

/** Trägt jede Befundzahl einen Sprachschluessel, und umgekehrt? */
function pw_befunde_stimmig()
{
    /* O4 (1.0.4): die Zahl kommt aus der Liste, nicht fest 7. Bis 1.0.3
     * fehlte PW_RUHT hier, und count() === 7 bei 8 Schluesseln stand auf
     * jeder Anlage rot. Beide Richtungen: jeder Befund hat einen
     * Schluessel, und jeder Schluessel gehoert zu genau einem Befund. */
    $schl = pw_befund_schluessel();
    $alle = array(PW_OK, PW_SCHALTSPIEL, PW_DAUERLAUF, PW_TROCKEN,
                  PW_UEBERLAST, PW_STILL, PW_KEIN_ANLAUF, PW_RUHT);
    $gesehen = array();
    foreach ($alle as $b) {
        $n = pw_befund_zahl($b);
        if (!isset($schl[$n])) { return false; }
        $gesehen[$n] = true;
    }
    return count($gesehen) === count($alle) && count($schl) === count($alle);
}

/**
 * Trifft jeder Suchtext der HTTP-Vorlage in der ECHTEN Antwortzeile genau
 * einmal?
 *
 * Geprueft wird die WIRKUNG, nicht die Schreibweise. Ein Vergleich der
 * blossen Namen waere zu streng UND zu milde: "LAUF_S" steckt in
 * "LAUF_S_TAG", aber ";LAUF_S=" nicht in ";LAUF_S_TAG=" - und genau dafuer
 * traegt der Suchtext das Semikolon.
 */
function pw_suchtext_stimmig($cfg = null)
{
    $cfg = $cfg === null ? pw_pumpe(pw_config()) : $cfg;
    $felder = pw_felder(pw_stand(), $cfg);
    $felder['status_ok'] = 1;
    $felder['status_ts'] = 1234567890;
    $felder['status_zaehler'] = 7;
    $felder['status_quelle_ts'] = 1234567890;
    $zeile = pw_eine_zeile($felder);
    foreach (array_keys($felder) as $k) {
        /* Gesucht wird mit DEMSELBEN Text, den die Vorlage schreibt - ohne
         * das Platzhalterzeichen am Ende. Bis 0.9.10 baute diese Pruefung
         * ihren Suchtext selbst; sie haette also nicht gemerkt, wenn die
         * Vorlage ihn eines Tages anders bildet. REGELN_3, A11. */
        $such = substr(pw_check($k), 0, -2);
        if (substr_count($zeile, $such) !== 1) { return false; }
    }
    return true;
}

/* ==================================================================
 * WEG B: den Messwert DIREKT vom MQTT-Broker lesen
 * ==================================================================
 *
 * Bis 0.9.8 gab es nur einen Weg: Loxone liefert den Watt-Wert ueber einen
 * Virtuellen Ausgang an den Endpunkt. Am 28.08.2026 hat sich am Geraet
 * gezeigt, dass der Zwischenzaehler ohnehin schon am Broker haengt:
 *
 *     shelly1pmg4-Pumpensumpf/online     true            (aufbewahrt)
 *     shelly1pmg4-Pumpensumpf/events/rpc {"method":"NotifyStatus", ...}
 *
 * Der Wert lief damit einmal durch den Miniserver hindurch, nur um
 * zurueckzukommen. Weg B nimmt den Umweg heraus.
 *
 * GEMESSEN, und nur darauf ist gebaut: der Shelly meldet JEDE VOLLE MINUTE
 * von selbst, auch wenn sich nichts geaendert hat. Der Zeitstempel der
 * gemessenen Meldung (1787950200) ist exakt durch 60 teilbar. Eine stehende
 * Pumpe sieht deshalb NICHT aus wie ein Ausfall - sie meldet apower 0.0.
 * Zwei Meldungen kamen, und nur EINE trug apower:
 *
 *   {"..","method":"NotifyStatus","params":{"ts":1787950200.00,
 *      "switch:0":{"counts":{"on_above_thr":510,"on_time":1912440,
 *                            "switch_on":0}}}}
 *   {"..","method":"NotifyStatus","params":{"ts":1787950200.02,
 *      "switch:0":{"aenergy":{...},"apower":0.0,"current":0.000,
 *                  "freq":50.05,"ret_aenergy":{...},"voltage":231.8}}}
 *
 * Eine Meldung OHNE apower ist deshalb kein Fehler, sondern der Normalfall -
 * sie wird uebergangen, nicht als Null gelesen. Das ist derselbe Satz wie im
 * Kern: eine fehlende Zahl ist keine Null.
 *
 * Die events/rpc sind NICHT aufbewahrt (gemessen: ein 30-Sekunden-Lauf ohne
 * Pumpenlauf brachte nur das aufbewahrte "online"). Ein Abruf im Minutentakt
 * muesste deshalb bis zu 65 Sekunden warten und den Takt blockieren -
 * darum ein mitlaufender Zuhoerer (bin/pw_dienst.php) statt eines Abrufs.
 * ================================================================== */

/**
 * Zugangsdaten des Brokers - aus der general.json, NICHT aus der eigenen
 * Konfiguration.
 *
 * Das ist Absicht und kein Sparen: ein zweites Exemplar eines Kennworts ist
 * ein zweiter Ort, an dem es veralten, verlorengehen oder in eine
 * Sicherungsdatei geraten kann. Die Sicherung dieses Plugins traegt ohnehin
 * schon das Aktionstoken; ein Broker-Kennwort gehoert nicht auch noch hinein.
 *
 * Der LoxBerry-Broker verlangt ab Werk eine Anmeldung - gemessen am
 * 28.08.2026: ohne Zugangsdaten antwortet er
 * "Connection Refused: not authorised".
 */
function pw_broker()
{
    $p = pw_paths();
    $gen = pw_json_lesen($p['general']);
    $m = array();
    foreach (array('Mqtt', 'mqtt') as $k) {
        if (isset($gen[$k]) && is_array($gen[$k])) { $m = $gen[$k]; break; }
    }
    $hol = function ($a, $b) use ($m) {
        if (isset($m[$a])) { return (string) $m[$a]; }
        return isset($m[$b]) ? (string) $m[$b] : '';
    };
    $host = $hol('Brokerhost', 'brokerhost');
    $port = (int) $hol('Brokerport', 'brokerport');
    return array(
        'host' => $host !== '' ? $host : 'localhost',
        'port' => $port > 0 ? $port : 1883,
        'user' => $hol('Brokeruser', 'brokeruser'),
        'pass' => $hol('Brokerpass', 'brokerpass'),
    );
}

/**
 * Eine Zeile fuer die Optionsdatei absichern.
 *
 * Die Datei ist ZEILENORIENTIERT - ein Zeilenumbruch im Wert erzeugt eine
 * zusaetzliche Option. Ein aus der Zwischenablage eingefuegtes Kennwort mit
 * angehaengtem Wagenruecklauf ergaebe sonst ein stilles Falschkennwort, und
 * das Plugin meldete danach nur noch "keine Werte vom Broker".
 * (Uebernommen aus MGiSmart, wo genau das aufgelaufen ist.)
 */
function pw_optionswert($v)
{
    return trim(str_replace(array("\r", "\n", "\t"), '', (string) $v));
}

/**
 * Die Optionsdatei fuer mosquitto_sub schreiben und ihren Ordner nennen.
 *
 * DIE ZUGANGSDATEN GEHOEREN NICHT AUF DIE KOMMANDOZEILE. /proc/<pid>/cmdline
 * hat die Rechte 444 - jeder lokale Benutzer liest dort mit, und der Zuhoerer
 * laeuft dauernd. mosquitto_sub liest Vorgabeoptionen aus
 * $XDG_CONFIG_HOME/mosquitto_sub, eine Option je Zeile; auf der Zeile steht
 * dann nur noch der Pfad.
 *
 * Die Einspeisebremse setzt sie in 0.9.15 noch als Argument und schreibt
 * dazu, das sei "nicht zu vermeiden". MGiSmart hat gezeigt, dass es das ist.
 */
/**
 * Wo die Optionsdatei liegt - ohne sie anzulegen.
 *
 * pw_broker_optionsdatei() erzeugt Ordner UND Datei, immer;
 * $erzwingen steuert nur, ob eine vorhandene neu geschrieben wird. Wer
 * bloss nachsehen will, darf sie nicht rufen: der Selbsttest hat damit
 * das Broker-Passwort auf die Platte geschrieben, auch auf einer Anlage,
 * die ueber Loxone laeuft und den MQTT-Weg nie benutzt.
 */
function pw_broker_optionspfad()
{
    $p = pw_paths();
    return $p['datadir'] . '/mosquitto';
}

function pw_broker_optionsdatei($erzwingen = false)
{
    $p = pw_paths();
    $ordner = pw_broker_optionspfad();
    if (!is_dir($ordner) && !@mkdir($ordner, 0700, true) && !is_dir($ordner)) {
        pw_log('FEHLER: Ordner fuer die Broker-Zugangsdaten nicht anlegbar: ' . $ordner);
        return '';
    }
    @chmod($ordner, 0700);

    $b = pw_broker();
    $zeilen = '';
    if (pw_optionswert($b['user']) !== '') {
        $zeilen .= '-u ' . pw_optionswert($b['user']) . "\n";
    }
    if (pw_optionswert($b['pass']) !== '') {
        $zeilen .= '-P ' . pw_optionswert($b['pass']) . "\n";
    }
    $datei = $ordner . '/mosquitto_sub';
    /* Neu schreiben, wenn sie fehlt oder aelter ist als die general.json -
     * sonst traegt sie nach einem Kennwortwechsel still das alte. */
    if ($erzwingen || !is_file($datei)
        || (is_file($p['general']) && filemtime($datei) < filemtime($p['general']))) {
        // Auch leer wird geschrieben: sonst bliebe eine alte Datei liegen.
        @file_put_contents($datei . '.neu', $zeilen);
        @chmod($datei . '.neu', 0600);
        @rename($datei . '.neu', $datei);
    }
    @chmod($datei, 0600);
    return $ordner;
}

/** Steht mosquitto_sub zur Verfuegung? */
function pw_hat_mosquitto()
{
    static $ja = null;
    if ($ja !== null) { return $ja; }
    if (!function_exists('proc_open') || !function_exists('shell_exec')) {
        $ja = false;
        return $ja;
    }
    $aus = @shell_exec('command -v mosquitto_sub 2>/dev/null');
    $ja = is_string($aus) && trim($aus) !== '';
    return $ja;
}

/**
 * Aus einer MQTT-Nachricht einen Messwert machen.
 *
 * Drei Formen werden angenommen, und alle drei sind belegt oder trivial:
 *
 *  1. Eine Shelly-Meldung "NotifyStatus"/"NotifyFullStatus". Gesucht wird
 *     NICHT nach einem festen Bauteilnamen wie "switch:0" - gesucht wird nach
 *     dem ERSTEN Unterobjekt in params, das ein numerisches "apower" traegt.
 *     Damit tragen auch "pm1:0", "em:0" und was der Hersteller sonst noch
 *     einfuehrt, ohne dass jemand eine Liste pflegen muss. Ein Name, den man
 *     raet, ist dasselbe wie eine Registeradresse, die man raet.
 *  2. Eine blanke Zahl - fuer jede andere Quelle, die schlicht Watt schickt.
 *  3. Ein JSON-Objekt, das unmittelbar "apower" oder "power" traegt.
 *
 * Rueckgabe: array(watt, volt, ampere, hertz) oder NULL.
 *
 * NULL heisst "diese Nachricht traegt keinen Messwert" - und das ist der
 * Normalfall, nicht ein Fehler: von zwei gemessenen Shelly-Meldungen trug
 * nur eine apower. Wer hier 0 zurueckgaebe, meldete eine stehende Pumpe.
 */
function pw_mqtt_messwert($nutzlast)
{
    $s = trim((string) $nutzlast);
    if ($s === '') { return null; }
    /* Nebenwerte nur als endliche Zahl (C7, 1.0.4) - "voltage":1e999 wurde
     * sonst INF und liess den Zustand nicht mehr speichern. */
    $zahl = function ($x) {
        return (is_numeric($x) && is_finite((float) $x)) ? (float) $x : null;
    };

    // 2. Eine blanke Zahl.
    $z = str_replace(',', '.', $s);
    if (is_numeric($z)) {
        return array('watt' => (float) $z, 'volt' => null,
                     'ampere' => null, 'hertz' => null);
    }

    $d = json_decode($s, true);
    if (!is_array($d)) { return null; }

    // 3. Unmittelbar am Objekt.
    foreach (array('apower', 'power', 'watt') as $k) {
        if (isset($d[$k]) && is_numeric($d[$k])) {
            return array('watt' => (float) $d[$k],
                         'volt' => isset($d['voltage']) ? $zahl($d['voltage']) : null,
                         'ampere' => isset($d['current']) ? $zahl($d['current']) : null,
                         'hertz' => isset($d['freq']) ? $zahl($d['freq']) : null);
        }
    }

    // 1. Shelly-Meldung.
    $methode = isset($d['method']) ? (string) $d['method'] : '';
    if ($methode !== '' && strncmp($methode, 'Notify', 6) !== 0) { return null; }
    if (!isset($d['params']) || !is_array($d['params'])) { return null; }
    foreach ($d['params'] as $teil) {
        if (!is_array($teil) || !isset($teil['apower']) || !is_numeric($teil['apower'])) {
            continue;
        }
        return array(
            'watt'   => (float) $teil['apower'],
            'volt'   => isset($teil['voltage']) ? $zahl($teil['voltage']) : null,
            'ampere' => isset($teil['current']) ? $zahl($teil['current']) : null,
            'hertz'  => isset($teil['freq']) ? $zahl($teil['freq']) : null,
        );
    }
    return null;
}

/**
 * Sagt eine Nachricht etwas ueber die ANWESENHEIT der Quelle?
 *
 * Der Shelly veroeffentlicht "<praefix>/online" aufbewahrt - gemessen, es kam
 * im ersten Lauf sofort und als einziges. Das ist ein Lebenszeichen des
 * GERAETS, unabhaengig vom Alter des Messwerts, und damit die zweite,
 * unabhaengige Auskunft: "seit Minuten kein Wert" heisst etwas anderes,
 * wenn das Geraet sich abgemeldet hat.
 *
 * Rueckgabe: 1 anwesend, 0 abgemeldet, -1 "sagt dazu nichts".
 */
function pw_mqtt_anwesenheit($thema, $nutzlast)
{
    if (substr((string) $thema, -7) !== '/online') { return -1; }
    $s = strtolower(trim((string) $nutzlast));
    if ($s === 'true' || $s === '1' || $s === 'online') { return 1; }
    if ($s === 'false' || $s === '0' || $s === 'offline') { return 0; }
    return -1;
}

/**
 * EINE Zeile von mosquitto_sub verarbeiten: "<thema> <nutzlast>".
 *
 * Sie steht hier und nicht in der Schleife des Dauerlaeufers, damit sie
 * sich mit den echten gemessenen Zeilen pruefen laesst, ohne dass ein
 * Broker, ein mosquitto_sub und eine POSIX-Schale dasein muessen. Eine
 * Pruefung, die den Zweig nicht erreicht, ist keine Entlastung.
 *
 * $schreiben = false rechnet und schreibt NICHT - das ist der Probelauf.
 *
 * Rueckgabe: array(art, watt, neben, versucht, gescheitert) mit art aus
 *   messwert    - ein Watt-Wert war dabei, der Zustand wurde
 *                 fortgeschrieben und veroeffentlicht
 *   anwesenheit - nur die An-/Abmeldung der Quelle
 *   nichts      - die Zeile trug keines von beidem. DAS IST DER
 *                 NORMALFALL, kein Fehler: von zwei gemessenen
 *                 Shelly-Meldungen je Minute traegt nur eine apower.
 */
/**
 * Passt ein Thema auf einen MQTT-Filter?
 *
 * Nach den Regeln des Protokolls, nicht nach Zeichenketten:
 *   +   deckt genau EINEN Abschnitt
 *   #   deckt den Rest und darf nur am Ende stehen
 *
 * Der Unterschied ist in diesem Haus nicht theoretisch: es gibt
 * `shelly1pmg4/#` und `shelly1pmg4-Pumpensumpf/#` nebeneinander. Ein
 * strpos() schluege die Zeilen der zweiten der ersten zu.
 */
function pw_thema_passt($filter, $thema)
{
    $f = explode('/', trim((string) $filter));
    $s = explode('/', trim((string) $thema));
    $nf = count($f);
    for ($i = 0; $i < $nf; $i++) {
        if ($f[$i] === '#') { return $i === $nf - 1; }
        if (!isset($s[$i])) { return false; }
        if ($f[$i] === '+') { continue; }
        if ($f[$i] !== $s[$i]) { return false; }
    }
    return count($s) === $nf;
}

/**
 * Welcher Pumpe gehoert diese Zeile?
 *
 * Bei mehreren passenden Filtern gewinnt der SPEZIFISCHERE - gemessen an der
 * Zahl der Abschnitte ohne Platzhalter. Sonst haenge es von der Reihenfolge
 * in der Konfiguration ab, welche Pumpe eine Zeile bekommt, und das waere
 * eine stille Falle.
 *
 * Rueckgabe: die Kennung, oder null.
 */
function pw_pumpe_fuer_thema($cfg, $thema)
{
    $beste = null; $punkte = -1;
    foreach (isset($cfg['pumpen']) ? $cfg['pumpen'] : array() as $p) {
        if (!isset($p['quelle']) || $p['quelle'] !== 'mqtt') { continue; }
        $f = isset($p['quelle_topic']) ? trim((string) $p['quelle_topic']) : '';
        if ($f === '' || !pw_thema_passt($f, $thema)) { continue; }
        $wert = 0;
        foreach (explode('/', $f) as $a) {
            if ($a !== '#' && $a !== '+') { $wert++; }
        }
        if ($wert > $punkte) { $punkte = $wert; $beste = (string) $p['id']; }
    }
    return $beste;
}

/**
 * Das Anwesenheitsthema zu einem Quell-Filter.
 *
 * `shelly1pmg4-Pumpensumpf/#` -> `shelly1pmg4-Pumpensumpf/online`. Der
 * Platzhalter am Ende faellt weg; ohne Platzhalter wird angehaengt.
 */
function pw_online_thema($filter)
{
    $f = trim((string) $filter);
    if ($f === '') { return ''; }
    $a = explode('/', $f);
    $letzt = end($a);
    if ($letzt === '#' || $letzt === '+') { array_pop($a); }
    if (!$a) { return ''; }
    return implode('/', $a) . '/online';
}

function pw_zeile_verarbeiten($zeile, $cfg, $jetzt = null, $schreiben = true)
{
    $cfg = pw_flach($cfg, 'pw_zeile_verarbeiten');
    $jetzt = $jetzt === null ? time() : $jetzt;
    $z = rtrim((string) $zeile, "\r\n");
    $leer = array('art' => 'nichts', 'watt' => null, 'neben' => array(),
                  'versucht' => 0, 'gescheitert' => 0);
    if ($z === '') { return $leer; }
    $pos = strpos($z, ' ');
    if ($pos === false) { return $leer; }
    $thema = substr($z, 0, $pos);
    $last = substr($z, $pos + 1);

    $neben = array();
    $an = pw_mqtt_anwesenheit($thema, $last);
    if ($an >= 0) { $neben['quelle_online'] = $an; }

    $m = pw_mqtt_messwert($last);
    if ($m === null) {
        /* Kein Messwert - aber vielleicht die Anwesenheit. Sie wird
         * festgehalten, ohne zu rechnen: eine An- oder Abmeldung ist
         * keine Messung und darf die Laufzeit nicht fortschreiben. */
        if ($an >= 0 && $schreiben) {
            pw_zustand_aendern(function ($st) use ($an) {
                $st['quelle_online'] = $an;
                return $st;
            }, $cfg, false, $jetzt);
        }
        return array('art' => $an >= 0 ? 'anwesenheit' : 'nichts',
                     'watt' => null, 'neben' => $neben,
                     'versucht' => 0, 'gescheitert' => 0);
    }
    /* C7 (1.0.4): unter -5 W, NaN oder unendlich ist keine Messung - die Zeile
     * wird verworfen und vom Zuhoerer gezaehlt, nie als 0 W gewertet. Bis
     * 1.0.3 ergab apower -120.5 "laeuft 0" mit status_ok 1. */
    if (!pw_watt_gueltig($m['watt'])) {
        return array('art' => 'unsinn', 'watt' => $m['watt'], 'neben' => $neben,
                     'versucht' => 0, 'gescheitert' => 0);
    }

    $neben['volt'] = $m['volt'];
    $neben['ampere'] = $m['ampere'];
    $neben['hertz'] = $m['hertz'];
    $versucht = 0; $fehl = 0;
    if ($schreiben) {
        list($stand, $grund, $versucht, $fehl) =
            pw_verarbeiten($m['watt'], $cfg, $jetzt, 'mqtt', false, $neben);
        if ($stand === null && $grund !== 'belegt') {
            pw_log('Zuhoerer: Zustand konnte nicht geschrieben werden (' . $grund . ').');
        }
    }
    return array('art' => 'messwert', 'watt' => $m['watt'], 'neben' => $neben,
                 'versucht' => $versucht, 'gescheitert' => $fehl);
}

/**
 * Ein Signal schicken - mit posix_kill, wenn es das gibt, sonst ueber die
 * Schale. Die Erweiterung posix ist auf einem LoxBerry nicht zugesichert,
 * und ein fehlendes posix_kill() waere kein abfangbarer Fehler, sondern
 * ein toedlicher. Die PID ist immer eine Zahl - da kann nichts
 * eingeschleust werden.
 */
function pw_signal($pid, $nr)
{
    $pid = (int) $pid;
    $nr = (int) $nr;
    if ($pid <= 1) { return false; }
    /* GEPRUEFT WIRD VOR JEDEM SIGNAL, nicht nur vor dem ersten.
     *
     * Prozessnummern werden wiederverwendet. Liegt eine alte PID-Datei
     * herum und traegt ihre Zahl inzwischen einen fremden Vorgang, beendete
     * das Signal genau den. In WSL gemessen (18.09.2026,
     * Pruefung-Pumpenwacht-1.0.2, Fall fremd_preupgrade): ein Koeder
     * "sleep 600", dessen Nummer in dienst.pid stand, war nach
     * preupgrade.sh tot. Und im Fall fremd_hart, wo der Koeder das erste
     * Signal nicht beachtet, half eine Pruefung vor dem ERSTEN Signal
     * nichts - das harte kam ungeprueft hinterher.
     *
     * Die Pruefung steht in dieser Funktion und nicht bei ihren Aufrufern:
     * einen Aufrufer kann man beim Erweitern vergessen, den einen Ausgang
     * nicht (dieselbe Ueberlegung wie beim Wachposten in index.php). */
    if (!pw_ist_dienst($pid)) {
        pw_log('Signal ' . $nr . ' an ' . $pid . ' NICHT geschickt: die Nummer '
             . 'gehoert keinem Zuhoerer dieses Plugins.');
        return false;
    }
    if (function_exists('posix_kill')) { return @posix_kill($pid, $nr); }
    if (function_exists('exec')) {
        @exec('kill -' . $nr . ' ' . $pid . ' 2>/dev/null');
        return true;
    }
    return false;
}

/**
 * Der Bericht des Zuhoerers.
 *
 * Er zaehlt seit seinem Start: Zeilen mit Messwert, Zeilen ohne, und Zeilen,
 * die zu KEINER Pumpe gehoeren. Die dritte Zahl ist die interessante - eine
 * Zeile ohne Pumpe ist ein Einrichtungsfehler, meistens ein von Hand
 * erweitertes Abo, und der Zuhoerer verwirft sie.
 *
 * Ohne Datei: ein leeres Feld. "Keine Auskunft" ist nicht "null fremde".
 */
function pw_dienst_bericht()
{
    $d = pw_json_lesen(pw_paths()['datadir'] . '/dienst.json');
    return is_array($d) && isset($d['ts']) ? $d : array();
}

/** Der Pfad des Zuhoerers, so wie der Installer ihn ablegt. */
function pw_dienst_pfad()
{
    $p = pw_paths();
    return $p['home'] . '/bin/plugins/' . $p['plugin'] . '/pw_dienst.php';
}

/**
 * Die Benutzernummern, deren Prozesse als eigener Zuhoerer gelten.
 *
 * Der Minutentakt laeuft als loxberry (Regeln/06), die Hakenskripte als
 * root. Die Nummer kommt aus /etc/passwd und nicht aus posix_getpwnam():
 * die posix-Erweiterung ist auf einem LoxBerry nicht zugesichert und steht
 * nicht in dpkg/apt. Dazu die eigene Nummer - was dieser Prozess selbst
 * gestartet hat, gehoert ihm.
 *
 * is_readable() VOR dem Lesen, nicht nur ein @ davor: der Pruefstand
 * rendert die Oberflaeche auch unter Windows, dort gibt es weder
 * /etc/passwd noch /proc, und ein eigener Fehleraufnehmer sieht die
 * Meldung auch hinter dem @.
 */
function pw_dienst_uids()
{
    static $u = null;
    if ($u !== null) { return $u; }
    $u = array();
    $eigen = @getmyuid();
    if ($eigen !== false) { $u[] = (int) $eigen; }
    $zeilen = is_readable('/etc/passwd')
        ? @file('/etc/passwd', FILE_IGNORE_NEW_LINES) : false;
    if (is_array($zeilen)) {
        foreach ($zeilen as $z) {
            $f = explode(':', $z);
            if (isset($f[2]) && $f[0] === 'loxberry') { $u[] = (int) $f[2]; break; }
        }
    }
    $u = array_values(array_unique($u));
    return $u;
}

/**
 * Ist diese Nummer ein Zuhoerer DIESES Plugins? Argumentweise.
 *
 * Ein Treffer hat GENAU zwei Argumente: einen php-Interpreter und den vollen
 * Dienstpfad dieses Plugin-Ordners. Dazu gehoert er dem eigenen Benutzer
 * oder loxberry.
 *
 * Damit trifft die Erkennung nicht mehr: einen Editor mit der Datei offen,
 * eine Suche, in deren Befehlszeile der Pfad als Muster steht, den eigenen
 * Aufruf "php pw_dienst.php stop" (drei Argumente), den Selbsttest mit
 * --selbsttest, den Zuhoerer eines zweiten Plugin-Ordners - und vor allem
 * keinen beliebigen fremden Vorgang, dessen Nummer zufaellig in der
 * PID-Datei steht. Bis 1.0.2 fragte diese Stelle nur, OB die Nummer lebt.
 *
 * Bauart: APC-UPS 1.2.11 apc_ist_dienst(), Chromecast4lox 1.3.11
 * cc_dienst_pids(), Midea2Lox 4.5.7.
 */
function pw_ist_dienst($pid)
{
    $pid = (int) $pid;
    if ($pid <= 1) { return false; }
    $datei = '/proc/' . $pid . '/cmdline';
    $roh = is_readable($datei) ? (string) @file_get_contents($datei) : '';
    if ($roh === '') { return false; }
    $args = explode("\0", rtrim($roh, "\0"));
    if (count($args) !== 2) { return false; }
    if ($args[1] !== pw_dienst_pfad()) { return false; }
    /* php, php7.4, php8.4 - der Minutentakt ruft ihn ausdruecklich ueber
     * "php" auf, damit ein verlorenes Ausfuehrungsrecht nicht lautlos
     * durchfaellt. In argv[0] steht dann genau das, was dort aufgerufen
     * wurde, nicht der aufgeloeste Pfad. */
    if (!preg_match('/^php[0-9.]*$/', basename($args[0]))) { return false; }
    $besitzer = @fileowner('/proc/' . $pid);
    if ($besitzer === false) { return false; }
    return in_array((int) $besitzer, pw_dienst_uids(), true);
}

/**
 * ALLE Zuhoerer dieses Plugins - nicht der erste.
 *
 * Es kann mehr als einen geben: raeumt der Installer beim Upgrade
 * data/plugins/<ordner> ab (purge_installation, Regeln/06), verschwindet die
 * Sperrdatei unter dem laufenden Zuhoerer, und der naechste Minutentakt
 * startet einen zweiten. In WSL gemessen (18.09.2026, Fall zwei): "stop"
 * beendete bis 1.0.2 nur die Nummer aus der PID-Datei, der andere blieb
 * stehen und horchte weiter.
 *
 * Rueckgabe: aufsteigend sortierte Liste von Prozessnummern.
 */
function pw_dienst_pids()
{
    $aus = array();
    if (!is_dir('/proc')) { return $aus; }
    $d = @opendir('/proc');
    if ($d === false) { return $aus; }
    while (($e = readdir($d)) !== false) {
        if (!preg_match('/^[0-9]+$/', $e)) { continue; }
        if (pw_ist_dienst((int) $e)) { $aus[] = (int) $e; }
    }
    closedir($d);
    sort($aus);
    return $aus;
}

/**
 * Laeuft der Zuhoerer? Rueckgabe: PID oder 0.
 *
 * Die PID-Datei bleibt die erste Frage - steht ihre Nummer unter den
 * Treffern, ist sie die Antwort. Sie ist aber nicht mehr die einzige
 * Quelle: ohne sie fand der Waechter im Minutentakt bis 1.0.2 keinen
 * laufenden Zuhoerer und startete einen zweiten (gemessen 18.09.2026,
 * Fall status).
 */
function pw_dienst_pid()
{
    $pids = pw_dienst_pids();
    if (!$pids) { return 0; }
    $p = pw_paths();
    $datei = $p['datadir'] . '/dienst.pid';
    if (is_file($datei)) {
        $eingetragen = (int) trim((string) @file_get_contents($datei));
        if (in_array($eingetragen, $pids, true)) { return $eingetragen; }
    }
    return $pids[0];
}

/** Das Lebenszeichen des Zuhoerers: wann hat er zuletzt etwas getan? */
function pw_dienst_alter()
{
    $p = pw_paths();
    $datei = $p['datadir'] . '/dienst.ts';
    if (!is_file($datei)) { return -1; }
    $ts = (int) trim((string) @file_get_contents($datei));
    return $ts > 0 ? (time() - $ts) : -1;
}

/* ==================================================================
 * Neu in 1.0.4
 * ================================================================== */

/**
 * Eine Datei unteilbar schreiben - RECHTE VOR INHALT (C9, Regeln/03).
 *
 * Die Zwischendatei traegt die Prozessnummer, wird exklusiv angelegt,
 * bekommt ihre Rechte, BEVOR ein Byte darin steht, und wird erst nach
 * geprueftem Schreiben umbenannt. Eine gekuerzte Schreibung (volle Karte)
 * laesst das Ziel unberuehrt.
 */
function pw_datei_schreiben($pfad, $inhalt, $rechte = 0664)
{
    $inhalt = (string) $inhalt;
    $d = dirname($pfad);
    if (!is_dir($d)) { @mkdir($d, 0775, true); }
    $tmp = $pfad . '.' . getmypid() . '.neu';
    if (is_file($tmp)) { @unlink($tmp); }
    $fh = @fopen($tmp, 'x');
    if (!$fh) { return false; }
    @chmod($tmp, $rechte);
    $n = @fwrite($fh, $inhalt);
    $gut = is_int($n) && $n === strlen($inhalt) && @fflush($fh);
    @fclose($fh);
    if (!$gut) { @unlink($tmp); return false; }
    if (!@rename($tmp, $pfad)) { @unlink($tmp); return false; }
    return true;
}

/** Eine Datei kopieren - ueber pw_datei_schreiben(), also Rechte vor Inhalt. */
function pw_datei_kopieren($quelle, $ziel, $rechte = 0600)
{
    if (!is_file($quelle)) { return false; }
    $inhalt = @file_get_contents($quelle);
    if (!is_string($inhalt)) { return false; }
    return pw_datei_schreiben($ziel, $inhalt, $rechte);
}

/**
 * Kann dieser Wert eine Leistungsaufnahme sein? (C7)
 *
 * Endlich und nicht unter -5 W (Entscheidung 13: bis -5 W ist es Messrauschen
 * einer stehenden Pumpe, pw_verarbeiten() rechnet es als 0). Alles andere ist
 * KEINE Messung - nie "Pumpe steht".
 */
if (!defined('PW_WATT_UNTERGRENZE')) { define('PW_WATT_UNTERGRENZE', -5.0); }
function pw_watt_gueltig($w)
{
    if (is_bool($w) || $w === null) { return false; }
    if (!is_int($w) && !is_float($w)) {
        $s = str_replace(',', '.', trim((string) $w));
        if ($s === '' || !is_numeric($s)) { return false; }
        $w = (float) $s;
    }
    $f = (float) $w;
    return is_finite($f) && $f >= PW_WATT_UNTERGRENZE;
}

/** Eine Pumpenkennung, wie die Oberflaeche sie vergibt (O6). */
function pw_kennung_gueltig($id)
{
    return is_string($id) && preg_match('/^[a-z0-9_\-]{1,32}$/', $id) === 1;
}

/**
 * Der Name des virtuellen Eingangs, den das MQTT-Gateway aus einem Thema
 * bildet (B5): '/', '%' und ' ' werden '_' - auch im Praefix. Gateway V2
 * build_vi_name(), V1 im HTTP-Betrieb (Regeln/07, Abschnitt 1).
 */
function pw_eingangsname($praefix, $feld)
{
    return str_replace(array('/', '%', ' '), '_', (string) $praefix . '/' . (string) $feld);
}

/**
 * Koennen zwei MQTT-Filter dasselbe Thema treffen? (B4)
 *
 * Abschnittsweise: '#' deckt den Rest, '+' genau einen Abschnitt.
 */
function pw_filter_ueberlappt($a, $b)
{
    $x = explode('/', (string) $a);
    $y = explode('/', (string) $b);
    $n = max(count($x), count($y));
    for ($i = 0; $i < $n; $i++) {
        $p = isset($x[$i]) ? $x[$i] : null;
        $q = isset($y[$i]) ? $y[$i] : null;
        if ($p === '#' || $q === '#') { return true; }
        if ($p === null || $q === null) { return false; }
        if ($p === '+' || $q === '+' || $p === $q) { continue; }
        return false;
    }
    return true;
}

/**
 * Trifft ein Quell-Filter ein eigenes Thema? (B4, 1.0.4)
 *
 * Die eigenen Themen sind <praefix>/<feld> jeder Pumpe. Ein Filter wie '#',
 * '+/+' oder 'pumpe/#' beim Praefix 'pumpe' liess den Zuhoerer die eigenen
 * Veroeffentlichungen als Watt lesen: 25 Echozeilen -> 331 neue Datagramme
 * (Pruefbericht mqtt B4). Rueckgabe: Liste "<kennung>: <filter> -> <praefix>/".
 */
function pw_quelle_kollisionen($voll)
{
    $aus = array();
    $liste = isset($voll['pumpen']) && is_array($voll['pumpen']) ? $voll['pumpen'] : array();
    $praefixe = array();
    foreach ($liste as $p) {
        if (is_array($p)) { $praefixe[] = pw_mqtt_thema_saeubern(isset($p['mqtt_topic']) ? $p['mqtt_topic'] : 'pumpe'); }
    }
    foreach ($liste as $p) {
        if (!is_array($p)) { continue; }
        $f = trim((string) (isset($p['quelle_topic']) ? $p['quelle_topic'] : ''));
        if ($f === '') { continue; }
        foreach (array_unique($praefixe) as $pr) {
            if (pw_filter_ueberlappt($f, $pr . '/+')) {
                $aus[] = (isset($p['id']) ? (string) $p['id'] : '?') . ': ' . $f . ' -> ' . $pr . '/';
            }
        }
    }
    return $aus;
}

/** Die eigenen Praefixe aller Pumpen - fuer den Zuhoerer (B4). */
function pw_eigene_praefixe($voll)
{
    $aus = array();
    foreach (isset($voll['pumpen']) && is_array($voll['pumpen']) ? $voll['pumpen'] : array() as $p) {
        if (is_array($p)) { $aus[] = pw_mqtt_thema_saeubern(isset($p['mqtt_topic']) ? $p['mqtt_topic'] : 'pumpe'); }
    }
    return array_values(array_unique($aus));
}

/**
 * Das Lebenszeichen, wenn sich der Zustand nirgends schreiben laesst (C5).
 * status_ok=0, dreimal (Alarmweg), nichts wird geschrieben.
 */
function pw_lebenszeichen_stoerung($cfg, $jetzt)
{
    $st = pw_stand(isset($cfg['id']) ? (string) $cfg['id'] : null);
    $leben = array(
        'status_ok'        => 0,
        'status_ts'        => (int) $jetzt,
        'status_zaehler'   => ((int) pw_zahl(isset($st['status_zaehler']) ? $st['status_zaehler'] : -1, -1.0) + 1) % 1000,
        'status_quelle_ts' => (int) pw_zahl(isset($st['quelle_ts']) ? $st['quelle_ts'] : 0, 0.0),
    );
    $folge = array('status_ok', 'status_ts', 'status_zaehler', 'status_quelle_ts');
    for ($i = 1; $i < PW_ALARM_WIEDERHOLUNG; $i++) { $folge[] = 'status_ok'; }
    list($v, $f) = pw_mqtt_publish($leben, $cfg, $folge);
    return array($v, $f);
}

/** Wo steht der Minutentakt? (O13) Rueckgabe array(1|0|2, Text). */
function pw_cron_lage()
{
    $p = pw_paths();
    $orte = ($p['home'] !== '') ? (glob($p['home'] . '/system/cron/cron.*/' . $p['plugin']) ?: array()) : array();
    if ($orte) {
        return array(1, substr($orte[0], strlen($p['home']) + 1));
    }
    if (is_file($p['home'] . '/bin/plugins/' . $p['plugin'] . '/pw_takt.php')) {
        return array(0, pw_t('PRUEF.CRON_FEHLT'));
    }
    if (is_file(dirname(dirname(__DIR__)) . '/cron/cron.01min')) {
        return array(1, 'cron/cron.01min');
    }
    return array(2, '');
}

/* ---------------- B9: retained Themen am Broker abraeumen ---------------- */

/** Wo die frueher benutzten Praefixe liegen (B9). */
function pw_mqtt_praefixe_datei()
{
    return pw_paths()['datadir'] . '/mqtt_praefixe.json';
}

/** Die je benutzten Praefixe, nur in der Form eines Themas. */
function pw_mqtt_praefixe_gemerkt()
{
    $f = pw_mqtt_praefixe_datei();
    $d = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
    $aus = array();
    foreach (is_array($d) ? $d : array() as $p) {
        if (is_string($p) && strlen($p) <= 64 && preg_match('#^[A-Za-z0-9_-]+(/[A-Za-z0-9_-]+)*$#', $p)) {
            $aus[$p] = true;
        }
    }
    return array_keys($aus);
}

/** Ein Praefix in die Liste aufnehmen. preupgrade.sh legt die Liste mit dem Bestand beiseite. */
function pw_mqtt_praefix_merken($praefix)
{
    $praefix = (string) $praefix;
    if (strlen($praefix) > 64 || !preg_match('#^[A-Za-z0-9_-]+(/[A-Za-z0-9_-]+)*$#', $praefix)) { return false; }
    $l = pw_mqtt_praefixe_gemerkt();
    if (in_array($praefix, $l, true)) { return true; }
    $l[] = $praefix;
    return pw_datei_schreiben(pw_mqtt_praefixe_datei(), json_encode(array_values(array_slice($l, -20))), 0644);
}

/**
 * Den Broker fragen, welche der Themen er zurueckbehaelt - und sie auf
 * Wunsch auf DERSELBEN Verbindung loeschen (B9).
 *
 * MQTT 3.1.1 von Hand: CONNECT, SUBSCRIBE (QoS 0), bei $leeren
 * UNSUBSCRIBE, je belegtem Thema PUBLISH mit leerer, zurueckbehaltener
 * Nutzlast, PINGREQ als Schranke, DISCONNECT. Bauform
 * oc_mqtt_behalten_liste() (Spotpreis-Octopus 1.1.16), dort am Geraet
 * belegt: der UDP-Eingang des Gateways verwirft unter Last Loeschungen,
 * TCP nicht. Das Kennwort steht nur im CONNECT-Paket.
 *
 * Rueckgabe array('lage' => 'ok'|'unbekannt', 'belegt' => array(thema => true),
 *                 'geleert' => array(thema)).
 */
function pw_mqtt_behalten_liste(array $themen, $leeren = false)
{
    $aus = array('lage' => 'unbekannt', 'belegt' => array(), 'geleert' => array());
    $soll = array();
    foreach ($themen as $t) {
        if ((string) $t !== '') { $soll[(string) $t] = true; }
    }
    if (!$soll) { $aus['lage'] = 'ok'; return $aus; }
    $b = pw_broker();
    $host = trim((string) $b['host']);
    if ($host === '' || $host === 'localhost') { $host = '127.0.0.1'; }
    $port = (int) $b['port'];
    if ($port <= 0 || $port > 65535) { $port = 1883; }
    $benutzer = pw_optionswert($b['user']);
    $kennwort = pw_optionswert($b['pass']);

    set_error_handler(function () { return true; });
    $s = stream_socket_client('tcp://' . $host . ':' . $port, $errno, $errstr, 2);
    restore_error_handler();
    if (!$s) { return $aus; }
    stream_set_timeout($s, 1);

    $zk = function ($t) { return pack('n', strlen($t)) . $t; };
    $laenge = function ($n) {
        $o = '';
        do {
            $b = $n % 128;
            $n = intdiv($n, 128);
            if ($n > 0) { $b |= 128; }
            $o .= chr($b);
        } while ($n > 0);
        return $o;
    };
    $lies = function ($n) use ($s) {
        $d = '';
        /* bis 1.0.15 ohne Frist: ein Broker, der ein Paket ankuendigt und nur tropfenweise liefert, hielt den Leser fest. Schweigt er ganz, greift schon stream_set_timeout(). */
        $lies_bis = microtime(true) + 5.0;
        while (strlen($d) < $n) {
            if (microtime(true) >= $lies_bis) { return null; }
            $t = @fread($s, $n - strlen($d));
            if ($t === false || $t === '') {
                $meta = stream_get_meta_data($s);
                if (!empty($meta['timed_out']) || !empty($meta['eof']) || feof($s)) { return null; }
                continue;
            }
            $d .= $t;
        }
        return $d;
    };
    $paket = function () use ($lies) {
        $k = $lies(1);
        if ($k === null) { return null; }
        $n = 0; $mult = 1;
        for ($i = 0; $i < 4; $i++) {
            $b = $lies(1);
            if ($b === null) { return null; }
            $n += (ord($b) & 127) * $mult;
            $mult *= 128;
            if (!(ord($b) & 128)) { break; }
        }
        $r = ($n > 0) ? $lies($n) : '';
        return ($r === null) ? null : array(ord($k), $r);
    };
    $senden = function ($roh) use ($s) {
        $n = @fwrite($s, $roh);
        return is_int($n) && $n === strlen($roh);
    };

    $flags = 0x02;
    $nutz = $zk('pwrueck' . getmypid());
    if ($benutzer !== '') {
        $flags |= 0x80;
        if ($kennwort !== '') { $flags |= 0x40; }
    }
    $kopf = $zk('MQTT') . chr(4) . chr($flags) . pack('n', 10);
    if ($benutzer !== '') {
        $nutz .= $zk($benutzer);
        if ($kennwort !== '') { $nutz .= $zk($kennwort); }
    }
    if ($senden(chr(0x10) . $laenge(strlen($kopf . $nutz)) . $kopf . $nutz)) {
        $ack = $paket();
        if ($ack !== null && ($ack[0] >> 4) === 2 && strlen($ack[1]) >= 2 && ord($ack[1][1]) === 0) {
            $sub = pack('n', 1);
            foreach (array_keys($soll) as $t) { $sub .= $zk($t) . chr(0); }
            $senden(chr(0x82) . $laenge(strlen($sub)) . $sub);
            $bestaetigt = false;
            $ende = microtime(true) + 3.0;
            while (microtime(true) < $ende) {
                $pk = $paket();
                if ($pk === null) { break; }
                $art = $pk[0] >> 4;
                if ($art === 9) {
                    /* Ab 0x80 abgelehnt (etwa durch eine ACL) - dann gilt
                     * nichts als gelesen (Bauform Beschattungswaechter 0.9.21). */
                    $rc = (string) substr($pk[1], 2);
                    if (strlen($rc) !== count($soll)) { break; }
                    $abgelehnt = false;
                    for ($i = 0; $i < strlen($rc); $i++) {
                        if (ord($rc[$i]) >= 0x80) { $abgelehnt = true; }
                    }
                    if ($abgelehnt) { break; }
                    $bestaetigt = true;
                    $ende = min($ende, microtime(true) + 1.0);
                } elseif ($art === 3 && strlen($pk[1]) >= 2) {
                    $tl = unpack('n', substr($pk[1], 0, 2));
                    $t = substr($pk[1], 2, $tl[1]);
                    $versatz = 2 + $tl[1] + ((($pk[0] >> 1) & 3) > 0 ? 2 : 0);
                    $wert = (string) substr($pk[1], $versatz);
                    if (isset($soll[$t]) && ($pk[0] & 1) && $wert !== '') {
                        $aus['belegt'][$t] = true;
                        if (count($aus['belegt']) === count($soll)) { break; }
                    }
                }
            }
            if ($bestaetigt || $aus['belegt']) { $aus['lage'] = 'ok'; }
            if ($leeren && $aus['lage'] === 'ok' && $aus['belegt']) {
                $unsub = pack('n', 2);
                foreach (array_keys($soll) as $t) { $unsub .= $zk($t); }
                $senden(chr(0xA2) . $laenge(strlen($unsub)) . $unsub);
                foreach (array_keys($aus['belegt']) as $t) {
                    $rumpf = $zk($t);
                    if ($senden(chr(0x31) . $laenge(strlen($rumpf)) . $rumpf)) { $aus['geleert'][] = $t; }
                }
                $senden(chr(0xC0) . chr(0));
                $schranke = microtime(true) + 3.0;
                while (microtime(true) < $schranke) {
                    $pk = $paket();
                    if ($pk === null || ($pk[0] >> 4) === 13) { break; }
                }
            }
        }
        $senden(chr(0xE0) . chr(0));
    }
    fclose($s);
    return $aus;
}

/**
 * Die retained Themen der Linie unter EINEM Praefix leeren (B9).
 *
 * Nur eigene Themen (pw_retain_liste()), nie ein fremdes unter demselben
 * Praefix. Weg: der Broker selbst, Runde fuer Runde nachgelesen. Nur wenn
 * er nicht zu fragen ist, der UDP-Eingang des Gateways ("retain <thema> "
 * mit leerer Nutzlast) - ohne Beleg, und die Meldung sagt das.
 *
 * Rueckgabe array('rc' => 0|1|2, 'weg' => 'tcp'|'udp'|'-', 'offen' => Liste,
 * 'geleert' => Anzahl, 'zeilen' => Meldungen <OK>/<INFO>/<WARNING>).
 */
function pw_mqtt_praefix_leeren($praefix, $runden = 3, $pause = 1.0)
{
    $praefix = (string) $praefix;
    $alle = array();
    foreach (pw_retain_liste() as $t) { $alle[] = $praefix . '/' . $t; }
    $n = count($alle);
    $erg = array('rc' => 0, 'weg' => 'tcp', 'offen' => array(), 'geleert' => 0, 'zeilen' => array());
    $offen = $alle;
    $gefragt = false;
    $bestaetigt = false;
    for ($r = 1; $r <= max(1, (int) $runden); $r++) {
        if ($r > 1) { usleep((int) (max(0.1, (float) $pause) * 1000000)); }
        $f = pw_mqtt_behalten_liste($offen, true);
        if ($f['lage'] !== 'ok') { break; }
        $gefragt = true;
        $erg['geleert'] += count($f['geleert']);
        $offen = array_keys($f['belegt']);
        if (!$offen) { $bestaetigt = true; break; }
    }
    if ($gefragt && !$bestaetigt) {
        usleep(300000);
        $f = pw_mqtt_behalten_liste($offen);
        if ($f['lage'] === 'ok') {
            $offen = array_keys($f['belegt']);
            $bestaetigt = !$offen;
        } else {
            $gefragt = false;
        }
    }
    if ($gefragt && $bestaetigt) {
        $erg['zeilen'][] = $erg['geleert'] > 0
            ? '<OK> MQTT: ' . $erg['geleert'] . ' retained Themen unter ' . $praefix
              . '/ direkt am Broker geloescht; der Broker bestaetigt: keines der ' . $n
              . ' Themen steht mehr retained.'
            : '<OK> MQTT: der Broker bestaetigt: keines der ' . $n . ' Themen unter ' . $praefix
              . '/ steht retained - nichts zu leeren.';
        return $erg;
    }
    if ($gefragt) {
        $erg['rc'] = 1;
        $erg['offen'] = $offen;
        $erg['zeilen'][] = '<WARNING> MQTT: ' . count($offen) . ' Themen stehen noch retained im Broker ('
            . implode(', ', array_slice($offen, 0, 6)) . '). Von Hand: mosquitto_pub -r -n -t <thema>';
        return $erg;
    }
    $erg['weg'] = 'udp';
    $g = pw_mqtt_gateway_info();
    if (!$g['udpport']) {
        $erg['rc'] = 2;
        $erg['weg'] = '-';
        $erg['zeilen'][] = '<INFO> MQTT: der Broker liess sich nicht befragen, und in der general.json steht '
            . 'kein UDP-Eingang des Gateways - retained Themen unter ' . $praefix . '/ wurden nicht geleert.';
        return $erg;
    }
    $strom = @stream_socket_client('udp://127.0.0.1:' . (int) $g['udpport'], $errno, $errstr, 2);
    if (!$strom) {
        $erg['rc'] = 1;
        $erg['zeilen'][] = '<WARNING> MQTT: weder der Broker noch der UDP-Eingang des Gateways waren '
            . 'erreichbar - retained Themen unter ' . $praefix . '/ wurden nicht geleert.';
        return $erg;
    }
    $datagramme = 0;
    for ($r = 1; $r <= max(1, (int) $runden); $r++) {
        if ($r > 1) { usleep((int) (max(0.1, (float) $pause) * 1000000)); }
        foreach ($alle as $t) {
            if ($datagramme > 0) { usleep(PW_UDP_PAUSE_US); }
            @fwrite($strom, 'retain ' . $t . ' ');
            $datagramme++;
        }
    }
    fclose($strom);
    $erg['zeilen'][] = '<INFO> MQTT: der Broker liess sich nicht befragen - ' . $n . ' Themen unter ' . $praefix
        . '/ mit leerer Nutzlast an den UDP-Eingang ' . (int) $g['udpport'] . ' des Gateways gesendet ('
        . $datagramme . ' Datagramme), nicht nachgelesen. Was stehen bleibt, laesst sich mit '
        . 'mosquitto_pub -r -n -t <thema> von Hand loeschen.';
    return $erg;
}

/**
 * Aus der Deinstallation (bin/pw_takt.php --mqtt-leeren): unter JEDEM je
 * benutzten Praefix abraeumen - die Praefixe aller Pumpen und die gemerkten
 * (B9). Liest die Konfiguration ohne Selbstheilung, schreibt nichts.
 * Rueckgabe 0 geleert oder nichts zu leeren, 1 es steht noch etwas bzw.
 * nicht nachpruefbar, 2 nicht moeglich.
 */
function pw_mqtt_leeren($runden = 3, $pause = 1.0)
{
    /* Die Praefixe der Konfiguration nur, wenn es eine gibt: die
     * Deinstallation entfernt sie VOR dem Leeren (sonst schriebe eine
     * Anlieferung aus Loxone die Themen gleich wieder hinein) und hat die
     * Praefixe vorher mit --mqtt-merken festgehalten. Ohne Datei ergaebe die
     * Wanderung eine Werkspumpe "pumpe" - die gehoert niemandem. */
    $liste = array();
    if (pw_inhalt_oder_null(pw_paths()['config']) !== null) {
        $liste = pw_eigene_praefixe(pw_config(false));
    }
    foreach (pw_mqtt_praefixe_gemerkt() as $p) {
        if (!in_array($p, $liste, true)) { $liste[] = $p; }
    }
    $rc = 0;
    foreach ($liste as $p) {
        $e = pw_mqtt_praefix_leeren($p, $runden, $pause);
        foreach ($e['zeilen'] as $z) { echo $z . "\n"; }
        $rc = max($rc, (int) $e['rc']);
    }
    return $rc;
}

/**
 * Die Oberflaeche raeumt ein Praefix ab (B9): Praefixwechsel im Reiter MQTT,
 * eine entfernte Pumpe, eine zurueckgespielte Sicherung. Rueckgabe
 * array(Meldungen, Fehler) in der Sprache der Oberflaeche; das Protokoll
 * bekommt die Zeilen von pw_mqtt_praefix_leeren().
 */
function pw_ui_praefix_leeren($praefix)
{
    $e = pw_mqtt_praefix_leeren($praefix, 3, 0.5);
    $m = array();
    $f = array();
    if ($e['weg'] === 'tcp' && $e['rc'] === 0) {
        $m[] = $e['geleert'] > 0 ? sprintf(pw_t('MQTT.ALT_GELEERT'), $praefix, $e['geleert'])
                                 : sprintf(pw_t('MQTT.ALT_LEER'), $praefix);
    } elseif ($e['weg'] === 'tcp') {
        $f[] = sprintf(pw_t('MQTT.ALT_OFFEN'), $praefix, count($e['offen']), implode(', ', $e['offen']));
    } elseif ($e['weg'] === 'udp' && $e['rc'] === 0) {
        $m[] = sprintf(pw_t('MQTT.ALT_UDP'), $praefix);
    } else {
        $f[] = sprintf(pw_t('MQTT.ALT_NICHT'), $praefix);
    }
    foreach ($e['zeilen'] as $z) { pw_log('Praefixwechsel: ' . preg_replace('/^<[A-Z]+> /', '', $z)); }
    return array($m, $f);
}

/* ---------------- C4: Waisen des Zuhoerers ---------------- */

/**
 * Die Marke, die der Zuhoerer seinem mosquitto_sub in die Umgebung legt.
 * Eine Waise (ihr Zuhoerer ist tot) ist daran und an ihrem Besitzer zu
 * erkennen - nicht am Namen, nicht an der Befehlszeile.
 */
function pw_zuhoerer_marke()
{
    return 'PW_ZUHOERER=' . pw_paths()['datadir'];
}

/** Traegt der Prozess die Marke und gehoert er uns? */
function pw_ist_zuhoerer_kind($pid)
{
    $pid = (int) $pid;
    if ($pid <= 1 || $pid === (int) getmypid()) { return false; }
    $f = '/proc/' . $pid . '/environ';
    $roh = is_readable($f) ? (string) @file_get_contents($f) : '';
    if ($roh === '' || !in_array(pw_zuhoerer_marke(), explode("\0", $roh), true)) { return false; }
    $b = @fileowner('/proc/' . $pid);
    return $b !== false && in_array((int) $b, pw_dienst_uids(), true);
}

/** Der Elternprozess laut /proc/<pid>/stat, 0 wenn unbekannt. */
function pw_elternprozess($pid)
{
    $f = '/proc/' . (int) $pid . '/stat';
    $roh = is_readable($f) ? (string) @file_get_contents($f) : '';
    $z = strrpos($roh, ')');
    if ($z === false) { return 0; }
    $teile = preg_split('/\s+/', trim(substr($roh, $z + 1)));
    return isset($teile[1]) ? (int) $teile[1] : 0;
}

/**
 * Kinder eines Zuhoerers, deren Zuhoerer nicht mehr lebt (C4, 1.0.4).
 *
 * Bis 1.0.3 vererbte der Zuhoerer seine Dateisperre an mosquitto_sub, und
 * nach stop, kill -9 oder einer Konfigurationsaenderung hielt die Waise sie:
 * jeder Neustart meldete "Es laeuft bereits ein Zuhoerer." (Pruefbericht
 * code C4). Seit 1.0.4 erbt das Kind die Sperre nicht mehr; eine Waise
 * gibt es trotzdem, bis sie beim naechsten Schreibversuch an SIGPIPE stirbt.
 */
function pw_zuhoerer_waisen()
{
    $aus = array();
    if (!is_dir('/proc')) { return $aus; }
    $dienste = pw_dienst_pids();
    $d = @opendir('/proc');
    if ($d === false) { return $aus; }
    while (($e = readdir($d)) !== false) {
        if (!preg_match('/^[0-9]+$/', $e)) { continue; }
        if (!pw_ist_zuhoerer_kind((int) $e)) { continue; }
        if (in_array(pw_elternprozess((int) $e), $dienste, true)) { continue; }
        $aus[] = (int) $e;
    }
    closedir($d);
    sort($aus);
    return $aus;
}

/** Waisen beenden - vor JEDEM Signal neu geprueft. Rueckgabe array(beendet, uebrig). */
function pw_waisen_beenden()
{
    $w = pw_zuhoerer_waisen();
    if (!$w) { return array(array(), array()); }
    $signal = function ($pid, $nr) {
        if (!pw_ist_zuhoerer_kind($pid)) { return; }
        if (function_exists('posix_kill')) { @posix_kill($pid, $nr); }
        elseif (function_exists('exec')) { @exec('kill -' . (int) $nr . ' ' . (int) $pid . ' 2>/dev/null'); }
    };
    foreach ($w as $pid) { $signal($pid, 15); }
    for ($i = 0; $i < 30; $i++) {
        usleep(100000);
        if (!array_filter($w, 'pw_ist_zuhoerer_kind')) { return array($w, array()); }
    }
    foreach ($w as $pid) { $signal($pid, 9); }
    usleep(300000);
    return array($w, array_values(array_filter($w, 'pw_ist_zuhoerer_kind')));
}

/* ---------------- O1: die Einmalmeldung der Oberflaeche ---------------- */

/**
 * Nach jedem POST leitet die Oberflaeche mit 303 um (Regeln/04); das
 * Ergebnis reist in dieser Datei - Datenordner, 0600, 120 s gueltig, nur
 * beim GET gelesen und dabei geloescht. Die Texte werden als KLARTEXT
 * abgelegt und bei der Ausgabe maskiert (Regeln/04, "Was ueber eine
 * Einmalmeldung hinausgeht, laeuft durch e()"); Aktionstoken und
 * Formulargeheimnis stehen nie darin.
 */
function pw_meldung_datei()
{
    return pw_paths()['datadir'] . '/einmalmeldung.json';
}

function pw_meldung_ablegen($daten)
{
    $c = pw_config(false);
    $geheim = array();
    /* c1: das SignalBot-Token ist ein Geheimnis wie die beiden eigenen. */
    foreach (array('aktionstoken', 'formgeheim', 'signal_token') as $k) {
        if (isset($c[$k]) && is_string($c[$k]) && $c[$k] !== '') { $geheim[] = $c[$k]; }
    }
    $f = pw_formtoken(pw_pumpe($c));
    if ($f !== '') { $geheim[] = $f; }
    $klar = function ($s) use ($geheim) {
        $s = trim(html_entity_decode(strip_tags((string) $s), ENT_QUOTES, 'UTF-8'));
        foreach ($geheim as $g) { $s = str_replace($g, '***', $s); }
        return $s;
    };
    $aus = array('zeit' => time());
    foreach (array('meldungen', 'fehler') as $k) {
        $aus[$k] = array();
        foreach (isset($daten[$k]) && is_array($daten[$k]) ? $daten[$k] : array() as $z) {
            $aus[$k][] = $klar($z);
        }
    }
    $aus['testausgabe'] = isset($daten['testausgabe']) ? (string) $daten['testausgabe'] : '';
    foreach ($geheim as $g) { $aus['testausgabe'] = str_replace($g, '***', $aus['testausgabe']); }
    /* X-2 (Regeln/04, Verbesserungsbau 30.09.2026): die eingetippten Werte
     * EINES beanstandeten Formulars. Nur Zeichenketten und Haken, keine
     * Steuerzeichen, hoechstens 4096 Zeichen; ein gespeichertes Geheimnis wird
     * auch hier ersetzt. Die Tokenfelder sammelt die Oberflaeche gar nicht. */
    if (isset($daten['eingaben']) && is_array($daten['eingaben'])
        && isset($daten['eingaben']['form']) && is_string($daten['eingaben']['form'])) {
        $ein = $daten['eingaben'];
        $e = array('form' => $ein['form'],
                   'pumpe' => isset($ein['pumpe']) && is_string($ein['pumpe']) ? $ein['pumpe'] : '',
                   'falsch' => array(), 'werte' => array(), 'haken' => array());
        foreach (isset($ein['falsch']) && is_array($ein['falsch']) ? $ein['falsch'] : array() as $x) {
            if (is_string($x)) { $e['falsch'][] = $x; }
        }
        foreach (isset($ein['werte']) && is_array($ein['werte']) ? $ein['werte'] : array() as $k => $v) {
            if (!is_string($k) || !is_string($v)) { continue; }
            $v = substr(preg_replace('/[\x00-\x1F\x7F]/', '', $v), 0, 4096);
            foreach ($geheim as $g) { $v = str_replace($g, '***', $v); }
            $e['werte'][$k] = $v;
        }
        foreach (isset($ein['haken']) && is_array($ein['haken']) ? $ein['haken'] : array() as $k => $v) {
            if (is_string($k)) { $e['haken'][$k] = !empty($v); }
        }
        $aus['eingaben'] = $e;
    }
    $js = json_encode($aus, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return is_string($js) && pw_datei_schreiben(pw_meldung_datei(), $js, 0600);
}

function pw_meldung_abholen()
{
    $f = pw_meldung_datei();
    clearstatcache(true, $f);
    if (!is_file($f)) { return null; }
    $d = json_decode((string) @file_get_contents($f), true);
    @unlink($f);
    if (!is_array($d) || !isset($d['zeit']) || abs(time() - (int) $d['zeit']) > 120) { return null; }
    return $d;
}

/* ==================================================================
 * X-3 (Verbesserungsbau 30.09.2026): besteht die eigene Sicherung das
 * eigene Zurueckspielen?
 * ==================================================================
 *
 * Ueber DIESELBE Funktion wie das Zurueckspielen (sicherung_lesen() des gemeinsamen
 * Moduls mit pw_sicherung_beschreibung(), seit 1.0.25), mit der Datei, die der
 * Knopf "Einstellungen sichern" gerade liefern wuerde.
 * Rueckgabe: die Beanstandungen (leer = die Sicherung liesse sich
 * zurueckspielen). Der Knopf liefert die Datei trotzdem - die Oberflaeche
 * warnt nur (vb_RAHMEN, X-3).
 */
function pw_sicherung_selbstpruefung()
{
    $cfg = pw_config();
    $js = pw_sicherung_bauen($cfg);
    if (!is_string($js)) { return array(pw_t('SICHERUNG.K_SCHREIBFEHLER')); }
    $b = pw_sicherung_beschreibung($js);     // wie beim Zurueckspielen: mit der Datei (Pumpenliste, 'alt' leer)
    $r = sicherung_lesen($b, $js, $cfg);
    if ($r['ok']) { return array(); }
    $aus = array();
    foreach ($r['beanstandet'] as $x) {
        $aus[] = $x['text'] !== '' ? $x['text'] : sprintf(pw_t('SICHERUNG.K_WERT'), $x['name']);
    }
    return $aus;
}

/* ==================================================================
 * b1 (Verbesserungsbau 30.09.2026): der letzte Alarm je Pumpe
 * ==================================================================
 *
 * Der Reiter Test zeigt Beginn, Art und Ende des letzten Alarms. Er steht in
 * einer kleinen Merkdatei im Datenordner (alarm.json), die ein Update
 * ueberlebt wie Zaehler und Tagesbilanz: preupgrade.sh legt sie in den
 * Bestand, postupgrade.sh spielt sie zurueck (Entscheidung 13).
 *
 * Alarm heisst: Befund ungleich "ok". "keine Meldung" (die Quelle schweigt,
 * Entscheidung 12) zaehlt erst, wenn je ein Messwert kam - ohne je eine
 * Messung ist es eine Einrichtungsfrage und kein Ausfall; dieselbe Regel wie
 * beim Ruhe-Alarm (ein Waechter, der beim Einschalten Alarm gibt, wird
 * abgeschaltet). Und erst, wenn die Pumpe nach pw_stumm() stumm ist; bis
 * dahin aendert eine Messluecke am offenen Alarm nichts.
 *
 * Geschrieben wird NUR aus pw_verarbeiten(), also unter der Sperre des
 * Zustands, und nur, wenn sich die Lage aendert. Verglichen wird mit dem
 * offenen Alarm IN DER DATEI, nicht mit dem vorigen Befund: steht beim
 * ersten Durchlauf nach dem Update schon ein Alarm an, wird er so auch
 * aufgenommen (Beginn = erster gesehener Zeitpunkt). Wechselt ein Alarm die
 * Art (Schaltspiel -> Dauerlauf), endet der eine und beginnt der andere.
 * Wird die Pumpe stumm, ist der offene Alarm nur unterbrochen: er laeuft mit
 * seiner Nummer weiter, wenn derselbe Befund zurueckkommt, und endet mit dem
 * ersten anderen.
 *
 * Form: {"pumpen": {"<id>": {"nr": n, "aktuell": {...}, "vorher": {...},
 * "unterbrochen": {...}}}}, je Alarm nr, art (Befundkennung), beginn, ende
 * (0 = dauert an), beiwert. "nr" ist die hoechste vergebene Nummer.
 */
function pw_alarm_datei() { return pw_paths()['datadir'] . '/alarm.json'; }

/** Ist dieser Zustand ein Alarm? */
function pw_ist_alarm($stand)
{
    $b = isset($stand['befund']) ? (string) $stand['befund'] : '';
    if ($b === '' || $b === PW_OK) { return false; }
    if ($b === PW_STILL) {
        return pw_zahl(isset($stand['quelle_ts']) ? $stand['quelle_ts'] : 0, 0.0) > 0;
    }
    return true;
}

/** Ohne Messwert so lange gilt eine Pumpe als stumm: 3 x stale_s, mindestens 15 Minuten. */
function pw_stumm_grenze($cfg)
{
    return max(900, 3 * (int) pw_zahl(isset($cfg['stale_s']) ? $cfg['stale_s'] : 180, 180.0));
}

/**
 * Ist eine Pumpe stumm, die schon Messwerte geliefert hat? Alarm und Healthcheck fragen hier. 0 = nein, 2 = ja,
 * 1 = noch offen: LoxBerry oder Minutentakt laufen erst kuerzer als die Grenze.
 */
function pw_stumm($cfg, $stand, $jetzt)
{
    $grenze = pw_stumm_grenze($cfg);
    $ts = pw_zahl(isset($stand['quelle_ts']) ? $stand['quelle_ts'] : 0, 0.0);
    if ($ts <= 0 || $jetzt - $ts <= $grenze) { return 0; }
    $nachsicht = min($grenze, GESUND_NACHSICHT);
    $lb = gesund_laufzeit();
    $ab = pw_zahl(isset($stand['takt_ab']) ? $stand['takt_ab'] : 0, 0.0);
    return ($lb >= 0 && $lb <= $nachsicht) || $jetzt - $ab <= $nachsicht ? 1 : 2;
}

/** Die Alarmdaten EINER Pumpe - jeder Teil geprueft, nie eine halbe Zeile. */
function pw_alarm_lesen($id)
{
    $d = pw_zustand_lesen(pw_alarm_datei());
    $e = (isset($d['pumpen'][$id]) && is_array($d['pumpen'][$id])) ? $d['pumpen'][$id] : array();
    foreach (array('aktuell', 'vorher', 'unterbrochen') as $k) {
        if (!isset($e[$k]) || !is_array($e[$k]) || !isset($e[$k]['art'], $e[$k]['beginn'], $e[$k]['nr'])
            || !is_string($e[$k]['art'])) {
            $e[$k] = null;
            continue;
        }
        $e[$k] = array('nr' => (int) $e[$k]['nr'], 'art' => (string) $e[$k]['art'],
                       'beginn' => (int) pw_zahl($e[$k]['beginn'], 0.0),
                       'ende' => (int) pw_zahl(isset($e[$k]['ende']) ? $e[$k]['ende'] : 0, 0.0),
                       'beiwert' => pw_zahl(isset($e[$k]['beiwert']) ? $e[$k]['beiwert'] : 0, 0.0));
    }
    $e['nr'] = isset($e['nr']) ? (int) pw_zahl($e['nr'], 0.0) : 0;
    return array('nr' => $e['nr'], 'aktuell' => $e['aktuell'], 'vorher' => $e['vorher'], 'unterbrochen' => $e['unterbrochen']);
}

/** Aus pw_verarbeiten(), unter der Sperre des Zustands. */
function pw_alarm_merken($id, $neu, $jetzt, $cfg)
{
    $art = pw_ist_alarm($neu) ? (string) $neu['befund'] : '';
    if ($art === PW_STILL && pw_stumm($cfg, $neu, $jetzt) < 2) { return true; }
    $e = pw_alarm_lesen($id);
    $akt = $e['aktuell'];
    $offen = ($akt !== null && $akt['ende'] <= 0) ? $akt['art'] : '';
    if ($offen === $art) { return true; }
    $unt = ($e['unterbrochen'] !== null && $e['unterbrochen']['ende'] <= 0) ? $e['unterbrochen'] : null;
    if ($offen !== '' && $art === PW_STILL) {
        $unt = $akt;
    } elseif ($offen !== '') {
        $akt['ende'] = (int) $jetzt;
    }
    if ($unt !== null && $unt['art'] === $art) {
        $e['vorher'] = $akt;
        $akt = $unt;
        $unt = null;
    } else {
        if ($unt !== null && $art !== PW_STILL) { $unt['ende'] = (int) $jetzt; }
        if ($art !== '') {
            if ($art !== PW_STILL || $unt === null) { $e['vorher'] = $akt; }
            $e['nr'] = max($e['nr'], $akt !== null ? $akt['nr'] : 0) + 1;
            $akt = array('nr' => $e['nr'], 'art' => $art, 'ende' => 0,
                         'beginn' => (int) ($art === PW_STILL ? $neu['quelle_ts'] : $jetzt),
                         'beiwert' => round(pw_zahl(isset($neu['beiwert']) ? $neu['beiwert'] : 0, 0.0), 1));
        }
    }
    $e['aktuell'] = $akt;
    $e['unterbrochen'] = $unt;
    $d = pw_zustand_lesen(pw_alarm_datei());
    if (!isset($d['pumpen']) || !is_array($d['pumpen'])) { $d['pumpen'] = array(); }
    $d['pumpen'][$id] = $e;
    if (!pw_zustand_schreiben(pw_alarm_datei(), $d)) {
        static $gemeldet = false;
        if (!$gemeldet) {
            $gemeldet = true;
            pw_log('WARNUNG: Der letzte Alarm liess sich nicht festhalten (' . pw_alarm_datei()
                   . ') - der Reiter Test zeigt ihn nicht, und SignalBot meldet ihn nicht.');
        }
        return false;
    }
    return true;
}

/* ==================================================================
 * Nr. 36 b (Stufe 2, seit 1.0.7): Ansage bei Alarm ueber die gemeinsame Sprachausgabe
 * ==================================================================
 *
 * Ab Werk aus (Ausgabeart 'aus'). Angesagt wird der BEGINN eines Alarms - seit 1.0.27 jeder, auch ein beim Takt
 * schon geschlossener (pw_ansage_takt) - (Befund ungleich ok, wie
 * bei SignalBot) - nie ein Wert im Takt. Je Alarmart abwaehlbar (ansage_<befund>), hoechstens eine
 * Ansage je Pumpe und Art in 30 min (Wiederholsperre); haelt der Alarm an, wird eine gesperrte danach nachgeholt.
 * Aus dem Minutentakt, NACH dem Weg nach Loxone und nach SignalBot; beide laufen unabhaengig davon.
 * Ins Protokoll kommt nur das Ergebnis, nie der Text (Nr. 18).
 */
if (!defined('PW_ANSAGE_SPERRE_S')) { define('PW_ANSAGE_SPERRE_S', 1800); }

/** Erlaubte Ausgabearten: alle des Moduls ausser 'audioserver' (kein Antwortweg zu Loxone im Takt). */
function pw_ansage_modi()
{
    /* Nachtwelle N6 (1.0.15, Pflegewelle 22): dazu Sonos4Lox und, ab Modul 1.1.4, SonoX (ungemessen, kein Sonos im
     * Haus; das Modul prueft Installation und Zone bzw. Raum). Weitere Ausgabeziele (Tabelle, 'ziele') seit 1.0.15
     * mit Stamm 1.2.1 - pw_mit_zielen() unten; ohne Tabelle wie 1.1.4. Die Fassungspruefung schuetzt vor einer zuerst
     * geladenen aelteren Abschrift (Modul 1.1.4, Kopf "Wer 'sonox' anbietet"). */
    $m = array('aus', 'musicserver', 'ms4h', 'custom', 'alexang', 'cc4lox', 'sonos4lox');
    if (defined('ANSAGE_FASSUNG') && version_compare(ANSAGE_FASSUNG, '1.1.4', '>=')) { $m[] = 'sonox'; }
    return $m;
}

/** Welle Mehrfach-Ziele (Sprachmodul 1.2.1): bietet diese Linie die Tabelle der weiteren Ausgabeziele an? Nur, wenn die
 *  geladene Abschrift sie kann - laden zwei Abschriften im selben Prozess, gilt die zuerst geladene. */
function pw_mit_zielen() {
    return version_compare(ANSAGE_FASSUNG, '1.2.0', '>=') && function_exists('ansage_ziele_html')
        && function_exists('ansage_ziele_pruefen') && function_exists('ansage_testknoepfe_html');
}

/** Welle Mehrfach-Ziele (Sprachmodul 1.2.1), X-2 mit flachen Schluesseln (name.N): die Felder der Tabelle heissen im
 *  Formular name[N] (N = 2..6, ansage_ziel_feldnamen()). pw_ziele_x2_name() macht daraus name.N (Beanstandung und
 *  Markierung), pw_ziele_x2_post() aus den gesammelten Eingaben wieder das POST der Tabelle (ziele_post). */
function pw_ziele_x2_name($n) {
    return is_string($n) ? (string) preg_replace('/^(tts_ziel_[a-z]+)\[([2-9])\]\z/', '$1.$2', $n) : $n;
}
function pw_ziele_x2_post(array $werte) {
    $p = array();
    foreach ($werte as $k => $v) {
        if (is_string($v) && preg_match('/^(tts_ziel_[a-z]+)\.([2-9])\z/', (string) $k, $m)) { $p[$m[1]][(int) $m[2]] = $v; }
    }
    return isset($p['tts_ziel_art']) ? $p : null;
}

/** Die Anlaesse: Befundkennung => Konfigurationsschluessel. */
function pw_ansage_anlaesse()
{
    $a = array();
    foreach (array(PW_TROCKEN, PW_UEBERLAST, PW_DAUERLAUF, PW_SCHALTSPIEL, PW_KEIN_ANLAUF, PW_STILL, PW_RUHT) as $b) {
        $a[$b] = 'ansage_' . $b;
    }
    return $a;
}

/* ---------------- Sprachansagen: Regeln aus dem Stamm (1.0.16, Welle S2, Stamm sprachausgabe.php 1.3.2) ----------------
 *
 * Nachtruhe, Sperre und Schalter "Ansagen aus" stehen im Stamm. Ab Werk EIN: ansage_werk_block() in den Vorgaben, also nur fuer einen
 * nie gespeicherten Block; ein gespeicherter bleibt, auch 'aus'. Ein Minutenlauf und ein Dienst sprechen nie selbst: Sie legen den Anlass
 * in <Daten>/ansage_warte.json, ein abgekoppelter Sender (php -r, eigene Sperre) spricht und wartet auf die Lautsprecher.
 */

/** So alt darf ein wartender Anlass werden (nach einem Update oder Hang wird nichts Aufgestautes angesagt). */
if (!defined('PW_ANSAGE_HOECHSTALTER')) { define('PW_ANSAGE_HOECHSTALTER', 600); }

/** Die Regeln: gespeichert und gueltig, sonst aus einer alten Einstellung dieser Linie, sonst die Vorgabe (mit Nachtruhe). */
function pw_ansage_regeln($cfg = null)
{
    if ($cfg === null) { $cfg = pw_config(); }
    $g = '';
    if (isset($cfg['ansage_regeln'])) {
        $r = ansage_regeln_wert($cfg['ansage_regeln'], $g);
        return $r === null ? ansage_regeln_vorgaben() : $r;
    }
    $r = ansage_regeln_vorgaben();
    $p = ansage_regeln_wert($r, $g);
    return $p === null ? ansage_regeln_vorgaben() : $p;
}

/** Die Warteliste unter einer Dateisperre aendern: $fn(Liste) -> array(neue Liste, Ergebnis). */
function pw_ansage_warte($fn)
{
    $d = pw_paths()['datadir'];
    if (!is_dir($d)) { @mkdir($d, 0775, true); }
    $h = meld_auf($d . '/ansage_warte.json');
    if ($h === null) { return null; }
    $alt = json_decode((string) stream_get_contents($h), true);
    list($neu, $erg) = call_user_func($fn, is_array($alt) ? $alt : array());
    meld_fuellen($h, $neu);
    fclose($h);
    return $erg;
}

/**
 * Anlaesse hinlegen und den Sender starten; wartet auf nichts. $l: Eintraege fuer ansage_regel_sprechen() (schluessel, text, dringend,
 * sperre_min, nur_nach). Die Schale schliesst vor dem exec jede Deskriptor-Nummer ueber 2, sonst erbte der Sender die Sperren des Rufers.
 */
function pw_ansage_legen(array $l, $jetzt = null)
{
    if (!$l) { return 'nichts'; }
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    pw_ansage_warte(function ($alt) use ($l, $jetzt) {
        foreach ($l as $e) { $alt[] = $e + array('zeit' => $jetzt); }
        return array(array_slice($alt, -50), null);
    });
    $php = (defined('PHP_BINARY') && PHP_BINARY !== '' && is_executable(PHP_BINARY) && stripos(basename(PHP_BINARY), 'php') === 0 && stripos(basename(PHP_BINARY), 'fpm') === false) ? PHP_BINARY : 'php';
    $befehl = 'for f in /proc/$$/fd/*; do n=${f##*/}; [ "$n" -gt 2 ] 2>/dev/null && eval "exec $n>&-"; done; '
            . 'exec ' . escapeshellarg($php) . ' -r ' . escapeshellarg('chdir(dirname($argv[1])); $_SERVER["SCRIPT_FILENAME"] = $_SERVER["PHP_SELF"] = $argv[1]; require $argv[1]; pw_ansage_senden();') . ' -- ' . escapeshellarg(__FILE__);
    $aus = array();
    $rc = 1;
    @exec('bash -c ' . escapeshellarg($befehl) . ' </dev/null >/dev/null 2>&1 &', $aus, $rc);
    return $rc === 0 ? 'gestartet' : 'kein_start';
}

/** Das Sprechtoken aus Alexa-NG und Chromecast4lox uebernehmen (Stamm 1.3.1). Schreibt NUR bei einer Aenderung, nennt nie das Token. */
function pw_ansage_token_pflegen($cfg = null)
{
    if ($cfg === null) { $cfg = pw_config(); }
    list($neu, $her2, $g) = ansage_token_abgleich(pw_tts($cfg), isset($cfg['ansage_token_herkunft']) ? $cfg['ansage_token_herkunft'] : array(), pw_ansage_k());
    if (!$g) { return false; }
    $cfg = pw_config();
    $cfg['tts'] = $neu;
    $cfg['ansage_token_herkunft'] = $her2;
    if (!pw_config_speichern($cfg)) { return false; }
    pw_log('Ansage: Sprechtoken uebernommen (' . implode(', ', $g) . ').');
    return true;
}

/** Der Block fuer Testansage und Pruefzeile: uebernommene Token aufgeloest. Nur im Speicher. */
function pw_ansage_vor_ort($cfg = null)
{
    if ($cfg === null) { $cfg = pw_config(); }
    return ansage_tafel_einreihen(ansage_token_fuer_lauf(pw_tts($cfg), isset($cfg['ansage_token_herkunft']) ? $cfg['ansage_token_herkunft'] : array(), pw_ansage_k()), pw_ansage_regeln($cfg), pw_ansage_k(), true);     // Stamm 1.4.0: die Tafel, wenn sie bereitsteht
}

/** Der Block fuer die Pruefzeile: nur die eingerichteten Ziele; ist keines eingerichtet, sagt die Zeile "aus" statt eines Kreuzes. */
function pw_ansage_pruefblock($cfg = null)
{
    if ($cfg === null) { $cfg = pw_config(); }
    $t = pw_tts($cfg);
    if ($t['mode'] === 'aus') { return $t; }
    list($b) = ansage_ziele_bereit(pw_ansage_vor_ort($cfg), pw_ansage_k());
    if ($b === null) { $t['mode'] = 'aus'; return $t; }
    return $b;
}

/** Die Lage im Reiter Test: Ziele, Nachtruhe, Schalter. Nur im geoeffneten Reiter (der Schalter fragt den Broker). */
function pw_ansage_lage_html($cfg = null)
{
    if ($cfg === null) { $cfg = pw_config(); }
    $k = pw_ansage_k();
    $o = array();
    foreach (ansage_regel_lage(pw_tts($cfg), pw_ansage_regeln($cfg), $k, true) as $z) {
        $o[] = '<div class="sm-hilfe">' . htmlspecialchars((string) $z[1], ENT_QUOTES, 'UTF-8') . '</div>';
    }
    return implode("\n", $o) . "\n";
}

/** Die Felder der Regeln fuer die Einmalmeldung (X-2). */
function pw_ansage_regel_felder(array $anlaesse = array())
{
    return ansage_regeln_x2_felder($anlaesse);
}

/**
 * Im Vorgang sprechen, wo der Rufer das Ergebnis braucht (Antwort an Loxone, Befehl): Regeln aus dem Stamm mit "dringend, ohne Sperre" - es zaehlt nur der Schalter.
 * Schalter gesetzt: stand -1, Kennung SCHALTER. Nichts bereit oder Original-Audioserver: wie bisher ansage_sprechen(), damit die Antwort sagt, was fehlt.
 */
function pw_ansage_direkt($text, array $e = array(), $tts = null)
{
    $conf = pw_config();
    $k = pw_ansage_k();
    $t = $tts === null ? pw_tts($conf) : $tts;
    $a = ansage_regel_sprechen(array($e + array('schluessel' => 'direkt', 'text' => (string) $text, 'dringend' => true, 'sperre_min' => 0)), $t, pw_ansage_regeln($conf), $k);
    if ($a['r'] !== null) { return $a['r']; }
    if ($a['regel'] === 'SCHALTER') {
        return array('stand' => -1, 'kennung' => 'SCHALTER', 'art' => isset($t['mode']) ? (string) $t['mode'] : '-', 'http' => 0, 'zeile' => '', 'zeichen' => 0);
    }
    return ansage_sprechen((string) $text, $t, $k);
}

/**
 * Der Sender: eigene Sperre, nimmt die Warteliste und spricht nach den Regeln. "aus" und "kein Ziel eingerichtet" hinterlassen keine Zeile;
 * ein gescheitertes Ziel genau eine je Aenderung (ab Werk EIN darf kein Protokoll vollaufen). Text und Token stehen nie im Protokoll.
 */
function pw_ansage_senden($jetzt = null, $noch = 20)
{
    $d = pw_paths()['datadir'];
    if (!is_dir($d)) { @mkdir($d, 0775, true); }
    $fh = @fopen(meld_ort($d . '/ansage_senden.lock'), 'c');
    if ($fh === false || !flock($fh, LOCK_EX | LOCK_NB)) { return 'laeuft'; }
    $erg = 'nichts';
    $l = pw_ansage_warte(function ($alt) { return array(array(), $alt); });
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    $frisch = array();
    foreach (is_array($l) ? $l : array() as $e) {
        if (is_array($e) && isset($e['zeit']) && $jetzt - (int) $e['zeit'] <= PW_ANSAGE_HOECHSTALTER) { $frisch[] = $e; }
    }
    $frisch = meld_ueberholt($frisch);
    if ($frisch) {
        $conf = pw_config();
        pw_ansage_token_pflegen($conf);
        $conf = pw_config();
        pw_meld_senden($frisch, $conf);     // 1.0.29: dieselben Anlaesse an SignalBot (eigene Haken)
        $frisch = pw_meld_nur_ansage($frisch, $conf);     // die Ansage nur mit ihrem eigenen Haken
        $a = ansage_regel_sprechen($frisch, pw_tts($conf), pw_ansage_regeln($conf), pw_ansage_k());
        $erg = $a['regel'] !== '' ? $a['regel'] : 'gesprochen';
        if ($a['r'] !== null) {
            $merk = $d . '/ansage_lage.txt';
            $lage = $a['r']['stand'] === 1 ? 'gesprochen' : ansage_kurz($a['r']);
            if ($a['r']['stand'] === 1 || (string) @file_get_contents($merk) !== $lage) { pw_log('Ansage: ' . ansage_regel_kurz($a)); }
            @file_put_contents($merk, $lage);
        } elseif (!in_array($a['regel'], array('AUS', 'KEIN_ZIEL', 'KEIN_TEXT'), true)) {     // KEIN_TEXT: alles war nur fuer SignalBot
            pw_log('Ansage entfaellt: ' . ansage_regel_kurz($a));
        }
    }
    flock($fh, LOCK_UN);
    fclose($fh);
    // was waehrend des Sendens dazukam, traf auf die Sperre
    if ($noch > 0 && pw_ansage_warte(function ($alt) { return array($alt, count($alt)); })) { pw_ansage_senden($jetzt, $noch - 1); }
    return $erg;
}

/** Der Block tts, vervollstaendigt (ein nie gespeicherter kommt aus den Vorgaben: ab Werk EIN). */
function pw_tts($cfg = null)
{
    $cfg = $cfg === null ? pw_config() : $cfg;
    list($t) = ansage_unbekannte_verwerfen(isset($cfg['tts']) && is_array($cfg['tts']) ? $cfg['tts'] : array());
    return ansage_block_oder_aus($t, pw_ansage_modi());
}

/** Ist eine Ausgabeart gewaehlt? */
function pw_ansage_an($cfg = null)
{
    $t = pw_tts($cfg);
    return is_string($t['mode']) && $t['mode'] !== 'aus' && in_array($t['mode'], pw_ansage_modi(), true);
}

/** Der Kontext des Moduls: Webport, Kopfzeile, Datenordner, Texte. */
function pw_ansage_k()
{
    $p = pw_paths();
    return array(
        'port'   => ansage_webport($p['general']),
        'kopf'   => array('User-Agent: LoxBerry Pumpenwaechter'),
        'ordner' => @is_dir($p['datadir']) ? $p['datadir'] : '',
        't'      => function ($s) { return pw_t($s); },
        /* K_TTS_EINTRAG: den Satz bringt das Modul seit 1.1.2 selbst mit; die Umlenkung auf
         * DURCHSAGE.SICH_EINTRAG ist seit 1.0.9 gestrichen (X-10). */
        'werk'   => ansage_werk_modus(),
    );
}

/** Der Satz der Ansage - aus der Sprachdatei, ohne Auszeichnung. */
function pw_ansage_text($art, $pumpe)
{
    $sp = pw_signal_sprache();
    $schl = pw_befund_schluessel();
    $artname = pw_t_in($schl[pw_befund_zahl((string) $art)], $sp);
    return trim(html_entity_decode(strip_tags(sprintf(pw_t_in('DURCHSAGE.TEXT', $sp), $artname, $pumpe)),
                                   ENT_QUOTES, 'UTF-8'));
}

function pw_ansage_datei() { return pw_paths()['datadir'] . '/ansage.json'; }

/** Ist dieser offene Alarm schon angesagt oder an SignalBot gemeldet (pw_ansage_takt())? */
function pw_ansage_gemeldet($id, array $a)
{
    $s = json_decode(meld_merker_lesen(pw_ansage_datei()), true);
    return isset($s['pumpen'][$id]) && (int) $s['pumpen'][$id] >= $a['nr'] && empty($s['aus'][$id][$a['art']]);
}

/**
 * Aus dem Minutentakt. Rueckgabe array(versucht, gescheitert). Der Merker ansage.json haelt je Pumpe
 * die Nummer des zuletzt behandelten Alarms und die offenen Alarme, fuer deren Art kein Weg eingeschaltet ist ('aus') -
 * nie Text oder Token.
 */
function pw_ansage_takt($voll, $jetzt = null)
{
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    $datei = pw_ansage_datei();
    if (!pw_ansage_an($voll) && !pw_meld_aktiv($voll)) {     // 1.0.29: auch fuer die Meldung an SignalBot
        /* Aus: nichts sagen, nichts merken - sonst kaemen beim Einschalten alte Alarme. */
        meld_merker_schreiben($datei, '');
        return array(0, 0);
    }
    $fh = pw_sperrdatei(pw_paths()['datadir'] . '/ansage.lock');
    if (!$fh) { return array(0, 0); }
    if (!@flock($fh, LOCK_EX | LOCK_NB)) { @fclose($fh); return array(0, 0); }
    $n = 0;
    $fehl = 0;
    try {
        $s = json_decode(meld_merker_lesen($datei), true);
        $alt = (isset($s['pumpen']) && is_array($s['pumpen'])) ? $s['pumpen'] : array();
        pw_ansage_token_pflegen($voll);       // 1.0.16: schreibt nur bei einer Aenderung
        $legen = array();
        $anl = pw_ansage_anlaesse();
        $pumpen = array();
        $aus = array();
        $ab = array();
        foreach (pw_pumpe_ids($voll) as $id) {
            $p = pw_pumpe($voll, $id);
            $ae = pw_alarm_lesen($id);
            $akt = $ae['aktuell'];
            $gemerkt = isset($alt[$id]) ? (int) $alt[$id] : 0;
            $pumpen[$id] = $gemerkt;
            /* 1.0.27 (Entscheidung des Hausherrn 21.11.2026, "Ja, jeden Alarm ansagen"): angesagt wird der EINTRITT eines
             * Alarms - jede Nummer in alarm.json, die groesser ist als die zuletzt behandelte, genau einmal, auch wenn der
             * Alarm beim Minutentakt schon wieder vorbei ist. Bis 1.0.26 nur ein beim Takt noch OFFENER Alarm: eine
             * Ueberlast von 17 s zwischen zwei Takten blieb stumm. alarm.json haelt je Pumpe zwei Alarme (aktuell, vorher);
             * mehr als zwei zwischen zwei Takten kann dieser Weg nicht sehen. Ohne Merker (gerade eingeschaltet) wie
             * bisher: nur ein offener Alarm, sonst kaemen beim Einschalten alte. Ist die hoechste vergebene Nummer kleiner
             * als die gemerkte, begann alarm.json neu (Pumpe entfernt und wieder angelegt) - dann zaehlt nur der aktuelle. */
            $neu_alarme = array();
            if ($akt !== null) {
                if (!isset($alt[$id]) || $ae['nr'] < $gemerkt) {
                    foreach (array($akt, $ae['unterbrochen']) as $x) {
                        if ($x !== null && $x['ende'] <= 0 && !pw_signal_gemeldet($id, $x['nr'])) { $neu_alarme[] = $x; }
                    }
                } else {
                    foreach (array($ae['vorher'], $akt) as $x) {
                        if ($x !== null && $x['nr'] > $gemerkt) { $neu_alarme[] = $x; }
                    }
                }
                $pumpen[$id] = max($akt['nr'], $ae['nr']);
            }
            $lage = array();     // Art => 2 neu, 1 dauert an, 0 kein Alarm
            $direkt = array();
            $seit = array();
            foreach ($neu_alarme as $x) { $lage[$x['art']] = 2; }
            foreach (array($akt, $ae['unterbrochen']) as $x) {
                if ($x === null || $x['ende'] > 0) { continue; }
                $lage += array($x['art'] => 1);
                $direkt[$x['art']] = pw_signal_gemeldet($id, $x['nr']);
                $seit += array($x['art'] => isset($s['ab'][$id][$x['art']]) ? min($x['beginn'], $s['ab'][$id][$x['art']]) : $x['beginn']);     // Uhr zurueckgestellt
            }
            foreach (array_intersect_key($lage, $anl) + array_fill_keys(array_keys($anl), 0) as $art => $stand) {
                $schl = 'alarm|' . $id . '|' . $art;
                if (!pw_meld_will($art, $voll)) {
                    if ($stand === 1 && empty($s['aus'][$id][$art]) && pw_ansage_anlass_sprache($art, $voll)
                        && ansage_gesprochen($schl, $seit[$art], pw_tts($voll), pw_ansage_k())) {     // schon angesagt, gerade hoert niemand
                        if (isset($s['ab'][$id][$art])) { $ab[$id][$art] = $s['ab'][$id][$art]; }
                        continue;
                    }
                    if ($stand > 0 && empty($direkt[$art])) { $aus[$id][$art] = 1; }
                    $stand = 0;
                } elseif ($stand === 1 && !empty($s['aus'][$id][$art])) {
                    $stand = 2;
                }
                if ($stand === 2) { $ab[$id][$art] = $jetzt; } elseif (isset($lage[$art], $s['ab'][$id][$art])) { $ab[$id][$art] = $s['ab'][$id][$art]; }
                $weg = pw_meld_nachholen($schl, $stand, $jetzt);
                if ($stand !== 2 && $weg === '') { continue; }
                /* 1.0.16: Sperre und Nachtruhe stehen im Stamm. Trockenlauf und Ueberlast schaden der Pumpe, sie sprechen auch nachts. */
                $legen[] = array('schluessel' => $schl, 'anlass' => $art,     // 1.0.29: Anlass fuer Haken und Meldung
                                 'text' => pw_ansage_text($art, pw_pumpe_name($p)),
                                 'dringend' => in_array($art, array(PW_TROCKEN, PW_UEBERLAST), true)) + ($weg !== '' ? array('weg' => $weg) : array());
                $n++;
            }
        }
        pw_ansage_legen($legen, $jetzt);
        if (meld_merker_schreiben($datei, json_encode(array('pumpen' => $pumpen) + ($aus ? array('aus' => $aus) : array()) + ($ab ? array('ab' => $ab) : array())), 0600) === '') {
            pw_log('WARNUNG: Der Merker fuer die Ansage liess sich nicht schreiben (' . $datei . ').');
        }
    } finally {
        @flock($fh, LOCK_UN);
        @fclose($fh);
    }
    return array($n, $fehl);
}

/** Die Zeile im Reiter Test: 1 Haken, 0 Kreuz, 2 Strich (aus). */
function pw_pruefe_ansage($cfg)
{
    $k = pw_ansage_k();
    $k['e'] = function ($s) { return (string) $s; };      // die Tabelle maskiert selbst
    list($st, $text) = ansage_pruefzeile(pw_ansage_pruefblock($cfg), true, $k);
    return array($st === 1 ? 1 : ($st === -2 ? 2 : 0), $text);
}

/* ==================================================================
 * c1 (Verbesserungsbau 30.09.2026): Alarm zusaetzlich ueber SignalBot
 * ==================================================================
 *
 * Ab Werk AUS (vb_RAHMEN, D-Punkte). Der Weg ist der vorhandene HTTP-Endpunkt
 * von SignalBot, gelesen in LoxBerry-Plugin-SignalBot-0.9.25,
 * webfrontend/html/index.php:
 *
 *   /plugins/<ordner>/index.php?token=..&aktion=senden&text=..[&an=+49..][&dringend=1]
 *        -> 200 "SIGNAL;OK=1;AKTION=senden;..."; Fehler 4xx/5xx "SIGNAL;OK=0;GRUND=.."
 *   /plugins/<ordner>/index.php?selftest=1&token=..  -> "SELFTEST;OK=1;TOKEN=OK"
 *
 * Vorbild Intercom 2.2.15 (Klingel-1): nie ueber die Dateien von SignalBot;
 * das Token traegt der Anwender aus dessen Oberflaeche ein. Gerufen wird ueber
 * 127.0.0.1 und den Port des LoxBerry-Webservers, ohne einer Umleitung zu
 * folgen (das Token steht in der Adresse). Gruppen kennt der Endpunkt von
 * SignalBot nicht: Empfaenger ist EINE dort freigegebene Rufnummer oder -
 * leer - alle freigegebenen.
 *
 * Gesendet wird NUR aus dem Minutentakt, nach dem MQTT-Weg aller Pumpen: der
 * Endpunkt fuer Loxone und der Zuhoerer warten nie auf SignalBot. Fehlt
 * SignalBot oder schweigt er, laufen Loxone-Weg und Rueckgabewert des Takts
 * wie ohne die Einstellung; es bleiben eine Protokollzeile und die Zeile im
 * Reiter Test.
 *
 * Je Pumpe eine Nachricht beim Beginn und eine beim Ende eines Alarms.
 * Hoechstens EIN Beginn je Pumpe und Alarmart je 30 min. Ein gebremster
 * Beginn wird nachgeholt, wenn der Alarm nach Ablauf der 30 min noch
 * ansteht, und entfaellt samt Ende, wenn er vorher endet - so bleibt nie ein
 * laufender Alarm ungemeldet, nachdem ein "beendet" hinausging. Ein Ende geht
 * nur zu einem gemeldeten Beginn. Wiederholt wird nicht: jeder Versuch
 * zaehlt; antwortet SignalBot gar nicht, wartet der Rest bis zum naechsten
 * Takt (hoechstens eine Zeitgrenze je Takt).
 */
if (!defined('PW_SIGNAL_BREMSE_S')) { define('PW_SIGNAL_BREMSE_S', 1800); }

function pw_signal_datei() { return pw_paths()['datadir'] . '/signal.json'; }

/** Ein Plugin-Ordner: Kleinbuchstaben, Ziffern, _ und -. */
function pw_nachbar_ordner_gueltig($o)
{
    return is_string($o) && preg_match('/^[a-z0-9][a-z0-9_\-]{0,39}$/D', $o) === 1;
}

/** Der Ordner von SignalBot - leer oder unzulaessig heisst die Vorgabe. */
function pw_signal_ordner($cfg)
{
    $o = isset($cfg['signal_ordner']) && is_string($cfg['signal_ordner']) ? trim($cfg['signal_ordner']) : '';
    return pw_nachbar_ordner_gueltig($o) ? $o : 'signalbot';
}

/** Der Port des LoxBerry-Webservers - GELESEN, nicht angenommen. */
function pw_webport()
{
    $d = pw_json_lesen(pw_paths()['general']);
    return (isset($d['Webserver']['Port']) && (int) $d['Webserver']['Port'] > 0)
         ? (int) $d['Webserver']['Port'] : 80;
}

/**
 * Den Endpunkt einer anderen Linie rufen. Rueckgabe array(code, rumpf, fehler);
 * code 0 = keine Antwort. Die Adresse (mit Token) geht nirgends hin - nicht
 * ins Protokoll, nicht in die Fehlermeldung. Bauform ic_nachbar_rufen()
 * (Intercom 2.2.15); ohne $http_response_header (PHP 8.5).
 */
function pw_nachbar_rufen($ordner, array $parameter, $zeitgrenze = 5)
{
    if (!pw_nachbar_ordner_gueltig($ordner)) { return array(0, '', 'Ordner unzulaessig'); }
    $port = pw_webport();
    $url = 'http://127.0.0.1' . ($port === 80 ? '' : ':' . $port) . '/plugins/' . $ordner
         . '/index.php?' . http_build_query($parameter, '', '&', PHP_QUERY_RFC3986);
    $antwort = false;
    $code = 0;
    $fehler = '';
    set_error_handler(function () { return true; });
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $zeitgrenze,
            CURLOPT_CONNECTTIMEOUT => min(2, $zeitgrenze),
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_USERAGENT => 'LoxBerry Pumpenwaechter',
        ));
        $antwort = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $fehler = (string) curl_error($ch);
        if (PHP_VERSION_ID < 80000) { curl_close($ch); }
    } else {
        $ctx = stream_context_create(array('http' => array(
            'method' => 'GET', 'timeout' => $zeitgrenze, 'ignore_errors' => true,
            'follow_location' => 0, 'max_redirects' => 1, 'user_agent' => 'LoxBerry Pumpenwaechter')));
        $t0 = microtime(true);
        $f = fopen($url, 'r', false, $ctx);
        if ($f === false) {
            $fehler = (microtime(true) - $t0 >= $zeitgrenze - 0.5)
                    ? 'Zeitgrenze ' . $zeitgrenze . ' s' : 'keine Verbindung';
        } else {
            $meta = stream_get_meta_data($f);
            foreach (isset($meta['wrapper_data']) ? (array) $meta['wrapper_data'] : array() as $z) {
                if (is_string($z) && preg_match('#^HTTP/\S+\s+([0-9]{3})#', $z, $m)) { $code = (int) $m[1]; }
            }
            $antwort = (string) stream_get_contents($f, 2000);
            if (!empty($meta['timed_out']) || ($code === 0 && $antwort === '')) { $fehler = 'Zeitgrenze'; }
            fclose($f);
        }
    }
    restore_error_handler();
    $fehler = preg_replace('#[a-z][a-z0-9+.\-]*://\S+#i', '<Adresse>', (string) $fehler);
    return array($code, is_string($antwort) ? substr($antwort, 0, 2000) : '',
                 substr(str_replace(array("\t", "\n", "\r"), ' ', $fehler), 0, 160));
}

/** Das Ergebnis eines Aufrufs in einer Zeile - ohne Adresse, ohne Token. */
function pw_signal_grund($code, $rumpf, $fehler)
{
    if ((int) $code === 0) {
        return pw_t('PRUEF.T_KEINE_ANTWORT') . ((string) $fehler !== '' ? ' (' . substr((string) $fehler, 0, 120) . ')' : '');
    }
    $g = preg_match('/(?:GRUND|ERR)=([A-Z_]{1,40})/', (string) $rumpf, $m) ? $m[1] : '';
    return 'HTTP ' . (int) $code . ($g !== '' ? ' ' . $g : '')
         . ((int) $code === 404 ? ' - ' . pw_t('PRUEF.SIGNAL_404') : '')
         . ($g === 'ENDPUNKT_AUS' ? ' - ' . pw_t('PRUEF.SIGNAL_ENDPUNKT_HINWEIS') : '');
}

/**
 * Die Sprache der Nachricht. In der Oberflaeche die des LoxBerry
 * (LBSystem); im Minutentakt ist LBSystem nicht geladen - dort steht sie in
 * config/system/general.json (Base.Lang). Sonst Deutsch.
 */
function pw_signal_sprache()
{
    if (class_exists('LBSystem', false) && method_exists('LBSystem', 'lblanguage')) { return pw_sprache(); }
    $g = pw_json_lesen(pw_paths()['general']);
    $s = isset($g['Base']['Lang']) && is_string($g['Base']['Lang']) ? strtolower(substr($g['Base']['Lang'], 0, 2)) : 'de';
    return $s === 'en' ? 'en' : 'de';
}

/** Wie pw_t(), aber in einer GENANNTEN Sprache (fuer den Minutentakt). */
function pw_t_in($schluessel, $sprache)
{
    static $cache = array();
    if (!isset($cache[$sprache])) {
        $t = array();
        $dir = pw_langdir();
        if ($dir !== '') {
            $de = @parse_ini_file($dir . '/language_de.ini', true, INI_SCANNER_RAW) ?: array();
            $en = @parse_ini_file($dir . '/language_en.ini', true, INI_SCANNER_RAW) ?: array();
            $t = ($sprache === 'en') ? array_replace_recursive($de, $en) : array_replace_recursive($en, $de);
        }
        $cache[$sprache] = $t;
    }
    list($a, $s) = array_pad(explode('.', $schluessel, 2), 2, '');
    return isset($cache[$sprache][$a][$s]) ? $cache[$sprache][$a][$s] : $schluessel;
}

/** Der Text der Nachricht - aus der Sprachdatei, ohne Auszeichnung. */
function pw_signal_text($was, $pumpe, $art, $beginn, $ende)
{
    $sp = pw_signal_sprache();
    $schl = pw_befund_schluessel();
    $artname = pw_t_in($schl[pw_befund_zahl((string) $art)], $sp);
    $t = ($was === 'ende')
       ? sprintf(pw_t_in('SIGNAL.ENDE', $sp), $artname, $pumpe, date('d.m.Y H:i', (int) $beginn), date('d.m.Y H:i', (int) $ende))
       : sprintf(pw_t_in('SIGNAL.BEGINN', $sp), $artname, $pumpe, date('d.m.Y H:i', (int) $beginn));
    return trim(html_entity_decode(strip_tags($t), ENT_QUOTES, 'UTF-8'));
}

/** Eine Meldung abgeben. Rueckgabe array(ok, code, rumpf, fehler). */
function pw_signal_senden($voll, $was, $pumpe, $art, $beginn, $ende)
{
    $par = array('token' => (string) $voll['signal_token'], 'aktion' => 'senden',
                 'text' => pw_signal_text($was, $pumpe, $art, $beginn, $ende));
    $an = isset($voll['signal_an']) && is_string($voll['signal_an']) ? trim($voll['signal_an']) : '';
    if ($an !== '') { $par['an'] = $an; }
    if ($was === 'beginn' && !empty($voll['signal_dringend'])) { $par['dringend'] = '1'; }
    list($c, $r, $f) = pw_nachbar_rufen(pw_signal_ordner($voll), $par, 5);
    $ok = ($c === 200 && strpos(ltrim($r), 'SIGNAL;OK=1') === 0);
    return array($ok, $c, $r, $f);
}

/** Ist dieser Alarm schon ueber den HTTP-Weg an SignalBot gemeldet? */
function pw_signal_gemeldet($id, $nr)
{
    $s = json_decode(meld_merker_lesen(pw_signal_datei()), true);
    $g = isset($s['pumpen'][$id]) && is_array($s['pumpen'][$id]) ? $s['pumpen'][$id] : array();
    return (isset($g['nr']) && (int) $g['nr'] === $nr) || (isset($g['offen']['nr']) && (int) $g['offen']['nr'] === $nr);
}

/**
 * Aus dem Minutentakt, NACH dem MQTT-Weg aller Pumpen. Rueckgabe
 * array(versucht, gescheitert). Der Merker signal.json haelt je Pumpe den
 * zuletzt gemeldeten Alarm (nr, art, beginn, ende gemeldet), die Bremse je
 * Pumpe und Art und das Ergebnis der letzten Meldung fuer den Reiter Test -
 * nie das Token.
 */
function pw_signal_takt($voll, $jetzt = null)
{
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    $datei = pw_signal_datei();
    if (empty($voll['signal_ein']) || trim((string) (isset($voll['signal_token']) ? $voll['signal_token'] : '')) === '') {
        /* Aus (oder ohne Token, das sagt der Reiter Test): nichts senden, nichts
         * merken. Ein Merker aus einer frueheren Einschaltung faellt weg - sonst
         * meldete das Wiedereinschalten Alarme aus der Zeit, in der es aus war. */
        meld_merker_schreiben($datei, '');
        return array(0, 0);
    }
    $fh = pw_sperrdatei(pw_paths()['datadir'] . '/signal.lock');
    if (!$fh) { return array(0, 0); }
    if (!@flock($fh, LOCK_EX | LOCK_NB)) { @fclose($fh); return array(0, 0); }
    $n = 0;
    $fehl = 0;
    try {
        $s = json_decode(meld_merker_lesen($datei), true);
        $alt = (isset($s['pumpen']) && is_array($s['pumpen'])) ? $s['pumpen'] : array();
        $bremse = (isset($s['bremse']) && is_array($s['bremse'])) ? $s['bremse'] : array();
        $ergebnis = (isset($s['ergebnis']) && is_array($s['ergebnis'])) ? $s['ergebnis'] : null;
        $tot = false;
        $pumpen = array();
        $melden = function ($was, $p, $id, $art, $beginn, $ende) use ($voll, $jetzt, &$n, &$fehl, &$tot, &$ergebnis) {
            list($ok, $c, $r, $f) = pw_signal_senden($voll, $was, pw_pumpe_name($p), $art, $beginn, $ende);
            $n++;
            $kennung = preg_match('/(?:GRUND|ERR)=([A-Z_]{1,40})/', (string) $r, $m) ? $m[1] : '';
            $ergebnis = array('zeit' => $jetzt, 'ok' => $ok ? 1 : 0, 'code' => (int) $c, 'kennung' => $kennung,
                              'fehler' => (string) $f, 'was' => $was, 'art' => (string) $art, 'pumpe' => (string) $id);
            if ($ok) {
                pw_log('SignalBot: Meldung abgegeben (' . ($was === 'ende' ? 'Ende' : 'Beginn') . ' ' . $art . ', ' . $id . ').');
            } else {
                $fehl++;
                if ((int) $c === 0) { $tot = true; }
                pw_log('SignalBot: die Meldung (' . ($was === 'ende' ? 'Ende' : 'Beginn') . ' ' . $art . ', ' . $id
                       . ') kam nicht an: ' . pw_signal_grund($c, $r, $f)
                       . '. Der Weg nach Loxone ist davon nicht betroffen; sie wird nicht wiederholt.');
            }
        };
        foreach (pw_pumpe_ids($voll) as $id) {
            $p = pw_pumpe($voll, $id);
            $e = pw_alarm_lesen($id);
            $akt = $e['aktuell'];
            $erstmals = !isset($alt[$id]) || !is_array($alt[$id]);
            $g = $erstmals ? array('nr' => 0, 'art' => '', 'beginn' => 0, 'ende' => 1, 'gebremst' => 0) : $alt[$id];
            foreach (array('nr', 'beginn', 'ende', 'gebremst') as $k) { $g[$k] = isset($g[$k]) ? (int) $g[$k] : 0; }
            $g['art'] = isset($g['art']) && is_string($g['art']) ? $g['art'] : '';
            /* Ein gemeldeter Alarm, den "keine Meldung" unterbrochen hat. */
            $unt = isset($g['offen']['nr'], $g['offen']['art'], $g['offen']['beginn']) ? $g['offen'] : null;
            unset($g['offen']);
            $suche = function ($nr) use ($e) {
                foreach (array($e['aktuell'], $e['vorher'], $e['unterbrochen']) as $x) {
                    if ($x !== null && $x['nr'] === (int) $nr) { return $x; }
                }
                return null;
            };
            /* 1. Das Ende eines gemeldeten Alarms. */
            if (!$tot && $g['nr'] > 0 && $g['ende'] === 0) {
                $ep = $suche($g['nr']);
                if ($ep === null || $ep['ende'] > 0) {
                    $melden('ende', $p, $id, $g['art'], $g['beginn'], $ep !== null ? $ep['ende'] : $jetzt);
                    $g['ende'] = 1;
                }
            }
            if (!$tot && $unt !== null && $g['ende'] === 1) {
                $ep = $suche($unt['nr']);
                $vorbei = $ep === null || $ep['ende'] > 0;
                if ($vorbei) {
                    $melden('ende', $p, $id, $unt['art'], $unt['beginn'], $ep !== null ? $ep['ende'] : $jetzt);
                }
                if ($akt !== null && $akt['nr'] === (int) $unt['nr']) {
                    $g = array('nr' => $akt['nr'], 'art' => $akt['art'], 'beginn' => $akt['beginn'], 'ende' => $vorbei ? 1 : 0, 'gebremst' => 0);
                    $unt = null;
                } elseif ($vorbei) {
                    $unt = null;
                }
            }
            /* 1b. 1.0.27 (Entscheidung des Hausherrn 21.11.2026 "Ja, jeden Alarm ansagen", auf SignalBot erstreckt): ein
             * Alarm, der zwischen zwei Takten begann und schon vom naechsten abgeloest wurde (alarm.json 'vorher', Nummer
             * groesser als die gemeldete), wird ebenfalls gemeldet - Beginn und Ende, mit derselben Bremse je Art. Bis
             * 1.0.26 sah dieser Weg nur 'aktuell', und der erste von zwei Alarmen zwischen zwei Takten blieb ungemeldet.
             * Ohne Merker (gerade eingeschaltet) und bei neu begonnener alarm.json (kleinere Nummer) wie bisher: nur der
             * aktuelle. Mehr als zwei Alarme zwischen zwei Takten sieht der Weg nicht (alarm.json haelt zwei). */
            $vor = $e['vorher'];
            /* Ein frueherer Ausfall des Zaehlers waehrend desselben Alarms ist schon abgehandelt. */
            if ($vor !== null && $akt !== null && $akt['art'] === PW_STILL
                && $e['unterbrochen'] !== null && $vor['nr'] > $e['unterbrochen']['nr']) {
                $vor = null;
            }
            if (!$erstmals && $vor !== null && $vor['nr'] > $g['nr'] && ($akt === null || $vor['nr'] < $akt['nr'])) {
                $schl = $id . '|' . $vor['art'];
                $zuletzt = isset($bremse[$schl]) ? (int) $bremse[$schl] : 0;
                $frei = ($zuletzt <= 0 || ($jetzt - $zuletzt) >= PW_SIGNAL_BREMSE_S || ($jetzt - $zuletzt) < -300);
                if (!$frei) {
                    pw_log('SignalBot: Alarm ' . $vor['art'] . ' (' . $id . ') innerhalb von 30 min nach der letzten '
                           . 'Meldung dieser Art - nicht gemeldet, und er ist inzwischen vorbei.');
                    $g = array('nr' => $vor['nr'], 'art' => $vor['art'], 'beginn' => $vor['beginn'], 'ende' => 1, 'gebremst' => 0);
                } elseif (!$tot) {
                    $bremse[$schl] = $jetzt;
                    $melden('beginn', $p, $id, $vor['art'], $vor['beginn'], 0);
                    $g = array('nr' => $vor['nr'], 'art' => $vor['art'], 'beginn' => $vor['beginn'], 'ende' => 0, 'gebremst' => 0);
                    if (!$tot) {
                        $melden('ende', $p, $id, $vor['art'], $vor['beginn'], $vor['ende'] > 0 ? $vor['ende'] : $jetzt);
                        $g['ende'] = 1;
                    }
                }
            }
            /* 2. Der Beginn eines Alarms, der noch nicht gemeldet ist. */
            if ($akt !== null && $akt['nr'] !== $g['nr'] && ($unt === null || $akt['nr'] !== (int) $unt['nr'])) {
                if ($erstmals && ($akt['ende'] > 0 || pw_ansage_gemeldet($id, $akt))) {
                    /* Beim Einschalten schon vorbei oder schon gemeldet: nur uebernehmen. */
                    $g = array('nr' => $akt['nr'], 'art' => $akt['art'], 'beginn' => $akt['beginn'], 'ende' => 1, 'gebremst' => 0);
                } else {
                    $schl = $id . '|' . $akt['art'];
                    $zuletzt = isset($bremse[$schl]) ? (int) $bremse[$schl] : 0;
                    $frei = ($zuletzt <= 0 || ($jetzt - $zuletzt) >= PW_SIGNAL_BREMSE_S || ($jetzt - $zuletzt) < -300);
                    if (!$frei) {
                        if ($akt['ende'] > 0) {
                            pw_log('SignalBot: Alarm ' . $akt['art'] . ' (' . $id . ') innerhalb von 30 min nach der letzten '
                                   . 'Meldung dieser Art - nicht gemeldet, und er ist inzwischen vorbei.');
                            $g = array('nr' => $akt['nr'], 'art' => $akt['art'], 'beginn' => $akt['beginn'], 'ende' => 1, 'gebremst' => 0);
                        } elseif ($g['gebremst'] !== $akt['nr']) {
                            pw_log('SignalBot: Alarm ' . $akt['art'] . ' (' . $id . ') innerhalb von 30 min nach der letzten '
                                   . 'Meldung dieser Art - die Meldung folgt, wenn er dann noch ansteht.');
                            $g['gebremst'] = $akt['nr'];
                        }
                    } elseif (!$tot) {
                        $bremse[$schl] = $jetzt;
                        $melden('beginn', $p, $id, $akt['art'], $akt['beginn'], 0);
                        if ($g['nr'] > 0 && $g['ende'] === 0) {
                            $unt = array('nr' => $g['nr'], 'art' => $g['art'], 'beginn' => $g['beginn']);
                        }
                        $g = array('nr' => $akt['nr'], 'art' => $akt['art'], 'beginn' => $akt['beginn'], 'ende' => 0, 'gebremst' => 0);
                        if ($akt['ende'] > 0 && !$tot) {
                            /* Zwischen zwei Takten begonnen und geendet. */
                            $melden('ende', $p, $id, $akt['art'], $akt['beginn'], $akt['ende']);
                            $g['ende'] = 1;
                        }
                    }
                }
            }
            if ($unt !== null) { $g['offen'] = $unt; }
            $pumpen[$id] = $g;
        }
        foreach ($bremse as $k => $t) {
            if (!is_string($k) || ($jetzt - (int) $t) > 86400 || ($jetzt - (int) $t) < -86400) { unset($bremse[$k]); }
        }
        $aus = array('pumpen' => $pumpen, 'bremse' => $bremse);
        if ($ergebnis !== null) { $aus['ergebnis'] = $ergebnis; }
        if (meld_merker_schreiben($datei, json_encode($aus), 0600) === '') {
            pw_log('WARNUNG: Der Merker fuer SignalBot liess sich nicht schreiben (' . $datei . ').');
        }
    } finally {
        @flock($fh, LOCK_UN);
        @fclose($fh);
    }
    return array($n, $fehl);
}

/**
 * Die Zeile im Reiter Test. Rueckgabe wie die anderen Zeilen:
 * 1 Haken, 0 Kreuz, 2 Strich (aus). Mit dem Selbsttest von SignalBot
 * (?selftest=1 loest dort nichts aus, Zeitgrenze 3 s) und dem Ergebnis der
 * letzten Meldung.
 */
function pw_pruefe_signal($cfg)
{
    if (empty($cfg['signal_ein'])) { return array(2, pw_t('PRUEF.SIGNAL_AUS')); }
    $ordner = pw_signal_ordner($cfg);
    $tok = isset($cfg['signal_token']) ? trim((string) $cfg['signal_token']) : '';
    if ($tok === '') { return array(0, pw_t('PRUEF.SIGNAL_OHNE_TOKEN')); }
    list($c, $r, $f) = pw_nachbar_rufen($ordner, array('token' => $tok, 'selftest' => '1'), 3);
    if (!($c === 200 && strpos(ltrim($r), 'SELFTEST;OK=1') === 0)) {
        return array(0, sprintf(pw_t('PRUEF.SIGNAL_NICHT'), $ordner, pw_signal_grund($c, $r, $f)));
    }
    /* 1.0.23 (Nachtpruefung 12.11.2026): ?selftest=1 bleibt bei SignalBot ab 0.9.30 auch dann offen, wenn dort
     * "HTTP-Endpunkt fuer Loxone annehmen" aus ist (ab Werk aus, nach einem Update an) - dann weist SignalBot
     * jedes "senden" mit HTTP 403 GRUND=ENDPUNKT_AUS ab, und bis 1.0.22 stand hier trotzdem ein Haken (gemessen
     * gegen den Endpunkt von SignalBot 0.9.38). Gefragt wird deshalb zusaetzlich die Statuszeile (aktion=status,
     * abfragend, loest dort nichts aus); sie unterliegt demselben Schalter wie "senden". Nur die Abweisung
     * ENDPUNKT_AUS wird hier beurteilt - eine aeltere Fassung ohne den Schalter antwortet wie bisher. */
    list($c2, $r2, ) = pw_nachbar_rufen($ordner, array('token' => $tok, 'aktion' => 'status'), 3);
    if ($c2 === 403 && strpos((string) $r2, 'GRUND=ENDPUNKT_AUS') !== false) {
        return array(0, sprintf(pw_t('PRUEF.SIGNAL_ENDPUNKT_AUS'), $ordner));
    }
    $s = json_decode(meld_merker_lesen(pw_signal_datei()), true);
    $e = (isset($s['ergebnis']) && is_array($s['ergebnis'])) ? $s['ergebnis'] : null;
    if ($e !== null && empty($e['ok'])) {
        return array(0, sprintf(pw_t('PRUEF.SIGNAL_GESCHEITERT'), $ordner,
            pw_signal_grund(isset($e['code']) ? (int) $e['code'] : 0,
                            isset($e['kennung']) && is_string($e['kennung']) && $e['kennung'] !== '' ? 'GRUND=' . $e['kennung'] : '',
                            isset($e['fehler']) ? (string) $e['fehler'] : ''),
            date('d.m.Y H:i', isset($e['zeit']) ? (int) $e['zeit'] : 0)));
    }
    if ($e !== null) {
        return array(1, sprintf(pw_t('PRUEF.SIGNAL_ZULETZT'), $ordner, date('d.m.Y H:i', isset($e['zeit']) ? (int) $e['zeit'] : 0)));
    }
    return array(1, sprintf(pw_t('PRUEF.SIGNAL_ERREICHT'), $ordner));
}

/* ==================================================================
 * Gruppe 5 / MQTT (1.0.14): Namenstabelle, Befehle und Befehlsbruecke
 *
 * Grundlage: Musterprojekt/entwurf_gruppe5_pw.txt (E1-E17 nach Empfehlung bzw. nach
 * ENTSCHEIDUNGEN_GRUPPE5_MQTT.md), Bauvorschrift wz_bild/GRUPPE5_BAUVORSCHRIFT.md. Fuer Werte ueber
 * das MQTT-Gateway gibt es KEINE Importvorlage mehr: je Wert ein einfacher Virtueller Eingang, Name genau
 * so, wie das Gateway ihn vergibt (pw_eingangsname()). Die Namen kommen aus EINER Funktion
 * (pw_mqtt_namen()) fuer Namenstabelle, Hakenliste, Baustein-Liste und Selbstpruefung. Die
 * HTTP-Vorlagen bleiben fuer bestehende Anlagen (Reiter "Einbindung in Loxone", zugeklappt).
 * ================================================================== */

/** Themen, die das Plugin sendet, die die Musterseiten aber nicht brauchen (Entwurf pw 2.4): die
 *  Zeitstempel (kein Alter in Loxone, Regeln/07), status_ok (status_zaehler und befund tragen den Ausfall)
 *  und status/befehle (Lebenszeichen der Bruecke; Haken ja, Musterseite nein). */
function pw_mqtt_nicht_im_muster()
{
    return array('status_ok', 'status_ts', 'status_quelle_ts', 'status/befehle');
}

/** Die drei Alarmwege gehen in jedem Durchgang hinaus (pw_alarm_themen()); unter Gateway V2 stehen sie
 *  auf "Noncached" (Entwurf pw 2.4, E5; ENTSCHEIDUNGEN Gruppe 5 Punkt 4) - nach einem Neustart des
 *  Miniservers kommen sie spaetestens mit dem naechsten Minutentakt, nicht erst mit dem reconnect.
 *  Seit 1.0.15 (Nachtwelle N6, Nachtrag 29.10.) dazu status/befehle, das Lebenszeichen der Befehlsbruecke:
 *  V2 reicht einen gleichbleibenden Wert sonst nach einem Neustart des Miniservers nicht neu weiter. EINE
 *  Quelle fuer Namenstabelle, Hakenliste (Spalte Noncached) und Selbsttest. */
function pw_mqtt_noncached()
{
    return array_merge(pw_alarm_themen(), array('status/befehle'));
}

/** Der Bereich einer Zeile der Felderliste fuer die Namenstabelle: "-1 … 1", "0 … 86400 s". */
function pw_mqtt_bereich(array $r)
{
    $e = trim(preg_replace('/<v(\.\d)?>/', '', (string) $r['einheit']));
    return (0 + $r['min']) . ' … ' . (0 + $r['max']) . ($e !== '' ? ' ' . $e : '');
}

/**
 * Die Namenstabelle (Reiter "Einbindung in Loxone", Schritt 2) - EINE Liste fuer Tabelle, Hakenliste,
 * Themenliste und Selbstpruefung. Reihenfolge wie pw_felderliste(), dann pw_statusliste() und
 * status/befehle (sendet die Befehlsbruecke unter dem Praefix der ERSTEN Pumpe). Je Zeile: thema, name,
 * bedeutung (Sprachschluessel), bereich, im_muster, haken, noncached, retained.
 * $cfg: flache Sicht der Pumpe (ihr Praefix); $praefix: fuer die Gegenprobe.
 */
function pw_mqtt_namen($cfg = null, $praefix = null)
{
    if ($cfg === null) { $cfg = pw_pumpe(pw_config(false)); }
    if ($praefix === null) { $praefix = pw_mqtt_thema($cfg); }
    $ohne = pw_mqtt_nicht_im_muster();
    $nc = pw_mqtt_noncached();
    $ret = pw_retain_liste();
    $aus = array();
    foreach (array_merge(pw_felderliste(), pw_statusliste()) as $t => $r) {
        $aus[] = array('thema' => $t, 'name' => pw_eingangsname($praefix, $t), 'bedeutung' => $r['bed'],
                       'bereich' => pw_mqtt_bereich($r), 'im_muster' => !in_array($t, $ohne, true),
                       'haken' => !in_array($t, $ohne, true), 'noncached' => in_array($t, $nc, true),
                       'retained' => in_array($t, $ret, true));
    }
    /* Das Lebenszeichen der Bruecke steht unter dem Praefix der ERSTEN Pumpe (Entwurf pw E2). */
    $bp = pw_befehle_praefix();
    if ($bp === $praefix) {
        $aus[] = array('thema' => 'status/befehle', 'name' => pw_eingangsname($praefix, 'status/befehle'),
                       'bedeutung' => 'BEFEHL.TH_STATUS', 'bereich' => '-1 … 1', 'im_muster' => false,
                       'haken' => true, 'noncached' => in_array('status/befehle', $nc, true),
                       'retained' => false);
    }
    return $aus;
}

/** Hakenliste fuer Gateway V2 (Entwurf pw 2.4): die 22 Zahlen der Musterseiten und status/befehle, 23
 *  Haken; laeuft, befund, sperre und (seit 1.0.15) status/befehle mit "Noncached" (pw_mqtt_noncached()).
 *  Je Zeile array(Thema voll, Name, Bedeutung, noncached). */
function pw_mqtt_hakenliste($cfg = null)
{
    if ($cfg === null) { $cfg = pw_pumpe(pw_config(false)); }
    $p = pw_mqtt_thema($cfg);
    $aus = array();
    foreach (pw_mqtt_namen($cfg, $p) as $z) {
        if ($z['haken']) { $aus[] = array($p . '/' . $z['thema'], $z['name'], $z['bedeutung'], $z['noncached']); }
    }
    return $aus;
}

/* ---------------- Gateway V2: Selbsttest der Haken (Nachtwelle N6, 1.0.15) ---------------- */

/** Die angehakten Themen des MQTT-Gateways V2 (gesund.php): Thema => Noncached, null = nicht lesbar. */
function pw_v2_abos($daten)
{
    return gesund_abos($daten);
}

/** Soll gegen Ist (gesund.php): array(1|0, fehlt, noncached_fehlt, noncached_zu_viel, angehakt, soll). */
function pw_v2_haken_abgleich(array $soll, array $abo)
{
    return gesund_haken_abgleich($soll, $abo);
}

/**
 * Das Soll fuer den Selbsttest: pw_mqtt_hakenliste($cfg) der Pumpe - DIESELBE Funktion wie die Hakenliste im Reiter "Einbindung in Loxone"
 * (Regeln/07), mit ihren Textthemen (die Musterseiten haben dafuer Texteingaenge) und Noncached aus pw_mqtt_noncached().
 */
function pw_v2_haken_soll($cfg)
{
    $aus = array();
    foreach (pw_mqtt_hakenliste($cfg) as $z) {
        $aus[] = array('thema' => $z[0], 'name' => $z[1], 'noncached' => (bool) $z[3]);
    }
    return $aus;
}

/**
 * Selbsttestzeile "Gateway V2: sind alle Datenpunkte der Hakenliste angehakt?" (Nachtwelle N6, Vorschrift Punkt 4):
 * array(1|0|2, Text ohne Markup). 1 alle Haken da und Noncached wie in der Hakenliste; 0 es fehlt ein Haken oder
 * Noncached stimmt nicht (mit Namen); 2 trifft nicht zu (MQTT dieses Plugins aus, Gateway V1) oder nicht
 * feststellbar (Fassung 0, keine Wurzel, subscriptions.json nicht lesbar). Liest nur.
 */
function pw_v2_haken_lage($cfg = null)
{
    if ($cfg === null) {
        $cfg = pw_pumpe(pw_config(false));
    }
    if (empty($cfg['mqtt_ein'])) {
        return array(2, pw_t('PRUEF.V2_AUS'));
    }
    $m = pw_mqtt_gateway_info();
    $fassung = (int) $m['fassung'];
    $home = (string) pw_paths()['home'];
    if ($fassung === 0 || $home === '') {
        return array(2, pw_t('PRUEF.V2_UNKLAR'));
    }
    if ($fassung < 2) {
        return array(2, pw_t('PRUEF.V2_V1'));
    }
    $abo = pw_v2_abos(@json_decode((string) @file_get_contents($home . '/config/system/subscriptions.json'), true));
    if ($abo === null) {
        return array(2, pw_t('PRUEF.V2_UNKLAR'));
    }
    $liste = pw_v2_haken_soll($cfg);
    if (!$liste) {
        return array(2, pw_t('PRUEF.V2_LEER'));   // leere Hakenliste: kein Urteil (Hausform wie N7)
    }
    list($ok, $fehlt, $nc_fehlt, $nc_zuviel, $da, $soll) = pw_v2_haken_abgleich($liste, $abo);
    $txt = sprintf(pw_t('PRUEF.V2_ZAHL'), $da, $soll);
    if ($fehlt) {
        $txt .= ' ' . sprintf(pw_t('PRUEF.V2_FEHLT'), implode(', ', array_slice($fehlt, 0, 12))
            . (count($fehlt) > 12 ? ' …' : ''));
    }
    if ($nc_fehlt) {
        $txt .= ' ' . sprintf(pw_t('PRUEF.V2_NC_FEHLT'), implode(', ', $nc_fehlt));
    }
    if ($nc_zuviel) {
        $txt .= ' ' . sprintf(pw_t('PRUEF.V2_NC_ZUVIEL'), implode(', ', $nc_zuviel));
    }
    return array($ok, $txt);
}

/** Fakten fuer den Healthcheck (gesund.php). Liest nur; wann eine Pumpe stumm ist, sagt pw_stumm(). */
function pw_gesund_lage()
{
    $p = pw_paths();
    if (!pw_config_hat_inhalt(pw_inhalt_oder_null($p['config']))) {
        return array('bereit' => false, 'befunde' => array(gesund_b_einrichten()));
    }
    $cfg = pw_config(false);
    $jetzt = time();
    $lb = gesund_laufzeit();
    $takt = 0;
    $soll = false;
    $juengster = -1;
    $takt_ab = 0;
    $frist = PHP_INT_MAX;
    $start = gesund_dateialter($p['datadir'] . '/dienst.pid');
    $ids = pw_pumpe_ids($cfg);
    $stumm = $noch = $fehlt = $gruende = $haken = array();
    foreach ($ids as $id) {
        $pumpe = pw_pumpe($cfg, $id);
        $st = pw_stand($id);
        $name = pw_pumpe_name($pumpe);
        $haken = array_merge($haken, pw_v2_haken_soll($pumpe));
        $takt = max($takt, (int) pw_zahl(isset($st['takt_ts']) ? $st['takt_ts'] : 0, 0.0));
        $zaehler = (string) $pumpe['quelle'] === 'mqtt';
        if ($zaehler && trim((string) $pumpe['quelle_topic']) === '') {
            $fehlt[] = (count($ids) > 1 ? $name . ': ' : '') . pw_t('EINST.L_QUELLE_TOPIC');
            continue;
        }
        $soll = $soll || $zaehler;
        $grenze = pw_stumm_grenze($pumpe);
        $ts = (int) pw_zahl(isset($st['quelle_ts']) ? $st['quelle_ts'] : 0, 0.0);
        $alter = $ts > 0 ? max(0, $jetzt - $ts) : -1;
        if ($alter >= 0 && ($juengster < 0 || $alter < $juengster)) { $juengster = $alter; }
        if ($alter >= 0 && $alter <= $grenze) { continue; }
        $frist = min($frist, $grenze);
        $takt_ab = max($takt_ab, (int) pw_zahl(isset($st['takt_ab']) ? $st['takt_ab'] : 0, 0.0));
        $jung = $alter >= 0 ? pw_stumm($pumpe, $st, $jetzt) === 1
            : ($lb >= 0 && $lb <= $grenze) || ($zaehler && $start >= 0 && $start <= $grenze);
        if ($jung) { $noch[] = $name; } else { $stumm[] = $name; }
        if (!$zaehler) {
            $gruende['LOXONE'] = pw_t('GESUND.LOXONE');
        } elseif (isset($st['quelle_online']) && (int) $st['quelle_online'] === 0) {
            $gruende['ABGEMELDET'] = pw_t('GESUND.ABGEMELDET');
        }
    }
    $dienst = $soll ? gesund_b_dienst(true, pw_dienst_pid() > 0) : null;
    $b = array(gesund_b_alter('LAUF', $takt > 0 ? max(0, $jetzt - $takt) : -1, 900, 300), $dienst);
    if ($dienst !== null && is_dir('/proc') && !is_file('/usr/bin/mosquitto_sub')) { $b[] = array(3, pw_t('GESUND.MOSQUITTO')); }
    if ($soll && $dienst === null) { $b[] = gesund_b_alter('LEBEN', pw_dienst_alter(), 600, null, $start); }
    $b[] = gesund_b_fehlt($fehlt);
    if (($stumm || $noch) && $dienst === null) {
        $grund = $gruende ? ' ' . implode(' ', $gruende) : '';
        if (count($stumm) + count($noch) + count($fehlt) === count($ids)) {
            $seit = $juengster >= 0 ? ($takt_ab > 0 ? max(0, $jetzt - $takt_ab) : -1) : ($soll ? $start : -1);
            $s = gesund_b_alter('MESSUNG', $juengster, $frist, null, $seit);
            if ($s !== null) { $b[] = array($s[0], $s[1] . $grund); }
        } else {
            $b[] = array($stumm ? 4 : 6, gesund_t('STUMM', gesund_aufzaehlung($stumm ? $stumm : $noch)) . $grund);
        }
    }
    $mqtt = !empty($cfg['mqtt_ein']);
    return array('bereit' => true, 'befunde' => $b, 'gut' => gesund_gut('MESSUNG', $juengster), 'mqtt' => $mqtt ? 'udp' : '',
        'haken' => $mqtt ? $haken : null);
}

/**
 * Pruefzeile "Namenstabelle" (Entwurf pw 2.4): jeder Name der Tabelle ist ein Thema aus pw_felderliste()
 * bzw. pw_statusliste() (dazu status/befehle der Bruecke) unter dem Praefix der Pumpe, und jedes Thema steht
 * in der Tabelle. Die Gegenseite wird OHNE pw_eingangsname() gebildet. $namen: fuer die Gegenprobe (ein
 * falsch geschriebener Name muss rot werden). Rueckgabe array(1|0, Text ohne HTML).
 */
function pw_mqtt_namen_probe($cfg = null, $namen = null)
{
    if ($cfg === null) { $cfg = pw_pumpe(pw_config(false)); }
    $p = pw_mqtt_thema($cfg);
    if ($namen === null) {
        $namen = array();
        foreach (pw_mqtt_namen($cfg, $p) as $z) { $namen[] = $z['name']; }
    }
    $themen = array_merge(array_keys(pw_felderliste()), array_keys(pw_statusliste()));
    if (pw_befehle_praefix() === $p) { $themen[] = 'status/befehle'; }
    $soll = array();
    foreach ($themen as $t) { $soll[] = strtr($p . '/' . $t, array('/' => '_', ' ' => '_', '%' => '_')); }
    $nur_tabelle = array_values(array_diff($namen, $soll));
    $nur_themen = array_values(array_diff($soll, $namen));
    if ($nur_tabelle || $nur_themen) {
        return array(0, sprintf(pw_t('PRUEF.A_NAMEN_NEIN'), $nur_tabelle ? implode(', ', $nur_tabelle) : '-',
                                $nur_themen ? implode(', ', $nur_themen) : '-'));
    }
    return array(1, sprintf(pw_t('PRUEF.A_NAMEN_JA'), count($namen)));
}

/* ---------------- Befehle: EINE Funktion fuer Endpunkt und Befehlsbruecke ----------------
 * Bis 1.0.13 stand diese Pruefung in webfrontend/html/index.php (aktion=wert, quittieren, anforderung).
 * Seit 1.0.14 rufen der HTTP-Endpunkt (Quelle 'http', Antwort wortgleich wie bisher) und die Befehlsbruecke
 * (Quelle 'mqtt', bin/befehle_zuordnung.php) dieselbe Funktion: Wertpruefung, pw_verarbeiten() bzw.
 * pw_zustand_aendern() mit pw_quittieren()/pw_anfordern(). Token- und Kennungspruefung des Endpunkts bleiben
 * dort; auf dem MQTT-Weg ersetzen Broker-Anmeldung und die Haken das Token (Entwurf gemeinsam E13). */

/** Wie oft und wie lange der MQTT-Weg bei einer belegten Zustandssperre wiederholt (Entwurf pw E6): 10 x 200 ms.
 *  Der Minutentakt haelt die Sperre je Pumpe nur kurz; ohne Wiederholung ginge ein Quittieren waehrend eines
 *  Takts verloren, und die zweite Betaetigung prallte an der Sperrzeit ab. Der HTTP-Weg wiederholt nicht. */
if (!defined('PW_BELEGT_VERSUCHE')) { define('PW_BELEGT_VERSUCHE', 10); }
if (!defined('PW_BELEGT_PAUSE_US')) { define('PW_BELEGT_PAUSE_US', 200000); }

/**
 * Einen Befehl ausfuehren. $aktion 'wert' (array('watt' => Text)), 'quittieren' (array()) oder 'anforderung'
 * (array('an' => '0'|'1')). $ziel: flache Sicht einer Pumpe (Endpunkt, schon geprueft) oder ihre Kennung bzw.
 * null fuer die erste Pumpe (Befehlsbruecke). Rueckgabe array(HTTP-Code, Antworttext samt Zeilenenden) - der
 * Text wortgleich wie bis 1.0.13 am Endpunkt; nur der MQTT-Weg kennt QUELLE_MQTT und wiederholt bei BELEGT.
 */
function pw_befehl_ausfuehren($aktion, array $par, $ziel = null, $quelle = 'http')
{
    $mqtt = ($quelle === 'mqtt');
    if (is_array($ziel)) {
        $cfg = $ziel;
    } else {
        /* NUR LESEN wie der Endpunkt (pw_config(false)): nichts heilen, nichts anlegen. */
        $voll = pw_config(false);
        if ($ziel === null || (string) $ziel === '') {
            $cfg = pw_pumpe($voll);
        } elseif (in_array((string) $ziel, pw_pumpe_ids($voll), true)) {
            $cfg = pw_pumpe($voll, (string) $ziel);
        } else {
            return array(400, "FEHLER;OK=0;GRUND=PUMPE\nEs gibt keine Pumpe mit dieser Kennung.\n");
        }
    }
    /* Unter Sperre arbeiten; auf dem MQTT-Weg bei "belegt" bis zu 10 x 200 ms wiederholen (Entwurf pw E6). */
    $mit_wiederholung = function ($fn) use ($mqtt) {
        $n = $mqtt ? PW_BELEGT_VERSUCHE : 1;
        for ($i = 1; ; $i++) {
            $r = $fn();
            if ($r[0] !== null || $r[1] !== 'belegt' || $i >= $n) { return $r; }
            usleep(PW_BELEGT_PAUSE_US);
        }
    };
    if ($aktion === 'wert') {
        $roh = (isset($par['watt']) && is_string($par['watt'])) ? trim($par['watt']) : '';     // Liste = keine Zahl
        /* Abweisen statt zurechtbiegen: eine leere oder unlesbare Zahl darf nicht als 0 W gelten - 0 W hiesse
         * "Pumpe steht" (C7, 1.0.4: auch unter -5 W, NaN und unendlich). */
        if ($roh === '' || !is_numeric(str_replace(',', '.', $roh)) || !pw_watt_gueltig($roh)) {
            return array(400, "FEHLER;OK=0;GRUND=WATT\n"
                . "watt muss eine endliche Zahl ab -5 sein, empfangen wurde: "
                . htmlspecialchars(substr($roh, 0, 40), ENT_QUOTES, 'UTF-8') . "\n");
        }
        /* Entwurf pw E7: eine Pumpe mit Messwertquelle "MQTT" liest ihren Messwert selbst am Broker. Ein zweiter
         * Messwert aus Loxone mischte zwei Quellen (Laufzeit, Starts und Schaltspiel wuerden falsch) - auf dem
         * MQTT-Weg abgelehnt. Der HTTP-Weg nimmt ihn wie bis 1.0.13 an (Sammelstelle). */
        if ($mqtt && isset($cfg['quelle']) && (string) $cfg['quelle'] === 'mqtt') {
            return array(409, "FEHLER;OK=0;GRUND=QUELLE_MQTT\n");
        }
        $watt = (float) str_replace(',', '.', $roh);
        $jetzt = time();
        list($neu, $grund, $versucht, $fehl) = $mit_wiederholung(function () use ($watt, $cfg, &$jetzt, $mqtt) {
            $jetzt = time();
            return pw_verarbeiten($watt, $cfg, $jetzt, $mqtt ? 'mqtt' : 'endpunkt');
        });
        if ($neu === null) {
            /* "belegt" ist KEIN Fehler: ein anderer Durchlauf schreibt gerade, und der naechste Wert kommt
             * ohnehin gleich. Der Miniserver soll daraus keinen Ausfall machen. */
            if ($grund === 'belegt') { return array(200, "OK=2;GRUND=BELEGT\n"); }
            return array(500, "FEHLER;OK=0;GRUND=SPEICHERN\n");
        }
        $felder = pw_felder($neu, $cfg, $jetzt);
        /* B7 (1.0.4): GESENDET zaehlt, was an den UDP-Eingang des Gateways ABGESCHICKT wurde, FEHL die
         * gescheiterten Sendeversuche. Ob es ankam, bestaetigt der Eingang nicht (Regeln/07). */
        return array(200, "OK=" . ($fehl === 0 ? 1 : 0) . ";BEFUND=" . $felder['befund']
            . ";SPERRE=" . $felder['sperre'] . ";GESENDET=" . $versucht . ";FEHL=" . $fehl . "\n"
            . $versucht . " Nachrichten an den UDP-Eingang des MQTT-Gateways abgeschickt, "
            . $fehl . " gescheitert - ob sie ankamen, bestaetigt der Eingang nicht.\n");
    }
    if ($aktion === 'quittieren') {
        list($neu, $grund) = $mit_wiederholung(function () use ($cfg) {
            return pw_zustand_aendern('pw_quittieren', $cfg);
        });
        if ($neu === null) {
            if ($grund === 'belegt') { return array(200, "OK=2;GRUND=BELEGT\n"); }
            return array(500, "FEHLER;OK=0;GRUND=SPEICHERN\n");
        }
        pw_log($mqtt ? 'Sperre quittiert (MQTT).' : 'Sperre quittiert (Endpunkt).');
        /* Die Wirkung melden, nicht die Absicht: zurueckgelesen aus der Datei. */
        $ist = pw_stand($cfg['id']);
        return array(200, "OK=1;SPERRE=" . (!empty($ist['sperre']) ? 1 : 0)
            . ";QUITTUNG=" . (!empty($ist['quittung']) ? 1 : 0) . "\n");
    }
    if ($aktion === 'anforderung') {
        $an = (isset($par['an']) && is_string($par['an'])) ? trim($par['an']) : '';     // Liste = weder 0 noch 1
        if (!in_array($an, array('0', '1'), true)) {
            return array(400, "FEHLER;OK=0;GRUND=AN\nan muss 0 oder 1 sein.\n");
        }
        $pw_an = ($an === '1');
        list($neu, $grund) = $mit_wiederholung(function () use ($cfg, $pw_an) {
            return pw_zustand_aendern(function ($s) use ($pw_an) { return pw_anfordern($s, $pw_an, time()); }, $cfg);
        });
        if ($neu === null) {
            if ($grund === 'belegt') { return array(200, "OK=2;GRUND=BELEGT\n"); }
            return array(500, "FEHLER;OK=0;GRUND=SPEICHERN\n");
        }
        if ($mqtt) {
            /* Nur der MQTT-Weg schreibt diese Zeile; Antwort und Protokoll des Endpunkts bleiben wie bis 1.0.13. */
            pw_log('Anforderung ' . ($pw_an ? 'ein' : 'aus') . ' (MQTT) fuer ' . (string) $cfg['id'] . '.');
        }
        return array(200, "OK=1;ANFORDERUNG=" . ($an === '1' ? 1 : 0) . "\n");
    }
    return array(400, "FEHLER;OK=0;GRUND=AKTION_UNBEKANNT\n");
}

/** Die Rueckgabe von pw_befehl_ausfuehren() fuer die Bruecke: array(bool, Grund). 200 heisst angenommen (auch mit
 *  OK=0 - der Messwert ist verarbeitet, nur ein Sendeversuch an Loxone scheiterte), ausser OK=2 (BELEGT nach allen
 *  Wiederholungen); sonst der GRUND der Antwort (PUMPE, WATT, AN, SPEICHERN, BELEGT, QUELLE_MQTT) in die Quittung. */
function pw_befehl_bruecke($r)
{
    $z = (is_array($r) && isset($r[1])) ? (string) $r[1] : '';
    if (is_array($r) && isset($r[0]) && (int) $r[0] === 200 && strpos($z, 'OK=2') !== 0) { return array(true, ''); }
    return array(false, preg_match('/GRUND=([A-Z0-9_]+)/', $z, $m) ? $m[1] : 'FEHLER');
}

/** Das Praefix der Befehlsbruecke: das MQTT-Praefix der ERSTEN Pumpe (Entwurf pw E2). Die Bruecke abonniert genau
 *  ein <praefix>/befehl/#; jede Pumpe hat ein eigenes Praefix, die erste ist auch beim HTTP-Weg die ohne Angabe. */
function pw_befehle_praefix()
{
    return pw_mqtt_thema(pw_pumpe(pw_config(false)));
}

/** Einstellungen fuer die Zuordnung (Entwurf gemeinsam 2.5): Praefix der ersten Pumpe, annehmen = Haken
 *  "Befehle ueber MQTT annehmen" UND MQTT an, eingreifend = zweiter Haken "Sperre ueber MQTT quittieren". */
function pw_befehle_einstellungen()
{
    $c = pw_config(false);
    $mqtt = !empty($c['mqtt_ein']);
    return array('praefix' => pw_mqtt_thema(pw_pumpe($c)),
                 'annehmen' => !empty($c['befehle_mqtt_ein']) && $mqtt,
                 'eingreifend' => !empty($c['befehle_mqtt_steuern']), 'mqtt_ein' => $mqtt);
}

/** Ist eine Kennung ueber die Bruecke erreichbar? Die Brueckenebene erlaubt [a-z0-9_], pw_kennung_gueltig() dazu
 *  den Bindestrich (nur aus Sicherungen; die Oberflaeche vergibt pumpeN). Die erste Pumpe ist immer erreichbar
 *  (Kurzform). */
function pw_bruecke_erreichbar($id, $erste)
{
    return (string) $id === (string) $erste || preg_match('/^[a-z0-9_]{1,32}\z/', (string) $id) === 1;
}

/* ---------------- Befehlsbruecke (bin/befehlsbruecke.php, Stammfassung Werkzeuge/gemeinsam) ---------------- */

/** Wo liegt bin/befehlsbruecke.php? Installiert unter bin/plugins/<ordner>, im Archiv neben webfrontend. */
function pw_bruecke_datei()
{
    $p = pw_paths();
    $kand = array();
    if ($p['home'] !== '') { $kand[] = $p['home'] . '/bin/plugins/' . $p['plugin'] . '/befehlsbruecke.php'; }
    $kand[] = dirname(dirname(__DIR__)) . '/bin/befehlsbruecke.php';
    foreach ($kand as $k) {
        if (is_file($k)) { return $k; }
    }
    return '';
}

/** Die Bruecke als Bibliothek laden (BB_NUR_LADEN: kein Hauptteil). */
function pw_bruecke_laden()
{
    if (function_exists('bb_waechter')) { return true; }
    $f = pw_bruecke_datei();
    if ($f === '') { return false; }
    if (!defined('BB_NUR_LADEN')) { define('BB_NUR_LADEN', true); }
    require_once $f;
    return function_exists('bb_waechter');
}

/**
 * Der Waechter der Bruecke aus dem Minutentakt (bin/pw_takt.php, Entwurf pw E9): startet sie nur mit dem Haken
 * "Befehle ueber MQTT annehmen", haelt sie sonst an und sendet <praefix>/status/befehle. Der Aufrufer faengt jede
 * Ausnahme (try/catch in bin/pw_takt.php) - der Takt bleibt davon unberuehrt. Rueckgabe wie bb_waechter() oder
 * array(null, Grund) ohne Bruecke.
 */
function pw_bruecke_waechter()
{
    if (!pw_bruecke_laden()) { return array(null, 'bin/befehlsbruecke.php fehlt'); }
    return bb_waechter();
}

/**
 * Direktstart bzw. -stopp beim Speichern des Reiters MQTT (Bauart wp_bruecke_schalten()): der Waechter im
 * Minutentakt startet nach einem Start hoechstens alle 600 s neu. befehlsbruecke.sh start startet nur nach
 * --soll, nie als root, nie waehrend eines Updates, nie doppelt.
 * Rueckgabe array(''|'ein'|'aus'|'start_fehl'|'stop_fehl', Ausgabe).
 */
function pw_bruecke_schalten()
{
    if (!pw_bruecke_laden()) { return array('', ''); }
    $p = bb_pfade();
    if (!$p) { return array('', ''); }
    $e = pw_befehle_einstellungen();
    $laeuft = (bool) bb_dienste();
    if ($e['annehmen']) {
        if ($laeuft) { return array('', ''); }
        list($rc, $aus) = bb_sh($p, 'start');
        if ($rc === 0 && bb_dienste()) {
            pw_log('Befehlsbruecke beim Speichern gestartet.');
            return array('ein', $aus);
        }
        pw_log('Befehlsbruecke: Start beim Speichern gescheitert (Rueckgabe ' . (int) $rc . '): ' . substr($aus, 0, 200));
        return array('start_fehl', $aus);
    }
    if (!$laeuft) { return array('', ''); }
    list($rc, $aus) = bb_sh($p, 'stop');
    if ($rc === 0 && !bb_dienste()) {
        pw_log('Befehlsbruecke beim Speichern angehalten.');
        return array('aus', $aus);
    }
    return array('stop_fehl', $aus);
}

/**
 * Die Befehlsliste der Bruecke (bb_liste(): EINE Quelle fuer Reiter, Vorlage und Baustein-Liste) mit dem
 * Platzhalter der Linie (Entwurf pw E4, Bauart ev_bb_liste()): die Stammfassung schreibt fuer die Art 'zahl' fest
 * <v.1>; der Messwert braucht <v.2> - der Sendetakt hebt ihn alle 30 s um 0,01 an, mit <v.2> aendert sich auch der
 * Text der Nachricht. Die Stammfassung bleibt unberuehrt. $id: das Muster {pumpe} fuer diese Pumpe ausrollen
 * (Reiter, Vorlage); fuer die erste Pumpe gilt die Kurzform; null = Muster lassen. Je Befehl kommt 'aktion' (watt,
 * quittieren, anforderung) dazu. Rueckgabe Liste oder null (Bruecke fehlt, Tabelle defekt).
 */
function pw_bb_liste($id = null)
{
    if (!pw_bruecke_laden()) { return null; }
    list($z) = bb_zuordnung_laden();
    if ($z === null) { return null; }
    list($f) = bb_zuordnung_pruefen($z);
    if ($f) { return null; }
    $l = bb_liste($z, bb_einstellungen($z));
    $voll = pw_config(false);
    $ids = pw_pumpe_ids($voll);
    $erste = $ids ? $ids[0] : '';
    $neu = array();
    foreach ($l['befehle'] as $b) {
        $teile = explode('/', $b['name']);
        $b['aktion'] = end($teile);
        if ($b['art'] === 'zahl') {
            $b['loxone']['ein'] = preg_replace('/ <v\.1>\z/', ' <v.2>', $b['loxone']['ein']);
        }
        if ($id !== null) {
            $kurz = ((string) $id === $erste);
            if ($b['muster'] === $kurz) { continue; }      // erste Pumpe: Kurzform, sonst die Langform
            if ($b['muster']) {
                $kn = (string) $id;
                $ers = function ($s) use ($kn) { return str_replace('{pumpe}', $kn, (string) $s); };
                $b['name'] = $ers($b['name']);
                $b['thema'] = $ers($b['thema']);
                foreach (array('ein', 'aus') as $k) {
                    if (isset($b['loxone'][$k])) { $b['loxone'][$k] = $ers($b['loxone'][$k]); }
                }
                $b['muster'] = false;
            }
            if (count($ids) > 1) {
                $b['titel'] = preg_replace('/ \(MQTT\)\z/', ' - ' . pw_pumpe_name(pw_pumpe($voll, $id)) . ' (MQTT)', $b['titel']);
            }
        }
        $neu[] = $b;
    }
    $l['befehle'] = $neu;
    return $l;
}

/** Die drei Befehle einer Pumpe fuer die Baustein-Liste: aktion => array(Name wie im Musterprojekt, Befehl Ein,
 *  Befehl Aus). Ohne Bruecke die Form der Stammfassung von Hand (der Reiter bleibt lesbar). */
function pw_bb_befehle($cfg)
{
    $id = isset($cfg['id']) ? (string) $cfg['id'] : null;
    $voll = pw_config(false);
    $ids = pw_pumpe_ids($voll);
    $zusatz = count($ids) > 1 ? ' - ' . pw_pumpe_name($cfg) : '';
    $namen = array('watt' => 'Pumpenwächter: Messwert liefern (Watt)', 'quittieren' => 'Pumpenwächter: Sperre quittieren',
                   'anforderung' => 'Pumpenwächter: Pumpe angefordert');
    $l = pw_bb_liste($id);
    $aus = array();
    if ($l !== null) {
        foreach ($l['befehle'] as $b) {
            if (!isset($namen[$b['aktion']])) { continue; }
            $aus[$b['aktion']] = array($namen[$b['aktion']] . $zusatz, $b['loxone']['ein'], $b['loxone']['aus']);
        }
    }
    if (count($aus) !== 3) {
        $erste = $ids ? $ids[0] : '';
        $t = pw_befehle_praefix() . '/befehl/' . (($id === null || $id === $erste) ? '' : $id . '/');
        $aus = array('watt' => array($namen['watt'] . $zusatz, 'publish ' . $t . 'watt <v.2>', ''),
                     'quittieren' => array($namen['quittieren'] . $zusatz, 'publish ' . $t . 'quittieren 1', ''),
                     'anforderung' => array($namen['anforderung'] . $zusatz, 'publish ' . $t . 'anforderung 1',
                                            'publish ' . $t . 'anforderung 0'));
    }
    return $aus;
}

/** Vorlage "Pumpenwächter MQTT-Befehle" (bb_vorlage()): eigener Virtueller Ausgang an den UDP-Eingang des Gateways,
 *  je Pumpe drei Befehle (Entwurf pw 3.3; bb_vorlage() schreibt Muster nur als Kommentar, deshalb rollt die Linie
 *  sie aus). Rueckgabe array(name, inhalt) oder null. */
function pw_befehle_vorlage()
{
    $l = pw_bb_liste(null);
    if ($l === null) { return null; }
    $alle = array();
    $erste = '';
    foreach (pw_pumpe_ids(pw_config(false)) as $i => $id) {
        if ($i === 0) { $erste = $id; }
        if (!pw_bruecke_erreichbar($id, $erste)) { continue; }
        $li = pw_bb_liste($id);
        if ($li === null) { return null; }
        foreach ($li['befehle'] as $b) { $alle[] = $b; }
    }
    $l['befehle'] = $alle;
    $host = isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] !== ''
        ? preg_replace('/[^A-Za-z0-9\.\-]/', '', preg_replace('/:\d+\z/', '', (string) $_SERVER['HTTP_HOST']))
        : (gethostname() ?: 'loxberry');
    $m = pw_mqtt_gateway_info();
    $port = (int) $m['udpport'];
    return array('VQ_pumpenwaechter_mqtt.xml', bb_vorlage($l, $host !== '' ? $host : 'loxberry', $port > 0 ? $port : 11884));
}

/** Zeile "Laeuft die Befehlsbruecke?" (Entwurf gemeinsam 2.11): array(1|0|2, Text ohne HTML). Gemessen wird das
 *  Erzeugnis (zustand.json: ts, abo, Zaehler) und ob ein Dienst argumentweise laeuft - wie der Waechter. Aus (Haken)
 *  ist ein Strich, kein Kreuz. */
function pw_pruef_bruecke()
{
    if (!pw_bruecke_laden()) { return array(0, pw_t('BEFEHL.P_FEHLT')); }
    list($z, $fehler) = bb_zuordnung_laden();
    if ($z === null) { return array(0, sprintf(pw_t('BEFEHL.P_DEFEKT'), $fehler)); }
    list($f) = bb_zuordnung_pruefen($z);
    if ($f) { return array(0, sprintf(pw_t('BEFEHL.P_DEFEKT'), $f[0])); }
    $c = pw_config(false);
    if (empty($c['befehle_mqtt_ein'])) { return array(2, pw_t('BEFEHL.P_AUS')); }
    if (empty($c['mqtt_ein'])) { return array(2, pw_t('BEFEHL.P_MQTT_AUS')); }
    if (!bb_praefix_gueltig(pw_befehle_praefix())) {
        return array(0, sprintf(pw_t('BEFEHL.P_PRAEFIX'), pw_befehle_praefix()));
    }
    if (!bb_pfade()) { return array(2, pw_t('BEFEHL.P_ARCHIV')); }
    $zu = bb_zustand_lesen();
    $alter = ($zu && isset($zu['ts'])) ? time() - (int) $zu['ts'] : null;
    if (!bb_dienste()) { return array(0, pw_t('BEFEHL.P_STEHT')); }
    if ($alter === null || $alter > BB_WACHE_GRENZE) { return array(0, sprintf(pw_t('BEFEHL.P_HAENGT'), (int) $alter)); }
    if (empty($zu['abo'])) {
        return array(0, sprintf(pw_t('BEFEHL.P_OHNE_ABO'), isset($zu['fehler']) ? (string) $zu['fehler'] : ''));
    }
    $zl = (isset($zu['zaehler']) && is_array($zu['zaehler'])) ? $zu['zaehler'] : array();
    $t = sprintf(pw_t('BEFEHL.P_LAEUFT'), date('d.m.Y H:i', isset($zu['start']) ? (int) $zu['start'] : time()),
                 isset($zl['angenommen']) ? (int) $zl['angenommen'] : 0, isset($zl['abgelehnt']) ? (int) $zl['abgelehnt'] : 0,
                 isset($zl['verworfen']) ? (int) $zl['verworfen'] : 0);
    if (!empty($zu['letzter']) && is_array($zu['letzter'])) {
        $t .= ' ' . sprintf(pw_t('BEFEHL.P_LETZTER'), (string) $zu['letzter']['name'],
                            (string) $zu['letzter']['ergebnis'], max(0, time() - (int) $zu['letzter']['zeit']));
    }
    if (!empty($zl['verworfen'])) { $t .= ' ' . pw_t('BEFEHL.P_VERWORFEN'); }
    return array(1, $t);
}

/** Die Zeilen von "befehlsbruecke.php --pruefen" (bb_pruefen()) als eine Pruefzeile: array(1|0|2, Text). */
function pw_pruef_bruecke_einrichtung()
{
    if (!pw_bruecke_laden()) { return array(2, pw_t('BEFEHL.P_FEHLT')); }
    ob_start();
    bb_pruefen();
    $aus = array_values(array_filter(explode("\n", (string) ob_get_clean()), 'strlen'));
    if (!$aus) { return array(2, '-'); }
    $fehl = preg_grep('/^\[FEHL\]/', $aus);
    return array($fehl ? 0 : 1, implode(' | ', $fehl ? $fehl : array($aus[0], end($aus))));
}

/**
 * 1.0.29 (Regeln/07): das Praefix, an dem die Zeile im Reiter Test und die Meldung urteilen - bei mehreren
 * Pumpen das erste, das auf einen gemeinsamen Bereich unter haus/ faellt, sonst das der ersten Pumpe.
 * $cfg ist die ganze Konfiguration (pumpen[]); gesaeubert wie beim Senden (pw_mqtt_thema_saeubern()).
 */
function pw_praefix_haus_wahl($cfg)
{
    $liste = (is_array($cfg) && isset($cfg['pumpen']) && is_array($cfg['pumpen'])) ? $cfg['pumpen'] : array();
    $erst = '';
    foreach ($liste as $p) {
        if (!is_array($p)) {
            continue;
        }
        $t = pw_mqtt_thema_saeubern(isset($p['mqtt_topic']) ? $p['mqtt_topic'] : 'pumpe');
        if ($erst === '') {
            $erst = $t;
        }
        if (hb_bereich($t) !== '') {
            return $t;
        }
    }
    return $erst !== '' ? $erst : 'pumpe';
}

/**
 * 1.0.29 (Entscheidung des Hausherrn 23.11.2026 "Nur gemeinsame Bereiche", Regeln/07): Zeile im Reiter Test -
 * faellt das gespeicherte Themen-Praefix auf einen gemeinsamen Bereich unter haus/? Speichern und Zurueckspielen
 * weisen ein solches Praefix ab; ein schon gespeichertes bleibt in Betrieb und ist hier rot.
 * Liste und Pruefung aus dem gemeinsamen Modul haus_bereiche.php. Rueckgabe array(stand, html).
 */
function pw_pruef_praefix_haus($cfg)
{
    $p = pw_praefix_haus_wahl($cfg);
    $b = hb_bereich($p);
    if ($b !== '') {
        return array(0, sprintf(pw_t('HAUSBEREICH.A_NEIN'), strval($p), strval($b)));
    }
    return array(1, sprintf(pw_t('HAUSBEREICH.A_JA'), strval($p)));
}

/**
 * 1.0.29: einmal je Aenderung eine Protokollzeile, solange das Praefix auf einen gemeinsamen Bereich faellt; der
 * Versand bleibt, wie er ist. Gemerkt in praefix_haus_gemeldet.txt im Datenordner. Rueckgabe der Bereich oder ''.
 */
function pw_praefix_haus_melden($cfg, $merk = null)
{
    $p = pw_praefix_haus_wahl($cfg);
    if ($merk === null) {
        $merk = pw_paths()['datadir'] . '/praefix_haus_gemeldet.txt';
    }
    $b = hb_melden_faellig($p, $merk);
    if ($b !== '') {
        pw_log(hb_logtext($p, $b));
    }
    return $b;
}

if (!function_exists('pw_meld_block')) {

/* ---------------- Statusmeldungen an SignalBot (1.0.29, gemeinsames Modul meldung.php) ----------------
 *
 * Auftrag des Hausherrn 23.11.2026, Entscheidungen 23./24.11.2026: dieselben Anlaesse wie die Ansage, eigener Haken je
 * Anlass, ab Werk aus; Sperre, Bremse und Versand im Modul. Die Erkennung laeuft auch ohne Ausgabeart, wenn eine Meldung
 * eingeschaltet ist (pw_meld_aktiv()), und legt einen Anlass hin, wenn Ansage ODER Meldung ihn will
 * (pw_meld_will()); der Sender trennt die Wege wieder (pw_meld_nur_ansage()).
 */

/** Die meldbaren Anlaesse: Name => Beschriftung (dieselben wie die Ansage). */
function pw_meld_anlaesse()
{
    return (function () { $bs = pw_befund_schluessel(); $a = array(); foreach (pw_ansage_anlaesse() as $b => $s) { $a[$b] = pw_t($bs[pw_befund_zahl($b)]); } return $a; })();
}

/** Die ab-Werk-Haken der Ansage dieser Linie: so stehen auch die Haken der Meldung, solange der Block nie gespeichert ist. */
function pw_meld_haken_vorgabe()
{
    return array('trockenlauf' => 1, 'ueberlast' => 1, 'dauerlauf' => 1, 'schaltspiel' => 1, 'kein_anlauf' => 1, 'still' => 1, 'ruht' => 1);
}

/** Ist der Haken dieses Anlasses fuer die ANSAGE gesetzt? */
function pw_ansage_anlass_sprache($a, $cfg = null)
{
    if ($cfg === null) { $cfg = pw_config(false); }
    $anl = pw_ansage_anlaesse(); return isset($anl[$a]) && is_array($cfg) && !empty($cfg[$anl[$a]]);
}

/** Der wirksame Block 'meldung' fuer den Betrieb (ungueltig gespeichert gilt als aus und wird im Formular genannt). */
function pw_meld_block($cfg = null)
{
    if ($cfg === null) { $cfg = pw_config(false); }
    list($b) = meld_block(is_array($cfg) && array_key_exists('meldung', $cfg) ? $cfg['meldung'] : null, pw_meld_anlaesse(), pw_meld_haken_vorgabe());
    return $b;
}

/** Die Beanstandungen eines gespeicherten Blocks (leer = gueltig). */
function pw_meld_bean($cfg = null)
{
    if ($cfg === null) { $cfg = pw_config(false); }
    list(, $f) = meld_block(is_array($cfg) && array_key_exists('meldung', $cfg) ? $cfg['meldung'] : null, pw_meld_anlaesse(), pw_meld_haken_vorgabe());
    return $f;
}

/** Ist irgendein Anlass zur Meldung eingeschaltet? Dann laeuft die Erkennung auch ohne Ausgabeart. */
function pw_meld_aktiv($cfg = null)
{
    return meld_irgendein_an(pw_meld_block($cfg));
}

/** Will die Ansage ODER die Meldung diesen Anlass? */
function pw_meld_will($a, $cfg = null)
{
    if ($cfg === null) { $cfg = pw_config(false); }
    return (pw_ansage_anlass_sprache($a, $cfg) && ansage_hoerbar(pw_tts($cfg), pw_ansage_regeln($cfg), pw_ansage_k())) || meld_anlass_an(pw_meld_block($cfg), (string) $a);
}

/** Der Kontext des Moduls: Datenordner (data/plugins/<ordner>, daraus der Absender) und Texte - wie bei der Ansage. */
function pw_meld_k()
{
    return pw_ansage_k();
}

/** Fiel eine Stoerung in die Sperre und haelt sie an: die Wege, auf denen sie jetzt noch einmal zu legen ist (meld_nachholen()). */
function pw_meld_nachholen($s, $stand, $jetzt)
{
    if (!function_exists('meld_nachholen')) { return ''; }
    $d = pw_paths()['datadir'];
    return meld_nachholen($s, $stand, $jetzt, $d, function () use ($d, $s) {
        $c = pw_config(false);
        $a = substr((string) strrchr($s, '|'), 1);
        return array('block' => pw_meld_block($c), 'm' => pw_meld_block($c)['sperre_min'], 'a' => pw_ansage_regeln($c)['sperre_min'], 'ordner' => $d,
            'anlass' => $a, 'ansage' => pw_ansage_anlass_sprache($a, $c) && ansage_hoerbar(pw_tts($c), pw_ansage_regeln($c), pw_ansage_k()));
    });
}

/** Fuer die Ansage nur Eintraege, deren Ansage-Haken gesetzt ist; ein Eintrag ohne bekannten Anlass bleibt wie bisher. */
function pw_meld_nur_ansage(array $l, $cfg = null)
{
    if ($cfg === null) { $cfg = pw_config(false); }
    $anl = pw_meld_anlaesse();
    $aus = array();
    foreach ($l as $e) {
        if (is_array($e) && array_key_exists(meld_anlass_von($e), $anl) && !pw_ansage_anlass_sprache(meld_anlass_von($e), $cfg)) { continue; }
        $aus[] = $e;
    }
    return $aus;
}

/** Die Eintraege an SignalBot melden. Protokoll: eine Zeile, wenn gesendet oder gescheitert (nie der Text). */
function pw_meld_senden(array $l, $cfg = null)
{
    if ($cfg === null) { $cfg = pw_config(false); }
    $b = pw_meld_block($cfg);
    if (empty($b['ein']) || !$l) { return null; }
    $a = meld_regel_senden($l, $b, pw_meld_k());
    if ($a['regel'] === '' || in_array($a['regel'], array('BREMSE', 'STAND', 'ORDNER'), true)) {
        pw_log(meld_regel_kurz($a));
    }
    return $a;
}

/** Der Knopf "Testmeldung senden": array(angenommen, Satz). Geht an Haken, Sperre und Bremse vorbei. */
function pw_meld_test()
{
    $r = meld_testmeldung(pw_meld_k());
    pw_log('Testmeldung an SignalBot: ' . ($r[0] ? 'angenommen' : 'nicht angenommen'));
    return $r;
}

/** Der Block im Einstellungsformular (unter den Ansage-Regeln, im selben Formular), mit Lage und Knopf. */
function pw_meld_form_html($cfg = null)
{
    if ($cfg === null) { $cfg = pw_config(false); }
    $e = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
    $k = pw_meld_k();
    $o = array();
    /* 1.0.29: unsichtbarer Doppel des Speicherknopfs VOR dem Knopf Testmeldung - die Eingabetaste in einem Textfeld
     * loest den ersten Absendeknopf des Formulars aus; sie soll speichern wie bisher, nicht die Testmeldung senden. */
    $o[] = '<button data-role="none" type="submit" tabindex="-1" aria-hidden="true" style="position:absolute;left:-10000px;top:auto;width:1px;height:1px;overflow:hidden"></button>';
    $o[] = '<h3>' . $e(meld_t('TITEL', $k)) . '</h3>';
    $o[] = meld_formular_html(pw_meld_block($cfg), pw_meld_anlaesse(), array(), $k);
    list(, $lage) = meld_pruefzeile(pw_meld_block($cfg), pw_meld_bean($cfg), $k);
    $o[] = '<div class="sm-hilfe">' . $e(meld_t('F_TEST', $k) . ' ' . $lage) . '</div>';
    $o[] = '<div class="sm-knopfreihe"><button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="meld_test" value="1">'
         . $e(meld_t('K_TEST', $k)) . '</button></div>';
    return implode("\n", $o) . "\n";
}
}
