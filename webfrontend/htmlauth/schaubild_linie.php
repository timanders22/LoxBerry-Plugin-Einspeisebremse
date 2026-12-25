<?php
/** Schaubild der Linie: was gezeigt und bedient wird. Zeichnen, Pruefen und Senden macht schaubild.php. */
if (!function_exists('eb_config')) {
    $eb_bild_ort = basename(dirname(__DIR__)) === 'plugins' ? dirname(__DIR__, 3) . '/html/plugins/' . basename(__DIR__) : dirname(__DIR__) . '/html';
    require_once $eb_bild_ort . '/eb_lib.php';
}
if (PHP_SAPI !== 'cli' && realpath((string) $_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) { http_response_code(403); exit; }

if (!function_exists('eb_schaubild')) {

function eb_schaubild_adresse($frage, array $c)
{
    return trim((string) $c['aktionstoken']) === '' ? '' : eb_endpunkt() . '?token=' . rawurlencode((string) $c['aktionstoken']) . '&' . $frage;
}

/** Was die Regel mit den zuletzt gemessenen Werten entschiede; rechnet nur. */
function eb_schaubild_probe(array $s, array $c)
{
    $k = function ($n, $sonst) use ($s) { return isset($s[$n]) ? $s[$n] : $sonst; };
    $alter = $k('netz_alter', null);
    $mess = array('netz' => $k('netz', null), 'erzeugung' => $k('erzeugung', null), 'soc' => $k('soc', -1), 'lade_ist' => $k('lade_ist', 0), 'alter_s' => $alter === null ? -1 : $alter + max(0, time() - (int) $k('zeit', 0)));
    if (!empty($c['speicher_extern'])) { $mess['aufnahme_w'] = $k('aufnahme_anlass', '') === 'gut' ? $k('aufnahme_w', null) : null; }
    $c['ziel_w'] = eb_ziel_w($c);
    $c['anlage_max_w'] = $k('anlage_max_w', 0);
    $zust = array();
    foreach (array('drossel_w', 'lade_soll_w', 'sp_probe_seit', 'sp_probe_lade', 'sp_sperre_bis', 'ext_seit', 'ext_sperre_bis') as $n) { $zust[$n] = $k($n, 0); }
    return eb_regeln($mess, $c, $zust, microtime(true));
}

function eb_schaubild()
{
    $L = eb_schaubild_linie();
    $c = eb_config(false);
    $s = eb_stand();
    $zahl = function ($k) use ($s) { return isset($s[$k]) && is_numeric($s[$k]) ? $s[$k] + 0 : null; };
    $watt = function ($w) use ($L) { return schaubild_mit($w === null ? null : round($w), array('einheit' => 'W'), $L); };
    $stand = isset($s['zeit']) && (int) $s['zeit'] > 0 ? (int) $s['zeit'] : null;
    $stufe = (int) $c['stufe'];
    $feld = array('ziel_w', 'ziel1_w', 'ziel2_w')[$stufe];
    $ziel = eb_ziel_w($c);
    $netz = $zahl('netz');
    $erz = $zahl('erzeugung');
    $lade = $zahl('lade_ist');
    $soc = $zahl('soc');
    $ges = $zahl('anlage_max_w');
    $grenze = $zahl('drossel_w');
    $soll = $zahl('lade_soll_w');

    $knoten = array(
        array('id' => 'netz', 'name' => eb_t('BILD.NETZ'), 'platz' => array(14, 76), 'symbol' => 'netz', 'wert' => $netz === null ? null : abs($netz), 'einheit' => 'W', 'unter' => $netz === null || abs($netz) < 5 ? '' : eb_t($netz > 0 ? 'BILD.BEZUG' : 'BILD.EINSPEISUNG'),
            'art' => $netz !== null && -$netz > $ziel + (int) $c['totband_w'] ? 'warn' : ''),
        array('id' => 'haus', 'name' => eb_t('BILD.HAUS'), 'platz' => array(50, 76), 'symbol' => 'haus', 'wert' => $netz === null || $erz === null ? null : max(0, $netz + $erz - (float) $lade), 'einheit' => 'W', 'unter' => eb_t('BILD.BERECHNET')));
    $kanten = array(array('von' => 'netz', 'nach' => 'haus', 'wert' => $netz, 'einheit' => 'W'));
    if ($erz !== null) {
        $knoten[] = array('id' => 'pv', 'name' => eb_t('BILD.PV'), 'platz' => array(50, 20), 'symbol' => 'sonne', 'wert' => $erz, 'einheit' => 'W');
        $kanten[] = array('von' => 'pv', 'nach' => 'haus', 'wert' => $erz, 'einheit' => 'W');
    }
    if ($soc !== null || $lade !== null) {
        $knoten[] = array('id' => 'speicher', 'name' => eb_t('BILD.SPEICHER'), 'platz' => array(86, 76), 'symbol' => 'speicher', 'wert' => $soc !== null ? $soc : $lade, 'einheit' => $soc !== null ? '%' : 'W', 'unter' => $lade === null ? '' : sprintf(eb_t('BILD.LAEDT'), $watt($lade)));
        $kanten[] = array('von' => 'haus', 'nach' => 'speicher', 'wert' => $lade, 'einheit' => 'W');
    }

    $aus = $netz === null ? null : max(0, -$netz);
    $ringe = array();
    if ($stand !== null) {
        $ringe[] = array('name' => eb_t('BILD.EINSPEISUNG'), 'wert' => $aus, 'einheit' => 'W', 'min' => 0, 'max' => max(500, 1.5 * $ziel, 1.2 * (float) $aus), 'unter' => $netz !== null && $netz > 0 ? sprintf(eb_t('BILD.BEZIEHT'), $watt($netz)) : '',
            'art' => $aus === null ? 'grau' : ($aus > $ziel + (int) $c['totband_w'] ? 'warn' : 'gut'), 'marken' => array(array('name' => eb_t('BILD.ERLAUBT'), 'wert' => $ziel)));
        if ($ges > 0 && $grenze !== null) {
            $ringe[] = array('name' => eb_t('BILD.GRENZE'), 'wert' => $grenze, 'einheit' => 'W', 'min' => 0, 'max' => $ges, 'unter' => sprintf(eb_t('BILD.VON'), $watt($ges)), 'art' => $grenze < $ges ? 'warn' : 'gut',
                'marken' => (int) $c['drossel_min_w'] > 0 ? array(array('name' => eb_t('BILD.MINDEST'), 'wert' => (int) $c['drossel_min_w'])) : array());
        }
        if ((int) $c['lade_max_w'] > 0 && $soll !== null && empty($c['speicher_extern'])) {
            $ringe[] = array('name' => eb_t('BILD.LADESOLL'), 'wert' => $soll, 'einheit' => 'W', 'min' => 0, 'max' => (int) $c['lade_max_w'], 'unter' => $lade === null ? '' : sprintf(eb_t('BILD.LAEDT'), $watt($lade)), 'art' => 'plan', 'marken' => array());
        }
    }

    $p1 = array();
    $p2 = array();
    $p3 = array();
    $v = eb_verlauf();
    foreach (isset($v['punkte']) && is_array($v['punkte']) ? $v['punkte'] : array() as $p) {
        if (!is_array($p) || !isset($p[0])) { continue; }
        $p1[] = array((int) $p[0], isset($p[1]) ? -$p[1] : null);
        $p2[] = array((int) $p[0], isset($p[2]) ? $p[2] + 0 : null);
        $p3[] = array((int) $p[0], isset($p[3]) ? $p[3] + 0 : null);
    }

    $an = !empty($c['ein']);
    $karten = array(array('name' => eb_t('BILD.REGELUNG'), 'text' => eb_t($an ? 'BILD.EIN' : 'BILD.AUS'), 'lage' => $an ? 'an' : 'aus', 'werte' => array(array(eb_t('BILD.STUFE'), (string) $stufe), array(eb_t('BILD.ERLAUBT'), $watt($ziel))), 'regler' => array('einschalten', 'ausschalten', 'stufe')));
    if ($stand !== null) {
        $r = eb_schaubild_probe($s, $c);
        $tat = array(EB_NICHTS => 'NICHTS', EB_SPEICHER => 'SPEICHER', EB_DROSSEL => 'DROSSEL', EB_FREIGABE => 'FREIGABE');
        $karten[] = array('name' => eb_t('BILD.PROBE'), 'text' => eb_klartext('TAT.' . $tat[$r['tat']]), 'lage' => $r['tat'] === EB_DROSSEL ? 'warn' : ($r['tat'] === EB_NICHTS ? 'aus' : 'an'),
            'werte' => array(array(eb_t('BILD.ANLASS'), eb_klartext('ANLASS.' . strtoupper($r['anlass']))), array(eb_t('BILD.GRENZE'), $watt($r['drossel_w'])), array(eb_t('BILD.LADESOLL'), $watt($r['lade_soll_w']))));
    }

    $regler = array(
        array('id' => 'einschalten', 'name' => eb_t('BILD.R_EIN'), 'befehl' => 'einschalten', 'rueckmeldung' => false, 'frage' => eb_t('BILD.F_EIN'), 'http' => eb_schaubild_adresse('aktion=ein&wert=1', $c)),
        array('id' => 'ausschalten', 'name' => eb_t('BILD.R_AUS'), 'befehl' => 'ausschalten', 'rueckmeldung' => false, 'frage' => eb_t('BILD.F_AUS'), 'http' => eb_schaubild_adresse('aktion=ein&wert=0', $c)),
        array('id' => 'stufe', 'name' => eb_t('BILD.STUFE'), 'befehl' => 'stufe', 'wert' => $stufe, 'hilfe' => sprintf(eb_t('BILD.H_STUFE'), $watt($c['ziel_w']), $watt($c['ziel1_w']), $watt($c['ziel2_w'])), 'frage' => eb_t('BILD.F_STUFE'),
            'http' => eb_schaubild_adresse('aktion=stufe&wert={w}', $c)));
    $oben = max(1000, 2 * max((int) $c['ziel_w'], (int) $c['ziel1_w'], (int) $c['ziel2_w']), (float) $ges);
    foreach (array('ziel_w', 'ziel1_w', 'ziel2_w') as $i => $k) {
        $regler[] = array('id' => $k, 'name' => sprintf(eb_t('BILD.R_ZIEL'), $i), 'einstellung' => true, 'art' => 'ganz', 'min' => 0, 'max' => $oben, 'schritt' => 10, 'einheit' => 'W', 'wert' => (int) $c[$k]);
    }
    $regler[] = array('id' => 'totband_w', 'name' => eb_t('BILD.TOTBAND'), 'einstellung' => true, 'art' => 'ganz', 'min' => 0, 'max' => max(500, (int) $c['totband_w']), 'schritt' => 5, 'einheit' => 'W', 'wert' => (int) $c['totband_w'], 'hilfe' => eb_t('BILD.H_TOTBAND'));

    return array('stand' => $stand, 'alt_ab' => max(60, 3 * (int) $c['takt']), 'hinweis' => $an ? '' : eb_t('BILD.M_AUS'), 'regler' => $regler, 'teile' => array(
        array('art' => 'fluss', 'id' => 'fluss', 'titel' => eb_t('BILD.T_FLUSS'), 'text' => eb_t('BILD.X_FLUSS'), 'leer' => eb_t('BILD.LEER'), 'schwelle' => 5, 'knoten' => $stand === null ? array() : $knoten, 'kanten' => $kanten),
        array('art' => 'ring', 'id' => 'waage', 'titel' => eb_t('BILD.T_RING'), 'ringe' => $ringe, 'leer' => eb_t('BILD.LEER')),
        array('art' => 'verlauf', 'id' => 'netzpunkt', 'titel' => eb_t('BILD.T_NETZ'), 'text' => eb_t('BILD.X_NETZ'), 'einheit' => 'W', 'leer' => eb_t(empty($c['verlauf_ein']) ? 'BILD.LEER_VERLAUF_AUS' : 'BILD.LEER_VERLAUF'), 'reihen' => $p1 ? array(array('name' => eb_t('BILD.EINSPEISUNG'), 'punkte' => $p1)) : array(),
            'linien' => array(array('name' => eb_t('BILD.ERLAUBT'), 'wert' => $ziel, 'art' => 'warn', 'regler' => $feld)),
            'baender' => (int) $c['totband_w'] > 0 ? array(array('von' => $ziel - (int) $c['totband_w'], 'bis' => $ziel + (int) $c['totband_w'], 'name' => '', 'art' => 'plan')) : array()),
        array('art' => 'verlauf', 'id' => 'stellwerte', 'titel' => eb_t('BILD.T_STELL'), 'text' => eb_t('BILD.X_STELL'), 'einheit' => 'W', 'min' => 0, 'leer' => eb_t(empty($c['verlauf_ein']) ? 'BILD.LEER_VERLAUF_AUS' : 'BILD.LEER_VERLAUF'),
            'reihen' => $p2 ? array(array('name' => eb_t('BILD.GRENZE'), 'punkte' => $p2), array('name' => eb_t('BILD.LADESOLL'), 'punkte' => $p3)) : array()),
        array('art' => 'karten', 'id' => 'regelung', 'titel' => eb_t('BILD.T_REGELUNG'), 'karten' => $karten)));
}

function eb_schaubild_speichern($block)
{
    return eb_config_feld_setzen('schaubild', $block) ? true : eb_klartext('FEHLER.SPEICHERN');
}

function eb_schaubild_einstellen($id, $wert)
{
    if (!in_array($id, array('ziel_w', 'ziel1_w', 'ziel2_w', 'totband_w'), true)) { return eb_klartext('FEHLER.SPEICHERN'); }
    $g = eb_wert_pruefen($id, $wert);
    if ($g !== '') { return sprintf(eb_klartext('EINST.SICH_WERT'), $id, $g); }
    $c = eb_config(false);
    $c[$id] = (int) $wert;
    $m = empty($c['ein']) ? array() : eb_maengel_sperren(eb_maengel($c));
    if ($m) { return implode(' ', array_map('eb_klartext', $m)); }
    if (!eb_config_feld_setzen($id, (int) $wert)) { return eb_klartext('FEHLER.SPEICHERN'); }
    eb_log('Schaubild: ' . $id . ' auf ' . (int) $wert . ' W gestellt.');
    return true;
}

function eb_schaubild_befehle()
{
    $f = eb_bruecke_datei();
    if ($f === '') { return array(); }
    $z = require dirname($f) . '/befehle_zuordnung.php';
    foreach (array('einschalten' => array('ein', '1'), 'ausschalten' => array('ein', '0'), 'stufe' => array('stufe', null)) as $b => $x) {
        $z['befehle'][$b]['tun'] = function ($w, $t) use ($x) { return eb_befehl_bruecke(eb_befehl_ausfuehren($x[0], $x[1] === null ? (string) $w : $x[1], 'web')); };
    }
    return $z;
}

function eb_schaubild_sperre($befehl, $wert)
{
    if ($befehl !== 'einschalten') { return ''; }
    return implode(' ', array_map('eb_klartext', eb_maengel_sperren(eb_maengel(eb_config(false)))));
}

function eb_schaubild_linie()
{
    return array(
        't' => 'eb_t',
        'titel' => 'Einspeisebremse',
        'bild' => 'eb_schaubild',
        'cfg' => function () { return eb_config(false); },
        'speichern' => 'eb_schaubild_speichern',
        'einstellen' => 'eb_schaubild_einstellen',
        'befehle' => 'eb_schaubild_befehle',
        'sperre' => 'eb_schaubild_sperre',
    );
}

}
return eb_schaubild_linie();
