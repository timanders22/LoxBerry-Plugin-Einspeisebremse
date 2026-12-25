# Einspeisebremse

**Null- oder begrenzte Einspeisung für mehrere Wechselrichter und Hybrid-Speicher.**
Misst am Netzzähler, füllt erst den Speicher, regelt erst dann ab.

Version 0.9.54 · LoxBerry ab 3.0 · PHP 7.4 und 8.x

---

## Neu in 0.9.54

- **Neuer Reiter „Schaubild“:** Er zeigt den Energiefluss, die Einspeisung am Netzpunkt mit der erlaubten Grenze und dem Totband, die Stellwerte der letzten zwei Stunden und was die Bremse mit den letzten Messwerten täte. Die erlaubte Einspeisung lässt sich als Linie ziehen, die Regelung ein- und ausschalten und die Zielstufe wählen; das Schalten ist ab Werk aus. Ein Probelauf nennt vorher, was geschähe und was es aufhielte, und die Seite führt die letzten 20 Befehle auf.
- Der Endpunkt gibt bei einem absichtlich falsch aufgebauten Aufruf der Selbstprüfung keine PHP-Meldung mehr aus.
- Der gelbe Kasten über den Reitern zeigt bei ungültigen Angaben zur Sprachausgabe jetzt den Stand, der wirklich gilt (die Ansage ist aus).
- Der gelbe Kasten und *Einstellungen zurückspielen* nennen jetzt den Grund, aus dem eine Angabe zur Sprachausgabe nicht gilt.
- Das Entfernungsskript und das Dienstskript erkennen das LoxBerry-Verzeichnis nur noch an, wenn darin `config/system/general.json` liegt.
- Beschriftungen sind mit ihrem Eingabefeld verbunden: Ein Klick auf den Text setzt den Cursor in das Feld, und ein Vorleseprogramm nennt es.
- Kommt ein Eingabewert als Liste statt als Text, antwortet das Plugin mit „400“ und einer Erklärung statt mit einer PHP-Meldung.
- Reiter *Test*: Ist ein Eintrag der Sprachausgabe ungültig, nennt die Prüfzeile ihn samt Grund. Bisher stand dort nur, dass die Ansage aus ist.

## Neu in 0.9.53

- Gemeinsames Sprachmodul 1.5.1 (Beitrag von Liver64, AWM-Abfuhr PR #4): Ist das Plugin Sonos4Lox auf demselben LoxBerry installiert und sind dort Zonen eingerichtet, wird die Sonos-Zone (Sprachausgabe und weitere Ausgabeziele) aus einer Liste gewählt statt von Hand eingetippt. Ohne Sonos4Lox bleibt das Eingabefeld. Ein gespeicherter Zonenname, den Sonos4Lox nicht mehr kennt, bleibt erhalten und wählbar.
- In der Oberfläche fehlte an einzelnen Stellen das Leerzeichen zwischen zwei Angaben, weil PHP den Zeilenumbruch hinter `?>` verschluckt (etwa „Zustandaus“ statt „Zustand aus“); berichtigt.

## Neu in 0.9.51

- **Themen-Präfix auf einem gemeinsamen Bereich (Entscheidung des Hausherrn 23.11.2026 „Nur gemeinsame Bereiche“):** Ein MQTT-Präfix, das einer der gemeinsamen Bereiche unter `haus/` ist oder darin beginnt (`haus/<bereich>` bzw. `haus/<bereich>/…` für abfahrt, abfuhr, alarm, ansage, anwesenheit, energie, fahrzeug, kalender, klima, pv, raumklima, sonne, speicher, strompreis, szene, tag, tuer, usv, wetter), weisen Speichern im Reiter *MQTT* und das Zurückspielen einer Sicherung jetzt mit Namen ab: Dort liefern die Plugins einander Zustände ohne eigenes Präfix. `haus` allein und andere Präfixe unter `haus/` (etwa `haus/fenster`) bleiben erlaubt; Groß und Klein zählen wie bei MQTT. Ist ein solches Präfix schon gespeichert, ändert sich am Betrieb nichts – das Plugin sendet weiter darunter, nennt es einmal im Protokoll, und der Reiter *Test* zeigt die Zeile „Liegt das Themen-Präfix außerhalb der gemeinsamen Bereiche unter haus/?“ rot. Liste und Texte kommen aus dem gemeinsamen Modul `haus_bereiche.php`.
- **Gespeicherte Einstellungen, die beim Laden nicht gelten (Entscheidung des Hausherrn 23./24.11.2026, Regeln/05 „Lade-Beanstandungen“):** Trägt die Konfigurationsdatei einen ungültigen Wert, regelt das Plugin weiter mit einem Wert in seinen Grenzen, sagt es aber jetzt. Ein gelber Kasten über den Reitern nennt jetzt jedes Feld mit gespeichertem und verwendetem Wert, die Selbstprüfung im Reiter *Test* zeigt die Zeile „Gelten die gespeicherten Einstellungen beim Laden so, wie sie gespeichert sind?“ rot, und das Protokoll nennt die Namen einmal je Änderung. Bis 0.9.50 geschah das still, und das Vervollständigen schrieb die bereinigte Konfiguration in die Datei – eine ungültige Art eines Stellglieds oder einer Messquelle wurde dabei dauerhaft „aus“. Das Vervollständigen trägt nur noch fehlende Einstellungen nach und lässt die gespeicherten Werte stehen. Speichern behält bei einem genannten Feld, das Sie nicht ändern, den gespeicherten Wert, und die angezeigten Werte übernimmt nur der Knopf „Angezeigte Werte übernehmen“ mit gesetztem Haken. Token und Zugangsdaten erscheinen in keiner Meldung mit ihrem Wert, das Protokoll nennt keinen Wert. Gemeinsames Sicherungsmodul 1.3.0.
- **Statusmeldungen an SignalBot (Auftrag des Hausherrn 23.11.2026):** Im Reiter *Einstellungen* steht unter den Sprachansagen der neue Block „Meldungen an SignalBot“, ab Werk aus. Eingeschaltet schickt das Plugin dieselben Anlässe, die es ansagen kann – je Anlass eigener Haken, auch ohne eingerichtete Ansage – als Nachricht über MQTT an das Plugin SignalBot (Thema `haus/meldung/<ordner>`, nie retained; SignalBot ab 0.9.44 mit „Meldungen unter haus/meldung annehmen“ und diesem Ordner unter „Meldungen anderer Plugins annehmen von“). Dieselbe Meldung frühestens wieder nach der eingestellten Sperre (Vorgabe 60 Minuten), „wieder da“ nur nach einer gemeldeten Störung, höchstens 10 Nachrichten je Stunde, darüber eine Sammelzeile; die Nachtruhe stellt SignalBot. Ein Text, der wie ein Zugangsdatum aussieht, geht nicht hinaus. Der Knopf „Testmeldung senden“ prüft den Weg mit Quittung, die Zeile darunter nennt die letzte. Gemeinsames Modul `meldung.php`, Texte im Abschnitt `[SIGNALMELDUNG]`.

## Neu in 0.9.50

- Gemeinsames Sprachmodul 1.5.0 (Entscheidung des Hausherrn 22.11.2026): Die Nachtruhe der Ansagen kann an Nicht-Schultagen (Samstag, Sonntag, Feiertage, Ferien) später enden. Neues Feld „Nachtruhe an Nicht-Schultagen bis“ bei „Wann gesprochen wird“, ab Werk leer: Dann gilt die Zeit, die im Plugin Ferien und Feiertage eingestellt ist (MQTT-Thema `haus/ansage/nachtruhe_frei_bis`); ohne sie endet die Nachtruhe wie an Schultagen. Ob heute ein Schultag ist, sagt `haus/kalender/heute/frei` (nur bei `haus/kalender/datum` = heute); ohne diese Aussage zählen nur Samstag und Sonntag. Dringende Ansagen übergehen die Nachtruhe wie bisher. Ohne Vorgabe und ohne eigene Zeit ändert sich nichts.
- Reiter Test: neue Zeile zum Ende der Nachtruhe an Nicht-Schultagen (Quelle der Zeit, Art des heutigen Tages).
- Aufgeräumt: Ein dritter Suchort für die Sprachdateien, der nie traf, ist entfallen; die Suche ist sonst unverändert.

## Neu in 0.9.49

- Die Kopfzeile zeigt jetzt die installierte Fassung, einheitlich in allen Plugins.

## Neu in 0.9.48

- **Behoben – Takt lief während des Updates:** Während einer Aktualisierung ruht jetzt der Minutentakt, bevor irgendetwas angelegt wird. Bis 0.9.47 lief er in der Lücke zwischen dem Löschen der alten Fassung und `postinstall.sh` und legte im Datenordner `befehle/` neu an. Ist die Marke eine Stunde oder älter, liegt sie in der Zukunft oder enthält sie keine Unixzeit, gilt sie nicht, damit eine abgebrochene Aktualisierung den Takt nicht dauerhaft stilllegt. Alle Plugins dieser Reihe fragen die Marke mit demselben Block ab. Es wirkt schon beim Update auf diese Fassung, denn der Installer legt die Takte der neuen Fassung vor der Lücke an, und das `preupgrade.sh` der neuen Fassung legt die Marke an. Gemessen in einer Nachstellung des Update-Ablaufs auf dem Arbeitsrechner (WSL); am Gerät nicht gemessen.
- **Geändert – Befehlsbrücke 1.0.3:** Während einer Aktualisierung legen Wächter und Start der Befehlsbrücke nichts mehr an. Bis 1.0.2 entstanden in der Lücke `befehle/`, die Optionsdateien und die Sperrdatei, bevor die Marke den Start abwies. Gemessen in einer Nachstellung auf dem Arbeitsrechner (WSL); am Gerät nicht gemessen.
- **Gemeinsames Sprachmodul 1.4.4:** Das Modul bringt einen gemeinsamen Weg mit, die Einstellungen der Sprachausgabe in der Konfiguration zu prüfen: unbekannte Einträge verwerfen, jeden ungültigen Eintrag einzeln nennen und alles mit denselben Sätzen melden. Dieses Plugin ruft diesen Weg nicht auf; an seinem Verhalten ändert sich dadurch nichts. Gemessen auf dem Arbeitsrechner: Abschrift byte-gleich mit der Stammfassung 1.4.4, Abschnitt [ANSAGE] der Sprachdateien um die drei Sätze dieses Wegs ergänzt und gleich der Textdatei 1.4.4 (317 Schlüssel), Syntax unter PHP 7.4 und 8.4; am Gerät nicht gemessen.

## Neu in 0.9.47

- **Einstellungen sichern und zurückspielen mit dem gemeinsamen Sicherungsmodul 1.2.11 statt 1.2.9:** Neu in 1.2.10 ist, dass ein leerer Wert auch in einem Teil der Sicherung, der nur aus einem einzelnen Wert besteht (etwa einem Zugangsschlüssel in einer eigenen Datei), einen gesetzten Wert nicht mehr überschreibt; er bleibt stehen und wird in der Meldung genannt. Dieses Plugin führt keinen solchen Teil; an seinem Verhalten ändert sich dadurch nichts. Gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4 (3 Vorfassungen zurückgespielt). Am Gerät nicht gemessen.
- **Sicherungsmodul 1.2.11:** Wandelt ein Plugin beim Zurückspielen eine Sicherung aus einer Textdatei um, sagt die Meldung das jetzt mit einem gemeinsamen Satz, und Mängel darin werden in allen Plugins mit denselben Bezeichnungen genannt. Dieses Plugin wandelt keine Textdateien um; an seinem Verhalten ändert sich dadurch nichts. Gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4. Am Gerät nicht gemessen.

## Neu in 0.9.46

- **Verhalten geändert – Einstellungen sichern und zurückspielen mit dem gemeinsamen Sicherungsmodul 1.2.9 statt 1.2.2:**
  - Eine Sicherungsdatei, die ein Editor mit einer unsichtbaren Markierung am Anfang (UTF-8-BOM) gespeichert hat, wird jetzt gelesen wie ohne sie. Bis 0.9.45 wurde sie als nicht lesbare Sicherung abgewiesen.
  - Einträge der geltenden Einstellungen, die diese Fassung nicht kennt (etwa aus einer Bearbeitung von Hand), fallen beim Zurückspielen weiter weg, werden jetzt aber mit ihrem Namen genannt, nie mit ihrem Wert. Bis 0.9.45 fielen sie still weg.
  - Jede unbekannte Einstellung wird in der Meldung genau einmal genannt.
  - Die übrigen Neuerungen der Modulfassungen bis 1.2.9 betreffen Fähigkeiten, die dieses Plugin nicht nutzt; an ihm ändert sich dadurch nichts.
- **Knopf „Dokumentation“:** `plugin.cfg` nennt jetzt `WEBSITE=` mit diesem Repository; LoxBerry übernimmt die Adresse bei der Installation und zeigt sie in der Plugin-Verwaltung als Knopf.
- Sicherungen der früheren Fassungen werden weiter angenommen wie bisher; gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4, der über einen Webserver die echten Knöpfe drückt und 3 Vorfassungen zurückspielt. Am Gerät nicht gemessen.

## Neu in 0.9.45

- **Verhalten geändert – Einstellungen sichern und zurückspielen nach der gemeinsamen Vorlage:** Die Knöpfe „Einstellungen sichern“ und „Einstellungen zurückspielen“ arbeiten jetzt mit demselben Sicherungsmodul (1.2.2) wie die übrigen Plugins dieser Reihe.
  - Das Kennzeichen `einspeisebremse` steht seit 0.9.18 im Kopf jeder Sicherung, wurde aber bis 0.9.44 nicht gelesen. Jetzt wird eine Datei eines anderen Plugins und eine Datei ohne Kennzeichen als Ganzes abgewiesen. Der Kopf trägt dazu die Fassung (`_fassung`). Sicherungen von 0.9.15 bis 0.9.17 hatten keinen Kopf und werden abgewiesen (bis 0.9.44 angenommen).
  - Eine Einstellung, die diese Fassung nicht kennt, wird nicht übernommen und mit ihrem Namen gemeldet, nie mit ihrem Wert – oben in der Datei, in den Blöcken (Sprachansagen, Quellen, Speicher-Stellglied) und in den Stellgliedern. Die übrigen Einstellungen werden zurückgespielt. Bisher wies ein unbekannter Name die ganze Datei ab.
  - Ein leerer Wert in der Sicherung überschreibt keinen bestehenden; der bisherige Wert bleibt, und die Meldung nennt den Namen. Bisher galt das nur für das Aktionstoken.
  - Fehlt einer Sicherung eine Einstellung, die ihre Fassung noch nicht kannte, behält diese ihren geltenden Wert, und die Meldung nennt sie – jetzt auch die Sprachansagen, die bisher still den geltenden Wert behielten.
- **Verhalten geändert – Zurückspielen nur mit Haken:** Zwischen dem Feld für die Sicherungsdatei und dem Knopf „Einstellungen zurückspielen“ steht ein Haken „Ja, die geltenden Einstellungen durch die Sicherung ersetzen“, ab Werk aus. Ohne ihn wird die Datei nicht gelesen und nichts geändert, und die Meldung sagt es. Haken, Text und die Prüfung der hochgeladenen Datei (über das Formular gekommen, höchstens 256 KB) kommen aus dem gemeinsamen Sicherungsmodul und sind in allen Plugins dieser Reihe gleich.
- Unverändert: Eine Datei mit einem unzulässigen Wert ändert gar nichts, alle Beanstandungen werden genannt. Eine Sicherung, die die Regelung mit einem Mangel einschaltet, der das Einschalten sperrt, wird nicht zurückgespielt. Das Aktionstoken gehört in die Datei, die Sprechtoken nicht; eine Datei mit Sprechtoken wird abgewiesen. Die Zweitschrift zieht mit, die Abo-Datei folgt dem zurückgespielten Präfix, und die Meldung sagt, wann der Dienst mit den zurückgespielten Einstellungen arbeitet.
- Am Gerät nicht gemessen. Gemessen wurde mit einem Prüfstand unter PHP 7.4 und 8.4 auf dem Arbeitsrechner, der über einen Webserver die echten Knöpfe drückt, mit den Sicherungen aller 30 Vorfassungen von 0.9.15 bis 0.9.44.

## Neu in 0.9.44

Pflegefassung aus der Nachtprüfung vom 12.11.2026. Ziele, Stellwege, MQTT-Themen und Loxone-Namen bleiben, wie sie sind.

- **Fehler behoben: Bei ausbleibendem Zählerwert wurde immer tiefer abgeregelt.** Liefert der Netzzähler einmal nichts, rechnet die Bremse bis *Notfall nach* mit dem letzten guten Wert weiter. Bis 0.9.43 zog sie dabei in jedem Durchlauf denselben Überschuss erneut ab – am Prüfstand gemessen mit −1500 W, Takt 5 s, Grenze 6000 W: 4500, 3000, 1500, 0 W, obwohl 4500 W richtig waren. Auf einem Hybrid heißt eine zu tiefe Grenze Netzbezug. Dasselbe traf einen MQTT-Zähler, der seltener sendet als der Takt. Jetzt bleibt alles, wie es ist, bis ein neuer Zählerwert kommt (Anlass *messwert_wiederholt*, „seit dem letzten Durchlauf kam kein neuer Zählerwert“). Nach *Notfall nach* greift wie bisher der Notwert.
- **Fehler behoben: 65535 und −32768 galten als Messwert.** Bei SunSpec sind das die Marken für „nicht unterstützt“. Eine Modbus-Quelle der Art `uint16` mit 65535 oder `int16` mit −32768 liefert jetzt keinen Wert (Anlass `modbus_nicht_unterstuetzt`). Bisher wurde daraus etwa ein Ladestand von 655 % (der Speicher galt als voll) oder am Netz eine Einspeisung von 32 kW.
- **Fehler behoben: Zurückspielen nahm Stellglieder an Plätzen an, die die Oberfläche nicht zeigt.** Eine Sicherung mit einem Stellglied unter einem anderen Schlüssel als 0 bis 3 wird jetzt abgewiesen.
- **Texte berichtigt:** Beim Anhalten des Dienstes hieß es „Die zuletzt gestellte Grenze bleibt bestehen“. Bei einem SunSpec-Stellglied mit Rückfall (RvrtTms) gilt das nur bis zum Ablauf des Rückfalls; danach gibt der Wechselrichter von selbst frei. Protokoll, Dienstskript und Oberfläche sagen das jetzt.

## Neu in 0.9.43

- Gemeinsames Sprachmodul 1.4.3: Als LoxBerry-Wurzel aus `LBHOMEDIR` gilt für die Sprachausgabe nur noch ein Ordner mit `config/plugins`, `data/plugins` und `config/system/general.json`; bis 1.4.2 genügte `config/system`, und ein Prüfstand oder Rest mit diesem Ordner wurde wie ein LoxBerry gelesen. Auf einem LoxBerry ändert sich nichts.

## Neu in 0.9.42

- Gemeinsames Sprachmodul 1.4.2: Wird eine Ansage bewusst nicht gesprochen (gerade eben schon gesagt, gesperrt oder Ruhezeit), steht das im Protokoll jetzt so – und nicht mehr als Fehler.

## Neu in 0.9.41

- **Update:** Scheitert die Sicherung oder die Marke, bricht das Update ab und die bisherige Fassung bleibt.
- **Sprechtoken:** Ein von Hand eingetragenes Alexa- oder Google-Token wird nicht mehr vom Token des Nachbar-Plugins überschrieben.
- **Formular:** Ein beanstandeter Tafel- oder HomePod-Name bleibt zur Korrektur im Feld stehen.

## Neu in 0.9.40

- Vor einem Download wird jeder offene Ausgabepuffer geleert: PHP-Warnungen oder Reste landen nicht mehr in der heruntergeladenen Datei.

## Neu in 0.9.39

**Ab dieser Fassung sind die Sprachansagen ab Werk an, auch nach einem Update, wenn Sie die Ausgabeart nie gespeichert haben.** Eine gespeicherte Einstellung bleibt, wie sie ist, auch „aus“. **Ausschalten:** Reiter *Einstellungen*, Abschnitt *Sprachansagen*, Ausgabeart **„aus“** wählen und speichern; das bleibt auch nach jedem weiteren Update aus.

* **Was angesagt wird:** bei eingeschalteter Regelung: seit zwei Minuten kein Zählerwert, die Anlage läuft auf der Notfallgrenze, und wieder geregelt (nur nach einer angesagten Störung). Nichts davon ist dringend, nachts schweigt es: Die Notfallgrenze hält die Anlage selbst.
* **Wohin:** ab Werk zugleich Loxone Music Server (braucht seine Adresse), Google-Lautsprecher über Chromecast4lox (braucht dort ein Standardgerät oder hier den Namen) und Amazon Echo über Alexa-NG. Ein Ziel, das nicht bereitsteht, wird ohne Fehler übergangen; der Abschnitt *Sprachansagen* sagt, was ihm fehlt. Das Sprechtoken der beiden Plugins müssen Sie nicht abschreiben: Es wird übernommen, in der Konfiguration gespeichert und nachgezogen; ein von Hand eingetragenes bleibt.
* **Wann nicht:** Nachtruhe 22 bis 7 Uhr (einstellbar, wird nicht nachgeholt; Dringendes spricht trotzdem), dieselbe Ansage höchstens einmal in 30 Minuten (einstellbar) und solange Loxone das retained MQTT-Thema `haus/ansage/ruhe` auf 1 setzt (das gilt auch für Dringendes). Die Testansage spricht immer. Ausgabeart, Ziele und Regeln reisen in der Sicherung mit, das Sprechtoken nie.
* **Der Dienst wartet nicht auf Lautsprecher:** Gesprochen wird in einem eigenen Vorgang.


## Neu in 0.9.38

Pflegefassung der Nachtwelle (29.10.2026), ohne neue Funktion und ohne Änderung an Regelung, Werten oder Befehlen:

* **Befehlsbrücke 1.0.2** (gemeinsame Stammfassung, bisher 1.0.0): die Vorlage „Einspeisebremse MQTT-Befehle“ kommt
  wie die Ausfuhren der Loxone Config mit Windows-Zeilenenden (CRLF); Titel, Adresse und Befehle sind unverändert, ein
  Neuimport ist nicht nötig. `stop` legt als root nichts mehr an, `befehle_start.log` wird gekappt, der Befehlsordner
  ist nur für das Plugin lesbar (0700).
* **Reiter Test, neue Zeile „Gateway V2: sind alle Datenpunkte der Hakenliste angehakt?“** Unter MQTT-Gateway V2
  liest das Plugin `config/system/subscriptions.json` und nennt jeden Datenpunkt der Hakenliste (Reiter *Einbindung in
  Loxone*, Schritt 2), der dort nicht angehakt ist, und jeden, bei dem „Noncached“ nicht stimmt. Unter Gateway V1 und
  bei ausgeschalteter MQTT-Veröffentlichung heißt die Zeile „trifft nicht zu“.
* **Noncached:** Die Hakenliste hat eine Spalte *Noncached*. Nötig ist es für `status/ok` und `status/befehle`: beide
  kommen meist mit gleichem Wert, und Gateway V2 unterdrückt einen gleichen Wert – ohne den Haken fehlten sie nach
  einem Neustart des Miniservers. Bis 0.9.37 stand dort „kein Thema braucht Noncached“.

## Neu in 0.9.37

Werte und Befehle über MQTT – der Weg des [LoxBerry-Plugins Musterprojekts](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt).
Der Weg über HTTP (Vorlagen, Wortzeichen, Endpunkt) wirkt unverändert weiter.

* **Befehle über MQTT (Befehlsbrücke):** `einspeisebremse/befehl/einschalten` und `…/ausschalten` (je Puls 1)
  sowie `…/stufe` (0, 1 oder 2). Sie wirken nur mit zwei Haken im Reiter **MQTT**: „Befehle über MQTT
  annehmen“ und „Bremse über MQTT steuern“ – beide ab Werk aus. Geprüft wird wie über den Endpunkt: mit
  einem sperrenden Mangel kein Einschalten, nie ein Wattwert. Quittung auf `…/befehl/<name>/quittung`,
  Lebenszeichen `einspeisebremse/status/befehle`. Neuer Knopf „Vorlage MQTT-Befehle“.
* **Reiter Einbindung in Loxone:** MQTT zuerst – Gateway V1/V2 mit Hakenliste (17 Datenpunkte),
  Namenstabelle mit Kopierknopf statt Werte-Vorlage, Ausfallerkennung am Lebenszeichen `status/zaehler`
  (Tmc 180 s), Befehle; die Seite „Einspeisebremse“ der Baustein-Liste mit Virtuellen Eingängen und den
  Befehlen am Ausgang „LoxBerry MQTT-Gateway“. Der Weg über HTTP steht zugeklappt darunter.
* **−1 statt nichts:** `erzeugung` und `gestellt` senden ohne Wert −1 (MQTT und HTTP-Zeile, bisher nichts
  bzw. „-“), `messalter` über MQTT ebenso. `netz` und `ueberschuss` bleiben ohne Zählerwert ungesendet,
  weil −1 W ein echter Messwert wäre; `status/ok` = 0 sagt es. Die HTTP-Vorlage nimmt bei ERZEUGUNG und
  GESTELLT −1 an.
* **Broker-Kennwort nie mehr als Argument:** der Dienst übergibt Benutzer und Kennwort an `mosquitto_sub`
  und `mosquitto_pub` über eine Optionsdatei (0600) statt mit `-P` – es steht nicht mehr in der
  Prozessliste.
* Deinstallation: tut nichts, wenn LoxBerry sie für ein anderes Plugin aufruft (dessen Name ein Anfang von
  „einspeisebremse“ ist); sie hält zuerst die Befehlsbrücke an und entfernt die Optionsdateien mit den
  Zugangsdaten.
* Geprüft unter PHP 7.4, 8.4 und 8.5 mit Attrappen, nicht am Gerät.

## Neu in 0.9.36

Textnachzug zum Musterprojekt, Reiter **Einbindung in Loxone**, Seite „Einspeisebremse Speicher“: Ausgang heißt
jetzt ‚LoxBerry MQTT-Gateway‘ (Nr. 8 und 12, bisher „LoxBerry MQTT Haus“); das Bild der Seite ist erneuert.
Themen und Befehle sind unverändert, ebenso das Plugin und seine Vorlagen. Auch der Kasten der Seite nennt den neuen Ausgang.

## Neu in 0.9.35

Einbindung in Loxone: Eingang En der Analogwertvalidierung (#12 „Dienst steht“ auf der Seite
„Einspeisebremse“) nicht negieren (Hinweis und Bild). Config legt den Eingang negiert an; die Konstante 1
kam dann als 0 an, und ohne diese Korrektur löste die Ausfallmeldung nie aus. Wer die Seite schon gebaut
hat: im Eigenschaftsfenster der Analogwertvalidierung unter Parameter den Haken bei „En“ entfernen.
Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 0.9.34

Vollausstattung aus dem [LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt): Der Reiter „Einbindung in
Loxone“ zeigt zwei Baustein-Listen – Werte, Meldungen und Steuerung sowie Speicher extern geführt –
mit zwei Bildern und Schritt-für-Schritt-Anleitung, dazu der neue Knopf „Steuervorlage herunterladen“
(virtueller Ausgang mit den Befehlen Regelung ein, Regelung aus und Zielstufe).

## Neu in 0.9.33

Die Baustein-Liste im Reiter „Einbindung in Loxone“ ist die aus dem
[LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt) – mit einem Bild der Seite
„Einspeisebremse“, eine Zeile je Baustein.

## Neu in 0.9.32

Baustein-Listen in der Schreibweise des Leitungswerkzeugs.

* **Baustein-Listen (Reiter Einbindung in Loxone):** Die Spalte „Eingänge verbinden mit“ nennt die
  Eingänge der vier ODER der Sammelstörung ausdrücklich (`I1 = #3, I2 = #4` statt „#3, #4“), die
  Benachrichtigung `Ausgang der einzigen Quelle (#11)` statt „#11 — und nur #11“, und bei
  „Speicher extern geführt“ die Formel #3 `I1 = #1, I2 = #2`; der Satz „jeder weitere Speicher,
  den Loxone führt, wird dazugezählt“ steht jetzt in der Spalte Parameter hinter der Formel.
  Gleiche Bausteine, gleiche Verbindungen.
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 0.9.31

Kopf wie alle Hausplugins: Statusübersicht über den Reitern, Zusammenfassung oben im ersten Reiter.

* **Zusammenfassung** des Plugins in einem grünen Kasten oben im Reiter Einstellungen.
* Die Statuskacheln über den Reitern bleiben, wie sie sind.
* Nur Oberfläche; gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 0.9.30

Kennung an Plugin-Stellgliedern, Baustein-Liste nach A4 (Energie-1, Entscheidung 25).
Gemessen mit Attrappen für Stellglieder, Broker und Gateway unter PHP 7.4 und 8.5; das Regelverhalten über 20 000 Fälle unverändert. Nicht am Gerät.

* **Neue Einstellung „Kennung an Stellglieder anhängen, die ein LoxBerry-Plugin ansprechen“, ab Werk aus:** Eingeschaltet hängt die Einspeisebremse `&von=einspeisebremse` an HTTP-Stellglieder mit einer Plugin-Adresse. So erkennt etwa AnkerSolix oder Zendure, wer gerade schreibt. Geräte, MQTT, Modbus, SunSpec und Adressen mit eigenem `von=` bleiben unberührt. Ohne die Einstellung gehen die Adressen wortgleich wie bisher hinaus.
* **Reiter Test:** Er nennt die Stellglieder, die die Kennung tragen.
* **Baustein-Liste:** Die Sammelstörung läuft jetzt über eine Kette aus ODER mit je zwei Eingängen (#8 bis #11), die Benachrichtigung ist #12. Die Eingänge tragen den Titel aus der Vorlage.
* Alte Sicherungen werden weiter angenommen.

**In Loxone:** nichts zu tun; ein schon gebautes ODER mit mehr Eingängen wirkt gleich.

## Neu in 0.9.29

Energie-1 Teile C3–C5 (Verbesserungsliste `Pruefung-Durchgang-2026-09-29/VERBESSERUNGEN_OFFEN.md`, Entscheidung 25).
Gemessen am Regelkern (20 000 Zufallsfälle), am Dienst mit Broker-Attrappe unter PHP 7.4, 8.3 und 8.5; nicht am Wechselrichter.

* **Neue Betriebsart „Speicher extern geführt (Loxone)“, ab Werk aus:** Die Bremse
  wartet bis zur eingestellten Wartezeit (Vorgabe 60 s, 5–600 s) auf den Teil des
  Überschusses, den Loxone als Speicheraufnahme meldet
  (`haus/energie/aufnahme_w` und `haus/energie/aufnahme_ts`), und drosselt den
  Rest sofort. Sie stellt selbst keinen Speicher. Ohne frischen Wert regelt sie
  wie bisher, mit Hinweis im Protokoll und im Reiter Test. Bei ausgeschalteter
  Betriebsart ist das Regelverhalten unverändert.
* **Haus-Thema `haus/energie/netz_w` mit Zeitstempel** (ab Werk aus): der frisch
  gemessene Netzwert, höchstens alle 5 s, nie retained.
* **Baustein-Liste für Loxone** im Reiter „Einbindung in Loxone“ (Formeln für
  Speicher-Restaufnahme, Zeitstempel), dazu der Hinweis, für Überschussrechnungen
  `Site.P_PV` statt Register 40091 zu nehmen.
* Ein eingetragener Speicherweg an ein LoxBerry-Plugin trägt
  `&von=einspeisebremse` (Schreiber-Wache ab Marstek 1.1.19). Betriebsart
  „extern geführt“ zusammen mit einem eigenen Speicherweg wird beim Speichern
  beanstandet.
* Alte Sicherungen werden weiter angenommen.

## Neu in 0.9.28

Verbesserungen aus dem Durchgang (Verbesserungsliste
`Pruefung-Durchgang-2026-09-29/VERBESSERUNGEN_OFFEN.md`, Entscheidungen 16 und 19). Gemessen an
Attrappen unter PHP 7.4, 8.3 und 8.5; das Regelverhalten ist vorher und nachher
gleich (146 Selbsttestfälle, sieben Szenarien). Nicht am Gerät.

* **Eine Neuinstallation spielt keine Einstellungen oder Langzeitwerte einer
  früheren Installation mehr ein** (bis 0.9.27 holte schon der erste Minutentakt
  Token und `ein=1` zurück). Sie liegen als `.alt`, die Deinstallation räumt sie
  ab. Ein Upgrade bleibt wie bisher.
* **Bei einer Beanstandung wird nichts gespeichert;** ein leeres Zahlfeld, ein
  leerer Faktor oder ein leeres MQTT-Thema wird beanstandet statt still ersetzt.
  Die eingetippten Werte stehen wieder im Formular, das Feld ist markiert.
* „Einstellungen sichern“ warnt, wenn das Zurückspielen die Datei abweisen würde.
* Der Endpunkt meldet `;UNVERAENDERT=1`, wenn Regelung oder Stufe schon so stehen.

## Neu in 0.9.27

**Welche Mängel das Einschalten sperren** (Entscheidung vom 28.09.2026). Gesperrt wird nur noch, wenn die
Regelung sonst nichts Sinnvolles tun kann oder im Fehlerfall die Auflage verletzen würde: kein oder
unvollständiger Netzzähler, kein Stellglied, Stellglied ohne Adresse oder Platzhalter, Prozent oder SunSpec
ohne Spitzenleistung, unlesbare SunSpec- oder Modbus-Adresse, Notwert über der erlaubten Einspeisung,
SunSpec-Rückfall kürzer als die Auffrischung, doppelt gezählte oder lückenhafte Erzeugung und ein Speicherweg,
der Unsinn senden würde. Alle übrigen Mängel — etwa zwei Stellglieder auf demselben Gerät, SunSpec ohne
Rückfall, ein kurzer Notfall-Zeitraum, eine verdrehte Rampe — werden angezeigt und beim Einschalten genannt,
sperren aber nicht mehr. Bis 0.9.26 sperrte jeder Mangel, auch die, deren Text „gemeldet, nicht gesperrt" sagte.

Dieselbe Liste gilt an allen Wegen: Knopf, Endpunkt (`aktion=ein`), Speichern und Zurückspielen. Neu ist
dabei: bei eingeschalteter Regelung wird kein Stand gespeichert und keine Sicherung zurückgespielt, die einen
sperrenden Mangel hätte — bisher lief die Regelung dann mit einem Mangel weiter, den der Knopf nie zugelassen
hätte. Die Mängelliste zeigt je Eintrag „sperrt das Einschalten" oder „Hinweis, sperrt nicht"; der Reiter Test
zeigt ein Kreuz nur noch für sperrende Mängel.

Das Formular-Merkwort wird wie jede andere Datei geschrieben: Nebendatei mit Prozessnummer, Rechte vor dem Inhalt.

## Neu in 0.9.26

Durchsicht vom 28.09.2026 an der installierten 0.9.25, mit vier Prüfern; jede
Behebung ist gegen 0.9.25 gemessen (vorher rot, nachher grün), unter PHP 7.4 und 8.5.

**Regelung und Dienst**
* Ein einzelner misslungener Zählerabruf (HTTP, Modbus) löst keinen Notbetrieb
  mehr aus. Der letzte gute Wert gilt mit seinem wahren Alter weiter; erst nach
  `notfall_s` greift die Totmannschaltung – so, wie Hilfe und README es schon
  versprachen. Bisher ging die Anlage im selben Takt auf den Notwert.
* Die Grenze steigt nicht mehr über den Freigabewert `frei_w` hinaus. Bei
  unbekannter Erzeugung (Fronius `P_PV` nachts `null`) und ohne Spitzenleistung
  stieg sie bisher je Takt weiter (nach einer Stunde 217 kW, 720 Stellbefehle).
* Die Wirkungsprüfung meldet „KEINE WIRKUNG“ nicht mehr nach jeder gelungenen
  Freigabe, und folgt ein Gerät dauerhaft nicht, steht `WIRKUNG=-1` dauerhaft
  und die Protokollzeile einmal (bisher 6 von 40 Takten, sechs Zeilen).
* Zwei gleichzeitige Starts (Wächter, Oberfläche, Installation) ergeben einen
  Dienst, nicht zwei; `dienst.sh start` sperrt dafür mit `flock`.
* Eine zu kurze Modbus-Antwort wird verworfen statt zu 0,0 W; Register über
  65535 werden abgewiesen statt still umgelegt; ein JSON-Pfad, der auf ein
  Objekt statt auf eine Zahl zeigt, gilt nicht mehr als Messwert.
* Zwei SunSpec-Wechselrichter hinter demselben Datamanager (Geräteadresse 1
  und 2) gelten nicht mehr als „doppelt“.
* Ein entferntes Stellglied wird nicht mehr weiter gemeldet; sein Name wird
  im Broker abgeräumt. Beim Dienststart wird nur noch abgeräumt, was am Broker
  wirklich zurückbehalten steht (bisher 28 leere Nachrichten, die das Gateway
  als leere Werte an den Miniserver weitergab).
* PHP 8.5: der HTTP-Status wird ohne die überholte Kopfzeilen-Variable
  gelesen; unter 8.5 erscheint keine Verfallsmeldung mehr.

**Dateien**
* Bei voller Karte meldet das Schreiben einen Fehler, statt eine abgeschnittene
  Datei über die heile zu legen; die Zweitschrift entsteht nur aus einem Stand,
  der sich zurücklesen lässt. Bisher waren danach Konfiguration **und**
  Zweitschrift kaputt und das Wortzeichen leer.
* `preupgrade.sh` legt eine leere oder beschädigte Konfiguration nicht mehr
  über die heile Zweitschrift, sondern warnt und lässt sie stehen.
* Die Deinstallation setzt die Regelung auch in der Zweitschrift aus, hat eine
  Zeitgrenze und meldet „freigegeben“ nur, wenn die Freigabe die Stellglieder
  erreicht hat. `postupgrade.sh` löscht den frischen Stand des neuen Dienstes
  nicht mehr.

**Oberfläche**
* Jede Aktion leitet danach um (HTTP 303) und zeigt ihr Ergebnis einmal. Ein
  Neuladen nach „Neues Wortzeichen“ würfelte das Token bisher ein zweites Mal.
* Anführungszeichen in Adresse und Inhalt bleiben stehen – der in der Hilfe
  empfohlene Inhalt `{"limit":{W}}` wurde bisher beim Speichern zu `{limit:{W}}`.
* Kommazahlen und unbekannte Auswahlwerte werden abgewiesen statt still
  gerundet oder zurückgesetzt. Meldungen zeigen keine rohen Auszeichnungen mehr.
* „Dienst anhalten“ meldet Erfolg nur noch, wenn der Dienst wirklich steht.
* Zurückspielen: jedes Feld der Stellglieder und Messquellen wird geprüft (eine
  Sicherung mit einem Feld an falscher Stelle legte unter PHP 8 das ganze Plugin
  lahm); eine Sicherung ohne Wortzeichen behält das bisherige; die Meldung nennt
  nur, was wirklich fehlt, und sagt, wann der Dienst die Einstellungen übernimmt.
* Die Loxone-Vorlage trägt `HintText`, `Info` und je Eingang die Einheit, wie die
  maßgebliche Ausfuhr; die Anleitung nennt achtzehn Summenwerte statt neun.
* Reiter Test: kein Kreuz mehr für Stellgliedfelder, die noch nie gestellt wurden.

## Neu in 0.9.25

Eine Zweitschrift ohne Einstellungen (kein `aktionstoken`, etwa `{}`) wird bei
der Installation nicht mehr kopiert und als „Konfiguration aus Sicherung
wiederhergestellt“ gemeldet, sondern mit „Sicherung ohne Einstellungen - nichts
zurueckgespielt“; eine vorhandene gute Konfiguration wird wie bisher nie
überschrieben (gemessen in WSL, `Pruefung-Einspeisebremse-0.9.25/postinstall_hinweis.md`).

## Neu in 0.9.24

Nach einem Update meldet die Installation nicht mehr „Die Regelung selbst ist
noch AUS“ samt Erstanleitung: ist die Konfiguration nach dem Zurückspielen
heil (gültiges JSON mit `aktionstoken`, dasselbe Merkmal wie `eb_config()`),
steht dort der übernommene Zustand der Regelung und
`<OK> Aktualisierung abgeschlossen, Einstellungen uebernommen.`; die
„Nächsten Schritte“ erscheinen nur bei der Erstinstallation oder wenn die
Rückholung gescheitert ist (gemessen in WSL,
`Pruefung-Einspeisebremse-0.9.24/postinstall_hinweis.md`).

## Neu in 0.9.23

In WSL gemessen (Prüfstand `Pruefung-Einspeisebremse-0.9.23`, 20 Fälle, 43
Prüfzeilen, alle grün; jede Korrektur einzeln zurückgebaut und geeicht),
nicht am Gerät:

- **Kein Stellbefehl mehr in jedem Takt, wenn nichts freizugeben ist.** Stand
  die Grenze schon auf der Anlagenleistung (Summe der eingetragenen
  Spitzenleistungen) und wurde Strom aus dem Netz bezogen, meldete die
  Regelung bis 0.9.22 in jedem Takt „Freigabe" und schickte jedem Stellglied
  denselben Wert noch einmal — gemessen 11 Stellbefehle in 20 s. Manche
  Adapter und Wechselrichter schreiben jede empfangene Grenze in ihren
  Flash-Speicher. Jetzt wird die Anlagenleistung vor dem Vergleich
  angewandt: eine Freigabe geht nur hinaus, wenn sie die Grenze wirklich
  hebt, der letzte Schritt bis an die Anlagenleistung genau einmal. In
  dieser Lage steht im MQTT-Thema `tat` jetzt `0` statt `3` und in `anlass`
  `nichts_zu_holen` statt `freigabe`. Rechenkern 1.4.1 (146 Fälle).
- **Auch eine stehende Drosselung wird nicht mehr in jedem Takt gestellt.**
  Stand die Grenze gedrosselt still — am Boden (`drossel_min_w`) oder auf
  dem Notwert bei ausgefallenem Zähler —, ging der Stellbefehl bis 0.9.22
  in jedem Takt an jedes Stellglied (gemessen 14 Befehle je Stellglied in
  32 s). Jetzt geht ein Befehl nur bei einer Änderung der Grenze hinaus.
  Das Auffrischen übernehmen die eigenen Wege: ein SunSpec-Stellglied vor
  Ablauf seines Rückfalls (Adresse), MQTT- und **jetzt auch
  HTTP-Stellglieder** im Abstand **MQTT/HTTP: erneut senden alle (s)**
  (Vorgabe 300, `0` = aus, weniger als 10 s geht nicht), beides nur,
  solange gedrosselt wird. **Achtung Flash-Verschleiß:** manche Adapter und
  Wechselrichter schreiben jede empfangene Grenze dauerhaft in ihren
  Speicher — dort den Abstand groß wählen oder auf 0 stellen und am Gerät
  eine eigene Rückfallgrenze einstellen. Ein Stellglied, dessen Anteil sich
  bei gleicher Gesamtgrenze ändert (Anteil, Spitze, neu eingetragen), bekommt
  seinen Wert genau einmal; ein gescheiterter Befehl wird nach 30 s
  wiederholt, nicht mehr in jedem Takt.
- **`notfall`, `anlass` und `wirkung` gehen nicht mehr retained hinaus.** Es
  sind Aussagen des Dienstes: `notfall` heißt, der Dienst hält den
  Zählerwert nach seiner eigenen Altersrechnung für ausgefallen und fährt
  auf den Notwert; `anlass` ist die Begründung seiner Entscheidung,
  `wirkung` sein Urteil, ob die Grenze gewirkt hat. Zurückbehalten stünde
  nach dem Ausfall des Dienstes „kein Notfall" im Broker (Hausstandard,
  Entscheidung vom 19.09.2026). Der alte zurückbehaltene Wert wird beim
  Dienststart abgeräumt, wie bei den übrigen nicht retained gesendeten
  Themen. Nach einem Neustart von Broker oder Gateway fehlen die drei
  Werte, bis sie sich ändern oder der volle Satz hinausgeht (alle 300 s).
  Aus demselben Grund gehen auch `tat` (was die Regelung gerade tut) und
  `speicher` (ihr Urteil, ob der Speicher folgt) nicht mehr retained
  hinaus. Retained bleiben nur `ein`, `stufe`, `ziel` und `stellerN/name`:
  sie gibt die Einstellung vor, nicht ein Gerät und keine Rechnung des
  Dienstes, und sie bleiben wahr, wenn der Dienst nicht mehr läuft.
- **Die Deinstallation räumt die zurückbehaltenen Themen der Bremse ab.**
  Bis 0.9.22 blieben `ein`, `tat`, `stufe`, `ziel`, `speicher`,
  `stellerN/name`, `notfall`, `anlass` und `wirkung` nach dem
  Entfernen für immer im Broker stehen. Jetzt sieht `uninstall` nach dem
  Freigeben und dem Anhalten des Dienstes am Broker nach, was unter
  `<Präfix>/` zurückbehalten ist, räumt genau die eigenen Themen ab — ein
  fremdes Thema unter demselben Präfix bleibt — und sieht danach noch einmal
  nach; nur wenn nichts mehr steht, meldet es `<OK>`. Lässt sich nicht
  nachsehen, werden alle Themen der Bremse vorsorglich abgeräumt, und die
  Meldung sagt das. Das gilt auch bei abgeschalteter MQTT-Ausgabe. Wie
  `mosquitto_sub` bei abgelaufener Frist endet (Rückgabe 27), ist nach der
  Handbuchseite nachgebaut, nicht an einem echten Broker gemessen.

## Neu in 0.9.22

In WSL gemessen (Prüfstand `Pruefung-Einspeisebremse-0.9.22`, 58 Fälle, 101
Prüfzeilen, alle grün; jede Korrektur einzeln zurückgebaut und geeicht),
nicht am Gerät:

- **`dienst.sh` liest die LoxBerry-Wurzel, statt sie auszurechnen.** Bis
  0.9.21 galt „drei Ebenen über dem eigenen Ablageort", der Ordnername war
  fest `einspeisebremse`, und gestartet wurde das `eb_dienst.php` **neben**
  dem Skript. Ein `start` aus einem Prüfarchiv unter
  `<LoxBerry-Wurzel>/pruefung/einspeisebremse/bin` startete dadurch den
  Regler **aus dem Archiv** mit PID-Datei und Konfiguration der Anlage —
  fremder Code gegen dieselben Wechselrichter. Jetzt: zuerst `$LBHOMEDIR`,
  sonst aufwärts bis zu einem Ordner mit `config/plugins`, `data/plugins`
  **und** `config/system/general.json`; findet sich keiner, endet das Skript
  mit `FEHLER` (`status` mit 4), ohne etwas anzulegen, zu starten oder
  anzuhalten. Es gibt keinen Rückfall auf feste Ebenen und keinen festen
  Pfad. Der Ordnername kommt aus dem Ablageort (eine Zweitinstallation heißt
  `einspeisebremse01`).
- **Aus einem ausgepackten Archiv wird nichts gestartet oder angehalten.**
  `start`, `stop` und `restart` laufen nur aus
  `<LoxBerry-Wurzel>/bin/plugins/<ordner>`; `status` gibt von dort aus
  Auskunft über den Dienst der Anlage. Bis 0.9.21 startete ein `restart`
  aus dem Archiv einen zweiten Dienst neben dem laufenden.
- **Ordner werden erst beim Start angelegt, nach der Prüfung der
  Upgrade-Marke** — nicht mehr bei jedem Aufruf. Bis 0.9.21 legte in der
  Upgrade-Lücke schon ein `status` den eben geleerten Datenordner wieder an.
- **Der Dienst wird argumentweise erkannt**: `php` mit genau dem Dienstskript
  der Anlage als einzigem Argument. Bis 0.9.21 galt jeder Prozess unter der
  Nummer der PID-Datei, dessen Befehlszeile auf `eb_dienst.php` endete — ein
  `tail -f …/eb_dienst.php` wurde als Dienst gemeldet und von `stop`
  beendet, und `start` startete keinen.
- **Die Upgrade-Marke gilt höchstens 300 s aus der Zukunft** (bis 0.9.21
  unbegrenzt), Markeninhalt und Uhr werden als Zahl geprüft, bevor gerechnet
  wird; ohne lesbare Uhr wird nicht gestartet. Bis 0.9.21 ging die Ausgabe
  von `date` ungeprüft in die Rechnung — eine Ausgabe der Form
  `a[$(befehl)]` führte den Befehl aus (gemessen mit einem untergeschobenen
  `date`).
- **Hakenskripte und Deinstallation** (`preupgrade.sh`, `postinstall.sh`,
  `postupgrade.sh`, `uninstall/uninstall`): ohne fünftes Argument und ohne
  `$LBHOMEDIR` dieselbe Suche mit `general.json` statt „zwei bzw. drei Ebenen
  über dem Ablageort"; ohne Wurzel `<WARNING>`/`<FAIL>`, nichts getan,
  Rückgabe 1. Vorher schrieb die Deinstallation in einem fremden Baum
  dessen Konfiguration um, schickte einen Durchlauf los und löschte Daten.
  Wie vom Installer aufgerufen (mit Argumenten) ändert sich nichts.
- **Die Bibliothek** verlangt bei der Wurzelsuche ebenfalls
  `config/system/general.json` und nimmt `$LBHOMEDIR` nur, wenn darunter
  `config/plugins` liegt. `eb_dienst.php` lädt die Bibliothek des **eigenen**
  Ordners; bis 0.9.21 lud eine Zweitinstallation die der ersten.
- **Ein ausgepacktes Archiv bleibt bei sich.** Liegt die Bibliothek nicht in
  `<LoxBerry-Wurzel>/webfrontend/html/plugins/<ordner>`, arbeitet sie
  ausschließlich im eigenen Ordner (Konfiguration, Daten, Protokoll) — es sei
  denn, der Aufrufer nennt `LBHOMEDIR` **und** `LBPPLUGINDIR` ausdrücklich.
  Bis 0.9.21 nahm sie unter einer echten Wurzel die Pfade der Anlage.
- **Ohne LoxBerry-Wurzel gibt es keinen Broker**: der Dienst hört und sendet
  dann nichts über MQTT und sagt es einmal im Protokoll. Bis 0.9.21 las er
  `general.json` an der Wurzel des Dateisystems und stellte sonst auf
  `localhost:1883`.
- **Sprachdateien** kommen nur aus dem eigenen Ordnernamen (bzw. dem eigenen
  Archiv); eine Zweitinstallation las bisher die der ersten.
- **Waisen und PID-Datei argumentweise**: `postinstall.sh` sucht verwaiste
  Dienste nicht mehr mit `pgrep -f`, und `uninstall` prüft vor `kill -9`
  dieselben drei Merkmale wie `dienst.sh` (PHP, genau das eigene
  Dienstskript, kein weiteres Argument) und den Dienstbenutzer. Vorher wurde
  ein `tail -f` auf die Dienstdatei beendet.

Unverändert: Regelung, MQTT, Retain (`notfall`, `anlass`, `wirkung` bleiben,
wie sie sind — die Entscheidung dazu steht aus).

## Neu in 0.9.21

- **Der Stellbefehl über MQTT geht ohne Retain hinaus.** Bis 0.9.20 blieb
  der zuletzt gestellte Wert im Broker stehen, und der Broker stellte ihn bei
  jeder Neuverbindung des Geräts oder eines weiteren Abnehmers erneut zu —
  auch Stunden später, wenn er längst nicht mehr galt. Das betrifft das
  Stellen, die Freigabe beim Ausschalten und beim Deinstallieren und den
  Speicher-Sollwert; HTTP und SunSpec waren nie betroffen. Beim Beenden des
  Dienstes wird weiterhin nichts gestellt.
- **Ein alter zurückbehaltener Stellwert wird einmal abgeräumt** — beim
  ersten Stellen nach dem Update, je Broker und Thema. Das Abräumen ist eine
  leere Nachricht mit Retain, und die erreicht auch das Gerät. Deshalb sieht
  die Bremse zuerst nach, ob dort wirklich ein zurückbehaltener Wert steht,
  und schickt den gültigen Wert unmittelbar hinterher (im Prüfstand in drei
  Läufen 29 bis 86 ms später, mit nachgebautem `mosquitto_pub`). Lässt sich
  nicht feststellen, ob etwas dasteht, wird nichts
  abgeräumt. Ein Thema mit Platzhalter (`{W}` im Thema) und ein früher
  eingetragenes, inzwischen geändertes Thema prüft die Bremse nicht; der
  Reiter *Test* (MQTT) zeigt je Stellglied, was nachgesehen ist, und die
  beiden Befehle, mit denen man es selbst tut.
- Nach einem Dienststart kann das **erste Stellen bis zu etwa zwei Sekunden
  später** hinausgehen, einmal je MQTT-Stellglied, solange noch nicht
  nachgesehen ist.
- **MQTT-Stellglieder bekommen ihre Grenze regelmäßig erneut.** Ohne Retain
  bekäme ein Gerät, das neu startet oder die Verbindung verliert, seine Grenze
  erst bei der nächsten Änderung — bei stehender Grenze womöglich stundenlang
  nicht. Neu je Stellglied: **MQTT: erneut senden alle (s)**, Vorgabe 300,
  `0` = aus, weniger als 10 s geht nicht. Gesendet wird nur, solange
  gedrosselt wird (Anteil unter der Spitzenleistung; ohne eingetragene
  Spitzenleistung: solange die Gesamtgrenze unter dem Freigabewert liegt), und
  jede Änderung setzt die Frist zurück. **Achtung Flash-Verschleiß:** manche
  Adapter und Wechselrichter schreiben jede empfangene Grenze dauerhaft in
  ihren Speicher — dort den Abstand groß wählen oder auf 0 stellen und am
  Gerät eine eigene Rückfallgrenze einstellen. Bestehende Einstellungen
  bekommen die 300 s beim nächsten Dienststart eingetragen. Der
  Speicher-Sollwert wird nicht aufgefrischt.
- **`stellerN/ok`, `speicherok` und `ersatz` gehen nicht mehr retained
  hinaus.** Das sind Aussagen des Dienstes über sich selbst — ob der eigene
  Stellaufruf abgesetzt werden konnte und ob er den Hauptzähler für
  ausgefallen hält. Zurückbehalten stünde „in Ordnung" auch dann noch da,
  wenn der Dienst längst tot ist (Hausstandard, Entscheidung vom 19.09.2026).
  Der alte zurückbehaltene Wert wird beim Dienststart abgeräumt, wie die
  übrigen nicht mehr retained gesendeten Themen. Gerätezustände (`tat`,
  `ein`, `ziel`, `notfall`, `anlass`, `wirkung` …) bleiben retained.

## Neu in 0.9.20

Am 17.09.2026 an der installierten 0.9.19 gemessen und behoben:

- **Beim Aktualisieren gingen Verlauf und Monatsbilanz verloren.** Der
  Installer legt den Minutentakt rund eine Minute vor `postinstall.sh` an; am
  08.09.2026 startete er in dieser Lücke den neuen Dienst (03:32:00,
  `postinstall.sh` erst 03:32:24). Der Dienst legte Verlauf und Bilanz neu an,
  und die Rettung hielt sie für schon vorhanden. `preupgrade.sh` legt jetzt
  eine Marke, solange sie liegt, startet `dienst.sh` nicht; `postinstall.sh`
  holt die Sicherung dann ohne Rückfrage zurück und entfernt die Marke vor dem
  Start. Die Konfiguration war nicht betroffen — sie kam aus der Zweitschrift.
- **`online` ist wieder 1 oder 0.** 0.9.18 hatte daraus `1;<Zeitstempel>`
  gemacht; ein Baustein, der auf 1 prüft, sah seitdem keine 1 mehr. Der
  Zeitstempel steht jetzt dort, wo der Hausstandard ihn vorsieht:
  `status/ts`, dazu `status/ok` (1 = der Durchlauf hatte einen Zählerwert) und
  `status/zaehler` (0 bis 999). Alle vier gehen bei jedem Durchlauf und nie
  retained hinaus.
- **Alte zurückbehaltene Messwerte werden abgeräumt.** Bis 0.9.17 ging alles
  retained hinaus; im Broker lagen deshalb noch `netz`, `erzeugung`, `grenze`,
  `online` und vier weitere aus der Zeit vor dem Upgrade am 08.09. Beim
  Dienststart wird jedes Thema, das nicht mehr retained ist, einmal mit
  leerer Nutzlast gelöscht.
- **Die Themen-Tabelle sagt je Thema, ob es retained ist.** Dieselbe Funktion
  entscheidet beim Senden.
- **Fehlende Einstellungen werden beim Dienststart eingetragen**, einmal und mit
  Protokollzeile (am Gerät fehlten `q_erzeugung2` und `q_erzeugung3`).
- **Reiter Test:** „Tragen alle Formulare das Merkmal?" zählte seinen eigenen
  Suchtext mit und meldete 20 von 21; „Ist die Anlagenleistung bekannt?"
  kreuzte ohne Stellglied ein zweites Mal für dieselbe Ursache und ist dann
  ein Hinweis.
- Die unwirksame `appearance: menulist` ist aus der Stilvorlage entfernt.
- **Das Gateway-Abo kommt mit.** Bis 0.9.19 musste `einspeisebremse/#` von
  Hand im MQTT-Gateway eingetragen werden; am Gerät stand es nicht da, am
  Miniserver kam über MQTT nichts an. Das Plugin legt jetzt
  `mqtt_subscriptions.cfg` in seinen Konfigurationsordner, die das Gateway
  selbst liest, und führt sie beim Speichern und beim Dienststart auf den
  eingestellten Präfix nach.
- **Das Lebenszeichen geht höchstens alle 30 s hinaus**, nicht bei jedem
  Takt: mit dem Abo schickt das Gateway jeden Wert als eigenen Aufruf an den
  Miniserver.
- **HTTP-Antwort: `ERSATZ` wurde von Loxone nie gefunden.** Die zweite Zeile
  begann mit `ERSATZ=`, der Suchtext lautet aber `\i;ERSATZ=\i`. Sie beginnt
  jetzt mit `STATUS;`. Die Prüfzeile im Reiter Test nimmt die Felder aus der
  Vorlage statt aus der Antwort und hätte es so gefunden. Neu in derselben
  Zeile: `OK` (Zählerwert vorhanden) und `ZAEHLER` (0 bis 999) — für diese
  beiden die Vorlage im Reiter *Loxone* neu importieren.
- **Eine Quelle, die `null` liefert, heißt jetzt `wert_null`** und eine, deren
  Schlüssel fehlt, `pfad_fehlt`. Bisher hieß beides `pfad_leer`, und das las
  sich wie ein leeres Eingabefeld. Fronius liefert `P_Akku: null`, wenn der
  Speicher ruht; `null` wird nicht in 0 umgedeutet.

## Neu in 0.9.19

- **Das Auswahlfeld zeichnet seinen Pfeil selbst.** Bis 0.9.18 stand hier
  `appearance: menulist` — dann zeichnet ihn der Browser, und er sieht in
  jedem Browser anders aus. Am 05.09.2026 im Browser gegen die Rahmen-CSS des
  Geräts gemessen (LoxBerry 4.0.0.15) und auf den Hausstandard
  umgestellt
  (`Regeln/04`). Sonst ist an dieser Fassung nichts geändert.

## Wofür

Die Bremse hält die Einspeisung auf dem Wert, der erlaubt ist — null bei
einer Nulleinspeisung, 70 Prozent der Modulleistung bei einer
70-Prozent-Regelung. Sie liest den Netzzähler, rechnet den Überschuss aus
und gibt eine Grenze an die Wechselrichter weiter.

Die Reihenfolge ist der eigentliche Gewinn: Was in den Speicher passt,
wandert in den Speicher. Abgeregelt wird nur, was dort nicht mehr
hineingeht. Eingelagerter Strom kostet keinen Ertrag, abgeregelter schon.

## Was sie nicht tut

**Sie erfindet keine Register.** Welche Adresse ein Wechselrichter für
einen Fernsollwert annimmt, weiß der Hersteller und sonst niemand. Ein
geratenes Modbus-Register schreibt im besten Fall ins Leere und im
schlechtesten in eine Werkseinstellung, die nachher niemand mehr findet.
Deshalb gibt es keine eingebaute Geräteliste: Sie tragen Adresse und Inhalt
ein und setzen einen Platzhalter dorthin, wo der Wert hingehört —
`{W}`, `{KW}` oder `{PROZENT}`.

**Sie nimmt keinen Sollwert von außen entgegen.** Aus Loxone lässt sich die
Regelung ein- und ausschalten, mehr nicht. Das Wortzeichen steht offen in
der Adresse; wer damit die Grenze setzen könnte, könnte die Anlage
abschalten. Der Schalter dagegen ist im schlimmsten denkbaren Fall harmlos:
er *gibt frei*, er drosselt nicht.

**Sie greift nicht von selbst ein.** Nach der Installation läuft der Dienst
und misst — die Regelung selbst ist aus. Erst wenn Sie sie einschalten,
geht ein Befehl hinaus. Und einschalten lässt sie sich nur, wenn nichts
Wesentliches fehlt; die Liste steht im Reiter *Test* unter „Einstellung
prüfen“.

## Drei Dinge, die schiefgehen und hier nicht schiefgehen sollen

**Das Vorzeichen.** Im ganzen Plugin gilt *plus = Bezug, minus =
Einspeisung*. Umgedreht wird genau einmal, beim Einlesen. Steht der Haken
falsch, regelt die Bremse exakt verkehrt herum — deshalb zeigt der Reiter
*Test* den Zählerwert so, wie die Regelung ihn sieht.

**Der ausgefallene Zähler.** Kein Messwert heißt nicht „alles in Ordnung“.
Nach der eingestellten Zeit fährt die Anlage auf den Notwert; der darf die
Grenze nur senken, nie anheben. Ein Wert jenseits jedes Hausanschlusses
wird **verworfen**, nicht auf null gebogen — eine Null hieße „keine
Einspeisung“, und daraufhin gäbe die Regelung frei.

**Die Quittung, die keine Wirkung ist.** Ein Wechselrichter, der den
Sollwert mit HTTP 200 quittiert und dann ignoriert, ist der unangenehmste
Fall: alles meldet Erfolg, und die Auflage ist trotzdem verletzt. Nach der
eingestellten Wartezeit wird deshalb am Zähler nachgesehen, ob die
Einspeisung wirklich gefallen ist. Ist sie das nicht, steht es oben als
Warnung und geht als `WIRKUNG = -1` nach Loxone.

## Beim Ausschalten

Wird die Regelung ausgeschaltet — in der Oberfläche, über Loxone oder beim
Deinstallieren —, wird die Anlage **einmal freigegeben**. Sonst bliebe sie
auf der zuletzt gestellten Grenze stehen, und der fehlende Ertrag fiele
erst Wochen später auf. Erreicht die Freigabe nicht alle Geräte, wird sie
im nächsten Durchlauf wiederholt und der Fehlschlag protokolliert.

Beim *Beenden des Dienstes* bleibt die Grenze dagegen bestehen. Ein Dienst,
der beim Beenden alles freigibt, hebt genau in dem Augenblick eine Auflage
auf, in dem niemand mehr hinsieht — beim Neustart, beim Update, beim
Absturz.

## Mehrere Wechselrichter

Die Gesamtgrenze wird im Verhältnis der Anteile aufgeteilt, gedeckelt durch
die eingetragene Spitzenleistung. Stößt ein Gerät an seine Spitze, wandert
der Rest zu den anderen — so lange, bis nichts mehr übrig ist oder niemand
mehr Luft hat. Ohne diese Runden summierten sich die gestellten Grenzen auf
weniger als die erlaubte, und die Anlage bliebe dauerhaft zu scharf
abgeregelt.

## Speicher extern geführt (Loxone) und Haus-Themen

Zwei Einstellungen für das Zusammenspiel mit Loxone (Energie-1, Weg C: Loxone
ist die eine Hand). Beide sind ab Werk **aus**; ohne sie regelt die Bremse
genau wie bisher.

**Speicher extern geführt** (Reiter *Einstellungen*). Führt Loxone die
Speicher — im Haus die Vorrangkette Fronius-Batterie → Marstek → Wallbox —,
regelte die Bremse bisher ab, bevor der Speicher den Überschuss übernommen
hatte. Mit dieser Betriebsart liest sie `haus/energie/aufnahme_w` (wie viel
die Speicher gerade noch zusätzlich aufnehmen, in W) und
`haus/energie/aufnahme_ts` (Unix-Sekunden oder Loxone-Zeit seit 01.01.2009).
Ist der Wert frisch und größer als null, wartet sie bis zur *Wartezeit für
Loxone* (`extern_wirkung_s`, 5–600 s, Vorgabe 60 s), ob die Einspeisung fällt,
und regelt erst dann ab — abgewartet wird nur der Teil, den Loxone als Aufnahme
meldet, der Rest wird sofort abgeregelt. Steht der Überschuss nach der
Wartezeit noch, wird abgeregelt und zehn Wartezeiten lang nicht mehr gewartet.

* Die Bremse stellt in dieser Betriebsart **keinen** Speicher, auch nicht beim
  Ausschalten. Ein eingetragener Speicherweg wäre der zweite Schreiber neben
  Loxone und sperrt Speichern und Einschalten.
* Frisch heißt: der Zeitstempel ist höchstens so alt wie das *Höchstalter der
  Nebenwerte* (`quelle_alter_s`, Vorgabe 300 s), am Inhalt und am Empfang
  gemessen. Fehlt der Wert, ist er alt oder 0, regelt die Bremse wie ohne
  diese Betriebsart; Reiter *Test* (Zeile „Wert aus Loxone“) und Protokoll
  sagen es.
* 60 s, weil der Venus E zeitweise 20–60 s schweigt; die Reaktionszeit des
  Speichers vom Loxone-Sollwert bis zur Ladeleistung ist am Gerät noch nicht
  gemessen.
* Die Loxone-Bausteine (Formel für die Restaufnahme, virtueller Ausgang an den
  UDP-Eingang des MQTT-Gateways, Zeitstempel alle 10 s) stehen im Reiter
  *Einbindung in Loxone*. Beide Themen mit `publish` senden, nie `retain`.

**Haus-Thema Netzzähler** (Reiter *MQTT*). Die Bremse sendet ihren
Netzzählerwert als `haus/energie/netz_w` (plus = Bezug, minus = Einspeisung)
und den Zeitpunkt der Messung als `haus/energie/ts` — höchstens alle 5 s, nur
einen frisch gemessenen Wert, **nie retained** (Messwert und Zeitstempel,
Entscheidung 25). Fällt der Zähler aus, bleibt `ts` stehen. Weil nichts
zurückbehalten wird, gibt es beim Abschalten und Deinstallieren nichts
abzuräumen; fremde Haus-Themen fasst die Bremse nie an.

**Speicherweg an ein LoxBerry-Plugin.** Spricht der Speicherweg den Endpunkt
eines LoxBerry-Plugins an (`http://…/plugins/<ordner>/…`, etwa MarstekVenus),
hängt die Bremse `&von=einspeisebremse` an. Die Schreiber-Wache dort
unterscheidet sie so von Loxone und der aWATTar-Kopplung. An die Adresse eines
fremden Geräts wird nichts angehängt.

**Kennung an Wechselrichter-Stellgliedern** (Reiter *Einstellungen*, Haken unter
den Stellgliedern, `steller_von_ein`, **ab Werk aus**). Eingeschaltet trägt auch
jedes Stellglied der Art HTTP, dessen Adresse der Endpunkt eines LoxBerry-Plugins
ist (etwa `einspeisegrenze` bei AnkerSolix, `grenzeaus` bei ZendureSolarFlow,
`residualleistung` bei EVCC), `&von=einspeisebremse`. Die Schreiber-Wache des
Plugins zeigt die Bremse dann mit Namen statt als „ohne Kennung“. Dieselben
Grenzen wie am Speicherweg: nur HTTP, nur `http(s)://…/plugins/<ordner>/…`, eine
Adresse mit eigenem `von=` bleibt unverändert; MQTT, Modbus und SunSpec bleiben
unberührt. Ausgeschaltet gehen die Adressen genau wie bisher hinaus. Der Reiter
*Test* nennt mit eingeschaltetem Haken die Stellglieder, die die Kennung tragen.

**Erzeugung beim Hybrid: 40091 gegen `Site.P_PV`.** Register 40091 (Vorlage
„Fronius Symo Hybrid, über Modbus TCP“) ist die AC-Ausgangsleistung
einschließlich Batterieentladung und nachts als „Erzeugung“ zu hoch. Für jede
Überschuss- oder PV-Rechnung in Loxone gilt `Site.P_PV`. Die Bremse rechnet
ihre Grenze trotzdem aus 40091, weil WMaxLimPct genau diese Ausgangsleistung
begrenzt. Bei vollem Speicher ist `P_Akku` nie 0 (−4 bis −13 W): „voll“ nur am
Ladestand erkennen.

## Prüfstand

* `php bin/eb_dienst.php --selbsttest` — 168 Fälle des Regelkerns, ohne
  Anlage und ohne Netz. Die Zahl steht in der Schlusszeile des Laufs;
  wer sie hier ändert, liest sie dort ab.
* Reiter *Test*, **Selbstprüfung** — eine stehende Liste, die ohne Loxone
  beantwortet, ob die Einrichtung trägt. Je Zeile eine Frage mit Häkchen
  oder Kreuz; die Zusammenfassung zählt die Kreuze, nicht die Häkchen.
* `php bin/eb_dienst.php --probe` — die Messwerte einmal lesen und zeigen.
* `php bin/eb_dienst.php --einmal` — ein Durchlauf im Vordergrund.
* Reiter *Test*, **Trockenlauf** — was die Regelung jetzt täte, samt der
  vollständigen Befehle, die dabei hinausgingen. Ohne dass etwas gestellt
  wird.

Die Oberfläche ist gegen PHP 7.4.33 und 8.2.32 gerendert worden: alle fünf
Reiter, ohne Meldung, ohne unübersetzten Schlüssel, `sm-active`
serverseitig gesetzt.

## Ordner

```
bin/            Dienst und Startskript
cron/           Minutentakt — startet den Dienst, falls er steht
dpkg/apt        mosquitto-clients (wird von LoxBerry als root installiert)
templates/      Sprachdateien und Hilfe
webfrontend/    html = Regelkern, Bibliothek und Endpunkt; htmlauth = Oberfläche
uninstall/      gibt die Anlage frei, bevor das Plugin verschwindet
```

## Fassung 0.9.16 — der Stat-Zwischenspeicher
Die Protokollkappung (512 000 Byte) stand in
`webfrontend/html/eb_lib.php:927`. PHP merkt sich aber die Antworten von
`stat()`: innerhalb **eines** Prozesses sieht `filesize()` die erste Größe
und danach nie wieder eine neue — `file_put_contents(…, FILE_APPEND)` macht
den Eintrag nicht ungültig. Die Kappung fällt dann still aus.

Gemessen am 29.08.2026, 20 000 Zeilen im selben Prozess:

| | ohne `clearstatcache` | mit |
|---|---|---|
| PHP 7.4.33 | 1 220 000 Byte, **nicht gekappt** | 220 332 Byte, gekappt |
| PHP 8.4.24 | 220 332 Byte, gekappt | 220 332 Byte, gekappt |

Die beiden PHP-Fassungen verhalten sich also verschieden — und LoxBerry 3.x
fährt 7.4. Wer nur unter 8.4 misst, sieht den Fehler nie. **Hier war der
Fehler wirksam, nicht nur latent**: `bin/eb_dienst.php` ruft `eb_log()` in
seiner Warteschleife. Das Protokoll wuchs auf der Ramdisk unbegrenzt weiter,
und niemand sah es.

Abhilfe: `clearstatcache(true, …)` **vor** dem Tor; der zweite Parameter
beschränkt das Leeren auf diese eine Datei. Dasselbe Muster tragen Robonect,
Saugroboter, SignalBot, Octopus, Sprachsteuerung und WärmepumpeCloud schon
länger — es ist am 29.08.2026 im ganzen Bestand nachgezogen worden.


## Fassung 0.9.18 — was eine Durchsicht findet, wenn die Prüfkette grün ist

Am 04.09.2026 ist diese Linie noch einmal vollständig durchgesehen worden.
Das Freigabetor meldete dabei **14 Prüfungen, 0 Beanstandungen** — und
darunter lagen sieben schwere Befunde. Die wichtigsten:

**Der Aktualisierungsfall verlor die Langzeitwerte.** `postinstall.sh`
startete den Dienst und holte den geretteten Verlauf erst 24 Zeilen später
zurück. Gemessen: der Dienst legt `verlauf.json` und `bilanz.json` 0,41 s
nach seinem Start selbst an; die Rettung fand dann eine nicht leere Datei
vor, übersprang sich selbst — und löschte die Sicherung trotzdem. Bei
**jedem** Update gingen Verlauf und Monatsbilanz verloren. `bilanz.json`
stand außerdem in keiner Rettungsliste. Jetzt steht die Rettung vor dem
Dienststart, sichert beide Dateien und prüft gegen den *Inhalt* statt gegen
„nicht leer".

**Eine angebrochene Konfiguration kostete alles.** Die Selbstheilung
entschied nach der Form (`""` oder `{}`) statt nach dem Inhalt. Eine halb
geschriebene Datei — Stromausfall, volle Ramdisk — ist weder das eine noch
das andere: die Anlage fiel lautlos auf Werkseinstellung, und der nächste
Blick in die Oberfläche kopierte diesen Werkszustand über die letzte heile
Zweitschrift. Jetzt entscheidet der Inhalt, die beschädigte Datei bleibt als
`.kaputt` liegen, es gibt genau eine Protokollzeile, und der Reiter *Test*
sagt, was war — auch dann, wenn die Heilung schon gegriffen hat.

**Die Sicherung prüfte keinen einzigen Wert.** Eine Datei mit einem
einzigen Schlüssel wurde angenommen; die übrigen 31 gingen still auf Werk,
darunter das Aktionstoken. Ein Aktionstoken als Feld statt als Text
überlebte, und `(string)` machte daraus das Wort `Array` — damit stand der
Endpunkt für jeden offen, der `?token=Array` schreibt. Jetzt müssen alle
Schlüssel da sein, jeder Wert wird gegen dieselbe Erwartung geprüft wie im
Formular, und die Datei trägt einen lesbaren Kopf mit dem Hinweis, dass sie
ein Geheimnis enthält.

**Ein unlesbarer Zahlenwert fiel auf die Untergrenze zurück**, nicht auf
die Vorgabe. `frei_w` wurde damit 0 statt 100 000 — und eine 0 dort schaltet
die Anlage beim Ausschalten der Bremse ab. Der Kommentar an der Vorgabe
benannte genau diese Gefahr.

**`dienst.sh stop` meldete Erfolg, ohne die Wirkung zu prüfen.** Scheiterte
das `kill`, wurde die PID-Datei trotzdem entfernt — und der Minutentakt
startete daraufhin einen zweiten Dienst neben den laufenden. Zwei Dienste
stellen unabhängig voneinander Grenzen an dieselben Wechselrichter. Jetzt
wird nachgesehen, ob der Prozess wirklich weg ist; sonst bleibt die
PID-Datei liegen und der Rückgabewert ist 1.

**Der unangemeldete Endpunkt legte die Konfiguration an**, bevor das
Wortzeichen geprüft war. Gemessen mit falschem Token: der Ordner entstand
und die Konfiguration kam aus der Zweitschrift zurück. Er liest jetzt nur.

**Die Wirkungsprüfung konnte in genau dem Fall nie auslösen, für den es sie
gibt.** Nimmt ein Wechselrichter den Wert an und regelt trotzdem nicht,
blieb der Zustand auf *drosseln*, und das Messfenster wurde in jedem Takt
neu gestartet — die Zeile *KEINE WIRKUNG* erschien nie. Fenster und Befehl
sind jetzt getrennt: gestellt wird weiter bei jedem Durchlauf, gemessen wird
ab der echten Änderung.

Dazu zehn mittlere und zwölf kleinere Punkte, darunter:

* **MQTT folgt dem Hausstandard**: Zustände retained, Messwerte mit
  Zeitbezug nicht, das Lebenszeichen nie. `online` trägt jetzt seinen
  Zeitstempel im Wert und geht bei **jedem** Durchgang hinaus — vorher stand
  nach einem Absturz für immer `online=1` mit frischen Zahlen im Broker.
* **Der Reiter *Test* fragt nur noch das Netz, wenn er offen ist.** Der
  Selbstaufruf lief bisher bei jedem Seitenaufruf auf jedem Reiter mit; er
  geht jetzt außerdem über `127.0.0.1` statt über den Host-Kopf, in dem das
  Aktionstoken stand. „Keine Antwort" ist ein Hinweis, kein Kreuz.
* **Drei Prüfzeilen mehr**: ist die Konfiguration heil, tragen alle
  Formulare das Merkmal gegen fremde Absender, ist jeder Suchtext eindeutig.
* **Die Suchtexte tragen das Trennzeichen** (`\i;NAME=\i\v`). `ALTER=`
  steckte in `MESSALTER=`; dass es nicht schiefging, lag allein an der
  Reihenfolge in der Antwortzeile.
* **Für Stellglieder gibt es die Doppelt-Prüfung**, die es für die
  Erzeugungsquellen längst gab. Zwei Einträge auf demselben Gerät
  halbierten die erlaubte Leistung, ohne dass irgendwo ein Fehler stand.
* **Breite Tabellen stehen im Rollbehälter.** Bei sechs Spalten mit
  Eingabefeldern lag die letzte Spalte außerhalb und war unerreichbar — bei
  den Quellen der Haken *invertieren*, bei den Stellgliedern *stilllegen*.
* **Leere Felder löschen nichts mehr.** Ein geleertes Faktorfeld wurde
  still 1 (bei einem Zähler in kW ein Messfehler um drei Größenordnungen),
  ein geleertes MQTT-Thema still `einspeisebremse`, ein großgeschriebenes
  Thema still kleingeschrieben. Alle drei behalten jetzt den alten Wert und
  sagen es.
* **Nach dem Zurückspielen zeigt die Seite den neuen Stand.** Vorher standen
  in jedem Feld weiter die alten Werte, und ein anschließendes Speichern
  machte das Zurückspielen rückgängig.
* **Alle Beispieladressen liegen im Dokumentationsbereich** nach RFC 5737
  (`192.0.2.0/24`) — vorher standen 25 Adressen aus einem echten Heimnetz
  in Hilfetexten, Kommentaren, Vorgabewerten und Selbsttestfällen.

Der Regelkern zählt jetzt **142** statt 134 Fälle; die acht neuen prüfen
das Wirkungsfenster, an dem der siebte Befund hing. Was eine laufende
Anlage braucht, ist damit nicht geprüft — es steht als Prüfzeile im Reiter
*Test* und in der Übergabe.
