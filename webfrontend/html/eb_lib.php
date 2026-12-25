<?php
require_once __DIR__ . '/sprachausgabe.php';     // Stamm, fuer die Vorgaben der Sprachansagen schon beim ersten Lesen der Konfiguration
require_once __DIR__ . '/meldung.php';     // Statusmeldungen an SignalBot (seit 0.9.51)
/* Gemeinsames Sicherungsmodul (Abschrift von Werkzeuge/gemeinsam/sicherung.php, seit 0.9.45): "Einstellungen
 * sichern" und "Einstellungen zurueckspielen" verhalten sich in allen Plugins des Hauses gleich. Liegt neben
 * dieser Datei und schuetzt sich selbst gegen doppeltes Laden. */
require_once __DIR__ . '/sicherung.php';
require_once __DIR__ . '/schaubild.php';
require_once __DIR__ . '/haus_bereiche.php';     // gemeinsame Bereiche unter haus/ (seit 0.9.51, Regeln/07)
/**
 * Einspeisebremse - gemeinsame Bibliothek
 *
 * Liegt unter webfrontend/html/, weil der Miniserver-Endpunkt sie ebenso
 * braucht wie die Oberflaeche.
 *
 * Praefix 'eb_', weil LBWeb::lbheader() SDK-Globale setzt.
 * Kompatibel mit PHP 7.4 und PHP 8.x (LoxBerry 3.x/4.x).
 */

require_once __DIR__ . '/eb_regel.php';

if (!function_exists('lb_wurzel_ermitteln')) {
    function lb_wurzel_ermitteln()
    {
        $d = __DIR__;
        for ($i = 0; $i < 8; $i++) {
            /* general.json unterscheidet einen LoxBerry von einem fremden
             * Baum (Regeln/06, Wurzelsuche). Bis 0.9.21 fehlte die
             * Bedingung: in WSL gemessen (24.09.2026,
             * Pruefung-Einspeisebremse-0.9.22, Fall P1) hielt eb_paths()
             * einen Baum mit config/plugins und webfrontend, aber ohne
             * general.json, fuer die Wurzel. Findet sich keine, bleibt
             * 'home' leer, und eb_paths() arbeitet im eigenen Ordner. */
            if (is_dir($d . '/config/plugins') && is_dir($d . '/webfrontend')
                && is_file($d . '/config/system/general.json')) { return $d; }
            $eltern = dirname($d);
            if ($eltern === $d) { break; }
            $d = $eltern;
        }
        return '';
    }
}

if (!function_exists('eb_e')) {
    function eb_e($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
}
function eb_x($s) { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_XML1, 'UTF-8'); }

define('EB_STELLER', 4);        // so viele Stellglieder fuehrt die Oberflaeche

function eb_paths()
{
    static $p = null;
    if ($p !== null) { return $p; }
    $home = getenv('LBHOMEDIR');
    /* $LBHOMEDIR gilt nur, wenn darunter config/plugins liegt - ein
     * Verzeichnis ohne ist keine Wurzel, auch wenn die Umgebung es nennt
     * (Fall P2; bis 0.9.21 galt jedes vorhandene Verzeichnis).
     * general.json wird hier NICHT verlangt: die Pruefkette setzt
     * LBHOMEDIR auf eine Attrappe (Werkzeuge/lb). */
    if (!$home || !is_dir($home . '/config/plugins')) { $home = lb_wurzel_ermitteln(); }
    /* Die Pfade DER ANLAGE gelten nur, wenn diese Bibliothek dort installiert
     * liegt (<Wurzel>/webfrontend/html/plugins/<ordner>, physisch verglichen)
     * oder der Aufrufer Wurzel UND Ordner ausdruecklich nennt ($LBHOMEDIR und
     * $LBPPLUGINDIR - so arbeiten die Pruefwerkzeuge mit ihrer Attrappe).
     * Sonst ist das ein ausgepacktes Archiv, und alles bleibt in dessen
     * eigenem Ordner (Archivmodus, 'home' leer).
     * Bis 0.9.21 nahm ein Archiv die gefundene Wurzel und den festen Namen
     * "einspeisebremse" - also Konfiguration, Daten und Protokoll der Anlage.
     * In WSL gemessen (24.09.2026, Pruefung-Einspeisebremse-0.9.22, Faelle
     * P5, P6). Der Ordnername ist der gelesene, nie ein fester. */
    $eigen = basename(__DIR__);
    $lbp = (string) getenv('LBPPLUGINDIR');
    $lbp = $lbp !== '' ? basename(rtrim($lbp, '/')) : '';
    $installiert = false;
    if ($home !== '') {
        $soll = realpath($home . '/webfrontend/html/plugins/' . $eigen);
        $installiert = ($soll !== false && $soll === realpath(__DIR__));
    }
    if ($home !== '' && $lbp !== '' && $home === getenv('LBHOMEDIR')) {
        $dir = $lbp;
    } elseif ($installiert) {
        $dir = $eigen;
    } else {
        $home = '';
        $dir = $lbp !== '' ? $lbp : $eigen;
    }
    $basis = $home !== '' ? $home : dirname(dirname(__DIR__));
    $p = array(
        'home'      => $home,
        'plugin'    => $dir,
        'configdir' => $basis . '/config/plugins/' . $dir,
        'config'    => $basis . '/config/plugins/' . $dir . '/einspeisebremse.json',
        'geheim'    => $basis . '/config/plugins/' . $dir . '/geheim.json',
        'sicherung' => $basis . '/config/plugins/' . $dir . '.backup.json',
        'datadir'   => $basis . '/data/plugins/' . $dir,
        'logdir'    => $basis . '/log/plugins/' . $dir,
        'log'       => $basis . '/log/plugins/' . $dir . '/einspeisebremse.log',
        'bindir'    => $basis . '/bin/plugins/' . $dir,
    );
    return $p;
}

/* ==================================================================
 * Konfiguration
 * ================================================================== */

/**
 * Die Messquellen - EINMAL, in Anzeigereihenfolge.
 *
 * Diese Liste stand bis 0.9.8 an SECHS Stellen im Programm: beim
 * MQTT-Abo, beim Einlesen der Konfiguration, in der Maengelpruefung,
 * im Prueflauf --probe und zweimal in der Oberflaeche. Eine davon war
 * bereits auseinandergelaufen - das MQTT-Abo kannte den Ersatzzaehler
 * nicht, weshalb ein Ersatzzaehler ueber MQTT nie einen Wert lieferte.
 *
 * Seither stehen sie hier, und die sechs Stellen leiten daraus ab. Eine
 * weitere Quelle ist damit eine Zeile und keine Suche.
 *
 *   bez    Schluessel der Beschriftung in den Sprachdateien
 *   kurz   Klartext fuer den Dienst, der keine Uebersetzung laedt
 *   summe  gesetzt bei den Quellen, die zur ERZEUGUNG addiert werden
 */
function eb_quellenfelder()
{
    return array(
        'q_netz'       => array('bez' => 'QUELLE.NETZ',       'kurz' => 'Netz'),
        'q_netz2'      => array('bez' => 'QUELLE.NETZ2',      'kurz' => 'Netz (Ersatz)'),
        'q_erzeugung'  => array('bez' => 'QUELLE.ERZEUGUNG',  'kurz' => 'Erzeugung',   'summe' => 1),
        'q_erzeugung2' => array('bez' => 'QUELLE.ERZEUGUNG2', 'kurz' => 'Erzeugung 2', 'summe' => 1),
        'q_erzeugung3' => array('bez' => 'QUELLE.ERZEUGUNG3', 'kurz' => 'Erzeugung 3', 'summe' => 1),
        'q_soc'        => array('bez' => 'QUELLE.SOC',        'kurz' => 'Ladestand'),
        'q_lade'       => array('bez' => 'QUELLE.LADE',       'kurz' => 'Ladeleistung'),
    );
}

/** Die Quellen, die zur Erzeugung addiert werden - in ihrer Reihenfolge. */
function eb_erzeugungsfelder()
{
    $r = array();
    foreach (eb_quellenfelder() as $k => $f) {
        if (!empty($f['summe'])) { $r[] = $k; }
    }
    return $r;
}

/** Woher ein einzelner Messwert kommt. */
function eb_quelle_vorgabe()
{
    return array('art' => 'aus', 'adresse' => '', 'pfad' => '', 'faktor' => 1.0, 'invertieren' => 0);
}

function eb_quellarten()
{
    return array(
        'aus'  => 'EB_QUELLE.AUS',
        'mqtt' => 'EB_QUELLE.MQTT',
        'http' => 'EB_QUELLE.HTTP',
        'modbus' => 'EB_QUELLE.MODBUS',
    );
}

function eb_steller_vorgabe()
{
    return array(
        /* 'stilllegen' statt eines 'aktiv': ein fehlendes Feld bedeutet
         * dann "in Betrieb", und bestehende Anlagen behalten nach einem
         * Update ihre Stellglieder. */
        'name' => '', 'stilllegen' => 0, 'art' => 'aus', 'adresse' => '',
        'inhalt' => '', 'einheit' => 'W', 'spitze_w' => 0, 'anteil' => 0,
        /* Abstand in Sekunden, in dem ein MQTT-Stellglied seine Grenze
         * erneut bekommt, solange gedrosselt wird (bin/eb_dienst.php, Block
         * "MQTT-Stellglieder auffrischen"). 0 = aus. Der Stellbefehl geht
         * ohne Retain hinaus; ein Geraet, das neu startet oder sich neu
         * verbindet, bekaeme ihn sonst erst bei der naechsten Aenderung. */
        'auffrisch_s' => 300,
    );
}

function eb_stellarten()
{
    return array(
        'aus'       => 'EB_STELL.AUS',
        'mqtt'      => 'EB_STELL.MQTT',
        'http_get'  => 'EB_STELL.HTTP_GET',
        'http_post' => 'EB_STELL.HTTP_POST',
        'sunspec'   => 'EB_STELL.SUNSPEC',
    );
}

function eb_einheiten()
{
    return array(
        'W'       => 'EB_EINHEIT.W',
        'kW'      => 'EB_EINHEIT.KW',
        'Prozent' => 'EB_EINHEIT.PROZENT',
    );
}

function eb_vorgaben()
{
    $v = array(
        'ein'             => 0,      // die Regelung selbst - aus bis der Mensch ja sagt
        'ziel_w'          => 0,
        /* Zwei weitere Zielwerte und die gewaehlte Stufe. Loxone waehlt
         * ueber den Endpunkt AUS, es gibt keinen Sollwert von aussen: der
         * schlimmste denkbare Fall ist die schaerfste Stufe, die der
         * Betreiber selbst eingetragen hat. */
        'ziel1_w'         => 0,
        'ziel2_w'         => 0,
        'stufe'           => 0,
        'bilanz_ein'      => 1,
        'verlauf_ein'     => 1,
        'totband_w'       => 50,
        'rampe_ab_w'      => 2000,
        'rampe_auf_w'     => 300,
        'drossel_min_w'   => 0,
        'notfall_s'       => 60,
        'notfall_w'       => 0,
        'speicher_zuerst' => 1,
        'soc_max'         => 95,
        'lade_max_w'      => 0,
        'wirkung_s'       => 20,
        /* Wie alt ein Wert der NEBENquellen (Erzeugung, Ladestand,
         * Ladeleistung) hoechstens sein darf. Bis 0.9.4 hatte nur der
         * Netzzaehler eine Altersgrenze; ein retained MQTT-Thema lieferte
         * nach einem Geraeteausfall stundenlang denselben Wert, und fuer
         * den Kern war er frisch. Beim Ladestand ist das unmittelbar
         * gefaehrlich: ein alter Wert von 40 Prozent laesst den Speicher
         * als aufnahmefaehig erscheinen. */
        'quelle_alter_s'  => 300,
        /* Energie-1 C3 (Entscheidung 25): "Speicher extern gefuehrt". Loxone
         * fuehrt die Speicher und meldet ueber haus/energie/aufnahme_w (mit
         * haus/energie/aufnahme_ts), wie viel sie noch aufnehmen; die Bremse
         * wartet dann hoechstens extern_wirkung_s, ob der Ueberschuss
         * verschwindet, bevor sie abregelt. Sie stellt selbst keinen
         * Speicher. Ab Werk aus. 60 s: der Venus E schweigt 7-17 % der Zeit
         * fuer 20-60 s (Regeln/12_geraete.md:420-440), und die Messung (b)
         * der Reaktionszeit am Geraet steht noch aus. Als Hoechstalter des
         * Werts gilt quelle_alter_s, wie fuer jede Nebenquelle. */
        'speicher_extern'  => 0,
        'extern_wirkung_s' => 60,
        /* Energie-1 C4: haus/energie/netz_w und haus/energie/ts senden -
         * nie retained (Messwert und Zeitstempel, Entscheidung 25). Ab Werk aus. */
        'haus_netz_ein'   => 0,
        /* Energie-1 (offener Rest): die Kennung von=einspeisebremse auch an die
         * Wechselrichter-Stellglieder haengen, deren Adresse der Endpunkt eines
         * LoxBerry-Plugins ist (Schreiber-Wache dort; der Speicherweg traegt sie
         * seit 0.9.29 immer). Ab Werk aus: bis hierher gingen diese Adressen
         * unveraendert hinaus, und ob ein Plugin einen Parameter, den es nicht
         * kennt, uebergeht, weiss die Bremse nicht. */
        'steller_von_ein' => 0,
        /* Die Grenze, die beim AUSSCHALTEN der Regelung einmal gestellt
         * wird. Hoch angesetzt, weil "aus" heissen soll: die Anlage darf
         * wieder alles. Eine 0 waere hier die gefaehrlichste Vorgabe von
         * allen - sie schaltete die Anlage beim Ausschalten der Bremse ab. */
        'frei_w'          => 100000,
        'takt'            => 5,
        'q_netz'          => null,
        /* Der Ersatzzaehler. Der ausgefallene Zaehler ist einer der drei
         * Punkte, die das README als Kern benennt - bis 0.9.5 gab es
         * trotzdem nur eine Quelle. Der Ersatz wird gezogen, BEVOR der
         * Notbetrieb greift, und er wird angezeigt: sonst wird aus dem
         * Ersatz unbemerkt der Normalfall. */
        'q_netz2'         => null,
        /* Die uebrigen Quellen kommen aus eb_quellenfelder() - siehe dort,
         * warum diese Liste nur noch an einer Stelle steht. q_netz und
         * q_netz2 bleiben hier stehen, weil ihre Kommentare hierher
         * gehoeren; doppelt gesetzt schadet nichts. */
        'steller'         => array(),
        /* Der Weg zum Speicher. Ohne ihn ist das Ladesoll nur eine Zahl
         * auf dem Bildschirm: der Kern rechnet mit einem Freiheitsgrad,
         * den niemand stellt. Gleiche Form wie ein Stellglied. */
        'sp_steller'      => array(),
        'mqtt_ein'        => 1,
        'mqtt_topic'      => 'einspeisebremse',
        /* Gruppe 3 / MQTT (0.9.37): die beiden Haken der Befehlsbruecke, ab Werk aus (Entwurf eb E6):
         * "Befehle ueber MQTT annehmen" und der zweite Haken "Bremse ueber MQTT steuern" - ohne ihn
         * quittiert die Bruecke einschalten, ausschalten und stufe mit "abgelehnt: zweiter Haken aus". */
        'befehle_mqtt_ein'     => 0,
        'befehle_mqtt_steuern' => 0,
        'schaubild'       => schaubild_vorgaben(),
        'aktionstoken'    => '',
    );
    /* Jede Messquelle bekommt ihren Platz - aus der EINEN Liste. Was oben
     * schon steht, bleibt dort (mitsamt seinem Kommentar); alles Weitere
     * kommt von hier. So kann keine Quelle mehr vergessen werden. */
    foreach (array_keys(eb_quellenfelder()) as $k) {
        if (!array_key_exists($k, $v)) { $v[$k] = null; }
    }
    return eb_ansage_vorgaben() + $v;
}

function eb_json_lesen($pfad)
{
    if (!is_file($pfad)) { return array(); }
    $d = json_decode((string) @file_get_contents($pfad), true);
    return is_array($d) ? $d : array();
}

/**
 * Erst in eine Nebendatei, dann umbenennen.
 *
 * Die Nebendatei traegt Prozessnummer und Zufallsanteil: Dienst und
 * Oberflaeche koennen im selben Augenblick schreiben. json_encode wird
 * geprueft - bei ungueltigem UTF-8 liefert es false, und file_put_contents
 * machte daraus eine LEERE Datei mit Rueckgabe 0, also nicht false. Der
 * Verlust waere als Erfolg gemeldet.
 */
function eb_json_schreiben($pfad, $daten, $rechte = null)
{
    $ordner = dirname($pfad);
    if (!is_dir($ordner) && !@mkdir($ordner, 0775, true) && !is_dir($ordner)) { return false; }
    $json = json_encode($daten, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) { return false; }
    $tmp = $pfad . '.tmp.' . getmypid() . '.' . bin2hex(random_bytes(3));
    $fh = @fopen($tmp, 'c');
    if ($fh === false) { return false; }
    if ($rechte !== null) { @chmod($tmp, $rechte); }
    /* Geschrieben ist erst, was GANZ geschrieben ist. fwrite() liefert bei
     * voller Karte eine kleinere Zahl, nicht false - in WSL gemessen
     * (ulimit -f 1, 28.09.2026): 1024 von 18848 Byte, Rueckgabe true, und
     * rename() ersetzte die heile Datei durch die abgeschnittene. */
    $n = ftruncate($fh, 0) ? fwrite($fh, $json) : false;
    $ok = ($n === strlen($json)) && fflush($fh);
    fclose($fh);
    if (!$ok) { @unlink($tmp); return false; }
    if (!@rename($tmp, $pfad)) { @unlink($tmp); return false; }
    return true;
}

/**
 * Eine Modbus-Adresse zerlegen. Rueckgabe: array oder null.
 *
 * Form:  IP[:Port]/Geraeteadresse/Register/Typ[/Funktionscode]
 * Beispiel: 192.0.2.40:502/1/52/float32/4
 *
 * ES WIRD NICHTS ZURECHTGEBOGEN. Was nicht auf das Muster passt, ergibt
 * null, und der Reiter Test sagt es. Ein halb verstandener Registerwert
 * ist schlimmer als gar keiner: er sieht aus wie ein Messwert.
 */
function eb_modbus_zerlegen($adresse)
{
    $m = array();
    $muster = '#^([0-9A-Za-z\.\-]+)(?::([0-9]{1,5}))?/([0-9]{1,3})/([0-9]{1,5})'
            . '/(float32|int32|uint32|int16|uint16)(?:/([34]))?$#';
    if (!preg_match($muster, trim((string) $adresse), $t)) { return null; }
    $port = ($t[2] === '' || !isset($t[2])) ? 502 : (int) $t[2];
    if ($port < 1 || $port > 65535) { return null; }
    $id = (int) $t[3];
    if ($id < 0 || $id > 247) { return null; }
    /* Ein Register hat 16 Bit Adresse. 70000 wurde bis 0.9.25 still zu
     * 4464 (pack('n')) - ein fremdes Register, gelesen wie ein Messwert. */
    $worte = (strpos($t[5], '32') !== false) ? 2 : 1;
    if ((int) $t[4] + $worte - 1 > 65535) { return null; }
    return array(
        'host' => $t[1], 'port' => $port, 'id' => $id,
        'reg' => (int) $t[4], 'typ' => $t[5],
        'fc' => (isset($t[6]) && $t[6] !== '') ? (int) $t[6] : 4,
    );
}

function eb_quelle_richten($q)
{
    $g = is_array($q) ? $q : array();
    $g += eb_quelle_vorgabe();
    $arten = eb_quellarten();
    if (!isset($arten[$g['art']])) { $g['art'] = 'aus'; }
    $g['adresse'] = trim((string) $g['adresse']);
    $g['pfad'] = trim((string) $g['pfad']);
    $g['faktor'] = eb_zahl($g['faktor'], 1.0);
    if ($g['faktor'] == 0.0) { $g['faktor'] = 1.0; }
    $g['invertieren'] = empty($g['invertieren']) ? 0 : 1;
    return $g;
}

/**
 * Der zuerst festgestellte Zustand der Konfiguration, fuer die Dauer des
 * Prozesses gehalten.
 *
 * Ein geheilter Schaden ist kein Nicht-Schaden. Der erste Aufruf von
 * eb_config() stellt die Datei aus der Zweitschrift wieder her; der
 * zweite - den der Reiter Test macht - saehe eine heile Datei und meldete
 * "in Ordnung". Der Bediener erfuehre nie, dass etwas war. Deshalb wird
 * der ERSTE Befund gemerkt und von einem spaeteren "ok" nicht
 * ueberschrieben.
 *
 * Zustaende: ok, leer, aus der Zweitschrift, kaputt, kaputt ohne Zweitschrift
 */
function eb_config_lage($setzen = null)
{
    static $lage = 'ok';
    static $fest = false;
    if ($setzen !== null && !$fest) { $lage = (string) $setzen; $fest = true; }
    return $lage;
}

/**
 * Eine Meldung genau einmal je Merker schreiben.
 *
 * Der Dienst laeuft im Fuenfsekundentakt. Ohne diese Bremse stuenden
 * 17280 gleichlautende Zeilen am Tag im Protokoll, und das Protokoll
 * liegt auf einer Ramdisk.
 */
function eb_log_wenn_neu($merker, $text)
{
    $p = eb_paths();
    $f = $p['datadir'] . '/.meld_' . preg_replace('/[^a-z0-9_]/', '', (string) $merker);
    if (is_file($f)) { return false; }
    if (!is_dir($p['datadir'])) { @mkdir($p['datadir'], 0775, true); }
    @file_put_contents($f, (string) time());
    eb_log($text);
    return true;
}

/**
 * Die Konfiguration lesen.
 *
 * $erzeugen = false heisst: NUR lesen. Kein mkdir, kein Zurueckschreiben,
 * keine Protokollzeile. Der unangemeldete Endpunkt ruft so - er hat sich
 * noch nicht ausgewiesen, und was er anlegte, legte ein Fremder an.
 *
 * Gesund ist die Konfiguration NICHT daran zu erkennen, dass sie nicht
 * leer ist. Eine halb geschriebene Datei - Stromausfall, volle Ramdisk -
 * ist weder leer noch "{}"; genau fuer sie gibt es die Zweitschrift.
 * Erkannt wird sie am INHALT: gueltiges JSON UND das Merkmal, das nur
 * eine echte Konfiguration traegt.
 */
function eb_config($erzeugen = true)
{
    $p = eb_paths();
    $roh = is_file($p['config']) ? trim((string) @file_get_contents($p['config'])) : '';
    $daten = ($roh === '' || $roh === '{}') ? null : json_decode($roh, true);
    $leer = ($roh === '' || $roh === '{}');
    $heil = is_array($daten) && array_key_exists('aktionstoken', $daten);
    $kaputt = (!$leer && !$heil);

    if ($kaputt) { eb_config_lage('kaputt'); }
    elseif ($leer && $roh !== '') { eb_config_lage('leer'); }

    if (!$heil) {
        /* Lesen, PRUEFEN, hoechstens einmal zurueckschreiben, einmal melden. */
        $sroh = is_file($p['sicherung'])
            ? trim((string) @file_get_contents($p['sicherung'])) : '';
        $sd = $sroh === '' ? null : json_decode($sroh, true);
        if (is_array($sd) && array_key_exists('aktionstoken', $sd)) {
            $daten = $sd;
            eb_config_lage('aus der Zweitschrift');
            if ($erzeugen) {
                /* Die beschaedigte Datei bleibt als Beleg liegen - einmal. */
                if ($kaputt && !is_file($p['config'] . '.kaputt')) {
                    @copy($p['config'], $p['config'] . '.kaputt');
                    @chmod($p['config'] . '.kaputt', 0600);
                }
                @mkdir($p['configdir'], 0775, true);
                if (eb_json_schreiben($p['config'], $sd, 0600)) {
                    eb_log_wenn_neu('konfig_geheilt',
                        'Die Konfiguration war ' . ($kaputt ? 'beschaedigt' : 'leer')
                        . ' und wurde aus der Zweitschrift wiederhergestellt.');
                }
            }
        } elseif ($kaputt) {
            eb_config_lage('kaputt ohne Zweitschrift');
            if ($erzeugen) {
                eb_log_wenn_neu('konfig_kaputt',
                    'Die Konfiguration ist unlesbar und es gibt keine brauchbare '
                    . 'Zweitschrift. Es gelten die Werkseinstellungen.');
            }
        }
    }
    if (!is_array($daten)) { $daten = array(); }
    $cfg = array_merge(eb_vorgaben(), $daten);

    foreach (array_keys(eb_quellenfelder()) as $k) {
        $cfg[$k] = eb_quelle_richten($cfg[$k]);
    }

    if (!is_array($cfg['steller'])) { $cfg['steller'] = array(); }
    $sa = eb_stellarten();
    $eh = eb_einheiten();
    for ($i = 0; $i < EB_STELLER; $i++) {
        $s = isset($cfg['steller'][$i]) && is_array($cfg['steller'][$i]) ? $cfg['steller'][$i] : array();
        $s += eb_steller_vorgabe();
        $s['name'] = trim((string) $s['name']);
        if (!isset($sa[$s['art']])) { $s['art'] = 'aus'; }
        if (!isset($eh[$s['einheit']])) { $s['einheit'] = 'W'; }
        $s['stilllegen'] = empty($s['stilllegen']) ? 0 : 1;
        unset($s['aktiv']);
        $s['spitze_w'] = max(0, min(1000000, (int) eb_zahl($s['spitze_w'], 0)));
        $s['anteil'] = max(0, min(100, (int) eb_zahl($s['anteil'], 0)));
        /* 1 bis 9 Sekunden werden 10: manche Adapter schreiben jede Grenze
         * in ihren Flash, und ein Takt von wenigen Sekunden verbraucht ihn
         * in Wochen. */
        $a = max(0, min(86400, (int) eb_zahl($s['auffrisch_s'], 300)));
        $s['auffrisch_s'] = ($a > 0 && $a < 10) ? 10 : $a;
        $cfg['steller'][$i] = $s;
    }

    /* Der Speicher-Stelleintrag wird genauso gerichtet wie ein Stellglied. */
    $sp = is_array($cfg['sp_steller']) ? $cfg['sp_steller'] : array();
    $sp += eb_steller_vorgabe();
    $sp['name'] = trim((string) $sp['name']);
    if (!isset($sa[$sp['art']])) { $sp['art'] = 'aus'; }
    if (!isset($eh[$sp['einheit']])) { $sp['einheit'] = 'W'; }
    $sp['spitze_w'] = max(0, min(1000000, (int) eb_zahl($sp['spitze_w'], 0)));
    $sp['anteil'] = 0;
    $sp['stilllegen'] = empty($sp['stilllegen']) ? 0 : 1;
    unset($sp['aktiv']);
    $cfg['sp_steller'] = $sp;

    $cfg['ein'] = empty($cfg['ein']) ? 0 : 1;
    $cfg['speicher_zuerst'] = empty($cfg['speicher_zuerst']) ? 0 : 1;
    $cfg['speicher_extern'] = empty($cfg['speicher_extern']) ? 0 : 1;
    $cfg['haus_netz_ein'] = empty($cfg['haus_netz_ein']) ? 0 : 1;
    $cfg['steller_von_ein'] = empty($cfg['steller_von_ein']) ? 0 : 1;
    $cfg['mqtt_ein'] = empty($cfg['mqtt_ein']) ? 0 : 1;
    $cfg['befehle_mqtt_ein'] = empty($cfg['befehle_mqtt_ein']) ? 0 : 1;
    $cfg['befehle_mqtt_steuern'] = empty($cfg['befehle_mqtt_steuern']) ? 0 : 1;
    $cfg['bilanz_ein'] = empty($cfg['bilanz_ein']) ? 0 : 1;
    $cfg['verlauf_ein'] = empty($cfg['verlauf_ein']) ? 0 : 1;
    $cfg['stufe'] = max(0, min(2, (int) eb_zahl($cfg['stufe'], 0)));
    foreach (array('ziel_w' => array(0, 1000000), 'ziel1_w' => array(0, 1000000),
                   'ziel2_w' => array(0, 1000000), 'totband_w' => array(0, 10000),
                   'rampe_ab_w' => array(10, 1000000), 'rampe_auf_w' => array(10, 1000000),
                   'drossel_min_w' => array(0, 1000000), 'notfall_s' => array(5, 3600),
                   'notfall_w' => array(0, 1000000), 'soc_max' => array(10, 100),
                   'lade_max_w' => array(0, 1000000), 'wirkung_s' => array(5, 600), 'frei_w' => array(0, 1000000),
                   'quelle_alter_s' => array(10, 86400), 'extern_wirkung_s' => array(5, 600),
                   'takt' => array(2, 300)) as $k => $gr) {
        /* Der Ersatzwert kommt aus DERSELBEN Quelle wie der Schluessel.
         * Frueher stand hier $gr[0], also die untere Bereichsgrenze -
         * ein unlesbares frei_w wurde damit 0 statt 100000, und eine 0
         * dort schaltet die Anlage beim Ausschalten der Bremse ab.
         * Nur ein FEHLENDER Schluessel bekam die richtige Vorgabe. */
        $vg = eb_vorgaben();
        $ers = isset($vg[$k]) ? $vg[$k] : $gr[0];
        $war = $cfg[$k];
        $cfg[$k] = (int) max($gr[0], min($gr[1], eb_zahl($cfg[$k], $ers)));
        if (!is_numeric($war) && $war !== null) { eb_config_lage('unlesbarer Wert'); }
    }
    $t = preg_replace('#[^A-Za-z0-9_/\-]#', '', (string) $cfg['mqtt_topic']);
    $cfg['mqtt_topic'] = trim($t, '/') !== '' ? trim($t, '/') : 'einspeisebremse';
    return $cfg;
}

function eb_config_speichern($cfg, $lade_behalten = true)
{
    $p = eb_paths();
    /* 0.9.51 (Lade-Beanstandungen, Regeln/05, Entscheidung des Hausherrn "Dateiwert behalten"): ein beim Laden
     * beanstandetes Feld, das der neue Stand nicht geaendert hat, behaelt seinen gespeicherten Wert. Nicht beim
     * Zurueckspielen, beim Vervollstaendigen (schreibt Dateiwerte) und beim Knopf "Angezeigte Werte uebernehmen". */
    if ($lade_behalten && is_array($cfg)) { $cfg = eb_lade_behalten($cfg); }
    if (!eb_json_schreiben($p['config'], $cfg, 0600)) { return false; }
    /* Die Zweitschrift wird NUR fortgeschrieben, wenn der Stand, der
     * gerade geschrieben wurde, das Merkmal traegt - und nicht, solange
     * die Konfiguration in diesem Prozess als beschaedigt gilt. Sonst
     * kopiert der erste Seitenaufruf nach einem Schaden die
     * Werkseinstellung ueber die letzte heile Sicherung. */
    $lage = eb_config_lage();
    if (trim((string) (isset($cfg['aktionstoken']) ? $cfg['aktionstoken'] : '')) === ''
        || $lage === 'kaputt' || $lage === 'kaputt ohne Zweitschrift') {
        return true;
    }
    /* Die Zweitschrift nur aus einem Stand, der sich zuruecklesen laesst
     * und das Merkmal wirklich traegt. Bis 0.9.25 kopierte copy() die
     * gerade geschriebene Datei ungeprueft - bei voller Karte war danach
     * auch die Zweitschrift abgeschnitten (WSL, 28.09.2026). Geschrieben
     * wird sie wie das Original: Rechte vor dem Inhalt, ueber eine
     * Zwischendatei. */
    $zurueck = json_decode((string) @file_get_contents($p['config']), true);
    if (!is_array($zurueck) || !isset($zurueck['aktionstoken'])
        || (string) $zurueck['aktionstoken'] !== (string) $cfg['aktionstoken']) {
        return false;
    }
    eb_json_schreiben($p['sicherung'], $zurueck, 0600);
    return true;
}

/**
 * Fehlende Schluessel EINMAL mit ihrer Vorgabe in die Datei schreiben.
 *
 * Regeln/05: die Konfiguration wird vervollstaendigt, nicht nur beim
 * Lesen ergaenzt - beim Speichern (eb_config_speichern schreibt den
 * vollen Satz) und beim Dienststart (hier). Nur an einer heilen Datei:
 * eine leere oder kaputte heilt eb_config() aus der Zweitschrift, und
 * ein unlesbarer Wert soll im Reiter Test gesehen und nicht beim Start
 * still durch die Vorgabe ersetzt werden. Fremde Schluessel bleiben
 * stehen. Rueckgabe: die ergaenzten Schluessel.
 */
/* ==================================================================
 * Lade-Beanstandungen (0.9.51; Regeln/05, Sicherungsmodul 1.3.0)
 *
 * eb_config() bringt eine von Hand verbogene Datei fuer den Betrieb in ihre Grenzen (art -> 'aus', Faktor, Grenzen,
 * Thema). Das bleibt - aber jede solche Ersetzung wird gemeldet (Reiter Test rot, Seite gelb, einmal ins Protokoll) und
 * nie in die Datei zurueckgeschrieben.
 * ================================================================== */

/** Die rohen Werte der Konfigurationsdatei (ohne jede Normierung), null = keine lesbare Datei. Schreibt nichts. */
function eb_lade_roh()
{
    $p = eb_paths();
    clearstatcache(true, $p['config']);
    $roh = is_file($p['config']) ? trim((string) @file_get_contents($p['config'])) : '';
    $d = ($roh !== '' && $roh[0] === '{') ? json_decode($roh, true) : null;
    return is_array($d) ? $d : null;
}

/** Die Beschreibung fuer die Lade-Beanstandungen; geheim sind die Sprechtoken (aktionstoken immer). $maskiert = false
 *  fuer Tabelle und Meldungen (die Seite maskiert bei der Ausgabe). */
function eb_lade_b($maskiert = true)
{
    $b = eb_sicherung_beschreibung();
    $b['geheim'] = array_map(function ($n) { return 'tts.' . $n; }, ansage_geheim());
    $b['e'] = $maskiert ? 'eb_e' : function ($s) { return (string) $s; };
    return $b;
}

/** Der verwendete Stand mit dem Sprachblock, wie er im Betrieb gilt (ein ungueltiger als 'aus'). */
function eb_lade_verwendet($cfg = null)
{
    if (!is_array($cfg)) { $cfg = eb_config(false); }
    if (is_array($cfg) && array_key_exists('tts', $cfg)) { $cfg['tts'] = eb_tts($cfg); }
    return $cfg;
}

/** Die Lade-Beanstandungen: rohe Dateiwerte gegen den verwendeten Stand ($cfg, sonst eb_config(false)). */
function eb_lade_beanstandungen($cfg = null, $maskiert = true)
{
    $d = eb_lade_roh();
    if ($d === null) { return array(); }
    return sicherung_lade_beanstandungen(eb_lade_b($maskiert), $d, eb_lade_verwendet($cfg));
}

/** Vor dem Schreiben: jedes beanstandete Feld, das $cfg nicht geaendert hat, bekommt seinen Dateiwert zurueck. */
function eb_lade_behalten(array $cfg)
{
    $d = eb_lade_roh();
    if ($d === null) { return $cfg; }
    $v = eb_lade_verwendet();
    list($cfg, ) = sicherung_lade_behalten($cfg, $d, $v, sicherung_lade_beanstandungen(eb_lade_b(false), $d, $v));
    return $cfg;
}

/** Dienst (bin/eb_dienst.php): fehlende Einstellungen eintragen, dann die Lade-Beanstandungen einmal melden. */
function eb_dienst_pflege()
{
    $r = eb_config_vervollstaendigen();
    eb_lade_melden(eb_lade_beanstandungen());     // Kennung D
    return $r;
}

/** Einmal je Aenderung ins Protokoll (nur Namen und Gruende, nie Werte). */
function eb_lade_melden(array $beanst)
{
    $d = eb_paths()['datadir'];
    if ($d === '' || (!is_dir($d) && !@mkdir($d, 0775, true))) { return; }
    if (sicherung_lade_melden_faellig($beanst, $d . '/lade_beanstandungen.merk')) {
        eb_log(sicherung_lade_protokollzeile($beanst));
    }
}

function eb_config_vervollstaendigen()
{
    $p = eb_paths();
    $roh = is_file($p['config']) ? trim((string) @file_get_contents($p['config'])) : '';
    $daten = $roh === '' ? null : json_decode($roh, true);
    if (!is_array($daten) || !array_key_exists('aktionstoken', $daten)) { return array(); }
    $fehlt = array_keys(array_diff_key(eb_vorgaben(), $daten));
    /* Auch die Felder INNERHALB eines Stellglieds: ein neues Feld (so
     * auffrisch_s) fehlte sonst in jeder bestehenden Datei, und nur
     * eb_config() wuesste die Vorgabe. */
    if (isset($daten['steller']) && is_array($daten['steller'])) {
        foreach ($daten['steller'] as $i => $st) {
            if (!is_array($st)) { continue; }
            foreach (array_keys(array_diff_key(eb_steller_vorgabe(), $st)) as $uk) {
                $fehlt[] = 'steller[' . $i . '].' . $uk;
            }
        }
    }
    if (!$fehlt) { return array(); }
    if (!is_dir($p['datadir'])) { @mkdir($p['datadir'], 0775, true); }
    $fp = @fopen($p['datadir'] . '/config.lock', 'c+');
    if ($fp === false || !@flock($fp, LOCK_EX)) {
        if ($fp !== false) { fclose($fp); }
        return array();
    }
    $cfg = eb_config();
    /* 0.9.51 (Lade-Beanstandungen, Regeln/05 "Vervollstaendigen, Bauform Docker NG"): geschrieben werden die WERTE AUS
     * DER DATEI plus die fehlenden Schluessel (oben der Wert nach der Lese-Regel von eb_config(), je Stellglied die
     * Vorgabe); bis 0.9.50 die ganze normierte Konfiguration (ein ungueltiges art wurde 'aus' - festgeschrieben). */
    $eb_neu = $daten;
    foreach (array_keys(array_diff_key(eb_vorgaben(), $eb_neu)) as $eb_vk) {
        $eb_neu[$eb_vk] = array_key_exists($eb_vk, $cfg) ? $cfg[$eb_vk] : eb_vorgaben()[$eb_vk];
    }
    if (isset($eb_neu['steller']) && is_array($eb_neu['steller'])) {
        foreach ($eb_neu['steller'] as $eb_vi => $eb_vs) {
            if (is_array($eb_vs)) { $eb_neu['steller'][$eb_vi] = $eb_vs + eb_steller_vorgabe(); }
        }
    }
    $ok = (eb_config_lage() === 'ok') && eb_config_speichern($eb_neu, false);
    @flock($fp, LOCK_UN);
    fclose($fp);
    if (!$ok) { return array(); }
    eb_log('Konfiguration vervollstaendigt, mit Vorgabe eingetragen: ' . implode(', ', $fehlt));
    return $fehlt;
}

/**
 * EIN Feld der Konfiguration aendern, unter Sperre.
 *
 * Der Endpunkt und die Oberflaeche schreiben dieselbe Datei. Ohne Sperre
 * liest der Endpunkt den Stand VOR dem Speichern des Bedieners, setzt
 * sein eines Feld und schreibt alles zurueck - die eben gespeicherten
 * Einstellungen waeren fort, und die Oberflaeche haette "gespeichert"
 * gemeldet. eb_json_schreiben() ist je Schreibvorgang unteilbar, das
 * genuegt hier nicht: unteilbar sein muss Lesen-Aendern-Schreiben.
 */
function eb_config_feld_setzen($schluessel, $wert)
{
    $p = eb_paths();
    if (!is_dir($p['datadir'])) { @mkdir($p['datadir'], 0775, true); }
    $fp = @fopen($p['datadir'] . '/config.lock', 'c+');
    if ($fp === false) {
        $cfg = eb_config();
        $cfg[$schluessel] = $wert;
        return eb_config_speichern($cfg);
    }
    $ok = false;
    if (@flock($fp, LOCK_EX)) {
        $cfg = eb_config();
        $cfg[$schluessel] = $wert;
        $ok = eb_config_speichern($cfg);
        @flock($fp, LOCK_UN);
    }
    fclose($fp);
    return $ok;
}

/**
 * Fertige Vorbelegungen fuer die Messquellen.
 *
 * JEDES Feld hier ist an einem echten Geraet gemessen. Was nicht gemessen
 * ist, steht nicht drin - lieber ein leeres Feld als ein geratener Pfad,
 * der aussieht, als haette ihn jemand nachgesehen.
 *
 * %s in der Adresse wird durch die Angabe des Benutzers ersetzt (IP oder
 * Themen-Praefix). 'invertieren' folgt der Hausregel plus = Bezug.
 */
function eb_quellvorlagen()
{
    return array(
        'hand' => array(
            'bez' => 'VORLAGE.HAND', 'hinweis' => 'VORLAGE.HAND_HINWEIS',
            'feld' => '', 'vorgabe' => '', 'quellen' => array(),
        ),
        /* Gemessen am 19.08.2026 an den Themen einer laufenden Anlage.
         * OBIS 16.7.0 ist die momentane Summenwirkleistung. OB DIESER
         * ZAEHLER DAS VORZEICHEN FUEHRT, ist damit noch nicht belegt -
         * deshalb steht es im Hinweis und nicht als stille Annahme. */
        'smartmeter' => array(
            'bez' => 'VORLAGE.SMARTMETER', 'hinweis' => 'VORLAGE.SMARTMETER_HINWEIS',
            'feld' => 'VORLAGE.F_PRAEFIX', 'vorgabe' => 'smartmeter/0047',
            'quellen' => array(
                'q_netz' => array('art' => 'mqtt', 'adresse' => '%s/Total_Power_OBIS_16.7.0',
                                  'pfad' => '', 'faktor' => 1.0, 'invertieren' => 0),
            ),
        ),
        /* Gemessen am 19.08.2026, 00:23 Uhr, an einem Symo Hybrid:
         *   P_Grid  -0.51   P_PV 0.887   P_Akku 726.9   P_Load -693.49   SOC 57
         * Nachts, PV praktisch null, Haus zieht 693 W, der Speicher liefert
         * 727 W. Daraus folgt belegt: P_Akku POSITIV heisst ENTLADEN, also
         * wird die Ladeleistung umgedreht. P_Grid folgt bereits der
         * Hausregel (plus = Bezug) und wird NICHT umgedreht. */
        /* Register 52, Funktionscode 4, Wert in Watt - belegt aus der
         * Loxone-Vorlage MB_Eastron SDM630-TCP.xml, Kanal
         * "027 - Total system power": ModbusAddress 52, ModbusCmd 4,
         * Anzeige in kW mit SourceValHigh 1000, also liefert das Register
         * Watt. Ob es vorzeichenbehaftet ist, steht dort nicht - deshalb
         * der Hinweis statt einer stillen Annahme. */
        'eastron' => array(
            'bez' => 'VORLAGE.EASTRON', 'hinweis' => 'VORLAGE.EASTRON_HINWEIS',
            'feld' => 'VORLAGE.F_IP', 'vorgabe' => '192.0.2.40',
            'quellen' => array(
                'q_netz' => array('art' => 'modbus', 'adresse' => '%s:502/1/52/float32/4',
                                  'pfad' => '', 'faktor' => 1.0, 'invertieren' => 0),
            ),
        ),
        'fronius' => array(
            'bez' => 'VORLAGE.FRONIUS', 'hinweis' => 'VORLAGE.FRONIUS_HINWEIS',
            'feld' => 'VORLAGE.F_IP', 'vorgabe' => '192.0.2.31',
            'quellen' => array(
                'q_netz' => array('art' => 'http',
                    'adresse' => 'http://%s/solar_api/v1/GetPowerFlowRealtimeData.fcgi',
                    'pfad' => 'Body.Data.Site.P_Grid', 'faktor' => 1.0, 'invertieren' => 0),
                'q_erzeugung' => array('art' => 'http',
                    'adresse' => 'http://%s/solar_api/v1/GetPowerFlowRealtimeData.fcgi',
                    'pfad' => 'Body.Data.Site.P_PV', 'faktor' => 1.0, 'invertieren' => 0),
                'q_soc' => array('art' => 'http',
                    'adresse' => 'http://%s/solar_api/v1/GetPowerFlowRealtimeData.fcgi',
                    'pfad' => 'Body.Data.Inverters.1.SOC', 'faktor' => 1.0, 'invertieren' => 0),
                'q_lade' => array('art' => 'http',
                    'adresse' => 'http://%s/solar_api/v1/GetPowerFlowRealtimeData.fcgi',
                    'pfad' => 'Body.Data.Site.P_Akku', 'faktor' => 1.0, 'invertieren' => 1),
            ),
        ),
        /* Alles hier ist am 19.08.2026 an einem Symo Hybrid GEMESSEN,
         * nichts aus einer Handbuchtabelle abgezaehlt.
         *
         * Adressregel des Geraets: Draht = Startadresse(Handbuch) + Offset
         * - 1. Die Modelle liegen NICHT an festen Adressen, sondern in
         * einer Kette; die Zahlen unten gelten fuer einen Symo Hybrid mit
         * Gleitkomma-Einstellung ("float", Modell 113). Steht ein Geraet
         * auf "int+SF", verschiebt sich alles um zehn Register - dann
         * zeigt der Reiter Test mit --sunspec die richtige Kette.
         *
         * NETZ, Draht 40097, Geraeteadresse 240: der Zaehler haengt am
         * Datamanager und wird ueber dessen Gateway erreicht, deshalb 240
         * und nicht 1. Belegt durch Gegenprobe gegen die Solar API: bei
         * 180,79 W Bezug meldeten beide dieselbe Zahl mit demselben
         * Vorzeichen. Also plus = Bezug, NICHT umdrehen.
         *
         * ERZEUGUNG, Draht 40091, Geraeteadresse 1: das ist die
         * WECHSELRICHTER-AUSGANGSLEISTUNG aus Modell 113, NICHT die
         * PV-Erzeugung. Beim Hybrid steckt die Entladung des Speichers
         * mit darin. Am 19.08.2026 nachts gemessen: Modbus 763 W,
         * waehrend die Solar API P_PV mit 2,15 W und P_Akku mit 799,6 W
         * meldete - die 763 W kamen also fast vollstaendig aus dem
         * Speicher. Wer nachts "Erzeugung 700 W" liest, sieht keinen
         * Fehler, sondern den Speicher.
         *
         * Und es ist trotzdem der RICHTIGE Wert fuer dieses Plugin: der
         * Kern rechnet die neue Grenze als "Erzeugung minus Ueberschuss"
         * (eb_regeln), und die Grenze wirkt ueber WMaxLimPct auf genau
         * diese Ausgangsleistung. Beides muss dieselbe Groesse sein.
         * P_PV waere die DC-Seite und damit die falsche.
         *
         * LADESTAND, Draht 40321, Geraeteadresse 1: ChaState aus Modell
         * 124, Rohwert mit Faktor -2, also mal 0,01. Belegt gegen die
         * Solar API: 37 zu 37 und 38 zu 38.
         *
         * LADELEISTUNG bleibt bei der Solar API. SunSpec fuehrt in Modell
         * 124 KEIN Register fuer die Lade- oder Entladeleistung - es gibt
         * dort schlicht nichts zu lesen. Eine gemischte Vorlage ist
         * ehrlicher als ein erfundenes Register. P_Akku ist beim ENTLADEN
         * positiv und wird deshalb umgedreht. */
        'fronius_modbus' => array(
            'bez' => 'VORLAGE.FRONIUS_MODBUS', 'hinweis' => 'VORLAGE.FRONIUS_MODBUS_HINWEIS',
            'feld' => 'VORLAGE.F_IP', 'vorgabe' => '192.0.2.31',
            'quellen' => array(
                'q_netz' => array('art' => 'modbus', 'adresse' => '%s:502/240/40097/float32/3',
                                  'pfad' => '', 'faktor' => 1.0, 'invertieren' => 0),
                'q_erzeugung' => array('art' => 'modbus', 'adresse' => '%s:502/1/40091/float32/3',
                                       'pfad' => '', 'faktor' => 1.0, 'invertieren' => 0),
                'q_soc' => array('art' => 'modbus', 'adresse' => '%s:502/1/40321/uint16/3',
                                 'pfad' => '', 'faktor' => 0.01, 'invertieren' => 0),
                'q_lade' => array('art' => 'http',
                    'adresse' => 'http://%s/solar_api/v1/GetPowerFlowRealtimeData.fcgi',
                    'pfad' => 'Body.Data.Site.P_Akku', 'faktor' => 1.0, 'invertieren' => 1),
            ),
        ),
        /* Der ZWEITE Wechselrichter - eine eigene Vorlage, kein zweites
         * Feld in der ersten.
         *
         * Der Grund steht in der Mechanik des Vorlagenwerks: es setzt EINE
         * Angabe des Anwenders in alle Adressen ein. Beim zweiten Geraet
         * unterscheiden sich aber ZWEI Dinge - die Adresse des
         * Datamanagers UND die Geraeteadresse dahinter. Am 19.08.2026
         * an zwei Fronius-Wechselrichtern gemessen: sie hingen an
         * VERSCHIEDENEN Datamanagern, der Hybrid unter Geraeteadresse 1,
         * der Symo 8.2 unter 2.
         *
         * Deshalb fragt diese Vorlage nicht nach der IP, sondern nach
         * "Host:Port/Geraeteadresse" - genau dem Stueck, das sich
         * unterscheidet. Das ist eine Handvoll Zeichen mehr zu tippen und
         * dafuer nichts geraten. Wer nur eine IP eintraegt, bekommt eine
         * Adresse, die nicht auf das Muster passt, und der Reiter Test
         * sagt es - statt still das falsche Geraet zu lesen.
         *
         * Register 40091 ist dasselbe wie beim ersten Geraet: die
         * Ausgangsleistung aus Inverter Model 113. Sie wird zur ersten
         * Erzeugung ADDIERT. */
        'fronius_modbus_zweiter' => array(
            'bez' => 'VORLAGE.FRONIUS_MODBUS_ZWEITER',
            'hinweis' => 'VORLAGE.FRONIUS_MODBUS_ZWEITER_HINWEIS',
            'feld' => 'VORLAGE.F_GERAET', 'vorgabe' => '192.0.2.30:502/2',
            'quellen' => array(
                'q_erzeugung2' => array('art' => 'modbus', 'adresse' => '%s/40091/float32/3',
                                        'pfad' => '', 'faktor' => 1.0, 'invertieren' => 0),
            ),
        ),
    );
}

/**
 * Die erlaubte Einspeisung der gewaehlten Stufe.
 *
 * Stufe 0 ist der Wert, der schon immer 'ziel_w' hiess; 1 und 2 sind
 * zusaetzlich eintragbar. Aus Loxone laesst sich nur die STUFE waehlen,
 * nie ein Wert: das Wortzeichen steht offen in der Adresse, und wer damit
 * eine Zahl setzen koennte, koennte die Anlage abschalten. Eine Stufe
 * dagegen fuehrt hoechstens zu dem, was der Betreiber selbst eingetragen
 * hat - im schlimmsten Fall zur schaerfsten der drei.
 */
function eb_ziel_w($cfg)
{
    $stufe = max(0, min(2, (int) eb_zahl(isset($cfg['stufe']) ? $cfg['stufe'] : 0, 0)));
    $schluessel = array(0 => 'ziel_w', 1 => 'ziel1_w', 2 => 'ziel2_w');
    $k = $schluessel[$stufe];
    return max(0.0, eb_zahl(isset($cfg[$k]) ? $cfg[$k] : 0, 0.0));
}

/**
 * Die Adresse, unter der der Miniserver den LoxBerry erreicht - oder ''.
 *
 * eb_endpunkt() nimmt den Namen, unter dem der ANWENDER gerade diese Seite
 * aufgerufen hat. Wer die Oberflaeche ueber localhost oeffnet, laedt eine
 * Vorlage herunter, die im Miniserver auf ihn selbst zeigt. Diese Funktion
 * sagt, ob das gerade droht.
 */
function eb_adresse_zweifelhaft()
{
    $host = isset($_SERVER['HTTP_HOST']) ? strtolower((string) $_SERVER['HTTP_HOST']) : '';
    $ohne_port = preg_replace('/:\\d+$/', '', $host);
    return in_array($ohne_port, array('localhost', '127.0.0.1', '::1', 'loxberry.local'), true)
           || $ohne_port === '';
}

/** Die eigene Adresse im Netz, soweit das SDK sie kennt. */
function eb_lan_adresse()
{
    /* Nicht in der Attrappe vorhanden heisst nicht "gibt es nicht" - deshalb
     * abgesichert und nicht vorausgesetzt. Vier Linien des Bestands benutzen
     * dieselbe Funktion. */
    if (class_exists('LBSystem', false) && method_exists('LBSystem', 'get_localip')) {
        $ip = trim((string) @LBSystem::get_localip());
        if ($ip !== '') { return $ip; }
    }
    return '';
}

/* ==================================================================
 * Bilanz und Verlauf
 *
 * WAS HIER NICHT STEHT, UND WARUM: eine Kilowattstundenzahl fuer den
 * entgangenen Ertrag. Sie waere erfunden. Um sie zu bilden, muesste
 * bekannt sein, was die Anlage OHNE Grenze geliefert haette - und das
 * weiss niemand, denn sie hat es nicht geliefert. Gezaehlt wird deshalb
 * nur, was gemessen ist, plus die DAUER der Abregelung. Eine Zahl, die
 * niemand gemessen hat, darf nicht aussehen wie eine, die jemand gemessen
 * hat.
 * ================================================================== */

function eb_bilanz() { return eb_json_lesen(eb_paths()['datadir'] . '/bilanz.json'); }

/** Ein leerer Zaehlersatz. Alles in Wattsekunden, erst die Anzeige rechnet um. */
function eb_bilanz_leer()
{
    return array('erzeugt_ws' => 0.0, 'eingespeist_ws' => 0.0, 'bezogen_ws' => 0.0,
                 'speicher_ws' => 0.0, 'gedrosselt_s' => 0.0,
                 'erzeugt_gemessen' => 0, 'speicher_gemessen' => 0);
}

function eb_kwh($ws) { return eb_zahl($ws, 0.0) / 3600000.0; }

function eb_verlauf() { return eb_json_lesen(eb_paths()['datadir'] . '/verlauf.json'); }

/**
 * Der Verlauf als SVG - ohne fremde Bibliothek und ohne Skript.
 *
 * Drei Linien: Zaehlerwert, gestellte Grenze, Ladesoll. Die Nulllinie ist
 * beschriftet, denn beim Zaehlerwert ist das Vorzeichen die halbe Aussage.
 */
function eb_verlauf_svg($breite = 940, $hoehe = 200)
{
    $v = eb_verlauf();
    $p = isset($v['punkte']) && is_array($v['punkte']) ? $v['punkte'] : array();
    if (count($p) < 2) { return ''; }
    $min = 0.0; $max = 0.0;
    foreach ($p as $e) {
        foreach (array(1, 2, 3) as $i) {
            if (!isset($e[$i]) || $e[$i] === null) { continue; }
            $w = eb_zahl($e[$i], 0.0);
            if ($w < $min) { $min = $w; }
            if ($w > $max) { $max = $w; }
        }
    }
    if ($max - $min < 100.0) { $max = $min + 100.0; }
    $rand = 26;
    $x = function ($i) use ($p, $breite, $rand) {
        return $rand + ($breite - 2 * $rand) * ($i / max(1, count($p) - 1));
    };
    $y = function ($w) use ($min, $max, $hoehe, $rand) {
        return $hoehe - $rand - ($hoehe - 2 * $rand) * ((eb_zahl($w, 0.0) - $min) / ($max - $min));
    };
    $farben = array(1 => '#b00000', 2 => '#6dac20', 3 => '#546e7a');
    $o = '<svg viewBox="0 0 ' . (int) $breite . ' ' . (int) $hoehe . '" width="100%" '
       . 'height="' . (int) $hoehe . '" role="img">';
    $o .= '<rect x="0" y="0" width="' . (int) $breite . '" height="' . (int) $hoehe
       . '" fill="#fafafa" stroke="#ddd"/>';
    if ($min < 0.0 && $max > 0.0) {
        $y0 = $y(0);
        $o .= '<line x1="' . $rand . '" y1="' . round($y0, 1) . '" x2="' . ($breite - $rand)
            . '" y2="' . round($y0, 1) . '" stroke="#999" stroke-dasharray="3,3"/>';
        $o .= '<text x="2" y="' . round($y0 + 4, 1) . '" font-size="11" fill="#666">0</text>';
    }
    $o .= '<text x="2" y="14" font-size="11" fill="#666">' . (int) round($max) . ' W</text>';
    $o .= '<text x="2" y="' . ((int) $hoehe - 4) . '" font-size="11" fill="#666">'
        . (int) round($min) . ' W</text>';
    foreach ($farben as $i => $farbe) {
        $d = ''; $offen = false;
        foreach ($p as $k => $e) {
            if (!isset($e[$i]) || $e[$i] === null) { $offen = false; continue; }
            $d .= ($offen ? ' L ' : ' M ') . round($x($k), 1) . ' ' . round($y($e[$i]), 1);
            $offen = true;
        }
        if ($d !== '') {
            $o .= '<path d="' . trim($d) . '" fill="none" stroke="' . $farbe . '" stroke-width="1.6"/>';
        }
    }
    return $o . '</svg>';
}

/**
 * Nur die Stellglieder mit Namen und eingeschalteter Art.
 *
 * DIE NUMMER IST DER PLATZ IM FORMULAR, NICHT EINE LAUFENDE ZAEHLUNG.
 * Daran haengt alles, was das Geraet nach aussen kennzeichnet: das
 * MQTT-Thema stellerN/..., die Zeile STELLERn;SnW=... und der
 * Pruefausdruck der Loxone-Vorlage.
 *
 * Bis 0.9.3 wurde fortlaufend ueber die AUSGEFUELLTEN Zeilen gezaehlt.
 * Wer das erste Geraet herausnahm, verschob damit alle folgenden: der
 * bereits eingespielte virtuelle Eingang EB_OST_WATT las weiter \iS1W=
 * und zeigte ab da die Leistung von West. Der Name blieb, der Inhalt
 * wechselte, und nirgends stand ein Fehler - die schlimmste Fehlerart.
 * Gemessen am 18.08.2026.
 *
 * Die Nummern koennen deshalb Luecken haben: sind nur die Zeilen 1 und 3
 * belegt, gibt es steller1 und steller3 und kein steller2. Das ist die
 * Absicht - eine Luecke ist harmlos, eine Verschiebung nicht.
 */
function eb_steller()
{
    $out = array();
    $eb_c = eb_config();
    /* Energie-1 (offener Rest, Einstellung steller_von_ein, ab Werk aus): wer
     * ein Stellglied ueber den Endpunkt eines LoxBerry-Plugins anspricht, sagt,
     * wer er ist - wie der Speicherweg (eb_speicher_steller). eb_befehl_bauen()
     * haengt es nur bei HTTP und nur an eine Plugin-Adresse an. Aus: der
     * Eintrag bleibt genau wie bisher (kein Schluessel 'von'). */
    $eb_von = !empty($eb_c['steller_von_ein']);
    foreach ($eb_c['steller'] as $i => $s) {
        if (trim((string) $s['name']) === '' || $s['art'] === 'aus') { continue; }
        // Stillgelegt heisst: bleibt eingetragen, bekommt aber nichts mehr.
        if (!empty($s['stilllegen'])) { continue; }
        $nr = (int) $i + 1;
        $s['nr'] = $nr;
        if ($eb_von) { $s['von'] = 'einspeisebremse'; }
        $out[$nr] = $s;
    }
    return $out;
}

/**
 * Der Stell-Eintrag fuer den Speicher, oder null.
 *
 * Bis 0.9.4 hatte das Ladesoll gar keinen Weg nach draussen: der Kern hat
 * es ausgerechnet, die Oberflaeche hat es angezeigt, und ob es jemand
 * umsetzt, wusste niemand. Wer hier nichts eintraegt, aendert daran nichts
 * - dann arbeitet die neue Wirkungspruefung im Kern und regelt ab, statt
 * auf einen Speicher zu hoffen.
 */
function eb_speicher_steller()
{
    $eb_c = eb_config();
    /* Energie-1 C3: "Speicher extern gefuehrt" heisst, die Bremse stellt
     * keinen Speicher - auch nicht beim Ausschalten (sonst schickte sie 0 und
     * ueberschriebe den Sollwert aus Loxone, Entwurf K4). */
    if (!empty($eb_c['speicher_extern'])) { return null; }
    $s = $eb_c['sp_steller'];
    if ($s['art'] === 'aus' || trim((string) $s['adresse']) === '') { return null; }
    if (!empty($s['stilllegen'])) { return null; }
    $s['nr'] = 0;
    if ($s['name'] === '') { $s['name'] = 'Speicher'; }
    /* Energie-1 (Entscheidung 25): wer einen Speicher anspricht, sagt, wer
     * er ist. Die Schreiber-Wache der Stellglied-Linien (MarstekVenus ab
     * 1.1.19) unterscheidet so die Bremse von Loxone und der
     * aWATTar-Kopplung. eb_befehl_bauen() haengt es an. */
    $s['von'] = 'einspeisebremse';
    return $s;
}

/**
 * Was die Anlage hoechstens kann - die Summe der eingetragenen
 * Spitzenleistungen.
 *
 * 0 heisst UNBEKANNT und nicht "null Watt": fehlt auch nur bei einem
 * eingeschalteten Stellglied die Spitze, laesst sich die Summe nicht
 * bilden, und dann wird nicht gedeckelt. Der Deckel verhindert, dass die
 * Regelung nach dem Wiedereinschalten vom Freigabewert herunterrampt und
 * dabei Grenzen stellt, die gar keine sind (gemessen 98000 W).
 */
function eb_anlage_max($steller = null)
{
    if ($steller === null) { $steller = eb_steller(); }
    if (!$steller) { return 0; }
    $summe = 0;
    foreach ($steller as $s) {
        $sp = (int) $s['spitze_w'];
        if ($sp <= 0) { return 0; }
        $summe += $sp;
    }
    return $summe;
}

/**
 * Den Befehl fuer ein Stellglied bauen.
 *
 * ES WERDEN KEINE REGISTER ERFUNDEN. Was ein Wechselrichter annimmt,
 * weiss der Hersteller und sonst niemand; ein geratenes Modbus-Register
 * schreibt im besten Fall ins Leere und im schlechtesten in eine
 * Werkseinstellung. Der Mensch traegt hier die Adresse ein, die sein
 * Geraet versteht, und setzt einen Platzhalter, wohin der Wert gehoert:
 *
 *   {W}        die Grenze in Watt, ganzzahlig
 *   {KW}       dieselbe in Kilowatt mit drei Nachkommastellen
 *   {PROZENT}  Anteil an der eingetragenen Spitzenleistung, 0 bis 100
 */
function eb_befehl_bauen($steller, $watt)
{
    $w = max(0.0, eb_zahl($watt, 0.0));
    $ersetzung = array(
        '{W}'  => (string) (int) round($w),
        '{KW}' => number_format($w / 1000.0, 3, '.', ''),
    );
    $spitze = (int) $steller['spitze_w'];
    $ersetzung['{PROZENT}'] = ($spitze > 0)
        ? (string) (int) round(max(0.0, min(100.0, $w / $spitze * 100.0)))
        : '';
    $adresse = strtr((string) $steller['adresse'], $ersetzung);
    /* &von= am Speicherweg immer (eb_speicher_steller setzt 'von'), an den
     * Wechselrichter-Stellgliedern nur mit steller_von_ein (eb_steller); nur
     * bei HTTP und nur an der Adresse eines LoxBerry-Plugins - siehe
     * eb_von_anhaengen(). */
    if (!empty($steller['von']) && in_array($steller['art'], array('http_get', 'http_post'), true)) {
        $adresse = eb_von_anhaengen($adresse, (string) $steller['von']);
    }
    $inhalt = strtr((string) $steller['inhalt'], $ersetzung);
    return array($adresse, $inhalt, $ersetzung);
}

/**
 * &von=<kennung> an die Adresse eines LoxBerry-Plugin-Endpunkts haengen.
 *
 * Nur an http(s)://<host>/plugins/<ordner>/... - dort liegen die Endpunkte
 * der Speicher-Linien (MarstekVenus marstek.php, BatterieBMS index.php) und
 * der Linien, die eine Wechselrichter- oder Ladegrenze annehmen (AnkerSolix,
 * ZendureSolarFlow, EVCC - je index.php). An
 * die Adresse eines fremden Geraets wird nichts angehaengt: was ein
 * Wechselrichter oder Speicher mit einem unbekannten Parameter tut, weiss
 * hier niemand. Traegt die Adresse schon ein von=, bleibt sie, wie sie ist -
 * der Anwender hat es dann selbst so gewollt.
 */
function eb_von_anhaengen($adresse, $von)
{
    $adresse = (string) $adresse;
    if (!preg_match('#^https?://[^/?\#]+/plugins/[A-Za-z0-9_\-]+/#i', $adresse)) { return $adresse; }
    if (preg_match('#[?&]von=#', $adresse)) { return $adresse; }
    $anker = '';
    $p = strpos($adresse, '#');
    if ($p !== false) { $anker = substr($adresse, $p); $adresse = substr($adresse, 0, $p); }
    return $adresse . (strpos($adresse, '?') === false ? '?' : '&') . 'von=' . rawurlencode((string) $von) . $anker;
}

/**
 * Was an dieser Einstellung nicht aufgeht.
 *
 * Wird sowohl beim Speichern als auch im Reiter Test gerufen. Lieber eine
 * Liste unbequemer Saetze als eine Anlage, die still nichts regelt.
 */
/**
 * Die Maengel, die das Einschalten SPERREN. Alle uebrigen werden gemeldet,
 * sperren aber nicht. Entscheidung des Hausherrn 28.09.2026: gesperrt wird,
 * wenn die Regelung sonst nichts Sinnvolles tun kann (kein Zaehler, kein
 * Stellglied, Befehl ohne Platzhalter, unlesbare Adresse) oder im Fehlerfall
 * die Auflage verletzen wuerde (Notwert zu hoch, SunSpec-Rueckfall kuerzer als
 * die Auffrischung, doppelt gezaehlte oder luekenhafte Erzeugung, Speicherweg,
 * der Unsinn sendet). Bis 0.9.26 sperrte JEDER Mangel - auch die, deren Text
 * ausdruecklich "gemeldet, nicht gesperrt" sagt (STELLER_DOPPELT).
 * Eine Liste, alle Wege: Knopf, Endpunkt, Speichern und Zurueckspielen bei
 * eingeschalteter Regelung, Anzeige, Reiter Test.
 */
function eb_maengel_sperrend()
{
    return array(
        'MANGEL.KEIN_ZAEHLER', 'MANGEL.ZAEHLER_OHNE_ADRESSE', 'MANGEL.KEIN_STELLER',
        'MANGEL.STELLER_OHNE_ADRESSE', 'MANGEL.OHNE_PLATZHALTER', 'MANGEL.PROZENT_OHNE_SPITZE',
        'MANGEL.SUNSPEC_FORM', 'MANGEL.SUNSPEC_OHNE_SPITZE', 'MANGEL.MODBUS_FORM',
        'MANGEL.NOTWERT_ZU_HOCH', 'MANGEL.SUNSPEC_RUECKFALL_ZU_KURZ',
        'MANGEL.ERZEUGUNG_DOPPELT', 'MANGEL.ERZEUGUNG_WEITERE_OHNE_ADRESSE',
        'MANGEL.SPEICHER_OHNE_ADRESSE', 'MANGEL.SPEICHER_OHNE_PLATZHALTER',
        'MANGEL.SPEICHER_PROZENT_OHNE_SPITZE', 'MANGEL.SPEICHER_SUNSPEC',
        'MANGEL.EXTERN_MIT_SPEICHERWEG',
    );
}

/** Aus einer Maengelliste die sperrenden - in derselben Reihenfolge. */
function eb_maengel_sperren($m)
{
    return array_values(array_intersect($m, eb_maengel_sperrend()));
}

function eb_maengel($cfg)
{
    $m = array();
    /* Eine Modbus-Adresse, die nicht auf das Muster passt, wird hier
     * beanstandet - nicht erst im Betrieb, wo sie nur eine leere Messung
     * ergaebe. */
    foreach (array_keys(eb_quellenfelder()) as $mk) {
        if ($cfg[$mk]['art'] === 'modbus' && $cfg[$mk]['adresse'] !== ''
            && eb_modbus_zerlegen($cfg[$mk]['adresse']) === null) {
            $m[] = 'MANGEL.MODBUS_FORM';
        }
    }
    if ($cfg['q_netz2']['art'] !== 'aus' && $cfg['q_netz2']['adresse'] === '') {
        $m[] = 'MANGEL.ERSATZ_OHNE_ADRESSE';
    }
    /* Die weiteren Erzeugungsquellen werden ADDIERT, nicht ersetzt. Steht
     * eine auf einer Art ohne Adresse, liefert sie nichts - und weil eine
     * Summe alles oder nichts ist, faellt damit die GANZE
     * Erzeugungsmessung aus. Das ist schlimmer als gar keine weitere
     * Quelle und wird deshalb ausdruecklich beanstandet. */
    $eb_ef = eb_erzeugungsfelder();
    $eb_erste = array_shift($eb_ef);
    foreach ($eb_ef as $k) {
        if ($cfg[$k]['art'] === 'aus') { continue; }
        if ($cfg[$k]['adresse'] === '') { $m[] = 'MANGEL.ERZEUGUNG_WEITERE_OHNE_ADRESSE'; }
        if ($cfg[$eb_erste]['art'] === 'aus') { $m[] = 'MANGEL.ERZEUGUNG_WEITERE_OHNE_ERSTE'; }
    }
    /* Zweimal dasselbe Geraet waere eine doppelte Zaehlung: die Erzeugung
     * erschiene doppelt so gross, die Grenze wuerde zu hoch gesetzt und
     * die Bremse bremste zu wenig. Mit drei Feldern und Zwischenablage ist
     * das ein realistischer Griff, deshalb wird es geprueft. */
    $eb_gesehen = array();
    foreach (eb_erzeugungsfelder() as $k) {
        $a = strtolower(trim((string) $cfg[$k]['adresse']));
        $p = strtolower(trim((string) $cfg[$k]['pfad']));
        if ($cfg[$k]['art'] === 'aus' || $a === '') { continue; }
        $marke = $cfg[$k]['art'] . '|' . $a . '|' . $p;
        if (isset($eb_gesehen[$marke])) { $m[] = 'MANGEL.ERZEUGUNG_DOPPELT'; }
        $eb_gesehen[$marke] = 1;
    }
    if ($cfg['q_netz']['art'] === 'aus') { $m[] = 'MANGEL.KEIN_ZAEHLER'; }
    elseif ($cfg['q_netz']['adresse'] === '') { $m[] = 'MANGEL.ZAEHLER_OHNE_ADRESSE'; }
    $st = array();
    foreach ($cfg['steller'] as $s) {
        if (trim((string) $s['name']) === '' || $s['art'] === 'aus') { continue; }
        $st[] = $s;
        if ($s['adresse'] === '') { $m[] = 'MANGEL.STELLER_OHNE_ADRESSE'; }
        elseif ($s['art'] === 'sunspec') {
            /* Der SunSpec-Weg braucht keinen Platzhalter - er rechnet die
             * Prozentzahl selbst -, dafuer aber eine Adresse nach seinem
             * eigenen Muster und eine Nennleistung, auf die sich Prozente
             * ueberhaupt beziehen koennen. */
            $sa = eb_sunspec_zerlegen($s['adresse']);
            if ($sa === null) { $m[] = 'MANGEL.SUNSPEC_FORM'; }
            if ((int) $s['spitze_w'] <= 0) { $m[] = 'MANGEL.SUNSPEC_OHNE_SPITZE'; }
            if ($sa !== null) {
                /* Ohne Zeitablauf faellt der Wechselrichter NICHT von allein
                 * auf Normalbetrieb zurueck. Stirbt der LoxBerry, bleibt die
                 * Anlage gedrosselt, bis jemand es merkt. Das darf man
                 * wollen - aber nicht versehentlich. */
                if ($sa['rueckfall_s'] === 0) { $m[] = 'MANGEL.SUNSPEC_OHNE_RUECKFALL'; }
                /* Aufgefrischt wird hoechstens im Takt. Ist der Zeitablauf
                 * kuerzer als drei Takte, faellt die Drosselung zwischen
                 * zwei Auffrischungen weg und die Anlage springt. */
                elseif ($sa['rueckfall_s'] < 3 * (int) $cfg['takt']) {
                    $m[] = 'MANGEL.SUNSPEC_RUECKFALL_ZU_KURZ';
                }
            }
            /* Frueher offen, am 19.08.2026 GEMESSEN (Symo 8.2-3-M,
             * Software 0.3.30.2): bis hinunter zu 0,09 % trat KEIN
             * erzwungener Standby ein - das Geraet drosselte sauber
             * (8,00 % -> 654 W, 2,00 % -> 162 W) und nahm die Betriebsart
             * nach dem Zeitablauf selbst zurueck. Die Handbuchwarnung gilt
             * also nicht fuer jede Software-Fassung.
             *
             * Der Hinweis bleibt trotzdem, aus zwei anderen Gruenden:
             * das Handbuch nennt die Gefahr ausdruecklich softwareabhaengig,
             * und unterhalb von rund einem halben Prozent der Nennleistung
             * folgt das Geraet der Vorgabe nicht mehr (Vorgabe 7 W,
             * gehalten 39 W). Eine Untergrenze darunter ist wirkungslos,
             * nicht scharf. */
            if ((int) $s['spitze_w'] > 0
                && (int) $cfg['drossel_min_w'] < (int) ceil(0.10 * (int) $s['spitze_w'])) {
                $m[] = 'MANGEL.SUNSPEC_UNTER_ZEHN';
            }
            /* Der Notbetrieb geht an der Untergrenze VORBEI: in eb_regeln()
             * steht dort min($drossel_alt, $notfall_w), und danach wahrt
             * eb_grenzen_wahren() nur die Anlagengrenze, nicht
             * drossel_min_w. Ein Notwert von 0 - die Vorgabe! - stellt den
             * Wechselrichter also auf null Prozent, und das ist unterhalb
             * der Standby-Linie.
             *
             * Am 19.08.2026 gemessen, warum das auf einem Hybrid teuer ist:
             * eine Drosselung um 77 W erzeugte 78 W Netzbezug, weil der
             * Speicher gerade das Haus versorgte. Was der Wechselrichter
             * nicht mehr abgeben darf, holt das Haus aus dem Netz - eins zu
             * eins. Ein Notwert von 0 schiebt bei einem Zaehlerausfall den
             * GANZEN Hausverbrauch ins Netz.
             *
             * Trotzdem nur ein Mangel und keine Sperre: wer lieber gar
             * nicht einspeist als unkontrolliert, darf das so einstellen -
             * er soll es nur nicht versehentlich tun. */
            if ((int) $s['spitze_w'] > 0
                && (int) $cfg['notfall_w'] < (int) ceil(0.10 * (int) $s['spitze_w'])) {
                $m[] = 'MANGEL.SUNSPEC_NOTWERT_ZU_TIEF';
            }
        }
        elseif (strpos($s['adresse'] . $s['inhalt'], '{') === false) {
            $m[] = 'MANGEL.OHNE_PLATZHALTER';
        }
        if ($s['einheit'] === 'Prozent' && (int) $s['spitze_w'] <= 0) {
            $m[] = 'MANGEL.PROZENT_OHNE_SPITZE';
        }
    }
    /* Dieselbe Frage wie oben bei der Erzeugung, nur mit umgekehrtem
     * Vorzeichen des Schadens: zwei Stellglieder auf DEMSELBEN Geraet
     * bekommen von eb_aufteilen() je einen Anteil und schreiben
     * nacheinander. Der letzte gewinnt - die Anlage steht am Ende auf dem
     * Anteil eines einzigen Eintrags, also bei gleichen Anteilen auf der
     * Haelfte der erlaubten Leistung. GESTELLT meldet trotzdem die volle
     * Summe. Mangel, keine Sperre. */
    $eb_stgesehen = array();
    foreach (array_merge($st, array($cfg['sp_steller'])) as $s) {
        if (trim((string) $s['name']) === '' || $s['art'] === 'aus') { continue; }
        $a = strtolower(trim((string) $s['adresse']));
        if ($a === '') { continue; }
        if ($s['art'] === 'sunspec') {
            $sa = eb_sunspec_zerlegen($s['adresse']);
            if ($sa !== null) { $a = $sa['host'] . ':' . $sa['port'] . '/' . $sa['id']; }
        }
        $marke = $s['art'] . '|' . $a;
        if (isset($eb_stgesehen[$marke])) { $m[] = 'MANGEL.STELLER_DOPPELT'; }
        $eb_stgesehen[$marke] = 1;
    }
    if (!$st) { $m[] = 'MANGEL.KEIN_STELLER'; }
    /* In der Betriebsart "Speicher extern gefuehrt" ruht der eigene
     * Speicherzweig; die beiden Maengel dazu gelten dann nicht. */
    if (!empty($cfg['speicher_zuerst']) && empty($cfg['speicher_extern']) && (int) $cfg['lade_max_w'] <= 0) {
        $m[] = 'MANGEL.SPEICHER_OHNE_LEISTUNG';
    }
    /* Ohne gemessene Ladeleistung laesst sich nicht feststellen, ob der
     * Speicher den Ueberschuss wirklich aufnimmt. Bis 0.9.4 galt er
     * ungeprueft als aufnahmefaehig, und die Anlage speiste dauerhaft
     * weiter, waehrend der Anlass "der Ueberschuss geht in den Speicher"
     * meldete. Gemessen am 18.08.2026. */
    if (!empty($cfg['speicher_zuerst']) && empty($cfg['speicher_extern']) && $cfg['q_lade']['art'] === 'aus') {
        $m[] = 'MANGEL.SPEICHER_OHNE_MESSUNG';
    }
    $spst = $cfg['sp_steller'];
    if ($spst['art'] !== 'aus') {
        /* SunSpec stellt Modell 123 - die Drosselung des Wechselrichters.
         * Der Speicher haengt an Modell 124, und das ist hier nicht gebaut.
         * Wer den Weg hier waehlt, wuerde beim Laden abregeln. */
        if ($spst['art'] === 'sunspec') { $m[] = 'MANGEL.SPEICHER_SUNSPEC'; }
        if (trim((string) $spst['adresse']) === '') { $m[] = 'MANGEL.SPEICHER_OHNE_ADRESSE'; }
        elseif (strpos($spst['adresse'] . $spst['inhalt'], '{') === false) {
            $m[] = 'MANGEL.SPEICHER_OHNE_PLATZHALTER';
        }
        if ($spst['einheit'] === 'Prozent' && (int) $spst['spitze_w'] <= 0) {
            $m[] = 'MANGEL.SPEICHER_PROZENT_OHNE_SPITZE';
        }
    }
    /* Energie-1 C3: in der Betriebsart "Speicher extern gefuehrt" stellt die
     * Bremse keinen Speicher. Ein eingetragener, nicht stillgelegter
     * Speicherweg waere der zweite Schreiber neben Loxone (Entwurf K4) -
     * das sperrt. Der Dienst stellt ihn in der Betriebsart ohnehin nicht. */
    if (!empty($cfg['speicher_extern']) && $spst['art'] !== 'aus' && empty($spst['stilllegen'])) {
        $m[] = 'MANGEL.EXTERN_MIT_SPEICHERWEG';
    }
    if ((int) $cfg['rampe_auf_w'] > (int) $cfg['rampe_ab_w']) { $m[] = 'MANGEL.RAMPE_VERDREHT'; }
    if ((int) $cfg['notfall_w'] > (int) $cfg['ziel_w'] && (int) $cfg['ziel_w'] > 0) {
        $m[] = 'MANGEL.NOTWERT_ZU_HOCH';
    }
    if ((int) $cfg['takt'] * 3 > (int) $cfg['notfall_s']) { $m[] = 'MANGEL.NOTFALL_ZU_KURZ'; }
    return array_values(array_unique($m));
}

/* ==================================================================
 * Zustand, Protokoll, Dienst
 * ================================================================== */

function eb_stand() { return eb_json_lesen(eb_paths()['datadir'] . '/stand.json'); }

function eb_alter()
{
    $s = eb_stand();
    return isset($s['zeit']) && (int) $s['zeit'] > 0 ? max(0, time() - (int) $s['zeit']) : -1;
}

function eb_log($text)
{
    $p = eb_paths();
    if (!is_dir($p['logdir'])) { @mkdir($p['logdir'], 0775, true); }
    /* log/plugins liegt auf einer Ramdisk - eine unbegrenzt wachsende Datei
     * frisst Arbeitsspeicher, nicht Plattenplatz. Bei einem Takt von fuenf
     * Sekunden ist das keine ferne Moeglichkeit. */
    clearstatcache(true, $p['log']);
    if (is_file($p['log']) && filesize($p['log']) > 512000) {
        $rest = array_slice(file($p['log'], FILE_IGNORE_NEW_LINES) ?: array(), -400);
        @file_put_contents($p['log'], implode("\n", $rest) . "\n");
    }
    @file_put_contents($p['log'], '[' . date('Y-m-d H:i:s') . '] ' . $text . "\n", FILE_APPEND);
}

/**
 * Die letzten Zeilen einer Datei, neueste zuerst - rueckwaerts mit fseek.
 * Gemessen an 12.000 Zeilen: file() 0,37 ms und 2 MB, exec("tail") 2,17 ms,
 * fseek 0,05 ms und 0 kB.
 */
function eb_log_ende($datei, $anzahl = 400, $block = 8192)
{
    if (!is_file($datei)) { return array(); }
    $fp = @fopen($datei, 'rb');
    if ($fp === false) { return array(); }
    fseek($fp, 0, SEEK_END);
    $pos = ftell($fp);
    $puffer = '';
    $zeilen = array();
    while ($pos > 0 && count($zeilen) <= $anzahl) {
        $lese = (int) min($block, $pos);
        $pos -= $lese;
        fseek($fp, $pos, SEEK_SET);
        $puffer = fread($fp, $lese) . $puffer;
        $zeilen = explode("\n", $puffer);
    }
    fclose($fp);
    $zeilen = array_values(array_filter(array_map('rtrim', $zeilen), 'strlen'));
    return array_slice(array_reverse($zeilen), 0, $anzahl);
}

function eb_dienst_pid()
{
    $f = eb_paths()['datadir'] . '/dienst.pid';
    if (!is_file($f)) { return 0; }
    $pid = (int) trim((string) @file_get_contents($f));
    if ($pid <= 0) { return 0; }
    /* Argumentweise pruefen, nicht per grep ueber die ganze Befehlszeile:
     * ein grep faende auch die eigene Suche und jeden offenen Editor. */
    $cmd = @file_get_contents('/proc/' . $pid . '/cmdline');
    if ($cmd === false) { return 0; }
    /* argv[0] ein PHP, argv[1] das Dienstskript - wie laeuft() in
     * dienst.sh. Bis 0.9.25 genuegte ein beliebiges Argument, und ein
     * "tail -f .../eb_dienst.php" galt als laufender Dienst (WSL,
     * 28.09.2026), waehrend dienst.sh status richtig "steht" sagte. */
    $argv = explode("\0", rtrim($cmd, "\0"));
    if (count($argv) >= 2 && preg_match('/^php[0-9.]*$/', basename($argv[0])) === 1
        && basename($argv[1]) === 'eb_dienst.php') {
        return $pid;
    }
    return 0;
}

function eb_token_erzeugen($laenge = 24)
{
    $z = 'abcdefghijkmnpqrstuvwxyz23456789';
    $t = '';
    for ($i = 0; $i < $laenge; $i++) { $t .= $z[random_int(0, strlen($z) - 1)]; }
    return $t;
}

/**
 * Das Aktionstoken holen, bei Bedarf erzeugen - hinter einer Dateisperre.
 * Ohne sie erzeugten zwei gleichzeitige Aufrufe je ein eigenes; der zuerst
 * angezeigte Wert waere schon ueberholt, und die daraus gebaute
 * Loxone-Vorlage truege ein Token, das nicht mehr gilt.
 */
function eb_token()
{
    $cfg = eb_config();
    if (trim((string) $cfg['aktionstoken']) !== '') { return (string) $cfg['aktionstoken']; }
    $p = eb_paths();
    if (!is_dir($p['datadir'])) { @mkdir($p['datadir'], 0775, true); }
    $fp = @fopen($p['datadir'] . '/token.lock', 'c+');
    if ($fp === false) {
        $cfg['aktionstoken'] = eb_token_erzeugen();
        eb_config_speichern($cfg);
        return (string) $cfg['aktionstoken'];
    }
    if (@flock($fp, LOCK_EX)) {
        $cfg = eb_config();
        if (trim((string) $cfg['aktionstoken']) === '') {
            $cfg['aktionstoken'] = eb_token_erzeugen();
            eb_config_speichern($cfg);
        }
        @flock($fp, LOCK_UN);
    }
    fclose($fp);
    /* Ohne diesen Rueckfall gaebe ein gescheitertes flock eine LEERE
     * Zeichenkette zurueck, und die daraus gebaute Loxone-Adresse traege
     * ein Token, das der Endpunkt nie annimmt. */
    if (trim((string) $cfg['aktionstoken']) === '') {
        $cfg['aktionstoken'] = eb_token_erzeugen();
        eb_config_speichern($cfg);
    }
    return (string) $cfg['aktionstoken'];
}

/* ==================================================================
 * MQTT
 * ================================================================== */

function eb_mqtt_zustand()
{
    $p = eb_paths();
    $leer = array('gefunden' => 0, 'autostart' => 0, 'udpport' => 0,
                  'fassung' => 0);
    if ($p['home'] === '') { return $leer; }
    $gen = eb_json_lesen($p['home'] . '/config/system/general.json');
    $m = array();
    if (isset($gen['Mqtt']) && is_array($gen['Mqtt'])) { $m = $gen['Mqtt']; }
    elseif (isset($gen['mqtt']) && is_array($gen['mqtt'])) { $m = $gen['mqtt']; }
    if (!$m) { return $leer; }
    $hol = function ($gross, $klein) use ($m) {
        if (isset($m[$gross])) { return $m[$gross]; }
        return isset($m[$klein]) ? $m[$klein] : '';
    };
    return array(
        'gefunden'  => 1,
        'autostart' => in_array((string) $hol('Gatewayautostart', 'gatewayautostart'),
                                array('1', 'true'), true) ? 1 : 0,
        'udpport'   => (int) $hol('Udpinport', 'udpinport'),
        /* Fassung des Gateways. 0 heisst NICHT LESBAR und wird
         * ausdruecklich nicht auf 1 vorbelegt: "unbekannt" und
         * "Fassung 1" sind verschiedene Aussagen. Gemessen am Kern
         * (webfrontend/htmlauth/system/mqtt-gateway.cgi):
         *     $gatewayversion = $generaljson->{Mqtt}->{Gatewayversion} // 1;
         *     $template->param("FORM_DISABLE_BUTTONS", 1) if $gatewayversion == 2;
         * Ab Fassung 2 sind die Eingabeknoepfe der Abo-Seite abgeschaltet -
         * dort ist nichts einzutragen. */
        'fassung'   => (int) $hol('Gatewayversion', 'gatewayversion'),
    );
}

/** Dieselbe Saeuberung wie im Dienst - fuer die Selbstpruefung. */
function eb_mqtt_wert_saeubern($v)
{
    $wert = str_replace(array("\r\n", "\r", "\n", "\t"), ' ', (string) $v);
    return trim(preg_replace('/ {2,}/', ' ', $wert));
}

/**
 * Welche Themen gehen RETAINED hinaus?
 *
 * Hausstandard seit 03.09.2026: Zustaende ja - damit Loxone nach einem
 * Neustart des Miniservers oder des Gateways sofort den Stand hat.
 * Messwerte mit Zeitbezug nein - damit nach einem Ausfall kein alter Wert
 * als aktueller erscheint. Das Lebenszeichen NIE: retained zeigte es
 * immer "lebt", und genau das soll es nicht koennen.
 *
 * Bis 0.9.17 ging alles retained hinaus, weil keine der drei
 * Aufrufstellen den dritten Parameter uebergab. Seit 0.9.20 steht die
 * Funktion hier: der Dienst sendet danach, die Themen-Tabelle zeigt es,
 * und der Dienst raeumt danach ab.
 */
function eb_mqtt_retained($k)
{
    /* Messwerte und Alter: der letzte gemessene Wert darf nach einem
     * Ausfall nicht als aktueller Wert im Broker stehenbleiben. */
    $fluechtig = array('netz', 'erzeugung', 'ueberschuss', 'grenze', 'gestellt',
                       'ladesoll', 'alter', 'messalter', 'speichersoll', 'online');
    if (in_array($k, $fluechtig, true)) { return false; }
    /* Das Lebenszeichen nach Regeln/07. */
    if (strpos($k, 'status/') === 0) { return false; }
    /* stellerN/watt ist ebenfalls ein Messwert. */
    if (preg_match('#^steller([0-9]+|N)/watt$#', $k) === 1) { return false; }
    /* Aussagen des Dienstes ueber sich selbst sind nie retained
     * (Entscheidung 19.09.2026, Regeln/07 Abschnitt 3): stellerN/ok und
     * speicherok sagen, ob der EIGENE Stellaufruf abgesetzt werden konnte;
     * ersatz, dass der Dienst den Hauptzaehler fuer ausgefallen haelt.
     * Stirbt der Dienst, bliebe sonst "in Ordnung" stehen. Den Altwert
     * raeumt eb_mqtt_abraeumen() bei jedem Dienststart ab. */
    if (in_array($k, array('speicherok', 'ersatz'), true)
        || preg_match('#^steller([0-9]+|N)/ok$#', $k) === 1) { return false; }
    /* Ebenso notfall, anlass und wirkung (Nachlese 24.09.2026): notfall
     * sagt, dass der Dienst den Zaehlerwert nach seiner EIGENEN
     * Altersrechnung fuer ausgefallen haelt und auf den Notwert faehrt;
     * anlass ist die Begruendung seiner Entscheidung, wirkung sein Urteil
     * aus eb_wirkung(). Keines stellt ein Geraet fest. Zurueckbehalten
     * stuende nach dem Tod des Dienstes "kein Notfall" im Broker. Den
     * Altwert raeumt eb_mqtt_abraeumen() beim Dienststart ab. */
    if (in_array($k, array('notfall', 'anlass', 'wirkung'), true)) { return false; }
    /* Ebenso tat (was die Regelung in diesem Durchlauf tut) und speicher
     * (ihr Urteil, ob der Speicher dem Sollwert folgt): beides rechnet der
     * Dienst, beides ist nach seinem Tod falsch. */
    if (in_array($k, array('tat', 'speicher'), true)) { return false; }
    /* Retained bleiben damit nur ein, stufe, ziel und stellerN/name. Sie
     * stellt weder ein Geraet noch eine Rechnung des Dienstes fest, sondern
     * die Einstellung des Anwenders - sie bleiben wahr, wenn der Dienst
     * nicht mehr laeuft. */
    return true;
}

/**
 * Der Merker fuer den Stellbefehl ueber MQTT.
 *
 * Der Stellbefehl an ein Geraet geht ohne Retain hinaus, ein stehender
 * Altwert aus der Zeit davor wird einmal abgeraeumt (bin/eb_dienst.php,
 * eb_stell_mqtt(); warum und wie vorsichtig: dort). Hier steht, fuer
 * welchen Broker und welches Thema das erledigt ist. Schluessel
 * "<host>:<port> <thema>": ein anderes oder geaendertes Thema wird deshalb
 * erneut nachgesehen. Ergebnis 'leer' (nichts stand da), 'geraeumt' oder
 * 'wieder_da' (nach dem Abraeumen stand wieder etwas - ein anderer
 * Absender; kein zweites Mal).
 *
 * Eine Datei anderer Form - ohne die Kennung 'art' unten - gilt als nicht
 * vorhanden. Das ist die sichere Seite: dann wird nur NACHGESEHEN, und
 * abgeraeumt wird allein, was wirklich dasteht.
 *
 * Der Datenordner wird bei jedem Update geloescht (siehe preupgrade.sh);
 * die Datei steht deshalb in dessen Rettungsliste.
 */
function eb_stell_merker_datei() { return eb_paths()['datadir'] . '/retain_stellbefehl.json'; }

function eb_stell_merker_lesen()
{
    $d = eb_json_lesen(eb_stell_merker_datei());
    if (!isset($d['art']) || $d['art'] !== 'eb_stellbefehl_retain'
        || !isset($d['eintraege']) || !is_array($d['eintraege'])) {
        return array();
    }
    $aus = array();
    foreach ($d['eintraege'] as $k => $e) {
        if (is_array($e) && isset($e['ergebnis'])
            && in_array($e['ergebnis'], array('leer', 'geraeumt', 'wieder_da'), true)) {
            $aus[(string) $k] = $e;
        }
    }
    return $aus;
}

function eb_stell_merker_setzen($schluessel, $thema, $broker, $ergebnis)
{
    $e = eb_stell_merker_lesen();
    $e[$schluessel] = array('thema' => $thema, 'broker' => $broker,
                            'ergebnis' => $ergebnis, 'um' => date('Y-m-d H:i:s'));
    return eb_json_schreiben(eb_stell_merker_datei(),
                             array('art' => 'eb_stellbefehl_retain', 'eintraege' => $e));
}

/**
 * Die Abo-Datei des MQTT-Gateways: config/plugins/<ordner>/mqtt_subscriptions.cfg.
 *
 * Das Gateway (V1) liest sie selbst und abonniert jede Zeile - am Geraet
 * belegt am 13.09.2026 an Midea2Lox. Plugin-Abos stehen NICHT in der
 * Abo-Liste der Gateway-Oberflaeche, das Gateway haelt sie im Speicher.
 * Bis 0.9.19 musste der Anwender das Abo von Hand eintragen; am 17.09.2026
 * stand es am Geraet nicht da, und am Miniserver kam ueber MQTT nichts an.
 *
 * Das Archiv bringt die Datei mit dem Vorgabepraefix mit. Der Praefix ist
 * aber einstellbar - deshalb wird sie auf den aktuellen nachgeschrieben,
 * und zwar nur, wenn sie abweicht. Rueckgabe: array(Pfad, traegt das Abo).
 */
function eb_abo_datei($praefix, $schreiben = false)
{
    $p = eb_paths();
    $pfad = $p['configdir'] . '/mqtt_subscriptions.cfg';
    $soll = trim((string) $praefix, '/') . '/#';
    $roh = is_readable($pfad) ? (string) @file_get_contents($pfad) : '';
    $da = in_array($soll, array_map('trim', preg_split('/\r?\n/', $roh)), true);
    if ($schreiben && $roh !== $soll . "\n" && is_dir($p['configdir'])) {
        if (@file_put_contents($pfad, $soll . "\n") !== false) {
            @chmod($pfad, 0644);
            eb_log('Gateway-Abo gesetzt: ' . $soll);
            $da = true;
        }
    }
    return array($pfad, $da);
}

function eb_mqtt_themen()
{
    return array(
        'ein'            => 'EB_MQTT.EIN',
        'netz'           => 'EB_MQTT.NETZ',
        'erzeugung'      => 'EB_MQTT.ERZEUGUNG',
        'ueberschuss'    => 'EB_MQTT.UEBERSCHUSS',
        'grenze'         => 'EB_MQTT.GRENZE',
        'ladesoll'       => 'EB_MQTT.LADESOLL',
        'anlass'         => 'EB_MQTT.ANLASS',
        'notfall'        => 'EB_MQTT.NOTFALL',
        'wirkung'        => 'EB_MQTT.WIRKUNG',
        'alter'          => 'EB_MQTT.ALTER',
        'messalter'      => 'EB_MQTT.MESSALTER',
        'tat'            => 'EB_MQTT.TAT',
        'gestellt'       => 'EB_MQTT.GESTELLT',
        'speicher'       => 'EB_MQTT.SPEICHER',
        'speichersoll'   => 'EB_MQTT.SPEICHERSOLL',
        'speicherok'     => 'EB_MQTT.SPEICHEROK',
        'online'         => 'EB_MQTT.ONLINE',
        'status/ok'      => 'EB_MQTT.STATUS_OK',
        'status/ts'      => 'EB_MQTT.STATUS_TS',
        'status/zaehler' => 'EB_MQTT.STATUS_ZAEHLER',
        'ersatz'         => 'EB_MQTT.ERSATZ',
        'stufe'          => 'EB_MQTT.STUFE',
        'ziel'           => 'EB_MQTT.ZIEL',
        'stellerN/name'  => 'EB_MQTT.S_NAME',
        'stellerN/watt'  => 'EB_MQTT.S_WATT',
        'stellerN/ok'    => 'EB_MQTT.S_OK',
    );
}

/** Die Schluessel, die mit Energie-1 hinzukamen: eine aeltere Sicherung darf sie nicht kennen. */
function eb_sicherung_neue_schluessel()
{
    /* Gruppe 3 / MQTT (0.9.37): dazu die beiden Haken der Befehlsbruecke - eine Sicherung bis 0.9.36 kennt
     * sie nicht; sie behalten dann den laufenden Wert (ab Werk aus). */
    return array('speicher_extern', 'extern_wirkung_s', 'haus_netz_ein', 'steller_von_ein',
                 'befehle_mqtt_ein', 'befehle_mqtt_steuern');
}

/* ================= Baustein-Listen (Reiter Einbindung in Loxone) ==========
 *
 * X-8 und Regel A4 (Regeln/04, "Die Baustein-Liste ist eine Tabelle mit festen
 * Spalten"; Nachzug 02.10.2026, bestand_x/NACHZUG_0210.md). Bis 0.9.30 standen
 * beide Listen als fertiges HTML in der Sprachdatei, und #8 war ein ODER mit
 * fuenf Eingaengen. Jetzt entsteht die Tabelle hier; die Sprachdatei traegt nur
 * die Texte je Zelle (Abschnitt [BAUSTEIN]).
 *
 * Eine Zeile ist array(Typ, Name, Parameter, Eingaenge), jede Zelle eine Liste
 * von Teilen, die mit Leerzeichen verbunden werden:
 *   array('t', 'BAUSTEIN.X')           Text aus der Sprachdatei (Auszeichnung roh)
 *   array('ts', 'BAUSTEIN.X', a, ...)  derselbe mit sprintf; ein Argument, das selbst
 *                                      ein Teil ist (Feld), wird vorher gebaut
 *   array('m', 'text')                 nicht uebersetzbar, Festschrift (Formel, Befehl)
 *   array('vi', 'FELD')                Titel des virtuellen Eingangs aus eb_felder() -
 *                                      derselbe wie in der Vorlage - und die Kennung EB_FELD
 *   array('vn', 'FELD')                nur dieser Titel (Welle Bild 8: Name wie im Musterprojekt)
 *   array('n', 'text')                 Bausteinname, in beiden Sprachen gleich (Musterprojekt)
 *   array('e', array('V1' => 16, ...)) Eingangsliste "V1 = #16, V2 = #21" (Welle Bild 10 VOLL;
 *                                      Anschlussnamen wie in Config, in beiden Sprachen gleich)
 *   array('nr', array(3, 4))           Verweis auf fruehere Zeilen: #3, #4
 * Regel A4: ein ODER/UND hat hoechstens zwei Eingaenge mit je einer Quelle, und
 * jede Zeile verweist nur auf kleinere Nummern. Die Proben pruefen das an der
 * gerendert ausgelieferten Tabelle (vb_en2_bau_skripte/eb/proben/ui_en2.py).
 *
 * Welle Bild 8 (0.9.33, Entscheidung A): die Sammelstoerung ist die im LoxBerry-Plugins
 * Musterprojekt in Loxone Config gebaute und mit leitungen_setzen.py verbundene Liste
 * (Musterprojekt/baustein_listen.txt, Abschnitt Einspeisebremse) - eine Zeile = ein
 * Baustein, nur die Hauptvariante, 15 Zeilen. Die Liste "Speicher extern gefuehrt" ist
 * davon nicht beruehrt.
 *
 * Welle Bild 10 VOLL (0.9.34, Hausherr 11.10.2026: Vollausstattung, ein Laie soll das
 * Maximum leicht uebernehmen koennen): zwei Seiten des Musterprojekts. "Einspeisebremse"
 * (42 Zeilen; 1-15 unveraendert, dazu alle Werte der Vorlage, zweite Benachrichtigung
 * "Hinweis", Tasten Ein/Aus und Schieberegler Zielstufe an der Steuervorlage) und
 * "Einspeisebremse Speicher" (13 Zeilen, ersetzt die alte Liste "Speicher extern
 * gefuehrt" mit 8 Zeilen). Je Seite ein Kasten mit Schritten und die Hinweise.
 */

/** Ein Teil einer Zelle als HTML. */
function eb_baustein_teil(array $t)
{
    switch ($t[0]) {
        case 't':
            return eb_t($t[1]);
        case 'ts':
            $arg = array();
            foreach (array_slice($t, 2) as $a) { $arg[] = is_array($a) ? eb_baustein_teil($a) : $a; }
            return vsprintf(eb_t($t[1]), $arg);
        case 'm':
            return '<span class="sm-mono">' . eb_e($t[1]) . '</span>';
        case 'vi':
            $f = eb_felder();
            return '<span class="sm-mono">' . eb_e(eb_klartext($f[$t[1]][4])) . '</span> (EB_' . eb_e($t[1]) . ')';
        case 'vn':
            $f = eb_felder();
            return '<span class="sm-mono">' . eb_e(eb_klartext($f[$t[1]][4])) . '</span>';
        case 'gw':
            /* Gruppe 3 / MQTT (0.9.37): Name eines Virtuellen Eingangs, wie das MQTT-Gateway ihn vergibt. */
            return '<span class="sm-mono">' . eb_e(eb_mqtt_gateway_name($t[1])) . '</span>';
        case 'n':
            return eb_e($t[1]);
        case 'nr':
            return '#' . implode(', #', array_map('intval', $t[1]));
        case 'e':
            $e = array();
            foreach ($t[1] as $k => $n) { $e[] = eb_e($k) . ' = #' . (int) $n; }
            return implode(', ', $e);
    }
    return '';
}

/** Eine Baustein-Liste als Tabelle: feste Spalten, eine Zeile je Baustein. */
function eb_baustein_tabelle(array $zeilen)
{
    $o = '<table class="sm-tbl"><tr>';
    foreach (array('BAUSTEIN.K_NR', 'BAUSTEIN.K_TYP', 'BAUSTEIN.K_NAME', 'BAUSTEIN.K_PARAM', 'BAUSTEIN.K_EINGANG') as $k) {
        $o .= '<th>' . eb_e(eb_klartext($k)) . '</th>';
    }
    $o .= '</tr>';
    foreach ($zeilen as $nr => $z) {
        $o .= '<tr><td>' . (int) $nr . '</td>';
        foreach ($z as $zelle) {
            $teile = array();
            foreach ($zelle as $t) { $teile[] = eb_baustein_teil($t); }
            $o .= '<td>' . implode(' ', $teile) . '</td>';
        }
        $o .= '</tr>';
    }
    return $o . '</table>';
}

/** Seite "Einspeisebremse" (Werte, Meldungen und Steuerung). Welle Bild 10 VOLL (0.9.34):
 * die 42 Zeilen des Musterprojekts; #1..#15 wie in 0.9.33. Jedes ODER hat zwei Eingaenge
 * mit je einer Quelle, jede Benachrichtigung eine Quelle (Regel A4). Gruppe 3 / MQTT (0.9.37):
 * Virtuelle Eingaenge mit Gateway-Namen, Befehle am Ausgang "LoxBerry MQTT-Gateway". */
function eb_bausteine_werte()
{
    $leer = array(array('t', 'BAUSTEIN.LEER'));
    /* Gruppe 3 / MQTT (0.9.37, Entwurf eb Abschnitt 9): die Eingaenge sind Virtuelle Eingaenge mit dem Namen,
       den das MQTT-Gateway vergibt (eb_mqtt_gateway_name()), keine Befehle der HTTP-Vorlage mehr; die drei
       Befehle haengen am gemeinsamen Ausgang "LoxBerry MQTT-Gateway" des Musterprojekts. #26/#27 (Alter in
       Sekunden) entfallen; #7 und #31 bekommen die Zeilen ohne Sekunden. Die HTTP-Vorlagen bleiben fuer
       bestehende Anlagen, die Liste liest sie nicht mehr. */
    $vi = array(array('ts', 'BAUSTEIN.B_VIMQTT', eb_e('Einspeisebremse')));
    $vq = array(array('ts', 'BAUSTEIN.B_VQMQTT', eb_e('LoxBerry MQTT-Gateway')));
    $t = function ($k) { return array(array('t', 'BAUSTEIN.' . $k)); };
    $n = function ($name) { return array(array('n', $name)); };
    $gw = function ($thema) { return array(array('gw', $thema)); };
    $ein = function ($nr) { return array(array('ts', 'BAUSTEIN.E_EIN', $nr)); };
    $z = array(
        1  => array($vi, $gw('netz'), $t('B01_PARAM'), $leer),
        2  => array($vi, $gw('ueberschuss'), $t('B02_PARAM'), $leer),
        3  => array($vi, $gw('notfall'), $t('B03_PARAM'), $leer),
        4  => array($vi, $gw('wirkung'), $t('B04_PARAM'), $leer),
        5  => array($vi, $gw('status/zaehler'), $t('B05_PARAM'), $leer),
        6  => array($t('T_KONSTANTE'), $n('Konstante 1'), $t('B06_PARAM'), $leer),
        7  => array($t('T_STATUS'), $n('Netz jetzt'), $t('B07_PARAM'), array(array('e', array('V1' => 1, 'V2' => 2, 'V3' => 28)))),
        8  => array($t('T_SCHWELL'), $n('Auflage verletzt'), $t('B08_PARAM'), $ein(2)),
        9  => array($t('T_KLEINER'), $n('Keine Wirkung'), $t('B09_PARAM'), array(array('ts', 'BAUSTEIN.E_V1', 4))),
        10 => array($t('T_ODER'), $n('Regelung gestört'), $leer, array(array('ts', 'BAUSTEIN.E_I1I2', 8, 9))),
        11 => array($t('T_EINVERZ'), $n('Regelstörung hält an'), $t('B11_PARAM'), $ein(10)),
        12 => array($t('T_VALID'), $n('Dienst steht'), $t('B12_PARAM'), array(array('ts', 'BAUSTEIN.E_VEN', 5, 6))),
        13 => array($t('T_ODER'), $n('Dienst oder Messung gestört'), $leer,
                    array(array('ts', 'BAUSTEIN.E_I1_I2E', 3, 12))),
        14 => array($t('T_ODER'), $n('Einspeisebremse gestört'), $leer, array(array('ts', 'BAUSTEIN.E_I1I2', 11, 13))),
        15 => array($t('T_BENACHR'), $n('Meldung Einspeisebremse'), $t('B15_PARAM'), $ein(14)),
    );
    foreach (array(16 => 'ein', 17 => 'erzeugung', 18 => 'grenze', 19 => 'gestellt', 20 => 'ladesoll',
                   21 => 'tat', 22 => 'speicher', 23 => 'ersatz', 24 => 'stufe', 25 => 'ziel') as $nr => $thema) {
        $z[$nr] = array($vi, $gw($thema), $t(sprintf('B%02d_PARAM', $nr)), $leer);
    }
    /* Die Alter in Sekunden (bis 0.9.36 #26 und #27 aus der HTTP-Vorlage) entfallen (Entwurf eb E3); die Zeile
       bleibt mit ihrem alten Namen stehen, damit die Nummern der Seite gleich bleiben. */
    $z[26] = array($t('T_ENTFAELLT'), array(array('vn', 'MESSALTER')), $t('B26_PARAM'), $leer);
    $z[27] = array($t('T_ENTFAELLT'), array(array('vn', 'ALTER')), $t('B27_PARAM'), $leer);
    $z[28] = array($vi, $gw('status/ok'), $t('B28_PARAM'), $leer);
    $z[29] = array($t('T_STATUS'), $n('Bremse jetzt'), $t('B29_PARAM'),
                   array(array('e', array('V1' => 16, 'V2' => 21, 'V3' => 18, 'V4' => 17, 'V5' => 20, 'V6' => 19))));
    $z[30] = array($t('T_STATUS'), $n('Zielstufe jetzt'), $t('B30_PARAM'), array(array('ts', 'BAUSTEIN.E_V1V2', 24, 25)));
    $z[31] = array($t('T_STATUS'), $n('Messung jetzt'), $t('B31_PARAM'),
                   array(array('ts', 'BAUSTEIN.E_V1V2V3_V4E', 28, 23, 3, 12)));
    $z[32] = array($t('T_GLEICH'), $n('Speicher folgt nicht'), $t('B09_PARAM'), array(array('ts', 'BAUSTEIN.E_V1', 22)));
    $z[33] = array($t('T_EINVERZ'), $n('Speicher folgt nicht an'), $t('B33_PARAM'), $ein(32));
    $z[34] = array($t('T_EINVERZ'), $n('Ersatzzähler hält an'), $t('B34_PARAM'), $ein(23));
    $z[35] = array($t('T_ODER'), $n('Einspeisebremse Hinweis'), $leer, array(array('ts', 'BAUSTEIN.E_I1I2', 33, 34)));
    $z[36] = array($t('T_BENACHR'), $n('Meldung Einspeisebremse Hinweis'), $t('B36_PARAM'), $ein(35));
    $z[37] = array($t('T_VTASTE'), $n('Bremse einschalten'),
                   array(array('ts', 'BAUSTEIN.B37_PARAM', eb_e(eb_klartext('TEST.K_MAENGEL')))), $leer);
    /* Die Befehle wie Loxone sie sendet (eb_befehl_loxone(), Praefix wie eingestellt); Namen wie im Musterprojekt,
       in beiden Sprachen gleich. */
    $z[38] = array($vq, $n('Einspeisebremse: Regelung einschalten'),
                   array(array('ts', 'BAUSTEIN.B38_PARAM', array('m', eb_befehl_loxone('einschalten')))), $ein(37));
    $z[39] = array($t('T_VTASTE'), $n('Bremse ausschalten'), $t('B39_PARAM'), $leer);
    $z[40] = array($vq, $n('Einspeisebremse: Regelung ausschalten'),
                   array(array('ts', 'BAUSTEIN.B40_PARAM', array('m', eb_befehl_loxone('ausschalten')))), $ein(39));
    $z[41] = array($t('T_VREGLER'), $n('Zielstufe'), $t('B41_PARAM'), $leer);
    $z[42] = array($vq, $n('Einspeisebremse: Zielstufe wählen'),
                   array(array('ts', 'BAUSTEIN.B42_PARAM', array('m', eb_befehl_loxone('stufe')))), $ein(41));
    return $z;
}

/** Seite "Einspeisebremse Speicher" (Speicher extern gefuehrt, Energie-1 C5): was Loxone der
 * Bremse liefern muss. Welle Bild 10 VOLL (0.9.34): die 13 Zeilen des Musterprojekts statt der
 * bisherigen 8 (Formeln ohne Vergleichszeichen, "kein Wert = 0", Zeitfunktion Unix Timestamp). */
function eb_bausteine_speicher()
{
    $leer = array(array('t', 'BAUSTEIN.LEER'));
    $t = function ($k) { return array(array('t', 'BAUSTEIN.' . $k)); };
    $n = function ($name) { return array(array('n', $name)); };
    $ein = function ($nr) { return array(array('ts', 'BAUSTEIN.E_EIN', $nr)); };
    $i12 = function ($a, $b) { return array(array('ts', 'BAUSTEIN.E_I1I2', $a, $b)); };
    /* Der Ausgang fuer die Haus-Themen ist eine Vorlage des Musterprojekts (VQ_loxberry_mqtt_gateway.xml,
       Ausgang "LoxBerry MQTT-Gateway"), keine Vorlage dieses Plugins; die Themen wie eb_haus_themen(). */
    $mq = array(array('ts', 'BAUSTEIN.B_VQBEF', eb_e('LoxBerry MQTT-Gateway')));
    return array(
        1  => array($t('T_VEIN'), $n('Ladeleistung Speicher 1 (eigene Quelle)'), $t('SP01_PARAM'), $leer),
        2  => array($t('T_VEIN'), $n('Ladezustand Speicher 1 (Proz) (eigene Quelle)'), $t('SP02_PARAM'), $leer),
        3  => array($t('T_FORMEL'), $n('Restaufnahme Speicher 1'),
                    array(array('m', 'MIN(2500;MAX(0;2500-I1))*MIN(1;MAX(0;97-I2))*MIN(1;MAX(0;I2))'),
                          array('t', 'BAUSTEIN.SP03_PARAM')), $i12(1, 2)),
        4  => array($t('T_VEIN'), $n('Ladeleistung Speicher 2 (eigene Quelle)'), $t('SP04_PARAM'), $leer),
        5  => array($t('T_VEIN'), $n('Ladezustand Speicher 2 (Proz) (eigene Quelle)'), $t('SP05_PARAM'), $leer),
        6  => array($t('T_FORMEL'), $n('Restaufnahme Speicher 2'),
                    array(array('m', 'MAX(0;4400-MAX(0;I1))*MIN(1;MAX(0;95-I2))*MIN(1;MAX(0;I2))'),
                          array('t', 'BAUSTEIN.SP06_PARAM')), $i12(4, 5)),
        7  => array($t('T_FORMEL'), $n('Speicher-Aufnahme'),
                    array(array('m', 'I1+I2'), array('t', 'BAUSTEIN.SP07_PARAM')), $i12(3, 6)),
        8  => array($mq, $n('Speicher-Aufnahme senden'),
                    array(array('ts', 'BAUSTEIN.SP08_PARAM', array('m', 'publish haus/energie/aufnahme_w <v.0>'))),
                    $ein(7)),
        9  => array($t('T_IMPULS'), $n('Takt Zeitstempel'), $t('SP09_PARAM'), $leer),
        10 => array($t('T_ZEITFKT'), $n('Unix Timestamp'), $t('SP10_PARAM'), $leer),
        11 => array($t('T_ANALOGSPEICHER'), $n('Zeitstempel'), $t('SP11_PARAM'),
                    array(array('ts', 'BAUSTEIN.E_V_SETQ', 10, 9))),
        12 => array($mq, $n('Zeitstempel senden'),
                    array(array('ts', 'BAUSTEIN.SP12_PARAM', array('m', 'publish haus/energie/aufnahme_ts <v.0>'))),
                    $ein(11)),
        13 => array($t('T_STATUS'), $n('Speicher-Aufnahme jetzt'), $t('SP13_PARAM'),
                    array(array('e', array('V1' => 7, 'V2' => 3, 'V3' => 6)))),
    );
}

/** Der Kasten "So uebernehmen Sie diese Seite": nummerierte Schritte aus der Bauanleitung des
 * Musterprojekts (Musterprojekt/entwurf_welle10_voll.txt); Knopf-, Reiter- und Feldnamen aus
 * den Schluesseln, die die Oberflaeche selbst zeigt. Jeder Eintrag ist fertiges HTML. */
function eb_bausteine_schritte($seite)
{
    $k = function ($s) { return eb_e(eb_klartext($s)); };
    if ($seite === 'W') {
        /* Gruppe 3 / MQTT (0.9.37, Entwurf eb 2.5): W_S1 Eingaenge nach der Namenstabelle statt Vorlage, W_S2 die
           drei Befehle am gemeinsamen Ausgang (oder die Vorlage MQTT-Befehle) ohne Wortzeichen, W_S4 Nr. 1-5,
           16-25 und 28, W_S8 Ausgang "LoxBerry MQTT-Gateway", W_S10 dazu beide Haken im Reiter MQTT. */
        $s = array(
            array('W_S1', $k('LOX.M_S3_KURZ')),
            array('W_S2', eb_e('LoxBerry MQTT-Gateway'), $k('BEFEHL.K_VORLAGE')),
            array('W_S3', $k('REITER.EINSTELLUNGEN')),
            array('W_S4'),
            array('W_S5'),
            array('W_S6'),
            array('W_S7'),
            array('W_S8', eb_e('LoxBerry MQTT-Gateway')),
            array('W_S9', $k('BAUSTEIN.K_EINGANG')),
            array('W_S10', $k('BEFEHL.HAKEN_EIN'), $k('BEFEHL.HAKEN_STEUERN_KURZ'), $k('TEST.K_MAENGEL')),
        );
    } else {
        $s = array(
            array('SP_S1', $k('REITER.EINSTELLUNGEN'), $k('EINST.L_SPEICHER_EXTERN')),
            array('SP_S2', 11884),
            array('SP_S3'),
            array('SP_S4'),
            array('SP_S5'),
            array('SP_S6'),
            array('SP_S7', $k('BAUSTEIN.K_EINGANG')),
            array('SP_S8', $k('EINST.L_SPEICHER_EXTERN'), $k('SP.EXTERN_WERT')),
        );
    }
    $aus = array();
    foreach ($s as $e) {
        $text = eb_t('BAUSTEIN.' . $e[0]);
        $aus[] = count($e) > 1 ? vsprintf($text, array_slice($e, 1)) : $text;
    }
    return $aus;
}

/** Die Hinweise unter einer Liste (Seite "W" oder "SP"), je fertiges HTML. */
function eb_bausteine_hinweise($seite)
{
    $k = $seite === 'W'
        ? array('H_VALIDIERUNG', 'H_ODER', 'H_AUFLAGE', 'H_WIRKUNG', 'H_NOTBETRIEB',
                'H_TAT', 'H_AUS', 'H_STUFE', 'H_SPEICHER')
        : array('SP_H1', 'SP_H2', 'SP_H3', 'SP_H4', 'SP_H5');
    $h = array();
    foreach ($k as $s) { $h[] = eb_t('BAUSTEIN.' . $s); }
    return $h;
}

/**
 * Die Haus-Themen der Bremse (Energie-1, Entscheidung 25; Regeln/07
 * "Haus-Themen fuer das Zusammenspiel der Linien").
 *
 * Ohne Praefix der Linie und NIE retained - abweichend von "haus/... retained"
 * (Nr. 15), weil es Messwerte und Zeitstempel sind: ein zurueckbehaltener
 * Ueberschuss hielte nach einem Absturz Laderegeln offen (Entwurf K9).
 * Weil nichts zurueckbehalten wird, gibt es beim Abschalten und beim
 * Deinstallieren nichts abzuraeumen; fremde Haus-Themen fasst die Bremse nie an.
 *   richtung 'aus': die Bremse sendet (C4, Schalter haus_netz_ein)
 *   richtung 'ein': die Bremse liest, Absender ist Loxone (C3, speicher_extern)
 */
function eb_haus_themen()
{
    return array(
        'haus/energie/netz_w'      => array('aus', 'EB_HAUS.NETZ_W'),
        'haus/energie/ts'          => array('aus', 'EB_HAUS.TS'),
        'haus/energie/aufnahme_w'  => array('ein', 'EB_HAUS.AUFNAHME_W'),
        'haus/energie/aufnahme_ts' => array('ein', 'EB_HAUS.AUFNAHME_TS'),
    );
}

/**
 * Den Wert aus Loxone fuer "Speicher extern gefuehrt" bewerten.
 *
 * $w, $ts: was der MQTT-Zuhoerer zuletzt auf haus/energie/aufnahme_w bzw.
 * haus/energie/aufnahme_ts empfangen hat - array(text, empfangen_um) - oder
 * null. Rueckgabe: array(aufnahme_w|null, anlass, alter_s|null), anlass:
 *   gut, fehlt (nie ein Wert), ohne_ts (nie ein Zeitstempel), leer,
 *   unlesbar, unglaubhaft, ts_unlesbar, ts_zukunft, zu_alt
 *
 * Frisch heisst: der Zeitstempel ist hoechstens $grenze_s alt - am INHALT
 * (die Zeit, die Loxone hineinschreibt) UND am Empfang gemessen; es zaehlt
 * das groessere. So faellt ein Miniserver auf, der nicht mehr sendet, und
 * ebenso ein alter Wert, den ein Broker nach einem Neustart erneut zustellt.
 * Der Wert selbst darf aelter sein: Loxone sendet ihn nur bei Aenderung, und
 * solange der Zeitstempel frisch kommt, gilt er.
 *
 * Unix-Sekunden, oder Loxone-Zeit (Sekunden seit 01.01.2009, Regeln/07): die
 * wird umgerechnet. Die Bereiche ueberschneiden sich nicht (heute rund
 * 5,6e8 gegen 1,79e9). Alles andere ist ts_unlesbar.
 */
function eb_extern_bewerten($w, $ts, $jetzt, $grenze_s)
{
    if (!is_array($w) || !array_key_exists(0, $w)) { return array(null, 'fehlt', null); }
    if (!is_array($ts) || !array_key_exists(0, $ts)) { return array(null, 'ohne_ts', null); }
    list($ok, $anl) = eb_messwert_taugt($w[0]);
    if (!$ok) { return array(null, $anl === 'fehlt' ? 'leer' : $anl, null); }
    $t = str_replace(',', '.', trim((string) $ts[0]));
    if ($t === '' || !is_numeric($t)) { return array(null, 'ts_unlesbar', null); }
    $t = (float) $t;
    if ($t > 1.0e8 && $t < 1.2e9) { $t += 1230768000.0; }
    if ($t < 1.2e9 || $t > 4.0e9) { return array(null, 'ts_unlesbar', null); }
    $grenze = max(1.0, (float) $grenze_s);
    $jetzt = (float) $jetzt;
    if ($t - $jetzt > $grenze) { return array(null, 'ts_zukunft', null); }
    $empf = isset($ts[1]) ? (float) $ts[1] : 0.0;
    $alter = max($jetzt - $t, $jetzt - $empf, 0.0);
    if ($alter > $grenze) { return array(null, 'zu_alt', round($alter, 1)); }
    return array(max(0.0, eb_zahl($w[0], 0.0)), 'gut', round($alter, 1));
}

/* ==================================================================
 * Loxone-Vorlage
 *
 * Geprueefter PHP-Nachbau des LoxoneTemplateBuilder - Attributreihenfolge,
 * CRLF und der Tabulator vor den Kindelementen entsprechen dem Original.
 * ================================================================== */

function eb_xml_virtual_in_http($kopf, $cmds)
{
    $crlf = "\r\n";
    $o = '<?xml version="1.0" encoding="utf-8"?>' . $crlf;
    /* HintText vorn, Info als erstes Kind, je Befehl Unit und HintText -
     * wie die massgebliche Ausfuhr "VI_Marstek Speicher (LoxBerry-Plugin)_Test.xml"
     * (Regeln/07, Abschnitt 5). Bis 0.9.25 fehlten alle drei; ohne Unit
     * steht in Config eine nackte Zahl am Eingang. */
    $o .= '<VirtualInHttp HintText="" ';
    $o .= 'Title="' . eb_x($kopf['title']) . '" ';
    $o .= 'Comment="' . eb_x(isset($kopf['comment']) ? $kopf['comment'] : '') . '" ';
    $o .= 'Address="' . eb_x(isset($kopf['address']) ? $kopf['address'] : '') . '" ';
    $o .= 'PollingTime="' . eb_x(isset($kopf['polling']) ? $kopf['polling'] : '10') . '"';
    $o .= '>' . $crlf;
    $o .= "\t" . '<Info templateType="2" minVersion="17010727"/>' . $crlf;
    foreach ($cmds as $c) {
        $o .= "\t" . '<VirtualInHttpCmd ';
        $o .= 'Title="' . eb_x($c['title']) . '" ';
        $o .= 'Comment="' . eb_x(isset($c['comment']) ? $c['comment'] : '') . '" ';
        $o .= 'Check="' . eb_x(isset($c['check']) ? $c['check'] : ' ') . '" ';
        $o .= 'Signed="true" ';
        $o .= 'Analog="true" ';
        $o .= 'SourceValLow="0" ';
        $o .= 'DestValLow="0" ';
        $o .= 'SourceValHigh="1" ';
        $o .= 'DestValHigh="1" ';
        $o .= 'DefVal="0" ';
        $o .= 'MinVal="' . eb_x(isset($c['min']) ? $c['min'] : '-100') . '" ';
        $o .= 'MaxVal="' . eb_x(isset($c['max']) ? $c['max'] : '100') . '" ';
        $o .= 'Unit="' . eb_x('<v>' . ((isset($c['unit']) && $c['unit'] !== '') ? ' ' . $c['unit'] : '')) . '" ';
        $o .= 'HintText=""';
        $o .= '/>' . $crlf;
    }
    $o .= '</VirtualInHttp>' . $crlf;
    return $o;
}

/**
 * Die Summenfelder.
 *
 * NETZ geht ausdruecklich ins Minus - das ist die Einspeisung und der
 * eigentliche Gegenstand des Plugins. Eine Untergrenze von 0 machte aus
 * jeder Einspeisung stillschweigend eine Null.
 * WIRKUNG kennt -1 fuer "gestellt, aber nichts passiert"; auch das darf
 * nicht auf 0 ("noch offen") gequetscht werden.
 */
function eb_felder()
{
    return array(
        'EIN'         => array('',  0,       1,       'EB_FELD.EIN', 'EB_TITEL.EIN'),
        'NETZ'        => array('W', -200000, 200000,  'EB_FELD.NETZ', 'EB_TITEL.NETZ'),
        /* Gruppe 3 (0.9.37, Entwurf eb 2.3): -1 = nicht gemessen, ueber MQTT und in der HTTP-Zeile. */
        'ERZEUGUNG'   => array('W', -1,      200000,  'EB_FELD.ERZEUGUNG', 'EB_TITEL.ERZEUGUNG'),
        'UEBERSCHUSS' => array('W', -200000, 200000,  'EB_FELD.UEBERSCHUSS', 'EB_TITEL.UEBERSCHUSS'),
        'GRENZE'      => array('W', 0,       200000,  'EB_FELD.GRENZE', 'EB_TITEL.GRENZE'),
        'LADESOLL'    => array('W', 0,       200000,  'EB_FELD.LADESOLL', 'EB_TITEL.LADESOLL'),
        'NOTFALL'     => array('',  0,       1,       'EB_FELD.NOTFALL', 'EB_TITEL.NOTFALL'),
        'WIRKUNG'     => array('',  -1,      1,       'EB_FELD.WIRKUNG', 'EB_TITEL.WIRKUNG'),
        'ALTER'       => array('s', -1,      86400,   'EB_FELD.ALTER', 'EB_TITEL.ALTER'),
        /* MESSALTER ist das Alter des ZAEHLERWERTS, ALTER das des
         * Durchlaufs. Bis 0.9.4 gab es nur das zweite - damit liess sich
         * im Miniserver nicht unterscheiden, ob der Dienst steht oder ob
         * ihm der Zaehler weggebrochen ist. -1 heisst: kein Wert. */
        'MESSALTER'   => array('s', -1,      86400,   'EB_FELD.MESSALTER', 'EB_TITEL.MESSALTER'),
        /* TAT als Zahl: 0 nichts, 1 Speicher, 2 abregeln, 3 freigeben.
         * Den Anlass gab es bisher nur als Text ueber MQTT. */
        'TAT'         => array('',  0,       3,       'EB_FELD.TAT', 'EB_TITEL.TAT'),
        /* GESTELLT ist die Summe dessen, was WIRKLICH an die Geraete ging.
         * Sie kann kleiner sein als GRENZE, wenn eine Spitzenleistung
         * deckelt - GRENZE allein sagt das nicht. */
        'GESTELLT'    => array('W', -1,      200000,  'EB_FELD.GESTELLT', 'EB_TITEL.GESTELLT'),
        /* 1 der Speicher folgt dem Ladesoll, 0 er folgt nachweislich
         * nicht, -1 in diesem Durchlauf nicht geprueft. */
        'SPEICHER'    => array('',  -1,      1,       'EB_FELD.SPEICHER', 'EB_TITEL.SPEICHER'),
        /* 1, wenn gerade der Ersatzzaehler benutzt wird. Ein Ersatzweg, den
         * niemand sieht, wird unbemerkt zum Normalfall. */
        'ERSATZ'      => array('',  0,       1,       'EB_FELD.ERSATZ', 'EB_TITEL.ERSATZ'),
        /* Die gewaehlte Zielstufe, 0 bis 2. */
        'STUFE'       => array('',  0,       2,       'EB_FELD.STUFE', 'EB_TITEL.STUFE'),
        'ZIEL'        => array('W', 0,       200000,  'EB_FELD.ZIEL', 'EB_TITEL.ZIEL'),
        /* Lebenszeichen nach Regeln/07, seit 0.9.20. OK: der letzte Durchlauf
         * hatte einen Zaehlerwert. ZAEHLER laeuft je Durchlauf 0..999 um -
         * steht er, steht der Dienst, auch wenn der Miniserver die letzte
         * Antwort noch im Speicher hat. */
        'OK'          => array('',  0,       1,       'EB_FELD.OK', 'EB_TITEL.OK'),
        'ZAEHLER'     => array('',  0,       999,     'EB_FELD.ZAEHLER', 'EB_TITEL.ZAEHLER'),
    );
}

/**
 * Eine Adresse abrufen und den HTTP-Code aus den Kopfzeilen lesen.
 * Rueckgabe: array(Inhalt oder false, Code; 0 = kein Code erkennbar).
 *
 * Seit 0.9.26 ueber fopen() und stream_get_meta_data() statt ueber
 * die alte Kopfzeilen-Variable von PHP: 8.5 meldet sie schon beim
 * Uebersetzen als ueberholt ("Deprecated", noch vor error_reporting()),
 * und PHP 9 soll sie abschaffen - dann hiesse jeder Code 0. Die
 * Ersatzfunktion http_get_last_response_headers() gibt es unter 7.4
 * nicht, und schon ihre blosse Erwaehnung neben der alten Variable
 * loeste die Meldung aus. Die Kopfzeilen im wrapper_data gibt es in
 * beiden Fassungen; Zeitschranke und ignore_errors wirken ueber denselben
 * Kontext wie bei file_get_contents().
 */
function eb_http_abruf($url, $ctx)
{
    $fp = @fopen($url, 'r', false, $ctx);
    if ($fp === false) { return array(false, 0); }
    $meta = @stream_get_meta_data($fp);
    $t = @stream_get_contents($fp);
    @fclose($fp);
    $code = 0;
    $kopf = (is_array($meta) && isset($meta['wrapper_data']) && is_array($meta['wrapper_data']))
        ? $meta['wrapper_data'] : array();
    foreach ($kopf as $z) {
        if (is_string($z) && preg_match('#^HTTP/\S+\s+([0-9]{3})#', $z, $m)) { $code = (int) $m[1]; }
    }
    return array($t, $code);
}

function eb_klartext($schluessel)
{
    return trim(strip_tags(html_entity_decode(eb_t($schluessel), ENT_QUOTES, 'UTF-8')));
}

/**
 * Eine Meldung fuer die maskierte Ausgabe: Auszeichnung weg, dann maskiert.
 * 17 Sprachschluessel mit <b>/<span> liefen bis 0.9.25 durch eb_e() - der
 * Anwender las rohe Tags (Vorlage anwenden, abgelehnte Sicherung, Maengel).
 */
function eb_meldung_e($t)
{
    return eb_e(trim(strip_tags(html_entity_decode((string) $t, ENT_QUOTES, 'UTF-8'))));
}

/**
 * Einmalmeldung nach dem POST (Regeln/04): eine Datei im Datenordner,
 * 0600 (die Testausgabe kann das Wortzeichen tragen), beim folgenden GET
 * gelesen UND geloescht; aelter als 120 s wird verworfen.
 * Seit dem B-Nachzug (X-2) reisen darin nach einer Beanstandung auch die
 * eingetippten Werte des einen Formulars ('eingaben', sonst null).
 */
function eb_einmal_schreiben($meldungen, $fehler, $test, $eingaben = null)
{
    $p = eb_paths();
    return eb_json_schreiben($p['datadir'] . '/einmalmeldung.json', array(
        'zeit' => time(), 'meldungen' => array_values($meldungen),
        'fehler' => array_values($fehler), 'test' => (string) $test,
        'eingaben' => is_array($eingaben) ? $eingaben : null), 0600);
}

function eb_einmal_lesen()
{
    $f = eb_paths()['datadir'] . '/einmalmeldung.json';
    if (!is_file($f)) { return null; }
    $d = json_decode((string) @file_get_contents($f), true);
    @unlink($f);
    if (!is_array($d) || !isset($d['zeit']) || abs(time() - (int) $d['zeit']) > 120) { return null; }
    return array(
        'meldungen' => isset($d['meldungen']) && is_array($d['meldungen']) ? $d['meldungen'] : array(),
        'fehler' => isset($d['fehler']) && is_array($d['fehler']) ? $d['fehler'] : array(),
        'test' => isset($d['test']) ? (string) $d['test'] : '',
        'eingaben' => isset($d['eingaben']) && is_array($d['eingaben']) ? $d['eingaben'] : array(),
    );
}

/** Der Rechner, unter dem der Miniserver den LoxBerry erreicht: http://<Name>.
 * Welle Bild 10 VOLL (0.9.34): aus eb_endpunkt() herausgeloest, weil die Steuervorlage
 * Adresse (Rechner) und Befehl (Weg) getrennt traegt. Die Ausgabe von eb_endpunkt() ist
 * unveraendert. */
function eb_endpunkt_basis()
{
    $host = isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] !== ''
        ? preg_replace('/[^A-Za-z0-9\.\-:]/', '', (string) $_SERVER['HTTP_HOST'])
        : (gethostname() ?: 'loxberry');
    return 'http://' . $host;
}

/** Der Weg zum Endpunkt auf diesem Rechner: /plugins/<Ordner>/index.php. */
function eb_endpunkt_pfad()
{
    $p = eb_paths();
    return '/plugins/' . $p['plugin'] . '/index.php';
}

function eb_endpunkt()
{
    return eb_endpunkt_basis() . eb_endpunkt_pfad();
}

/**
 * Der Suchtext eines Feldes fuer einen virtuellen Eingang in Loxone.
 *
 * Das Trennzeichen ist Pflicht. Loxone sucht woertlich und nimmt die
 * ERSTE Fundstelle: ohne das Semikolon traefe das Muster fuer ALTER in
 * dieser Antwortzeile zuerst den Namen, der auf ALTER endet - der
 * virtuelle Eingang laese still den falschen Wert. Die Antwortzeile
 * traegt vor jedem Feldnamen ein Semikolon, auch vor dem ersten.
 *
 * Gemessen am 04.09.2026: von den 18 Feldnamen der Antwortzeile endet
 * genau einer auf einen anderen. Heute rettete allein die Reihenfolge im
 * sprintf; ein neues Feld oder ein Umsortieren haette es gekippt. Der
 * Reiter Test misst die Eindeutigkeit jetzt selbst nach.
 */
function eb_check($feld)
{
    return '\i;' . $feld . '=\i\v';
}

/** Der Titel der Vorlage (Kopf des virtuellen HTTP-Eingangs). Welle Bild 8: auch die
 * Baustein-Liste nennt ihn - aus derselben Quelle wie die Vorlage. */
function eb_vorlage_titel()
{
    return 'Einspeisebremse';
}

function eb_vorlage()
{
    $cmds = array();
    foreach (eb_felder() as $feld => $info) {
        /* Der Titel ist das, was in Loxone Config im Baum steht - er gehoert
         * lesbar. Die technische Kennung (EB_NETZ) steht im Kommentar, wo sie
         * hingehoert: sie taucht in der Antwortzeile auf, nicht im Baustein. */
        $cmds[] = array(
            'title'   => eb_klartext($info[4]),
            'comment' => 'EB_' . $feld . ' - ' . eb_klartext($info[3])
                       . ($info[0] !== '' ? ' [' . $info[0] . ']' : ''),
            'check'   => eb_check($feld),
            'min'     => $info[1],
            'max'     => $info[2],
            'unit'    => $info[0],
        );
    }
    foreach (eb_steller() as $nr => $s) {
        /* Lesbarer Titel aus dem Namen, den der Mensch vergeben hat. Die
         * Platznummer steht im Kommentar und im Pruefausdruck; dass zwei
         * Geraete nicht denselben Namen tragen, misst der Reiter Test nach. */
        $kurz = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $s['name']));
        if ($kurz === '') { $kurz = 'STELLER'; }
        $kurz = substr($kurz, 0, 12) . '_S' . $nr;
        $cmds[] = array(
            'title'   => sprintf(eb_klartext('EB_TITEL.S_WATT'), $s['name']),
            'comment' => 'EB_' . $kurz . '_WATT - ' . eb_klartext('EB_FELD.S_WATT') . ' [W]',
            'check'   => eb_check('S' . $nr . 'W'),
            'min'     => 0, 'max' => 200000,
            'unit'    => 'W',
        );
        $cmds[] = array(
            'title'   => sprintf(eb_klartext('EB_TITEL.S_OK'), $s['name']),
            'comment' => 'EB_' . $kurz . '_OK - ' . eb_klartext('EB_FELD.S_OK'),
            'check'   => eb_check('S' . $nr . 'OK'),
            'min'     => 0, 'max' => 1,
        );
    }
    $adresse = eb_endpunkt() . '?token=' . eb_token() . '&aktion=status';
    return array('VI_EINSPEISEBREMSE.xml', eb_xml_virtual_in_http(array(
        'title'   => eb_vorlage_titel(),
        'address' => $adresse,
        'polling' => '10',
        'comment' => sprintf(eb_klartext('EB_XML.KOPF'), date('d.m.Y')),
    ), $cmds));
}

/* ==================================================================
 * Die Steuervorlage (Welle Bild 10 VOLL, 0.9.34, neue Faehigkeit)
 *
 * Ein virtueller Ausgang "Einspeisebremse steuern" mit den drei Befehlen,
 * die der Endpunkt (webfrontend/html/index.php) schon immer annimmt:
 * Regelung ein, Regelung aus, Zielstufe 0/1/2. Bis 0.9.33 nannte Schritt 4
 * den Ausgang nur in Worten. Inhalt wie im LoxBerry-Plugins Musterprojekt
 * (Musterprojekt/vorlagen/VQ_einspeisebremse_steuern.xml); Adresse und
 * Wortzeichen traegt das Plugin selbst ein - wie bei der Eingangsvorlage.
 * Am Endpunkt aendert sich nichts: ein Wattwert von aussen bleibt verboten.
 * ================================================================== */

/** Der Titel der Steuervorlage. Die Baustein-Liste nennt ihn aus derselben Quelle. */
function eb_vorlage_steuern_titel()
{
    return 'Einspeisebremse steuern';
}

/**
 * Die drei Befehle der Steuervorlage - EINE Quelle fuer Vorlage und Baustein-Liste.
 * Je Befehl: Titel, Kommentar, Abfrage am Endpunkt, analog. Titel und Kommentare wie
 * im Musterprojekt und, wie die Bausteinnamen der Liste, in beiden Sprachen gleich.
 * <v.0>: ganze Zahl ohne Nachkommastelle - der Endpunkt nimmt nur "0", "1" oder "2".
 */
function eb_steuer_befehle()
{
    return array(
        'EIN'   => array('Regelung einschalten',
                         'Regelung ein; das Plugin lehnt ab, solange ein sperrender Mangel besteht',
                         'aktion=ein&wert=1', false),
        'AUS'   => array('Regelung ausschalten', 'Regelung aus; gibt die Anlage einmal ganz frei',
                         'aktion=ein&wert=0', false),
        'STUFE' => array('Zielstufe wählen', 'Stufe 0, 1 oder 2 (Werte im Reiter Einstellungen)',
                         'aktion=stufe&wert=<v.0>', true),
    );
}

/**
 * VirtualOut in der Hausform (wie zd_xml_virtual_out() der Linie ZendureSolarFlow,
 * dort gegen einen echten Export gemessen): Wurzel HintText, Title, Comment, Address,
 * CmdInit, CloseAfterSend, CmdSep; erstes Kind Info templateType="3"; je Befehl Title,
 * Comment, CmdOnMethod, CmdOn, CmdOffMethod, CmdOff, Analog, Repeat, RepeatRate, HintText.
 * CRLF und Tabulator wie eb_xml_virtual_in_http(). CloseAfterSend="true" wie die
 * Musterprojekt-Datei: jeder Befehl ist ein einzelner GET.
 */
function eb_xml_virtual_out($kopf, $cmds)
{
    $crlf = "\r\n";
    $o = '<?xml version="1.0" encoding="utf-8"?>' . $crlf;
    $o .= '<VirtualOut HintText="" ';
    $o .= 'Title="' . eb_x($kopf['title']) . '" ';
    $o .= 'Comment="' . eb_x(isset($kopf['comment']) ? $kopf['comment'] : '') . '" ';
    $o .= 'Address="' . eb_x(isset($kopf['address']) ? $kopf['address'] : '') . '" ';
    $o .= 'CmdInit="" CloseAfterSend="true" CmdSep=""';
    $o .= '>' . $crlf;
    $o .= "\t" . '<Info templateType="3" minVersion="17010727"/>' . $crlf;
    foreach ($cmds as $c) {
        $o .= "\t" . '<VirtualOutCmd ';
        $o .= 'Title="' . eb_x($c['title']) . '" ';
        $o .= 'Comment="' . eb_x(isset($c['comment']) ? $c['comment'] : '') . '" ';
        $o .= 'CmdOnMethod="GET" ';
        $o .= 'CmdOn="' . eb_x(isset($c['on']) ? $c['on'] : '') . '" ';
        $o .= 'CmdOffMethod="GET" ';
        $o .= 'CmdOff="" ';
        $o .= 'Analog="' . (!empty($c['analog']) ? 'true' : 'false') . '" ';
        $o .= 'Repeat="0" RepeatRate="0" HintText=""';
        $o .= '/>' . $crlf;
    }
    $o .= '</VirtualOut>' . $crlf;
    return $o;
}

/** Die Steuervorlage fuer den Import in Loxone Config. Rueckgabe: array(name, inhalt).
 * Schaltet nichts; liest nur das Wortzeichen (eb_token(), wie eb_vorlage()). */
function eb_vorlage_steuern()
{
    $cmds = array();
    foreach (eb_steuer_befehle() as $b) {
        $cmds[] = array(
            'title'   => $b[0],
            'comment' => $b[1],
            'on'      => eb_endpunkt_pfad() . '?token=' . eb_token() . '&' . $b[2],
            'analog'  => $b[3],
        );
    }
    return array('VQ_einspeisebremse_steuern.xml', eb_xml_virtual_out(array(
        'title'   => eb_vorlage_steuern_titel(),
        'comment' => 'LoxBerry-Plugin Einspeisebremse',
        'address' => eb_endpunkt_basis(),
    ), $cmds));
}

/** Die Statuszeile fuer den Miniserver. */
function eb_zeile($stand)
{
    $w = function ($v) { return ($v === null || !is_numeric($v)) ? '-' : (string) (int) round($v); };
    $h = function ($k) use ($stand) { return isset($stand[$k]) ? $stand[$k] : null; };
    /* Gruppe 3 (0.9.37, Entwurf eb 2.3/E2): ERZEUGUNG und GESTELLT ohne Wert -1 statt "-" (Loxone las "-"
     * als 0, und 0 W Erzeugung ist eine falsche Aussage). NETZ und UEBERSCHUSS behalten "-" (E4: -1 W
     * waere ein echter Wert), ebenso GRENZE und LADESOLL. */
    $m1 = function ($v) { return ($v === null || !is_numeric($v)) ? '-1' : (string) (int) round($v); };
    $o = sprintf("EINSPEISEBREMSE;EIN=%d;NETZ=%s;ERZEUGUNG=%s;UEBERSCHUSS=%s;GRENZE=%s;LADESOLL=%s;NOTFALL=%d;WIRKUNG=%s;ALTER=%d;MESSALTER=%s;TAT=%d;GESTELLT=%s;SPEICHER=%d\n",
        empty($stand['ein']) ? 0 : 1,
        $w($h('netz')), $m1($h('erzeugung')), $w($h('ueberschuss_w')),
        $w($h('drossel_w')), $w($h('lade_soll_w')),
        empty($stand['notfall']) ? 0 : 1,
        $h('wirkung') === null ? '-' : (string) (int) $h('wirkung'),
        eb_alter(),
        $h('netz_alter') === null ? '-1' : (string) (int) round($h('netz_alter')),
        (int) $h('tat'),
        $m1($h('gestellt_w')),
        $h('speicher_folgt') === null ? -1 : (int) $h('speicher_folgt'));
    /* "STATUS;" vorn: die Suchtexte lauten \i;NAME=\i, und bis 0.9.19
     * begann diese Zeile mit "ERSATZ=" - ohne Semikolon davor traf der
     * Suchtext fuer ERSATZ nie (gemessen 17.09.2026). */
    $o .= sprintf("STATUS;ERSATZ=%d;STUFE=%d;ZIEL=%d;OK=%d;ZAEHLER=%d\n",
        empty($stand['ersatz']) ? 0 : 1,
        (int) $h('stufe'), (int) $h('ziel_w'),
        $h('netz') === null ? 0 : 1, (int) $h('zaehler'));
    foreach ((array) (isset($stand['steller']) ? $stand['steller'] : array()) as $nr => $e) {
        $o .= sprintf("STELLER%d;S%dW=%s;S%dOK=%s\n",
            (int) $nr, (int) $nr, $w(isset($e['watt']) ? $e['watt'] : null),
            (int) $nr, $w(isset($e['ok']) ? $e['ok'] : null));
    }
    return $o;
}

/* ==================================================================
 * Sprache - Englisch ist die Rueckfallebene, nicht Deutsch
 * ================================================================== */

function eb_sprache()
{
    $s = 'de';
    if (class_exists('LBSystem', false) && method_exists('LBSystem', 'lblanguage')) {
        $s = LBSystem::lblanguage();
    } elseif (getenv('LBLANG')) {
        $s = getenv('LBLANG');
    }
    $s = strtolower(substr((string) $s, 0, 2));
    return in_array($s, array('de', 'en'), true) ? $s : 'en';
}

/**
 * Der Ordner mit den Sprachdateien.
 *
 * Gesucht wird der Ordner, der wirklich eine language_de.ini enthaelt -
 * nicht einer, aus dem man auf ihn schliessen koennte. Genau daran ist das
 * Kodi-Plugin gescheitert: dort wurde vom Konfigurations- auf den
 * Vorlagenordner geschlossen, und die ganze Oberflaeche stand
 * unbeschriftet da, ohne dass irgendwo ein Fehler auftauchte.
 */
function eb_langdir()
{
    static $gefunden = null;
    if ($gefunden !== null) { return $gefunden; }
    $p = eb_paths();
    $k = array();
    /* Nur der GELESENE Ordnername, dahinter die eigenen Sprachdateien (Archiv).
     * Bis 0.9.21 stand hier zusaetzlich fest templates/plugins/einspeisebremse -
     * eine Zweitinstallation einspeisebremse01 las damit die Sprachdateien der
     * ersten (Fall S1). */
    if ($p['home'] !== '') {
        $k[] = $p['home'] . '/templates/plugins/' . $p['plugin'] . '/lang';
    }
    $k[] = dirname(dirname(__DIR__)) . '/templates/lang';
    /* 0.9.50: der dritte Kandidat (drei Ebenen ueber diesem Ordner, dann templates/lang) ist entfallen. Er traf nie: im
     * Archiv liegt dort der Ordner ueber dem Plugin, installiert <LB>/webfrontend - ohne templates (gemessen am Geraet
     * 05.09.2026, Geraet/2026-09-05/06_baum_tiefe2.txt; Befund Pruefung-Konstanten-Bau-20261122/bauart_lauf3.txt). */
    foreach ($k as $d) {
        if (is_file($d . '/language_de.ini') || is_file($d . '/language_en.ini')) {
            $gefunden = $d;
            return $gefunden;
        }
    }
    $gefunden = '';
    return $gefunden;
}

function eb_sprache_fehlt() { return eb_langdir() === ''; }

function eb_t($schluessel)
{
    static $texte = null;
    if ($texte === null) {
        $pfad = eb_langdir();
        $texte = $pfad !== ''
            ? @parse_ini_file($pfad . '/language_' . eb_sprache() . '.ini', true, INI_SCANNER_RAW)
            : array();
        if (!is_array($texte)) { $texte = array(); }
        $rueck = $pfad !== ''
            ? @parse_ini_file($pfad . '/language_en.ini', true, INI_SCANNER_RAW) : array();
        if (is_array($rueck)) { $texte = array_replace_recursive($rueck, $texte); }
        foreach ($texte as $ab => $paare) {
            if (!is_array($paare)) { continue; }
            foreach ($paare as $s => $w) { $texte[$ab][$s] = trim((string) $w, '"'); }
        }
    }
    $teile = array_pad(explode('.', $schluessel, 2), 2, '');
    return isset($texte[$teile[0]][$teile[1]]) ? $texte[$teile[0]][$teile[1]] : $schluessel;
}


/**
 * Eine Sicherungsdatei einlesen - und dabei NICHTS durchgehen lassen.
 *
 * Die sieben Punkte aus REGELN_2, und der wichtigste ist der dritte: eine
 * halb gueltige Datei ueberschreibt GAR NICHTS. Wer eine Sicherung
 * zurueckspielt, will entweder den ganzen Stand oder gar keinen - eine zur
 * Haelfte uebernommene Konfiguration ist schlimmer als die alte, und man
 * sieht es ihr nicht an.
 *
 * Unbekannte Schluessel sind eine Beanstandung, kein stiller Verlust: sie
 * stammen aus einer anderen Fassung oder einem anderen Plugin.
 *
 * Rueckgabe: array(Konfiguration|null, Beanstandungen[], uebernommene Werte).
 */
/**
 * Taugt ein Wert ueberhaupt fuer diese Konfiguration?
 *
 * Erste Stufe, unabhaengig vom Schluessel: kein Objekt, keine
 * Steuerzeichen, nicht endlos lang. Die zweite Stufe (welcher Wert ist
 * fuer DIESEN Schluessel zulaessig) steht in eb_wert_pruefen().
 */
function eb_wert_taugt($w)
{
    if (is_object($w)) { return false; }
    /* null ist KEIN unbrauchbarer Wert: bei den Quellenfeldern heisst es
     * "nicht eingerichtet", und eb_vorgaben() liefert es selbst. Ob null
     * an DIESER Stelle zulaessig ist, entscheidet eb_wert_pruefen(). */
    if (is_null($w) || is_array($w)) { return true; }
    if (is_bool($w) || is_int($w) || is_float($w)) { return true; }
    $s = (string) $w;
    if (strlen($s) > 4096) { return false; }
    return preg_match('/[\x00-\x08\x0A-\x1F\x7F]/', $s) !== 1;
}

/**
 * Ein Stellglied aus einer Sicherung: jedes Feld einzeln. Rueckgabe '' oder
 * der Grund. Fehlende Felder sind erlaubt (eb_config() ergaenzt sie aus
 * eb_steller_vorgabe()), falsche nicht.
 */
function eb_steller_feld_pruefen($s)
{
    if (!is_array($s)) { return 'kein Feld'; }
    $bekannt = array_keys(eb_steller_vorgabe());
    $bekannt[] = 'aktiv';   // Altlast bis 0.9.x, eb_config() entfernt es
    foreach ($s as $f => $v) {
        if (!in_array((string) $f, $bekannt, true)) { return 'unbekanntes Feld ' . $f; }
        if (is_array($v) || is_object($v)) { return $f . ' ist kein einfacher Wert'; }
        if (is_string($v) && preg_match('/[\x00-\x1F\x7F]/', $v) === 1) { return $f . ' mit Steuerzeichen'; }
    }
    if (isset($s['art']) && !isset(eb_stellarten()[(string) $s['art']])) { return 'Art ' . $s['art'] . ' unbekannt'; }
    if (isset($s['einheit']) && !isset(eb_einheiten()[(string) $s['einheit']])) { return 'Einheit unbekannt'; }
    foreach (array('spitze_w', 'anteil', 'auffrisch_s', 'stilllegen') as $f) {
        if (isset($s[$f]) && !is_numeric($s[$f])) { return $f . ' keine Zahl'; }
    }
    return '';
}

/** Eine Messquelle aus einer Sicherung, Feld fuer Feld. */
function eb_quelle_feld_pruefen($q)
{
    $bekannt = array_keys(eb_quelle_vorgabe());
    foreach ($q as $f => $v) {
        if (!in_array((string) $f, $bekannt, true)) { return 'unbekanntes Feld ' . $f; }
        if (is_array($v) || is_object($v)) { return $f . ' ist kein einfacher Wert'; }
        if (is_string($v) && preg_match('/[\x00-\x1F\x7F]/', $v) === 1) { return $f . ' mit Steuerzeichen'; }
    }
    if (isset($q['art']) && !isset(eb_quellarten()[(string) $q['art']])) { return 'Art ' . $q['art'] . ' unbekannt'; }
    if (isset($q['faktor']) && !is_numeric($q['faktor'])) { return 'Faktor keine Zahl'; }
    if (isset($q['invertieren']) && !in_array($q['invertieren'], array(0, 1, '0', '1', true, false), true)) {
        return 'invertieren nur 0 oder 1';
    }
    return '';
}

/**
 * Ist der Wert fuer DIESEN Schluessel zulaessig?
 *
 * Geprueft wird gegen dieselbe Erwartung, die eb_config() ohnehin kennt -
 * Zahlenbereiche, Aufzaehlungen, Feldform. Rueckgabe: '' oder der Grund.
 */
function eb_wert_pruefen($k, $w)
{
    $zahl = array('ziel_w' => array(0, 1000000), 'ziel1_w' => array(0, 1000000),
        'ziel2_w' => array(0, 1000000), 'totband_w' => array(0, 10000),
        'rampe_ab_w' => array(10, 1000000), 'rampe_auf_w' => array(10, 1000000),
        'drossel_min_w' => array(0, 1000000), 'notfall_s' => array(5, 3600),
        'notfall_w' => array(0, 1000000), 'soc_max' => array(10, 100),
        'lade_max_w' => array(0, 1000000), 'wirkung_s' => array(5, 600),
        'frei_w' => array(0, 1000000), 'quelle_alter_s' => array(10, 86400),
        'takt' => array(2, 300), 'stufe' => array(0, 2), 'extern_wirkung_s' => array(5, 600));
    if (isset($zahl[$k])) {
        if ($w === null) { return 'fehlt'; }
        if (!is_numeric($w)) { return 'keine Zahl'; }
        $v = (float) $w;
        if ($v < $zahl[$k][0] || $v > $zahl[$k][1]) {
            return 'ausserhalb ' . $zahl[$k][0] . '..' . $zahl[$k][1];
        }
        return '';
    }
    if ($k === 'schaubild') { return implode(' ', array_map(function ($x) { return schaubild_t($x, array('t' => 'eb_t')); }, schaubild_block_pruefen($w))); }
    if (in_array($k, array('ein', 'speicher_zuerst', 'mqtt_ein', 'bilanz_ein',
                           'verlauf_ein', 'speicher_extern', 'haus_netz_ein', 'steller_von_ein',
                           'befehle_mqtt_ein', 'befehle_mqtt_steuern'), true)) {
        return in_array($w, array(0, 1, '0', '1', true, false), true) ? '' : 'nur 0 oder 1';
    }
    if ($k === 'aktionstoken') {
        if ($w === null) { return 'fehlt'; }
        if (!is_string($w)) { return 'keine Zeichenkette'; }
        /* Weit gefasst, wie Token wirklich aussehen - ein zu enges Muster
         * verwirft ein gueltiges Token, und der Schaden ist derselbe wie
         * bei einem verlorenen. Leer ist zulaessig: das heisst "kein Token
         * gesichert", nicht "unzulaessiger Wert". */
        return preg_match('/^[A-Za-z0-9_.\-]{0,64}$/', $w) === 1 ? '' : 'unzulaessige Zeichen';
    }
    if ($k === 'mqtt_topic') {
        /* 0.9.51: kein Praefix auf einem gemeinsamen Bereich unter haus/ (Regeln/07) - wie im Formular;
         * eb_wert_pruefen() dient nur dem Zurueckspielen. */
        if (is_string($w) && hb_bereich($w) !== '') {
            return sprintf(eb_t('HAUSBEREICH.SICH_W'), hb_bereich($w));
        }
        return (is_string($w) && preg_match('#^[a-zA-Z0-9_/\-]{0,128}$#', $w) === 1)
            ? '' : 'unzulaessiges Thema';
    }
    /* Bis 0.9.25 nur "ist ein Feld". Eine Sicherung mit steller[0].art = []
     * wurde angenommen; unter PHP 8 starb danach jeder Aufruf von
     * eb_config() an einem TypeError (isset mit Feld als Schluessel) -
     * Oberflaeche, Endpunkt und Dienst. Gemessen 28.09.2026. */
    if ($k === 'steller') {
        if (!is_array($w) || count($w) > EB_STELLER) { return 'kein Feld'; }
        foreach ($w as $i => $s) {
            /* SEIT 0.9.44: nur die Plaetze, die die Oberflaeche fuehrt (0 bis EB_STELLER - 1). Bis 0.9.43 nahm
             * eine Sicherung mit "steller": {"7": {...}} ein achtes Stellglied an, das eb_steller() stellte und
             * die Oberflaeche nie zeigte; der Schluessel "x" ueberschrieb Stellglied 1. */
            if (!is_int($i) || $i < 0 || $i >= EB_STELLER) {
                return 'Stellglied an unzulaessigem Platz ' . substr((string) $i, 0, 20);
            }
            $g = eb_steller_feld_pruefen($s);
            if ($g !== '') { return 'Stellglied ' . ((int) $i + 1) . ': ' . $g; }
        }
        return '';
    }
    if ($k === 'sp_steller') { return is_array($w) ? eb_steller_feld_pruefen($w) : 'kein Feld'; }
    /* Die sieben Quellenfelder: ein Feld, oder null fuer "nicht
     * eingerichtet". Beides ist gueltig - eb_quelle_richten() macht
     * daraus beim Lesen ein vollstaendiges Feld. */
    if (array_key_exists($k, eb_quellenfelder())) {
        if ($w === null) { return ''; }
        return is_array($w) ? eb_quelle_feld_pruefen($w) : 'kein Feld';
    }
    if (in_array($k, array('ein', 'speicher_zuerst', 'mqtt_ein', 'bilanz_ein',
                           'verlauf_ein', 'speicher_extern', 'haus_netz_ein', 'steller_von_ein',
                           'befehle_mqtt_ein', 'befehle_mqtt_steuern', 'mqtt_topic'), true)) {
        return 'unbrauchbarer Wert';
    }
    return (is_scalar($w) || is_array($w)) ? '' : 'unbrauchbarer Wert';
}

/**
 * Eine Sicherungsdatei einlesen - und dabei NICHTS durchgehen lassen.
 *
 * Die sieben Punkte aus REGELN_2, und der wichtigste ist der dritte: eine
 * halb gueltige Datei ueberschreibt GAR NICHTS. Wer eine Sicherung
 * zurueckspielt, will entweder den ganzen Stand oder gar keinen.
 *
 * Bis 0.9.17 wurde nur die SCHLUESSELMENGE geprueft, und auch die nur in
 * eine Richtung. Gemessen am 04.09.2026: eine Datei mit einem einzigen
 * Schluessel wurde angenommen, "1 Werte uebernommen" gemeldet - und die
 * uebrigen 31 gingen still auf Werk, darunter das Aktionstoken. Ein
 * Aktionstoken als Feld statt als Text ueberlebte, und (string) machte
 * daraus das Wort "Array"; damit war der Endpunkt fuer jeden offen.
 * Deshalb jetzt drei Wachen: alle Schluessel muessen da sein, jeder Wert
 * wird geprueft, und der lesbare Kopf wird uebergangen statt beanstandet.
 */
/** Die Schluessel der Sprachansagen in der Hauptkonfiguration. */
function eb_ansage_schluessel()
{
    return array('tts', 'ansage_regeln', 'ansage_haken', 'meldung', 'ansage_token_herkunft', 'ansage_aus_datei');
}

/** Die Vorgaben: nie gesetzt = ab Werk EIN. Ein gespeicherter Block bleibt, auch 'aus'. */
function eb_ansage_vorgaben()
{
    return array('tts' => ansage_werk_block(), 'ansage_regeln' => ansage_regeln_vorgaben(), 'ansage_haken' => array('notfall' => 1), 'meldung' => meld_vorgaben(eb_meld_haken_vorgabe(), eb_meld_haken_vorgabe()), 'ansage_token_herkunft' => array(), 'ansage_aus_datei' => 0);
}

/** Der Satz, warum ein Schluessel der Sprachansagen nicht gilt (nie ein Wert); ohne Kennung des Moduls der allgemeine Satz. */
function eb_ansage_warum($k, $w)
{
    $g = '';
    if ($k === 'tts' && is_array($w)) { ansage_wert_pruefen(ansage_sicherung_bereinigen($w), $g, eb_ansage_modi()); }
    if ($k === 'ansage_regeln' && is_array($w)) { ansage_regeln_wert($w, $g); }
    if ($g === '') { return eb_t('ANSAGEPLUGIN.M_FEHL'); }
    $t = ansage_kennung_text($g, eb_ansage_k());
    return strpos($t, $k . '.') === 0 ? $t : $k . ': ' . $t;
}

/** Wertpruefung fuer die Sprachansagen: null = nicht meine Schluessel, sonst tauglich ja/nein. */
function eb_ansage_wert($k, $w)
{
    if (!in_array((string) $k, eb_ansage_schluessel(), true)) { return null; }
    if ((string) $k === 'meldung') { return !meld_block_pruefen($w, eb_ansage_anlaesse()); }     // 0.9.51
    $g = '';
    switch ((string) $k) {
        case 'tts':
            return is_array($w) && ansage_wert_pruefen($w, $g, eb_ansage_modi()) !== null;
        case 'ansage_regeln':
            return is_array($w) && ansage_regeln_wert($w, $g) !== null;
        case 'ansage_haken':
            if (!is_array($w)) { return false; }
            foreach ($w as $a => $v) {
                if (!array_key_exists($a, array('notfall' => 1)) || !in_array($v, array(0, 1, '0', '1'), true)) { return false; }
            }
            return true;
        case 'ansage_token_herkunft':
            return is_array($w);
        case 'ansage_aus_datei':
            return in_array($w, array(0, 1, '0', '1'), true);
    }
    return false;
}

/**
 * Die Hauptkonfiguration. Liegt eine ansage.json aus einer Probe vom 01.11., wird sie EINMAL uebernommen (Vermerk ansage_aus_datei) und bleibt liegen.
 */
function eb_ansage_cfg()
{
    $c = eb_config();
    if (empty($c['ansage_aus_datei'])) {
        $f = rtrim(eb_paths()['configdir'], '/') . '/ansage.json';
        if (is_file($f)) {
            $d = json_decode((string) @file_get_contents($f), true);
            if (is_array($d)) {
                foreach (array('tts', 'ansage_regeln', 'ansage_haken', 'ansage_token_herkunft') as $k) {
                    if (array_key_exists($k, $d) && eb_ansage_wert($k, $d[$k]) === true) { $c[$k] = $d[$k]; }
                }
            }
            $c['ansage_aus_datei'] = 1;
            eb_ansage_cfg_schreiben($c);
        }
    }
    return $c;
}

function eb_ansage_cfg_schreiben(array $cfg)
{
    return eb_config_speichern($cfg);
}

/** Die Ausgabearten dieser Linie. */
function eb_ansage_modi()
{
    return array_values(array_diff(ansage_modi(), array('audioserver')));
}

/** Der Block tts: gespeichert bleibt, auch 'aus'; ungueltig gilt als 'aus'. */
function eb_tts($cfg = null)
{
    if ($cfg === null) { $cfg = eb_ansage_cfg(); }
    return ansage_block_oder_aus(isset($cfg['tts']) ? $cfg['tts'] : ansage_werk_block(), eb_ansage_modi());
}

/** Der Kontext des Moduls. */
function eb_ansage_k()
{
    $d = eb_paths()['datadir'];
    return array(
        'port' => ansage_webport(ansage_lbhome() . '/config/system/general.json'),
        'home' => ansage_lbhome(),
        'kopf' => array('User-Agent: LoxBerry Einspeisebremse'),
        'ordner' => @is_dir($d) ? $d : '',
        't' => function ($s) { return eb_t($s); },
        'werk' => ansage_werk_modus(),
    );
}

/** Die Anlaesse: Name => Beschriftung. */
function eb_ansage_anlaesse()
{
    return array('notfall' => eb_t('ANSAGEPLUGIN.L_NOTFALL'));
}

/** Ist der Haken dieses Anlasses gesetzt? Fehlt er, gilt die Vorgabe der Linie. */
/** 0.9.51: Will die Ansage ODER die Meldung an SignalBot diesen Anlass? So legt die Erkennung ihn fuer beide Wege hin;
 * eb_ansage_senden() trennt sie wieder (eb_meld_nur_ansage()). */
function eb_ansage_anlass_an($a, $cfg = null)
{
    if ($cfg === null) { $cfg = eb_ansage_cfg(); }
    return eb_ansage_anlass_sprache($a, $cfg) || meld_anlass_an(eb_meld_block($cfg), (string) $a);
}

/** Ist der Haken dieses Anlasses fuer die ANSAGE gesetzt? (bis 0.9.51 hiess das eb_ansage_anlass_an()) */
function eb_ansage_anlass_sprache($a, $cfg = null)
{
    if ($cfg === null) { $cfg = eb_ansage_cfg(); }
    $h = (isset($cfg['ansage_haken']) && is_array($cfg['ansage_haken'])) ? $cfg['ansage_haken'] : array();
    $v = array('notfall' => 1);
    return !empty(array_key_exists($a, $h) ? $h[$a] : (isset($v[$a]) ? $v[$a] : 0));
}

/** Die Eingaben nach einer Beanstandung bis zur naechsten Seite aufheben, nie ein Sprechtoken. */
function eb_ansage_eingaben($setzen = null)
{
    $f = eb_paths()['datadir'] . '/ansage_eingaben.json';
    if (is_array($setzen)) {
        if (!is_dir(dirname($f))) { @mkdir(dirname($f), 0775, true); }
        @file_put_contents($f, (string) json_encode($setzen));
        @chmod($f, 0600);
        return $setzen;
    }
    $d = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
    if (is_array($d) && $d) { @file_put_contents($f, '{}'); return $d; }
    return array();
}

/** Das Formular lesen und speichern: array(gelungen, Fehlertexte, Hinweise). */
function eb_ansage_post(array $post)
{
    $cfg = eb_ansage_cfg();
    $k = eb_ansage_k();
    $m = array();
    $b = array();
    $h = array();
    $neu = ansage_formular_lesen($post, eb_tts($cfg), $m, $b, array('modi' => eb_ansage_modi(), 'ziele' => true, 'token_vor_ort' => true, 'aus_gewinnt' => true), $k, $h);
    list($r, $hk) = ansage_regeln_formular($post, eb_ansage_regeln($cfg), eb_ansage_anlaesse(), $m, $b, $k);
    // 0.9.51: der Block 'Meldungen an SignalBot' (eine Beanstandung haelt das ganze Formular an, wie die Regeln)
    $meld = meld_formular_lesen($post, array_key_exists('meldung', $cfg) ? $cfg['meldung'] : null, eb_ansage_anlaesse(), $m, $b, eb_meld_k(), eb_meld_haken_vorgabe());
    if ($m) {
        $t = array();
        foreach ($m as $x) { $t[] = $x['text']; }
        $e = array('_bean' => array_values($b));
        foreach ($post as $n => $w) {
            if (strncmp((string) $n, 'tts_', 4) === 0 || strncmp((string) $n, 'ansage_', 7) === 0 || strncmp((string) $n, 'meld_', 5) === 0) {
                if ((string) $n !== 'tts_alexa_token' && (string) $n !== 'tts_google_token') { $e[$n] = $w; }
            }
        }
        eb_ansage_eingaben($e);
        return array(false, $t, array());
    }
    $cfg['tts'] = $neu;
    // 0.9.41: ein eingetipptes oder geloeschtes Sprechtoken ist nicht mehr vom Nachbarn; bis 0.9.40 ueberschrieb es der naechste Abgleich.
    $cfg['ansage_token_herkunft'] = ansage_token_herkunft_formular($post, isset($cfg['ansage_token_herkunft']) ? $cfg['ansage_token_herkunft'] : array());
    $cfg['ansage_regeln'] = $r;
    $cfg['ansage_haken'] = $hk;
    $cfg['meldung'] = $meld;
    $t = array();
    foreach ($h as $x) { $t[] = $x['text']; }
    return array(eb_ansage_cfg_schreiben($cfg), array(), $t);
}

/** Der Abschnitt im Reiter Einstellungen, eigenes Formular. $felder: die versteckten Felder (Formularmerkmal, Reiter). Nach einer Beanstandung traegt er das Eingetippte. */
function eb_ansage_form_html($felder)
{
    $cfg = eb_ansage_cfg();
    $k = eb_ansage_k();
    $e = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
    $ein = eb_ansage_eingaben();
    $bean = isset($ein['_bean']) && is_array($ein['_bean']) ? $ein['_bean'] : array();
    $h = array(
        'w' => function ($n, $g) use ($ein) { return (isset($ein[$n]) && is_string($ein[$n])) ? $ein[$n] : $g; },
        'm' => function ($n) use ($bean) { return in_array($n, $bean, true) ? ' class="sm-beanstandet"' : ''; },
        'c' => function ($n, $g) use ($ein) { return $ein ? !empty($ein[$n]) : (bool) $g; },
    );
    $o = array();
    $o[] = '<h2>' . $e(eb_t('ANSAGEPLUGIN.H')) . '</h2>';
    $o[] = '<form action="index.php" method="post" autocomplete="off">' . $felder;
    $o[] = ansage_formular_html(eb_tts($cfg), $h + array('modi' => eb_ansage_modi(), 'ziele' => true, 'ziele_post' => isset($ein['tts_ziel_art']) ? $ein : null), $k);
    $o[] = ansage_regeln_html(eb_ansage_regeln($cfg), isset($cfg['ansage_haken']) && is_array($cfg['ansage_haken']) ? $cfg['ansage_haken'] : array('notfall' => 1), eb_ansage_anlaesse(), $h + array('token_vor_ort' => true), $k);
    // 0.9.51: Statusmeldungen an SignalBot (gemeinsames Modul meldung.php), im selben Formular
    $o[] = '<h3>' . $e(eb_t('SIGNALMELDUNG.TITEL')) . '</h3>';
    $o[] = meld_formular_html(eb_meld_block($cfg), eb_ansage_anlaesse(), $h, eb_meld_k());
    list(, $meld_lage) = meld_pruefzeile(eb_meld_block($cfg), eb_meld_bean($cfg), eb_meld_k());
    $o[] = '<div class="sm-hilfe">' . $e(eb_t('SIGNALMELDUNG.F_TEST') . ' ' . $meld_lage) . '</div>';
    $o[] = '<div class="sm-knopfreihe"><button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="ansage_speichern" value="1">' . $e(eb_t('ANSAGEPLUGIN.K_SPEICHERN')) . '</button>';
    $o[] = '<button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="ansage_test" value="1">' . $e(eb_t('ANSAGEPLUGIN.K_TEST')) . '</button></div>';
    $o[] = '<div class="sm-knopfreihe"><button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="meld_test" value="1">' . $e(eb_t('SIGNALMELDUNG.K_TEST')) . '</button></div>';     // 0.9.51
    $o[] = '</form>';
    $o[] = eb_ansage_lage_html($cfg);
    return implode("\n", $o) . "\n";
}

/** Die Testansage (der Knopf spricht immer). Rueckgabe: array(gesendet, Grund). */
function eb_ansage_test()
{
    $k = eb_ansage_k();
    eb_ansage_token_pflegen();
    $r = ansage_testansage(eb_ansage_vor_ort(), $k);
    eb_log('Testansage: ' . ansage_kurz($r));
    return array($r['stand'] === 1, $r['stand'] === 1 ? '' : ansage_kennung_text($r['kennung'], $k));
}

/* ---------------- Sprachansagen: Regeln aus dem Stamm (0.9.39, Welle S7, Stamm sprachausgabe.php 1.4.0) ----------------
 *
 * Nachtruhe, Sperre und Schalter "Ansagen aus" stehen im Stamm. Ab Werk EIN: ansage_werk_block() in den Vorgaben, also nur fuer einen
 * nie gespeicherten Block; ein gespeicherter bleibt, auch 'aus'. Ein Minutenlauf und ein Dienst sprechen nie selbst: Sie legen den Anlass
 * in <Daten>/ansage_warte.json, ein abgekoppelter Sender (php -r, eigene Sperre) spricht und wartet auf die Lautsprecher.
 */

/** So alt darf ein wartender Anlass werden (nach einem Update oder Hang wird nichts Aufgestautes angesagt). */
if (!defined('EB_ANSAGE_HOECHSTALTER')) { define('EB_ANSAGE_HOECHSTALTER', 600); }

/** Die Regeln: gespeichert und gueltig, sonst aus einer alten Einstellung dieser Linie, sonst die Vorgabe (mit Nachtruhe). */
function eb_ansage_regeln($cfg = null)
{
    if ($cfg === null) { $cfg = eb_ansage_cfg(); }
    $g = '';
    if (!empty($cfg['ansage_regeln'])) {
        $r = ansage_regeln_wert($cfg['ansage_regeln'], $g);
        return $r === null ? ansage_regeln_vorgaben() : $r;
    }
    $r = ansage_regeln_vorgaben();
    $p = ansage_regeln_wert($r, $g);
    return $p === null ? ansage_regeln_vorgaben() : $p;
}

/** Die Warteliste unter einer Dateisperre aendern: $fn(Liste) -> array(neue Liste, Ergebnis). */
function eb_ansage_warte($fn)
{
    $d = eb_paths()['datadir'];
    if (!is_dir($d)) { @mkdir($d, 0775, true); }
    $f = $d . '/ansage_warte.json';
    $h = @fopen($f, 'c+');
    if ($h === false) { return null; }
    if (!flock($h, LOCK_EX)) { fclose($h); return null; }
    $alt = json_decode((string) stream_get_contents($h), true);
    list($neu, $erg) = call_user_func($fn, is_array($alt) ? $alt : array());
    rewind($h);
    ftruncate($h, 0);
    fwrite($h, (string) json_encode($neu));
    fflush($h);
    flock($h, LOCK_UN);
    fclose($h);
    @chmod($f, 0600);
    return $erg;
}

/**
 * Anlaesse hinlegen und den Sender starten; wartet auf nichts. $l: Eintraege fuer ansage_regel_sprechen() (schluessel, text, dringend,
 * sperre_min, nur_nach). Die Schale schliesst vor dem exec jede Deskriptor-Nummer ueber 2, sonst erbte der Sender die Sperren des Rufers.
 */
function eb_ansage_legen(array $l, $jetzt = null)
{
    if (!$l) { return 'nichts'; }
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    eb_ansage_warte(function ($alt) use ($l, $jetzt) {
        foreach ($l as $e) { $alt[] = $e + array('zeit' => $jetzt); }
        return array(array_slice($alt, -50), null);
    });
    $php = (defined('PHP_BINARY') && PHP_BINARY !== '' && is_executable(PHP_BINARY) && stripos(basename(PHP_BINARY), 'php') === 0 && stripos(basename(PHP_BINARY), 'fpm') === false) ? PHP_BINARY : 'php';
    $befehl = 'for f in /proc/$$/fd/*; do n=${f##*/}; [ "$n" -gt 2 ] 2>/dev/null && eval "exec $n>&-"; done; '
            . 'exec ' . escapeshellarg($php) . ' -r ' . escapeshellarg('chdir(dirname($argv[1])); $_SERVER["SCRIPT_FILENAME"] = $_SERVER["PHP_SELF"] = $argv[1]; require $argv[1]; eb_ansage_senden();') . ' -- ' . escapeshellarg(__FILE__);
    $aus = array();
    $rc = 1;
    @exec('bash -c ' . escapeshellarg($befehl) . ' </dev/null >/dev/null 2>&1 &', $aus, $rc);
    return $rc === 0 ? 'gestartet' : 'kein_start';
}

/** Das Sprechtoken aus Alexa-NG und Chromecast4lox uebernehmen (Stamm 1.3.1). Schreibt NUR bei einer Aenderung, nennt nie das Token. */
function eb_ansage_token_pflegen($cfg = null)
{
    if ($cfg === null) { $cfg = eb_ansage_cfg(); }
    list($neu, $her2, $g) = ansage_token_abgleich(eb_tts($cfg), isset($cfg['ansage_token_herkunft']) ? $cfg['ansage_token_herkunft'] : array(), eb_ansage_k());
    if (!$g) { return false; }
    $cfg = eb_ansage_cfg();
    $cfg['tts'] = $neu;
    $cfg['ansage_token_herkunft'] = $her2;
    if (!eb_ansage_cfg_schreiben($cfg)) { return false; }
    eb_log('Ansage: Sprechtoken uebernommen (' . implode(', ', $g) . ').');
    return true;
}

/** Der Block fuer Testansage und Pruefzeile: uebernommene Token aufgeloest. Nur im Speicher. */
function eb_ansage_vor_ort($cfg = null)
{
    if ($cfg === null) { $cfg = eb_ansage_cfg(); }
    return ansage_token_fuer_lauf(eb_tts($cfg), isset($cfg['ansage_token_herkunft']) ? $cfg['ansage_token_herkunft'] : array(), eb_ansage_k());
}

/** Der Block fuer die Pruefzeile: nur die eingerichteten Ziele; ist keines eingerichtet, sagt die Zeile "aus" statt eines Kreuzes. */
function eb_ansage_pruefblock($cfg = null)
{
    if ($cfg === null) { $cfg = eb_ansage_cfg(); }
    $t = eb_tts($cfg);
    if ($t['mode'] === 'aus') { return $t; }
    list($b) = ansage_ziele_bereit(eb_ansage_vor_ort($cfg), eb_ansage_k());
    if ($b === null) { $t['mode'] = 'aus'; return $t; }
    return $b;
}

/** Die Lage im Reiter Test: Ziele, Nachtruhe, Schalter. Nur im geoeffneten Reiter (der Schalter fragt den Broker). */
function eb_ansage_lage_html($cfg = null)
{
    if ($cfg === null) { $cfg = eb_ansage_cfg(); }
    $k = eb_ansage_k();
    $o = array();
    foreach (ansage_regel_lage(eb_tts($cfg), eb_ansage_regeln($cfg), $k, true) as $z) {
        $o[] = '<div class="sm-hilfe">' . htmlspecialchars((string) $z[1], ENT_QUOTES, 'UTF-8') . '</div>';
    }
    return implode("\n", $o) . "\n";
}

/** Die Felder der Regeln fuer die Einmalmeldung (X-2). */
function eb_ansage_regel_felder(array $anlaesse = array())
{
    return ansage_regeln_x2_felder($anlaesse);
}

/**
 * Im Vorgang sprechen, wo der Rufer das Ergebnis braucht (Antwort an Loxone, Befehl): Regeln aus dem Stamm mit "dringend, ohne Sperre" - es zaehlt nur der Schalter.
 * Schalter gesetzt: stand -1, Kennung SCHALTER. Nichts bereit oder Original-Audioserver: wie bisher ansage_sprechen(), damit die Antwort sagt, was fehlt.
 */
function eb_ansage_direkt($text, array $e = array(), $tts = null)
{
    $conf = eb_ansage_cfg();
    $k = eb_ansage_k();
    $t = $tts === null ? eb_tts($conf) : $tts;
    $a = ansage_regel_sprechen(array($e + array('schluessel' => 'direkt', 'text' => (string) $text, 'dringend' => true, 'sperre_min' => 0)), $t, eb_ansage_regeln($conf), $k);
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
function eb_ansage_senden($jetzt = null)
{
    $d = eb_paths()['datadir'];
    if (!is_dir($d)) { @mkdir($d, 0775, true); }
    $fh = @fopen($d . '/ansage_senden.lock', 'c');
    if ($fh === false || !flock($fh, LOCK_EX | LOCK_NB)) { return 'laeuft'; }
    $erg = 'nichts';
    $l = eb_ansage_warte(function ($alt) { return array(array(), $alt); });
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    $frisch = array();
    foreach (is_array($l) ? $l : array() as $e) {
        if (is_array($e) && isset($e['zeit']) && $jetzt - (int) $e['zeit'] <= EB_ANSAGE_HOECHSTALTER) { $frisch[] = $e; }
    }
    if ($frisch) {
        $conf = eb_ansage_cfg();
        eb_ansage_token_pflegen($conf);
        $conf = eb_ansage_cfg();
        eb_meld_senden($frisch, $conf);     // 0.9.51: dieselben Anlaesse an SignalBot (eigene Haken)
        $frisch = eb_meld_nur_ansage($frisch, $conf);     // die Ansage nur mit ihrem eigenen Haken
        $a = ansage_regel_sprechen($frisch, eb_tts($conf), eb_ansage_regeln($conf), eb_ansage_k());
        $erg = $a['regel'] !== '' ? $a['regel'] : 'gesprochen';
        if ($a['r'] !== null) {
            $merk = $d . '/ansage_lage.txt';
            $lage = $a['r']['stand'] === 1 ? 'gesprochen' : ansage_kurz($a['r']);
            if ($a['r']['stand'] === 1 || (string) @file_get_contents($merk) !== $lage) { eb_log('Ansage: ' . ansage_regel_kurz($a)); }
            @file_put_contents($merk, $lage);
        } elseif ($a['regel'] !== 'AUS' && $a['regel'] !== 'KEIN_ZIEL') {
            eb_log('Ansage entfaellt: ' . ansage_regel_kurz($a));
        }
    }
    flock($fh, LOCK_UN);
    fclose($fh);
    return $erg;
}

/**
 * Die Flanke eines Anlasses (0.9.39). Merker <Daten>/ansage_flanke.json, unter Dateisperre; er ueberlebt einen Neustart des Dienstes.
 * Der erste Lauf schweigt: Was schon gestoert war, als die Linie zum ersten Mal hinsah, sagt sie nicht an und meldet auch keine Rueckkehr.
 * Nur der Eintritt spricht, nach $frist Sekunden Dauer; die Rueckkehr nur, wenn der Eintritt gesprochen hat. Ein abgewaehlter Haken laeuft mit: Einschalten sagt nichts Altes an.
 * $name: der Name, den der Nutzer vergeben hat, nur im Satz, nie im Protokoll; Kennungen, Adressen und Seriennummern gehoeren nicht hierher.
 * Rueckgabe: nichts, erster_lauf, aus, oder das Ergebnis von <px>_ansage_legen().
 */
function eb_ansage_flanke($anlass, $gestoert, $name = '', $frist = 0, $jetzt = null)
{
    $l = array('notfall' => array('notfall', 'SATZ_NOTFALL', 'SATZ_WIEDER', 0));
    if (!isset($l[$anlass])) { return 'unbekannt'; }
    $jetzt = $jetzt === null ? time() : (int) $jetzt;
    $name = trim((string) preg_replace('/[^\p{L}\p{N} .,:!?\-]/u', ' ', (string) $name));
    $sch = $anlass . ($name !== '' ? '|' . substr(md5($name), 0, 8) : '');
    $d = eb_paths()['datadir'];
    if (!is_dir($d)) { @mkdir($d, 0775, true); }
    $h = @fopen($d . '/ansage_flanke.json', 'c+');
    if ($h === false) { return 'nichts'; }
    if (!flock($h, LOCK_EX)) { fclose($h); return 'nichts'; }
    $m = json_decode((string) stream_get_contents($h), true);
    $m = is_array($m) ? $m : array();
    $e = (isset($m[$sch]) && is_array($m[$sch]) && isset($m[$sch]['z'], $m[$sch]['s'], $m[$sch]['g'])) ? $m[$sch] : null;
    $neu = $gestoert ? 1 : 0;
    $tat = 'nichts';
    if ($e === null) {
        $e = array('z' => $neu, 's' => $jetzt, 'g' => $neu ? 2 : 0);
        $tat = 'erster_lauf';
    } elseif ($neu === 1) {
        if ((int) $e['z'] === 0) { $e = array('z' => 1, 's' => $jetzt, 'g' => 0); }
        if ((int) $e['g'] === 0 && $jetzt - (int) $e['s'] >= (int) $frist) {
            if (eb_ansage_anlass_an($l[$anlass][0])) { $e['g'] = 1; $tat = 'stoerung'; } else { $e['g'] = 2; $tat = 'aus'; }
        }
    } elseif ((int) $e['z'] === 1) {
        if ((int) $e['g'] === 1) { $tat = $l[$anlass][2] !== '' ? 'wieder' : 'nichts'; }
        $e = array('z' => 0, 's' => $jetzt, 'g' => 0);
    }
    if (!isset($m[$sch]) || $m[$sch] !== $e) {     // nur bei einer Aenderung schreiben: Dienste rufen das im Takt
        $m[$sch] = $e;
        rewind($h);
        ftruncate($h, 0);
        fwrite($h, (string) json_encode($m));
        fflush($h);
    }
    flock($h, LOCK_UN);
    fclose($h);
    @chmod($d . '/ansage_flanke.json', 0600);
    if ($tat !== 'stoerung' && $tat !== 'wieder') { return $tat; }
    $satz = eb_t('ANSAGEPLUGIN.' . ($tat === 'stoerung' ? $l[$anlass][1] : $l[$anlass][2]));
    if (strpos($satz, '%s') !== false) { $satz = sprintf($satz, $name); }
    $ein = array('schluessel' => $tat === 'stoerung' ? $sch : 'wieder|' . $sch, 'text' => $satz);
    if ($tat === 'wieder') { $ein['nur_nach'] = $sch; }
    if ($tat === 'stoerung' && $l[$anlass][3]) { $ein['dringend'] = true; }
    eb_ansage_token_pflegen();
    return eb_ansage_legen(array($ein));
}

/**
 * 0.9.45: Die Beschreibung dieser Linie fuer das gemeinsame Sicherungsmodul
 * (Werkzeuge/gemeinsam/sicherung.php, Auftrag des Hausherrn 12.11.2026). Lesen,
 * Pruefen und Zurueckspielen macht das Modul; bis 0.9.44 stand hier eine eigene
 * Schleife (eb_sicherung_lesen()): ein unbekannter Schluessel oben wies die ganze
 * Datei ab, einer in einem Block (Stellglied, Quelle) ebenso, und das Kennzeichen
 * _plugin wurde geschrieben, aber nie gelesen - eine fremde Datei oder eine ohne
 * Kennzeichen wurde gelesen wie eine eigene (gemessen 14.11.2026 an 0.9.44 mit
 * Werkzeuge/sicherung_pruefstand.py --profil ist).
 *
 * Seither: das Kennzeichen 'einspeisebremse' (seit 0.9.18 im Kopf jeder
 * Sicherung) bleibt und wird geprueft; eine Datei mit fremdem oder ohne
 * Kennzeichen wird abgewiesen; unbekannte Schluessel oben, in den Bloecken
 * (Sprachansagen, Quellen, Stellglied des Speichers) und in den Stellgliedern
 * werden verworfen und mit Namen gemeldet; ein leerer Wert ueberschreibt keinen
 * bestehenden. Der Kopf traegt dazu _fassung.
 *
 * Wie bisher: jeder Wert geht durch eb_wert_taugt() und eb_wert_pruefen()
 * (dieselbe Erwartung wie eb_config()), die Sprachansagen durch eb_ansage_wert()
 * (eine Datei mit Sprechtoken wird abgewiesen); eine halb gueltige Datei aendert
 * nichts, alle Beanstandungen werden gesammelt; eine Sicherung, die die Regelung
 * mit einem Sperrmangel einschaltet, wird nicht zurueckgespielt ('vorbedingung',
 * Pruefer 28.09.2026, O7); was eine fruehere Fassung nicht kannte
 * (eb_sicherung_neue_schluessel()), behaelt den geltenden Wert; der Vermerk
 * ansage_token_herkunft und ansage_aus_datei kommen nie aus einer Datei.
 */
function eb_sicherung_beschreibung()
{
    $p = eb_paths();
    $tts = array_merge(array_keys(ansage_werk_block()), ansage_geheim());
    $steller = array_merge(array_keys(eb_steller_vorgabe()), array('aktiv'));     // aktiv: Altlast bis 0.9.x
    $schluessel = array(
        'tts' => sicherung_block($tts, array('ziele' => sicherung_liste(array('art', 'wo', 'laut', 'sprache', 'ein'))
                                                        + array('fehlt' => 'behalten')))
                 + array(
                     'sichern' => 'ansage_sicherung_bereinigen',
                     'pruefen' => function ($w, $k = '', $neu = null, $roh = null) {
                         /* Eine Sicherung dieses Plugins traegt nie ein Sprechtoken - traegt die Datei eines, wird
                          * sie abgewiesen. Gemessen am Block der DATEI, denn Regel 3 des Moduls setzt ein leeres
                          * Feld vorher auf den geltenden Wert. */
                         if (ansage_sicherung_mangel($roh) || eb_ansage_wert('tts', ansage_sicherung_bereinigen($w)) !== true) {
                             return eb_e(eb_ansage_warum('tts', $w));
                         }
                         return '';
                     },
                     'wandeln' => function ($w) {
                         $g = '';
                         return ansage_wert_pruefen(ansage_sicherung_bereinigen($w), $g, eb_ansage_modi());
                     }),
        'ansage_regeln' => sicherung_block(array_keys(ansage_regeln_vorgaben())),
        'ansage_haken' => sicherung_block(array('notfall')),
        'meldung'      => meld_sicherung_knoten(eb_ansage_anlaesse(), eb_meld_k()),     // 0.9.51
        'schaubild'    => schaubild_sicherung_knoten(array('t' => 'eb_t')),
        'steller' => sicherung_liste($steller),
        'sp_steller' => sicherung_block($steller),
    );
    foreach (array_keys(eb_quellenfelder()) as $q) {
        $schluessel[$q] = sicherung_block(array_keys(eb_quelle_vorgabe()));
    }
    foreach (eb_sicherung_spaete_schluessel() as $s) {
        if (!isset($schluessel[$s])) { $schluessel[$s] = array(); }
        $schluessel[$s]['fehlt'] = 'behalten';
    }
    return array(
        'kennzeichen' => 'einspeisebremse',
        'hinweis' => eb_klartext('EINST.SICH_KOPF'),
        /* Die Fassung im Kopf kommt aus der Plugin-Datenbank bzw. plugin.cfg - keine fuenfte Stelle neben den
         * vier, die Werkzeuge/fassung_setzen.py pflegt. */
        'home' => (string) $p['home'], 'ordner' => (string) $p['plugin'],
        'plugin_cfg' => dirname(dirname(__DIR__)) . '/plugin.cfg',
        'vorgaben' => eb_vorgaben(),
        'schluessel' => $schluessel,
        'nie_aus_datei' => array('ansage_token_herkunft', 'ansage_aus_datei'),
        'pruefen' => function ($k, $w) {
            $a = eb_ansage_wert($k, $w);
            if ($a !== null) { return $a ? '' : eb_e(eb_ansage_warum((string) $k, $w)); }
            $grund = eb_wert_taugt($w) ? eb_wert_pruefen($k, $w) : 'unbrauchbarer Wert';
            return $grund === '' ? '' : sprintf(eb_t('EINST.SICH_WERT'),
                htmlspecialchars((string) $k, ENT_QUOTES, 'UTF-8'), htmlspecialchars($grund, ENT_QUOTES, 'UTF-8'));
        },
        'vorbedingung' => function ($neu) {
            /* Eine Sicherung, die mit einem Sperrmangel EINSCHALTET, wird nicht zurueckgespielt - geaendert wird
             * nichts (Pruefer 28.09.2026, O7). */
            $s = !empty($neu['ein']) ? eb_maengel_sperren(eb_maengel($neu)) : array();
            if (!$s) { return array(); }
            $aus = array(eb_t('EINST.SICH_SPERRT'));
            foreach ($s as $k) { $aus[] = eb_t($k); }
            return $aus;
        },
        'warnung' => function ($cfg) {
            /* X-3: schaltet die Sicherung mit einem Sperrmangel ein, wiese das Zurueckspielen sie ab (siehe
             * 'vorbedingung') - der Kopf _warnung sagt es, nur mit dem Namen. */
            return (!empty($cfg['ein']) && eb_maengel_sperren(eb_maengel($cfg)))
                ? array(sprintf(eb_klartext('EINST.SICH_WARN_KOPF'), 'ein')) : array();
        },
        'vorbereiten' => 'eb_sicherung_vorbereiten',
        'jetzt' => 'eb_ansage_cfg',
        't' => 'eb_t',
    );
}

/**
 * 0.9.45: Die Schluessel, die eine aeltere Sicherung dieser Linie noch nicht
 * kennen konnte. Fehlen sie, behalten sie den geltenden Wert, und die Meldung
 * nennt sie (Regeln/05 Punkt 6): die von Energie-1 und Gruppe 3
 * (eb_sicherung_neue_schluessel(), wie bisher) und die Sprachansagen (bis
 * 0.9.44 setzte eb_ansage_sicherung_vor() sie still auf den geltenden Wert).
 */
function eb_sicherung_spaete_schluessel()
{
    return array_merge(eb_sicherung_neue_schluessel(), array('tts', 'ansage_regeln', 'ansage_haken', 'schaubild'));
}

/**
 * 0.9.45: Vor dem Speichern (Rueckruf 'vorbereiten' des Moduls). Der Block tts
 * wird wie bis 0.9.44 vervollstaendigt, und die geltenden Sprechtoken bleiben
 * (die Sicherung traegt keine). Kam der Block nicht aus der Datei, steht dort
 * schon der geltende. Die Vermerke ansage_token_herkunft und ansage_aus_datei
 * behalten ihren geltenden Wert ('nie_aus_datei', Modul 1.2.1); der geltende
 * Stand kommt aus eb_ansage_cfg() ('jetzt'), die eine liegengebliebene
 * ansage.json aus der Probe vom 01.11. vorher einmal uebernimmt und
 * ansage_aus_datei dabei auf 1 setzt - wie bis 0.9.44.
 */
function eb_sicherung_vorbereiten($neu, $jetzt, $r)
{
    if (!in_array('tts', $r['fehlt_behalten'], true) && isset($neu['tts']) && is_array($neu['tts'])) {
        $jt = (is_array($jetzt) && isset($jetzt['tts']) && is_array($jetzt['tts'])) ? $jetzt['tts'] : array();
        list($tv) = ansage_vervollstaendigen($neu['tts'], 'aus');
        $neu['tts'] = ansage_sicherung_tokens_behalten($tv, $jt);
    }
    return $neu;
}

/**
 * 0.9.45: Nach dem Zurueckspielen nachziehen und sagen, was mit dem Dienst
 * geschah (Regeln/05). Rueckgabe: Hinweise (Texte aus der Sprachdatei).
 *  - Ein leeres Aktionstoken in der Datei behaelt das geltende (Regel 3 des
 *    Moduls); die Seite sagt, was das fuer die Adressen in Loxone heisst.
 *  - Die Abo-Datei folgt dem zurueckgespielten Praefix (wie beim Speichern).
 *  - Der Dienst liest die Konfiguration in jedem Takt neu (bin/eb_dienst.php);
 *    ein Neustart ist nicht noetig, und das wird gesagt.
 */
function eb_sicherung_nachziehen($neu, $jetzt, $r)
{
    $h = array();
    if (in_array('aktionstoken', $r['leer_behalten'], true)) {
        $h[] = eb_t('EINST.SICH_TOKEN_BEHALTEN');
    }
    eb_abo_datei((string) $neu['mqtt_topic'], true);
    $h[] = eb_dienst_pid() > 0
        ? sprintf(eb_t('EINST.SICH_DIENST_LAEUFT'), (int) $neu['takt'])
        : eb_t('EINST.SICH_DIENST_STEHT');
    return $h;
}

/**
 * Die Sicherungsdatei - lesbarer Kopf (_hinweis, _plugin, _fassung, _stand, bei
 * Bedarf _warnung) und alle Schluessel der Vorgaben aus $cfg, gebaut vom
 * gemeinsamen Sicherungsmodul (sicherung_bauen()). Nie ein Sprechtoken, nie die
 * Vermerke. Keine Fassungsnummer im Code: _fassung kommt aus der
 * Plugin-Datenbank bzw. plugin.cfg (sicherung_fassung_lesen()). X-3 (B-Nachzug,
 * 01.10.2026): wuerde das eigene Zurueckspielen diese Datei abweisen, sagt es der
 * Kopf _warnung - nur Namen, nie Werte; geliefert wird sie trotzdem vollstaendig.
 * Rueckgabe: der JSON-Text, '' wenn er sich nicht bilden laesst.
 */
function eb_sicherung_bauen($cfg)
{
    return sicherung_json(sicherung_bauen(eb_sicherung_beschreibung(), $cfg));
}

/**
 * X-3: Welche Einstellungen wuerden beim Zurueckspielen der EIGENEN Sicherung
 * abgewiesen? Seit 0.9.45 dieselbe Pruefung wie beim Zurueckspielen ueber das
 * Sicherungsmodul (sicherung_selbstpruefung()) an genau der Datei, die
 * "Einstellungen sichern" liefert, und - wie die Vorbedingung des
 * Zurueckspielens - "schaltet ein, hat aber einen sperrenden Mangel".
 * Rueckgabe: Namen (nie Werte), leer heisst "wuerde angenommen".
 */
function eb_rueckspiel_altwerte($cfg)
{
    $b = eb_sicherung_beschreibung();
    $d = sicherung_bauen($b, $cfg);
    unset($d['_warnung']);
    $namen = sicherung_selbstpruefung($b, $d, $cfg);
    if (!$namen && !empty($cfg['ein']) && eb_maengel_sperren(eb_maengel($cfg))) {
        $namen[] = 'ein';
    }
    $namen = array_values(array_unique(array_map('strval', $namen)));
    sort($namen);
    return $namen;
}


/* ==================================================================
 * WACHPOSTEN GEGEN FREMDE FORMULARE
 * ==================================================================
 *
 * htmlauth/ schuetzt gegen den UNANGEMELDETEN Aufruf. Es schuetzt nicht
 * dagegen, dass der Browser eines angemeldeten Bedieners ein Formular
 * abschickt, das auf einer fremden Seite steht - die Anmeldung schickt er
 * automatisch mit.
 *
 * Gemessen an Schwesterlinien (Skoda Connect 0.9.12, Midea 4.2.12, beide
 * am 27.08.2026): ein einziger fremder POST genuegte, um das Aktionstoken
 * neu zu wuerfeln. Danach beantwortet der Endpunkt jeden Virtuellen Eingang
 * mit 403 - und ein Virtueller Eingang wertet die Antwort NICHT aus. Der
 * Ausfall bleibt still.
 *
 * Der leere Fall wird eigens abgefangen: hash_equals('', '') ist in PHP
 * TRUE. Wer das Feld nicht vor dem Vergleich auf leer prueft, hat einen
 * Posten gebaut, den jeder passiert, der das Feld leer laesst.
 *
 * Das Merkmal wird aus $_POST und $_GET gelesen, nie aus $_REQUEST:
 * $_REQUEST enthaelt je nach variables_order auch Cookies.
 * ================================================================== */

function eb_merkwort()
{
    static $wort = null;
    if ($wort !== null) {
        return $wort;
    }
    $pfade = eb_paths();
    $verz  = isset($pfade['datadir']) ? $pfade['datadir'] : '';
    if ($verz === '') {
        return '';
    }
    $datei = $verz . '/formmerkwort';
    if (is_readable($datei)) {
        $roh = trim((string) @file_get_contents($datei));
        if (preg_match('/^[0-9a-f]{32,64}$/', $roh)) {
            $wort = $roh;
            return $wort;
        }
    }
    if (function_exists('random_bytes')) {
        $neu = bin2hex(random_bytes(24));
    } else {
        $neu = substr(hash('sha256', uniqid((string) mt_rand(), true) . microtime(true)), 0, 48);
    }
    if (!is_dir($verz)) {
        @mkdir($verz, 0775, true);
    }
    /* Rechte VOR dem Inhalt: zwischen Anlegen und chmod laege sonst ein
     * Fenster, in dem das Merkwort fuer alle lesbar ist. */
    /* Seit 0.9.27 wirklich so, wie der Kommentar oben sagt (Regeln/03 Z. 658):
     * Nebendatei mit PID, erst leer anlegen und schuetzen, dann fuellen. Bis
     * 0.9.26 hiess sie fest ".tmp" und bekam den Inhalt vor dem chmod. */
    $tmp = $datei . '.tmp.' . getmypid();
    $fh = @fopen($tmp, 'c');
    if ($fh !== false) { @chmod($tmp, 0600); }
    if ($fh !== false && ftruncate($fh, 0) && fwrite($fh, $neu) === strlen($neu) && fclose($fh)) {
        if (@rename($tmp, $datei)) {
            @chmod($datei, 0600);
        } else {
            @unlink($tmp);
        }
    }
    $wort = $neu;
    return $wort;
}

function eb_formtoken()
{
    $grund = eb_merkwort();
    return $grund === '' ? '' : hash_hmac('sha256', 'formular-v1', $grund);
}

/* Das versteckte Feld. Bewusst OHNE den Escape-Helfer des Plugins: der
 * steht bei einigen Linien in index.php und waere von hier aus nicht da.
 * Der Wert ist hexadezimal. */
function eb_fmt()
{
    return '<input data-role="none" type="hidden" name="fmt" value="'
         . htmlspecialchars(eb_formtoken(), ENT_QUOTES, 'UTF-8') . '">';
}

/** Rueckgabe: '' wenn die Anfrage durchgelassen wird, sonst der Grund. */
function eb_wachposten()
{
    if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        return '';
    }
    $soll = eb_formtoken();
    $ist = isset($_POST['fmt']) ? $_POST['fmt']
         : (isset($_GET['fmt']) ? $_GET['fmt'] : null);
    if (!is_string($ist) || $ist === '' || $soll === '') {
        return eb_t('WACHE.FEHLT');
    }
    if (!hash_equals($soll, $ist)) {
        return eb_t('WACHE.FALSCH');
    }
    return '';
}

/* ==================================================================
 * Gruppe 3 / MQTT (0.9.37): Namenstabelle, Befehle und Befehlsbruecke
 *
 * Grundlage: Musterprojekt/entwurf_gruppe3_eb.txt (E1-E13 nach Empfehlung, E11 nach
 * ENTSCHEIDUNGEN_GRUPPE3_MQTT.md Punkt 4: Kennwort nie mehr als -P, siehe bin/eb_dienst.php),
 * Bauvorschrift wz_bild/GRUPPE3_BAUVORSCHRIFT.md. Fuer Werte ueber das MQTT-Gateway gibt es
 * KEINE Importvorlage: je Wert ein einfacher Virtueller Eingang, Name genau so, wie das Gateway
 * ihn vergibt (Gruppe 1 Nachtrag 2). Die Namen kommen aus EINER Funktion
 * (eb_mqtt_gateway_name()) fuer Namenstabelle, Hakenliste, Baustein-Liste und Selbstpruefung.
 * Die HTTP-Vorlagen bleiben fuer bestehende Anlagen (Reiter "Einbindung in Loxone", zugeklappt).
 * ================================================================== */

/** Der Themenpraefix, gesaeubert wie in eb_config(). Liest nur (eb_config(false)). */
function eb_mqtt_praefix()
{
    $c = eb_config(false);
    return trim((string) $c['mqtt_topic'], '/');
}

/** Der Name, unter dem das MQTT-Gateway ein Thema an den Miniserver gibt: "/", Leerzeichen und "%"
 *  werden "_" (Regeln/07, Umbenennungsregel beider Gateway-Fassungen). */
function eb_mqtt_gateway_name($thema, $praefix = null)
{
    if ($praefix === null) { $praefix = eb_mqtt_praefix(); }
    return str_replace(array('/', ' ', '%'), '_', trim((string) $praefix, '/') . '/' . (string) $thema);
}

/**
 * Nachtwelle N9 (0.9.38): die Themen, die unter MQTT-Gateway V2 "Noncached" brauchen - EINE Quelle fuer die
 * Namenstabelle (eb_mqtt_namen(), Feld 'noncached'), die Spalte Noncached der Hakenliste und den Selbsttest gegen
 * subscriptions.json. status/ok kommt mit jedem Lauf meist mit gleichem Wert, status/befehle schickt der Waechter
 * der Befehlsbruecke jede Minute mit gleichem Wert; Gateway V2 unterdrueckt einen gleichen Wert (Dedup) - ohne
 * "Noncached" fehlten beide nach einem Neustart des Miniservers, bis sie sich aendern (Vorschrift Nachtwelle,
 * Nachtrag 29.10.; wie Fensterbilanz 0.12.21). Bis 0.9.37 hiess es "kein Thema braucht Noncached".
 */
function eb_mqtt_noncached()
{
    return array('status/ok', 'status/befehle');
}

/** Themen, die das Plugin sendet, die die Musterseite aber nicht braucht (Entwurf eb 2.4, E3, E5):
 *  kein Haken unter V2. Alter in Sekunden entfaellt (Regeln/07), Texte sind technische Kennungen. */
function eb_mqtt_nicht_im_muster()
{
    return array('anlass', 'alter', 'messalter', 'online', 'status/ts', 'speichersoll', 'speicherok',
                 'stellerN/name', 'stellerN/watt', 'stellerN/ok', 'status/befehle');
}

/** Wertebereich je Thema (Einheit dahinter); Texte ohne Bereich. Erzeugung und gestellt seit 0.9.37
 *  mit -1 = kein Wert (Entwurf eb 2.3); netz und ueberschuss ohne Platzhalter (E4). */
function eb_mqtt_bereiche()
{
    return array(
        'ein' => '0 … 1', 'netz' => '-200000 … 200000 W', 'erzeugung' => '-1 … 200000 W',
        'ueberschuss' => '-200000 … 200000 W', 'grenze' => '0 … 200000 W', 'ladesoll' => '0 … 200000 W',
        'anlass' => '', 'notfall' => '0 … 1', 'wirkung' => '-1 … 1', 'alter' => '0 … 86400 s',
        'messalter' => '-1 … 86400 s', 'tat' => '0 … 3', 'gestellt' => '-1 … 200000 W',
        'speicher' => '-1 … 1', 'speichersoll' => '0 … 200000 W', 'speicherok' => '0 … 1',
        'online' => '0 … 1', 'status/ok' => '0 … 1', 'status/ts' => '0 … 2000000000 s',
        'status/zaehler' => '0 … 999', 'ersatz' => '0 … 1', 'stufe' => '0 … 2', 'ziel' => '0 … 200000 W',
        'stellerN/name' => '', 'stellerN/watt' => '0 … 200000 W', 'stellerN/ok' => '0 … 1',
        'status/befehle' => '-1 … 1',
    );
}

/**
 * Die Namenstabelle (Reiter "Einbindung in Loxone", Schritt 3) - EINE Liste fuer Tabelle, Hakenliste
 * und Selbstpruefung. Reihenfolge wie eb_mqtt_themen(), dazu status/befehle (sendet die
 * Befehlsbruecke). Je Zeile: thema, name, bedeutung, art (zahl|text), bereich, im_muster, haken, noncached
 * (seit 0.9.38, Nachtwelle N9: aus eb_mqtt_noncached(), nur bei Haken).
 * $praefix: fuer die Gegenprobe; sonst der eingestellte.
 */
function eb_mqtt_namen($praefix = null)
{
    if ($praefix === null) { $praefix = eb_mqtt_praefix(); }
    $themen = eb_mqtt_themen();
    $themen['status/befehle'] = 'BEFEHL.TH_STATUS';
    $ohne = eb_mqtt_nicht_im_muster();
    $ber = eb_mqtt_bereiche();
    $aus = array();
    foreach ($themen as $t => $schl) {
        $text = in_array($t, array('anlass', 'stellerN/name'), true);
        $im = !in_array($t, $ohne, true);
        $aus[] = array('thema' => $t, 'name' => eb_mqtt_gateway_name($t, $praefix),
                       'bedeutung' => eb_klartext($schl), 'art' => $text ? 'text' : 'zahl',
                       'bereich' => isset($ber[$t]) ? $ber[$t] : '',
                       'im_muster' => $im, 'haken' => $im || $t === 'status/befehle',
                       'noncached' => ($im || $t === 'status/befehle') && in_array($t, eb_mqtt_noncached(), true));
    }
    return $aus;
}

/** Hakenliste fuer Gateway V2 (Entwurf eb 2.4): 16 Zahlen der Musterseite und status/befehle, 17 Haken.
 *  Seit 0.9.38 (Nachtwelle N9) brauchen status/ok und status/befehle "Noncached" (eb_mqtt_noncached()), kein
 *  Thema "Zuruecksetzen nach Senden". Je Zeile array(Thema voll, Name, Bedeutung, art, noncached) - dieselbe
 *  Liste prueft eb_v2_haken_lage() gegen subscriptions.json. */
function eb_mqtt_hakenliste()
{
    $p = eb_mqtt_praefix();
    $aus = array();
    foreach (eb_mqtt_namen($p) as $z) {
        if ($z['haken']) { $aus[] = array($p . '/' . $z['thema'], $z['name'], $z['bedeutung'], $z['art'], $z['noncached']); }
    }
    return $aus;
}

/**
 * Pruefzeile "Namenstabelle" (Entwurf eb 2.4): jeder Name der Tabelle ist ein Thema aus eb_mqtt_themen()
 * (dazu status/befehle der Bruecke) unter dem eingestellten Praefix, und jedes Thema steht in der Tabelle.
 * Die Gegenseite wird OHNE eb_mqtt_gateway_name() gebildet. $namen: fuer die Gegenprobe (ein falsch
 * geschriebener Name muss rot werden). Rueckgabe array(1|0, Text).
 */
function eb_mqtt_namen_probe($namen = null)
{
    $p = eb_mqtt_praefix();
    if ($namen === null) {
        $namen = array();
        foreach (eb_mqtt_namen($p) as $z) { $namen[] = $z['name']; }
    }
    $soll = array();
    foreach (array_merge(array_keys(eb_mqtt_themen()), array('status/befehle')) as $t) {
        $soll[] = strtr($p . '/' . $t, array('/' => '_', ' ' => '_', '%' => '_'));
    }
    $nur_tabelle = array_values(array_diff($namen, $soll));
    $nur_themen = array_values(array_diff($soll, $namen));
    if ($nur_tabelle || $nur_themen) {
        return array(0, sprintf(eb_klartext('SP.NAMEN_NEIN'),
            $nur_tabelle ? implode(', ', $nur_tabelle) : '-', $nur_themen ? implode(', ', $nur_themen) : '-'));
    }
    return array(1, sprintf(eb_klartext('SP.NAMEN_JA'), count($namen)));
}

/* ---------------- Gateway V2: Selbsttest der Haken (Nachtwelle N9, 0.9.38) ---------------- */

/**
 * Die Abos des MQTT-Gateways V2 aus config/system/subscriptions.json (Subscriptions[].Id je Thema, Noncached):
 * array(Thema => Noncached ja/nein), null = nicht lesbar. Form wie MGiSmart 1.1.28 mg_v2_abos(), Govee 0.9.30
 * gv_mqtt_v2_haken_lage() und ACTiKamera 1.9.34 (Nachtwelle N4); die Datei liest eb_v2_haken_lage(). Rein.
 */
function eb_v2_abos($daten)
{
    if (!is_array($daten)) {
        return null;
    }
    $liste = array();
    foreach (array('Subscriptions', 'subscriptions') as $s) {
        if (isset($daten[$s]) && is_array($daten[$s])) {
            $liste = $daten[$s];
            break;
        }
    }
    $abo = array();
    foreach ($liste as $e) {
        if (!is_array($e)) {
            continue;
        }
        $id = '';
        foreach (array('Id', 'id', 'Topic', 'topic') as $k) {
            if (isset($e[$k]) && is_string($e[$k])) {
                $id = trim($e[$k]);
                break;
            }
        }
        if ($id === '') {
            continue;
        }
        $nc = false;
        foreach (array('Noncached', 'noncached') as $k) {
            if (isset($e[$k]) && is_scalar($e[$k])) {
                $nc = ($e[$k] === true || in_array(strtolower(trim((string) $e[$k])), array('1', 'true', 'yes', 'on'), true));
                break;
            }
        }
        $abo[$id] = !empty($abo[$id]) || $nc;
    }
    return $abo;
}

/**
 * Soll gegen Ist, rein (liest nichts): array(1|0, fehlt[], noncached_fehlt[], noncached_zu_viel[], angehakt, soll).
 * Soll je Zeile array('thema' => volles Thema, 'name' => Gateway-Name, 'noncached' => bool). Noncached wird in
 * beide Richtungen verglichen: fehlt es, reicht das Gateway einen gleichen Wert nach einem Neustart des Miniservers
 * nicht weiter; steht es zu viel, geht jeder Wert erneut an den Miniserver.
 */
function eb_v2_haken_abgleich(array $soll, array $abo)
{
    $fehlt = array();
    $nc_fehlt = array();
    $nc_zuviel = array();
    $da = 0;
    foreach ($soll as $e) {
        if (!array_key_exists($e['thema'], $abo)) {
            $fehlt[] = $e['name'];
            continue;
        }
        $da++;
        if ($e['noncached'] && !$abo[$e['thema']]) {
            $nc_fehlt[] = $e['name'];
        } elseif (!$e['noncached'] && $abo[$e['thema']]) {
            $nc_zuviel[] = $e['name'];
        }
    }
    return array(($fehlt || $nc_fehlt || $nc_zuviel) ? 0 : 1, $fehlt, $nc_fehlt, $nc_zuviel, $da, count($soll));
}

/**
 * Das Soll fuer den Selbsttest: eb_mqtt_hakenliste() - DIESELBE Funktion wie die Hakenliste im Reiter Einbindung in
 * Loxone, Schritt 2 (Regeln/07; 16 Zahlen der Musterseite und status/befehle, 17 Haken, keine Textthemen).
 * Noncached aus eb_mqtt_noncached(): status/ok und status/befehle.
 */
function eb_v2_haken_soll()
{
    $aus = array();
    foreach (eb_mqtt_hakenliste() as $z) {
        $aus[] = array('thema' => $z[0], 'name' => $z[1], 'noncached' => !empty($z[4]));
    }
    return $aus;
}

/**
 * Selbsttestzeile "Gateway V2: sind alle Datenpunkte der Hakenliste angehakt?" (Nachtwelle N9, Vorschrift Punkt 4):
 * array(1|0|2, Text ohne Markup). 1 alle Haken da und Noncached wie in der Hakenliste; 0 es fehlt ein Haken oder
 * Noncached stimmt nicht (mit Namen); 2 trifft nicht zu (MQTT dieses Plugins aus, Gateway V1) oder nicht
 * feststellbar (Fassung 0, keine Wurzel, subscriptions.json nicht lesbar). Liest nur.
 */
function eb_v2_haken_lage()
{
    $cfg = eb_config(false);
    if (empty($cfg['mqtt_ein'])) {
        return array(2, eb_klartext('SP.V2_AUS'));
    }
    $m = eb_mqtt_zustand();
    $fassung = (int) $m['fassung'];
    $home = (string) eb_paths()['home'];
    if ($fassung === 0 || $home === '') {
        return array(2, eb_klartext('SP.V2_UNKLAR'));
    }
    if ($fassung < 2) {
        return array(2, eb_klartext('SP.V2_V1'));
    }
    $abo = eb_v2_abos(@json_decode((string) @file_get_contents($home . '/config/system/subscriptions.json'), true));
    if ($abo === null) {
        return array(2, eb_klartext('SP.V2_UNKLAR'));
    }
    $liste = eb_v2_haken_soll();
    if (!$liste) {
        return array(2, eb_klartext('SP.V2_LEER'));   // leere Hakenliste: kein Urteil (Hausform wie N7)
    }
    list($ok, $fehlt, $nc_fehlt, $nc_zuviel, $da, $soll) = eb_v2_haken_abgleich($liste, $abo);
    $txt = sprintf(eb_klartext('SP.V2_ZAHL'), $da, $soll);
    if ($fehlt) {
        $txt .= ' ' . sprintf(eb_klartext('SP.V2_FEHLT'), implode(', ', array_slice($fehlt, 0, 12))
            . (count($fehlt) > 12 ? ' …' : ''));
    }
    if ($nc_fehlt) {
        $txt .= ' ' . sprintf(eb_klartext('SP.V2_NC_FEHLT'), implode(', ', $nc_fehlt));
    }
    if ($nc_zuviel) {
        $txt .= ' ' . sprintf(eb_klartext('SP.V2_NC_ZUVIEL'), implode(', ', $nc_zuviel));
    }
    return array($ok, $txt);
}

/* ---------------- Befehle: EINE Funktion fuer Endpunkt und Befehlsbruecke ----------------
 * Bis 0.9.36 stand diese Pruefung in webfrontend/html/index.php. Seit 0.9.37 rufen der HTTP-Endpunkt
 * (Quelle 'http', Antwort unveraendert) und die Befehlsbruecke (Quelle 'mqtt', bin/befehle_zuordnung.php)
 * dieselbe Funktion: Wertpruefung, Maengelpruefung, X-7 (gleicher Zustand -> nichts schreiben),
 * eb_config_feld_setzen() unter Sperre, Zuruecklesen. Grundsatz bleibt: von aussen nur ein/aus und eine
 * STUFE, nie ein Wattwert. Die Token-Pruefung bleibt im Endpunkt; auf dem MQTT-Weg ersetzen sie die
 * Anmeldung am Broker und die beiden Haken (Entwurf gemeinsam E13). */

/**
 * Einen Befehl ausfuehren. $aktion 'ein' oder 'stufe', $roh der Wert als Text ("0"/"1" bzw. "0"/"1"/"2").
 * Rueckgabe array(HTTP-Code, Antworttext wie der Endpunkt ihn ausgibt, Grund: '' | WERT | MAENGEL |
 * SPEICHERN | AKTION).
 */
function eb_befehl_ausfuehren($aktion, $roh, $quelle = 'http')
{
    $roh = trim((string) $roh);
    $cfg = eb_config(false);
    $weg = ($quelle === 'mqtt') ? 'ueber MQTT' : ($quelle === 'web' ? 'ueber das Schaubild' : 'ueber den Endpunkt');
    if ($aktion === 'ein') {
        /* Abweisen statt zurechtbiegen: (int)"aus" waere 0, und die Regelung
         * ginge auf einen Tippfehler hin aus, ohne dass jemand es merkt. */
        if (!in_array($roh, array('0', '1'), true)) {
            return array(400, "FEHLER;OK=0;GRUND=WERT\n"
                . "wert muss 0 oder 1 sein, empfangen wurde: " . substr($roh, 0, 40) . "\n", 'WERT');
        }
        $neu = ($roh === '1') ? 1 : 0;
        /* Dieselbe Pruefung wie in der Oberflaeche (seit 0.9.27 sperren nur die Maengel aus
         * eb_maengel_sperrend()). Fail closed: im Zweifel nicht einschalten. */
        if ($neu === 1) {
            $mangel = eb_maengel_sperren(eb_maengel($cfg));
            if ($mangel) {
                $t = "FEHLER;OK=0;GRUND=MAENGEL;EIN=" . (int) $cfg['ein'] . "\n";
                foreach ($mangel as $k) { $t .= eb_klartext($k) . "\n"; }
                return array(409, $t, 'MAENGEL');
            }
        }
        $gleich = ((int) $cfg['ein'] === $neu);     // X-7
        if (!$gleich) {
            /* EIN Feld, unter Sperre (eb_config_feld_setzen). */
            if (!eb_config_feld_setzen('ein', $neu)) {
                return array(500, "FEHLER;OK=0;GRUND=SPEICHERN\n", 'SPEICHERN');
            }
            eb_log('Regelung ' . $weg . ' ' . ($neu ? 'eingeschaltet' : 'ausgeschaltet') . '.');
        }
        /* Die Wirkung melden, nicht die Absicht: zurueckgelesen aus der Datei. */
        return array(200, "EIN=" . (int) eb_config(false)['ein'] . ($gleich ? ';UNVERAENDERT=1' : '') . "\n", '');
    }
    if ($aktion === 'stufe') {
        /* Gewaehlt wird eine STUFE, nie ein Wert - im schlimmsten Fall die schaerfste der drei, die der
         * Betreiber selbst eingetragen hat. */
        if (!in_array($roh, array('0', '1', '2'), true)) {
            return array(400, "FEHLER;OK=0;GRUND=WERT\n"
                . "wert muss 0, 1 oder 2 sein, empfangen wurde: " . substr($roh, 0, 40) . "\n", 'WERT');
        }
        $neu = (int) $roh;
        $gleich = ((int) $cfg['stufe'] === $neu);     // X-7
        if (!$gleich) {
            if (!eb_config_feld_setzen('stufe', $neu)) {
                return array(500, "FEHLER;OK=0;GRUND=SPEICHERN\n", 'SPEICHERN');
            }
            eb_log('Zielstufe ' . $weg . ' auf ' . $neu . ' gestellt.');
        }
        $frisch = eb_config(false);
        return array(200, "STUFE=" . (int) $frisch['stufe'] . ";ZIEL=" . (int) eb_ziel_w($frisch)
            . ($gleich ? ';UNVERAENDERT=1' : '') . "\n", '');
    }
    return array(400, "FEHLER;OK=0;GRUND=AKTION_UNBEKANNT\n", 'AKTION');
}

/** Die Rueckgabe von eb_befehl_ausfuehren() fuer die Bruecke: array(bool, Grund). 200 heisst angenommen,
 *  auch mit UNVERAENDERT=1; sonst der Grund (MAENGEL, WERT, SPEICHERN) in die Quittung. */
function eb_befehl_bruecke($r)
{
    if (is_array($r) && isset($r[0]) && (int) $r[0] === 200) { return array(true, ''); }
    $g = (is_array($r) && isset($r[2]) && $r[2] !== '') ? (string) $r[2] : 'FEHLER';
    return array(false, $g);
}

/** Einstellungen fuer die Zuordnung (Entwurf gemeinsam 2.5): Praefix aus mqtt_topic, annehmen = Haken
 *  "Befehle ueber MQTT annehmen" UND MQTT an, eingreifend = zweiter Haken "Bremse ueber MQTT steuern". */
function eb_befehle_einstellungen()
{
    $c = eb_config(false);
    $mqtt = !empty($c['mqtt_ein']);
    return array('praefix' => trim((string) $c['mqtt_topic'], '/'),
                 'annehmen' => !empty($c['befehle_mqtt_ein']) && $mqtt,
                 'eingreifend' => !empty($c['befehle_mqtt_steuern']), 'mqtt_ein' => $mqtt);
}

/** Der Befehl, wie Loxone ihn sendet (Liste "Einspeisebremse" #38/#40/#42): Puls mit fester 1, Stufe
 *  mit <v.0>. Unter dem eingestellten Praefix; dieselbe Form wie bb_loxone_befehl() der Bruecke. */
function eb_befehl_loxone($name)
{
    $wert = ($name === 'stufe') ? '<v.0>' : '1';
    return 'publish ' . eb_mqtt_praefix() . '/befehl/' . $name . ' ' . $wert;
}

/* ---------------- Befehlsbruecke (bin/befehlsbruecke.php, Stammfassung Werkzeuge/gemeinsam) ---------------- */

/** Wo liegt bin/befehlsbruecke.php? Installiert unter bin/plugins/<ordner>, im Archiv neben webfrontend. */
function eb_bruecke_datei()
{
    $p = eb_paths();
    $kand = array();
    if ($p['home'] !== '') { $kand[] = $p['bindir'] . '/befehlsbruecke.php'; }
    $kand[] = dirname(dirname(__DIR__)) . '/bin/befehlsbruecke.php';
    foreach ($kand as $k) {
        if (is_file($k)) { return $k; }
    }
    return '';
}

/** Die Bruecke als Bibliothek laden (BB_NUR_LADEN: kein Hauptteil). */
function eb_bruecke_laden()
{
    if (function_exists('bb_waechter')) { return true; }
    $f = eb_bruecke_datei();
    if ($f === '') { return false; }
    if (!defined('BB_NUR_LADEN')) { define('BB_NUR_LADEN', true); }
    require_once $f;
    return function_exists('bb_waechter');
}

/**
 * Direktstart bzw. -stopp beim Speichern des Reiters MQTT (Bauart fer_bruecke_schalten(), mo_bruecke_schalten()):
 * der Waechter im Minutentakt startet nach einem Start hoechstens alle 600 s neu. befehlsbruecke.sh start startet
 * nur nach --soll, nie als root, nie waehrend eines Updates, nie doppelt.
 * Rueckgabe array(''|'ein'|'aus'|'start_fehl'|'stop_fehl', Ausgabe).
 */
function eb_bruecke_schalten()
{
    if (!eb_bruecke_laden()) { return array('', ''); }
    $p = bb_pfade();
    if (!$p) { return array('', ''); }
    $e = eb_befehle_einstellungen();
    $laeuft = (bool) bb_dienste();
    if ($e['annehmen']) {
        if ($laeuft) { return array('', ''); }
        list($rc, $aus) = bb_sh($p, 'start');
        if ($rc === 0 && bb_dienste()) {
            eb_log('Befehlsbruecke beim Speichern gestartet.');
            return array('ein', $aus);
        }
        eb_log('Befehlsbruecke: Start beim Speichern gescheitert (Rueckgabe ' . (int) $rc . '): ' . substr($aus, 0, 200));
        return array('start_fehl', $aus);
    }
    if (!$laeuft) { return array('', ''); }
    list($rc, $aus) = bb_sh($p, 'stop');
    if ($rc === 0 && !bb_dienste()) {
        eb_log('Befehlsbruecke beim Speichern angehalten.');
        return array('aus', $aus);
    }
    return array('stop_fehl', $aus);
}

/** Die Befehlsliste der Bruecke (bb_liste(): EINE Quelle fuer Reiter und Vorlage) oder null. */
function eb_befehle_liste()
{
    if (!eb_bruecke_laden()) { return null; }
    list($z) = bb_zuordnung_laden();
    if ($z === null) { return null; }
    list($f) = bb_zuordnung_pruefen($z);
    if ($f) { return null; }
    return bb_liste($z, bb_einstellungen($z));
}

/** Vorlage "Einspeisebremse MQTT-Befehle" (bb_vorlage()): eigener Virtueller Ausgang an den UDP-Eingang des
 *  Gateways. Rueckgabe array(name, inhalt) oder null. */
function eb_befehle_vorlage()
{
    $l = eb_befehle_liste();
    if ($l === null) { return null; }
    $host = isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] !== ''
        ? preg_replace('/[^A-Za-z0-9\.\-]/', '', preg_replace('/:\d+\z/', '', (string) $_SERVER['HTTP_HOST']))
        : (gethostname() ?: 'loxberry');
    $mz = eb_mqtt_zustand();
    $port = (int) $mz['udpport'];
    return array('VQ_einspeisebremse_mqtt.xml', bb_vorlage($l, $host !== '' ? $host : 'loxberry', $port > 0 ? $port : 11884));
}

/** Zeile "Laeuft die Befehlsbruecke?" (Entwurf gemeinsam 2.11): array(1|0|-1, Text). Gemessen wird das
 *  Erzeugnis (zustand.json: ts, abo, Zaehler) und ob ein Dienst argumentweise laeuft - wie der Waechter. */
function eb_pruef_bruecke()
{
    if (!eb_bruecke_laden()) { return array(0, eb_klartext('BEFEHL.P_FEHLT')); }
    list($z, $fehler) = bb_zuordnung_laden();
    if ($z === null) { return array(0, sprintf(eb_klartext('BEFEHL.P_DEFEKT'), $fehler)); }
    list($f) = bb_zuordnung_pruefen($z);
    if ($f) { return array(0, sprintf(eb_klartext('BEFEHL.P_DEFEKT'), $f[0])); }
    $c = eb_config(false);
    if (empty($c['befehle_mqtt_ein'])) { return array(-1, eb_klartext('BEFEHL.P_AUS')); }
    if (empty($c['mqtt_ein'])) { return array(-1, eb_klartext('BEFEHL.P_MQTT_AUS')); }
    if (!bb_pfade()) { return array(-1, eb_klartext('BEFEHL.P_ARCHIV')); }
    $zu = bb_zustand_lesen();
    $alter = ($zu && isset($zu['ts'])) ? time() - (int) $zu['ts'] : null;
    if (!bb_dienste()) { return array(0, eb_klartext('BEFEHL.P_STEHT')); }
    if ($alter === null || $alter > BB_WACHE_GRENZE) { return array(0, sprintf(eb_klartext('BEFEHL.P_HAENGT'), (int) $alter)); }
    if (empty($zu['abo'])) {
        return array(0, sprintf(eb_klartext('BEFEHL.P_OHNE_ABO'), isset($zu['fehler']) ? (string) $zu['fehler'] : ''));
    }
    $zl = (isset($zu['zaehler']) && is_array($zu['zaehler'])) ? $zu['zaehler'] : array();
    $t = sprintf(eb_klartext('BEFEHL.P_LAEUFT'), date('d.m.Y H:i', isset($zu['start']) ? (int) $zu['start'] : time()),
                 isset($zl['angenommen']) ? (int) $zl['angenommen'] : 0, isset($zl['abgelehnt']) ? (int) $zl['abgelehnt'] : 0,
                 isset($zl['verworfen']) ? (int) $zl['verworfen'] : 0);
    if (!empty($zu['letzter']) && is_array($zu['letzter'])) {
        $t .= ' ' . sprintf(eb_klartext('BEFEHL.P_LETZTER'), (string) $zu['letzter']['name'],
                            (string) $zu['letzter']['ergebnis'], max(0, time() - (int) $zu['letzter']['zeit']));
    }
    if (!empty($zl['verworfen'])) { $t .= ' ' . eb_klartext('BEFEHL.P_VERWORFEN'); }
    return array(1, $t);
}

/** Die Zeilen von "befehlsbruecke.php --pruefen" (bb_pruefen()) fuer den Reiter Test; leer ohne Bruecke. */
function eb_bruecke_pruefzeilen()
{
    if (!eb_bruecke_laden()) { return array(); }
    ob_start();
    bb_pruefen();
    $aus = (string) ob_get_clean();
    return array_values(array_filter(explode("\n", $aus), 'strlen'));
}

/**
 * 0.9.51 (Entscheidung des Hausherrn 23.11.2026 "Nur gemeinsame Bereiche", Regeln/07): Zeile im Reiter Test -
 * faellt das gespeicherte Themen-Praefix auf einen gemeinsamen Bereich unter haus/? Speichern und Zurueckspielen
 * weisen ein solches Praefix ab; ein schon gespeichertes bleibt in Betrieb und ist hier rot, grau bei ausgeschaltetem MQTT.
 * Liste und Pruefung aus dem gemeinsamen Modul haus_bereiche.php. Rueckgabe array(stand, html).
 */
function eb_pruef_praefix_haus($cfg)
{
    $p = (trim((string) $cfg['mqtt_topic'], '/') !== '' ? trim((string) $cfg['mqtt_topic'], '/') : 'einspeisebremse');
    $b = hb_bereich($p);
    if ($b !== '') {
        if (!(!empty($cfg['mqtt_ein']))) {
            return array(-1, sprintf(eb_t('HAUSBEREICH.A_AUS'), strval($p), strval($b)));
        }
        return array(0, sprintf(eb_t('HAUSBEREICH.A_NEIN'), strval($p), strval($b)));
    }
    return array(1, sprintf(eb_t('HAUSBEREICH.A_JA'), strval($p)));
}

/**
 * 0.9.51: einmal je Aenderung eine Protokollzeile, solange das Praefix auf einen gemeinsamen Bereich faellt; der
 * Versand bleibt, wie er ist. Gemerkt in praefix_haus_gemeldet.txt im Datenordner. Rueckgabe der Bereich oder ''.
 */
function eb_praefix_haus_melden($cfg, $merk = null)
{
    $p = (trim((string) $cfg['mqtt_topic'], '/') !== '' ? trim((string) $cfg['mqtt_topic'], '/') : 'einspeisebremse');
    if ($merk === null) {
        $merk = eb_paths()['datadir'] . '/praefix_haus_gemeldet.txt';
    }
    $b = hb_melden_faellig($p, $merk);
    if ($b !== '') {
        eb_log(hb_logtext($p, $b));
    }
    return $b;
}

if (!function_exists('eb_meld_block')) {

/* ---------------- Statusmeldungen an SignalBot (0.9.51, gemeinsames Modul meldung.php) ----------------
 *
 * Auftrag des Hausherrn 23.11.2026, Entscheidungen 23.11.2026 ("haus/meldung (Empfehlung)", "Wie empfohlen"): dieselben
 * Anlaesse wie die Ansage, eigener Haken je Anlass, ab Werk aus; Sperre, Bremse und Versand im Modul. Die Erkennung legt
 * einen Anlass hin, wenn Ansage ODER Meldung ihn will (eb_ansage_anlass_an()); der Sender trennt die Wege wieder.
 */

/** Die ab-Werk-Haken der Ansage dieser Linie: so stehen auch die Haken der Meldung, solange der Block nie gespeichert ist. */
function eb_meld_haken_vorgabe()
{
    return array('notfall' => 1);
}

/** Der wirksame Block 'meldung' fuer den Betrieb (ungueltig gespeichert gilt als aus und wird im Formular genannt). */
function eb_meld_block($cfg = null)
{
    if ($cfg === null) { $cfg = eb_ansage_cfg(); }
    list($b) = meld_block(array_key_exists('meldung', $cfg) ? $cfg['meldung'] : null, eb_ansage_anlaesse(), eb_meld_haken_vorgabe());
    return $b;
}

/** Die Beanstandungen eines gespeicherten Blocks (leer = gueltig). */
function eb_meld_bean($cfg = null)
{
    if ($cfg === null) { $cfg = eb_ansage_cfg(); }
    list(, $f) = meld_block(array_key_exists('meldung', $cfg) ? $cfg['meldung'] : null, eb_ansage_anlaesse(), eb_meld_haken_vorgabe());
    return $f;
}

/** Der Kontext des Moduls: Datenordner (data/plugins/<ordner>, daraus der Absender) und Texte - wie bei der Ansage. */
function eb_meld_k()
{
    return eb_ansage_k();
}

/** Fuer die Ansage nur Eintraege, deren Ansage-Haken gesetzt ist; ein Eintrag ohne bekannten Anlass bleibt wie bisher. */
function eb_meld_nur_ansage(array $l, $cfg = null)
{
    if ($cfg === null) { $cfg = eb_ansage_cfg(); }
    $anl = eb_ansage_anlaesse();
    $aus = array();
    foreach ($l as $e) {
        if (is_array($e) && array_key_exists(meld_anlass_von($e), $anl) && !eb_ansage_anlass_sprache(meld_anlass_von($e), $cfg)) { continue; }
        $aus[] = $e;
    }
    return $aus;
}

/** Die Eintraege an SignalBot melden. Protokoll: eine Zeile, wenn gesendet oder gescheitert (nie der Text). */
function eb_meld_senden(array $l, $cfg = null)
{
    if ($cfg === null) { $cfg = eb_ansage_cfg(); }
    $b = eb_meld_block($cfg);
    if (empty($b['ein']) || !$l) { return null; }
    $a = meld_regel_senden($l, $b, eb_meld_k());
    if ($a['regel'] === '' || in_array($a['regel'], array('BREMSE', 'STAND', 'ORDNER'), true)) {
        eb_log(meld_regel_kurz($a));
    }
    return $a;
}

/** Der Knopf "Testmeldung senden": array(angenommen, Satz). Geht an Haken, Sperre und Bremse vorbei. */
function eb_meld_test()
{
    $r = meld_testmeldung(eb_meld_k());
    eb_log('Testmeldung an SignalBot: ' . ($r[0] ? 'angenommen' : 'nicht angenommen'));
    return $r;
}
}
