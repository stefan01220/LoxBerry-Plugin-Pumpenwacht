# Pumpenwächter

**Überwacht Pumpen ohne eigene Datenschnittstelle — an ihrer
Leistungsaufnahme.** Ein Zwischenzähler liefert die Watt-Zahl, das Plugin
stellt daraus einen Befund und meldet ihn nach Loxone. Seit 1.0.0 für
**mehrere Pumpen nebeneinander**, jede mit eigenen Schwellen, eigenem
MQTT-Thema und eigenem Zustand.

Version 1.0.36 · LoxBerry ab 3.0 · PHP 7.4 und 8.x

---

## Neu in 1.0.36

- **Berichtigt – falscher Alarm nach Update oder Neustart:** Nach jedem Update und jedem Neustart, der länger als drei Minuten dauerte, kam über SignalBot und als Ansage der Alarm „keine Meldung“ und kurz darauf seine Entwarnung. Jetzt bekommt der Zwischenzähler nach dem Start erst seine Frist.
- **Geändert – Alarm „keine Meldung“ erst nach 15 Minuten:** SignalBot, Ansage und „Letzter Alarm“ nennen ihn, wenn mindestens 15 Minuten kein Messwert kam (dreimal „Meldung veraltet nach“, wenn das länger ist). Der Healthcheck urteilt nach derselben Regel, bisher widersprachen sich beide. In Loxone ändert sich nichts: `befund=5` kommt weiter nach „Meldung veraltet nach“, ab Werk 180 Sekunden. Als Beginn steht jetzt der letzte Messwert.
- **Berichtigt – eine Messlücke beendet keinen Alarm mehr:** Setzte der Zwischenzähler während eines gemeldeten Alarms kurz aus, etwa bei „seit langem kein Lauf“, kam „ist beendet“ und danach derselbe Alarm noch einmal. Jetzt läuft er weiter. Fällt der Zähler länger aus, wird das zusätzlich gemeldet; der erste Alarm endet erst, wenn ein Messwert einen anderen Befund ergibt. Beginn und Ende jedes Alarms gehen dabei genau einmal hinaus, auch wenn der Zähler mit laufender Pumpe zurückkommt.
- **Ansagen und SignalBot:** Steht dieselbe Meldung mehrfach in der Warteliste, geht sie nur einmal hinaus. Was während einer laufenden Ansage dazukommt, geht gleich danach hinaus und bleibt nicht liegen. Tritt dieselbe Störung nach einer Entwarnung bald wieder ein und hält an, kommt die zweite Meldung, sobald die eingestellte Sperre („Dieselbe Meldung frühestens wieder nach“) vorbei ist; bisher blieb sie aus. Wird eine Meldung eingeschaltet, während die Störung schon besteht, kommt sie nach der üblichen Wartezeit einmal; bisher blieb sie aus. Wer die Ansage ausschaltet, während eine Meldung noch auf das Ende der Sperre wartet, bekommt sie über SignalBot, sofern das eingeschaltet ist. Ist der MQTT-Broker gerade nicht erreichbar, geht die Meldung an SignalBot hinaus, sobald er wieder da ist; bisher ging sie verloren.
- **Berichtigt – Pumpe entfernt und neu angelegt:** Bekam eine neue Pumpe gleich wieder den Platz einer entfernten, konnte ihr erster Alarm über SignalBot und als Ansage ausbleiben oder erst nach der Sperre kommen. Jetzt beginnt sie ohne die Meldungen der früheren.
- **Berichtigt – derselbe Alarm immer wieder:** Ließ sich der Datenordner nicht mehr beschreiben, nachdem ein Alarm erkannt war, etwa weil die Speicherkarte voll lief, meldete ihn das Plugin über SignalBot jede Minute neu. Jetzt kommt er einmal.
- **Berichtigt – kein Alarm bei voller Speicherkarte:** Ließ sich der Datenordner nicht beschreiben (Karte voll, nur lesbar oder falsche Rechte), erkannte das Plugin keinen neuen Alarm mehr: Loxone bekam statt Trockenlauf oder Überlast „keine Meldung“, SignalBot und Ansage schwiegen, und der Zwischenzähler bekam für jeden Messwert eine Fehlermeldung. Jetzt führt es Zustand und Alarme so lange in einem Zwischenordner weiter und schreibt sie zurück, sobald es geht. Überwachung, Sperre und Werte für Loxone arbeiten wie sonst, der Alarm kommt einmal, und der Healthcheck warnt vor dem Datenordner. Startet der LoxBerry in dieser Zeit neu, fehlen Zähler und Alarme seit Beginn der Störung.
- **Berichtigt – zurückgestellte Uhr:** Wurde die Uhr des LoxBerry zurückgestellt, während der Zwischenzähler schwieg, galt sein letzter Messwert so lange weiter, bis die alte Uhrzeit wieder erreicht war. Jetzt verfällt er auch dann nach „Meldung veraltet nach“, und der Alarm „keine Meldung“ kommt nach der üblichen Zeit.

## Neu in 1.0.35

- **Berichtigt – Entwässerungspumpe blieb gesperrt** (Beitrag von stefan01220, Pull Request #2): War eine Pumpe als „Hauswasserwerk“ gesperrt und wurde dann auf „Entwässerungspumpe“ umgestellt, blieb die Sperre bis zum Quittieren stehen, obwohl diese Art nie gesperrt wird. Jetzt fällt sie mit dem nächsten Durchlauf, spätestens nach einer Minute, auch ohne Messwert. Das Protokoll nennt den Grund.

## Neu in 1.0.34

- **Neu – Zustand im Healthcheck des LoxBerry:** Das Plugin meldet dem LoxBerry selbst, ob es arbeitet. Geprüft wird: Lauf im Hintergrund, Alter des letzten Messwerts jeder Pumpe, MQTT-Zuhörer, MQTT-Gateway und Befehlsbrücke. Zu sehen ist das in LoxBerry unter *Healthcheck*.
- Fehlt in der `general.json` die Angabe, ob das MQTT-Gateway von selbst startet (LoxBerry 3.0), gilt es jetzt wie bei LoxBerry selbst als eingeschaltet. Bisher meldete das Plugin dort zu Unrecht, das Gateway sei aus.
- Wird eine abgebrochene Aktualisierung wiederholt, etwa nach einem Stromausfall, kommen Einstellungen und Daten auf den Stand davor zurück.
- Springt die Uhr des LoxBerry während einer Aktualisierung zurück, ruht der Hintergrundlauf trotzdem bis zu ihrem Ende. Bisher konnte er mitten in der Aktualisierung anlaufen.

## Neu in 1.0.33

- **Schaubild im Reiter „Übersicht“:** Unter den Karten stehen je Pumpe die letzten 20 Läufe mit ihrer Leistung und die Leistung über der Laufzeit. Die Trockenlauf- und die Überlastgrenze liegen als Linie darin und lassen sich ziehen; dabei zählt das Bild, wie viele der Läufe über der Trockenlaufgrenze bleiben. Gespeichert wird erst mit „Übernehmen“. Eine Sperre lässt sich dort quittieren; Schalten ist ab Werk aus, der Probelauf zeigt Thema, Wert und Adresse für Loxone, und die letzten 20 Befehle stehen darunter.
- **Berichtigt – ungültige Angaben zur Sprachausgabe:** Steht in der Konfigurationsdatei ein ungültiger Wert (etwa der Port 0 nach einer Bearbeitung von Hand), gilt die Ansage als ausgeschaltet. Bisher arbeitete das Plugin mit dem ungültigen Wert weiter. Der gelbe Kasten über den Reitern nennt das Feld und den Stand, der wirklich gilt.
- Beschriftungen sind mit ihrem Eingabefeld verbunden: Ein Klick auf den Text setzt den Cursor in das Feld, und ein Vorleseprogramm nennt es.
- Kommt ein Eingabewert als Liste statt als Text, antwortet das Plugin mit „400“ und einer Erklärung statt mit einer PHP-Meldung.
- Reiter *Test*: Ist ein Eintrag der Sprachausgabe ungültig, nennt die Prüfzeile ihn samt Grund. Bisher stand dort nur, dass die Ansage aus ist.

## Neu in 1.0.32

- **Neuer Reiter „Übersicht“** (Beitrag von stefan01220, Pull Request #1): je Pumpe eine Karte, die sich alle zehn Sekunden erneuert, solange der Reiter zu sehen ist.
  - Leistungsskala mit den eigenen Schwellen als Bereichen (steht, trocken, Betrieb, Überlast); das Laufrad steht beim aktuellen Messwert und dreht sich, solange die Pumpe läuft. Die Bereiche sind nicht maßstäblich, eine Schwelle auf 0 hat keinen Bereich.
  - Läufe der letzten 48 Stunden (die letzten 20 mit ihrer Dauer, ältere Starts als kurzer Strich) und Laufzeit der letzten 14 Tage.
  - Ein Befund steht mit Messwert und Schwelle auf der Karte; eine Sperre lässt sich dort quittieren.
- **Pumpenwahl:** Wer nach einem Reiterwechsel eine andere Pumpe wählt, bleibt im offenen Reiter. Bisher sprang die Seite auf den Reiter zurück, mit dem sie geladen worden war.
- Startseite, Statuskacheln und die übrigen Reiter sind sonst unverändert; Messung, Befunde, Sperre und Meldungen auch.
- An einer echten Pumpe nicht gemessen.

## Neu in 1.0.31

- Gemeinsames Sprachmodul 1.5.1 (Beitrag von Liver64, AWM-Abfuhr PR #4): Ist das Plugin Sonos4Lox auf demselben LoxBerry installiert und sind dort Zonen eingerichtet, wird die Sonos-Zone (Sprachausgabe und weitere Ausgabeziele) aus einer Liste gewählt statt von Hand eingetippt. Ohne Sonos4Lox bleibt das Eingabefeld. Ein gespeicherter Zonenname, den Sonos4Lox nicht mehr kennt, bleibt erhalten und wählbar.

## Neu in 1.0.29

- **Themen-Präfix auf einem gemeinsamen Bereich (Entscheidung des Hausherrn 23.11.2026 „Nur gemeinsame Bereiche“):** Ein MQTT-Präfix, das einer der gemeinsamen Bereiche unter `haus/` ist oder darin beginnt (`haus/<bereich>` bzw. `haus/<bereich>/…` für abfahrt, abfuhr, alarm, ansage, anwesenheit, energie, fahrzeug, kalender, klima, pv, raumklima, sonne, speicher, strompreis, szene, tag, tuer, usv, wetter), weisen Speichern im Reiter *MQTT* und das Zurückspielen einer Sicherung jetzt mit Namen ab: Dort liefern die Plugins einander Zustände ohne eigenes Präfix. `haus` allein und andere Präfixe unter `haus/` (etwa `haus/fenster`) bleiben erlaubt; Groß und Klein zählen wie bei MQTT. Ist ein solches Präfix schon gespeichert, ändert sich am Betrieb nichts – das Plugin sendet weiter darunter, nennt es einmal im Protokoll, und der Reiter *Test* zeigt die Zeile „Liegt das Themen-Präfix außerhalb der gemeinsamen Bereiche unter haus/?“ rot. Liste und Texte kommen aus dem gemeinsamen Modul `haus_bereiche.php` (das Präfix gilt hier je Pumpe; der Reiter *Test* nennt die erste Pumpe im gemeinsamen Bereich).
- **Gespeicherte Einstellungen, die beim Laden nicht gelten (Entscheidung des Hausherrn 23./24.11.2026, Regeln/05 „Lade-Beanstandungen“):** Passt die Kennung einer Pumpe nicht (Großbuchstaben, Sonderzeichen, leer oder doppelt), verwendet das Plugin wie bisher eine passende, sagt es aber jetzt. Ein gelber Kasten über den Reitern nennt jetzt jedes Feld mit gespeichertem und verwendetem Wert, die Selbstprüfung im Reiter *Test* zeigt die Zeile „Gelten die gespeicherten Einstellungen beim Laden so, wie sie gespeichert sind?“ rot, und das Protokoll nennt die Namen einmal je Änderung. Bis 1.0.28 geschah das still. Speichern behält bei einem genannten Feld, das Sie nicht ändern, den gespeicherten Wert, und die angezeigten Werte übernimmt nur der Knopf „Angezeigte Werte übernehmen“ mit gesetztem Haken. Token und Zugangsdaten erscheinen in keiner Meldung mit ihrem Wert, das Protokoll nennt keinen Wert. Gemeinsames Sicherungsmodul 1.3.0.
- **Statusmeldungen an SignalBot über das gemeinsame Modul (Entscheidung des Hausherrn 24.11.2026):** Dieselben Alarmarten wie die Ansage können zusätzlich als Nachricht an das Plugin SignalBot gehen, je Art abwählbar, ab Werk aus (Reiter Einstellungen, Block „Meldungen an SignalBot“, mit Knopf „Testmeldung senden“). Thema `haus/meldung/pumpenwacht`, nie retained; dieselbe Meldung höchstens einmal in 60 Minuten, insgesamt höchstens 10 je Stunde. Nötig ist SignalBot ab 0.9.44 mit „Meldungen unter haus/meldung annehmen“. Der bisherige Weg über die Adresse von SignalBot (Alarm mit Einzelnummer) bleibt unverändert daneben bestehen.

## Neu in 1.0.28

- Gemeinsames Sprachmodul 1.5.0 (Entscheidung des Hausherrn 22.11.2026): Die Nachtruhe der Ansagen kann an Nicht-Schultagen (Samstag, Sonntag, Feiertage, Ferien) später enden. Neues Feld „Nachtruhe an Nicht-Schultagen bis“ bei „Wann gesprochen wird“, ab Werk leer: Dann gilt die Zeit, die im Plugin Ferien und Feiertage eingestellt ist (MQTT-Thema `haus/ansage/nachtruhe_frei_bis`); ohne sie endet die Nachtruhe wie an Schultagen. Ob heute ein Schultag ist, sagt `haus/kalender/heute/frei` (nur bei `haus/kalender/datum` = heute); ohne diese Aussage zählen nur Samstag und Sonntag. Dringende Ansagen übergehen die Nachtruhe wie bisher. Ohne Vorgabe und ohne eigene Zeit ändert sich nichts.
- Reiter Test: neue Zeile zum Ende der Nachtruhe an Nicht-Schultagen (Quelle der Zeit, Art des heutigen Tages).

## Neu in 1.0.27

- Die Kopfzeile zeigt jetzt die installierte Fassung in derselben Form wie alle Plugins (bisher über eine eigene Fassungsfunktion).
- **Neu – Mindestdauer der Überlast (ab Werk 0 = wie bisher):** Je Pumpe lässt sich einstellen, wie lange die Leistung ununterbrochen über der Überlast-Grenze liegen muss, bevor der Befund „Überlast“ entsteht (Reiter Einstellungen, „Überlast erst nach (s, 0 = sofort)“, ganze Sekunden von 0 bis 600). Erst dann folgen Alarm, Sperre, Ansage und Statustext. Kürzere Spitzen geben keinen Befund; der Reiter Test zeigt die Überschreitungen des Tages mit der längsten, das Protokoll nennt sie einmal je Lauf. Die Dauer kommt aus den Zeitstempeln der Messwerte; eine Lücke (kein Messwert oder ein Abstand über „Meldung veraltet nach“) beginnt sie neu. Endet eine längere Überschreitung zwischen zwei Messwerten, entsteht der Befund mit dem Messwert, der ihr Ende zeigt. Anlass: an einer Anlage kamen zwei Überlast-Alarme beim gewöhnlichen Abpumpen (1212 W über der Grenze von 1092 W für 17 und 22 s). Gemessen auf dem Arbeitsrechner (Selbsttest des Rechenkerns mit nachgebildeten Leistungsreihen, PHP 7.4 und 8.4); am Gerät nicht gemessen.
- **Geändert – jeder Alarm wird angesagt:** Bis 1.0.26 sagte der Minutentakt nur einen Alarm an, der in diesem Augenblick noch anstand; ein kurzer Alarm zwischen zwei Takten (etwa 17 s) blieb stumm. Jetzt folgt die Ansage dem Eintritt eines Alarms: jeder neue Alarm genau einmal, auch wenn er beim Takt schon vorbei ist. Wann gesprochen wird (Nachtruhe, Wiederholsperre, `haus/ansage/ruhe`), bleibt unverändert; Trockenlauf und Überlast sprechen wie bisher auch in der Nachtruhe, die übrigen Alarme werden dort nicht nachgeholt. Zwischen zwei Minutentakten sieht der Weg höchstens zwei Alarme je Pumpe. Die Meldung über SignalBot meldete schon bisher auch einen vorbeigegangenen Alarm; seit 1.0.27 auch den ersten von zwei Alarmen zwischen zwei Takten (Beginn und Ende, dieselbe Bremse von 30 Minuten je Art). Gemessen auf dem Arbeitsrechner (PHP 7.4 und 8.4); am Gerät nicht gemessen.
- **Neu – Leistung der letzten Läufe im Reiter Test:** Die Zeile „Passt die gemessene Leistung zur Überlast-Grenze?“ nennt aus den letzten 20 Läufen die typische Leistung (Median über die Laufzeit) und die höchste. Liegt die typische über 90 % der Grenze oder reißen die Spitzen sie in mindestens der Hälfte der Läufe, steht dort ein Kreuz mit dem Hinweis, Modell „frei“ zu wählen und die Grenze nach dem Typenschild zu setzen (P1 × 1,2). Am Verhalten ändert die Zeile nichts. Gezählt wird ab dem ersten Lauf nach der Aktualisierung.
- **Hilfe zum Modell:** Die Modelltabelle kennt nur die Grundfos SCALA1 3-35 und 3-45; die Hilfe sagt das jetzt beim Feld selbst.

## Neu in 1.0.26

- **Geändert – Befehlsbrücke 1.0.3:** Während einer Aktualisierung legen Wächter und Start der Befehlsbrücke nichts mehr an. Bis 1.0.2 entstanden in der Lücke `befehle/`, die Optionsdateien und die Sperrdatei, bevor die Marke den Start abwies. Gemessen in einer Nachstellung auf dem Arbeitsrechner (WSL); am Gerät nicht gemessen.
- **Gemeinsames Sprachmodul 1.4.4:** Das Modul bringt einen gemeinsamen Weg mit, die Einstellungen der Sprachausgabe in der Konfiguration zu prüfen: unbekannte Einträge verwerfen, jeden ungültigen Eintrag einzeln nennen und alles mit denselben Sätzen melden. Dieses Plugin ruft diesen Weg nicht auf; an seinem Verhalten ändert sich dadurch nichts. Gemessen auf dem Arbeitsrechner: Abschrift byte-gleich mit der Stammfassung 1.4.4, Abschnitt [ANSAGE] der Sprachdateien um die drei Sätze dieses Wegs ergänzt und gleich der Textdatei 1.4.4 (317 Schlüssel), Syntax unter PHP 7.4 und 8.4; am Gerät nicht gemessen.

## Neu in 1.0.25

- **Einstellungen sichern und zurückspielen wie in den übrigen Plugins:** Beide Knöpfe im Reiter *Einstellungen* laufen jetzt über das gemeinsame Sicherungsmodul (Fassung 1.2.11), das auch die anderen Plugins dieser Reihe benutzen. Der Knopf *Einstellungen zurückspielen* wirkt nur mit dem neuen Haken *Ja, die geltenden Einstellungen durch die Sicherung ersetzen*; ohne ihn wird nichts gelesen und nichts geändert.
- **Unbekannte Einstellungen weisen die Datei nicht mehr ab:** Eine Einstellung, die diese Fassung nicht kennt – oben, in der Sprachausgabe oder in einer Pumpe –, wird verworfen und mit ihrem Namen genannt; der Rest wird zurückgespielt. Bis 1.0.24 wurde die ganze Datei abgewiesen. Einträge der geltenden Einstellungen, die diese Fassung nicht kennt (etwa von Hand eingetragen), fallen beim Zurückspielen weg und werden ebenfalls mit Namen genannt, nie mit Wert. Beim gewöhnlichen Speichern bleiben sie stehen; bis 1.0.24 fielen sie schon beim Lesen der Konfiguration still weg.
- **Leere Werte löschen nichts:** Ein leerer Wert in der Datei überschreibt keinen bestehenden; der bisherige bleibt, und die Meldung nennt ihn. Ein leeres Aktionstoken wies bis 1.0.24 die ganze Datei ab.
- **Ältere Sicherungen:** Sicherungen ab 0.9.8 tragen das Kennzeichen des Plugins und werden weiter angenommen. Einstellungen, die eine solche Fassung noch nicht kannte, behalten ihren geltenden Wert, und die Meldung nennt sie – auch die beiden Haken der Befehlsbrücke, die bis 1.0.24 dabei auf „aus“ gingen. Aus einer Sicherung vor 1.0.0 (eine Pumpe, noch ohne Pumpenliste) wird wie bisher die eine Pumpe; die Meldung nennt das. Steht dagegen in einer Sicherung mit Pumpenliste (seit 1.0.0) eine Einstellung einer Pumpe oben statt in der Liste, wird sie wie jede unbekannte Einstellung verworfen und mit ihrem Namen genannt; bis 1.0.24 wies sie die ganze Datei ab. Sicherungen ganz ohne Kopf (bis 0.9.7) sind von einer fremden Datei nicht sicher zu unterscheiden und werden abgewiesen; bis 1.0.24 wurden sie angenommen.
- **Strenger bei der Pumpenliste:** Eine Datei mit leerer Pumpenliste oder mit zwei Pumpen derselben Kennung wird abgewiesen. Bis 1.0.24 blieb eine leere Liste still unbeachtet, und eine doppelte Kennung wurde beim nächsten Lesen still umbenannt.
- **Wie bisher:** Jeder Wert wird mit derselben Prüfung wie im Formular geprüft; eine Datei mit einem unzulässigen Wert, mit überschneidenden Themenpräfixen oder mit einem Quell-Thema, das die eigenen Themen trifft, ändert gar nichts, und alle Beanstandungen werden genannt. Eine Datei mit einem Sprechtoken wird abgewiesen, die hinterlegten Sprechtoken bleiben. Das Geheimnis des Formularmerkmals steht nie in der Sicherung. Die Zweitschrift `pumpenwacht.backup.json` neben dem Konfigordner wird bei jedem Speichern nachgezogen; nach dem Zurückspielen prüft das Plugin jetzt zusätzlich, ob sie mit der Konfiguration übereinstimmt, und sagt es, wenn nicht.
- **Was danach geschieht, steht in der Meldung:** Themen einer Pumpe, die es nach dem Zurückspielen nicht mehr gibt, werden im Broker abgeräumt; die Befehlsbrücke wird gestartet oder angehalten wie beim Speichern im Reiter *MQTT*; der Wächter übernimmt die Einstellungen mit dem nächsten Minutentakt.
- **Knopf „Dokumentation“:** `plugin.cfg` nennt jetzt `WEBSITE=` mit diesem Repository; LoxBerry übernimmt die Adresse bei der Installation und zeigt sie in der Plugin-Verwaltung als Knopf.
- **Nicht gemessen:** Diese Fassung wurde nicht auf einem LoxBerry installiert. Gemessen wurde mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4, der über einen Webserver die echten Knöpfe drückt, und mit den Sicherungen aller Vorfassungen 0.9.9 bis 1.0.24 im Arbeitsordner.
- **Sicherungsmodul 1.2.11:** Wandelt ein Plugin beim Zurückspielen eine Sicherung aus einer Textdatei um, sagt die Meldung das jetzt mit einem gemeinsamen Satz, und Mängel darin werden in allen Plugins mit denselben Bezeichnungen genannt. Dieses Plugin wandelt keine Textdateien um; an seinem Verhalten ändert sich dadurch nichts. Gemessen mit dem Prüfstand auf dem Arbeitsrechner unter PHP 7.4 und 8.4. Am Gerät nicht gemessen.

## Neu in 1.0.24

- **Reiter Einbindung in Loxone, Schritt 1 (MQTT-Gateway Fassung 1):** Der Hinweis zum Abo `…/#` sagte, das Gateway lege für die Befehle und ihre Quittungen Eingänge an. Das tut es nicht: Den Virtuellen Eingang legt man in Loxone Config mit genau dem Titel an; das Gateway ordnet nur über den Namen zu. Deutsch und Englisch berichtigt.
- Am Verhalten des Plugins ändert sich nichts. Am Gerät nicht gemessen; geprüft unter PHP 7.4 und 8.4 auf dem Arbeitsrechner.

## Neu in 1.0.23

- **Reiter Test, Zeile SignalBot:** Ist in SignalBot (ab 0.9.30) „HTTP-Endpunkt für Loxone annehmen“ aus, steht dort jetzt ein Kreuz mit dem Grund. Bis 1.0.22 stand ein Haken („erreichbar“), weil nur der Selbsttest von SignalBot gefragt wurde – und der bleibt auch bei ausgeschaltetem Endpunkt offen, während jede Meldung mit HTTP 403 `ENDPUNKT_AUS` abgewiesen wird. Gefragt wird zusätzlich die Statuszeile von SignalBot; sie löst dort nichts aus.
- Die Protokollzeile zu einer abgewiesenen Meldung nennt in diesem Fall den Schalter in SignalBot.
- Am Versand und am Weg nach Loxone ändert sich nichts. Gemessen gegen den Endpunkt von SignalBot 0.9.38 unter PHP 7.4, 8.4 und 8.5; nicht am Gerät.

## Neu in 1.0.22

- Gemeinsames Sprachmodul 1.4.3: Als LoxBerry-Wurzel aus `LBHOMEDIR` gilt für die Sprachausgabe nur noch ein Ordner mit `config/plugins`, `data/plugins` und `config/system/general.json`; bis 1.4.2 genügte `config/system`, und ein Prüfstand oder Rest mit diesem Ordner wurde wie ein LoxBerry gelesen. Auf einem LoxBerry ändert sich nichts.

## Neu in 1.0.21

- Gemeinsames Sprachmodul 1.4.2: Wird eine Ansage bewusst nicht gesprochen (gerade eben schon gesagt, gesperrt oder Ruhezeit), steht das im Protokoll jetzt so – und nicht mehr als Fehler.

## Neu in 1.0.20

- **Update:** Scheitert die Sicherung oder die Marke, bricht das Update ab und die bisherige Fassung bleibt.
- **Sprechtoken:** Ein von Hand eingetragenes Alexa- oder Google-Token wird nicht mehr vom Token des Nachbar-Plugins überschrieben.
- **Messlücke:** Eine lange Lücke im Messwert zählt nicht mehr als Laufzeit und löst keinen falschen Dauerlauf mit Sperre an einer gesunden Pumpe aus; kurze Lücken zählen weiter mit.
- **Meldungen:** Namen mit Apostroph oder `&` erscheinen in den Meldungen der Oberfläche jetzt richtig.
- **Formular:** Ein beanstandeter Tafel- oder HomePod-Name bleibt zur Korrektur im Feld stehen.

## Neu in 1.0.19

- **PHP-Fehler von Dienst und Takt landen im Protokoll.** Sie gingen bisher nach stdout, und das wirft der Minutenlauf weg. Jetzt stehen sie im Startprotokoll des Dienstes und im Protokoll des Takts.
- Vor einem Download wird jeder offene Ausgabepuffer geleert: PHP-Warnungen oder Reste landen nicht mehr in der heruntergeladenen Vorlage oder Sicherung.

## Neu in 1.0.18

- Die Oberfläche zeigt PHP-Fehler nicht mehr im Browser an: Sie verrieten Serverpfade und hätten heruntergeladene Dateien beschädigt.

## Neu in 1.0.17

* **Ansagen auch auf den offenen Dashboard-Tafeln, ab Werk an.** Mit Dashboard ab 0.9.40 und einer offenen Tafel kommt jede Ansage dieses Plugins auch dort an: Gong, Sprache und der Text groß. Ohne Dashboard oder ohne offene Tafel wird das Ziel ohne Fehler übergangen. Ausschalten: Reiter *Einstellungen*, Haken „Auch auf offenen Dashboard-Tafeln ansagen“; ein gespeichertes Aus bleibt. Es gelten dieselben Regeln wie für die Lautsprecher.
* **Gemeinsame Sprachausgabe 1.4.0.** Einstellungen und ein gespeichertes Aus bleiben, wie sie sind; am Gerät ist nichts einzurichten.

## Neu in 1.0.16

**Ab dieser Fassung sind die Sprachansagen ab Werk an, auch nach einem Update, wenn Sie die Ausgabeart nie gespeichert haben.** Eine gespeicherte Einstellung bleibt, wie sie ist, auch „aus“. **Ausschalten:** Reiter *Einstellungen*, Abschnitt Ansage bei Alarm, Ausgabeart **„aus“** wählen und speichern; das bleibt auch nach jedem weiteren Update aus.

* **Was angesagt wird:** der Beginn eines Alarms je Pumpe: Trockenlauf, Überlast (beide dringend, also auch nachts), Dauerlauf, Schaltspiel, kein Anlauf, still, ruht; jede Art mit eigenem Haken.
* **Wohin:** ab Werk zugleich Loxone Music Server (braucht seine Adresse), Google-Lautsprecher über Chromecast4lox (braucht dort ein Standardgerät oder hier den Namen) und Amazon Echo über Alexa-NG. Ein Ziel, das nicht bereitsteht, wird ohne Fehler übergangen; der Reiter *Test* sagt, was ihm fehlt. Das Sprechtoken der beiden Plugins müssen Sie nicht abschreiben: Es wird übernommen, in der Konfiguration gespeichert und nachgezogen; ein von Hand eingetragenes bleibt.
* **Wann nicht:** Nachtruhe 22 bis 7 Uhr (einstellbar, wird nicht nachgeholt; Dringendes spricht trotzdem), dieselbe Ansage höchstens einmal in 30 Minuten (einstellbar) und solange Loxone das retained MQTT-Thema `haus/ansage/ruhe` auf 1 setzt (das gilt auch für Dringendes). Die Testansage im Reiter *Test* spricht immer.
* **Der Minutenlauf wartet nicht auf Lautsprecher:** Gesprochen wird in einem eigenen Vorgang.
* **Berichtigt:** Die Zeilen der Befehlsbrücke im Protokoll tragen das Wort „Befehlsbruecke“ nur noch einmal. Der Leser der Haus-Themen hat jetzt auch beim Lesen eines Pakets eine feste Frist.
* Die Grenze „höchstens einmal in 30 Minuten“ gilt wie bisher, jetzt aus den gemeinsamen Regeln und einstellbar.


## Neu in 1.0.15

Pflegefassung der Nachtwelle (29.10.2026): die gemeinsamen Module auf dem Hausstand. Werte, Themen und Befehle bleiben,
wie sie sind; neu sind mehrere Lautsprecher gleichzeitig für die Ansagen.

* **Befehlsbrücke 1.0.2** (bisher 1.0.0): die Vorlage der MQTT-Befehle hat Windows-Zeilenenden wie die Ausfuhren der
  Loxone Config; `stop` legt als root nichts mehr an, `befehle_start.log` wird gekappt, eine leere Uhr startet den
  Dienst nicht, der Befehlsordner ist nur für das Plugin lesbar (0700).
* **Gemeinsame Sprachausgabe 1.2.1** (bisher 1.1.2) und als Ausgabeart neu **Sonos4Lox** und **SonoX** (ab Werk nicht
  gewählt, ungemessen – kein Sonos im Haus). Das Formular zeigt Zone bzw. Raum, Lautstärke und (SonoX) Sprache; der
  Reiter Test prüft, ob das Plugin installiert ist und die Zone bzw. den Raum kennt. **SonoX schickt den Ansagetext an
  Google** (Sprachausgabe dort) und antwortet erst nach der Wiedergabe (bis 30 s).
* **Mehrere Lautsprecher gleichzeitig (Sprachmodul 1.2.1):** Unter der Ausgabeart (jetzt „Ziel 1“) nimmt die Tabelle
  *Weitere Ausgabeziele (gleichzeitig)* bis zu fünf weitere Ziele auf – etwa Google-Lautsprecher (Chromecast 4 Lox NG)
  in einem Raum und Amazon Echo (Alexa-NG) in einem anderen neben dem Loxone Music Server. Die Ansage geht an alle
  eingeschalteten Ziele zugleich (eine Ansage dauert so lange wie das langsamste Ziel, höchstens 10 s, mit Sonos 30 s);
  scheitert eines, sprechen die anderen. Protokoll und Reiter Test nennen jedes Ziel, im Reiter Test gibt es je Ziel
  eine Testansage. Die bestehende Einstellung ist unverändert Ziel 1; ohne weitere Ziele verhält sich alles wie in
  1.0.14. Antwort an Loxone, MQTT-Themen und Brückenbefehl `ansage` bleiben, wie sie sind.
* **Vor einem Zurückgehen** auf 1.0.14 oder älter die weiteren Ziele entfernen: ältere Fassungen kennen die Liste nicht
  und fielen beim Laden auf die Werkseinstellung der Sprachausgabe zurück.
* **Reiter Test:** *Testansage* spricht wie bisher an alle Ziele; die Knöpfe *Testansage an Ziel n* daneben sprechen
  den Testsatz nur an diesem Ziel.
* **Reiter Test, neue Zeile „Gateway V2: sind alle Datenpunkte der Hakenliste angehakt?“** Unter MQTT-Gateway V2
  liest das Plugin `config/system/subscriptions.json` und nennt jeden Datenpunkt der Hakenliste, der dort nicht
  angehakt ist, und jeden, bei dem „Noncached“ nicht stimmt. Unter Gateway V1 und bei ausgeschalteter
  MQTT-Veröffentlichung heißt die Zeile „trifft nicht zu“.
* **Hakenliste mit Spalte „Noncached“:** `laeuft`, `befund`, `sperre` und neu `status/befehle` brauchen „Noncached“ – sonst reicht Gateway V2 einen gleichbleibenden
  Wert nach einem Neustart des Miniservers nicht neu weiter. Wer schon angehakt hat, setzt dort den Haken nach.

## Neu in 1.0.14

Umstellung auf MQTT wie im [LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt):
Werte **und** Befehle gehen über das LoxBerry-MQTT-Gateway. Der Weg über HTTP bleibt für bestehende Anlagen
erhalten.

* **Befehle über MQTT (Befehlsbrücke):** Messwert, „Sperre quittieren“ und „Pumpe angefordert“ kommen als
  `publish pumpe/befehl/watt <v.2>`, `publish pumpe/befehl/quittieren 1` und `publish pumpe/befehl/anforderung 1|0` am
  gemeinsamen Ausgang „LoxBerry MQTT-Gateway“ an. Das Präfix ist das der ersten Pumpe; jede weitere Pumpe hat
  `…/befehl/<kennung>/watt` usw. Jeder Befehl bekommt eine Quittung auf `…/quittung`, die Brücke meldet sich auf
  `<präfix>/status/befehle`. Zwei neue Haken im Reiter MQTT, **ab Werk aus**: „Befehle über MQTT annehmen“ und – nur für
  das Quittieren – „Sperre über MQTT quittieren“. Ohne den ersten Haken kommt über MQTT kein Messwert an, und das Plugin
  meldet nach 3 Minuten „keine Meldung“ (Absicht: kein stiller Ausfall). Ein Messwert für eine Pumpe mit Messwertquelle
  „MQTT“ wird über die Brücke abgelehnt (QUELLE_MQTT); ist der Zustand gerade gesperrt, wiederholt die Brücke bis 2 s.
* **Reiter Einbindung in Loxone neu geordnet:** Gateway (V1 Abo, V2 Hakenliste mit 23 Datenpunkten, laeuft/befund/sperre
  „Noncached“), Namenstabelle der einfachen Virtuellen Eingänge mit Kopierknopf, Befehle samt Knopf „Vorlage
  MQTT-Befehle“, Ausfallerkennung in beiden Richtungen, die zwei Musterseiten (Bilder neu), Gegenprobe. Die Vorlage der
  Eingänge für den MQTT-Weg (Virtuelle HTTP-Eingänge mit `http://localhost`) entfällt. Der HTTP-Weg (Endpunkt mit
  Aktionstoken, Vorlage der Steuerbefehle, Vorlage der Eingänge über HTTP) steht zugeklappt darunter und wirkt unverändert.
* **lauf_s meldet −1 statt 0,** solange kein frischer Messwert vorliegt – über MQTT, in der HTTP-Zeile und im JSON. Wer in
  einer bestehenden Anlage auf „= 0“ prüft, sieht dann −1. Die Musterseite wertet lauf_s nur bei laufender Pumpe aus.
* Reiter Test: neue Prüfzeilen „Namenstabelle“, „Befehlsbrücke“ und ihre Einrichtungsprüfung. Texte zur Altersrechnung
  in Loxone berichtigt (der Ausfall zeigt `status_zaehler`, keine Rechnung mit `status_ts`).
* Deinstallation hält die Befehlsbrücke an und tut nichts, wenn sie für ein anderes Plugin aufgerufen wird.
* Am Gerät noch nicht gemessen; Brücke, Endpunkt und Oberfläche unter PHP 7.4, 8.4 und 8.5 geprüft.

## Neu in 1.0.13

* **Englische Oberfläche, Reiter Einbindung in Loxone:** Die Erläuterung zum Wächter auf den
  Lebenszeichen-Zähler nannte den Baustein „Analogue value validation“ und warnte vor „Analogue value
  monitoring“. In der englischen Loxone Config heißen sie „Value Validator“ und „Analog Value Monitor“ –
  so stehen sie jetzt dort wie schon im Kasten und in der Typspalte. Ebenso in der Schreibweise von
  Config: Threshold Switch, Switch-On Delay, Pulse Generator, Formula, Notification, Constant und
  Virtual Output Command in den Erläuterungen, Schritten, Hinweisen und Parametern; „Virtual Output“
  auch in Schritt 1, im Kasten, in den Reitern Einstellungen und Bilanz, in den Befundtexten und in
  der Hilfe (die Einstellung „Via Loxone (virtual output)“ bleibt).
* **Zeile #8 der Seite „Pumpenwacht“:** Als Beispiel für den eigenen Zwischenzähler steht jetzt der
  Baustein „Zähler“ (englisch „Meter“) statt eines „Energiezähler-Bausteins“, den es in Loxone Config
  nicht gibt – wie im LoxBerry-Plugins Musterprojekt.
* Kein Verhalten des Plugins geändert, Vorlagen unverändert (kein neuer Import nötig).
  Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 1.0.12

Vollausstattung aus dem [LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt) mit zwei Bildern und
Schritt-für-Schritt-Anleitung.

* **Reiter Einbindung in Loxone, Schritt 7:** zwei Baustein-Listen statt einer (53 statt 17 Zeilen) –
  „Pumpenwacht“ (Wächter, Sperre, Meldung bei jedem Befund – auch „seit langem kein Lauf“ einer
  Entwässerungspumpe –, Sperrstatus mit Grund, Quittiertaste, Anforderung und der Messwert aus Loxone mit
  Sendetakt) und „Pumpenwacht Betrieb“ (Lauf, Tagesbilanz, Betriebsstunden, Netz und Zähler,
  Unterspannungsmeldung) –, je mit Kasten „So übernehmen Sie diese Seite“, Hinweisen und dem Bild der Seite
  aus dem Musterprojekt. Die Nummern der Plugin-Liste sind jetzt dieselben wie im Musterprojekt; die
  Konstante 1 an der Analogwertvalidierung ist eine eigene Zeile (#18, „En = #18“).
* **Sendetakt für den Messwert aus Loxone:** Der Virtuelle Ausgang sendet nur bei Änderung und wiederholt
  den Wert 0 nie; nach 180 s ohne Messwert meldet das Plugin „keine Meldung“. Impulsgeber 30/30 s und
  Formel I1+I2/100 (Zeilen #15/#16) halten den Wert frisch, auch bei stehender Pumpe. Schritt 1 sagt das
  jetzt; bisher hieß es, der Minutentakt schreibe den Zustand ohnehin fort.
* **Vorlagen:** Die Kommentare der drei Vorlagen (Eingänge MQTT, Eingänge HTTP, Steuerbefehle) kommen aus
  der Sprachdatei; auf Englisch sind sie englisch, die Titel bleiben deutsch. Deutsch ändert sich nichts,
  ein neuer Import ist nicht nötig.
* **Textberichtigungen:** Schritt 6 nannte die Ausfallerkennung „Baustein #6“ (jetzt #10) und behauptete,
  das Plugin veröffentliche ohne Retain (seit 1.0.4 sind laeuft, befund, sperre, sperrgrund, quittung und
  quelle_online retained); der Befund-Status kennt jetzt auch 7 = seit langem kein Lauf; die
  Benachrichtigung trägt einen festen Text statt „Text aus #9“; die Statistik ist keine eigene Zeile mehr,
  sondern ein Haken im Eigenschaftsfenster.
* Kein Verhalten des Plugins geändert. Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 1.0.11

Einbindung in Loxone: Eingang En der Analogwertvalidierung nicht negieren (Hinweis und Bild);
ohne diese Korrektur löste die Ausfallmeldung nie aus. Wer die Seite schon gebaut hat: Haken bei
‚En‘ entfernen.

## Neu in 1.0.10

Reiter „Einbindung in Loxone“ zeigt ein Bild der Bausteine aus dem gemeinsamen Musterprojekt und
verlinkt die Projektdatei.

* Unter der Baustein-Liste (Schritt 7) steht das Bild der Seite „Pumpenwacht“ aus dem
  [LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt); das Bild liegt im Plugin,
  nachgeladen wird nichts. Config kürzt lange Bausteinnamen, die vollen Namen stehen in der Tabelle.
* Baustein-Liste unverändert.
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 1.0.9

Baustein-Liste in der Schreibweise des Leitungswerkzeugs, gemeinsame Sprachausgabe 1.1.2.

* **Baustein-Liste (Reiter Einbindung in Loxone):** Die Spalte „Eingänge verbinden mit“ nennt die
  Quellen in fester Form: `V = Ausgang von pumpe_sperre (#1)` statt „V: #1 pumpe_sperre“, `I = #6`,
  `I1 = …, I2 = Ausgang E von #10` statt „Eingang 1: …, Eingang 2: …“. Die erklärenden Sätze, die in
  der Zelle standen (das NICHT vor der Steckdose, Ausgang E als Ausfallmeldung, nur ein Eingang an der
  Benachrichtigung), stehen jetzt in der Spalte Parameter. An der Analogwertvalidierung (#10) steht
  jetzt `V = …, En = Konstante 1`: in Loxone Config prüft der Baustein erst mit einer Konstante 1 an
  En (Gegenprobe am Miniserver, 08.10.2026); die Erläuterung darunter nennt die Anschlüsse. Was aus der
  eigenen Anlage kommt
  (Leistungsmesswert, Anforderung der Pumpe), bleibt in Worten. Gleiche Bausteine, gleiche Verbindungen.
* **Sprachausgabe 1.1.2:** gemeinsames Modul und Abschnitt [ANSAGE] mit 157 Sätzen. Den Satz zu einem
  unbekannten Eintrag im Block der Sprachausgabe bringt jetzt das Modul mit; die eigene Umlenkung ist
  gestrichen (gleicher Wortlaut). Dazu aus dem Modul: Zeichenzahl bei kaputtem UTF-8 in Zeichen, die
  Meldung „Port abgewiesen“ nennt das Feld nicht mehr doppelt.
* Gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 1.0.8

Kopf wie alle Hausplugins: Statusübersicht über den Reitern, Zusammenfassung oben im ersten Reiter.

* **Zusammenfassung** des Plugins in einem grünen Kasten oben im Reiter Einstellungen.
* Die Statuskacheln über den Reitern (Pumpe, Befund, Sperre, Leistung, Starts heute, Betrieb)
  bleiben, wie sie sind.
* Nur Oberfläche; gerendert unter PHP 7.4, 8.4 und 8.5, nicht am Gerät angesehen.

## Neu in 1.0.7

Ansage bei Alarm über die gemeinsame Sprachausgabe (Sprachmodul 1.1.1), ab Werk aus.
Gemessen am Prüfstand unter PHP 7.4 und 8.5 (Windows, `php -S`, Attrappen für Music Server, Alexa-NG und
SignalBot); nicht am Gerät, nicht an einem echten Lautsprecher.

* **Neu: Ansage bei Alarm.** Beginnt bei einer Pumpe ein Alarm, sagt das Plugin ihn an – Loxone Music Server,
  MusicServer4Home, eigene Adressvorlage, Alexa-NG oder Google-Lautsprecher (Chromecast 4 Lox NG). Satz:
  „Pumpenwächter: ‹Alarmart› bei ‹Pumpe›.“
* Jede Alarmart (Trockenlauf, Überlast, Dauerlauf, Schaltspiel, kein Anlauf, Quelle still, ruht) ist einzeln
  abwählbar; höchstens eine Ansage je Pumpe und Art in 30 Minuten; nie Werte im Takt.
* Läuft im Minutentakt nach dem Weg nach Loxone und nach SignalBot, unabhängig von beiden – scheitert die
  Ansage, ändert sich an Loxone und SignalBot nichts.
* Adresse und Vorlage müssen im Heimnetz liegen. Die Sprechtoken stehen nie in Seite, Protokoll oder
  Sicherung; eine Sicherungsdatei mit Sprechtoken wird abgewiesen, das gespeicherte bleibt.
* Testansage und Prüfzeile im Reiter Test. **In Loxone:** nichts zu tun.

## Neu in 1.0.6

Markierte Felder, Baustein-Liste in Hausform (Nachzug B: X-2, X-8).
Gemessen am Prüfstand unter PHP 7.4 und 8.5
(Windows, `php -S`, eine und zwei Pumpen, deutsch und englisch); nicht am Gerät.

* **Beanstandete Felder sind auch für Vorleseprogramme markiert:** Nach einer Beanstandung trägt das betroffene
  Feld – Textfeld, Auswahlfeld, Kennwortfeld, MQTT-Thema und Testwert – neben dem roten Rahmen
  (`sm-beanstandet`) auch `aria-invalid="true"`.
* **Baustein-Liste im Reiter „Einbindung in Loxone“ neu aufgebaut:** zuerst die gebrauchten virtuellen Eingänge
  mit ihrem echten Namen für die gewählte Pumpe (z. B. `sumpf_sperre`), dann die Bausteine. Das *Nicht* vor der
  Steckdose und das *Oder* vor der Benachrichtigung sind jetzt eigene Zeilen; keine Zeile verweist mehr auf eine
  spätere. Die drei Befehle der Vorlage „Pumpenwächter (LoxBerry-Plugin)“ (Sperre quittieren, Messwert liefern,
  Pumpe angefordert) stehen mit in der Liste. Die Nummern haben sich verschoben (Benachrichtigung jetzt #12).
  **In Loxone:** nichts zu tun – eine schon gebaute Logik wirkt gleich.

## Neu in 1.0.5

Verbesserungen aus dem Durchgang vom 30.09.2026 (Verbesserungsliste
`Pruefung-Durchgang-2026-09-29/VERBESSERUNGEN_OFFEN.md`). Gemessen an Attrappen
für Shelly, Broker und SignalBot unter PHP 7.4, 8.3 und 8.5; nicht am Gerät.

* **Reiter Test: „Letzter Alarm“** je Pumpe mit Art, Beginn und Ende bzw.
  „dauert an“. Die Angabe übersteht ein Update.
* **Neu, ab Werk aus: Alarm zusätzlich über SignalBot.** Beginn und Ende eines
  Alarms gehen als Signal-Nachricht hinaus, höchstens einer je Pumpe und Art in
  30 min; ein danach noch anstehender Alarm wird nachgemeldet. Empfänger ist eine
  Rufnummer oder alle Freigegebenen, wahlweise „dringend“ – für die Sumpfpumpe
  empfohlen, sonst hält SignalBot die Meldung in seiner Nachtruhe zurück. Fehlt
  oder schweigt SignalBot, geht nach Loxone genau dasselbe hinaus; Protokoll und
  Reiter Test sagen es.
* **Ein Messwert mit einem Zeitstempel bis 5 s „in der Zukunft“ gilt als
  frisch.** Springt die Uhr des LoxBerry kurz zurück (Zeitabgleich), meldete die
  Pumpenwacht bisher für einen Aufruf „keine Meldung“ (`laeuft=-1`).
* Endpunktparameter als Liste (`token[]`, `aktion[]`, `pumpe[]`, `watt[]`,
  `an[]`) werden sauber mit 400/403 abgewiesen; unter PHP 8.5 kam bisher HTTP 200
  mit PHP-Warnung und Serverpfad.
* Nach einer Beanstandung stehen die eingetippten Werte wieder im Formular, das
  Feld ist markiert; gespeichert wird nichts, das SignalBot-Token kommt nie
  zurück. „Einstellungen sichern“ warnt, wenn die eigene Sicherung das
  Zurückspielen nicht bestünde; mit SignalBot enthält die Sicherung dessen Token.

## Neu in 1.0.4

Durchgang vom 30.09.2026 mit vier Prüfern (Code, Oberfläche, Installer, MQTT).
Gemessen an Attrappen für Shelly-Werte, `mosquitto_sub`, Broker und Gateway
(mit Verlustmodell am UDP-Eingang) unter PHP 7.4, 8.3 und 8.5; nicht am Gerät.
Befunde mit Datei:Zeile:
`Pruefung-Durchgang-2026-09-29/Pumpenwacht_BEFUNDE_UND_VERBESSERUNGEN.md`.
Die Abschnitte zu älteren Fassungen darunter beschreiben den damaligen Stand.

**Alarme erreichen Loxone**

* **Nach einem Update ist die Ruhe-Überwachung sofort wieder scharf.** Bisher
  war der Alarm „Pumpe läuft gar nicht“ nach jedem Update abgeschaltet, bis die
  Pumpe wieder einmal lief.
* **Tagesbilanz, Betriebsstunden, Startzähler, Wartungsmarken und eine
  anliegende Sperre überstehen jetzt jedes Update.**
* Eine Messlücke setzt die Fristen nicht mehr zurück. Bisher verschob eine
  6-min-Lücke den Ruhe-Alarm um einen Tag, und Lücken alle 25 min verhinderten
  den Dauerlauf-Alarm ganz.
* Fällt die Messquelle aus, gehen `laeuft=-1` und `befund=5` zurückbehalten
  hinaus und werden in jedem Takt wiederholt; bei 70 % Verlust am UDP-Eingang
  zeigte Loxone den Ausfall nach 10 min in 20 von 20 Läufen (bisher 0 von 20).
* Der MQTT-Zuhörer startet nach Stopp, Konfigurationsänderung oder Absturz
  zuverlässig neu (die Sperre vererbte sich an `mosquitto_sub`).
* `OK=0` gilt jetzt nach 180 s ohne Messung (bisher 300 s). Ein aus 1.0.3
  übernommener Wert 300 wird beim Update auf 180 gesetzt.

**Messwerte und MQTT**

* Unsinnswerte (unendlich, deutlich negativ) werden verworfen; Werte bis −5 W
  gelten als 0 („steht“, Messrauschen).
* Retained sind jetzt die Zustände `laeuft`, `befund`, `sperre`, `sperrgrund`,
  `quittung`, `quelle_online`; die Alarmthemen gehen in jedem Takt hinaus, die
  übrigen bei Änderung und vollständig alle 30 Minuten.
* Ein Quell-Filter, der die eigenen Themen trifft, wird abgewiesen, und der
  Zuhörer liest eigene Themen nie als Messwert.
* Präfixwechsel und Deinstallation räumen die zurückbehaltenen Themen direkt am
  Broker ab. Vorlagen-Namen wie im Gateway (`haus/sumpf` → `haus_sumpf_…`).
* Die Sendemeldung sagt „abgeschickt“, nicht „angekommen“.

**Oberfläche**

* Nach jedem Knopf leitet die Seite um; F5 würfelt kein Token neu, legt keine
  Pumpe doppelt an und **löscht nicht mehr versehentlich die erste Pumpe**.
* Pumpe entfernen nur mit Bestätigungshaken.
* Die Sicherung enthält das Formulargeheimnis nicht mehr.
* Eingaben werden abgewiesen statt halb gespeichert; Beanstandungen nennen
  Feldnamen.
* Die Netzprobe läuft nur im Reiter Test; der Reiter Test zeigt keine falschen
  Kreuze mehr und ein Kreuz bei fehlendem Cron-Eintrag.

**Installation**

* Eine Neuinstallation spielt keine alte Zweitschrift mehr ein (neu:
  `preinstall.sh`, Reste nach `.alt`).
* Eine abgeschnittene Konfiguration überschreibt die Zweitschrift nicht.
* Nach einem Update keine Ersteinrichtungs-Hinweise mehr.

## Neu in 1.0.3 — der Minutentakt hält während einer Aktualisierung still

Der Installer legt die Cron-Datei rund eine Minute **vor** dem letzten
Hakenskript neu an. Am Gerät gemessen (08.09.2026, an einer anderen Linie,
Regeln/06): `preupgrade` 03:31:30, Cron-Datei neu 03:31:32, `postinstall`
erst 03:32:24. In dieser Lücke hat `purge_installation` den Datenordner und
den Konfigordner bereits gelöscht — die neuen Dateien liegen aber schon da.

Bis 1.0.2 fragte `cron/cron.01min` nur, ob `bin/pw_dienst.php` vorhanden ist.
In der Lücke lautete die Antwort **ja**.

### Was in der Lücke wirklich geschah — gemessen, nicht vermutet

In WSL/Ubuntu (PHP 8.3.6) nachgestellt: `preupgrade.sh` → `purge_installation`
→ neue Dateien und Cron-Datei → **ein Minutentakt** → `postinstall.sh` →
`postupgrade.sh`. Gegen 1.0.2:

| gemessen | 1.0.2 | 1.0.3 |
|---|---|---|
| Zuhörer nach dem Takt in der Lücke | **1** | 0 |
| Datenordner nach dem Takt | `dienst.lock`, `dienst.pid`, `stand.lock`, `stand.json`, Ordner der Broker-Optionsdatei | leer |
| Konfiguration in der Lücke aus der Zweitschrift geheilt | ja | nein |
| Aktionstoken nach dem Upgrade | vorhanden | vorhanden |
| drei Pumpen nach dem Upgrade | alle drei | alle drei |

**Verloren ging dabei nichts.** Die Selbstheilung greift auf dieselbe
Zweitschrift zu, aus der auch `postinstall.sh` zurückholt — anders als bei
Intercom, wo in der Lücke Stationen und Aktionstoken verlorengingen. Die
Marke ist in dieser Linie also **Vorsorge**: sie schließt das Fenster, in dem
ein Zuhörer mit halb abgeräumter Umgebung anläuft, den das letzte
Hakenskript danach nicht kennt und dessen PID-Datei gerade gelöscht wurde.

### Die Marke

* `preupgrade.sh` legt als **Erstes** `data/plugins/<ordner>.upgrade_laeuft`
  mit der Unixzeit an — **neben** dem Datenordner, weil
  `purge_installation` den Ordner selbst löscht.
* `cron/cron.01min` tut nichts, solange sie gilt: weder den Zuhörer starten
  noch rechnen. Sie gilt, solange sie jünger als eine Stunde ist; älter,
  unlesbar oder aus der Zukunft gilt sie nicht — eine abgebrochene
  Installation darf den Wächter nicht für immer stilllegen.
* **Ohne lesbare Uhr fällt die Prüfung geschlossen aus.** Liefert `date`
  nichts, gilt die Marke. Gemessen mit einer stummen `date`-Attrappe: ohne
  diese Zeile startete der Takt mitten in der Aktualisierung.
* `postupgrade.sh` ist bei dieser Linie das **letzte** Hakenskript — ein
  `postroot.sh` gibt es nicht. Es beendet einen Zuhörer, der die Marke um
  Sekunden verpasst hat (argumentweise über `/proc/<pid>/cmdline`, auch ohne
  PID-Datei), startet dann über den Minutentakt selbst und entfernt die
  Marke **danach**.
* `uninstall/uninstall` räumt sie weg.

### Warum die Marke erst nach dem Start fällt

Zwischen dem Entfernen und dem Augenblick, in dem der neue Zuhörer dasteht,
sieht ein Takt weder die Marke noch einen laufenden Zuhörer. In WSL mit 200
Takten im Abstand von 0,02 s neben den Hakenskripten gemessen, je fünf Läufe:

| Reihenfolge | Zuhörer am Ende |
|---|---|
| Start, dann Marke weg | 5 von 5 Läufen genau einer |
| Marke weg, dann Start | 5 von 5 Läufen genau einer |
| Start, dann Marke weg — **ohne die Dateisperre des Zuhörers** | 5 von 5 Läufen genau einer |
| Marke weg, dann Start — **ohne die Dateisperre** | **4 von 5 Läufen zwei** |

Bei dieser Linie hält also die `flock`-Sperre auf `dienst.lock` das Fenster
zu, nicht die Reihenfolge. Sie wird trotzdem so gebaut: die Sperrdatei
entsteht in der Lücke neu, und ein Schutz, der an einer zweiten Voraussetzung
hängt, ist einer weniger. Bei Chromecast4lox 1.3.10, das keine solche Sperre
hat, ergab die umgekehrte Reihenfolge vier Dienste.

### Die Oberfläche wird **nicht** gesperrt

Ob bei liegender Marke gesperrt wird, ist nach Regeln/06 eine Messung, keine
Regel. Gemessen: ein Seitenaufruf **und** ein angenommenes Speichern in der
Lücke lassen Aktionstoken, alle drei Pumpen und die Zweitschrift unverändert
— vorher wie nachher. Eine Sperre ohne gemessenen Schaden nimmt dem Anwender
nur die Seite.

### Der Prüfstand dazu

`Pruefung-Pumpenwacht-1.0.3/messe_marke.sh` — acht Fälle, 40 Prüfzeilen:
gegen den Stand vor dieser Fassung **8 rot**, danach **0**, zweimal gelaufen
und im Urteil Zeile für Zeile gleich. Dazu `ordnung_messen.sh` für die
Reihenfolge und `eichen_marke.sh` für die Eichung: jede Korrektur einzeln
zurückgebaut, jede wird rot. Die 57 Prüfzeilen von 1.0.2 bleiben grün.
**Nicht am Gerät gemessen.**

### Offen, nicht in dieser Fassung behoben

Dabei ist ein **zweiter Befund** aufgefallen, der nichts mit der Lücke zu tun
hat: die **Tagesbilanz überlebt kein Update.** `tage.json` liegt in
`data/plugins/<ordner>/`, und `purge_installation` räumt diesen Ordner bei
jedem Upgrade ab — gerettet wird sie nirgends. Gemessen: drei Tage vorher,
die Datei danach nicht mehr vorhanden. Der Satz im Kopf von `postupgrade.sh`,
sie *bleibe*, trifft nur auf das `rm -f` in derselben Datei zu, nicht auf den
Installer. Die Rettung gehört nach `preupgrade.sh`, **neben** den Datenordner
— sie ist eine eigene Änderung mit eigener Messung und steht noch aus.
**Nachtrag:** In 1.0.4 behoben. `preupgrade.sh` legt Tagesbilanz, Zustand
(Betriebsstunden, Starts, Wartungsmarken, letzter Lauf) und die Liste der
MQTT-Präfixe als Bestand **neben** den Datenordner; `postupgrade.sh` spielt
ihn nur bei vorhandener Marke zurück, sonst geht er nach `.alt`.

---

## Behoben in 1.0.2 — fremde Prozesse und das verlorene Aktionstoken

Zwei gemessene Befunde aus dem Bestandslauf vom 18.09.2026. Beide sind in
WSL/Ubuntu (PHP 8.3.6) nachgestellt, jede Korrektur ist einzeln
zurückgebaut worden und die Prüfung wurde dann wieder rot. **Nicht am
Gerät gemessen.**

### 1. Der Zuhörer wurde an seiner Prozessnummer erkannt, nicht an seiner Befehlszeile

`pw_dienst_pid()` fragte nur, **ob** die Nummer aus `dienst.pid` lebt
(`is_dir('/proc/<nr>')`) — nicht, **wem** sie gehört. Prozessnummern werden
wiederverwendet. Blieb eine alte PID-Datei liegen und trug ihre Zahl
inzwischen einen fremden Vorgang, beendete `preupgrade.sh` bei jeder
Aktualisierung genau den; dasselbe beim Deinstallieren. Beide Hakenskripte
laufen als root, und niemand drückt dafür einen Knopf.

Gemessen (Köder `sleep 600`, seine Nummer in `dienst.pid`):

```
vorher:  Der Zuhoerer wurde beendet (PID 395).   -> Koeder IST TOT
nachher: <INFO> Der Zuhoerer laeuft nicht.       -> Koeder lebt
```

Jetzt wird **argumentweise** erkannt (`pw_ist_dienst()`): genau zwei
Argumente, `argv[0]` ein php-Interpreter, `argv[1]` genau der Dienstpfad
dieses Plugin-Ordners, und der Prozess gehört dem eigenen Benutzer oder
`loxberry`. Ein Editor mit der Datei offen, eine Suche mit dem Pfad im
Muster, der eigene Aufruf `php pw_dienst.php stop` und der Zuhörer eines
zweiten Plugin-Ordners werden damit nie getroffen. Bauart aus APC-UPS NG
1.2.11, Midea2Lox 4.5.7 und Chromecast4lox 1.3.11.

Drei Folgen davon:

* **Geprüft wird vor jedem Signal**, auch vor dem harten. Die Prüfung steht
  in `pw_signal()` selbst — einen Aufrufer kann man beim Erweitern
  vergessen, den einen Ausgang nicht. Ein Köder, der SIGTERM nicht beachtet,
  überlebt jetzt auch das SIGKILL, das fünf Sekunden später kam.
* **`stop` beendet alle eigenen Zuhörer, nicht den einen aus der PID-Datei.**
  Mehr als einer kommt vor: räumt der Installer beim Upgrade
  `data/plugins/<ordner>` ab, verschwindet die Sperrdatei unter dem
  laufenden Zuhörer und der nächste Minutentakt startet einen zweiten.
  Gemessen: vorher blieb einer stehen und horchte weiter.
* **Der Wächter im Minutentakt findet den Zuhörer auch ohne PID-Datei.**
  Vorher meldete `status` dann „läuft nicht“, und eine Minute später liefen
  zwei.

Die beiden Hakenskripte melden außerdem, **was** geschehen ist, statt eine
Wirkung zu behaupten: `stop` gibt auch dann 0 zurück, wenn gar nichts lief.

### 2. Die Selbstheilung entschied nach Form statt nach Inhalt

Geheilt wurde, wenn die Konfigurationsdatei leer war oder nur aus einem
leeren Objekt bestand. Eine **abgeschnittene** Datei ist weder das eine noch
das andere: sie kam nie in diesen Zweig, `json_decode` gab `null`, die
Oberfläche hielt die Konfiguration für neu, würfelte ein neues Aktionstoken
und schrieb es über die Zweitschrift. Danach beantwortet der Endpunkt jede
Loxone-Adresse mit dem alten Token mit HTTP 403, und zurückrechnen lässt sich
das Token nicht.

Schlimmer: `pw_cfg_vervollstaendigen()` las die Datei **an `pw_config()`
vorbei** und schrieb die Werksvorgaben zurück. Damit ging das Token schon im
Fall `{}` verloren — dem Aktualisierungsfall, den jede bestehende Anlage
nach einem Upgrade durchläuft und eine Neuinstallation nie. Aus drei Pumpen
wurde dabei eine.

Jetzt gilt:

* **Inhalt** heißt: lesbares JSON-Objekt **und** vorhandenes Aktionstoken
  (`pw_inhalt_oder_null()`, `pw_config_hat_inhalt()`).
* Geheilt wird nur aus einer Zweitschrift, die selbst Inhalt trägt.
* Die Zweitschrift wird nie mit einem Stand ohne Aktionstoken überschrieben
  (`pw_zweitschrift_ziehen()`); gespeichert wird trotzdem, nur der Rückweg
  bleibt stehen, und das Protokoll sagt es.
* Der verdrängte Stand liegt als `pumpenwacht.json.kaputt` (0600) daneben —
  auch dann, wenn es keine Zweitschrift gibt und gar nicht geheilt werden
  kann.
* `pw_cfg_vervollstaendigen()` stößt die Heilung an, bevor es liest, und
  überschreibt eine unlesbare Datei nicht mehr mit den Vorgaben.

Bauart aus Sprachsteuerung 0.11.8 und Intercom 2.2.11.

### Der Prüfstand dazu

`Pruefung-Pumpenwacht-1.0.2/messe_pumpenwacht.sh` — vierzehn Fälle, 57
Prüfzeilen, vorher 25 rot, nachher 0. Er liest den Plugin-Ordner nur und
arbeitet in einem Wegwerfbaum unter `/tmp`. Kontrollfall `heil`: wird er rot,
misst der Prüfstand sich selbst.

---

## Neu in 1.0.0 — mehrere Pumpen

Bis 0.9.14 überwachte das Plugin **genau eine** Pumpe. Die Fassung 1.0.0
führt beliebig viele: in diesem Haus ein **Hauswasserwerk** (Grundfos SCALA1)
und eine **Sumpfpumpe** im Pumpensumpf, die grundverschieden zu behandeln
sind.

### Die Pumpenart entscheidet, ob gesperrt werden darf

| Art | sperrt? | typische Frist |
|---|---|---|
| **Hauswasserwerk** (Druckerhöhung) | **ja** | keine Ruhefrist |
| **Entwässerungspumpe** (Sumpf, Drainage) | **nie** | 48 h ohne Lauf → Meldung |

Eine trocken laufende Druckpumpe zerstört ihre Gleitringdichtung in Minuten —
sie *muss* abschaltbar sein. Eine gesperrte Sumpfpumpe dagegen bedeutet
Wasser im Keller. Deshalb ist das Sperrverbot bei der Entwässerungspumpe
**hart im Rechenkern** verankert und nicht nur ein Haken in der Oberfläche:
`pw_sperrt()` fragt zuerst die Art und gibt bei `entwaesserung` unabhängig
von jeder Einstellung `false` zurück.

Dafür bekommt sie den Befund, den ein Hauswasserwerk nicht braucht:
**„seit langem kein Lauf"**. Er entsteht gerade daraus, dass *nichts*
geschieht — eine Sumpfpumpe, die seit 48 Stunden nicht angesprungen ist, hat
einen gefallenen FI, einen klemmenden Schwimmer oder ein blockiertes Laufrad;
man merkt es sonst erst, wenn der Keller voll ist. Er meldet **nur**, wenn
schon einmal ein Lauf gesehen wurde: eine frische Installation soll nicht
Alarm geben, bevor sie etwas gemessen hat.

### Was je Pumpe getrennt geführt wird

Konfiguration, Zustand, Tagesbilanz, MQTT-Themenpräfix, Quell-Thema und die
Adresse für Loxone. Zwei Pumpen zählen **nie** auf denselben Zähler; der
Reiter *Test* prüft ausdrücklich nach, ob sich zwei Themenpräfixe
verschlucken könnten.

### Wie die Zuordnung funktioniert

Der MQTT-Zuhörer abonniert alle Quell-Themen in **einem** Prozess
(`mosquitto_sub` nimmt mehrere `-t`) und ordnet jede eintreffende Zeile nach
den **MQTT-Regeln** zu — abschnittweise, `+` deckt genau einen Abschnitt, `#`
den Rest. Ein Zeichenkettenvergleich wäre hier falsch: in diesem Haus stehen
`shelly1pmg4/#` und `shelly1pmg4-Pumpensumpf/#` nebeneinander, und ein
`strpos()` schlüge die Zeilen der zweiten der ersten zu. Passen mehrere
Filter, gewinnt der **spezifischere**. Eine Zeile, die zu keiner Pumpe
gehört, wird verworfen **und gezählt** — der Reiter *Test* zeigt die Zahl.

### Die Adresse für Loxone

Sie trägt jetzt die Kennung der Pumpe:

```
?token=…&aktion=wert&watt=<v>&pumpe=sumpf
```

**Ohne `&pumpe=` ist es die erste Pumpe — genau wie bisher.** Das ist
Absicht: in einem Miniserver stehen die Adressen in virtuellen Ausgängen,
Bausteinen und Formeln, und ein Update, das sie alle ungültig macht, hält die
Anlage an. Eine **unbekannte** Kennung wird dagegen abgewiesen
(`400 GRUND=PUMPE`) und nicht stillschweigend auf die erste umgebogen: hier
sitzt niemand davor, und ein Tippfehler in einer einzigen Adresse legte sonst
monatelang die Messwerte der einen Pumpe bei der anderen ab.

### Die Vorlagen

| Vorlage | Umfang |
|---|---|
| **MQTT** (`VI_pumpenwaechter.xml`) | **alle** Pumpen in einer Datei |
| **Ausgang** (`VQ_pumpenwaechter.xml`) | **alle** Pumpen, drei Befehle je Pumpe |
| **HTTP** (`VI_pumpenwaechter_http_<id>.xml`) | **je Pumpe eine** |

Die HTTP-Vorlage kann nicht anders: ein `VirtualInHttp` hat genau **eine**
Abfrageadresse, und die steht an der Wurzel. Mehrere Pumpen brauchen mehrere
Wurzeln, und XML hat eine.

### Bei einer Pumpe ändert sich nichts

Kein Namenszusatz in den Vorlagen, keine Pumpenwahl mit einem Knopf, kein
anderer Dateiname, dieselben Adressen. Der Zusatz erscheint erst, wenn es
etwas zu unterscheiden gibt. Eine vorhandene Konfiguration aus 0.9.14 wandert
beim ersten Lesen in die neue Form; eine Sicherung aus 0.9.14 lässt sich
weiterhin zurückspielen.

### Behoben, gefunden beim Umbau

* Die **Loxone-Vorlage** bekam nach der Wanderung die volle Konfiguration
  statt der flachen Sicht einer Pumpe — und schrieb damit **Werksvorgaben**
  in eine Datei, die der Anwender in Config einliest.
* Eine **Sicherung aus 0.9.14 mit einem einzigen Schlüssel** setzte alles
  Übrige auf Werksvorgabe zurück: Modell, Trockenlaufschwelle und Sperren
  fielen still zurück, und die Meldung sprach von „23 von 27 übernommen".
* Ein **fremder Schlüssel** im oberen Teil einer Sicherung wurde von der
  Wanderung weggeworfen, bevor die Prüfung ihn sehen konnte — die Datei galt
  als angenommen.
* `lauf_s_vortag` und `starts_vortag` meldeten für **jede** Pumpe die
  Tagesbilanz der ersten. Eine plausible Zahl am falschen Ort.
* Der **Minutentakt** lief nur für die erste Pumpe. Damit fehlten der zweiten
  Veralten-Erkennung, Ruhefrist, Lebenszeichen und Tagesbuchung.
* Die **Selbstprüfung** las den Zustand der ersten Pumpe, während sie die
  gewählte prüfte.

## Neu in 0.9.14

- **Nur Schreibweise.** Die Sprachdateien führten für sichtbare Zeichen
  noch HTML-Entitäten (`&mdash;`, `&auml;`, `&bdquo;`); jetzt stehen dort die
  Zeichen selbst — in dieser Fassung **10** Stück. Das ist der Hausbeschluss
  vom 14.08.2026: mit direkten Zeichen darf `htmlspecialchars` folgenlos
  zweimal laufen, und die Doppelmaskierung fällt als Fehlerklasse weg.
  `&nbsp;` und `&shy;` bleiben Entität (unsichtbares Zeichen im Quelltext ist
  eine Wartungsfalle), ebenso die bedeutungstragenden `&amp;`, `&lt;`, `&gt;`,
  `&quot;` und `&apos;`. **Am Verhalten ändert sich nichts.**

## Neu in 0.9.13

### Die Fehlerausgabe des Zuhörers ging ins Protokoll — und hielt es fest

`cron/cron.01min` startete den MQTT-Zuhörer mit
`nohup php … >/dev/null 2>>"$LOG"` — und `$LOG` ist `pumpenwacht.log`, also
genau das Protokoll, das die Oberfläche anzeigt. Der Zuhörer läuft danach
stunden- bis tagelang und hält diesen Deskriptor die ganze Zeit. Verschwindet
die Datei darunter — `log/plugins` liegt auf einer Ramdisk, und LoxBerrys
`log_maint` räumt zusätzlich auf —, schreibt er in einen gelöschten Inode:
keine Fehlermeldung, keine Zeile, nichts.

Am Gerät gemessen (06.09.2026): PID 924218 hielt `pumpenwacht.log` auf
Deskriptor 2 offen, auf der gelöschten Datei. Sieben Dienste dieser Anlage
taten dasselbe im selben Moment.

Die Fehlerausgabe des Zuhörers geht jetzt nach `pumpenwacht_start.log`, das
vor jedem echten Start geleert wird — dorthin kommt nur, wer wirklich startet,
also trägt die Datei genau einen Lauf. **Der Minutentakt behält das
Protokoll:** `pw_takt.php` läuft eine Sekunde und ist wieder weg, hält also
nichts fest, und was er meldet, gehört ins Protokoll.

Im Sandkasten am Gerät geprüft, in beide Richtungen: mit der alten Zeile steht
die Ausgabe des Zuhörers in `pumpenwacht.log`, mit der neuen in
`pumpenwacht_start.log`. **Am PHP-Programm ist nichts geändert** — es schreibt
sein Protokoll Zeile für Zeile und war nie betroffen.

## Wofür

Eine Kreiselpumpe verrät ihren Zustand an der Leistungsaufnahme. Aus einer
einzigen Zahl — den Watt an der Steckdose — lassen sich vier Störungen
erkennen, die sonst erst auffallen, wenn etwas kaputt ist:

* **Trockenlauf.** Eine Pumpe, die Luft statt Wasser fördert, nimmt
  **weniger** Leistung auf, nicht mehr: es ist nichts da, was beschleunigt
  werden müsste. Das ist der eine Fall, in dem eine ungewöhnlich niedrige
  Zahl die schlimmere Nachricht ist. Er zerstört die Wellendichtung innerhalb
  von Minuten und wird deshalb zuerst geprüft.
* **Überlast.** Dauerhaft zu hohe Aufnahme deutet auf Schwergang oder
  Blockade.
* **Dauerlauf.** Ein Lauf ohne Ende deutet auf ein Leck oder einen offenen
  Verbraucher.
* **Schaltspiel.** Mehr Starts je Stunde, als der Hersteller erlaubt, deuten
  auf ein Mikroleck oder ein wasserschlagendes Ventil.

Dazu kommt eine fünfte Lage, die keine Störung der Pumpe ist und trotzdem
gemeldet gehört: **es kommt kein Messwert mehr an.**

## Was es nicht tut

**Es spricht nicht mit der Pumpe.** Die Grundfos SCALA1 hat genau eine
Datenschnittstelle, nämlich Bluetooth LE für die App „Grundfos GO Remote".
Kein Ethernet, kein Modbus, kein GENIbus — die Montage- und
Betriebsanleitung führt unter „Elektrische Daten" nichts dergleichen, und der
Schaltplan kennt nur Stromeingang, Schwimmerschalter und Dreiwegeventil. Ein
offenes BLE-Protokoll ist für die SCALA nicht veröffentlicht; es gibt eines
für die Alpha3 Model B, und Grundfos schreibt dort ausdrücklich, dass schon
die Alpha2 und die Alpha3 Model A ein *anderes* Protokoll sprechen. Von der
einen auf die andere zu schließen wäre Verdacht, kein Befund.

**Es misst weder Druck noch Durchfluss.** Bis 0.9.7 nannte der Kopf des
Rechenkerns beides, und die Parameterliste führte `druck` und `fluss` mit —
ausgewertet wurde nie etwas davon. Seit 0.9.8 steht dort nur noch, was das
Plugin wirklich tut. Kommt ein Geber dazu, wird erst die Auswertung gebaut und
dann der Satz geschrieben, nicht umgekehrt.

**Es schaltet nichts.** Die Sperre ist ein Ausgang (`sperre`), den Loxone auf
die Steckdose der Pumpe legt — ob und wie, entscheidet die Loxone-Logik. Ab
Werk ist das Sperren **aus**: der Wächter misst und meldet, bis Sie ihn
scharf schalten.

**Es erfindet keine Zahlen.** Die Vorschlagswerte der Modellauswahl stammen
aus Abschnitt 8 der Montage- und Betriebsanleitung. Die 25 Starts je Stunde
sind die vom Hersteller angegebene zulässige Schalthäufigkeit, keine von mir
gewählte Grenze. Wer misst, trägt seine eigenen Zahlen ein.

## Drei Dinge, die schiefgehen und hier nicht schiefgehen sollen

**Der ausgefallene Zwischenzähler.** Kein Messwert heißt **nicht** „Pumpe
steht". Der Kern gibt in diesem Fall `-1` zurück, und der Befund heißt „keine
Meldung" — denn eine 0 sähe in Loxone aus wie eine ruhende Anlage, und
niemand sähe mehr nach. Damit das auch dann in Loxone ankommt, wenn gerade
niemand die Oberfläche aufschlägt, schreibt ein **Minutentakt** den Zustand
fort und schickt vier Lebenszeichen-Themen. Ein virtueller Eingang behält
sonst seinen letzten Wert — bei MQTT mit Retain sogar über einen Neustart des
Miniservers hinweg.

**Die Sperre, die sich von selbst löst.** Ein Trockenlauf, der sich
zurückstellt, wiederholt sich, bis die Dichtung hin ist. Deshalb bleibt die
Sperre bestehen, bis sie quittiert wird (einstellbar). Und freigegeben wird
nur bei ausdrücklicher Entwarnung: wenn ein Messwert vorliegt **und** er
unauffällig ist. Nicht schon dann, wenn gerade kein Befund gestellt werden
*kann* — sonst gäbe ausgerechnet der Ausfall des Zählers die Pumpe wieder
frei.

**Die Uhr, die zurückspringt.** Ein Raspberry ohne Echtzeituhr springt beim
ersten Zeitabgleich. Bis 0.9.7 zählten danach *alle* gespeicherten Starts als
„in der letzten Stunde", und die Pumpe wurde wegen Schaltspiel gesperrt.
Gemessen: 40 Starts im 65-Minuten-Abstand, vorher 0 im Fenster, nach einem
Rücksprung 26. Seit 0.9.8 werden Zeitstempel aus der Zukunft nicht gezählt,
bleiben aber in der Liste — und der Sprung steht im Protokoll und in der
Selbstprüfung.

## Woher der Messwert kommt — zwei Wege

Ab Werk steht die Quelle auf **Loxone**: ein Virtueller Ausgang liefert die
Watt-Zahl an den Endpunkt. Eine Aktualisierung ändert daran nichts.

Seit 0.9.9 gibt es einen zweiten Weg: **MQTT**. Hängt der Zwischenzähler
ohnehin schon am Broker — bei einem Shelly ist das der Normalfall —, hört das
Plugin dort unmittelbar mit. Der Umweg über den Miniserver entfällt damit
ganz:

```
vorher:  Zähler -> Broker -> Gateway -> Miniserver -> Virt. Ausgang
                -> HTTP -> Plugin -> Gateway -> Miniserver
jetzt:   Zähler -> Broker -> Plugin -> Gateway -> Miniserver
```

Das bringt dreierlei: der Wächter arbeitet weiter, wenn der Miniserver neu
startet; es braucht keinen Virtuellen Ausgang für den Messwert mehr; und
**Spannung, Strom und Frequenz** kommen mit — eine Unterspannung ist ein
eigener Grund, warum eine Pumpe nicht anläuft.

Dafür läuft ein Zuhörer mit (`bin/pw_dienst.php`), den der Minutentakt
nachstartet, falls er stehen sollte. Er braucht `mosquitto_sub`; das Paket
steht in `dpkg/apt`. **Eigene Zugangsdaten braucht er keine:** Benutzer und
Kennwort des Brokers liest er aus `config/system/general.json`. Damit gibt es
kein zweites Exemplar eines Kennworts, und die Sicherungsdatei enthält keines.

Sie stehen auch **nicht auf der Kommandozeile** — `/proc/<pid>/cmdline` ist
für jeden lokalen Benutzer lesbar, und dieser Prozess läuft dauernd. Sie gehen
über eine Optionsdatei mit den Rechten 0600.

## Zwei Wege nach Loxone

Für den Rückweg — die Befunde zum Miniserver — brauchen Sie ebenfalls nur
einen; der Reiter *Einbindung in Loxone* führt durch beide.

* **MQTT** ist der Regelweg. Das Plugin schiebt jede Änderung über den
  UDP-Eingang des LoxBerry-MQTT-Gateways zum Miniserver. Der Reiter erkennt,
  ob Ihr Gateway die Fassung 1 oder 2 hat, und sagt entsprechend, ob ein Abo
  von Hand einzutragen ist oder nicht.
* **HTTP** ist die Alternative ohne Gateway. Der Miniserver fragt den
  Endpunkt zyklisch ab und zerlegt eine Antwortzeile mit Suchtexten. Dafür
  gibt es eine eigene Vorlage.

Beide Vorlagen entstehen auf Knopfdruck, mit eingesetztem Wortzeichen.
Dazu kommen zwei Baustein-Listen zum 1:1-Nachbauen. „Pumpenwacht“: Schwellwertschalter
mit Verzögerung auf die Steckdose, Status für Befund und Sperre, eine Benachrichtigung
hinter zwei ODER für Sperre, jeden Befund und Ausfall, Quittiertaste, Anforderung, ein
Wächter auf den Lebenszeichen-Zähler und der Messwert aus Loxone mit Sendetakt.
„Pumpenwacht Betrieb“: Lauf, Tagesbilanz, Netz und Zähler als drei Status und eine
Unterspannungsmeldung.

Fertig verbunden stehen diese Bausteine auf den Seiten „Pumpenwacht“ und
„Pumpenwacht Betrieb“ im
[LoxBerry-Plugins Musterprojekt](https://github.com/timanders22/LoxBerry-Plugins-Musterprojekt),
einer gemeinsamen Projektdatei mit allen Plugin-Seiten und Vorlagen.

## Alarm zusätzlich über SignalBot (ab Werk aus)

Neben Loxone lässt sich ein zweiter Meldeweg einschalten (Reiter
*Einstellungen*, Abschnitt „Alarm zusätzlich über SignalBot“):

* **Was gemeldet wird:** Beginnt bei einer Pumpe ein Alarm – ein Befund
  ungleich „ok“ –, geht eine Signal-Nachricht hinaus, eine zweite, wenn er
  endet. „keine Meldung“ (die Quelle schweigt) zählt erst, wenn schon einmal
  ein Messwert kam und dann mindestens 15 Minuten keiner mehr. Eine kürzere
  Messlücke ändert an einem laufenden Alarm nichts. Die Texte kommen aus der
  Sprachdatei.
* **Wie oft:** höchstens ein Alarm je Pumpe und Art in 30 Minuten. Steht ein
  zurückgehaltener Alarm danach noch an, wird er nachgemeldet; endet er
  vorher, entfällt er samt Ende.
* **Quelle:** der Endpunkt des Plugins **SignalBot**
  (`/plugins/<ordner>/index.php?aktion=senden`, Ordner ab Werk `signalbot`)
  auf demselben LoxBerry, mit dem Aktionstoken von SignalBot, das Sie aus
  dessen Oberfläche übernehmen. Nie über dessen Dateien. Empfänger ist eine
  dort freigegebene Rufnummer oder – leer – alle freigegebenen; Gruppen kennt
  der Endpunkt nicht. Wahlweise geht der Beginn als *dringend* hinaus (durch
  die Nachtruhe von SignalBot, mit Wiederholung bis zur Quittung im Chat).
* **Wenn SignalBot fehlt oder schweigt:** gesendet wird im Minutentakt,
  *nach* dem Weg nach Loxone. Nach Loxone geht dann genau dasselbe hinaus wie
  ohne die Einstellung; das Protokoll und der Reiter *Test* (Zeile „Kommt ein
  Alarm auch über SignalBot an?“) sagen es.

Der Reiter *Test* zeigt außerdem je Pumpe den **letzten Alarm** mit Beginn,
Art und Ende. Er steht in `data/plugins/<ordner>/alarm.json` und übersteht
ein Update wie Zähler und Tagesbilanz.

## Ansage bei Alarm (seit 1.0.16 ab Werk an)

- **Seit 1.0.7:** beginnt bei einer Pumpe ein Alarm, sagt das Plugin ihn
  über die gemeinsame Sprachausgabe an (Loxone Music Server, MusicServer4Home, eigene Adressvorlage,
  Alexa-NG oder Google-Lautsprecher über Chromecast 4 Lox NG). Je Alarmart abwählbar, höchstens einmal je
  Pumpe und Art in 30 Minuten; nie Werte im Takt. Läuft neben Loxone und SignalBot, unabhängig von beiden.
  Adresse und Vorlage müssen im Heimnetz liegen; die Sprechtoken stehen in keiner Sicherung.
- Einstellungen im Reiter Einstellungen, Testansage und Prüfzeile im Reiter Test. In Loxone ist dafür
  nichts anzulegen: die Ansage legt der Minutentakt hin, gesprochen wird in einem eigenen Vorgang.

## Der Endpunkt

Er liegt im unangemeldeten Bereich und ist deshalb durch ein Wortzeichen
geschützt (`hash_equals`, fail closed).

| Aufruf | was er tut |
|---|---|
| `?token=…&aktion=wert&watt=<v>` | Messwert anliefern, rechnen, speichern, melden |
| `?token=…&aktion=stand` | alle Werte als Textzeilen |
| `?token=…&aktion=zeile` | dieselben Werte in *einer* Zeile (Befehlserkennung) |
| `?token=…&aktion=json` | dasselbe als JSON |
| `?token=…&aktion=quittieren` | Sperre von Hand aufheben |
| `?token=…&aktion=anforderung&an=1|0` | Pumpe angefordert (optional) |
| `?token=…&aktion=selftest` | nur das Wortzeichen prüfen, löst **nichts** aus |

Jeder dieser Aufrufe nimmt zusätzlich `&pumpe=<kennung>`. **Ohne die Angabe
ist es die erste Pumpe** — Adressen aus 0.9.14 tun damit unverändert dasselbe.
Eine unbekannte Kennung wird mit `400 FEHLER;OK=0;GRUND=PUMPE` abgewiesen.

Auch die Wertlieferung ist tokenpflichtig, obwohl sie „nur" einen Messwert
trägt: wer beliebige Watt-Zahlen einliefern könnte, könnte eine Sperre ohne
Quittungspflicht durch erfundene Normalwerte aufheben.

## Prüfstand

* `php webfrontend/html/pw_regel.php` — 119 Fälle des Rechenkerns, ohne
  Anlage und ohne Netz. Der Kern kennt kein Netz, keine Datei und keine Uhr,
  die ihm nicht übergeben wurde; deshalb lässt er sich vollständig ohne Pumpe
  prüfen.
* `php bin/pw_takt.php --probe` — den Zustand rechnen und zeigen, ohne etwas
  zu schreiben und ohne etwas zu senden.
* `php bin/pw_takt.php --einmal` — ein Durchlauf im Vordergrund, mit Ausgabe.
* `php bin/pw_dienst.php --selbsttest` — 20 Fälle gegen die **echten**
  Shelly-Meldungen, die am 28.08.2026 aus `mosquitto_sub` kamen: welche
  Nachricht einen Messwert trägt, welche nicht, was bei kaputtem JSON
  passiert, ob der Bauteilname (`switch:0`, `pm1:0`, `em:0`) etwas ändert.
  **Ohne Broker, ohne Zugangsdaten, ohne dass die Pumpe laufen muss** — und
  ohne zu schreiben. Läuft auch, wenn die Quelle noch auf Loxone steht:
  so lässt sich der MQTT-Weg prüfen, **bevor** man auf ihn umstellt.
  Am Ende steht ausdrücklich, was dabei *nicht* geprüft ist.
* `php bin/pw_dienst.php --probe` — zwei Minuten am Broker mithören und
  zeigen, was ankommt: welche Nachricht einen Messwert trägt und welche
  nicht. Schreibt nichts und sendet nichts. Das ist der Schritt, den der
  Selbsttest **nicht** ersetzen kann — er erreicht den Broker.
* Reiter *Test*, **Selbstprüfung** — bis zu 30 Zeilen mit Haken, Kreuz und
  Strich, für die **gewählte** Pumpe; darüber bei mehreren Pumpen eine
  Übersicht über **alle**.
  Zwei der Zeilen gelten allen Pumpen gemeinsam: ob sich zwei MQTT-Themen
  verschlucken, und ob jede eintreffende Zeile einer Pumpe gehört.
  Ein Strich ist ausdrücklich *kein* Haken: er heißt „konnte hier nicht
  gemessen werden".
* Reiter *Bilanz* — misst, ob Ihr virtueller Ausgang zyklisch oder nur bei
  Änderung sendet. Das steht in keiner Einstellung von Loxone Config.

## Ordner

```
bin/            der Minutentakt (pw_takt.php) und der MQTT-Zuhörer (pw_dienst.php)
cron/           cron.01min — hält bei liegender Upgrade-Marke ganz still,
                sonst: Wächter für den Zuhörer, danach der Takt
dpkg/apt        mosquitto-clients (nur für den MQTT-Weg)
templates/      Sprachdateien und Hilfe
webfrontend/    html = Rechenkern, Bibliothek und Endpunkt; htmlauth = Oberfläche
uninstall/      entfernt die Zweitschrift — sie trägt das Aktionstoken
```

Das **Veröffentlichen** braucht kein zusätzliches Paket: es läuft über den
UDP-Eingang des Gateways, und dafür genügt `stream_socket_client()` aus dem
PHP-Kern. Bis 0.9.7 stand dort `socket_create()`; ohne die Erweiterung
`sockets` starb der Endpunkt mit HTTP 500 und null Byte Ausgabe. Ein
virtueller Ausgang liest die Antwort nicht — der Ausfall wäre still gewesen.

`mosquitto-clients` wird **nur** für den MQTT-Weg gebraucht. Fehlt das Paket
und steht die Quelle trotzdem auf MQTT, sagt es der Reiter *Test* in einer
eigenen Zeile, statt dass der Zuhörer stumm nicht anläuft.

## Wo die Einstellungen liegen

```
config/plugins/<ordner>/pumpenwacht.json   die Konfiguration (0600)
config/plugins/<ordner>.backup.json        die Zweitschrift (0600)
data/plugins/<ordner>/stand.json           der laufende Zustand
data/plugins/<ordner>/tage.json            die Tagesbilanz, 60 Tage
data/plugins/<ordner>/mqtt_praefixe.json   die je benutzten MQTT-Präfixe
data/plugins/<ordner>/alarm.json           der letzte Alarm je Pumpe
data/plugins/<ordner>/signal.json          was schon über SignalBot gemeldet ist
data/plugins/<ordner>.upgrade_laeuft       nur während einer Aktualisierung
data/plugins/<ordner>.bestand/             nur während einer Aktualisierung:
                                           Zustand und Tagesbilanz
log/plugins/<ordner>/pumpenwacht.log       das Protokoll
```

Die Zweitschrift liegt **neben** dem Konfigordner, nicht darin: LoxBerry
entfernt `config/plugins/<ordner>/` bei Deinstallation und Neuinstallation,
und eine Sicherung im Ordner stürbe genau in dem Fall mit, für den es sie
gibt. Sie trägt das Aktionstoken und wird deshalb von `uninstall/uninstall`
gelöscht.

Die Sicherungsdatei aus dem Reiter *Einstellungen* enthält dasselbe Token.
Ohne es stünden nach dem Zurückspielen alle Felder richtig, und der
Miniserver käme trotzdem nicht an das Plugin — deshalb ist es darin, und
deshalb ist die Datei wie ein Kennwort zu behandeln. Ist sie einmal aus der
Hand gegangen, entwertet der Knopf *Neues Aktionstoken erzeugen* sie. Ist die
Meldung über SignalBot eingerichtet, enthält die Datei auch dessen Token; das
entwerten Sie in SignalBot.

## Fassung 0.9.12 — die Überschrift greift der Gateway-Fassung nicht mehr vor

Der Reiter *Einbindung in Loxone* wählt die Überschrift von Schritt 2 nach der
erkannten Gateway-Fassung. Bei **V1** heißt sie „Abo im MQTT-Gateway
eintragen", bei **V2** „Datenpunkte in den Abonnements anhaken" — beides
richtig. Die dritte Lage, *Fassung nicht lesbar*, fiel bis 0.9.11 auf die
V1-Überschrift zurück.

Der Text darunter nennt in diesem Fall ausdrücklich **beide** Möglichkeiten
(„Fassung 1: ohne den Eintrag … / Fassung 2: einzutragen ist nichts") — die
Überschrift darüber gab aber schon eine Anweisung. Für jede Anlage mit
Gateway V2, deren Fassung sich nicht lesen ließ, stand dort das Falsche, und
zwar in der größeren Schrift.

Jetzt gibt es drei Überschriften statt zwei. **Eine neutrale für alle Lagen
wäre die schlechtere Antwort gewesen:** ist die Fassung bekannt, darf und soll
der Reiter deutlich sein. Neutral wird nur der Fall, in dem wirklich nichts
bekannt ist.

Dazu sagt der Text jetzt, **wo** die Zeile hingehört — und dass danach zu
speichern ist. Zur Beschriftung des Abschnitts wird nichts behauptet: im
Bestand stehen neun „Subscriptions" gegen vier „Abonnements", und das ist
eine Angabe, kein Messwert. Belegt ist aus dem LoxBerry-Kern nur, dass das
Formular `subscriptions` heißt und die Einstellungen in
`config/system/subscriptions.json` liegen; das sichtbare Etikett hängt an der
Sprache der Oberfläche. Der Satz nennt deshalb **beide** Formen — wer nach
einem Wort sucht, das seine Oberfläche nicht kennt, sucht länger als einer,
der zwei liest.

Hinterlegt als `pw12_abo.py` im Prüfstand: alle drei Lagen einzeln
hergestellt, je Lage die richtige Überschrift verlangt, im Unbekannt-Fall
ausdrücklich **keine Anweisung** — und geeicht, das heißt der alte Zweizeiler
wird zurückgebaut und die Prüfung muss dann rot werden.

## Fassung 0.9.11 — drei Rechenfehler, ein offener Wachposten, ein Reiter, der falsche Bausteine nannte

Eine Durchsicht mit vier unabhängigen Blickwinkeln (Reiter, Rechenkern,
Hausstandard, Projektdatei der Anlage) hat 33 Befunde ergeben. Die
gewichtigsten:

**Im Rechenkern.** Ein Uhrsprung nach *vorn* — der Regelfall auf einem
Raspberry ohne Echtzeituhr — traf `lauf_s` ungebremst: 60 s Lauf, dann
NTP +3 h, und der Befund lautete *Dauerlauf*, die Sperre stand, `zeitsprung`
meldete nichts. Der Rücksprung war seit 0.9.8 abgefangen, der Vorwärtssprung
nie. `lauf_s` wird jetzt summiert und je Durchgang an `stale_s` gemessen.

Jede Lücke im Messwertstrom zählte als zusätzlicher Pumpenstart: zehn
Ausfälle des Zwischenzählers bei durchlaufender Pumpe ergaben zwölf Starts
statt einem, dazu zehn erfundene Laufdauern. Ein Übergang von oder zu
„unbekannt“ ist jetzt keiner.

Jede Mitternacht verlor die Gesamtlaufzeit einen Takt (863 940 statt
864 540 s über zehn Tage), und ein Lauf, der im Mitternachtstakt endete,
verlor seinen ganzen Anteil vor Mitternacht.

**Am Wachposten.** Das Formularmerkmal war aus dem Aktionstoken berechenbar —
und dasselbe Token steht in jeder Adresse, die der Miniserver aufruft, im
Loxone-Projekt und in beiden Vorlagen. Es hängt jetzt an einem eigenen
Geheimnis, das nirgendwohin geht. Und eine Sicherungsdatei mit geleertem
Token wird nicht mehr mit „21 von 21 übernommen“ angenommen.

**Im Reiter *Einbindung in Loxone*.** Vier der sieben Bausteinnamen gibt es in
Loxone Config nicht, obwohl der Reiter verspricht, man finde sie mit F5 unter
genau diesem Namen. Der schwerste Fall war die Ausfallerkennung: gesucht
werden musste die **Analogwertvalidierung** (Parameter *Tmc*: der Wert *muss*
sich in diesem Intervall ändern), nicht die ähnlich klingende
Analogwertüberwachung — die ist ein Bereichswächter und hätte nie gemeldet,
dass ein Zähler stehenbleibt.

Dazu: die Kommentare der Vorlagen werden in Config zum **Anzeigenamen**; sieben
der 24 waren Fließtext, der längste 202 Zeichen. Sie sind jetzt Beschriftungen
von höchstens 30 Zeichen, und eine neue Prüfzeile zählt das nach.

**Zwei Prüfungen, die nie gelaufen sind.** Der Suchweg zur Oberflächendatei
traf weder den Archiv- noch den Installationsbaum. Beide Prüfzeilen, die ihn
benutzen, zeigten deshalb einen Strich statt eines Hakens — und ein Strich ist
nicht rot, also fiel es nicht auf. Aufgefallen ist es erst, als eine dritte
Zeile denselben Weg benutzte.

Der Kern trägt jetzt 98 Prüffälle (vorher 79), die Selbstprüfung 24 Zeilen
(vorher 22). Neun Korrekturen sind geeicht: jede wird einzeln zurückgebaut,
und die Prüfung muss dann rot werden.

## Fassung 0.9.10 — der Stat-Zwischenspeicher
Die Protokollkappung (512 000 Byte) stand in
`webfrontend/html/pw_lib.php:724`. PHP merkt sich aber die Antworten von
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
Fehler wirksam, nicht nur latent**: `bin/pw_dienst.php` ruft `pw_log()` in
seiner Warteschleife. Das Protokoll wuchs auf der Ramdisk unbegrenzt weiter,
und niemand sah es.

Abhilfe: `clearstatcache(true, …)` **vor** dem Tor; der zweite Parameter
beschränkt das Leeren auf diese eine Datei. Dasselbe Muster tragen Robonect,
Saugroboter, SignalBot, Octopus, Sprachsteuerung und WärmepumpeCloud schon
länger — es ist am 29.08.2026 im ganzen Bestand nachgezogen worden.

## Lizenz

MIT — siehe `LICENSE`.
