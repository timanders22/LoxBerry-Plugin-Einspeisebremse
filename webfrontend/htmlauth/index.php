<?php
/**
 * Einspeisebremse - Bedienoberflaeche
 *
 * Reiter: Einstellungen | Schaubild | MQTT | Einbindung in Loxone | Test | Logdateien
 *
 * Diese Datei ist NUR Oberflaeche. Gerechnet wird in eb_regel.php,
 * gemessen und gestellt in bin/eb_dienst.php.
 *
 * Praefix 'eb_', weil LBWeb::lbheader() SDK-Globale setzt.
 * Kompatibel mit PHP 7.4 und PHP 8.x (LoxBerry 3.x/4.x).
 */

require_once __DIR__ . '/eingaben.php';
eingaben_pruefen(array('s_adresse' => 1, 's_anteil' => 1, 's_art' => 1, 's_auffrisch' => 1, 's_einheit' => 1, 's_inhalt' => 1,
    's_name' => 1, 's_spitze' => 1, 's_still' => 1, 'tts_ziel_art' => 1, 'tts_ziel_ein' => 1, 'tts_ziel_laut' => 1,
    'tts_ziel_loeschen' => 1, 'tts_ziel_sprache' => 1, 'tts_ziel_wo' => 1));
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);

/* Die Bibliothek liegt im UNANGEMELDETEN Bereich. Der Weg dorthin sieht im
 * Archiv anders aus als installiert - deshalb eine Kandidatenliste und
 * keine Rechnung. Genau daran ist das Intercom-Plugin mit HTTP 500
 * gescheitert. */
$eb_gefunden = false;
foreach (array(
    dirname(dirname(__DIR__)) . '/html/plugins/' . basename(__DIR__) . '/eb_lib.php',
    dirname(dirname(dirname(__DIR__))) . '/html/plugins/' . basename(__DIR__) . '/eb_lib.php',
    dirname(__DIR__) . '/html/eb_lib.php',
) as $eb_kandidat) {
    if (is_file($eb_kandidat)) { require_once $eb_kandidat; $eb_gefunden = true; break; }
}
if (!$eb_gefunden) {
    echo '<p><b>Fehler:</b> eb_lib.php wurde nicht gefunden. Bitte das Plugin neu installieren.</p>';
    exit;
}
require_once __DIR__ . '/eb_test.php';

$eb_p = eb_paths();
if ($eb_p['home'] !== '' && is_file($eb_p['home'] . '/libs/phplib/loxberry_system.php')) {
    require_once $eb_p['home'] . '/libs/phplib/loxberry_system.php';
    require_once $eb_p['home'] . '/libs/phplib/loxberry_web.php';
}

/* Die Positivliste der Reiter - AUSGESCHRIEBEN und nicht erzeugt.
 *
 * Eine erzeugte Liste findet kein Pruefwerkzeug im Quelltext; es meldet
 * die Reiter dann als fehlend, und man sucht an der falschen Stelle.
 * Ausschreiben allein genuegt aber nicht: dass diese Liste, die Leiste
 * weiter unten und die Bereiche zusammenpassen, misst der Reiter Test
 * nach. Wer hier einen Reiter ergaenzt, ergaenzt drei Stellen. */
$eb_reiter_liste = array('tab-settings', 'tab-schaubild', 'tab-mqtt', 'tab-loxone', 'tab-test', 'tab-log');
$eb_tab = 'tab-settings';
if (isset($_POST['activetab']) && in_array((string) $_POST['activetab'], $eb_reiter_liste, true)) {
    $eb_tab = (string) $_POST['activetab'];
} elseif (isset($_GET['form'])
          && in_array('tab-' . (string) $_GET['form'], $eb_reiter_liste, true)) {
    $eb_tab = 'tab-' . (string) $_GET['form'];
}

$eb_meldungen = array();
$eb_fehler = array();
$eb_eingaben_post = null;     // X-2: die Eingaben eines beanstandeten Formulars

/* ---------- X-2: Eingaben nach einer Beanstandung (B-Nachzug, 01.10.2026) ----------
 *
 * Regeln/04, "Nach einer Beanstandung stehen die eingetippten Werte wieder im
 * Formular". Mit der Einmalmeldung reisen unter 'eingaben' die Felder des EINEN
 * beanstandeten Formulars und die Namen der beanstandeten Felder. In diesen
 * Formularen steht kein Geheimnis: das Aktionstoken hat kein Eingabefeld, das
 * Formularmerkmal steht in keiner Liste unten. Ein Wert, der kein gueltiges
 * UTF-8 ist oder laenger als 4096 Byte, reist nicht mit; sein Feld zeigt dann
 * den gespeicherten Wert (und bleibt markiert). */
function eb_eingabe_felder($formular)
{
    if ($formular === 'mqtt') {
        return array('mqtt_ein', 'mqtt_topic', 'haus_netz_ein', 'befehle_mqtt_ein', 'befehle_mqtt_steuern');
    }
    if ($formular === 'vorlage') {
        return array('vorlage_quellen', 'vq_ziel', 'vq_wert');
    }
    if ($formular === 'einstellungen') {
        $f = array();
        foreach (array_keys(eb_quellenfelder()) as $k) {
            foreach (array('_art', '_adresse', '_pfad', '_faktor', '_inv') as $s) { $f[] = $k . $s; }
        }
        return array_merge($f, eb_eingabe_reihen(), array(
            'sp_name', 'sp_art', 'sp_einheit', 'sp_spitze', 'sp_still', 'sp_adresse', 'sp_inhalt',
            'ziel_w', 'totband_w', 'rampe_ab_w', 'rampe_auf_w', 'drossel_min_w', 'notfall_s',
            'notfall_w', 'frei_w', 'lade_max_w', 'soc_max', 'wirkung_s', 'takt', 'quelle_alter_s',
            'ziel1_w', 'ziel2_w', 'speicher_zuerst', 'bilanz_ein', 'verlauf_ein',
            'speicher_extern', 'extern_wirkung_s', 'steller_von_ein'));
    }
    return array();
}
/* Die Felder mit Zeilenindex (Stellglieder, 0 bis EB_STELLER-1). */
function eb_eingabe_reihen()
{
    return array('s_name', 's_art', 's_einheit', 's_spitze', 's_anteil', 's_still',
                 's_adresse', 's_inhalt', 's_auffrisch');
}
/* Ein einzelner Wert, der mitreisen darf: Zeichenkette, UTF-8, hoechstens 4096 Byte. */
function eb_eingabe_tauglich($w)
{
    return is_string($w) && strlen($w) <= 4096 && preg_match('//u', $w) === 1;
}
/* Ein Feld beanstanden (Formularname, bei Zeilen mit Index "s_art[1]");
 * ohne Argument die Liste. null tut nichts. */
function eb_bean($feld = null)
{
    static $liste = array();
    if ($feld !== null && $feld !== '' && !in_array((string) $feld, $liste, true)) {
        $liste[] = (string) $feld;
    }
    return $liste;
}
/* Die Eingaben eines Formulars aus $_POST sammeln - nur die Felder der Liste. */
function eb_eingaben_sammeln($formular)
{
    $werte = array();
    $reihen = eb_eingabe_reihen();
    foreach (eb_eingabe_felder($formular) as $f) {
        if (!isset($_POST[$f])) { continue; }
        $w = $_POST[$f];
        if (in_array($f, $reihen, true)) {
            if (!is_array($w)) { continue; }
            $zeilen = array();
            foreach ($w as $k => $v) {
                if (!preg_match('/^\d{1,2}\z/', (string) $k) || (int) $k >= EB_STELLER) { continue; }
                if (eb_eingabe_tauglich($v)) { $zeilen[(string) (int) $k] = $v; }
            }
            $werte[$f] = $zeilen;
        } elseif (eb_eingabe_tauglich($w)) {
            $werte[$f] = $w;
        }
    }
    return array('formular' => $formular, 'werte' => $werte, 'falsch' => eb_bean());
}
/* Beim GET: die Eingaben aus der Einmalmeldung pruefen (Form, Felder der
 * Liste, nichts anderes) und fuer die Seite ablegen. Ohne Argument: der Stand. */
function eb_eingaben($setzen = null)
{
    static $e = null;
    if ($setzen !== null) {
        $e = null;
        if (is_array($setzen) && isset($setzen['formular'], $setzen['werte'], $setzen['falsch'])
            && is_string($setzen['formular']) && is_array($setzen['werte'])
            && is_array($setzen['falsch'])) {
            $erlaubt = eb_eingabe_felder($setzen['formular']);
            $werte = array();
            foreach ($setzen['werte'] as $f => $w) {
                if (!in_array((string) $f, $erlaubt, true)) { continue; }
                if (is_array($w)) {
                    $werte[$f] = array();
                    foreach ($w as $k => $v) { if (eb_eingabe_tauglich($v)) { $werte[$f][(string) $k] = $v; } }
                } elseif (eb_eingabe_tauglich($w)) {
                    $werte[$f] = $w;
                }
            }
            $falsch = array();
            foreach ($setzen['falsch'] as $n) {
                if (is_string($n) && preg_match('/^[a-z0-9_]+(\[\d{1,2}\])?\z/', $n)) { $falsch[] = $n; }
            }
            if ($erlaubt) {
                $e = array('formular' => $setzen['formular'], 'werte' => $werte, 'falsch' => $falsch);
            }
        }
    }
    return $e;
}
/* Gilt fuer dieses Feld eine Eingabe? Nur, wenn es zum beanstandeten Formular gehoert. */
function eb_eingabe_aktiv($feld)
{
    $e = eb_eingaben();
    return $e !== null && in_array($feld, eb_eingabe_felder($e['formular']), true);
}
/* Wert eines Text- oder Auswahlfelds: die Eingabe, sonst der gespeicherte Wert. */
function eb_w($feld, $gespeichert, $idx = null)
{
    if (eb_eingabe_aktiv($feld)) {
        $e = eb_eingaben();
        $w = isset($e['werte'][$feld]) ? $e['werte'][$feld] : null;
        if ($idx !== null) {
            $w = (is_array($w) && isset($w[(string) (int) $idx])) ? $w[(string) (int) $idx] : null;
        }
        if (is_string($w)) { return $w; }
    }
    return (string) $gespeichert;
}
/* Haken: nach einer Beanstandung so, wie er abgeschickt wurde. */
function eb_h($feld, $gespeichert, $idx = null)
{
    if (!eb_eingabe_aktiv($feld)) { return !empty($gespeichert); }
    $e = eb_eingaben();
    $w = isset($e['werte'][$feld]) ? $e['werte'][$feld] : null;
    if ($idx !== null) { return is_array($w) && isset($w[(string) (int) $idx]); }
    return $w !== null;
}
/* Markierung eines beanstandeten Felds (Attribute, schon maskiert). */
function eb_m($feld, $idx = null)
{
    $e = eb_eingaben();
    $n = (string) $feld . ($idx !== null ? '[' . (int) $idx . ']' : '');
    return ($e !== null && in_array($n, $e['falsch'], true))
        ? ' class="sm-beanstandet" aria-invalid="true"' : '';
}

/* ---------------------------------------------------------------- *
 * Der Wachposten - EIN Posten, vor allen Handlern.
 * Abgewiesen heisst gemeldet, und es wird NICHTS ausgefuehrt: $_POST
 * wird geleert, nur der aktive Reiter bleibt stehen, damit der Bediener
 * nach der Abweisung dort steht, wo er war.
 * ---------------------------------------------------------------- */
$eb_wache = eb_wachposten();
if ($eb_wache !== '') {
    $eb_reiter_merk = isset($_POST['activetab']) && is_string($_POST['activetab'])
        ? (string) $_POST['activetab'] : null;
    $_POST = array();
    if ($eb_reiter_merk !== null) {
        $_POST['activetab'] = $eb_reiter_merk;
    }
    $eb_fehler[] = $eb_wache;
}

$eb_testausgabe = '';
$eb_post = (isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '') === 'POST';

$eb_bild = require __DIR__ . '/schaubild_linie.php';
$eb_bild_felder = eb_fmt() . '<input data-role="none" type="hidden" name="activetab" value="tab-schaubild">';
if (!$eb_post) { schaubild_abruf($eb_bild, $eb_bild_felder); }
if ($eb_post && isset($_POST['action']) && $_POST['action'] === 'schaubild') {
    list($eb_bild_ok, $eb_bild_satz) = schaubild_absenden($eb_bild, $_POST);
    if ($eb_bild_ok) { $eb_meldungen[] = eb_e($eb_bild_satz); } else { $eb_fehler[] = eb_e($eb_bild_satz); }
    $eb_tab = 'tab-schaubild';
}

/* Die Einmalmeldung der vorigen Anfrage - NUR beim GET (Regeln/04): beim
 * POST ist $eb_fehler zugleich der Sammler der Eingabepruefung, und eine
 * alte Beanstandung verhinderte dort das naechste Speichern. */
if (!$eb_post) {
    $eb_einmal = eb_einmal_lesen();
    if ($eb_einmal) {
        $eb_meldungen = $eb_einmal['meldungen'];
        $eb_fehler = array_merge($eb_fehler, $eb_einmal['fehler']);
        $eb_testausgabe = $eb_einmal['test'];
        eb_eingaben($eb_einmal['eingaben']);     // X-2
    }
}

/* ==================================================================
 * DIE HANDLER STEHEN VOR lbheader() - DAS IST BAUVORSCHRIFT
 * ==================================================================
 *
 * Stand der Kopf davor, war er beim Aufruf von header() schon
 * geschrieben - "Cannot modify header information", und der Knopf
 * "Einstellungen sichern" lieferte eine Seite mit angehaengtem JSON
 * statt einer Datei.
 *
 * Am PHP-CLI ist das unsichtbar: header() ist dort wirkungslos und
 * headers_sent() immer falsch. Und wer OHNE gueltiges Formularmerkmal
 * misst, wird vom Wachposten abgewiesen, bevor der Handler anlaeuft.
 * Beides hat den Fehler lange verdeckt.
 *
 * Reihenfolge: Bibliothek, Konfiguration, Wachposten, Reiterwahl,
 * ALLE Handler samt Downloads, dann erst lbheader(), dann HTML.
 * ================================================================== */
/* ---------------- Vorlage herunterladen ---------------- */
if ($eb_post && isset($_POST['vorlage'])) {
    /* Welle Bild 10 VOLL (0.9.34): value "vq" liefert die Steuervorlage (virtueller Ausgang
     * "Einspeisebremse steuern"), jeder andere Wert wie bisher die Eingangsvorlage. */
    list($eb_name, $eb_inhalt) = (is_string($_POST['vorlage']) && $_POST['vorlage'] === 'vq')
        ? eb_vorlage_steuern() : eb_vorlage();
    if ($eb_inhalt === '') {
        $eb_fehler[] = eb_t('LOX.FEHLER_VORLAGE');
        $eb_tab = 'tab-loxone';
    } else {
        while (ob_get_level() > 0) { @ob_end_clean(); }
        header('Content-Type: application/xml; charset=utf-8');
        // Anfuehrungszeichen um den Dateinamen: ohne sie bricht jeder Name
        // mit einem Leerzeichen darin.
        header('Content-Disposition: attachment; filename="' . $eb_name . '"');
        echo $eb_inhalt;
        exit;
    }
}

/* ---------------- Vorlage der MQTT-Befehle (Gruppe 3 / MQTT, 0.9.37) ----------------
 * Eigener Ausgang "Einspeisebremse MQTT-Befehle" aus der Tabelle der Befehlsbruecke (bb_vorlage(),
 * eb_befehle_vorlage()). Liest nur. */
if ($eb_post && isset($_POST['vorlage_bb'])) {
    $eb_bv = eb_befehle_vorlage();
    if (is_array($eb_bv)) {
        while (ob_get_level() > 0) { @ob_end_clean(); }
        header('Content-Type: application/xml; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $eb_bv[0] . '"');
        echo $eb_bv[1];
        exit;
    }
    $eb_fehler[] = eb_t('BEFEHL.FEHLER_VORLAGE');
    $eb_tab = 'tab-loxone';
}

/* ---------------- Regelung ein- oder ausschalten ---------------- */
/* Sprachansagen, eigenes Formular. Die Testansage spricht immer. */
/* 0.9.51: Testmeldung an SignalBot (Knopf unter den Sprachansagen) - wie die Testansage darunter. */
if ($eb_post && isset($_POST['meld_test'])) {
    list($eb_at, $eb_ag) = eb_meld_test();
    if ($eb_at) { $eb_meldungen[] = eb_e(eb_t('SIGNALMELDUNG.T_OK')); } else { $eb_fehler[] = eb_e($eb_ag); }
    $eb_tab = 'tab-settings';
}
if ($eb_post && isset($_POST['ansage_test'])) {
    list($eb_at, $eb_ag) = eb_ansage_test();
    if ($eb_at) { $eb_meldungen[] = eb_e(eb_t('ANSAGEPLUGIN.M_TEST_OK')); } else { $eb_fehler[] = eb_e(eb_t('ANSAGEPLUGIN.M_TEST_FEHL') . ' ' . $eb_ag); }
    $eb_tab = 'tab-settings';
}
if ($eb_post && isset($_POST['ansage_speichern'])) {
    list($eb_ao, $eb_af, $eb_ah) = eb_ansage_post($_POST);
    if ($eb_af) { foreach ($eb_af as $eb_ax) { $eb_fehler[] = eb_e($eb_ax); } }
    elseif ($eb_ao) { $eb_meldungen[] = eb_e(trim(eb_t('ANSAGEPLUGIN.M_OK') . ' ' . implode(' ', $eb_ah))); }
    else { $eb_fehler[] = eb_e(eb_t('ANSAGEPLUGIN.M_FEHL')); }
    $eb_tab = 'tab-settings';
}
if ($eb_post && isset($_POST['schalten'])) {
    $eb_cfg = eb_config();
    $eb_neu = ((string) $_POST['schalten'] === '1') ? 1 : 0;
    $eb_mangel = eb_maengel($eb_cfg);
    $eb_sperrt = eb_maengel_sperren($eb_mangel);
    if ($eb_neu === 1 && $eb_sperrt) {
        /* Nicht einschalten, solange etwas fehlt. Eine Regelung, die ohne
         * Zaehler oder ohne Stellglied "laeuft", meldet Betrieb und tut
         * nichts - das ist schlimmer als eine, die gar nicht erst angeht.
         * Seit 0.9.27 sperren nur die Maengel aus eb_maengel_sperrend(). */
        foreach ($eb_sperrt as $eb_k) { $eb_fehler[] = eb_t($eb_k); }
        $eb_fehler[] = eb_t('FEHLER.NICHT_EINGESCHALTET');
    } else {
        $eb_cfg['ein'] = $eb_neu;
        if (eb_config_speichern($eb_cfg)) {
            $eb_meldungen[] = eb_t($eb_neu ? 'ALLG.EINGESCHALTET' : 'ALLG.AUSGESCHALTET');
            /* Was nicht sperrt, wird beim Einschalten trotzdem gesagt. */
            if ($eb_neu === 1) {
                foreach (array_diff($eb_mangel, $eb_sperrt) as $eb_k) {
                    $eb_meldungen[] = eb_t('EINST.MANGEL_HINWEIS') . ': ' . eb_t($eb_k);
                }
            }
            eb_log('Regelung ' . ($eb_neu ? 'eingeschaltet' : 'ausgeschaltet') . ' (Oberflaeche).');
        } else {
            $eb_fehler[] = eb_t('FEHLER.SPEICHERN');
        }
    }
}

/* ---------------- Dienst starten, anhalten, neu starten ---------------- */
if ($eb_post && isset($_POST['dienst'])) {
    $eb_befehl = (string) $_POST['dienst'];
    // Positivliste, kein Durchreichen: was nicht dasteht, wird abgewiesen.
    if (!in_array($eb_befehl, array('start', 'stop', 'restart'), true)) {
        $eb_fehler[] = eb_t('TEST.M_UNBEKANNT');
    } else {
        $eb_skript = eb_dienst_skript();
        if ($eb_skript === '') {
            $eb_fehler[] = eb_t('DIENST.KEIN_SKRIPT');
        } else {
            $eb_aus = array();
            @exec(escapeshellarg($eb_skript) . ' ' . escapeshellarg($eb_befehl) . ' 2>&1',
                  $eb_aus, $eb_rc);
            /* Die WIRKUNG melden, nicht den Rueckgabewert: dienst.sh sagt
             * selbst, ob der Dienst hinterher laeuft. */
            /* Auch stop: dienst.sh endet mit 1 und sagt "liess sich NICHT
             * anhalten", wenn der Dienst weiterlaeuft. Bis 0.9.25 stand hier
             * trotzdem "angehalten" (in WSL gemessen, 28.09.2026). */
            if ($eb_rc === 0) {
                $eb_meldungen[] = eb_t($eb_befehl === 'start' ? 'DIENST.GESTARTET'
                    : ($eb_befehl === 'stop' ? 'DIENST.ANGEHALTEN' : 'DIENST.NEUGESTARTET'));
            } else {
                $eb_fehler[] = sprintf(eb_t('DIENST.FEHLER'),
                                       substr(implode(' ', $eb_aus), 0, 200));
            }
            eb_log('Dienst ' . $eb_befehl . ' ueber die Oberflaeche.');
        }
    }
    $eb_tab = 'tab-settings';
}

/* ---------------- Vorlage fuer die Messquellen anwenden ---------------- */
if ($eb_post && isset($_POST['vorlage_quellen'])) {
    $eb_vn = (string) $_POST['vorlage_quellen'];
    $eb_alle = eb_quellvorlagen();
    // Positivliste: was nicht dasteht, wird abgewiesen, nicht geraten.
    if (!isset($eb_alle[$eb_vn])) {
        $eb_fehler[] = eb_t('VORLAGE.UNBEKANNT');
        eb_bean('vorlage_quellen');     // X-2
    } else {
        $eb_v = $eb_alle[$eb_vn];
        /* Wohin die Vorlage schreibt. "ersatz" nimmt AUSSCHLIESSLICH den
         * Netzzaehler der Vorlage und legt ihn auf den Ersatzzaehler - alles
         * andere bleibt unberuehrt. Ohne diese Wahl liesse sich der
         * Ersatzzaehler ueberhaupt nicht aus einer Vorlage fuellen. */
        $eb_ziel = isset($_POST['vq_ziel']) ? (string) $_POST['vq_ziel'] : 'vorlage';
        if (!in_array($eb_ziel, array('vorlage', 'ersatz'), true)) {
            $eb_fehler[] = eb_t('VORLAGE.UNBEKANNT');
            eb_bean('vq_ziel');     // X-2
            $eb_v['quellen'] = array();
            $eb_ziel = 'nichts';
        }
        if ($eb_ziel === 'ersatz') {
            if (!isset($eb_v['quellen']['q_netz'])) {
                $eb_fehler[] = eb_t('VORLAGE.OHNE_NETZ');
                eb_bean('vorlage_quellen');     // X-2
                $eb_v['quellen'] = array();
                $eb_ziel = 'nichts';
            } else {
                $eb_v['quellen'] = array('q_netz2' => $eb_v['quellen']['q_netz']);
            }
        }
        /* Anfuehrungs- und Steuerzeichen werden nicht mehr still entfernt
         * (Entscheidung 19): bis 0.9.28 wurde aus der Angabe herausgeschnitten,
         * was nicht passte, und die Vorlage mit dem Rest angewendet. Still
         * bleibt nur der Leerraum am Rand. */
        $eb_wert_roh = (isset($_POST['vq_wert']) && is_string($_POST['vq_wert']))
            ? trim($_POST['vq_wert']) : '';
        $eb_wert_v = preg_replace('/[\x00-\x1F\x7F"\']/', '', $eb_wert_roh);
        if ($eb_wert_v !== $eb_wert_roh) {
            $eb_fehler[] = eb_t('VORLAGE.ZEICHEN');
            eb_bean('vq_wert');
        } elseif ($eb_v['quellen'] && $eb_wert_v === '') {
            $eb_fehler[] = eb_t('VORLAGE.OHNE_ANGABE');
            eb_bean('vq_wert');
        } else {
            $eb_cfg = eb_config();
            foreach ($eb_v['quellen'] as $eb_k => $eb_q) {
                $eb_neu_q = eb_quelle_vorgabe();
                $eb_neu_q['art'] = $eb_q['art'];
                $eb_neu_q['adresse'] = sprintf($eb_q['adresse'], $eb_wert_v);
                $eb_neu_q['pfad'] = $eb_q['pfad'];
                $eb_neu_q['faktor'] = $eb_q['faktor'];
                $eb_neu_q['invertieren'] = $eb_q['invertieren'];
                $eb_cfg[$eb_k] = $eb_neu_q;
            }
            if ($eb_ziel === 'nichts') {
                // Schon beanstandet - hier wird bewusst nichts geschrieben.
            } elseif (eb_config_speichern($eb_cfg)) {
                $eb_meldungen[] = eb_t($eb_ziel === 'ersatz'
                    ? 'VORLAGE.ANGEWENDET_ERSATZ' : 'VORLAGE.ANGEWENDET');
                $eb_meldungen[] = eb_t($eb_v['hinweis']);
                eb_log('Quellen-Vorlage ' . $eb_vn . ' angewendet.');
            } else {
                $eb_fehler[] = eb_t('FEHLER.SPEICHERN');
            }
        }
    }
    if (eb_bean()) {     // X-2: nur nach einer Beanstandung
        $eb_eingaben_post = eb_eingaben_sammeln('vorlage');
    }
    $eb_tab = 'tab-settings';
}

/* ---------------- Speichern ---------------- */
if ($eb_post && isset($_POST['speichern'])) {
    $eb_cfg = eb_config();

    /* Nur Steuerzeichen entfernen - ein hartes preg_replace auf eine
     * Positivliste zerstoert eingefuegte Werte (belegt am ACTi-Plugin am
     * 26.07.2026). Anfuehrungszeichen bleiben seit 0.9.26 stehen: bis
     * dahin machte schon ein unveraendertes Speichern aus dem in der Hilfe
     * empfohlenen Inhalt {"limit":{W}} ein {limit:{W}}, und der Dienst
     * schickte das als JSON. Jeder Wert geht maskiert in die Seite (eb_e),
     * in Vorlagen (eb_x) und an die Kommandozeile (escapeshellarg). */
    $eb_sauber = function ($s) {
        return trim(preg_replace('/[\x00-\x1F\x7F]/', '', (string) $s));
    };
    $eb_wert = function ($name, $vorgabe = '') use ($eb_sauber) {
        return isset($_POST[$name]) ? $eb_sauber($_POST[$name]) : $vorgabe;
    };
    $eb_reihe = function ($name, $i) use ($eb_sauber) {
        $a = isset($_POST[$name]) ? (array) $_POST[$name] : array();
        return isset($a[$i]) ? $eb_sauber($a[$i]) : '';
    };
    /* Eine Zahl pruefen statt sie stillschweigend zurechtzubiegen.
     * Seit dem B-Nachzug (Entscheidungen 16 und 19) ist auch ein LEERES Feld
     * eine Beanstandung. Bis 0.9.28 stand hier "leer -> null": bei den
     * Regelgroessen blieb damit still der alte Wert stehen, bei Stellgliedern
     * und Speicher still die Werksvorgabe - und der Rest wurde gespeichert.
     * $feld ist der Formularname fuer die Markierung (X-2). */
    $eb_zahl_pruef = function ($roh, $von, $bis, $bez, $feld = null) use (&$eb_fehler) {
        $roh = str_replace(',', '.', trim((string) $roh));
        if ($roh === '') {
            $eb_fehler[] = sprintf(eb_t('FEHLER.FELD_LEER'), $bez);
            eb_bean($feld);
            return null;
        }
        if (!is_numeric($roh)) {
            $eb_fehler[] = sprintf(eb_t('FEHLER.KEINE_ZAHL'), $bez, $roh);
            eb_bean($feld);
            return null;
        }
        /* Eine Kommazahl wird abgewiesen, nicht gerundet: bis 0.9.25 wurde
         * aus soc_max 100.4 still 100 und aus takt 7.4 still 7. */
        if ((float) $roh != floor((float) $roh)) {
            $eb_fehler[] = sprintf(eb_t('FEHLER.KEINE_GANZE_ZAHL'), $bez, $roh);
            eb_bean($feld);
            return null;
        }
        $w = (int) $roh;
        if ($w < $von || $w > $bis) {
            $eb_fehler[] = sprintf(eb_t('FEHLER.AUSSERHALB'), $bez, $roh, $von, $bis);
            eb_bean($feld);
            return null;
        }
        return $w;
    };

    /* ---- Welches Formular hat gesendet? ----
     * Es gibt zwei mit demselben Knopfnamen: das grosse im Reiter
     * Einstellungen und das kleine im Reiter MQTT. Bis 0.9.3 liefen beide
     * durch denselben Zweig, der ALLE Felder aus $_POST las. Ein Druck auf
     * Speichern im Reiter MQTT loeschte damit Netzzaehler, Messquellen und
     * saemtliche Stellglieder - und die Seite meldete Erfolg. Gemessen an
     * einer gefuellten Anlage am 18.08.2026.
     *
     * Fehlt die Angabe oder ist sie unbekannt, wird ABGEWIESEN und nicht
     * geraten: ein falsch geratenes Formular loescht genau das, was der
     * Benutzer behalten wollte. */
    $eb_formular = isset($_POST['formular']) ? (string) $_POST['formular'] : '';
    if (!in_array($eb_formular, array('einstellungen', 'mqtt'), true)) {
        $eb_fehler[] = eb_t('FEHLER.FORMULAR');
    }

    if ($eb_formular === 'einstellungen') {
        /* ---- Messquellen ---- */
        $eb_qarten = eb_quellarten();
        foreach (eb_quellenfelder() as $eb_k => $eb_f) {
            $eb_bez = $eb_f['bez'];
            $q = eb_quelle_vorgabe();
            $q['art'] = $eb_wert($eb_k . '_art', 'aus');
            $q['adresse'] = $eb_wert($eb_k . '_adresse');
            $q['pfad'] = $eb_wert($eb_k . '_pfad');
            $q['invertieren'] = !empty($_POST[$eb_k . '_inv']) ? 1 : 0;
            $f = str_replace(',', '.', $eb_wert($eb_k . '_faktor', '1'));
            if ($f === '') {
                /* Leer ist eine Beanstandung (Entscheidungen 16 und 19). Bis
                 * 0.9.17 wurde aus einem geleerten Feld still der Faktor 1 -
                 * bei einem Zaehler in kW ein Messfehler um drei
                 * Groessenordnungen -, bis 0.9.28 blieb still der alte Wert
                 * stehen. Beide Male wurde der Rest gespeichert. */
                $eb_fehler[] = sprintf(eb_t('FEHLER.FELD_LEER'),
                    eb_t($eb_bez) . ' / ' . eb_t('QUELLE.L_FAKTOR'));
                eb_bean($eb_k . '_faktor');
                $q['faktor'] = isset($eb_cfg[$eb_k]['faktor'])
                    ? (float) $eb_cfg[$eb_k]['faktor'] : 1.0;
            } elseif (!is_numeric($f)) {
                $eb_fehler[] = sprintf(eb_t('FEHLER.KEINE_ZAHL'),
                    eb_t($eb_bez) . ' / ' . eb_t('QUELLE.L_FAKTOR'), $f);
                eb_bean($eb_k . '_faktor');
                $q['faktor'] = isset($eb_cfg[$eb_k]['faktor'])
                    ? (float) $eb_cfg[$eb_k]['faktor'] : 1.0;
            } else {
                $q['faktor'] = (float) $f;
            }
            if (!isset($eb_qarten[$q['art']])) {
                $eb_fehler[] = sprintf(eb_t('FEHLER.AUSWAHL'), eb_t($eb_bez), $q['art']);
                eb_bean($eb_k . '_art');     // X-2
                $q['art'] = 'aus';
            }
            if ($q['art'] !== 'aus' && $q['adresse'] === '') {
                $eb_fehler[] = sprintf(eb_t('FEHLER.QUELLE_OHNE_ADRESSE'), eb_t($eb_bez));
                eb_bean($eb_k . '_adresse');     // X-2
            }
            $eb_cfg[$eb_k] = $q;
        }

        /* ---- Stellglieder ---- */
        $eb_sarten = eb_stellarten();
        $eb_einh = eb_einheiten();
        $eb_neu_st = array();
        for ($eb_i = 0; $eb_i < EB_STELLER; $eb_i++) {
            $s = eb_steller_vorgabe();
            $s['name'] = $eb_reihe('s_name', $eb_i);
            $s['art'] = $eb_reihe('s_art', $eb_i);
            $s['adresse'] = $eb_reihe('s_adresse', $eb_i);
            $s['inhalt'] = $eb_reihe('s_inhalt', $eb_i);
            $s['einheit'] = $eb_reihe('s_einheit', $eb_i);
            $s['stilllegen'] = !empty($_POST['s_still'][$eb_i]) ? 1 : 0;
            $bez = eb_t('STELL.STELLER') . ' ' . ($eb_i + 1);
            if (!isset($eb_sarten[$s['art']])) {
                $eb_fehler[] = sprintf(eb_t('FEHLER.AUSWAHL'), $bez, $s['art']);
                eb_bean('s_art[' . $eb_i . ']');     // X-2
                $s['art'] = 'aus';
            }
            if (!isset($eb_einh[$s['einheit']])) {
                $eb_fehler[] = sprintf(eb_t('FEHLER.AUSWAHL'), $bez, $s['einheit']);
                eb_bean('s_einheit[' . $eb_i . ']');     // X-2
                $s['einheit'] = 'W';
            }
            foreach (array('spitze_w' => array('s_spitze', 0, 1000000),
                           'anteil' => array('s_anteil', 0, 100),
                           'auffrisch_s' => array('s_auffrisch', 0, 86400)) as $eb_f => $eb_d) {
                $w = $eb_zahl_pruef($eb_reihe($eb_d[0], $eb_i), $eb_d[1], $eb_d[2],
                                    $bez . ' / ' . eb_t('STELL.L_' . strtoupper($eb_f)),
                                    $eb_d[0] . '[' . $eb_i . ']');
                if ($w !== null) { $s[$eb_f] = $w; }
            }
            if ($s['name'] !== '' && $s['art'] !== 'aus') {
                if ($s['adresse'] === '') {
                    $eb_fehler[] = sprintf(eb_t('FEHLER.STELLER_OHNE_ADRESSE'), $eb_i + 1);
                    eb_bean('s_adresse[' . $eb_i . ']');     // X-2
                } elseif ($s['art'] === 'sunspec') {
                    /* Kein Platzhalter noetig: der SunSpec-Weg rechnet die
                     * Prozentzahl selbst aus Grenze und Nennleistung. */
                    if (eb_sunspec_zerlegen($s['adresse']) === null) {
                        $eb_fehler[] = sprintf(eb_t('FEHLER.SUNSPEC_FORM'), $eb_i + 1);
                        eb_bean('s_adresse[' . $eb_i . ']');     // X-2
                    }
                } elseif (strpos($s['adresse'] . $s['inhalt'], '{') === false) {
                    $eb_fehler[] = sprintf(eb_t('FEHLER.OHNE_PLATZHALTER'), $eb_i + 1);
                    eb_bean('s_adresse[' . $eb_i . ']');     // X-2
                    eb_bean('s_inhalt[' . $eb_i . ']');
                }
                if ($s['art'] === 'sunspec' && (int) $s['spitze_w'] <= 0) {
                    $eb_fehler[] = sprintf(eb_t('FEHLER.SUNSPEC_OHNE_SPITZE'), $eb_i + 1);
                    eb_bean('s_spitze[' . $eb_i . ']');     // X-2
                } elseif ($s['einheit'] === 'Prozent' && (int) $s['spitze_w'] <= 0) {
                    $eb_fehler[] = sprintf(eb_t('FEHLER.PROZENT_OHNE_SPITZE'), $eb_i + 1);
                    eb_bean('s_spitze[' . $eb_i . ']');     // X-2
                }
            }
            $eb_neu_st[$eb_i] = $s;
        }
        $eb_cfg['steller'] = $eb_neu_st;

    /* ---- Der Weg zum Speicher ---- */
    $sp = eb_steller_vorgabe();
    $sp['name'] = $eb_wert('sp_name');
    $sp['art'] = $eb_wert('sp_art', 'aus');
    $sp['adresse'] = $eb_wert('sp_adresse');
    $sp['inhalt'] = $eb_wert('sp_inhalt');
    $sp['einheit'] = $eb_wert('sp_einheit', 'W');
    $sp['stilllegen'] = !empty($_POST['sp_still']) ? 1 : 0;
    if (!isset($eb_sarten[$sp['art']])) {
        $eb_fehler[] = sprintf(eb_t('FEHLER.AUSWAHL'), eb_t('STELL.SPEICHER'), $sp['art']);
        eb_bean('sp_art');     // X-2
        $sp['art'] = 'aus';
    }
    if (!isset($eb_einh[$sp['einheit']])) {
        $eb_fehler[] = sprintf(eb_t('FEHLER.AUSWAHL'), eb_t('STELL.SPEICHER'), $sp['einheit']);
        eb_bean('sp_einheit');     // X-2
        $sp['einheit'] = 'W';
    }
    $w = $eb_zahl_pruef($eb_wert('sp_spitze'), 0, 1000000,
                        eb_t('STELL.SPEICHER') . ' / ' . eb_t('STELL.L_SPITZE_W'), 'sp_spitze');
    if ($w !== null) { $sp['spitze_w'] = $w; }
    if ($sp['art'] !== 'aus') {
        if ($sp['adresse'] === '') {
            $eb_fehler[] = eb_t('MANGEL.SPEICHER_OHNE_ADRESSE');
            eb_bean('sp_adresse');     // X-2
        } elseif ($sp['art'] === 'sunspec') {
            $eb_fehler[] = eb_t('MANGEL.SPEICHER_SUNSPEC');
            eb_bean('sp_art');     // X-2
        } elseif (strpos($sp['adresse'] . $sp['inhalt'], '{') === false) {
            $eb_fehler[] = eb_t('MANGEL.SPEICHER_OHNE_PLATZHALTER');
            eb_bean('sp_adresse');     // X-2
            eb_bean('sp_inhalt');
        }
        if ($sp['einheit'] === 'Prozent' && (int) $sp['spitze_w'] <= 0) {
            $eb_fehler[] = eb_t('MANGEL.SPEICHER_PROZENT_OHNE_SPITZE');
            eb_bean('sp_spitze');     // X-2
        }
    }
    $eb_cfg['sp_steller'] = $sp;

        /* ---- Regelgroessen ---- */
        foreach (array(
            'ziel_w' => array(0, 1000000), 'totband_w' => array(0, 10000),
            'rampe_ab_w' => array(10, 1000000), 'rampe_auf_w' => array(10, 1000000),
            'drossel_min_w' => array(0, 1000000), 'notfall_s' => array(5, 3600),
            'notfall_w' => array(0, 1000000), 'frei_w' => array(0, 1000000),
            'soc_max' => array(10, 100), 'lade_max_w' => array(0, 1000000),
            'wirkung_s' => array(5, 600), 'takt' => array(2, 300),
            'quelle_alter_s' => array(10, 86400),
            'ziel1_w' => array(0, 1000000), 'ziel2_w' => array(0, 1000000),
            'extern_wirkung_s' => array(5, 600),
        ) as $eb_f => $eb_gr) {
            $w = $eb_zahl_pruef($eb_wert($eb_f), $eb_gr[0], $eb_gr[1], eb_t('EINST.L_' . strtoupper($eb_f)), $eb_f);
            if ($w !== null) { $eb_cfg[$eb_f] = $w; }
        }
        $eb_cfg['speicher_zuerst'] = !empty($_POST['speicher_zuerst']) ? 1 : 0;
        $eb_cfg['bilanz_ein'] = !empty($_POST['bilanz_ein']) ? 1 : 0;
        $eb_cfg['verlauf_ein'] = !empty($_POST['verlauf_ein']) ? 1 : 0;
        /* Energie-1 (offener Rest): von=einspeisebremse an Plugin-Stellglieder. */
        $eb_cfg['steller_von_ein'] = !empty($_POST['steller_von_ein']) ? 1 : 0;
        /* Energie-1 C3: "Speicher extern gefuehrt" (ab Werk aus). Zusammen mit
         * einem eigenen, nicht stillgelegten Speicherweg waere die Bremse der
         * zweite Schreiber neben Loxone (Entwurf K4) - beanstandet, nichts
         * gespeichert (Entscheidung 16), beide Felder markiert (X-2). */
        $eb_cfg['speicher_extern'] = !empty($_POST['speicher_extern']) ? 1 : 0;
        if ($eb_cfg['speicher_extern'] && $eb_cfg['sp_steller']['art'] !== 'aus'
            && empty($eb_cfg['sp_steller']['stilllegen'])) {
            $eb_fehler[] = eb_t('FEHLER.EXTERN_MIT_SPEICHERWEG');
            eb_bean('speicher_extern');
            eb_bean('sp_art');
        }
    }

    if ($eb_formular === 'mqtt') {
        $eb_cfg['mqtt_ein'] = !empty($_POST['mqtt_ein']) ? 1 : 0;
        /* Energie-1 C4: haus/energie/netz_w und ts (ab Werk aus, nie retained). */
        $eb_cfg['haus_netz_ein'] = !empty($_POST['haus_netz_ein']) ? 1 : 0;
        /* Gruppe 3 / MQTT (0.9.37): die beiden Haken der Befehlsbruecke (ab Werk aus). */
        $eb_cfg['befehle_mqtt_ein'] = !empty($_POST['befehle_mqtt_ein']) ? 1 : 0;
        $eb_cfg['befehle_mqtt_steuern'] = !empty($_POST['befehle_mqtt_steuern']) ? 1 : 0;

        /* Weder leeren noch stillschweigend kleinschreiben. An einem
         * Themenpraefix haengen die virtuellen Eingaenge im Miniserver und
         * die zurueckbehaltenen Werte im Broker; wer es unbemerkt aendert,
         * laesst ein eingetragenes Abo ins Leere zeigen. */
        $eb_thema = trim($eb_wert('mqtt_topic'), '/');
        if ($eb_thema === '') {
            /* Leer ist eine Beanstandung (Entscheidungen 16 und 19); bis
             * 0.9.28 blieb still das alte Thema stehen, und der Haken
             * daneben wurde gespeichert. */
            $eb_fehler[] = sprintf(eb_t('FEHLER.FELD_LEER'), eb_t('MQTT.THEMA'));
            eb_bean('mqtt_topic');
        } elseif (!preg_match('#^[a-zA-Z0-9_\-/]+$#', $eb_thema)) {
            // Ein Thema mit + oder # ist ein Filtermuster und als Ziel unbrauchbar.
            $eb_fehler[] = sprintf(eb_t('FEHLER.THEMA'), $eb_thema);
            eb_bean('mqtt_topic');     // X-2
        } elseif ($eb_thema !== strtolower($eb_thema) && $eb_thema !== (string) $eb_cfg['mqtt_topic']) {
            /* Nur ein NEUES Thema mit Grossbuchstaben wird angehalten. Bis
             * 0.9.25 auch das schon gespeicherte - dann liess sich der Reiter
             * MQTT gar nicht mehr speichern, auch nicht zum Ausschalten. */
            /* Grossbuchstaben sind in einem MQTT-Thema zulaessig - aber
             * ein still kleingeschriebenes Thema ist ein anderes Thema.
             * Also melden und den Anwender entscheiden lassen. */
            $eb_fehler[] = sprintf(eb_t('FEHLER.THEMA_GROSS'), $eb_thema,
                                   strtolower($eb_thema));
            eb_bean('mqtt_topic');     // X-2
        } elseif (hb_bereich($eb_thema) !== '' && $eb_thema !== (string) $eb_cfg['mqtt_topic']) {   // nur NEUE Eingaben: ein schon gespeichertes Praefix sperrt das Speichern
            // des Reiters nicht (Regeln/07; Bauart Einspeisebremse 0.9.25)
            /* 0.9.51 (Entscheidung des Hausherrn 23.11.2026 "Nur gemeinsame Bereiche", Regeln/07): kein Praefix auf einem
             * gemeinsamen Bereich unter haus/ - nur hier und beim Zurueckspielen, nicht in der Pruefung beim Lesen der
             * Konfiguration: ein schon gespeichertes bleibt in Betrieb, der Reiter Test meldet es. */
            $eb_fehler[] = sprintf(eb_t('HAUSBEREICH.FEHLER'), $eb_thema, hb_bereich($eb_thema));
            eb_bean('mqtt_topic');     // X-2
        } else {
            $eb_cfg['mqtt_topic'] = $eb_thema;
        }
    }

    /* Bei eingeschalteter Regelung wird kein Stand gespeichert, der das
     * Einschalten sperren wuerde - sonst liefe sie mit einem Sperrmangel weiter,
     * den der Knopf nie zugelassen haette (Pruefer 28.09.2026, O7). */
    if (!$eb_fehler && !empty($eb_cfg['ein'])) {
        $eb_sperrt = eb_maengel_sperren(eb_maengel($eb_cfg));
        if ($eb_sperrt) {
            foreach ($eb_sperrt as $eb_k) { $eb_fehler[] = eb_t($eb_k); }
            $eb_fehler[] = eb_t('FEHLER.SPERRT_SPEICHERN');
        }
    }

    if (!$eb_fehler) {
        if (eb_config_speichern($eb_cfg)) {
            $eb_meldungen[] = eb_t('ALLG.GESPEICHERT');
            eb_log('Einstellungen gespeichert.');
            eb_abo_datei($eb_cfg['mqtt_topic'], true);
            /* Gruppe 3 / MQTT (0.9.37): die Befehlsbruecke sofort schalten - der Waechter im Minutentakt
             * startet nach einem Start hoechstens alle 600 s neu (Stammfassung). */
            if ($eb_formular === 'mqtt') {
                list($eb_bart, $eb_baus) = eb_bruecke_schalten();
                if ($eb_bart === 'ein') { $eb_meldungen[] = eb_t('BEFEHL.M_EIN'); }
                elseif ($eb_bart === 'aus') { $eb_meldungen[] = eb_t('BEFEHL.M_AUS'); }
                elseif ($eb_bart === 'start_fehl') { $eb_meldungen[] = sprintf(eb_t('BEFEHL.M_START_FEHL'), eb_e($eb_baus)); }
                elseif ($eb_bart === 'stop_fehl') { $eb_meldungen[] = sprintf(eb_t('BEFEHL.M_STOP_FEHL'), eb_e($eb_baus)); }
            }
        } else {
            $eb_fehler[] = eb_t('FEHLER.SPEICHERN');
        }
    } elseif (in_array($eb_formular, array('einstellungen', 'mqtt'), true)) {
        /* X-2: Beanstandet - nichts gespeichert (Entscheidung 16), die
         * eingetippten Werte reisen mit der Einmalmeldung zurueck. */
        $eb_eingaben_post = eb_eingaben_sammeln($eb_formular);
    }
}

/* ---------------- Neues Wortzeichen ---------------- */
if ($eb_post && isset($_POST['token_neu'])) {
    $eb_cfg = eb_config();
    $eb_cfg['aktionstoken'] = eb_token_erzeugen();
    eb_config_speichern($eb_cfg);
    $eb_meldungen[] = eb_t('LOX.TOKEN_NEU_OK');
    eb_log('Neues Wortzeichen erzeugt.');
    $eb_tab = 'tab-loxone';
}

/* ---------------- Protokoll leeren ---------------- */
if ($eb_post && isset($_POST['log_leeren'])) {
    @file_put_contents($eb_p['log'], '');
    eb_log('Protokoll geleert.');
    $eb_meldungen[] = eb_t('LOG.GELEERT');
    $eb_tab = 'tab-log';
}

/* ---------------- Test ---------------- */
if ($eb_post && isset($_POST['test'])) {
    $eb_testausgabe = eb_test_ausfuehren((string) $_POST['test']);
    $eb_tab = 'tab-test';
}

/* ================= Werte fuer die Anzeige ================= */
$eb_cfg = eb_config();
$eb_stand = eb_stand();
$eb_mangel = eb_maengel($eb_cfg);
$eb_mqtt = eb_mqtt_zustand();
$eb_pid = eb_dienst_pid();
$eb_logzeilen = eb_log_ende($eb_p['log'], 400);
$eb_zahlen = function ($v, $eh = ' W') {
    /* Fehlt ein Wert, steht dort ein Strich. Niemals eine 0 - eine erfundene
     * Null saehe hier aus wie "kein Bezug, keine Einspeisung". */
    return ($v === null || !is_numeric($v)) ? '&ndash;' : (int) round($v) . $eh;
};

$eb_rahmen = class_exists('LBWeb', false);

/* ---------------- Einstellungen sichern ----------------
 *
 * Ausgegeben wird die VOLLE Konfiguration - samt Aktionstoken. Ohne ihn
 * stuenden nach dem Zurueckspielen alle Felder richtig, und das Plugin
 * kaeme trotzdem nicht an die Anlage; die Datei waere wertlos. Damit
 * traegt sie ein Geheimnis, und der Hinweis am Knopf sagt das. */
if ($eb_post && isset($_POST['eb_sichern'])) {
    $eb_js = eb_sicherung_bauen(eb_config());     // 0.9.45: Kopf und Inhalt baut das Sicherungsmodul
    if ($eb_js !== '') {
        while (ob_get_level() > 0) { @ob_end_clean(); }
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="einspeisebremse_einstellungen_'
               . date('Ymd_His') . '.json"');
        echo $eb_js;
        exit;
    }
    $eb_fehler[] = eb_t('EINST.SICH_SCHREIBFEHLER');
}

/* ---------------- Einstellungen zurueckspielen ----------------
 *
 * 0.9.45: den Eingang prueft das gemeinsame Sicherungsmodul (sicherung_eingang(), Modul 1.1.0,
 * Entscheidung des Hausherrn 12.11.2026) - in jeder Linie gleich: zuerst der Haken zurueck_ok (ohne
 * ihn wird nichts gelesen und nichts geaendert), dann is_uploaded_file() (sonst liesse sich jede
 * Datei des Servers unterschieben) und die Groessengrenze des Moduls; erst danach wird die Datei
 * gelesen. */
if ($eb_post && isset($_POST['eb_zurueck'])) {
    list($eb_roh, $eb_ab) = sicherung_eingang(eb_sicherung_beschreibung(), $_POST, $_FILES, 'eb_sicherung');
    if ($eb_ab !== null) {
        $eb_sm = sicherung_meldungen(eb_sicherung_beschreibung(), $eb_ab);
        foreach ($eb_sm['fehler'] as $eb_x) { $eb_fehler[] = $eb_x; }
    } else {
        /* 0.9.45: das gemeinsame Sicherungsmodul (sicherung_zurueckspielen(), Beschreibung
         * eb_sicherung_beschreibung()) liest, prueft, verwirft Unbekanntes mit Namen, laesst leere
         * Werte den bisherigen stehen und aendert bei einer Beanstandung GAR NICHTS (alle
         * Beanstandungen, nicht nur die erste). Eine Sicherung, die die Regelung mit einem
         * Sperrmangel einschaltet, wird nicht zurueckgespielt ('vorbedingung'). Die Meldungen landen
         * in EIGENEN Sammlern, nicht in $eb_mangel (bis 0.9.17 war es derselbe, und der
         * Maengelkasten zeigte die Ablehnungsgruende als Einschalthindernisse). eb_config_speichern()
         * schreibt Konfiguration und Zweitschrift; das Modul misst danach, ob sie inhaltsgleich sind. */
        $eb_b = eb_sicherung_beschreibung();
        // 0.9.51: die Werte einer Sicherung sind ausdruecklich - kein "Dateiwert behalten" (Regeln/05)
        $eb_b['speichern'] = function ($neu) { return eb_config_speichern($neu, false); };
        $eb_b['zweitschrift'] = function () { $p = eb_paths(); return array($p['config'], $p['sicherung']); };
        $eb_b['nachziehen'] = 'eb_sicherung_nachziehen';
        $eb_b['log'] = 'eb_log';
        $eb_r = sicherung_zurueckspielen($eb_b, $eb_roh);
        $eb_sm = sicherung_meldungen($eb_b, $eb_r);
        foreach ($eb_sm['fehler'] as $eb_x) { $eb_fehler[] = $eb_x; }
        foreach ($eb_sm['hinweise'] as $eb_x) { $eb_meldungen[] = $eb_x; }
    }
}


/* ---------------- Nach dem POST: umleiten ----------------
 * Regeln/04 (Docker NG, 06.09.2026): jeder POST endet mit 303, das
 * Ergebnis reist als Einmalmeldung. Bis 0.9.25 wurde die Seite direkt
 * nach dem POST gerendert; ein Neuladen ("Formular erneut senden")
 * wuerfelte nach "Neues Wortzeichen" das Aktionstoken ein zweites Mal -
 * gemessen ueber php -S, 28.09.2026 - und jede in Loxone eingetragene
 * Adresse bekam danach 403.
 * Bis 0.9.28 gab es eine Ausnahme: ein ABGEWIESENES Speichern renderte
 * direkt, "damit die eingetippten Werte stehen bleiben". Sie blieben nicht
 * stehen - die Seite las die Konfiguration vor dem Rendern neu und zeigte
 * in jedem Feld den gespeicherten Wert (gemessen 01.10.2026). Seit X-2
 * reisen die Eingaben mit der Einmalmeldung, und auch dieser POST leitet um. */
/* 0.9.51: Lade-Beanstandungen - angezeigte Werte uebernehmen, nur mit Haken (Entscheidung des Hausherrn 24.11.2026,
 * "Haken im gelben Kasten"); ohne ihn bleibt die Datei byte-gleich. Geschrieben ohne "Dateiwert behalten". */
if ($eb_post && sicherung_lade_eingang($_POST) !== '') {
    $eb_lb = eb_lade_b(false);
    if (sicherung_lade_eingang($_POST) !== 'ja') {
        $eb_fehler[] = sicherung_t('K_LADE_HAKEN_FEHLT', $eb_lb);
    } else {
        $eb_ld = eb_lade_roh();
        $eb_lv = eb_lade_verwendet();
        $eb_un = array();
        if ($eb_ld !== null) {
            list($eb_lneu, $eb_un) = sicherung_lade_uebernehmen_stand($eb_ld, $eb_lv, sicherung_lade_beanstandungen($eb_lb, $eb_ld, $eb_lv));
            if ($eb_un && !eb_config_speichern($eb_lneu, false)) {
                $eb_fehler[] = sicherung_t('K_SCHREIBFEHLER', $eb_lb);
                $eb_un = array();
            }
        }
        if ($eb_un) {
            eb_log('Lade-Beanstandungen: angezeigte Werte uebernommen: ' . implode(', ', array_map('sicherung_name', $eb_un)));
            $eb_meldungen[] = sprintf(sicherung_t('K_LADE_UEBERNOMMEN', $eb_lb), implode(', ', $eb_un));
        }
    }
}
if ($eb_post) {
    eb_einmal_schreiben($eb_meldungen, $eb_fehler, $eb_testausgabe, $eb_eingaben_post);
    header('Location: index.php?form=' . rawurlencode(substr($eb_tab, 4)), true, 303);
    exit;
}

if ($eb_rahmen) {
    require_once __DIR__ . '/fassung.php';   // Fassung im Titel: gemeinsames Stueck fassung.php (21.11.2026)
    LBWeb::lbheader(plugin_kopftitel(eb_t('ALLG.TITEL'), __DIR__), 'https://wiki.loxberry.de/', 'help.html');
}

?>
<style>
/* Hausstandard: eigener Behaelter, kein Schattenwurf, Reiter im Fluss */
.sm-wrap { max-width: 980px; margin: 0 auto; font-family: -apple-system, 'Segoe UI', Roboto, sans-serif; color: #333; }
.sm-wrap, .sm-wrap *, .sm-tabs, .sm-tabs * { text-shadow: none !important; }
.sm-wrap h2 { color: #6dac20; margin: 24px 0 10px; font-size: 1.15em; border-bottom: 2px solid #e0e0e0; padding-bottom: 6px; }
.sm-wrap h3 { color: #4f7d17; font-size: 1.0em; font-weight: 700; margin: 16px 0 2px; }
.sm-tabs { display: flex; gap: 4px; margin: 14px 0 0; border-bottom: 2px solid #6dac20; flex-wrap: wrap; }
.sm-tab { background: #eee; border: 1px solid #ccc; border-bottom: 0; border-radius: 8px 8px 0 0;
          padding: 9px 18px; font-size: 0.95em; color: #444 !important; text-decoration: none; display: inline-block; }
.sm-tab.sm-active { background: #6dac20; color: #fff !important; border-color: #6dac20; font-weight: 600; }
.sm-feld { margin: 14px 0; }
.sm-feld > label { display: block; font-weight: 600; font-size: 0.9em; color: #555; margin: 0 0 4px; }
/* Bedienelemente werden von jQuery Mobile umgebaut und bekommen einen eigenen
   Behaelter. Begrenzt man das Feld selbst, bleibt der Behaelter breit - man
   sieht ein schmales Feld in einem breiten weissen Kasten. Und beim
   Auswahlfeld liegt das unsichtbare <select> ueber dem Knopf und faengt die
   Klicks ab; wer es gestaltet, schiebt es weg. Deshalb wird ausschliesslich
   der Behaelter begrenzt. */
.sm-feld .ui-input-text, .sm-feld .ui-select, .sm-feld .ui-textinput { max-width: 520px; }
.sm-feld .ui-input-text input, .sm-feld .ui-input-text textarea { font-size: 0.95em; }
.sm-hilfe { font-size: 0.85em; color: #555; margin: 4px 0 0; max-width: 640px; }
.sm-step { border: 1px solid #ddd; border-left: 4px solid #6dac20; background: #fafafa;
    border-radius: 6px; padding: 12px 14px; margin: 12px 0; font-size: 0.92em; line-height: 1.5; }
.sm-tbl { border-collapse: collapse; width: 100%; margin: 8px 0; font-size: 0.9em; }
/* Rollbehaelter fuer breite Tabellen. Ohne ihn liegt bei sechs Spalten
   mit Eingabefeldern die letzte Spalte ausserhalb von .sm-wrap und ist
   unerreichbar - bei den Quellen der Haken "invertieren", bei den
   Stellgliedern der Haken "stilllegen". Aus VORLAGE_hausstandard.css.html. */
.sm-breit { overflow-x: auto; -webkit-overflow-scrolling: touch; margin: 10px 0; }
.sm-breit .sm-tbl { margin: 0; min-width: 760px; }
.sm-tbl th, .sm-tbl td { border: 1px solid #ccc; padding: 5px 7px; text-align: left; vertical-align: top; }
.sm-tbl th { background: #eef3e6; font-weight: 600; }
.sm-mono { font-family: Consolas, "Courier New", monospace; background: #f0f0f0;
    padding: 1px 4px; border-radius: 3px; font-size: 0.94em; word-break: break-all; }
.sm-pre { background: #f4f4f4; border: 1px solid #ccc; padding: 10px; font-size: 0.85em;
    overflow: auto; margin: 8px 0; }
.sm-knopfreihe { display: flex; flex-wrap: wrap; gap: 10px; margin: 10px 0 4px; align-items: stretch; }
.sm-knopfreihe form { margin: 0; display: flex; flex-wrap: wrap; gap: 10px; max-width: 100%; }
.sm-knopfreihe form > label, .sm-knopfreihe form > input { align-self: center; }
@media (max-width: 640px) {
    .sm-wrap .sm-knopfreihe .sm-btn, .sm-wrap a.sm-btn, .sm-wrap button.sm-btn { min-width: 0; max-width: 100%; box-sizing: border-box; white-space: normal; flex-shrink: 1; }
    .sm-wrap select[data-role], .sm-wrap textarea[data-role], .sm-wrap input[data-role] { max-width: 100%; box-sizing: border-box; }
    .sm-wrap label { white-space: normal; }
    .sm-wrap code, .sm-wrap .sm-mono { overflow-wrap: anywhere; }
}
/* LoxBerry bringt jQuery Mobile mit. Das formatiert JEDES <button> mit eigenem
   Hintergrund UND eigenen Hover-Regeln. Ohne !important steht weisse Schrift
   auf hellgrauem Grund - und beim Ueberfahren weiss auf weiss. Die
   Hover-Farben unten sind kein Feinschliff, sondern Pflicht: fehlen sie, kommt
   der Hover-Zustand vom Rahmen und ist unlesbar. */
.sm-wrap .sm-knopfreihe .sm-btn, .sm-wrap a.sm-btn, .sm-wrap button.sm-btn {
    flex: 0 0 auto; min-width: 250px; text-align: center; display: inline-flex;
    align-items: center; justify-content: center; line-height: 1.25;
    padding: 10px 14px !important; border-radius: 6px !important;
    color: #fff !important; text-decoration: none !important; font-size: 0.92em;
    border: 0 !important; cursor: pointer; font-weight: 600 !important;
    text-shadow: none !important; box-shadow: none !important;
    opacity: 1 !important; margin: 0 !important; width: auto !important; }
/* Statuskacheln — bewusst ein anderer Name als sm-knopfreihe.
   Beide zu verwechseln hat am 26.07.2026 die Statusanzeige zerlegt. */
.sm-kacheln { display: flex; flex-wrap: wrap; gap: 10px; margin: 10px 0; }
.sm-kachel { border: 1px solid #ddd; border-radius: 10px; padding: 10px 14px; min-width: 130px; }
.sm-kachel b { display: block; font-size: 1.35em; color: #33691e; }

.sm-legende { display: flex; flex-wrap: wrap; gap: 14px; margin: 10px 0 2px; font-size: 0.86em; color: #555; }
.sm-legende span { display: inline-flex; align-items: center; gap: 6px; }
.sm-punkt { width: 13px; height: 13px; border-radius: 3px; display: inline-block; }
.sm-wrap .sm-btn.sm-b-lesen   { background: #6dac20 !important; }
.sm-wrap .sm-btn.sm-b-technik { background: #546e7a !important; }
.sm-wrap .sm-btn.sm-b-aktion  { background: #e0620d !important; }
/* Eigene Hover- und Fokusfarben je Gruppe - sonst uebernimmt der Rahmen. */
.sm-wrap .sm-btn.sm-b-lesen:hover,   .sm-wrap .sm-btn.sm-b-lesen:focus   { background: #5c9219 !important; color: #fff !important; }
.sm-wrap .sm-btn.sm-b-technik:hover, .sm-wrap .sm-btn.sm-b-technik:focus { background: #435962 !important; color: #fff !important; }
.sm-wrap .sm-btn.sm-b-aktion:hover,  .sm-wrap .sm-btn.sm-b-aktion:focus  { background: #b84f0a !important; color: #fff !important; }
.sm-punkt.sm-b-lesen   { background: #6dac20; }
.sm-punkt.sm-b-technik { background: #546e7a; }
.sm-punkt.sm-b-aktion  { background: #e0620d; }
/* Reiterinhalte: nur der aktive ist sichtbar.
   Ohne diese zwei Zeilen stehen alle fuenf Reiter untereinander.
   MIT ihnen und OHNE serverseitiges sm-active ist die Seite dagegen
   vollstaendig leer, sobald das Skript nicht laeuft - genau das war bis
   07.08.2026 der Fall. Die Klasse gehoert deshalb schon ins ausgelieferte
   HTML, siehe die Reiterleiste weiter unten. */
.sm-seite { display: none; padding-top: 4px; }
.sm-seite.sm-active { display: block; }
.sm-hinweis { border: 1px solid #cfe3b0; background: #f2f8ea; border-radius: 6px;
    padding: 10px 12px; margin: 12px 0; font-size: 0.9em; }
.sm-warnung { border: 1px solid #f0c9a0; background: #fdf4ec; border-radius: 6px;
    padding: 10px 12px; margin: 12px 0; font-size: 0.9em; }
.sm-an  { color: #1a7f1a; font-weight: 700; }
.sm-aus { color: #b00000; font-weight: 700; }

/* Nachgetragene Definitionen (CSS-Luecken-Durchgang 13.08.2026):
   benutzt, aber nie definiert - wortgleich aus der Hausstandard-Vorlage
   bzw. der Referenzimplementierung uebernommen. */
/* Rahmen, Breite und Schrift der Auswahlfelder. Den Pfeil zeichnet die
   Regel weiter unten; das fruehere appearance: menulist stand hier und
   wurde von ihr ueberschrieben, galt also nie. */
.sm-wrap select {
  border: 1px solid #bbb; border-radius: 4px; padding: 4px 6px; background: #fff;
  font-size: 0.95em; min-width: 12em; }
.sm-log { background: #1e1e1e; color: #ddd; font-family: monospace; font-size: 0.82em;
  padding: 10px; border-radius: 6px; max-height: 460px; overflow: auto; white-space: pre-wrap; }
/* Ein Auswahlfeld muss man als Auswahlfeld erkennen. Nachgezogen am
   05.09.2026 nach Regeln/04; Wortlaut aus VORLAGE_hausstandard.css.html.

   Am Geraet gemessen (LoxBerry 4.0.0.15, components.css): die Rahmen-CSS
   zeichnet seit der neuen Oberflaeche selbst einen Pfeil - Regel
   ".lb-content select". Darauf kann sich eine Plugin-Oberflaeche nicht
   verlassen: die Regel gibt es erst seit dieser Fassung, und die eigene
   Feldregel loescht sie, sobald sie die Kurzform "background:" benutzt.
   Dann steht ein Auswahlfeld da, das aussieht wie ein Textfeld.

   Die Raute im SVG wird als %23 geschrieben: eine rohe Raute beendet in
   einer CSS-Adresse den Wert. */
.sm-wrap select {
    appearance: none; -webkit-appearance: none; -moz-appearance: none;
    background-image: url("data:image/svg+xml;charset=UTF-8,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='9' viewBox='0 0 14 9'%3E%3Cpath d='M1 1l6 6 6-6' fill='none' stroke='%234f7d17' stroke-width='2'/%3E%3C/svg%3E");
    background-repeat: no-repeat; background-position: right 10px center;
    padding-right: 32px; cursor: pointer; }
.sm-tbl select { padding-right: 28px; background-position: right 7px center; }
/* X-2 (B-Nachzug): ein beanstandetes Feld nach der Umleitung - eigene Zutat,
   nicht Teil der Hausvorlage. */
.sm-wrap .sm-beanstandet { border: 2px solid #c62828 !important; background: #fff5f5 !important; }
.sm-wrap input[type=checkbox].sm-beanstandet { outline: 2px solid #c62828; outline-offset: 2px; }
/* Ergaenzung (Welle Bild, Entscheidung 45): Bild der Bausteine aus dem gemeinsamen Musterprojekt. */
.sm-bild { margin: 12px 0; }
.sm-bild img { max-width: 100%; height: auto; border: 1px solid #ccc; border-radius: 4px; background: #fff; }
.sm-bild figcaption { font-size: .9em; color: #555; margin-top: 4px; }
/* Welle Bild 10 VOLL: Schritte und Hinweise je Baustein-Liste (wie Welle 9 VOLL). */
.sm-schritte { margin: 6px 0 0 18px; padding: 0; }
.sm-schritte li { margin: 3px 0; }
/* Gruppe 3 / MQTT (0.9.37): Kopierknopf der Namenstabelle, zugeklappte Abschnitte. */
.sm-wrap button.sm-kopie { font-size: 0.8em; padding: 1px 6px; margin-left: 4px; border: 1px solid #ccc; border-radius: 4px; background: #f5f5f5; color: #333; cursor: pointer; }
.sm-wrap details > summary { cursor: pointer; font-weight: 600; color: #4f7d17; margin: 8px 0 6px; }

</style>

<div class="sm-wrap">

<?php if (eb_sprache_fehlt()) { ?>
<!-- Bewusst fest im Quelltext: wenn diese Meldung noetig ist, kann eb_t()
     nichts uebersetzen. -->
<div class="sm-warnung"><b>Die Sprachdateien wurden nicht gefunden.</b>
  Unten stehen deshalb nur die Schl&uuml;ssel statt der Texte. Erwartet werden sie unter
  <span class="sm-mono">&lt;LoxBerry&gt;/templates/plugins/<?= eb_e($eb_p['plugin']) ?>/lang/</span>.
  Meist hilft ein erneutes Installieren des Plugins.</div>
<?php } ?>

<?php if ($eb_meldungen) { ?>
<div class="sm-hinweis"><?= implode('<br>', array_map('eb_meldung_e', $eb_meldungen)) ?></div>
<?php } ?>
<?php if ($eb_fehler) { ?>
<div class="sm-warnung"><b><?= eb_e(eb_t('ALLG.BEANSTANDUNG')) ?></b><br><?= implode('<br>', array_map('eb_meldung_e', $eb_fehler)) ?><?php
    if (eb_eingaben() !== null) { ?><br><i><?= eb_e(eb_t('ALLG.EINGABEN_ZURUECK')) ?></i><?php } ?></div>
<?php } ?>

<?php /* 0.9.51: Lade-Beanstandungen (Regeln/05) - gelber Kasten; einmal je Aenderung ins Protokoll. */
$eb_lade = eb_lade_beanstandungen();
eb_lade_melden($eb_lade); ?>
<?= sicherung_lade_kasten(eb_lade_b(true), isset($eb_lade) ? $eb_lade : eb_lade_beanstandungen(),
        eb_fmt() . '<input data-role="none" type="hidden" name="activetab" value="' . eb_e($eb_tab) . '">') ?>
<div class="sm-kacheln">
  <div class="sm-kachel"><?= eb_e(eb_t('ALLG.REGELUNG')) ?>
    <b class="<?= !empty($eb_cfg['ein']) ? 'sm-an' : 'sm-aus' ?>"><?= !empty($eb_cfg['ein']) ? eb_e(eb_t('ALLG.EIN')) : eb_e(eb_t('ALLG.AUS')) ?></b>
    <span class="sm-hilfe"><?= $eb_pid
        ? eb_e(eb_t('ALLG.DIENST_LAEUFT') . ' (PID ' . $eb_pid . ')')
        : eb_e(eb_t('ALLG.DIENST_STEHT')) ?></span>
  </div>
  <div class="sm-kachel"><?= eb_e(eb_t('ALLG.NETZ')) ?>
    <b><?= $eb_zahlen(isset($eb_stand['netz']) ? $eb_stand['netz'] : null) ?></b>
    <span class="sm-hilfe"><?= eb_e(eb_t('ALLG.NETZ_HILFE')) ?></span>
  </div>
  <div class="sm-kachel"><?= eb_e(eb_t('ALLG.GRENZE')) ?>
    <b><?= $eb_zahlen(isset($eb_stand['drossel_w']) ? $eb_stand['drossel_w'] : null) ?></b>
    <span class="sm-hilfe"><?= eb_e(eb_t('ALLG.GRENZE_HILFE')) ?></span>
  </div>
  <div class="sm-kachel"><?= eb_e(eb_t('ALLG.LADESOLL')) ?>
    <b><?= $eb_zahlen(isset($eb_stand['lade_soll_w']) ? $eb_stand['lade_soll_w'] : null) ?></b>
    <span class="sm-hilfe"><?= eb_e(eb_t('ALLG.LADESOLL_HILFE')) ?></span>
  </div>
  <div class="sm-kachel"><?= eb_e(eb_t('ALLG.LETZTE_MESSUNG')) ?>
    <b class="<?= (eb_alter() >= 0 && eb_alter() <= (int) $eb_cfg['notfall_s']) ? 'sm-an' : 'sm-aus' ?>"><?= eb_alter() < 0 ? '&ndash;' : (int) eb_alter() ?></b>
    <span class="sm-hilfe"><?= eb_alter() < 0 ? eb_e(eb_t('ALLG.NIE')) : eb_e(eb_t('ALLG.SEKUNDEN')) ?></span>
  </div>
</div>

<?php if (!empty($eb_stand['notfall'])) { ?>
<div class="sm-warnung"><b><?= eb_e(eb_t('ALLG.NOTFALL_KOPF')) ?></b><br><?= eb_t('ALLG.NOTFALL_TEXT') ?></div>
<?php } elseif (isset($eb_stand['wirkung']) && (int) $eb_stand['wirkung'] === -1) { ?>
<div class="sm-warnung"><b><?= eb_e(eb_t('ALLG.KEINE_WIRKUNG_KOPF')) ?></b><br><?= eb_t('ALLG.KEINE_WIRKUNG_TEXT') ?></div>
<?php } ?>

<!-- Reiterleiste: echte Links, JavaScript faengt den Klick ab. So bleibt jeder
     Reiter verlinkbar und die Seite ohne Skript bedienbar. Welcher Reiter
     offen ist, entscheidet der SERVER. -->
<div class="sm-tabs">
	<a class="sm-tab<?= $eb_tab === 'tab-settings' ? ' sm-active' : '' ?>" data-ziel="tab-settings"
	   href="index.php?form=settings"><?= eb_e(eb_t('REITER.EINSTELLUNGEN')) ?></a>
	<a class="sm-tab<?= $eb_tab === 'tab-schaubild' ? ' sm-active' : '' ?>" data-ziel="tab-schaubild"
	   href="index.php?form=schaubild"><?= eb_e(eb_t('SCHAUBILD.REITER')) ?></a>
	<a class="sm-tab<?= $eb_tab === 'tab-mqtt' ? ' sm-active' : '' ?>" data-ziel="tab-mqtt"
	   href="index.php?form=mqtt">MQTT</a>
	<a class="sm-tab<?= $eb_tab === 'tab-loxone' ? ' sm-active' : '' ?>" data-ziel="tab-loxone"
	   href="index.php?form=loxone"><?= eb_e(eb_t('REITER.LOXONE')) ?></a>
	<a class="sm-tab<?= $eb_tab === 'tab-test' ? ' sm-active' : '' ?>" data-ziel="tab-test"
	   href="index.php?form=test"><?= eb_e(eb_t('REITER.TEST')) ?></a>
	<a class="sm-tab<?= $eb_tab === 'tab-log' ? ' sm-active' : '' ?>" data-ziel="tab-log"
	   href="index.php?form=log"><?= eb_e(eb_t('REITER.LOG')) ?></a>
</div>

<!-- ================= Reiter: Einstellungen ================= -->
<div class="sm-seite<?= $eb_tab === 'tab-settings' ? ' sm-active' : '' ?>" id="tab-settings">
<div class="sm-hinweis"><?= eb_t('EINST.WAS_IST_DAS') ?></div>

<!-- EINE gesammelte Legende fuer den ganzen Reiter, gleich unter der
     Zusammenfassung (Kopf, Entscheidung Nr. 43). Nicht je
     Knopfreihe eine eigene: dieselbe Zeile mehrfach untereinander stiftet
     mehr Unruhe als Nutzen. -->
<div class="sm-legende">
<span><i class="sm-punkt sm-b-lesen"></i> <?= eb_t('LEGENDE.LESEN_START') ?></span>
<span><i class="sm-punkt sm-b-aktion"></i> <?= eb_t('LEGENDE.AKTION_EINSTELLUNGEN') ?></span>
</div>

<h2><?= eb_e(eb_t('DIENST.H')) ?></h2>
<div class="sm-step"><?= eb_t('DIENST.ERKLAERUNG') ?></div>
<div class="sm-knopfreihe">
  <form action="index.php" method="post">
    <?php echo eb_fmt(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="dienst"
            value="start"><?= eb_e(eb_t('DIENST.K_START')) ?></button>
  </form>
  <form action="index.php" method="post">
    <?php echo eb_fmt(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="dienst"
            value="restart"><?= eb_e(eb_t('DIENST.K_NEUSTART')) ?></button>
  </form>
  <form action="index.php" method="post">
    <?php echo eb_fmt(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="dienst"
            value="stop"><?= eb_e(eb_t('DIENST.K_STOP')) ?></button>
  </form>
</div>

<h2><?= eb_e(eb_t('EINST.H_SCHALTER')) ?></h2>
<div class="sm-step"><?= eb_t('EINST.SCHALTER_ERKLAERUNG') ?></div>
<?php if ($eb_mangel) { ?>
<div class="sm-warnung"><b><?= eb_e(eb_t('EINST.MAENGEL_KOPF')) ?></b><ul>
<?php $eb_sperrt_anz = eb_maengel_sperren($eb_mangel);
foreach ($eb_mangel as $eb_m) { ?><li><b><?= eb_e(eb_t(in_array($eb_m, $eb_sperrt_anz, true) ? 'EINST.MANGEL_SPERRT' : 'EINST.MANGEL_HINWEIS')) ?>:</b> <?= eb_t($eb_m) ?></li><?php } ?>
</ul></div>
<?php } ?>
<div class="sm-knopfreihe">
  <form action="index.php" method="post">
    <?php echo eb_fmt(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="schalten"
            value="<?= !empty($eb_cfg['ein']) ? '0' : '1' ?>"><?= !empty($eb_cfg['ein']) ? eb_e(eb_t('EINST.K_AUS')) : eb_e(eb_t('EINST.K_EIN')) ?></button>
  </form>
</div>

<h3><?= eb_e(eb_t('VORLAGE.H')) ?></h3>
<div class="sm-step"><?= eb_t('VORLAGE.ERKLAERUNG') ?></div>
<form action="index.php" method="post">
  <?php echo eb_fmt(); ?>
<input data-role="none" type="hidden" name="activetab" value="tab-settings">
<div class="sm-breit">
<table class="sm-tbl"><tr>
  <td><label for="eb_vq"><?= eb_e(eb_t('VORLAGE.H')) ?><br>
    <select data-role="none" id="eb_vq" name="vorlage_quellen"<?= eb_m('vorlage_quellen') ?>>
<?php foreach (eb_quellvorlagen() as $eb_vk => $eb_vv) { ?>
      <option value="<?= eb_e($eb_vk) ?>"<?= eb_w('vorlage_quellen', '') === (string) $eb_vk ? ' selected' : '' ?>
              data-feld="<?= eb_e(eb_t($eb_vv['feld'])) ?>"
              data-vorgabe="<?= eb_e((string) $eb_vv['vorgabe']) ?>"><?= eb_e(eb_t($eb_vv['bez'])) ?></option>
<?php } ?>
    </select></label></td>
  <td><label for="eb_vqz"><?= eb_e(eb_t('VORLAGE.ZIEL')) ?><br>
    <select data-role="none" id="eb_vqz" name="vq_ziel"<?= eb_m('vq_ziel') ?>>
      <option value="vorlage"><?= eb_e(eb_t('VORLAGE.Z_VORLAGE')) ?></option>
      <option value="ersatz"<?= eb_w('vq_ziel', '') === 'ersatz' ? ' selected' : '' ?>><?= eb_e(eb_t('VORLAGE.Z_ERSATZ')) ?></option>
    </select></label></td>
  <td><label for="eb_vqw"><span id="eb_vqw_bez"><?php
    /* Die Beschriftung kommt aus der GEWAEHLTEN Vorlage, nicht aus einer
     * fest verdrahteten Zeile. Bis 0.9.17 stand hier immer
     * "IP-Adresse ... / Themen-Praefix ...", auch bei der Vorlage fuer den
     * zweiten Wechselrichter, die "Host:Port/Geraeteadresse" verlangt -
     * wer der Beschriftung folgte, baute eine Adresse, die das Muster
     * nicht traf, und bekam MANGEL.MODBUS_FORM.
     *
     * Ohne JavaScript steht die erste Vorlage da, und die Liste darunter
     * nennt zu JEDER Vorlage ihr Feld und ein Beispiel - die Seite bleibt
     * also vollstaendig bedienbar. */
    $eb_vq_erste = current(eb_quellvorlagen());
    /* X-2: nach einer Beanstandung die Beschriftung der gewaehlten Vorlage. */
    $eb_vq_alle = eb_quellvorlagen();
    if (isset($eb_vq_alle[eb_w('vorlage_quellen', '')])) { $eb_vq_erste = $eb_vq_alle[eb_w('vorlage_quellen', '')]; }
    echo eb_e(eb_t($eb_vq_erste['feld']));
  ?></span><br>
    <input data-role="none" type="text" size="28" id="eb_vqw" name="vq_wert"<?= eb_m('vq_wert') ?>
           placeholder="<?= eb_e((string) $eb_vq_erste['vorgabe']) ?>"
           value="<?= eb_e(eb_w('vq_wert', '')) ?>"></label></td>
</tr></table>
</div>
<!-- Der Knopf in eine eigene Reihe: als vierte Spalte fiel er auf
     schmaleren Bildschirmen hinten heraus und war abgeschnitten. -->
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit"><?= eb_e(eb_t('VORLAGE.K_ANWENDEN')) ?></button>
</div>
</form>
<script>
/* Zugabe, keine Voraussetzung: ohne dieses Skript steht die Beschriftung
   der ersten Vorlage da, und die Liste darunter nennt zu jeder Vorlage
   ihr Feld samt Beispiel. */
(function () {
  var w = document.getElementById('eb_vq'),
      b = document.getElementById('eb_vqw_bez'),
      f = document.getElementById('eb_vqw');
  if (!w || !b || !f) { return; }
  w.addEventListener('change', function () {
    var o = w.options[w.selectedIndex];
    if (!o) { return; }
    b.textContent = o.getAttribute('data-feld') || b.textContent;
    f.setAttribute('placeholder', o.getAttribute('data-vorgabe') || '');
  });
})();
</script>
<ul class="sm-hilfe">
<?php foreach (eb_quellvorlagen() as $eb_vk => $eb_vv) { ?>
  <li><b><?= eb_e(eb_t($eb_vv['bez'])) ?>:</b> <?= eb_t($eb_vv['hinweis']) ?>
      <br><span class="sm-mono"><?= eb_e(eb_t($eb_vv['feld'])) ?>:</span>
      <span class="sm-mono"><?= eb_e((string) $eb_vv['vorgabe']) ?></span></li>
<?php } ?>
</ul>

<form action="index.php" method="post">
  <?php echo eb_fmt(); ?>
<input data-role="none" type="hidden" name="activetab" value="<?= eb_e($eb_tab) ?>">
<input data-role="none" type="hidden" name="formular" value="einstellungen">

<h2><?= eb_e(eb_t('EINST.H_QUELLEN')) ?></h2>
<div class="sm-step"><?= eb_t('EINST.QUELLEN_ERKLAERUNG') ?></div>
<div class="sm-breit">
<table class="sm-tbl">
<tr><th><?= eb_e(eb_t('QUELLE.SP_GROESSE')) ?></th><th><?= eb_e(eb_t('QUELLE.L_ART')) ?></th>
    <th><?= eb_e(eb_t('QUELLE.L_ADRESSE')) ?></th><th><?= eb_e(eb_t('QUELLE.L_PFAD')) ?></th>
    <th><?= eb_e(eb_t('QUELLE.L_FAKTOR')) ?></th><th><?= eb_e(eb_t('QUELLE.L_INV')) ?></th></tr>
<?php foreach (eb_quellenfelder() as $eb_k => $eb_f) {
    $eb_bez = $eb_f['bez'];
    $q = $eb_cfg[$eb_k];
    /* X-2: nach einer Beanstandung die eingetippten Werte. */
    foreach (array('art', 'adresse', 'pfad', 'faktor') as $eb_uf) {
        $q[$eb_uf] = eb_w($eb_k . '_' . $eb_uf, $q[$eb_uf]);
    }
    $q['invertieren'] = eb_h($eb_k . '_inv', $q['invertieren']) ? 1 : 0; ?>
<tr>
  <td><b><?= eb_e(eb_t($eb_bez)) ?></b></td>
  <td><select data-role="none" name="<?= eb_e($eb_k) ?>_art"<?= eb_m($eb_k . '_art') ?>>
<?php foreach (eb_quellarten() as $eb_a => $eb_as) { ?>
      <option value="<?= eb_e($eb_a) ?>"<?= $q['art'] === $eb_a ? ' selected' : '' ?>><?= eb_e(eb_t($eb_as)) ?></option>
<?php } ?>
  </select></td>
  <td><input data-role="none" type="text" size="30" name="<?= eb_e($eb_k) ?>_adresse"<?= eb_m($eb_k . '_adresse') ?> value="<?= eb_e($q['adresse']) ?>"></td>
  <td><input data-role="none" type="text" size="14" name="<?= eb_e($eb_k) ?>_pfad"<?= eb_m($eb_k . '_pfad') ?> value="<?= eb_e($q['pfad']) ?>"></td>
  <td><input data-role="none" type="text" size="6" name="<?= eb_e($eb_k) ?>_faktor"<?= eb_m($eb_k . '_faktor') ?> value="<?= eb_e($q['faktor']) ?>"></td>
  <td><input data-role="none" type="checkbox" name="<?= eb_e($eb_k) ?>_inv"<?= eb_m($eb_k . '_inv') ?> value="1"<?= $q['invertieren'] ? ' checked' : '' ?>></td>
</tr>
<?php } ?>
</table>
</div>
<p class="sm-hilfe"><?= eb_t('QUELLE.HILFE') ?></p>

<h2><?= eb_e(eb_t('EINST.H_STELLER')) ?></h2>
<div class="sm-step"><?= eb_t('EINST.STELLER_ERKLAERUNG') ?></div>
<?php for ($eb_i = 0; $eb_i < EB_STELLER; $eb_i++) { $s = $eb_cfg['steller'][$eb_i];
    $eb_s_name = $s['name'];     // die Ueberschrift nennt den GESPEICHERTEN Namen
    /* X-2: nach einer Beanstandung die eingetippten Werte. */
    foreach (array('name' => 's_name', 'art' => 's_art', 'einheit' => 's_einheit',
                   'adresse' => 's_adresse', 'inhalt' => 's_inhalt', 'spitze_w' => 's_spitze',
                   'anteil' => 's_anteil', 'auffrisch_s' => 's_auffrisch') as $eb_uf => $eb_fn) {
        $s[$eb_uf] = eb_w($eb_fn, $s[$eb_uf], $eb_i);
    }
    $s['stilllegen'] = eb_h('s_still', $s['stilllegen'], $eb_i) ? 1 : 0; ?>
<h3><?= eb_e(eb_t('STELL.STELLER')) ?> <?= $eb_i + 1 ?><?= $eb_s_name !== '' ? ': ' . eb_e($eb_s_name) : '' ?></h3>
<div class="sm-breit">
<table class="sm-tbl">
<tr>
  <td><label><?= eb_e(eb_t('STELL.L_NAME')) ?><br>
    <input data-role="none" type="text" size="16" name="s_name[<?= $eb_i ?>]"<?= eb_m('s_name', $eb_i) ?> value="<?= eb_e($s['name']) ?>"></label></td>
  <td><label><?= eb_e(eb_t('STELL.L_ART')) ?><br>
    <select data-role="none" name="s_art[<?= $eb_i ?>]"<?= eb_m('s_art', $eb_i) ?>>
<?php foreach (eb_stellarten() as $eb_a => $eb_as) { ?>
      <option value="<?= eb_e($eb_a) ?>"<?= $s['art'] === $eb_a ? ' selected' : '' ?>><?= eb_e(eb_t($eb_as)) ?></option>
<?php } ?>
    </select></label></td>
  <td><label><?= eb_e(eb_t('STELL.L_EINHEIT')) ?><br>
    <select data-role="none" name="s_einheit[<?= $eb_i ?>]"<?= eb_m('s_einheit', $eb_i) ?>>
<?php foreach (eb_einheiten() as $eb_a => $eb_as) { ?>
      <option value="<?= eb_e($eb_a) ?>"<?= $s['einheit'] === $eb_a ? ' selected' : '' ?>><?= eb_e(eb_t($eb_as)) ?></option>
<?php } ?>
    </select></label></td>
  <td><label><?= eb_e(eb_t('STELL.L_SPITZE_W')) ?><br>
    <input data-role="none" type="text" size="8" name="s_spitze[<?= $eb_i ?>]"<?= eb_m('s_spitze', $eb_i) ?> value="<?= eb_e($s['spitze_w']) ?>"></label></td>
  <td><label><?= eb_e(eb_t('STELL.L_ANTEIL')) ?><br>
    <input data-role="none" type="text" size="5" name="s_anteil[<?= $eb_i ?>]"<?= eb_m('s_anteil', $eb_i) ?> value="<?= eb_e($s['anteil']) ?>"></label></td>
  <td><label><?= eb_e(eb_t('STELL.L_STILL')) ?><br>
    <input data-role="none" type="checkbox" name="s_still[<?= $eb_i ?>]"<?= eb_m('s_still', $eb_i) ?> value="1"<?= !empty($s['stilllegen']) ? ' checked' : '' ?>></label></td>
</tr>
<tr>
  <td colspan="3"><label><?= eb_e(eb_t('STELL.L_ADRESSE')) ?><br>
    <input data-role="none" type="text" size="70" name="s_adresse[<?= $eb_i ?>]"<?= eb_m('s_adresse', $eb_i) ?> value="<?= eb_e($s['adresse']) ?>"></label></td>
  <td colspan="2"><label><?= eb_e(eb_t('STELL.L_INHALT')) ?><br>
    <input data-role="none" type="text" size="34" name="s_inhalt[<?= $eb_i ?>]"<?= eb_m('s_inhalt', $eb_i) ?> value="<?= eb_e($s['inhalt']) ?>"></label></td>
  <td><label><?= eb_e(eb_t('STELL.L_AUFFRISCH_S')) ?><br>
    <input data-role="none" type="text" size="6" name="s_auffrisch[<?= $eb_i ?>]"<?= eb_m('s_auffrisch', $eb_i) ?> value="<?= eb_e($s['auffrisch_s']) ?>"></label></td>
</tr>
</table>
</div>
<?php } ?>
<p class="sm-hilfe"><?= eb_t('STELL.HILFE') ?></p>
<p class="sm-hilfe"><?= eb_t('STELL.SUNSPEC_HILFE') ?></p>
<p class="sm-hilfe"><?= eb_t('STELL.STILL_HILFE') ?></p>
<p class="sm-hilfe"><?= eb_t('STELL.AUFFRISCH_HILFE') ?></p>
<div class="sm-feld">
  <label><input data-role="none" type="checkbox" name="steller_von_ein" value="1"<?= eb_m('steller_von_ein') ?><?= eb_h('steller_von_ein', $eb_cfg['steller_von_ein']) ? ' checked' : '' ?>> <?= eb_e(eb_t('EINST.L_STELLER_VON')) ?></label>
  <p class="sm-hilfe"><?= eb_t('EINST.H_STELLER_VON') ?></p>
</div>

<h2><?= eb_e(eb_t('EINST.H_SPEICHER_STELLER')) ?></h2>
<div class="sm-step"><?= eb_t('EINST.SPEICHER_STELLER_ERKLAERUNG') ?></div>
<?php $eb_sp = $eb_cfg['sp_steller'];
/* X-2: nach einer Beanstandung die eingetippten Werte. */
foreach (array('name' => 'sp_name', 'art' => 'sp_art', 'einheit' => 'sp_einheit',
               'adresse' => 'sp_adresse', 'inhalt' => 'sp_inhalt', 'spitze_w' => 'sp_spitze') as $eb_uf => $eb_fn) {
    $eb_sp[$eb_uf] = eb_w($eb_fn, $eb_sp[$eb_uf]);
}
$eb_sp['stilllegen'] = eb_h('sp_still', $eb_sp['stilllegen']) ? 1 : 0; ?>
<div class="sm-breit">
<table class="sm-tbl">
<tr>
  <td><label><?= eb_e(eb_t('STELL.L_NAME')) ?><br>
    <input data-role="none" type="text" size="16" name="sp_name"<?= eb_m('sp_name') ?> value="<?= eb_e($eb_sp['name']) ?>"></label></td>
  <td><label><?= eb_e(eb_t('STELL.L_ART')) ?><br>
    <select data-role="none" name="sp_art"<?= eb_m('sp_art') ?>>
<?php foreach (eb_stellarten() as $eb_a => $eb_as) { ?>
      <option value="<?= eb_e($eb_a) ?>"<?= $eb_sp['art'] === $eb_a ? ' selected' : '' ?>><?= eb_e(eb_t($eb_as)) ?></option>
<?php } ?>
    </select></label></td>
  <td><label><?= eb_e(eb_t('STELL.L_EINHEIT')) ?><br>
    <select data-role="none" name="sp_einheit"<?= eb_m('sp_einheit') ?>>
<?php foreach (eb_einheiten() as $eb_a => $eb_as) { ?>
      <option value="<?= eb_e($eb_a) ?>"<?= $eb_sp['einheit'] === $eb_a ? ' selected' : '' ?>><?= eb_e(eb_t($eb_as)) ?></option>
<?php } ?>
    </select></label></td>
  <td><label><?= eb_e(eb_t('STELL.L_SPITZE_W')) ?><br>
    <input data-role="none" type="text" size="8" name="sp_spitze"<?= eb_m('sp_spitze') ?> value="<?= eb_e($eb_sp['spitze_w']) ?>"></label></td>
  <td><label><?= eb_e(eb_t('STELL.L_STILL')) ?><br>
    <input data-role="none" type="checkbox" name="sp_still"<?= eb_m('sp_still') ?> value="1"<?= !empty($eb_sp['stilllegen']) ? ' checked' : '' ?>></label></td>
</tr>
<tr>
  <td colspan="3"><label><?= eb_e(eb_t('STELL.L_ADRESSE')) ?><br>
    <input data-role="none" type="text" size="70" name="sp_adresse"<?= eb_m('sp_adresse') ?> value="<?= eb_e($eb_sp['adresse']) ?>"></label></td>
  <td colspan="2"><label><?= eb_e(eb_t('STELL.L_INHALT')) ?><br>
    <input data-role="none" type="text" size="34" name="sp_inhalt"<?= eb_m('sp_inhalt') ?> value="<?= eb_e($eb_sp['inhalt']) ?>"></label></td>
</tr>
</table>
</div>

<h2><?= eb_e(eb_t('EINST.H_REGELUNG')) ?></h2>
<div class="sm-step"><?= eb_t('EINST.REGELUNG_ERKLAERUNG') ?></div>
<div class="sm-breit">
<table class="sm-tbl">
<?php
$eb_gruppen = array(
    array('ziel_w', 'totband_w', 'rampe_ab_w', 'rampe_auf_w'),
    array('drossel_min_w', 'notfall_s', 'notfall_w', 'frei_w'),
    array('lade_max_w', 'soc_max', 'wirkung_s', 'takt'),
    array('quelle_alter_s', 'ziel1_w', 'ziel2_w', 'extern_wirkung_s'),
);
foreach ($eb_gruppen as $eb_zeile) { ?>
<tr>
<?php foreach ($eb_zeile as $eb_f) { ?>
  <td><label for="eb_<?= eb_e($eb_f) ?>"><?= eb_e(eb_t('EINST.L_' . strtoupper($eb_f))) ?><br>
    <input data-role="none" type="text" size="9" id="eb_<?= eb_e($eb_f) ?>" name="<?= eb_e($eb_f) ?>"<?= eb_m($eb_f) ?> value="<?= eb_e(eb_w($eb_f, (int) $eb_cfg[$eb_f])) ?>"></label></td>
<?php } ?>
</tr>
<?php } ?>
</table>
</div>
<div class="sm-feld">
  <label><input data-role="none" type="checkbox" name="speicher_zuerst" value="1"<?= eb_h('speicher_zuerst', $eb_cfg['speicher_zuerst']) ? ' checked' : '' ?>> <?= eb_e(eb_t('EINST.L_SPEICHER_ZUERST')) ?></label>
  <p class="sm-hilfe"><?= eb_t('EINST.H_SPEICHER_ZUERST') ?></p>
</div>
<div class="sm-feld">
  <label><input data-role="none" type="checkbox" name="speicher_extern" value="1"<?= eb_m('speicher_extern') ?><?= eb_h('speicher_extern', $eb_cfg['speicher_extern']) ? ' checked' : '' ?>> <?= eb_e(eb_t('EINST.L_SPEICHER_EXTERN')) ?></label>
  <p class="sm-hilfe"><?= eb_t('EINST.H_SPEICHER_EXTERN') ?></p>
</div>
<div class="sm-feld">
  <label><input data-role="none" type="checkbox" name="bilanz_ein" value="1"<?= eb_h('bilanz_ein', $eb_cfg['bilanz_ein']) ? ' checked' : '' ?>> <?= eb_e(eb_t('EINST.L_BILANZ_EIN')) ?></label>
  <label><input data-role="none" type="checkbox" name="verlauf_ein" value="1"<?= eb_h('verlauf_ein', $eb_cfg['verlauf_ein']) ? ' checked' : '' ?>> <?= eb_e(eb_t('EINST.L_VERLAUF_EIN')) ?></label>
</div>
<h3><?= eb_e(eb_t('EINST.H_STUFEN')) ?></h3>
<div class="sm-step"><?= sprintf(eb_t('EINST.STUFEN_ERKLAERUNG'),
        (int) $eb_cfg['stufe'], (int) eb_ziel_w($eb_cfg)) ?></div>
<p class="sm-hilfe"><?= eb_t('EINST.REGELGROESSEN_HILFE') ?></p>

<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="speichern" value="1"><?= eb_e(eb_t('ALLG.SPEICHERN')) ?></button>
</div>
</form>

<?= eb_ansage_form_html(eb_fmt() . '<input data-role="none" type="hidden" name="activetab" value="tab-settings">') ?>
<h2><?= eb_t('EINST.H_SICHERUNG') ?></h2>
<div class="sm-hinweis"><?= eb_t('EINST.SICH_ERKLAERUNG') ?></div>
<div class="sm-warnung"><?= eb_t('EINST.SICH_WARNUNG') ?></div>
<?php /* X-3 (B-Nachzug): Wuerde das Zurueckspielen die eigene Sicherung abweisen,
         steht es hier - gelb, nur Namen. Die Sicherung wird trotzdem geliefert. */
$eb_sich_warn = eb_rueckspiel_altwerte($eb_cfg);
if ($eb_sich_warn) { ?>
<div class="sm-warnung"><?= eb_e(sprintf(eb_klartext('EINST.SICH_WARN_KNOPF'), implode(', ', $eb_sich_warn))) ?></div>
<?php } ?>
<div class="sm-knopfreihe">
  <!-- ZWEI GETRENNTE Formulare. Das Sichern schickt einen Download und ruft
       exit auf; das Zurueckspielen braucht enctype="multipart/form-data".
       Wer beides in ein Formular legt, bekommt entweder keinen Upload oder
       einen Download, der das Speichern verschluckt. -->
  <form action="index.php" method="post">
    <?php echo eb_fmt(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="eb_sichern" value="1"><?= eb_t('EINST.K_SICHERN') ?></button>
  </form>
  <form action="index.php" method="post" enctype="multipart/form-data">
    <?php echo eb_fmt(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-settings">
    <input data-role="none" type="file" name="eb_sicherung" accept=".json">
    <?= sicherung_haken_zeile(eb_sicherung_beschreibung()) ?>
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="eb_zurueck" value="1"><?= eb_t('EINST.K_ZURUECK') ?></button>
  </form>
</div>
</div>

<!-- ================= Reiter: Schaubild ================= -->
<div class="sm-seite<?= $eb_tab === 'tab-schaubild' ? ' sm-active' : '' ?>" id="tab-schaubild">
<h2><?= eb_e(eb_t('SCHAUBILD.REITER')) ?></h2>
<?= schaubild_reiter_html($eb_bild, $eb_bild_felder) ?>
</div>

<!-- ================= Reiter: MQTT ================= -->
<div class="sm-seite<?= $eb_tab === 'tab-mqtt' ? ' sm-active' : '' ?>" id="tab-mqtt">
<h2>MQTT</h2>
<div class="sm-step"><?= eb_t('MQTT.ERKLAERUNG') ?></div>
<?php if (!$eb_mqtt['gefunden']) { ?>
<div class="sm-warnung"><?= eb_t('MQTT.NICHT_GEFUNDEN') ?></div>
<?php } elseif (!$eb_mqtt['autostart']) { ?>
<div class="sm-warnung"><?= eb_t('MQTT.KEIN_AUTOSTART') ?></div>
<?php } else { ?>
<div class="sm-hinweis"><?= sprintf(eb_t('MQTT.LAEUFT'), eb_e((string) $eb_mqtt['udpport'])) ?></div>
<?php } ?>

<form action="index.php" method="post">
  <?php echo eb_fmt(); ?>
<input data-role="none" type="hidden" name="activetab" value="tab-mqtt">
<input data-role="none" type="hidden" name="formular" value="mqtt">
<div class="sm-feld">
  <label><input data-role="none" type="checkbox" name="mqtt_ein" value="1"<?= eb_h('mqtt_ein', $eb_cfg['mqtt_ein']) ? ' checked' : '' ?>> <?= eb_e(eb_t('MQTT.EIN')) ?></label>
</div>
<?php /* Gruppe 3 / MQTT (0.9.37, Entwurf eb 3.3): die beiden Haken der Befehlsbruecke, ab Werk aus. */ ?>
<div class="sm-feld">
  <label><input data-role="none" type="checkbox" name="befehle_mqtt_ein" value="1"<?= eb_m('befehle_mqtt_ein') ?><?= eb_h('befehle_mqtt_ein', $eb_cfg['befehle_mqtt_ein']) ? ' checked' : '' ?>> <?= eb_e(eb_t('BEFEHL.HAKEN_EIN')) ?></label>
  <p class="sm-hilfe"><?= eb_t('BEFEHL.HAKEN_HILFE') ?></p>
<?php if (empty($eb_cfg['mqtt_ein'])) { ?>
  <p class="sm-hilfe"><?= eb_t('BEFEHL.HAKEN_MQTT_AUS') ?></p>
<?php } ?>
</div>
<div class="sm-feld">
  <label><input data-role="none" type="checkbox" name="befehle_mqtt_steuern" value="1"<?= eb_m('befehle_mqtt_steuern') ?><?= eb_h('befehle_mqtt_steuern', $eb_cfg['befehle_mqtt_steuern']) ? ' checked' : '' ?>> <?= eb_e(eb_t('BEFEHL.HAKEN_STEUERN')) ?></label>
  <p class="sm-hilfe"><?= eb_t('BEFEHL.HAKEN_STEUERN_HILFE') ?></p>
</div>
<div class="sm-feld">
  <label><input data-role="none" type="checkbox" name="haus_netz_ein" value="1"<?= eb_m('haus_netz_ein') ?><?= eb_h('haus_netz_ein', $eb_cfg['haus_netz_ein']) ? ' checked' : '' ?>> <?= eb_e(eb_t('MQTT.HAUS_EIN')) ?></label>
  <p class="sm-hilfe"><?= eb_t('MQTT.HAUS_EIN_HILFE') ?></p>
</div>
<div class="sm-feld">
  <label for="eb_thema"><?= eb_e(eb_t('MQTT.THEMA')) ?></label>
  <input data-role="none" type="text" id="eb_thema" name="mqtt_topic"<?= eb_m('mqtt_topic') ?> value="<?= eb_e(eb_w('mqtt_topic', $eb_cfg['mqtt_topic'])) ?>">
  <p class="sm-hilfe"><?= eb_t('MQTT.THEMA_HILFE') ?></p>
</div>
<div class="sm-legende">
<span><i class="sm-punkt sm-b-aktion"></i> <?= eb_t('LEGENDE.AKTION_SPEICHERN') ?></span>
</div>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="speichern" value="1"><?= eb_e(eb_t('ALLG.SPEICHERN')) ?></button>
</div>
</form>

<h3><?= eb_e(eb_t('MQTT.H_THEMEN')) ?></h3>
<table class="sm-tbl">
<tr><th><?= eb_e(eb_t('MQTT.SP_THEMA')) ?></th><th><?= eb_e(eb_t('MQTT.SP_BEDEUTUNG')) ?></th><th><?= eb_e(eb_t('MQTT.SP_RETAINED')) ?></th></tr>
<?php foreach (eb_mqtt_themen() as $eb_k => $eb_schl) { ?>
<tr><td><span class="sm-mono"><?= eb_e($eb_cfg['mqtt_topic'] . '/' . $eb_k) ?></span></td>
    <td><?= eb_e(eb_t($eb_schl)) ?></td>
    <td><?= eb_e(eb_t(eb_mqtt_retained($eb_k) ? 'ALLG.JA' : 'ALLG.NEIN')) ?></td></tr>
<?php } ?>
<?php /* Gruppe 3 / MQTT (0.9.37): das Lebenszeichen der Befehlsbruecke (bb_status_senden(), nie retained). */ ?>
<tr><td><span class="sm-mono"><?= eb_e($eb_cfg['mqtt_topic'] . '/status/befehle') ?></span></td>
    <td><?= eb_e(eb_t('BEFEHL.TH_STATUS')) ?></td>
    <td><?= eb_e(eb_t('ALLG.NEIN')) ?></td></tr>
</table>
<p class="sm-hilfe"><?= eb_t('MQTT.STELLERN_HILFE') ?></p>

<h3><?= eb_e(eb_t('MQTT.H_HAUS')) ?></h3>
<div class="sm-step"><?= eb_t('MQTT.HAUS_ERKLAERUNG') ?></div>
<table class="sm-tbl">
<tr><th><?= eb_e(eb_t('MQTT.SP_THEMA')) ?></th><th><?= eb_e(eb_t('MQTT.SP_RICHTUNG')) ?></th><th><?= eb_e(eb_t('MQTT.SP_BEDEUTUNG')) ?></th><th><?= eb_e(eb_t('MQTT.SP_RETAINED')) ?></th></tr>
<?php foreach (eb_haus_themen() as $eb_k => $eb_hi) { ?>
<tr><td><span class="sm-mono"><?= eb_e($eb_k) ?></span></td>
    <td><?= eb_e(eb_t($eb_hi[0] === 'aus' ? 'MQTT.RICHTUNG_AUS' : 'MQTT.RICHTUNG_EIN')) ?></td>
    <td><?= eb_e(eb_t($eb_hi[1])) ?></td>
    <td><?= eb_e(eb_t('ALLG.NEIN')) ?></td></tr>
<?php } ?>
</table>

<h3><?= eb_e(eb_t('MQTT.H_ABO')) ?></h3>
<?php
/* Die Themenzeile ist eine AUSKUNFT und bleibt unbedingt stehen. Die
 * Aufforderung, sie einzutragen, gilt dagegen nur unter Gateway V1 -
 * sie ist deshalb in MQTT.ABO_PFLICHT gewandert. Ist die Fassung nicht
 * lesbar (0), stehen BEIDE Faelle da: einen von beiden zu behaupten
 * waere fuer die Haelfte der Anlagen falsch. */
$eb_gwf = (int) $eb_mqtt['fassung'];
list(, $eb_abo_da) = eb_abo_datei($eb_cfg['mqtt_topic']);
?>
<div class="sm-step"><?= eb_t('MQTT.ABO_EINLEITUNG') ?>
  <p><span class="sm-mono"><?= eb_e($eb_cfg['mqtt_topic']) ?>/#</span></p>
<?php if ($eb_abo_da && $eb_gwf <= 1) { ?>
<div class="sm-hinweis"><?= eb_t('MQTT.ABO_MITGELIEFERT') ?></div>
<?php } elseif ($eb_gwf >= 2) { ?>
<div class="sm-hinweis"><?= eb_t('MQTT.ABO_V2') ?></div>
<?php } elseif ($eb_gwf === 1) { ?>
<div class="sm-warnung"><?= eb_t('MQTT.ABO_PFLICHT') ?></div>
<?php } else { ?>
<div class="sm-warnung"><?= eb_t('MQTT.ABO_PFLICHT') ?></div>
<div class="sm-hinweis"><?= eb_t('MQTT.ABO_V2') ?></div>
<div class="sm-hilfe"><?= eb_t('MQTT.ABO_UNBEKANNT') ?></div>
<?php } ?>
</div>
</div>

<!-- ================= Reiter: Einbindung in Loxone ================= -->
<div class="sm-seite<?= $eb_tab === 'tab-loxone' ? ' sm-active' : '' ?>" id="tab-loxone">
<?php /* Gruppe 3 / MQTT (0.9.37; Entwurf eb 2.5, Bauvorschrift Gruppe 1 Nachtrag 2): MQTT ist der Weg des
   LoxBerry-Plugins Musterprojekts. Schritt 1 MQTT einschalten, Schritt 2 das Gateway nach seiner Fassung (V1: das
   Plugin bringt sein Abo selbst mit; V2 und "nicht feststellbar": Hakenliste aus eb_mqtt_hakenliste()), Schritt 3 die
   Namenstabelle (KEINE Importvorlage fuer Werte), Schritt 4 die Ausfallerkennung am Lebenszeichen status/zaehler,
   Schritt 5 die Befehle aus der Befehlsbruecke (bb_liste(), EINE Quelle mit der Vorlage "Einspeisebremse
   MQTT-Befehle"), Schritt 6 die beiden Musterseiten, Schritt 7 die Gegenprobe. Der Weg ueber HTTP (bis 0.9.36 die
   Schritte 1 bis 7 dieses Reiters) steht darunter, zugeklappt. Alle Namen aus eb_mqtt_gateway_name(). */
$eb_gpraefix = eb_mqtt_praefix();
$eb_gwf2 = (int) $eb_mqtt['fassung'];
$eb_namen = eb_mqtt_namen();
$eb_haken = eb_mqtt_hakenliste();
$eb_bliste = eb_befehle_liste();
list(, $eb_abo_da2) = eb_abo_datei($eb_cfg['mqtt_topic']); ?>
<div class="sm-legende">
<span><i class="sm-punkt sm-b-technik"></i> <?= eb_t('LEGENDE.TECHNIK_XML') ?></span>
<span><i class="sm-punkt sm-b-aktion"></i> <?= eb_t('LEGENDE.AKTION_TOKEN') ?></span>
</div>
<h2><?= eb_e(eb_t('LOX.H_SCHRITTE')) ?></h2>
<div class="sm-step"><?= eb_t('LOX.M_S1') ?>
<?php if (empty($eb_cfg['mqtt_ein'])) { ?>
<div class="sm-warnung"><?= eb_t('LOX.M_S1_AUS') ?></div>
<?php } ?>
</div>

<div class="sm-step"><?= eb_t('LOX.M_S2') ?>
<p><span class="sm-mono"><?= eb_e($eb_gpraefix) ?>/#</span></p>
<?php if ($eb_gwf2 <= 1) { /* V1 oder nicht feststellbar: das Abo (eb_abo_datei(), wie im Reiter MQTT) */ ?>
<?php if ($eb_abo_da2) { ?>
<div class="sm-hinweis"><?= eb_t('MQTT.ABO_MITGELIEFERT') ?></div>
<?php } else { ?>
<div class="sm-warnung"><?= eb_t('MQTT.ABO_PFLICHT') ?></div>
<?php } ?>
<?php } ?>
<?php if ($eb_gwf2 !== 1) { /* V2 oder nicht feststellbar: die Hakenliste, aufgeklappt */ ?>
<div class="sm-hinweis"><?= sprintf(eb_t('LOX.M_S2_V2'), '<span class="sm-mono">' . eb_e($eb_gpraefix) . '</span>') ?></div>
<details open><summary><?= eb_e(sprintf(eb_t('LOX.M_HAKEN_AUF'), count($eb_haken))) ?></summary>
<div class="sm-breit"><table class="sm-tbl">
<tr><th style="width:34px;">#</th><th><?= eb_e(eb_t('LOX.M_T_THEMA')) ?></th><th><?= eb_e(eb_t('LOX.M_T_NAME')) ?></th><th><?= eb_e(eb_t('LOX.M_T_BEDEUTUNG')) ?></th><th><?= eb_e(eb_t('LOX.M_T_ART')) ?></th><th><?= eb_e(eb_t('LOX.M_T_NC')) ?></th></tr>
<?php foreach ($eb_haken as $eb_hi => $eb_hz) { ?>
<tr><td><?= (int) $eb_hi + 1 ?></td><td><span class="sm-mono"><?= eb_e($eb_hz[0]) ?></span></td><td><span class="sm-mono"><?= eb_e($eb_hz[1]) ?></span></td><td><?= eb_e($eb_hz[2]) ?></td><td><?= eb_e(eb_t($eb_hz[3] === 'text' ? 'LOX.M_ART_TEXT' : 'LOX.M_ART_ZAHL')) ?></td><td><?= !empty($eb_hz[4]) ? eb_e(eb_t('LOX.M_T_NC')) : '&ndash;' ?></td></tr>
<?php } ?>
</table></div>
</details>
<p class="sm-hilfe"><?= eb_t('LOX.M_NONCACHED') ?></p>
<?php if ($eb_gwf2 === 0) { ?>
<p class="sm-hilfe"><?= eb_t('MQTT.ABO_UNBEKANNT') ?></p>
<?php } ?>
<?php } ?>
<p class="sm-hilfe"><?= eb_t('LOX.M_RECONNECT') ?></p>
</div>

<div class="sm-step"><?= eb_t('LOX.M_S3') ?>
<div class="sm-breit"><table class="sm-tbl">
<tr><th style="width:34px;">#</th><th><?= eb_e(eb_t('LOX.M_T_NAME')) ?></th><th><?= eb_e(eb_t('LOX.M_T_THEMA')) ?></th><th><?= eb_e(eb_t('LOX.M_T_BEDEUTUNG')) ?></th><th><?= eb_e(eb_t('LOX.M_T_BEREICH')) ?></th><th><?= eb_e(eb_t('LOX.M_T_ART')) ?></th><th><?= eb_e(eb_t('LOX.M_T_MUSTER')) ?></th></tr>
<?php foreach ($eb_namen as $eb_ni => $eb_nz) { ?>
<tr><td><?= (int) $eb_ni + 1 ?></td><td><span class="sm-mono"><?= eb_e($eb_nz['name']) ?></span> <button data-role="none" type="button" class="sm-kopie" data-kopie="<?= eb_e($eb_nz['name']) ?>"><?= eb_e(eb_t('LOX.M_KOPIEREN')) ?></button></td><td><span class="sm-mono"><?= eb_e($eb_gpraefix . '/' . $eb_nz['thema']) ?></span></td><td><?= eb_e($eb_nz['bedeutung']) ?></td><td><?= $eb_nz['art'] === 'text' ? '&ndash;' : eb_e($eb_nz['bereich']) ?></td><td><?= eb_e(eb_t($eb_nz['art'] === 'text' ? 'LOX.M_ART_TEXT' : 'LOX.M_ART_ZAHL')) ?></td><td><?= eb_e(eb_t($eb_nz['im_muster'] ? 'ALLG.JA' : 'ALLG.NEIN')) ?></td></tr>
<?php } ?>
</table></div>
<p class="sm-hilfe"><?= eb_t('MQTT.STELLERN_HILFE') ?></p>
<p class="sm-hilfe"><?= eb_t('LOX.M_S3_DIGITAL') ?></p>
<p class="sm-hilfe"><?= eb_t('LOX.M_S3_RECHTE') ?></p>
<p class="sm-hilfe"><?= eb_t('LOX.M_S3_MUSTER') ?></p>
<p class="sm-hilfe"><?= eb_t('LOX.M_S3_PRAEFIX') ?></p>
<p class="sm-hilfe"><?= eb_t('LOX.M_S3_NETZ') ?></p>
<script>
(function () {
    document.querySelectorAll('.sm-kopie').forEach(function (k) {
        k.addEventListener('click', function () {
            var n = k.getAttribute('data-kopie');
            var fertig = function () { k.textContent = <?= json_encode(eb_t('LOX.M_KOPIERT')) ?>; };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(n).then(fertig);
            } else {
                var f = document.createElement('textarea');
                f.value = n; document.body.appendChild(f); f.select();
                try { document.execCommand('copy'); fertig(); } catch (e) {}
                document.body.removeChild(f);
            }
        });
    });
})();
</script>
</div>

<div class="sm-step"><?= sprintf(eb_t('LOX.M_S4'), '<span class="sm-mono">' . eb_e(eb_mqtt_gateway_name('status/zaehler')) . '</span>',
                                 '<span class="sm-mono">' . eb_e(eb_mqtt_gateway_name('status/ok')) . '</span>') ?></div>

<div class="sm-step"><?= eb_t('LOX.M_S5') ?>
<?php if ($eb_bliste === null) { ?>
<div class="sm-warnung"><?= eb_t('LOX.M_S5_KEINE') ?></div>
<?php } else { ?>
<div class="sm-breit"><table class="sm-tbl">
<tr><th><?= eb_e(eb_t('BEFEHL.T_BEDEUTUNG')) ?></th><th><?= eb_e(eb_t('BEFEHL.T_TITEL')) ?></th><th><?= eb_e(eb_t('BEFEHL.T_THEMA')) ?></th><th><?= eb_e(eb_t('BEFEHL.T_LOXONE')) ?></th><th><?= eb_e(eb_t('BEFEHL.T_EINGREIFEND')) ?></th><th><?= eb_e(eb_t('BEFEHL.T_SPERRE')) ?></th></tr>
<?php foreach ($eb_bliste['befehle'] as $eb_bb) { if ($eb_bb['muster']) { continue; } ?>
<tr><td><?= eb_e(eb_t($eb_bb['kachel'])) ?></td><td><?= eb_e($eb_bb['titel']) ?></td><td><span class="sm-mono"><?= eb_e($eb_bb['thema']) ?></span></td><td><span class="sm-mono"><?= eb_e($eb_bb['loxone']['ein']) ?></span></td><td><?= eb_e(eb_t($eb_bb['eingreifend'] ? 'ALLG.JA' : 'ALLG.NEIN')) ?></td><td><?= (int) $eb_bb['sperre_s'] ?> s</td></tr>
<?php } ?>
</table></div>
<p class="sm-hilfe"><?= eb_e(eb_t('BEFEHL.T_QUITTUNG')) ?>: <span class="sm-mono"><?= eb_e($eb_gpraefix) ?>/befehl/…/quittung</span> – <?= eb_e(eb_t('BEFEHL.Q_AUSGEFUEHRT')) ?></p>
<p class="sm-hilfe"><?= eb_t('LOX.M_S5_SPERRE') ?></p>
<p class="sm-hilfe"><?= eb_t('LOX.M_S5_NICHTS') ?></p>
<div class="sm-knopfreihe">
<form action="index.php" method="post">
  <?php echo eb_fmt(); ?>
  <input data-role="none" type="hidden" name="activetab" value="tab-loxone">
  <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="vorlage_bb" value="1"><?= eb_e(eb_t('BEFEHL.K_VORLAGE')) ?></button>
</form>
</div>
<p class="sm-hilfe"><?= eb_t('LOX.M_S5_VORLAGE') ?></p>
<?php } ?>
</div>

<div class="sm-step"><?= eb_t('LOX.S6') ?></div>

<h2><?= eb_e(eb_t('LOX.H_BAUSTEINE')) ?></h2>
<?php
/* Welle Bild 10 VOLL (0.9.34): zwei Seiten aus dem LoxBerry-Plugins Musterprojekt, beide immer
 * sichtbar - je Ueberschrift, Kasten mit Schritten, Tabelle (eb_baustein_tabelle(), Texte aus
 * [BAUSTEIN]), Hinweise, Bild und Link. Bis 0.9.33: Sammelstoerung (15 Zeilen) und
 * "Speicher extern gefuehrt" (8 Zeilen). */
foreach (array(
    array('W', 'LOX.BL_WERTE', eb_bausteine_werte(), 'einbindung_loxone_werte.png', 'Einspeisebremse'),
    array('SP', 'LOX.BL_SPEICHER', eb_bausteine_speicher(), 'einbindung_loxone_speicher.png', 'Einspeisebremse Speicher'),
) as $eb_bs) { ?>
<h3><?= eb_e(eb_t($eb_bs[1])) ?></h3>
<div class="sm-hinweis"><b><?= eb_e(eb_t('BAUSTEIN.SCHRITTE_TITEL')) ?></b>
<ol class="sm-schritte">
<?php foreach (eb_bausteine_schritte($eb_bs[0]) as $eb_bx) { ?>
<li><?= $eb_bx ?></li>
<?php } ?>
</ol></div>
<?= eb_baustein_tabelle($eb_bs[2]) /* X-8/A4: Tabelle aus dem Code, Texte aus [BAUSTEIN] */ ?>
<div class="sm-warnung"><b><?= eb_e(eb_t('BAUSTEIN.HINWEISE_TITEL')) ?></b>
<ul class="sm-schritte">
<?php foreach (eb_bausteine_hinweise($eb_bs[0]) as $eb_bx) { ?>
<li><?= $eb_bx ?></li>
<?php } ?>
</ul></div>
<figure class="sm-bild">
<img src="<?= eb_e($eb_bs[3]) ?>" alt="<?= eb_e(sprintf(eb_t('LOX.BILD_ALT'), $eb_bs[4])) ?>" loading="lazy">
<figcaption><?= eb_e(sprintf(eb_t('LOX.BILD_UNTERSCHRIFT'), $eb_bs[4])) ?></figcaption>
</figure>
<p class="sm-hilfe"><?= eb_t('LOX.MUSTERPROJEKT') ?></p>
<?php } ?>
<div class="sm-step"><?= sprintf(eb_t('LOX.M_S7'), '<span class="sm-mono">' . eb_e(eb_mqtt_gateway_name('status/zaehler')) . '</span>',
                                 '<span class="sm-mono">' . eb_e(eb_mqtt_gateway_name('ein')) . '</span>') ?></div>

<?php /* Gruppe 3 / MQTT (0.9.37): der Weg ueber HTTP (bis 0.9.36 der Weg dieses Plugins) fuer bestehende
         Anlagen, zugeklappt; Inhalt wie bis 0.9.36, die Schritte ohne Nummer. */ ?>
<details class="sm-step"><summary><b><?= eb_e(eb_t('LOX.H_HTTP')) ?></b></summary>
<p class="sm-hilfe"><?= eb_t('LOX.HTTP_ERKLAERUNG') ?></p>
<div class="sm-step"><?= eb_t('LOX.S2') ?></div>
<div class="sm-step"><?= eb_t('LOX.S3') ?></div>
<div class="sm-step"><?= eb_t('LOX.S4') ?></div>
<div class="sm-step"><?= eb_t('LOX.S5') ?></div>
<div class="sm-step"><?= eb_t('LOX.S7') ?></div>

<h2><?= eb_e(eb_t('LOX.H_VORLAGE')) ?></h2>
<div class="sm-step"><?= eb_t('LOX.ERKLAERUNG') ?></div>
<div class="sm-step"><?= eb_t('LOX.ERKLAERUNG_VQ') ?></div>
<div class="sm-knopfreihe">
  <form action="index.php" method="post">
    <?php echo eb_fmt(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-loxone">
    <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="vorlage" value="vi"><?= eb_e(eb_t('LOX.K_VI')) ?></button>
    <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="vorlage" value="vq"><?= eb_e(eb_t('LOX.K_VQ')) ?></button>
  </form>
  <form action="index.php" method="post">
    <?php echo eb_fmt(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-loxone">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="token_neu" value="1"><?= eb_e(eb_t('LOX.K_TOKEN_NEU')) ?></button>
  </form>
</div>

<?php if (eb_adresse_zweifelhaft()) {
    $eb_ip = eb_lan_adresse();
    $eb_wohin = $eb_ip !== ''
        ? sprintf(eb_t('LOX.ADRESSE_IP'), eb_e($eb_ip))
        : eb_t('LOX.ADRESSE_IP_UNBEKANNT'); ?>
<div class="sm-warnung"><?= sprintf(eb_t('LOX.ADRESSE_WARNUNG'),
    eb_e(isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '?'), $eb_wohin) ?></div>
<?php } ?>
<h3><?= eb_e(eb_t('LOX.H_ADRESSE')) ?></h3>
<p class="sm-hilfe"><?= eb_t('LOX.ADRESSE_HILFE') ?></p>
<table class="sm-tbl">
<tr><th><?= eb_e(eb_t('LOX.SP_ZWECK')) ?></th><th><?= eb_e(eb_t('LOX.SP_ADRESSE')) ?></th></tr>
<tr><td><?= eb_e(eb_t('LOX.Z_STATUS')) ?></td><td><span class="sm-mono"><?= eb_e(eb_endpunkt() . '?token=' . eb_token() . '&aktion=status') ?></span></td></tr>
<tr><td><?= eb_e(eb_t('LOX.Z_JSON')) ?></td><td><span class="sm-mono"><?= eb_e(eb_endpunkt() . '?token=' . eb_token() . '&aktion=json') ?></span></td></tr>
<tr><td><?= eb_e(eb_t('LOX.Z_EIN')) ?></td><td><span class="sm-mono"><?= eb_e(eb_endpunkt() . '?token=' . eb_token() . '&aktion=ein&wert=1') ?></span></td></tr>
<tr><td><?= eb_e(eb_t('LOX.Z_AUS')) ?></td><td><span class="sm-mono"><?= eb_e(eb_endpunkt() . '?token=' . eb_token() . '&aktion=ein&wert=0') ?></span></td></tr>
<tr><td><?= eb_e(eb_t('LOX.Z_STUFE')) ?></td><td><span class="sm-mono"><?= eb_e(eb_endpunkt() . '?token=' . eb_token() . '&aktion=stufe&wert=0') ?></span></td></tr>
</table>
<p class="sm-hilfe"><?= eb_t('LOX.TOKEN_HINWEIS') ?></p>

<h3><?= eb_e(eb_t('LOX.H_FELDER')) ?></h3>
<table class="sm-tbl">
<tr><th><?= eb_e(eb_t('LOX.SP_FELD')) ?></th><th><?= eb_e(eb_t('LOX.SP_BEDEUTUNG')) ?></th></tr>
<?php foreach (eb_felder() as $eb_f => $eb_info) { ?>
<tr><td><span class="sm-mono"><?= eb_e($eb_f) ?></span></td>
    <td><?= eb_e(eb_t($eb_info[3])) ?><?= $eb_info[0] !== '' ? ' [' . eb_e($eb_info[0]) . ']' : '' ?></td></tr>
<?php } ?>
</table>
</details>
</div>

<!-- ================= Reiter: Test ================= -->
<div class="sm-seite<?= $eb_tab === 'tab-test' ? ' sm-active' : '' ?>" id="tab-test">
<!-- EINE gesammelte Legende, ganz oben - vor jeder Knopfreihe. -->
<div class="sm-legende">
<span><i class="sm-punkt sm-b-lesen"></i> <?= eb_t('LEGENDE.LESEN') ?></span>
<span><i class="sm-punkt sm-b-technik"></i> <?= eb_t('LEGENDE.TECHNIK') ?></span>
</div>
<h2><?= eb_e(eb_t('TEST.H')) ?></h2>
<div class="sm-step"><?= eb_t('TEST.ERKLAERUNG') ?></div>
<!-- Ausgeschrieben und nicht erzeugt: eine erzeugte Reihe zeigt die
     Farbklassen nirgends im Quelltext, und die Hausprüfung meldet dann
     eine Legende, die angeblich nicht passt. Wer hier einen Knopf
     ergänzt, ergänzt auch die Positivliste in eb_test.php. -->
<div class="sm-knopfreihe">
  <form action="index.php" method="post">
    <?php echo eb_fmt(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test"
            value="probe"><?= eb_e(eb_t('TEST.K_PROBE')) ?></button>
  </form>
  <form action="index.php" method="post">
    <?php echo eb_fmt(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test"
            value="trocken"><?= eb_e(eb_t('TEST.K_TROCKEN')) ?></button>
  </form>
  <form action="index.php" method="post">
    <?php echo eb_fmt(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test"
            value="maengel"><?= eb_e(eb_t('TEST.K_MAENGEL')) ?></button>
  </form>
  <form action="index.php" method="post">
    <?php echo eb_fmt(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="test"
            value="selbsttest"><?= eb_e(eb_t('TEST.K_SELBSTTEST')) ?></button>
  </form>
  <form action="index.php" method="post">
    <?php echo eb_fmt(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="test"
            value="zeile"><?= eb_e(eb_t('TEST.K_ZEILE')) ?></button>
  </form>
  <form action="index.php" method="post">
    <?php echo eb_fmt(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="test"
            value="mqtt"><?= eb_e(eb_t('TEST.K_MQTT')) ?></button>
  </form>
  <form action="index.php" method="post">
    <?php echo eb_fmt(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-test">
    <button data-role="none" class="sm-btn sm-b-technik" type="submit" name="test"
            value="endpunkt"><?= eb_e(eb_t('TEST.K_ENDPUNKT')) ?></button>
  </form>
</div>
<?php if ($eb_testausgabe !== '') { ?>
<div class="sm-pre"><?= eb_e($eb_testausgabe) ?></div>
<?php } ?>

<h2><?= eb_e(eb_t('TEST.H_SELBST')) ?></h2>
<div class="sm-step"><?= eb_t('TEST.SELBST_ERKLAERUNG') ?></div>
<?php
/* Erst hier wird der Schalter gesetzt: die Selbstpruefung darf ins
 * Netz gehen, weil der Reiter Test der serverseitig offene ist. Auf
 * jedem anderen Reiter bleibt der Aufruf aus - bis 0.9.17 lief er bei
 * JEDEM Seitenaufruf mit. */
eb_test_offen($eb_tab === 'tab-test');
echo eb_selbstpruefung_html();
?>

<h2><?= eb_e(eb_t('TEST.H_BILANZ')) ?></h2>
<div class="sm-step"><?= eb_t('TEST.BILANZ_ERKLAERUNG') ?></div>
<?= eb_bilanz_html() ?>

<h2><?= eb_e(eb_t('TEST.H_VERLAUF')) ?></h2>
<div class="sm-step"><?= eb_t('TEST.VERLAUF_ERKLAERUNG') ?></div>
<?php $eb_svg = eb_verlauf_svg(); ?>
<?php if ($eb_svg !== '') { ?>
<?= $eb_svg ?>
<p class="sm-hilfe"><?= eb_t('TEST.V_LEGENDE') ?></p>
<?php } else { ?>
<div class="sm-hinweis"><?= eb_t('TEST.V_LEER') ?></div>
<?php } ?>

<h2><?= eb_e(eb_t('TEST.H_WENN')) ?></h2>
<div class="sm-step"><?= eb_t('TEST.WENN_ERKLAERUNG') ?></div>
<form action="index.php" method="post">
  <?php echo eb_fmt(); ?>
<input data-role="none" type="hidden" name="activetab" value="tab-test">
<div class="sm-breit">
<table class="sm-tbl"><tr>
  <td><label><?= eb_e(eb_t('TEST.W_NETZ')) ?><br>
    <input data-role="none" type="text" size="8" name="w_netz" value="<?= eb_e(isset($_POST['w_netz']) ? $_POST['w_netz'] : '-3000') ?>"></label></td>
  <td><label><?= eb_e(eb_t('TEST.W_ERZEUGUNG')) ?><br>
    <input data-role="none" type="text" size="8" name="w_erz" value="<?= eb_e(isset($_POST['w_erz']) ? $_POST['w_erz'] : '') ?>"></label></td>
  <td><label><?= eb_e(eb_t('TEST.W_SOC')) ?><br>
    <input data-role="none" type="text" size="5" name="w_soc" value="<?= eb_e(isset($_POST['w_soc']) ? $_POST['w_soc'] : '') ?>"></label></td>
  <td><label><?= eb_e(eb_t('TEST.W_LADE')) ?><br>
    <input data-role="none" type="text" size="8" name="w_lade" value="<?= eb_e(isset($_POST['w_lade']) ? $_POST['w_lade'] : '') ?>"></label></td>
  <td><label><?= eb_e(eb_t('TEST.W_AUFNAHME')) ?><br>
    <input data-role="none" type="text" size="8" name="w_aufn" value="<?= eb_e(isset($_POST['w_aufn']) ? $_POST['w_aufn'] : '') ?>"></label></td>
</tr></table>
</div>
<div class="sm-knopfreihe">
  <button data-role="none" class="sm-btn sm-b-lesen" type="submit" name="test" value="wenn"><?= eb_e(eb_t('TEST.K_WENN')) ?></button>
</div>
</form>

</div>

<!-- ================= Reiter: Logdateien ================= -->
<div class="sm-seite<?= $eb_tab === 'tab-log' ? ' sm-active' : '' ?>" id="tab-log">
<h2><?= eb_e(eb_t('LOG.H')) ?></h2>
<p class="sm-hilfe"><?= eb_t('LOG.ERKLAERUNG') ?>&#32;
<span class="sm-mono"><?= eb_e($eb_p['log']) ?></span></p>
<?php if ($eb_logzeilen) { ?>
<div class="sm-log"><?= eb_e(implode("\n", $eb_logzeilen)) ?></div>
<?php
/* Der Hausstandard verlangt hier zusaetzlich die Liste der Protokolldateien
 * aus dem SDK. Sie steht nur zur Verfuegung, wenn das SDK geladen ist -
 * im Archiv und in der Attrappe ist es das nicht, deshalb die Abfrage. */
if (class_exists('LBWeb', false) && method_exists('LBWeb', 'loglist_html')) {
    echo LBWeb::loglist_html(array('PLUGIN' => $eb_p['plugin'], 'NAME' => 'einspeisebremse'));
}
?>
<?php } else { ?>
<div class="sm-hinweis"><?= eb_t('LOG.LEER') ?></div>
<?php } ?>
<div class="sm-legende">
<span><i class="sm-punkt sm-b-aktion"></i> <?= eb_t('LEGENDE.AKTION_LOG') ?></span>
</div>
<div class="sm-knopfreihe">
  <form action="index.php" method="post">
    <?php echo eb_fmt(); ?>
    <input data-role="none" type="hidden" name="activetab" value="tab-log">
    <button data-role="none" class="sm-btn sm-b-aktion" type="submit" name="log_leeren" value="1"><?= eb_e(eb_t('LOG.K_LEEREN')) ?></button>
  </form>
</div>
</div>

</div><!-- /sm-wrap -->

<script>
(function () {
	var reiter = document.querySelectorAll('.sm-tab');
	function zeige(id) {
		reiter.forEach(function (r) { r.classList.toggle('sm-active', r.dataset.ziel === id); });
		document.querySelectorAll('.sm-seite').forEach(function (s) { s.classList.toggle('sm-active', s.id === id); });
		document.querySelectorAll('input[name="activetab"]').forEach(function (f) { f.value = id; });
		if (history.replaceState) { history.replaceState(null, '', 'index.php?form=' + id.replace('tab-', '')); }
	}
	reiter.forEach(function (r) {
		r.addEventListener('click', function (e) { e.preventDefault(); zeige(r.dataset.ziel); });
	});
	// Der Server hat sm-active bereits gesetzt; dieser Aufruf richtet nur die
	// versteckten activetab-Felder aus und ist ansonsten wirkungslos.
	zeige(<?= json_encode($eb_tab) ?>);
})();
</script>
<script src="beschriftung.js?v=<?= (int) @filemtime(__DIR__ . '/beschriftung.js') ?>" defer></script>
<?php
if ($eb_rahmen) {
    LBWeb::lbfooter();
}
