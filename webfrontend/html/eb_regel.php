<?php
/**
 * Einspeisebremse - der Regelkern
 *
 * Hier steht ausschliesslich Rechnung. Kein Netz, keine Datei, keine Uhr,
 * die nicht uebergeben wurde. Das ist der Grund, warum sich dieser Teil
 * ohne Wechselrichter, ohne Speicher und ohne Sonne pruefen laesst - und
 * warum eine Aenderung daran nicht heimlich etwas anderes tut, als sie
 * verspricht. Alles, was zieht und schaltet, steht in eb_dienst.php.
 *
 * VORZEICHEN, ein fuer alle Mal:
 *   netz > 0  Bezug aus dem Netz
 *   netz < 0  Einspeisung ins Netz
 * Jedes Messgeraet macht es anders; umgedreht wird EINMAL beim Einlesen,
 * danach gilt im ganzen Plugin diese eine Regel.
 *
 * Kompatibel mit PHP 7.4 und PHP 8.x.
 */

define('EB_KERN', '1.5.0');

/* Was das Stellwerk in einem Durchlauf tun kann. */
define('EB_NICHTS',   0);
define('EB_SPEICHER', 1);   // Ueberschuss in den Speicher laden
define('EB_DROSSEL',  2);   // Erzeugung abregeln - kostet Ertrag
define('EB_FREIGABE', 3);   // Drosselung zuruecknehmen

/* Warum der Kern gerade so entscheidet. Diese Woerter erscheinen
 * uebersetzt in der Oberflaeche; wer hier eines hinzufuegt, muss es in
 * beiden Sprachdateien unter [ANLASS] nachtragen. */

function eb_zahl($wert, $vorgabe = 0.0)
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
 * Taugt dieser Messwert?
 *
 * Rueckgabe: (1/0, Anlass). Ein Hausanschluss fuehrt keine Megawatt. Ein
 * Wert jenseits der Grenze ist kein Betriebszustand, sondern ein
 * Uebertragungsfehler - und der darf NICHT auf null zurechtgebogen werden:
 * null hiesse "kein Bezug, keine Einspeisung", und daraufhin gaebe die
 * Regelung die Erzeugung frei. Verworfen wird er, nicht geglaettet.
 */
function eb_messwert_taugt($roh, $grenze_w = 200000.0)
{
    if ($roh === null || $roh === '' || is_bool($roh)) { return array(0, 'fehlt'); }
    /* Ein Pfad, der auf ein Objekt statt auf eine Zahl zeigt
     * ("Body.Data.Site"), galt bis 0.9.25 als gut gemessen. */
    if (is_array($roh) || is_object($roh)) { return array(0, 'unlesbar'); }
    $s = is_string($roh) ? str_replace(',', '.', trim($roh)) : $roh;
    if (is_string($s) && !is_numeric($s)) { return array(0, 'unlesbar'); }
    $w = (float) $s;
    if (!is_finite($w)) { return array(0, 'unlesbar'); }
    if (abs($w) > $grenze_w) { return array(0, 'unglaubhaft'); }
    return array(1, 'gut');
}

/** Das Vorzeichen des Messgeraets auf die Hausregel bringen. */
function eb_netz_richten($roh, $invertieren)
{
    $w = eb_zahl($roh, 0.0);
    return $invertieren ? -$w : $w;
}

/**
 * Wie viel Einspeisung ist gerade zu viel?
 *
 * Positiv: so viele Watt muessen weg. Negativ: so viel Luft ist noch da.
 * $ziel_w ist die ERLAUBTE Einspeisung als positive Zahl - 0 bei
 * Nulleinspeisung, 4200 bei einer 70-Prozent-Regelung an 6 kWp.
 */
function eb_ueberschuss($netz_w, $ziel_w)
{
    $einspeisung = -eb_zahl($netz_w, 0.0);          // positiv = es fliesst hinaus
    return $einspeisung - max(0.0, eb_zahl($ziel_w, 0.0));
}

/**
 * Wie viel kann der Speicher jetzt noch aufnehmen?
 *
 * Nicht "wie viel passt theoretisch hinein", sondern was in dieser Sekunde
 * zusaetzlich geht: die Ladeleistung ist begrenzt, und oberhalb des
 * eingestellten Ladeschlusses wird nichts mehr angenommen. Wer das
 * uebersieht, verteilt Leistung an einen vollen Speicher und wundert sich,
 * dass die Einspeisung bleibt.
 */
function eb_speicher_luft($soc, $soc_max, $lade_ist_w, $lade_max_w)
{
    $soc = eb_zahl($soc, -1.0);
    $lade_max = max(0.0, eb_zahl($lade_max_w, 0.0));
    $lade_ist = max(0.0, eb_zahl($lade_ist_w, 0.0));
    if ($lade_max <= 0.0) { return 0.0; }
    // Ein unbekannter Ladestand ist kein voller und kein leerer. Er wird als
    // "unbekannt" behandelt: laden ja, aber nur bis zur halben Leistung.
    if ($soc < 0.0) { return max(0.0, $lade_max * 0.5 - $lade_ist); }
    if ($soc >= eb_zahl($soc_max, 95.0)) { return 0.0; }
    return max(0.0, $lade_max - $lade_ist);
}

/**
 * Folgt der Speicher dem Ladesoll ueberhaupt?
 *
 * Ein Ladesoll ist eine BITTE. Ob der Speicher sie annimmt, sagt allein die
 * gemessene Ladeleistung. Bis 0.9.4 hat der Kern den Ueberschuss dem
 * Speicher gutgeschrieben und daraufhin NICHT abgeregelt - auch dann, wenn
 * gar keine Ladeleistung gemessen wurde. Gemessen am 18.08.2026: bei
 * eingeschaltetem Speicher-Vorrang und fehlender Ladeleistungs-Quelle
 * speiste die Anlage dauerhaft weiter, waehrend der Anlass "der Ueberschuss
 * geht in den Speicher" meldete und nirgends ein Fehler stand. Das ist
 * dieselbe Klasse wie eine Quittung, die keine Wirkung ist.
 *
 * $zust traegt sp_probe_seit (wann zuletzt hingesehen wurde),
 * sp_probe_lade (welche Ladeleistung damals anlag) und sp_sperre_bis.
 *
 * Rueckgabe: array(folgt, probe_seit, probe_lade, sperre_bis)
 *   folgt = 1  der Speicherweg ist offen - er folgt, oder die Wartezeit laeuft
 *   folgt = 0  gemessen: er folgt nicht, der Weg bleibt eine Weile gesperrt
 */
function eb_speicher_wirkt($lade_ist, $lade_soll, $zust, $jetzt, $wartezeit_s)
{
    $seit = eb_zahl(isset($zust['sp_probe_seit']) ? $zust['sp_probe_seit'] : 0, 0.0);
    $basis = eb_zahl(isset($zust['sp_probe_lade']) ? $zust['sp_probe_lade'] : 0, 0.0);
    $sperre = eb_zahl(isset($zust['sp_sperre_bis']) ? $zust['sp_sperre_bis'] : 0, 0.0);
    $ist = max(0.0, eb_zahl($lade_ist, 0.0));
    $soll = max(0.0, eb_zahl($lade_soll, 0.0));
    $warte = max(1.0, eb_zahl($wartezeit_s, 20.0));
    $jetzt = eb_zahl($jetzt, 0.0);

    // Die Sperre laeuft noch: nicht in jeder Runde neu probieren.
    if ($sperre > 0.0 && $jetzt < $sperre) { return array(0, 0.0, 0.0, $sperre); }
    // Es wird gar nichts verlangt - dann gibt es auch nichts zu pruefen.
    if ($soll <= 0.0) { return array(1, 0.0, 0.0, 0.0); }
    // Erste Runde: Zeitpunkt und Ausgangsleistung merken.
    if ($seit <= 0.0) { return array(1, $jetzt, $ist, 0.0); }
    // Die Wartezeit laeuft noch - dem Speicher Zeit lassen.
    if ($jetzt - $seit < $warte) { return array(1, $seit, $basis, 0.0); }
    // Er laedt schon, was verlangt ist - mehr steigen kann er nicht (etwa am
    // Deckel lade_max_w, waehrend trotzdem noch Ueberschuss hinausgeht).
    if ($ist > 0.0 && $soll - $ist <= max(100.0, 0.1 * $soll)) { return array(1, $jetzt, $ist, 0.0); }
    // Jetzt wird gemessen: ist die Ladeleistung wirklich gestiegen?
    $verlangt = max(100.0, 0.3 * max(0.0, $soll - $basis));
    if ($ist - $basis >= $verlangt) { return array(1, $jetzt, $ist, 0.0); }
    // Er folgt nicht. Der Weg wird fuer zehn Wartezeiten gesperrt; solange
    // wird abgeregelt, statt weiter auf einen Speicher zu hoffen.
    return array(0, 0.0, 0.0, $jetzt + 10.0 * $warte);
}

/**
 * Speicher extern gefuehrt (Energie-1 C3, Entscheidung 25): darf die Bremse
 * noch warten, statt abzuregeln?
 *
 * In dieser Betriebsart fuehrt Loxone die Speicher (im Haus die Vorrangkette
 * Fronius-Batterie -> Marstek -> Auto). Loxone meldet ueber
 * haus/energie/aufnahme_w, wie viel die Speicher in diesem Augenblick noch
 * ZUSAETZLICH aufnehmen koennen. Die Bremse stellt selbst keinen Speicher -
 * es gibt also keinen zweiten Schreiber (Entwurf K4). Sie wartet nur, ob
 * Loxone den Ueberschuss unterbringt, bevor sie abregelt: abgeregelter
 * Ertrag ist verloren, eingelagerter nicht (Entwurf K5).
 *
 * Gewartet wird hoechstens $warte_s je Ueberschuss-Folge und nur fuer den
 * Teil, den Loxone als Aufnahme meldet. Steht der Ueberschuss nach der
 * Wartezeit noch, hat ihn der Speicher nicht aufgenommen: dann wird wie
 * bisher abgeregelt, und fuer zehn Wartezeiten wird nicht mehr gewartet -
 * dasselbe Muster wie eb_speicher_wirkt(). Ohne die Sperre pumpte die
 * Anlage: Wartezeit, abregeln, im Band, freigeben, neue Wartezeit.
 *
 * $aufnahme_w null heisst: kein frischer Wert aus Loxone (eb_extern_bewerten).
 * Dann gilt das bisherige Verhalten - nie still mehr einspeisen als ohne
 * diese Betriebsart.
 *
 * Rueckgabe: array(wartet 0/1, gutschrift_w, ext_seit, ext_sperre_bis, urteil)
 *   urteil: ohne_wert, keine_aufnahme, gesperrt, wartet, abgelaufen
 */
function eb_extern_wartet($aufnahme_w, $ueber_w, $zust, $jetzt, $warte_s)
{
    $seit = eb_zahl(isset($zust['ext_seit']) ? $zust['ext_seit'] : 0, 0.0);
    $sperre = eb_zahl(isset($zust['ext_sperre_bis']) ? $zust['ext_sperre_bis'] : 0, 0.0);
    $warte = max(1.0, eb_zahl($warte_s, 60.0));
    $jetzt = eb_zahl($jetzt, 0.0);
    if ($sperre > 0.0 && $jetzt >= $sperre) { $sperre = 0.0; }
    if ($aufnahme_w === null || is_bool($aufnahme_w) || !is_numeric($aufnahme_w)) {
        return array(0, 0.0, 0.0, $sperre, 'ohne_wert');
    }
    if ($sperre > 0.0) { return array(0, 0.0, 0.0, $sperre, 'gesperrt'); }
    $auf = max(0.0, eb_zahl($aufnahme_w, 0.0));
    if ($auf <= 0.0) { return array(0, 0.0, 0.0, 0.0, 'keine_aufnahme'); }
    $gut = min($auf, max(0.0, eb_zahl($ueber_w, 0.0)));
    // Erste Runde der Folge: ab jetzt zaehlt die Wartezeit.
    if ($seit <= 0.0) { return array(1, $gut, $jetzt, 0.0, 'wartet'); }
    if ($jetzt - $seit < $warte) { return array(1, $gut, $seit, 0.0, 'wartet'); }
    // Abgelaufen, und der Ueberschuss steht noch: der Speicher hat ihn nicht genommen.
    return array(0, 0.0, 0.0, $jetzt + 10.0 * $warte, 'abgelaufen');
}

/**
 * Eine Aenderung an der Leine fuehren.
 *
 * Abwaerts darf es schnell gehen - das ist die Richtung, die eine Auflage
 * einhaelt. Aufwaerts langsam, sonst schaukelt sich die Regelung auf: jede
 * Freigabe erzeugt neue Einspeisung, die im naechsten Durchlauf wieder
 * abgeregelt wird, und die Anlage pumpt im Sekundentakt.
 */
function eb_rampe($alt_w, $wunsch_w, $rampe_ab_w, $rampe_auf_w)
{
    $alt = eb_zahl($alt_w, 0.0);
    $neu = eb_zahl($wunsch_w, 0.0);
    $ab = max(1.0, eb_zahl($rampe_ab_w, 2000.0));
    $auf = max(1.0, eb_zahl($rampe_auf_w, 300.0));
    if ($neu < $alt) { return max($neu, $alt - $ab); }
    if ($neu > $alt) { return min($neu, $alt + $auf); }
    return $alt;
}

/**
 * Die harten Grenzen wahren - der einzige Ausgang von eb_regeln().
 *
 * Die Anlagenobergrenze ist die Summe der eingetragenen Spitzenleistungen.
 * Ohne sie stand nach dem Ausschalten der Freigabewert (Vorgabe 100000) im
 * Zustand, und beim Wiedereinschalten rampte die Regelung von dort herunter:
 * gemessen am 18.08.2026 waren das 48 Takte, in denen die erste gestellte
 * Grenze 98000 W betrug - also gar keine Grenze.
 */
function eb_grenzen_wahren($erg, $anlage_max_w, $lade_max_w)
{
    $anlage_max = max(0.0, eb_zahl($anlage_max_w, 0.0));
    $lade_max = max(0.0, eb_zahl($lade_max_w, 0.0));
    if ($anlage_max > 0.0) { $erg['drossel_w'] = min($erg['drossel_w'], $anlage_max); }
    $erg['drossel_w'] = max(0.0, $erg['drossel_w']);
    $erg['lade_soll_w'] = ($lade_max > 0.0)
        ? max(0.0, min($lade_max, $erg['lade_soll_w']))
        : 0.0;
    return $erg;
}

/**
 * Der ganze Entschluss eines Durchlaufs.
 *
 * $mess:  netz, erzeugung (null = nicht gemessen), soc, lade_ist, alter_s,
 *         aufnahme_w (nur mit speicher_extern; null = kein frischer Wert)
 * $cfg:   ziel_w, totband_w, rampe_ab_w, rampe_auf_w, soc_max, lade_max_w,
 *         drossel_min_w, notfall_s, notfall_w, speicher_zuerst, wirkung_s,
 *         anlage_max_w (0 = unbekannt), speicher_extern, extern_wirkung_s
 * $zust:  drossel_w, lade_soll_w, sp_probe_seit, sp_probe_lade, sp_sperre_bis,
 *         ext_seit, ext_sperre_bis (nur mit speicher_extern)
 *
 * Rueckgabe: drossel_w, lade_soll_w, tat, anlass, ueberschuss_w, notfall,
 *            erzeugung_ersatz, speicher_folgt, sp_probe_seit, sp_probe_lade,
 *            sp_sperre_bis; mit speicher_extern zusaetzlich ext_seit,
 *            ext_sperre_bis, extern (Urteil aus eb_extern_wartet)
 */
/**
 * Ist der Zaehlerwert derselbe, den schon der letzte Durchlauf hatte? (seit 0.9.44)
 * $stempel ist der Zeitpunkt der Messung (Durchlaufzeit minus Alter des Werts), $vorher der des letzten
 * Durchlaufs. Unbekannt (0, leer, keine Zahl) heisst: nicht wiederholt.
 */
function eb_messung_wiederholt($stempel, $vorher)
{
    if (!is_numeric($stempel) || !is_numeric($vorher)) { return false; }
    $a = (float) $stempel;
    $b = (float) $vorher;
    return $a > 0.0 && $b > 0.0 && abs($a - $b) < 0.5;
}

function eb_regeln($mess, $cfg, $zust, $jetzt)
{
    $alter = eb_zahl(isset($mess['alter_s']) ? $mess['alter_s'] : -1, -1.0);
    $notfall_s = max(5.0, eb_zahl(isset($cfg['notfall_s']) ? $cfg['notfall_s'] : 60, 60.0));
    $lade_max = max(0.0, eb_zahl(isset($cfg['lade_max_w']) ? $cfg['lade_max_w'] : 0, 0.0));
    $anlage_max = max(0.0, eb_zahl(isset($cfg['anlage_max_w']) ? $cfg['anlage_max_w'] : 0, 0.0));
    $lade_alt = max(0.0, eb_zahl(isset($zust['lade_soll_w']) ? $zust['lade_soll_w'] : 0, 0.0));
    /* Speicher extern gefuehrt (Energie-1 C3): die Bremse stellt keinen
     * Speicher, also fuehrt sie auch kein Ladesoll weiter. Ohne diese
     * Betriebsart aendert sich hier nichts. */
    $extern = !empty($cfg['speicher_extern']);
    if ($extern) { $lade_alt = 0.0; }

    /* Die Erzeugung zu messen ist FREIWILLIG. Fehlt sie, tritt die zuletzt
     * gestellte Grenze an ihre Stelle - mehr als die kann die Anlage gerade
     * nicht liefern. Bis 0.9.4 wurde stattdessen 0 angenommen; damit ergab
     * "Erzeugung minus Ueberschuss" immer die Untergrenze, und die Regelung
     * fuhr sich dauerhaft zu tief fest. Gemessen am 18.08.2026: 600 W statt
     * moeglicher 1000 W, mit dem Anlass "es ist nichts mehr freizugeben"
     * und ohne dass irgendwo ein Fehler stand. */
    $erz_roh = isset($mess['erzeugung']) ? $mess['erzeugung'] : null;
    $erz_gemessen = ($erz_roh !== null && $erz_roh !== '');
    $erz_mess = $erz_gemessen ? max(0.0, eb_zahl($erz_roh, 0.0)) : 0.0;
    $drossel_alt = isset($zust['drossel_w'])
        ? eb_zahl($zust['drossel_w'], $erz_mess)
        : ($erz_gemessen ? $erz_mess : $anlage_max);
    $erzeugung = $erz_gemessen ? $erz_mess : max(0.0, $drossel_alt);

    $erg = array(
        'drossel_w' => $drossel_alt,
        'lade_soll_w' => $lade_alt,
        'tat' => EB_NICHTS,
        'anlass' => 'ruhe',
        'ueberschuss_w' => null,
        'notfall' => 0,
        'erzeugung_ersatz' => $erz_gemessen ? 0 : 1,
        'speicher_folgt' => -1,     // -1 = in diesem Durchlauf nicht geprueft
        'sp_probe_seit' => 0.0,
        'sp_probe_lade' => 0.0,
        'sp_sperre_bis' => eb_zahl(isset($zust['sp_sperre_bis']) ? $zust['sp_sperre_bis'] : 0, 0.0),
    );
    if ($extern) {
        /* Nur in dieser Betriebsart gibt es die drei Felder - ohne sie bleibt
         * die Rueckgabe Wort fuer Wort die bisherige. Jeder Zweig ausser dem
         * Ueberschuss beendet die Folge (ext_seit 0); die Sperre bleibt. */
        $erg['ext_seit'] = 0.0;
        $erg['ext_sperre_bis'] = eb_zahl(isset($zust['ext_sperre_bis']) ? $zust['ext_sperre_bis'] : 0, 0.0);
        $erg['extern'] = 'ruhe';
    }

    /* Der Ueberschuss wird ausgerechnet, sobald ein Zaehlerwert da ist -
     * auch ein alter. Bleibt er unbekannt, steht dort NULL und nicht 0:
     * eine 0 ist in einer Aufzeichnung nicht von "ausgeglichen" zu
     * unterscheiden, und genau so sah der Notbetrieb bis 0.9.4 aus. */
    if (isset($mess['netz']) && $mess['netz'] !== null && is_numeric($mess['netz'])) {
        $erg['ueberschuss_w'] = eb_ueberschuss($mess['netz'],
            isset($cfg['ziel_w']) ? $cfg['ziel_w'] : 0);
    }

    /* ---- Totmannschaltung ----
     * Kein frischer Messwert heisst NICHT "alles in Ordnung". Wer bei
     * ausgefallenem Zaehler weiterregelt, regelt auf eine Erinnerung. Die
     * Anlage geht auf den Notwert - bei Nulleinspeisung ist das die
     * Erzeugung auf den Hausverbrauch herunter, und den kennt hier niemand,
     * also auf den eingestellten sicheren Wert. */
    if ($alter < 0.0 || $alter > $notfall_s) {
        $notfall_w = max(0.0, eb_zahl(isset($cfg['notfall_w']) ? $cfg['notfall_w'] : 0, 0.0));
        $erg['drossel_w'] = min($drossel_alt, $notfall_w);
        /* Das Ladesoll wird NICHT angehoben. Bis 0.9.4 stand hier die volle
         * Ladeleistung; bei der Rueckkehr nahm der Freigabezweig sie zuerst
         * wieder zurueck und liess die Anlage sechs Takte lang auf dem
         * Notwert stehen - mit der Begruendung "der Speicher laedt aus dem
         * Netz", waehrend gar nichts lud. Ohne Zaehler weiss hier ohnehin
         * niemand, ob Laden gerade richtig waere. Gemessen am 18.08.2026. */
        $erg['lade_soll_w'] = $lade_alt;
        $erg['tat'] = EB_DROSSEL;
        $erg['anlass'] = ($alter < 0.0) ? 'kein_messwert' : 'messwert_alt';
        $erg['notfall'] = 1;
        return eb_grenzen_wahren($erg, $anlage_max, $lade_max);
    }

    /* ---- Derselbe Zaehlerwert wie im letzten Durchlauf (seit 0.9.44) ----
     * Bis 0.9.43 regelte jeder Durchlauf auf den Ueberschuss, auch wenn der
     * Zaehler seither nichts Neues geliefert hatte (letzter guter Wert bis
     * notfall_s, oder ein MQTT-Wert, der seltener kommt als der Takt). Der
     * Kern zog denselben Ueberschuss dann in jedem Takt erneut ab: gemessen
     * mit Netz fest -1500 W, ohne Erzeugungsmessung, Grenze 6000 W - nach
     * drei Takten 1500 W, nach vier 0 W statt 4500 W. Jetzt bleibt alles,
     * wie es ist, bis ein neuer Wert kommt; die Totmannschaltung oben
     * greift weiter nach notfall_s. */
    if (!empty($mess['wiederholt'])) {
        $erg['anlass'] = 'messwert_wiederholt';
        /* Auch die laufenden Fristen bleiben, wie sie sind. Sonst begaennen
         * die Wartezeit fuer Loxone und die Probe des Speichers mit jedem
         * wiederholten Wert von vorn; bei einem Zaehler, der seltener sendet
         * als der Takt, liefen sie nie ab, und es wuerde nie abgeregelt. */
        $erg['sp_probe_seit'] = eb_zahl(isset($zust['sp_probe_seit']) ? $zust['sp_probe_seit'] : 0, 0.0);
        $erg['sp_probe_lade'] = eb_zahl(isset($zust['sp_probe_lade']) ? $zust['sp_probe_lade'] : 0, 0.0);
        if ($extern) { $erg['ext_seit'] = eb_zahl(isset($zust['ext_seit']) ? $zust['ext_seit'] : 0, 0.0); }
        return eb_grenzen_wahren($erg, $anlage_max, $lade_max);
    }

    $netz = eb_zahl(isset($mess['netz']) ? $mess['netz'] : 0, 0.0);
    $ueber = eb_ueberschuss($netz, isset($cfg['ziel_w']) ? $cfg['ziel_w'] : 0);
    $erg['ueberschuss_w'] = $ueber;
    $totband = max(0.0, eb_zahl(isset($cfg['totband_w']) ? $cfg['totband_w'] : 50, 50.0));

    if (abs($ueber) <= $totband) {
        $erg['anlass'] = 'im_band';
        return eb_grenzen_wahren($erg, $anlage_max, $lade_max);
    }

    $rab = isset($cfg['rampe_ab_w']) ? $cfg['rampe_ab_w'] : 2000;
    $rauf = isset($cfg['rampe_auf_w']) ? $cfg['rampe_auf_w'] : 300;

    if ($ueber > 0.0) {
        /* Zu viel geht hinaus. Erst den Speicher fragen - der kostet keinen
         * Ertrag. Abregeln ist immer der zweite Griff, nie der erste.
         * Gefragt wird aber nur, solange der Speicher nachweislich folgt. */
        $luft = 0.0;
        $folgt = 1;
        $ext_teil = false;
        if ($extern) {
            /* Speicher extern gefuehrt: erst abwarten, ob Loxone den
             * Ueberschuss in seine Speicher schiebt (eb_extern_wartet). Der
             * eigene Speicherweg der Bremse ist in dieser Betriebsart aus. */
            list($ewart, $egut, $eseit, $esperre, $eurteil) = eb_extern_wartet(
                isset($mess['aufnahme_w']) ? $mess['aufnahme_w'] : null, $ueber, $zust, $jetzt,
                isset($cfg['extern_wirkung_s']) ? $cfg['extern_wirkung_s'] : 60);
            $erg['ext_seit'] = $eseit;
            $erg['ext_sperre_bis'] = $esperre;
            $erg['extern'] = $eurteil;
            if ($ewart) {
                if ($ueber - $egut <= $totband) {
                    $erg['tat'] = EB_NICHTS;
                    $erg['anlass'] = 'extern_wartet';
                    return eb_grenzen_wahren($erg, $anlage_max, $lade_max);
                }
                /* Mehr Ueberschuss, als Loxone aufnehmen kann: nur der Rest
                 * wird abgeregelt. */
                $ueber -= $egut;
                $ext_teil = true;
            }
        }
        if (!$extern && !empty($cfg['speicher_zuerst'])) {
            list($folgt, $ps, $pl, $sb) = eb_speicher_wirkt(
                isset($mess['lade_ist']) ? $mess['lade_ist'] : 0,
                $lade_alt, $zust, $jetzt,
                isset($cfg['wirkung_s']) ? $cfg['wirkung_s'] : 20);
            $erg['speicher_folgt'] = $folgt;
            $erg['sp_probe_seit'] = $ps;
            $erg['sp_probe_lade'] = $pl;
            $erg['sp_sperre_bis'] = $sb;
            if ($folgt) {
                $luft = eb_speicher_luft(
                    isset($mess['soc']) ? $mess['soc'] : -1,
                    isset($cfg['soc_max']) ? $cfg['soc_max'] : 95,
                    isset($mess['lade_ist']) ? $mess['lade_ist'] : 0,
                    $lade_max);
            }
        }
        if ($luft > 0.0) {
            /* Gutgeschrieben wird nur, was nach dem Deckel wirklich mehr
             * verlangt wird. Ohne den Deckel wuchs das Ladesoll je Takt
             * weiter: gemessen 12000 W an einem 3-kW-Speicher nach zwoelf
             * Durchlaeufen. */
            $neu_soll = min($lade_max, $lade_alt + min($luft, $ueber));
            $nimmt = max(0.0, $neu_soll - $lade_alt);
            if ($nimmt > 0.0) {
                $erg['lade_soll_w'] = $neu_soll;
                $erg['tat'] = EB_SPEICHER;
                $erg['anlass'] = 'in_speicher';
                $ueber -= $nimmt;
                if ($ueber <= $totband) {
                    return eb_grenzen_wahren($erg, $anlage_max, $lade_max);
                }
            }
        }
        $min = max(0.0, eb_zahl(isset($cfg['drossel_min_w']) ? $cfg['drossel_min_w'] : 0, 0.0));
        $wunsch = max($min, $erzeugung - $ueber);
        $erg['drossel_w'] = eb_rampe($drossel_alt, $wunsch, $rab, $rauf);
        $erg['tat'] = EB_DROSSEL;
        if ($erg['anlass'] === 'in_speicher') {
            $erg['anlass'] = 'speicher_voll_drossel';
        } elseif ($ext_teil) {
            $erg['anlass'] = 'extern_teil_drossel';
        } elseif ($extern && in_array($erg['extern'], array('abgelaufen', 'gesperrt'), true)) {
            $erg['anlass'] = 'extern_abgelaufen';
        } elseif (!empty($cfg['speicher_zuerst']) && !$folgt) {
            $erg['anlass'] = 'speicher_folgt_nicht';
        } else {
            $erg['anlass'] = 'drosseln';
        }
        return eb_grenzen_wahren($erg, $anlage_max, $lade_max);
    }

    /* Luft nach oben. Die Reihenfolge ist hier NICHT dieselbe wie oben.
     *
     * Zuerst wird die Ladeleistung zurueckgenommen. Denn "Luft nach oben"
     * heisst bei Nulleinspeisung: es wird gerade Strom aus dem Netz bezogen -
     * und wenn zugleich der Speicher laedt, dann laedt er aus dem Netz. Das
     * ist teuer, verlustbehaftet und genau das Gegenteil der Absicht. Erst
     * wenn das abgestellt ist, lohnt es, die Drosselung zurueckzunehmen. */
    $frei = -$ueber;
    if ($lade_alt > 0.0) {
        $weniger = min($lade_alt, $frei);
        $erg['lade_soll_w'] = $lade_alt - $weniger;
        $erg['tat'] = EB_SPEICHER;
        $erg['anlass'] = 'weniger_laden';
        $frei -= $weniger;
        if ($frei <= $totband) {
            return eb_grenzen_wahren($erg, $anlage_max, $lade_max);
        }
    }
    if ($drossel_alt < $erzeugung + $frei) {
        $wunsch = min($drossel_alt + $frei, $erzeugung + $frei);
        $neu_w = eb_rampe($drossel_alt, $wunsch, $rab, $rauf);
        /* Der Deckel gehoert VOR den Vergleich. Bis Kern 1.4.0 wurde hier
         * der ungedeckelte Rampenwert mit dem alten verglichen: stand die
         * Grenze schon auf der Anlagenleistung und wurde Strom bezogen,
         * hiess es in JEDEM Takt FREIGABE, eb_grenzen_wahren() deckelte auf
         * denselben Wert zurueck, und der Dienst schickte jedem Stellglied
         * denselben Stellbefehl noch einmal - gemessen 11 Pakete in 20 s
         * (Pruefung-Einspeisebremse-0.9.23, Fall D1). Manche Geraete
         * schreiben jede empfangene Grenze in ihren Flash. Freigegeben ist
         * nur, was die Grenze wirklich hebt. */
        if ($anlage_max > 0.0) { $neu_w = min($neu_w, $anlage_max); }
        /* Ueber den Freigabewert hinaus gibt es nichts freizugeben - er ist
         * genau das, was beim Ausschalten gestellt wird. Ohne diesen Deckel
         * stieg die Grenze bei unbekannter Erzeugung (Fronius P_PV nachts
         * null) und ohne Spitzenleistung je Takt um rampe_auf_w, gemessen
         * 217375 W nach einer Stunde, 720 Stellbefehle (28.09.2026). Wie
         * die Freigabe ohne gemessene Erzeugung ueberhaupt enden soll,
         * entscheidet der Hausherr; das hier ist nur die Obergrenze. */
        $frei_max = eb_zahl(isset($cfg['frei_w']) ? $cfg['frei_w'] : 0, 0.0);
        if ($frei_max > 0.0) { $neu_w = min($neu_w, $frei_max); }
        if ($neu_w > $drossel_alt) {
            $erg['drossel_w'] = $neu_w;
            $erg['tat'] = EB_FREIGABE;
            $erg['anlass'] = ($erg['anlass'] === 'weniger_laden')
                ? 'weniger_laden_freigabe' : 'freigabe';
            return eb_grenzen_wahren($erg, $anlage_max, $lade_max);
        }
    }
    if ($erg['anlass'] === 'ruhe') { $erg['anlass'] = 'nichts_zu_holen'; }
    return eb_grenzen_wahren($erg, $anlage_max, $lade_max);
}

/**
 * Die Gesamtgrenze auf mehrere Stellglieder aufteilen.
 *
 * Ohne Anteilsangaben gleichmaessig, sonst im Verhaeltnis der Anteile. Eine
 * eingetragene Spitzenleistung deckelt, was ein Geraet bekommen kann.
 *
 * DER REST DARF NICHT VERSCHWINDEN. Wird ein Geraet durch seine Spitze
 * gedeckelt, muss das Uebrige an die anderen gehen - und zwar so lange, bis
 * nichts mehr uebrig ist oder niemand mehr Luft hat. Ohne diese Runden
 * summieren sich die gestellten Grenzen auf weniger als die erlaubte, und
 * die Anlage bleibt dauerhaft zu scharf abgeregelt, ohne dass irgendwo ein
 * Fehler steht. (Gefunden am 11.08.2026: 5200 W Grenze, 60/40 auf zwei
 * Geraete, das erste bei 1600 W gedeckelt - verteilt wurden 3680 W.)
 *
 * ANTEIL 0 HEISST "NICHTS", sobald ein anderes Geraet einen Anteil traegt.
 * Bis 0.9.4 fiel dem Geraet mit Anteil 0 der ganze Rest zu, sobald die
 * uebrigen an ihrer Spitze standen - gemessen 3400 von 5000 W an ein Geraet,
 * das ausdruecklich nichts bekommen sollte. Bleibt dadurch etwas liegen, ist
 * das die sichere Richtung: die Auflage wird eingehalten, und der
 * Trockenlauf weist die Abweichung aus.
 *
 * $steller ist die Liste aus eb_steller(): Schluessel = Platznummer, jeder
 * Eintrag mit 'anteil' und 'spitze_w'.
 */
function eb_aufteilen($gesamt_w, $steller)
{
    $out = array();
    if (!$steller) { return $out; }
    $gesamt = max(0.0, eb_zahl($gesamt_w, 0.0));

    $deckel = array();
    $anteil = array();
    $summe = 0.0;
    foreach ($steller as $nr => $s) {
        $out[$nr] = 0.0;
        $sp = isset($s['spitze_w']) ? (int) $s['spitze_w'] : 0;
        // 0 heisst "keine Spitze eingetragen", also kein Deckel - nicht "null Watt".
        $deckel[$nr] = ($sp > 0) ? (float) $sp : INF;
        $anteil[$nr] = max(0.0, (float) (isset($s['anteil']) ? $s['anteil'] : 0));
        $summe += $anteil[$nr];
    }
    if ($summe <= 0.0) {
        foreach ($anteil as $nr => $unbenutzt) { $anteil[$nr] = 1.0; }
        $summe = (float) count($steller);
    }

    $rest = $gesamt;
    // Wer 0 als Anteil traegt, waehrend andere einen haben, bekommt nichts.
    $offen = array();
    foreach ($out as $nr => $unbenutzt) {
        if ($anteil[$nr] > 0.0) { $offen[] = $nr; }
    }
    // Hoechstens so viele Runden, wie es Geraete gibt: in jeder Runde faellt
    // mindestens eines auf seinen Deckel, sonst ist der Rest verteilt.
    for ($runde = 0; $runde < count($steller) + 1 && $rest > 0.5 && $offen; $runde++) {
        $teilsumme = 0.0;
        foreach ($offen as $nr) { $teilsumme += $anteil[$nr]; }
        if ($teilsumme <= 0.0) { break; }
        $verteilt = 0.0;
        $neu_offen = array();
        foreach ($offen as $nr) {
            $will = $out[$nr] + $rest * ($anteil[$nr] / $teilsumme);
            if ($will >= $deckel[$nr]) {
                $verteilt += $deckel[$nr] - $out[$nr];
                $out[$nr] = $deckel[$nr];
            } else {
                $verteilt += $will - $out[$nr];
                $out[$nr] = $will;
                $neu_offen[] = $nr;
            }
        }
        $rest -= $verteilt;
        $offen = $neu_offen;
    }

    // Abrunden, damit keine krummen Watt hinausgehen - und der dabei
    // anfallende Bruchteil geht an die Geraete mit Luft, in der Reihenfolge
    // ihres Anteils. Geraete mit Anteil 0 bleiben aussen vor.
    $verteilt = 0.0;
    foreach ($out as $nr => $w) { $out[$nr] = floor($w); $verteilt += $out[$nr]; }
    $rest = $gesamt - $verteilt;
    if ($rest >= 1.0) {
        $reihe = array();
        foreach ($out as $nr => $unbenutzt) {
            if ($anteil[$nr] > 0.0) { $reihe[] = $nr; }
        }
        usort($reihe, function ($a, $b) use ($anteil) {
            if ($anteil[$a] === $anteil[$b]) { return ($a < $b) ? -1 : 1; }
            return ($anteil[$a] > $anteil[$b]) ? -1 : 1;
        });
        foreach ($reihe as $nr) {
            if ($rest < 1.0) { break; }
            $luft = $deckel[$nr] - $out[$nr];
            if ($luft <= 0) { continue; }
            $gib = floor(min($rest, $luft));
            $out[$nr] = $out[$nr] + $gib;
            $rest -= $gib;
        }
    }
    return $out;
}

/**
 * Hat der Befehl gewirkt?
 *
 * Ein Stellwert, den ein Wechselrichter mit HTTP 200 quittiert und dann
 * ignoriert, ist der unangenehmste Fall des ganzen Plugins: alles meldet
 * Erfolg, und die Einspeisung bleibt. Deshalb wird nicht die Antwort
 * geprueft, sondern die Wirkung - naemlich ob die Einspeisung nach der
 * Wartezeit tatsaechlich gefallen ist.
 *
 * ALLE DREI LEISTUNGSWERTE SIND EINSPEISUNGEN. $vorher_w und $nachher_w
 * sind gemessene Einspeisungen (positiv = es fliesst hinaus), $ziel_w ist
 * die erlaubte. Bis 0.9.4 stand an der dritten Stelle die
 * ERZEUGUNGSGRENZE - zwei verschiedene Groessen. Bei Nulleinspeisung ist
 * die Grenze fast immer groesser als die Einspeisung, der erwartete
 * Rueckgang wurde negativ, und die Schwelle fiel auf die Untergrenze von
 * 100 W: jeder Wolkenzug galt als "hat gewirkt". Gemessen am 18.08.2026.
 *
 * Rueckgabe: 1 gewirkt, 0 noch offen, -1 keine Wirkung feststellbar.
 */
function eb_wirkung($vorher_w, $nachher_w, $ziel_w, $wartezeit_s, $vergangen_s, $mindest_w = 100.0)
{
    if ($vergangen_s < max(1.0, eb_zahl($wartezeit_s, 15.0))) { return 0; }
    $vorher = eb_zahl($vorher_w, 0.0);
    $soll_weniger = max(eb_zahl($mindest_w, 100.0),
                        0.3 * max(0.0, $vorher - max(0.0, eb_zahl($ziel_w, 0.0))));
    $ist_weniger = $vorher - eb_zahl($nachher_w, 0.0);
    return ($ist_weniger >= $soll_weniger) ? 1 : -1;
}

/* ==================================================================
 * SunSpec - die Rechnung zum Modbus-Schreibweg
 *
 * Nur Rechnung. Das Abschreiten der Modellkette und das Schreiben selbst
 * stehen in eb_dienst.php, weil sie ans Netz gehen.
 * ================================================================== */

/**
 * Die Adresse eines SunSpec-Stellglieds zerlegen. Rueckgabe: array|null.
 *
 * Form:     IP[:Port]/Geraeteadresse[/Basis[/Rueckfall_s]]
 * Beispiel: 192.0.2.31:502/1/40000/120
 *
 * BASIS ist das Register, in dem die Marke "SunS" steht - beim Fronius
 * Datamanager 40000, am 19.08.2026 an einem Symo Hybrid gemessen. Sie
 * steht trotzdem in der Adresse und nicht fest im Programm: ein anderer
 * Hersteller legt sie anderswohin, und geraten wird hier nichts. Wer die
 * Basis weglaesst, bekommt 40000; wer einen Rueckfall angeben will, muss
 * die Basis mitschreiben, sonst wandert seine Zahl in das falsche Feld.
 *
 * RUECKFALL_S ist der Zeitablauf, den der WECHSELRICHTER selbst fuehrt
 * (WMaxLimPct_RvrtTms). Nach seinem Ablauf beendet das Geraet die
 * Drosselung von allein. 0 heisst: kein Rueckfall - die Drosselung bleibt
 * dann stehen, bis jemand sie zuruecknimmt, auch wenn der LoxBerry stirbt.
 * Das ist eine Entscheidung und keine Kleinigkeit, deshalb steht sie
 * sichtbar in der Adresse statt versteckt in einer Vorgabe.
 */
function eb_sunspec_zerlegen($adresse)
{
    $muster = '#^([0-9A-Za-z\.\-]+)(?::([0-9]{1,5}))?/([0-9]{1,3})'
            . '(?:/([0-9]{1,5}))?(?:/([0-9]{1,5}))?$#';
    if (!preg_match($muster, trim((string) $adresse), $t)) { return null; }
    $port = (!isset($t[2]) || $t[2] === '') ? 502 : (int) $t[2];
    if ($port < 1 || $port > 65535) { return null; }
    $id = (int) $t[3];
    if ($id < 0 || $id > 247) { return null; }
    $basis = (!isset($t[4]) || $t[4] === '') ? 40000 : (int) $t[4];
    if ($basis < 0 || $basis > 65533) { return null; }
    $rueck = (!isset($t[5]) || $t[5] === '') ? 0 : (int) $t[5];
    /* 28800 s ist die Obergrenze des Herstellers. Wer mehr eintraegt,
     * bekommt keinen stillen Deckel, sondern eine abgewiesene Adresse. */
    if ($rueck < 0 || $rueck > 28800) { return null; }
    return array('host' => $t[1], 'port' => $port, 'id' => $id,
                 'basis' => $basis, 'rueckfall_s' => $rueck);
}

/**
 * Aus einer Wattgrenze den Rohwert fuer WMaxLimPct machen.
 *
 * Rueckgabe: array(rohwert|null, anlass).
 *
 * DER SKALIERUNGSFAKTOR WIRD NICHT ANGENOMMEN. Er wird am Geraet gelesen
 * und hier hereingereicht. Am 19.08.2026 lieferte ein Symo Hybrid -2,
 * also Prozent mal hundert: 100 % sind der Rohwert 10000. Das Beispiel im
 * Fronius-Handbuch ("z. B. 30 fuer 30 %") widerspricht der Tabelle
 * daneben und ist falsch. Wer ihm glaubt, drosselt auf 0,30 Prozent und
 * schaltet die Anlage praktisch ab. Genau darum steht hier kein fester
 * Faktor, sondern einer, der vom Wechselrichter kommt.
 *
 * SPITZE_W ist die Nennleistung des Wechselrichters. WMaxLimPct begrenzt
 * die AUSGANGSLEISTUNG in Prozent davon - nicht die Einspeisung. Bei
 * Eigenverbrauch und Speicher ist das nicht dasselbe; ob die Drosselung
 * am Zaehler ankommt, entscheidet weiterhin eb_wirkung().
 */
function eb_sunspec_roh($watt, $spitze_w, $sf)
{
    $spitze = eb_zahl($spitze_w, 0.0);
    if ($spitze <= 0.0) { return array(null, 'ohne_spitzenleistung'); }
    $sf = (int) $sf;
    /* Ein Faktor ausserhalb dieses Bereichs ist kein Faktor, sondern ein
     * falsch gelesenes Register - etwa weil die Kette um eines verrutscht
     * ist. Dann wird nicht gestellt. Ein Versatz ist bei diesem Geraet die
     * teuerste Fehlerklasse ueberhaupt. */
    if ($sf < -4 || $sf > 0) { return array(null, 'faktor_unglaubhaft'); }
    $prozent = max(0.0, min(100.0, eb_zahl($watt, 0.0) / $spitze * 100.0));
    $roh = (int) round($prozent * pow(10, -$sf));
    if ($roh < 0 || $roh > 65535) { return array(null, 'rohwert_ausserhalb'); }
    return array($roh, 'gut');
}

/**
 * Wie oft ein SunSpec-Stellglied aufgefrischt werden muss (Sekunden).
 *
 * Der uebrige Stellweg spricht nur bei AENDERUNG. Ein Wechselrichter mit
 * Zeitablauf faellt aber von allein zurueck, wenn nichts mehr kommt -
 * genau das ist gewollt, wenn die Bremse stirbt, und genau deshalb muss
 * sie, solange sie lebt, VOR Ablauf erneut sprechen. Ohne dieses
 * Auffrischen loeste sich jede laenger stehende Drosselung still auf.
 *
 * Die Haelfte des Zeitablaufs laesst einen ausgefallenen Durchlauf zu,
 * ohne dass die Drosselung springt. Oefter als im Takt laeuft nichts,
 * also ist der Takt die Untergrenze. Rueckfall 0 heisst kein Zeitablauf,
 * also auch nichts aufzufrischen.
 */
function eb_sunspec_auffrischen_s($rueckfall_s, $takt_s)
{
    $r = max(0, (int) $rueckfall_s);
    if ($r === 0) { return 0; }
    return max(max(1, (int) $takt_s), (int) floor($r / 2));
}

/**
 * Mehrere Erzeugungsmessungen zu EINER Anlagenleistung addieren.
 *
 * $teile: Liste von array(wert|null, alter, anlass) - je Quelle eine, in
 *         der Reihenfolge, in der sie in der Einstellung stehen.
 * Rueckgabe: array(summe|null, alter, anlass)
 *
 * ALLES ODER NICHTS. Fehlt einer der eingetragenen Summanden, ist die
 * Summe nicht die Summe der uebrigen, sondern UNBEKANNT.
 *
 * Der Grund steht im Kern: er rechnet die neue Grenze als "Erzeugung minus
 * Ueberschuss". Eine Teilsumme ist systematisch zu klein, also wuerde die
 * Grenze zu tief gesetzt - und zwar umso tiefer, je mehr Wechselrichter
 * ausgefallen sind. Genau andersherum, als es richtig waere. Eine
 * unbekannte Erzeugung dagegen behandelt der Kern schon heute richtig: er
 * faellt auf die letzte Drosselung zurueck und meldet es.
 *
 * Am 19.08.2026 an einer Anlage mit zwei Wechselrichtern gemessen, wie
 * gross der Fehler waere: Hybrid -642 W (er laedt), Symo 8.2 +1371 W,
 * Summe 729 W. Wer nur den ersten liest, bekommt Betrag UND Vorzeichen
 * falsch.
 *
 * Das Alter ist das GROESSTE der Teilalter - eine Summe ist so frisch wie
 * ihr aeltester Summand.
 */
function eb_erzeugung_summe($teile)
{
    $summe = 0.0;
    $alter = -1.0;
    $wieviele = 0;
    $nr = 0;
    foreach ($teile as $teil) {
        $nr++;
        $wert = isset($teil[0]) ? $teil[0] : null;
        $a = isset($teil[1]) ? (float) $teil[1] : -1.0;
        $anlass = isset($teil[2]) ? (string) $teil[2] : 'fehlt';
        // Eine nicht eingetragene Quelle ist kein fehlender Summand.
        if ($anlass === 'aus') { continue; }
        $wieviele++;
        if ($wert === null) {
            return array(null, -1.0, ($nr === 1) ? $anlass : ('quelle' . $nr . '_' . $anlass));
        }
        $summe += (float) $wert;
        if ($a > $alter) { $alter = $a; }
    }
    if ($wieviele === 0) { return array(null, -1.0, 'aus'); }
    return array($summe, ($alter < 0.0) ? 0.0 : $alter, 'gut');
}

/* ==================================================================
 * Selbsttest
 *
 * Rechnet die Faelle durch, die im Betrieb wehtun. Aufruf:
 *   php eb_regel.php
 * ================================================================== */

function eb_selbsttest($ausgabe = true)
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

    // ---- Messwerte annehmen oder abweisen ----
    list($ok, $a) = eb_messwert_taugt('-2350.5');   $pruef('Zahl als Text wird angenommen', $ok, 1);
    list($ok, $a) = eb_messwert_taugt(null);        $pruef('null wird abgewiesen', $a, 'fehlt');
    list($ok, $a) = eb_messwert_taugt('');          $pruef('Leerstring wird abgewiesen', $a, 'fehlt');
    list($ok, $a) = eb_messwert_taugt('n/a');       $pruef('unlesbarer Text wird abgewiesen', $a, 'unlesbar');
    list($ok, $a) = eb_messwert_taugt(9999999);     $pruef('Megawatt am Hausanschluss abgewiesen', $a, 'unglaubhaft');
    list($ok, $a) = eb_messwert_taugt(0);           $pruef('Null ist ein gueltiger Messwert', $ok, 1);

    // ---- Vorzeichen ----
    $pruef('Vorzeichen unveraendert', eb_netz_richten(-1200, false), -1200);
    $pruef('Vorzeichen gedreht', eb_netz_richten(-1200, true), 1200);

    // ---- Ueberschuss ----
    $pruef('3000 W hinaus, 0 erlaubt', eb_ueberschuss(-3000, 0), 3000);
    $pruef('3000 W hinaus, 4200 erlaubt', eb_ueberschuss(-3000, 4200), -1200);
    $pruef('Bezug: nichts abzuregeln', eb_ueberschuss(800, 0), -800);

    // ---- Speicherluft ----
    $pruef('halbvoll, laedt nicht', eb_speicher_luft(50, 95, 0, 3000), 3000);
    $pruef('halbvoll, laedt schon 1200', eb_speicher_luft(50, 95, 1200, 3000), 1800);
    $pruef('voll: keine Luft', eb_speicher_luft(96, 95, 0, 3000), 0);
    $pruef('kein Speicher: keine Luft', eb_speicher_luft(50, 95, 0, 0), 0);
    // Unbekannter Ladestand: nicht raten, aber auch nicht blockieren.
    $pruef('Ladestand unbekannt: halbe Leistung', eb_speicher_luft(-1, 95, 0, 3000), 1500);

    // ---- Folgt der Speicher? ----
    list($fo, $ps, $pl, $sb) = eb_speicher_wirkt(0, 0, array(), 1000, 20);
    $pruef('ohne Ladesoll gibt es nichts zu pruefen', $fo, 1);
    list($fo, $ps, $pl, $sb) = eb_speicher_wirkt(0, 2000, array(), 1000, 20);
    $pruef('erste Runde: Weg offen, Probe laeuft an', $fo, 1);
    $pruef('erste Runde: Zeitpunkt gemerkt', $ps, 1000);
    list($fo, $ps, $pl, $sb) = eb_speicher_wirkt(0, 2000,
        array('sp_probe_seit' => 1000, 'sp_probe_lade' => 0), 1010, 20);
    $pruef('Wartezeit laeuft noch: Weg bleibt offen', $fo, 1);
    list($fo, $ps, $pl, $sb) = eb_speicher_wirkt(1800, 2000,
        array('sp_probe_seit' => 1000, 'sp_probe_lade' => 0), 1030, 20);
    $pruef('Speicher folgt: Weg bleibt offen', $fo, 1);
    list($fo, $ps, $pl, $sb) = eb_speicher_wirkt(0, 2000,
        array('sp_probe_seit' => 1000, 'sp_probe_lade' => 0), 1030, 20);
    $pruef('Speicher folgt nicht: Weg gesperrt', $fo, 0);
    $pruef('und zwar bis zehn Wartezeiten spaeter', $sb, 1230);
    list($fo, $ps, $pl, $sb) = eb_speicher_wirkt(2950, 3000,
        array('sp_probe_seit' => 1000, 'sp_probe_lade' => 2950), 1030, 20);
    $pruef('Speicher laedt schon das ganze Soll: Weg bleibt offen', $fo, 1);
    list($fo, $ps, $pl, $sb) = eb_speicher_wirkt(1000, 3000,
        array('sp_probe_seit' => 1000, 'sp_probe_lade' => 1000), 1030, 20);
    $pruef('Speicher bleibt weit unter dem Soll stehen: Weg gesperrt', $fo, 0);
    list($fo, $ps, $pl, $sb) = eb_speicher_wirkt(0, 2000,
        array('sp_sperre_bis' => 1230), 1100, 20);
    $pruef('waehrend der Sperre bleibt er gesperrt', $fo, 0);

    $cfg = array('ziel_w' => 0, 'totband_w' => 50, 'rampe_ab_w' => 2000, 'rampe_auf_w' => 300,
                 'soc_max' => 95, 'lade_max_w' => 3000, 'drossel_min_w' => 0,
                 'notfall_s' => 60, 'notfall_w' => 0, 'speicher_zuerst' => 1,
                 'wirkung_s' => 20, 'anlage_max_w' => 0);

    // ---- Totmannschaltung ----
    $r = eb_regeln(array('netz' => -5000, 'erzeugung' => 6000, 'alter_s' => 120),
                   $cfg, array('drossel_w' => 6000), 1000);
    $pruef('alter Messwert: Notfall', $r['notfall'], 1);
    $pruef('alter Messwert: Grenze auf Notwert', $r['drossel_w'], 0);
    $pruef('alter Messwert: Anlass', $r['anlass'], 'messwert_alt');
    // Der Ueberschuss wird auch im Notbetrieb ausgewiesen, wenn ein Wert da ist.
    $pruef('Notbetrieb weist den Ueberschuss aus', $r['ueberschuss_w'], 5000);
    // Das Ladesoll wird im Notfall NICHT angehoben (blockierte die Rueckkehr).
    $r2 = eb_regeln(array('netz' => -5000, 'erzeugung' => 6000, 'alter_s' => 120),
                    $cfg, array('drossel_w' => 6000, 'lade_soll_w' => 0), 1000);
    $pruef('Notfall hebt das Ladesoll nicht an', $r2['lade_soll_w'], 0);
    $r = eb_regeln(array('netz' => null, 'erzeugung' => 6000, 'alter_s' => -1),
                   $cfg, array('drossel_w' => 6000), 1000);
    $pruef('nie ein Messwert: Notfall', $r['anlass'], 'kein_messwert');

    // ---- Derselbe Zaehlerwert wie im letzten Durchlauf (seit 0.9.44) ----
    $pruef('Stempel gleich: wiederholt', eb_messung_wiederholt(1000.2, 1000.0) ? 1 : 0, 1);
    $pruef('Stempel neu: nicht wiederholt', eb_messung_wiederholt(1005.0, 1000.0) ? 1 : 0, 0);
    $pruef('Stempel unbekannt: nicht wiederholt', eb_messung_wiederholt(1000.0, 0) ? 1 : 0, 0);
    $rw = eb_regeln(array('netz' => -1500, 'erzeugung' => null, 'alter_s' => 10, 'wiederholt' => 1),
                   $cfg, array('drossel_w' => 4500), 1000);
    $pruef('wiederholter Wert: Grenze bleibt', $rw['drossel_w'], 4500);
    $pruef('wiederholter Wert: Anlass', $rw['anlass'], 'messwert_wiederholt');
    $rw = eb_regeln(array('netz' => -1500, 'erzeugung' => null, 'alter_s' => 120, 'wiederholt' => 1),
                   $cfg, array('drossel_w' => 4500), 1000);
    $pruef('wiederholter Wert ueber notfall_s: Notfall greift', $rw['anlass'], 'messwert_alt');
    /* Die Fristen laufen ueber einen wiederholten Wert hinweg weiter: Takt 5 s,
     * der Zaehler liefert nur in jedem zweiten Durchlauf etwas Neues. */
    $fz = array('drossel_w' => 5000, 'lade_soll_w' => 0);
    $fc = array_merge($cfg, array('speicher_extern' => 1, 'extern_wirkung_s' => 60));
    for ($i = 0; $i <= 12; $i++) {
        $fr = eb_regeln(array('netz' => -1500, 'erzeugung' => 5000, 'soc' => 40, 'lade_ist' => 0, 'alter_s' => 3,
                              'aufnahme_w' => 2000, 'wiederholt' => $i % 2), $fc, $fz, 1000 + 5 * $i);
        $fz = array_merge($fz, array('drossel_w' => $fr['drossel_w'], 'ext_seit' => $fr['ext_seit'],
                                     'ext_sperre_bis' => $fr['ext_sperre_bis']));
    }
    $pruef('extern: Wartezeit laeuft ueber wiederholte Werte ab', $fr['anlass'], 'extern_abgelaufen');
    $fr = eb_regeln(array('netz' => -1500, 'alter_s' => 3, 'wiederholt' => 1), $cfg,
                    array('drossel_w' => 5000, 'lade_soll_w' => 1000, 'sp_probe_seit' => 990, 'sp_probe_lade' => 300), 1000);
    $pruef('wiederholter Wert: Speicherprobe laeuft weiter', $fr['sp_probe_seit'], 990);
    $pruef('wiederholter Wert: mit ihrer Ausgangsleistung', $fr['sp_probe_lade'], 300);
    // Ohne Zaehlerwert ist der Ueberschuss UNBEKANNT, nicht null.
    $pruef('ohne Zaehlerwert bleibt der Ueberschuss unbekannt',
           $r['ueberschuss_w'] === null ? 'null' : 'zahl', 'null');
    // Der Notfall darf die Grenze nur SENKEN, nie anheben.
    $r = eb_regeln(array('netz' => -5000, 'erzeugung' => 6000, 'alter_s' => 120),
                   array_merge($cfg, array('notfall_w' => 9999)),
                   array('drossel_w' => 1500), 1000);
    $pruef('Notfall hebt eine Drosselung nicht auf', $r['drossel_w'], 1500);

    // ---- Regelfaelle ----
    $r = eb_regeln(array('netz' => -20, 'erzeugung' => 3000, 'alter_s' => 3),
                   $cfg, array('drossel_w' => 3000), 1000);
    $pruef('im Totband: nichts tun', $r['tat'], EB_NICHTS);

    // 2000 W hinaus, Speicher nimmt alles - kein Ertrag geht verloren.
    $r = eb_regeln(array('netz' => -2000, 'erzeugung' => 5000, 'soc' => 40, 'lade_ist' => 0, 'alter_s' => 3),
                   $cfg, array('drossel_w' => 5000, 'lade_soll_w' => 0), 1000);
    $pruef('Speicher zuerst: Tat', $r['tat'], EB_SPEICHER);
    $pruef('Speicher zuerst: Ladesoll', $r['lade_soll_w'], 2000);
    $pruef('Speicher zuerst: nicht gedrosselt', $r['drossel_w'], 5000);

    // 5000 W hinaus, Speicher kann nur 3000 - der Rest muss abgeregelt werden.
    $r = eb_regeln(array('netz' => -5000, 'erzeugung' => 7000, 'soc' => 40, 'lade_ist' => 0, 'alter_s' => 3),
                   $cfg, array('drossel_w' => 7000, 'lade_soll_w' => 0), 1000);
    $pruef('Speicher voll ausgereizt: Ladesoll', $r['lade_soll_w'], 3000);
    $pruef('Rest wird gedrosselt', $r['drossel_w'], 5000);
    $pruef('Anlass nennt beides', $r['anlass'], 'speicher_voll_drossel');

    /* Der Deckel: das Ladesoll darf die eingetragene Hoechstleistung nicht
     * ueberschreiten, auch nicht ueber viele Durchlaeufe. Bis 0.9.4 wuchs es
     * je Takt weiter - gemessen 12000 W an einem 3-kW-Speicher. */
    $zust = array('drossel_w' => 9000, 'lade_soll_w' => 0);
    for ($i = 0; $i < 12; $i++) {
        $r = eb_regeln(array('netz' => -9000, 'erzeugung' => 9000, 'soc' => 40,
                             'lade_ist' => 0, 'alter_s' => 3), $cfg, $zust, 1000);
        $zust['lade_soll_w'] = $r['lade_soll_w'];
        $zust['sp_probe_seit'] = $r['sp_probe_seit'];
        $zust['sp_probe_lade'] = $r['sp_probe_lade'];
    }
    $pruef('Ladesoll laeuft nicht davon', $zust['lade_soll_w'], 3000);

    /* Und der Grund, warum der Deckel INNEN sitzt und nicht nur am Ausgang:
     * gutgeschrieben werden darf nur, was der Speicher wirklich mehr nimmt.
     * Ohne den inneren Deckel gilt der ganze Ueberschuss als untergebracht,
     * und die uebrigen 1500 W gehen weiter ins Netz - waehrend die Anzeige
     * ein sauber gedeckeltes Ladesoll zeigt. */
    $r = eb_regeln(array('netz' => -2000, 'erzeugung' => 5000, 'soc' => 40,
                         'lade_ist' => 0, 'alter_s' => 3),
                   $cfg, array('drossel_w' => 5000, 'lade_soll_w' => 2500), 1000);
    $pruef('am Deckel wird der Rest abgeregelt', $r['tat'], EB_DROSSEL);
    $pruef('am Deckel bleibt das Ladesoll stehen', $r['lade_soll_w'], 3000);

    /* Der Speicher folgt nicht: nach der Wartezeit wird abgeregelt, statt
     * weiter auf ihn zu hoffen. Das ist der Fall, in dem die Anlage bis
     * 0.9.4 dauerhaft weiterspeiste. */
    /* Der Fall ist so gewaehlt, dass ein FOLGSAMER Speicher den ganzen
     * Ueberschuss aufnaehme. Nur dann sagt die Pruefzeile etwas ueber die
     * Probe aus; sonst waere ohnehin abgeregelt worden. */
    $sp_zust = array('drossel_w' => 5000, 'lade_soll_w' => 1000,
                     'sp_probe_seit' => 1000, 'sp_probe_lade' => 0);
    $sp_mess = array('netz' => -1500, 'erzeugung' => 5000, 'soc' => 40,
                     'lade_ist' => 0, 'alter_s' => 3);
    $r = eb_regeln($sp_mess, $cfg, $sp_zust, 1030);   // Wartezeit abgelaufen
    $pruef('Speicher folgt nicht: es wird gedrosselt', $r['tat'], EB_DROSSEL);
    $pruef('Speicher folgt nicht: Anlass', $r['anlass'], 'speicher_folgt_nicht');
    $pruef('Speicher folgt nicht: Grenze faellt', $r['drossel_w'], 3500);
    $r = eb_regeln($sp_mess, $cfg, $sp_zust, 1010);   // Wartezeit laeuft noch
    $pruef('Wartezeit laeuft: der Speicher bekommt den Ueberschuss', $r['tat'], EB_SPEICHER);
    $pruef('Wartezeit laeuft: nicht gedrosselt', $r['drossel_w'], 5000);

    // Speicher voll: sofort abregeln, ohne Umweg.
    $r = eb_regeln(array('netz' => -1500, 'erzeugung' => 4000, 'soc' => 100, 'lade_ist' => 0, 'alter_s' => 3),
                   $cfg, array('drossel_w' => 4000, 'lade_soll_w' => 0), 1000);
    $pruef('voller Speicher: gedrosselt', $r['tat'], EB_DROSSEL);
    $pruef('voller Speicher: Grenze', $r['drossel_w'], 2500);

    // Ohne Speicher-Vorrang wird sofort gedrosselt.
    $r = eb_regeln(array('netz' => -2000, 'erzeugung' => 5000, 'soc' => 40, 'lade_ist' => 0, 'alter_s' => 3),
                   array_merge($cfg, array('speicher_zuerst' => 0)),
                   array('drossel_w' => 5000, 'lade_soll_w' => 0), 1000);
    $pruef('ohne Speicher-Vorrang: gedrosselt', $r['tat'], EB_DROSSEL);

    // Die Untergrenze wird eingehalten.
    $r = eb_regeln(array('netz' => -9000, 'erzeugung' => 9000, 'soc' => 100, 'alter_s' => 3),
                   array_merge($cfg, array('drossel_min_w' => 1000, 'rampe_ab_w' => 99000)),
                   array('drossel_w' => 9000), 1000);
    $pruef('Untergrenze wird nicht unterschritten', $r['drossel_w'], 1000);

    // Freigabe: Bezug aus dem Netz, Drosselung darf zurueck.
    $r = eb_regeln(array('netz' => 1000, 'erzeugung' => 2000, 'soc' => 60, 'alter_s' => 3),
                   $cfg, array('drossel_w' => 2000, 'lade_soll_w' => 0), 1000);
    $pruef('Freigabe: Tat', $r['tat'], EB_FREIGABE);
    $pruef('Freigabe nur in Rampenschritten', $r['drossel_w'], 2300);

    /* Bezug aus dem Netz, WAEHREND der Speicher laedt: dann laedt der
     * Speicher aus dem Netz. Das muss zuerst aufhoeren - vor jeder
     * Freigabe. Ohne diese Reihenfolge kauft die Anlage Strom, um ihn
     * einzulagern, und meldet dabei ordnungsgemaesse Regelung. */
    $r = eb_regeln(array('netz' => 800, 'erzeugung' => 4000, 'soc' => 60, 'alter_s' => 3),
                   $cfg, array('drossel_w' => 4000, 'lade_soll_w' => 2000), 1000);
    $pruef('Bezug bei ladendem Speicher: weniger laden', $r['anlass'], 'weniger_laden');
    $pruef('Ladesoll faellt um den Bezug', $r['lade_soll_w'], 1200);
    $pruef('Drosselung bleibt vorerst', $r['drossel_w'], 4000);

    // Reicht das Zuruecknehmen nicht aus, wird zusaetzlich freigegeben.
    $r = eb_regeln(array('netz' => 2500, 'erzeugung' => 4000, 'soc' => 60, 'alter_s' => 3),
                   $cfg, array('drossel_w' => 4000, 'lade_soll_w' => 500), 1000);
    $pruef('erst Laden herunter, dann Freigabe', $r['anlass'], 'weniger_laden_freigabe');
    $pruef('Ladesoll auf null', $r['lade_soll_w'], 0);
    $pruef('danach Freigabe in Rampenschritten', $r['drossel_w'], 4300);

    // 70-Prozent-Regelung: 3000 W hinaus sind erlaubt, nichts zu tun.
    $r = eb_regeln(array('netz' => -3000, 'erzeugung' => 6000, 'soc' => 60, 'alter_s' => 3),
                   array_merge($cfg, array('ziel_w' => 4200)),
                   array('drossel_w' => 6000), 1000);
    $pruef('70-Prozent: 3000 W hinaus sind erlaubt', $r['tat'], EB_FREIGABE);
    $r = eb_regeln(array('netz' => -5000, 'erzeugung' => 6000, 'soc' => 100, 'alter_s' => 3),
                   array_merge($cfg, array('ziel_w' => 4200)),
                   array('drossel_w' => 6000), 1000);
    $pruef('70-Prozent: 5000 W hinaus sind zu viel', $r['drossel_w'], 5200);

    // ---- Ohne Erzeugungsmessung ----
    /* Fehlt die Erzeugungsquelle, tritt die zuletzt gestellte Grenze an ihre
     * Stelle. Bis 0.9.4 wurde 0 angenommen; die Regelung fuhr sich dann bei
     * einem Wert weit unter dem Moeglichen fest. Haus zieht 400 W mehr, als
     * die Anlage bei ihrer Grenze von 600 W liefert -> es MUSS freigegeben
     * werden. */
    $ohne = array_merge($cfg, array('speicher_zuerst' => 0));
    $r = eb_regeln(array('netz' => 400, 'erzeugung' => null, 'soc' => 100, 'alter_s' => 3),
                   $ohne, array('drossel_w' => 600, 'lade_soll_w' => 0), 1000);
    $pruef('ohne Erzeugungsmessung: als Ersatz gekennzeichnet', $r['erzeugung_ersatz'], 1);
    $pruef('ohne Erzeugungsmessung: es wird freigegeben', $r['tat'], EB_FREIGABE);
    $pruef('ohne Erzeugungsmessung: Grenze steigt', $r['drossel_w'], 900);
    $r = eb_regeln(array('netz' => 400, 'erzeugung' => 4000, 'soc' => 100, 'alter_s' => 3),
                   $ohne, array('drossel_w' => 600, 'lade_soll_w' => 0), 1000);
    $pruef('mit Erzeugungsmessung: nicht als Ersatz gekennzeichnet', $r['erzeugung_ersatz'], 0);

    // ---- Anlagenobergrenze ----
    /* Nach dem Ausschalten steht der Freigabewert im Zustand. Ohne Deckel
     * rampte die Regelung von 100000 W herunter und stellte dabei 98000 W. */
    $r = eb_regeln(array('netz' => -500, 'erzeugung' => 4000, 'soc' => 100, 'alter_s' => 3),
                   array_merge($ohne, array('anlage_max_w' => 8000)),
                   array('drossel_w' => 100000, 'lade_soll_w' => 0), 1000);
    $pruef('Anlagenobergrenze deckelt die Grenze', $r['drossel_w'], 8000);
    $r = eb_regeln(array('netz' => -500, 'erzeugung' => 4000, 'soc' => 100, 'alter_s' => 3),
                   $ohne, array('drossel_w' => 100000, 'lade_soll_w' => 0), 1000);
    $pruef('ohne eingetragene Spitzen kein Deckel', $r['drossel_w'], 98000);
    /* Am Deckel ist nichts freizugeben. Bis Kern 1.4.0 verglich der
     * Freigabezweig den UNGEDECKELTEN Rampenwert mit dem alten: bei
     * Netzbezug und Grenze auf der Anlagenleistung hiess es in jedem Takt
     * FREIGABE, und der Dienst stellte jedes Stellglied erneut auf
     * denselben Wert. Der letzte Schritt an den Deckel bleibt eine
     * Freigabe - er hebt die Grenze wirklich. */
    $deckel = array_merge($ohne, array('anlage_max_w' => 5000));
    $r = eb_regeln(array('netz' => 2000, 'erzeugung' => null, 'soc' => 100, 'alter_s' => 3),
                   $deckel, array('drossel_w' => 5000, 'lade_soll_w' => 0), 1000);
    $pruef('am Deckel und Netzbezug: keine Freigabe', $r['tat'], EB_NICHTS);
    $pruef('am Deckel und Netzbezug: die Grenze bleibt', $r['drossel_w'], 5000);
    $r = eb_regeln(array('netz' => 2000, 'erzeugung' => null, 'soc' => 100, 'alter_s' => 3),
                   $deckel, array('drossel_w' => 4900, 'lade_soll_w' => 0), 1000);
    $pruef('der letzte Schritt an den Deckel ist eine Freigabe', $r['tat'], EB_FREIGABE);
    $pruef('und endet auf dem Deckel', $r['drossel_w'], 5000);

    // ---- Aufteilen ----
    $st = function ($anteil, $spitze) { return array('anteil' => $anteil, 'spitze_w' => $spitze); };
    $summe = function ($a) { return array_sum($a); };

    $a = eb_aufteilen(4000, array(1 => $st(0, 0), 2 => $st(0, 0)));
    $pruef('ohne Anteile: gleichmaessig (1)', $a[1], 2000);
    $pruef('ohne Anteile: gleichmaessig (2)', $a[2], 2000);

    $a = eb_aufteilen(5000, array(1 => $st(60, 0), 2 => $st(40, 0)));
    $pruef('60 Prozent', $a[1], 3000);
    $pruef('40 Prozent', $a[2], 2000);

    /* Der Fall, an dem die erste Fassung gescheitert ist: das anteilig
     * groessere Geraet stoesst an seine Spitze. Der Rest MUSS zum anderen
     * wandern, sonst regelt die Anlage dauerhaft zu scharf ab. */
    $a = eb_aufteilen(5200, array(1 => $st(60, 1600), 2 => $st(40, 5000)));
    $pruef('gedeckeltes Geraet bleibt auf seiner Spitze', $a[1], 1600);
    $pruef('der Rest wandert zum anderen', $a[2], 3600);
    $pruef('nichts geht verloren', $summe($a), 5200);

    // Beide gedeckelt: dann bleibt etwas uebrig - und das ist ehrlich so.
    $a = eb_aufteilen(9000, array(1 => $st(50, 1600), 2 => $st(50, 2000)));
    $pruef('beide am Anschlag (1)', $a[1], 1600);
    $pruef('beide am Anschlag (2)', $a[2], 2000);
    $pruef('mehr als die Anlage kann bleibt liegen', $summe($a), 3600);

    /* Anteil 0 heisst nichts, sobald ein anderes Geraet einen Anteil hat -
     * auch dann, wenn dieses an seiner Spitze steht. Bis 0.9.4 fielen dem
     * Geraet mit Anteil 0 hier 3400 W zu. */
    $a = eb_aufteilen(5000, array(1 => $st(100, 1600), 2 => $st(0, 0)));
    $pruef('Anteil 0 bekommt nichts', $a[2], 0);
    $pruef('das andere bleibt auf seiner Spitze', $a[1], 1600);
    $pruef('der Rest bleibt liegen statt falsch zu landen', $summe($a), 1600);

    // Drei Geraete, krumme Zahl: es darf kein Watt verschwinden.
    $a = eb_aufteilen(1000, array(1 => $st(1, 0), 2 => $st(1, 0), 3 => $st(1, 0)));
    $pruef('krumme Teilung verliert nichts', $summe($a), 1000);

    $pruef('Grenze 0 verteilt 0', $summe(eb_aufteilen(0, array(1 => $st(50, 0), 2 => $st(50, 0)))), 0);
    $pruef('ohne Stellglieder leere Liste', count(eb_aufteilen(5000, array())), 0);

    // Luecken in den Platznummern sind erlaubt und aendern nichts.
    $a = eb_aufteilen(5000, array(2 => $st(60, 0), 4 => $st(40, 0)));
    $pruef('Luecke in den Platznummern: Platz 2', $a[2], 3000);
    $pruef('Luecke in den Platznummern: Platz 4', $a[4], 2000);

    // ---- Wirkung ----
    /* Alle drei Werte sind Einspeisungen. 6000 W hinaus bei 0 erlaubt heisst:
     * es muessen mindestens 1800 W verschwinden. */
    $pruef('Wartezeit laeuft noch', eb_wirkung(6000, 6000, 0, 15, 5), 0);
    $pruef('Wirkung eingetreten', eb_wirkung(6000, 100, 0, 15, 20), 1);
    $pruef('keine Wirkung trotz Quittung', eb_wirkung(6000, 5950, 0, 15, 20), -1);
    $pruef('kleine Einspeisung, kleine Wirkung genuegt', eb_wirkung(300, 150, 0, 15, 20), 1);
    /* Der Fall, an dem die alte Fassung scheiterte: dort stand an dritter
     * Stelle die Erzeugungsgrenze. 3000 W hinaus gegen 4000 W Grenze ergaben
     * eine Schwelle von 100 W, und ein Rueckgang um 120 W galt als Erfolg.
     * Gegen die erlaubte Einspeisung sind 900 W noetig. */
    $pruef('Schwelle haengt an der erlaubten Einspeisung', eb_wirkung(3000, 2880, 0, 15, 20), -1);
    // Bei einer 70-Prozent-Regelung ist das Ziel nicht null.
    $pruef('70-Prozent: Rueckgang auf das Erlaubte genuegt', eb_wirkung(6000, 4200, 4200, 15, 20), 1);

    // ---- SunSpec: Adresse zerlegen ----
    $a = eb_sunspec_zerlegen('192.0.2.31:502/1/40000/120');
    $pruef('SunSpec Adresse vollstaendig: Host', $a['host'], '192.0.2.31');
    $pruef('SunSpec Adresse vollstaendig: Port', $a['port'], 502);
    $pruef('SunSpec Adresse vollstaendig: Basis', $a['basis'], 40000);
    $pruef('SunSpec Adresse vollstaendig: Rueckfall', $a['rueckfall_s'], 120);
    $a = eb_sunspec_zerlegen('192.0.2.31/1');
    $pruef('SunSpec ohne Port: 502', $a['port'], 502);
    $pruef('SunSpec ohne Basis: 40000', $a['basis'], 40000);
    $pruef('SunSpec ohne Rueckfall: 0', $a['rueckfall_s'], 0);
    $pruef('SunSpec Rueckfall ueber 28800 abgewiesen',
           eb_sunspec_zerlegen('192.0.2.1/1/40000/28801'), null);
    $pruef('SunSpec Geraeteadresse ueber 247 abgewiesen',
           eb_sunspec_zerlegen('192.0.2.1/248'), null);
    $pruef('SunSpec Leerstring abgewiesen', eb_sunspec_zerlegen(''), null);
    $pruef('SunSpec: das Lesemuster ist KEINE Stelladresse',
           eb_sunspec_zerlegen('192.0.2.1:502/1/52/float32/4'), null);

    // ---- SunSpec: Wattgrenze in den Rohwert ----
    /* Der am 19.08.2026 gemessene Faktor ist -2, also Prozent mal hundert. */
    list($roh, $anl) = eb_sunspec_roh(5000, 10000, -2);
    $pruef('50 Prozent bei Faktor -2 sind 5000', $roh, 5000);
    list($roh, $anl) = eb_sunspec_roh(10000, 10000, -2);
    $pruef('volle Leistung ist 10000', $roh, 10000);
    list($roh, $anl) = eb_sunspec_roh(0, 10000, -2);
    $pruef('null Watt sind null', $roh, 0);
    /* Der Fall, der die Anlage abschalten wuerde, wenn man dem Beispiel im
     * Handbuch glaubte: 30 Prozent sind 3000, nicht 30. */
    list($roh, $anl) = eb_sunspec_roh(3000, 10000, -2);
    $pruef('30 Prozent sind 3000 und nicht 30', $roh, 3000);
    list($roh, $anl) = eb_sunspec_roh(3000, 10000, 0);
    $pruef('bei Faktor 0 waeren 30 Prozent die 30', $roh, 30);
    list($roh, $anl) = eb_sunspec_roh(20000, 10000, -2);
    $pruef('mehr als die Nennleistung wird auf 100 Prozent gedeckelt', $roh, 10000);
    list($roh, $anl) = eb_sunspec_roh(-500, 10000, -2);
    $pruef('negative Grenze wird auf null gedeckelt', $roh, 0);
    list($roh, $anl) = eb_sunspec_roh(5000, 0, -2);
    $pruef('ohne Spitzenleistung wird nicht gestellt', $anl, 'ohne_spitzenleistung');
    list($roh, $anl) = eb_sunspec_roh(5000, 10000, -9);
    $pruef('unglaubhafter Faktor wird nicht gestellt', $anl, 'faktor_unglaubhaft');
    list($roh, $anl) = eb_sunspec_roh(5000, 10000, -4);
    $pruef('Faktor -4 ergaebe 500000 und wird abgewiesen', $anl, 'rohwert_ausserhalb');

    // ---- SunSpec: wie oft aufgefrischt wird ----
    $pruef('Rueckfall 120 bei Takt 5: alle 60 s', eb_sunspec_auffrischen_s(120, 5), 60);
    $pruef('kein Rueckfall: nichts aufzufrischen', eb_sunspec_auffrischen_s(0, 5), 0);
    $pruef('Rueckfall kuerzer als der Takt: hoechstens im Takt',
           eb_sunspec_auffrischen_s(4, 5), 5);

    // ---- Erzeugung aus mehreren Quellen ----
    $g = function ($w, $a) { return array($w, $a, 'gut'); };
    $aus = array(null, -1.0, 'aus');
    list($s, $a, $an) = eb_erzeugung_summe(array($g(1371, 0.0), $g(-642, 0.0)));
    $pruef('zwei Wechselrichter werden addiert', $s, 729);
    $pruef('und die Summe gilt als gut', $an, 'gut');
    list($s, $a, $an) = eb_erzeugung_summe(array($g(1000, 4.0), $g(500, 17.0)));
    $pruef('das Alter ist das groesste der Teilalter', $a, 17.0);
    list($s, $a, $an) = eb_erzeugung_summe(array($g(1000, 0.0), $aus));
    $pruef('eine nicht eingetragene Quelle zaehlt nicht', $s, 1000);
    $pruef('und macht die Summe nicht ungueltig', $an, 'gut');
    list($s, $a, $an) = eb_erzeugung_summe(array($aus, $g(1371, 0.0)));
    $pruef('nur die zweite eingetragen: sie allein', $s, 1371);
    /* Der Kern dieser Sache: eine Teilsumme waere zu klein und wuerde zu
     * scharf drosseln. Also gibt es keine Teilsumme. */
    list($s, $a, $an) = eb_erzeugung_summe(array($g(1371, 0.0), array(null, -1.0, 'modbus_unerreichbar')));
    $pruef('faellt ein Summand aus, ist die Summe unbekannt', $s, null);
    $pruef('und der Anlass nennt die zweite Quelle', $an, 'quelle2_modbus_unerreichbar');
    list($s, $a, $an) = eb_erzeugung_summe(array(array(null, -1.0, 'zu_alt'), $g(500, 0.0)));
    $pruef('faellt die erste aus, ebenso', $s, null);
    $pruef('und der Anlass bleibt unveraendert', $an, 'zu_alt');
    list($s, $a, $an) = eb_erzeugung_summe(array($aus, $aus));
    $pruef('gar keine Quelle: unbekannt', $s, null);
    $pruef('und der Anlass ist aus', $an, 'aus');
    list($s, $a, $an) = eb_erzeugung_summe(array($g(0, 0.0), $g(0, 0.0)));
    $pruef('zweimal null ist eine gueltige Summe', $an, 'gut');
    /* Drei Quellen - seit 0.9.8 sind es drei Felder, und die Rechnung
     * nimmt beliebig viele entgegen. Eine vierte waere eine Zeile in
     * eb_quellenfelder() und kaeme hier ohne Aenderung an. */
    list($s, $a, $an) = eb_erzeugung_summe(array($g(1400, 0.0), $g(1800, 0.0), $g(900, 0.0)));
    $pruef('drei Wechselrichter werden addiert', $s, 4100);
    list($s, $a, $an) = eb_erzeugung_summe(array($g(1400, 0.0), $g(1800, 0.0), $aus));
    $pruef('die dritte darf leer bleiben', $s, 3200);
    list($s, $a, $an) = eb_erzeugung_summe(array($g(1400, 0.0), $g(1800, 0.0),
                                                 array(null, -1.0, 'modbus_unerreichbar')));
    $pruef('faellt die dritte aus, ist alles unbekannt', $s, null);
    $pruef('und der Anlass nennt die dritte', $an, 'quelle3_modbus_unerreichbar');
    list($s, $a, $an) = eb_erzeugung_summe(array($aus, $aus, $g(700, 0.0)));
    $pruef('nur die dritte eingetragen: sie allein', $s, 700);
    list($s, $a, $an) = eb_erzeugung_summe(array($g(100, 2.0), $g(200, 40.0), $g(300, 9.0)));
    $pruef('das Alter bleibt das groesste von dreien', $a, 40.0);

    /* ---- Das Wirkungsfenster ----
     * Der Anlass ist B7 vom 04.09.2026: bis 0.9.17 wurde das Fenster in
     * JEDEM Takt neu gestartet, solange tat auf DROSSEL stand. vergangen_s
     * blieb damit 0, und die erste Zeile hier zeigt, warum das die
     * Pruefung stilllegte - sie gibt naemlich zu Recht 0 zurueck. Die
     * uebrigen Zeilen belegen, dass sie mit einem stehenden Fenster
     * urteilt. */
    $pruef('unterhalb der Wartezeit gibt es kein Urteil',
           eb_wirkung(3000.0, 3000.0, 0.0, 20.0, 0.0), 0);
    $pruef('genau auf der Wartezeit wird geurteilt',
           eb_wirkung(3000.0, 3000.0, 0.0, 20.0, 20.0), -1);
    $pruef('Einspeisung unveraendert: keine Wirkung',
           eb_wirkung(3000.0, 2990.0, 0.0, 20.0, 25.0), -1);
    $pruef('Einspeisung deutlich gefallen: gewirkt',
           eb_wirkung(3000.0, 1000.0, 0.0, 20.0, 25.0), 1);
    $pruef('knapp unter der Schwelle: keine Wirkung',
           eb_wirkung(3000.0, 2200.0, 0.0, 20.0, 25.0), -1);
    $pruef('knapp darueber: gewirkt',
           eb_wirkung(3000.0, 2000.0, 0.0, 20.0, 25.0), 1);
    /* Die Mindestschwelle traegt auch, wenn das Ziel schon erreicht ist:
     * 30 % von (3000 - 3000) waeren 0, dann gilt der Mindestwert. */
    $pruef('bei erreichtem Ziel gilt die Mindestschwelle',
           eb_wirkung(3000.0, 2950.0, 3000.0, 20.0, 25.0), -1);
    $pruef('und sie wird auch bedient',
           eb_wirkung(3000.0, 2890.0, 3000.0, 20.0, 25.0), 1);

    // ---- Speicher extern gefuehrt (Energie-1 C3) ----
    /* Loxone meldet ueber haus/energie/aufnahme_w, wie viel seine Speicher
     * noch aufnehmen. Die Bremse wartet hoechstens extern_wirkung_s, stellt
     * selbst keinen Speicher, und ohne frischen Wert regelt sie wie bisher. */
    $ext = array_merge($cfg, array('speicher_extern' => 1, 'extern_wirkung_s' => 60));
    $em = array('netz' => -1500, 'erzeugung' => 5000, 'soc' => 40, 'lade_ist' => 0, 'alter_s' => 3,
                'aufnahme_w' => 2000);
    $r = eb_regeln($em, $ext, array('drossel_w' => 5000, 'lade_soll_w' => 0), 1000);
    $pruef('extern: Loxone meldet Aufnahme - nicht gedrosselt', $r['tat'], EB_NICHTS);
    $pruef('extern: die Grenze bleibt stehen', $r['drossel_w'], 5000);
    $pruef('extern: Anlass', $r['anlass'], 'extern_wartet');
    $pruef('extern: die Wartezeit laeuft ab jetzt', $r['ext_seit'], 1000);
    $pruef('extern: die Bremse stellt keinen Speicher', $r['lade_soll_w'], 0);
    $r = eb_regeln($em, $ext, array('drossel_w' => 5000, 'ext_seit' => 1000), 1059);
    $pruef('extern: nach 59 s wird weiter gewartet', $r['tat'], EB_NICHTS);
    $pruef('extern: und die Wartezeit nicht neu gestartet', $r['ext_seit'], 1000);
    $r = eb_regeln($em, $ext, array('drossel_w' => 5000, 'ext_seit' => 1000), 1060);
    $pruef('extern: nach der Wartezeit wird gedrosselt', $r['drossel_w'], 3500);
    $pruef('extern: Anlass nach der Wartezeit', $r['anlass'], 'extern_abgelaufen');
    $pruef('extern: zehn Wartezeiten wird nicht mehr gewartet', $r['ext_sperre_bis'], 1660);
    $r = eb_regeln($em, $ext, array('drossel_w' => 5000, 'ext_sperre_bis' => 1660), 1300);
    $pruef('extern: waehrend der Sperre wird sofort gedrosselt', $r['drossel_w'], 3500);
    $r0 = eb_regeln(array_merge($em, array('aufnahme_w' => 0)),
                    array_merge($cfg, array('speicher_zuerst' => 0)), array('drossel_w' => 5000), 1000);
    $r = eb_regeln(array_merge($em, array('aufnahme_w' => 0)), $ext, array('drossel_w' => 5000), 1000);
    $pruef('extern: Aufnahme 0 - gedrosselt wie ohne Betriebsart', $r['drossel_w'], $r0['drossel_w']);
    $pruef('extern: Aufnahme 0 - Anlass wie bisher', $r['anlass'], 'drosseln');
    $r = eb_regeln(array_merge($em, array('aufnahme_w' => null)), $ext, array('drossel_w' => 5000), 1000);
    $pruef('extern: ohne frischen Wert gedrosselt wie bisher', $r['drossel_w'], $r0['drossel_w']);
    $pruef('extern: ohne frischen Wert sagt es das Urteil', $r['extern'], 'ohne_wert');
    $r = eb_regeln(array_merge($em, array('netz' => -2000, 'aufnahme_w' => 500)), $ext,
                   array('drossel_w' => 5000), 1000);
    $pruef('extern: nur die gemeldete Aufnahme wird abgewartet', $r['drossel_w'], 3500);
    $pruef('extern: Anlass Teildrosselung', $r['anlass'], 'extern_teil_drossel');
    $r = eb_regeln(array_merge($em, array('netz' => -20)), $ext, array('drossel_w' => 5000, 'ext_seit' => 1000), 1030);
    $pruef('extern: im Totband endet die Folge', $r['ext_seit'], 0);
    $r = eb_regeln(array_merge($em, array('alter_s' => 120)), $ext, array('drossel_w' => 5000), 1000);
    $pruef('extern: der Totmann bleibt der Totmann', $r['notfall'], 1);
    $r = eb_regeln($em, $ext, array('drossel_w' => 5000, 'lade_soll_w' => 2000), 1000);
    $pruef('extern: ein altes Ladesoll wird nicht weitergefuehrt', $r['lade_soll_w'], 0);
    /* Ohne die Betriebsart: dieselbe Rueckgabe wie vor C3, auch wenn ein
     * Wert aus Loxone daliegt. */
    $ra = eb_regeln($em, $cfg, array('drossel_w' => 5000, 'lade_soll_w' => 0), 1000);
    $rb = eb_regeln(array_diff_key($em, array('aufnahme_w' => 1)), $cfg,
                    array('drossel_w' => 5000, 'lade_soll_w' => 0), 1000);
    $pruef('ohne Betriebsart: aufnahme_w aendert nichts', json_encode($ra), json_encode($rb));
    $pruef('ohne Betriebsart: keine neuen Felder', isset($ra['ext_seit']) ? 'da' : 'fehlt', 'fehlt');

    if ($ausgabe) {
        echo sprintf("\nEinspeisebremse-Kern %s: %d Faelle geprueft, %d Fehlschlaege.\n",
                     EB_KERN, $n, $f);
    }
    return array($n, $f);
}

/* Nur beim direkten Aufruf. Wird die Datei eingebunden, passiert nichts. */
if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === realpath(__FILE__)) {
    list($n, $f) = eb_selbsttest(true);
    exit($f === 0 ? 0 : 1);
}
