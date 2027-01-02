# IPS-Rollo-Einzel

Zwei Symcon-Module für Rollos mit KNX: „Rollocontroller“ steuert ein Rollo, „Rollogruppe“ fährt mehrere Rollos mit einer Wippe.

## Rollocontroller

Eine Instanz steuert ein Rollo. Hier stehen alle Daten des Rollos: Sperre, Lüftungsposition, Verschattungsposition, Himmelsrichtung und die Automatik (Morgens öffnen und Abends schließen zu Zeitpunkten, die die Wohnung vorgibt, Verschattung nach Sonnenstand). Dazu optional eigene Taster und LEDs, die nur dieses Rollo bedienen.

Positionen sind überall Prozent geschlossen wie am Aktor und in Symcon: 0 = ganz offen, 100 = zu.

## Variablen der Wohnung

Wann die Rollos morgens und abends fahren, rechnet nicht das Modul. Ein Skript schreibt die beiden Zeitpunkte des Tages in zwei Variablen, und alle Rollos halten sich daran. Die Variablen liegen mit den Werten der Verschattung in einem Ordner, den jede Instanz als „Ordner mit den Variablen der Wohnung“ bekommt. Das Modul findet sie über ihren Ident, die Namen sind frei. Nötig ist der Ordner nur für Morgens öffnen, Abends schließen und Verschattung.

| Ident | Name | Bedeutung | Vorgabe |
|---|---|---|---|
| `RaufHeute` | Rauf heute | Zeitpunkt, zu dem die Rollos heute auffahren | 0 |
| `RunterHeute` | Runter heute | Zeitpunkt, zu dem die Rollos heute zufahren | 0 |
| `Automatik` | Automatik | gibt Morgens öffnen und Abends schließen für alle Rollos frei | an |
| `AutomatikVerschattung` | Automatik Verschattung | gibt die Verschattung für alle Rollos frei | an |
| `Oeffnungswinkel` | Öffnungswinkel | Grad links und rechts der Himmelsrichtung, in denen die Sonne aufs Fenster scheint | 80 |
| `Mindesthoehe` | Mindest-Sonnenhöhe | Grad über dem Horizont, ab denen verschattet wird | 10 |

Die beiden Zeitpunkte sind Zeitstempel des Tages, angezeigt wird nur die Uhrzeit. Ein Wert unter 86400 gilt als Sekunden seit Mitternacht des laufenden Tages. 0 heißt: heute nicht.

Die Schaltfläche „Fehlende Variablen der Wohnung anlegen“ im Formular oder `ROLLOCONTROLLER_EinstellungenAnlegen(ID)` legt im Ordner an, was fehlt: die Variablen mit Vorgabe und Darstellung und ein verstecktes Aktionsskript „Wert übernehmen“, damit sie sich auch in App und WebFront ändern lassen. Vorhandene Variablen und ihre Werte bleiben.

## Einstellungen der Instanz

- **Ordner mit den Variablen der Wohnung.**
- **Rollo:** Auf/Ab fahren (KNX DPT 1.008), Stopp (DPT 1), Position Höhe anfahren (DPT 5.001), Status Höhe (Variable, DPT 5.001), Sperren (DPT 1), Fahrzeit (Vorgabe 30 Sekunden), Lüftungsposition (Vorgabe 80), Himmelsrichtung (0 = Nord, 90 = Ost, 180 = Süd, 270 = West).
- **Automatik:** Morgens öffnen, Abends schließen, Abends nur bis zur Lüftungsposition (Vorgabe aus), Verschattung, Verschattungsposition (Vorgabe 80), dazu „Tasten Automatik“ und „Tasten Verschattung“: je Zeile eine Taste (Variable „Kurz“) und optional ihre LED: bei MDT die „LED Farbe“, bei Jung „LED Grün“ und „LED Rot“.
- **MDT-Taster:** Wippen kurz und lang, LEDs der Auf-Tasten und der Ab-Tasten.
- **Jung-Taster:** Wippen kurz und lang (je mit „Invertiert“), LEDs Blau, Grün auf der Auf-Seite, Grün auf der Ab-Seite.
- **Einzeltasten:** Auf kurz, Ab kurz, Ab lang.

Jede Adresse des Rollos braucht ihre eigene Instanz. Dieselbe Instanz für zwei Adressen lehnt das Modul ab, ebenso eine Adresse des Rollos als Taster.

## Variablen der Instanz

- **Position:** Position des Rollos als Rollladen. Der Schieber fährt die Position an, die Enden fahren ganz auf und ganz zu.
- **Fahrt:** Auf, Stopp, Ab. Zeigt, ob und wohin das Rollo fährt, und fährt es aus der App.
- **Sperre:** an = gesperrt. Setzt „Sperren“ am Aktor.
- **Automatik:** legt für dieses Rollo fest, ob es automatisch fährt. Aus = es folgt „Rauf heute“ und „Runter heute“ nicht. Den Schalter hat jedes Rollo, Vorgabe an.
- **Verschattung:** aus = keine Verschattung für dieses Rollo. Gibt es nur, wenn die Verschattung eingestellt ist, Vorgabe an.
- **Grund:** Text zur letzten Entscheidung, zum Beispiel „Ab: Tür Wippe 2“, „Lüften: Tür Wippe 2“, „Auf: Morgens“, „Verschattung: Sonne auf dem Fenster“, „Ab: von Extern“ oder „Gesperrt: Ab von Tür Wippe 2 nicht ausgeführt“. Versteckt, zum Auswerten im Archiv aufzeichnen.

Beide Schalter lassen sich in App und WebFront schalten und zusätzlich mit einer Taste: Jedes Telegramm einer Taste aus „Tasten Automatik“ oder „Tasten Verschattung“ schaltet den Schalter um, im Grund steht dann zum Beispiel „Automatik aus: Taste 11“. Die LED der Taste zeigt immer den Schalter, Grün = an, Rot = aus, auch nach einer Änderung in der App und nach dem Start. Bei Jung-Tastern schaltet das Modul dafür die grüne und die rote LED, Blau fasst es nicht an.

Für eine Taste je Raum trägt man dieselbe Taste und LED bei jedem Rollo des Raums ein. Die Taste gleicht dann an: Ist einer der Schalter an, gehen alle aus, sonst alle an. Die LED ist nur Grün, wenn alle an sind. Beim Druck wird sie zuerst und nur einmal gesetzt, danach schalten die Rollos. Ein Rollo ohne Verschattung hat keinen Schalter Verschattung und zählt dort nicht mit.

## Taster

- **Kurz:** fahren. In die laufende Richtung nochmal: Stopp.
- **Lang unten:** Lüftungsposition. **Lang oben:** ohne Funktion.
- MDT-Wippen senden oben = aus = auf und unten = an = ab. Jung-Wippen senden an = auf und aus = ab, lang aus = Lüftungsposition. Sendet eine Jung-Wippe umgekehrt, „Invertiert“ setzen.
- Bei Einzeltasten zählt jedes Telegramm als Druck.
- Steht das Rollo laut Aktor schon ganz offen oder ganz zu, sendet das Modul den Fahrbefehl dorthin nicht.

## LEDs

Die LEDs zeigen die Fahrt: Grün in der Richtung, in die das Rollo fährt, Blau wenn es steht. Gesendet wird nur, was sich ändert.

- **MDT** (DPT 5, eine LED je Taste): Grün 3, Blau 4.
- **Jung** (je eine DPT-1-Instanz): Blau an, wenn das Rollo steht. Grün auf der Auf-Seite an, solange es auffährt, Grün auf der Ab-Seite, solange es abfährt.

## Sperre

Gesperrt wird ein Rollo, indem „Sperren“ gesetzt wird, aus der App über die Variable „Sperre“ oder von einem anderen Gerät am Bus. Der Aktor verhindert dann selbst jede Fahrt. Das Modul liest das letzte Telegramm auf der Sperr-Adresse und schickt einem gesperrten Rollo keine Fahrbefehle, weder vom Taster noch aus der App oder von der Automatik. Der Grund sagt dann, was nicht ausgeführt wurde. Wurde die Sperre noch nie gesetzt, ist das Rollo nicht gesperrt. Wird sie eingeschaltet, während das Rollo fährt, schickt das Modul zusätzlich Stopp.

## Morgens öffnen und Abends schließen

- **Morgens öffnen:** Das Rollo fährt zum Zeitpunkt in „Rauf heute“ ganz auf. Scheint die Sonne dann schon aufs Fenster, fährt es direkt in die Verschattungsposition.
- **Abends schließen:** Das Rollo fährt zum Zeitpunkt in „Runter heute“ zu. Mit „Abends nur bis zur Lüftungsposition“ fährt es stattdessen in seine Lüftungsposition, auch von weiter unten.
- Ändert sich ein Zeitpunkt, stellen sich alle Rollos sofort um.
- **Es wird nie nachgeholt.** Gefahren wird nur in dem Moment, in dem der Zeitpunkt erreicht ist. Ein Zeitpunkt, der beim Schreiben oder nach einem Neustart schon vorbei ist, bleibt ohne Wirkung, ebenso einer von gestern.
- Jeder Zeitpunkt gilt einmal.
- Mit dem Schalter „Automatik“ legt man für jedes Rollo fest, ob es automatisch fährt. Aus heißt, das Rollo folgt den Zeitpunkten nicht. Wird er nach dem Zeitpunkt wieder eingeschaltet, fährt das Rollo erst beim nächsten.
- „Automatik“ der Wohnung gilt für alle Rollos: Morgens und abends fährt ein Rollo nur, wenn „Automatik“ der Wohnung und „Automatik“ des Rollos an sind. Die Verschattung bleibt davon unberührt.
- Ein gesperrtes Rollo fährt nicht. Der Grund sagt, warum ein Rollo zum Zeitpunkt nicht gefahren ist.

## Verschattung

Die Sonne scheint aufs Fenster, wenn sie höchstens um den Öffnungswinkel links oder rechts von der Himmelsrichtung steht und höher als die Mindest-Sonnenhöhe. Azimut und Höhe kommen aus Location Control.

- **Sonne kommt aufs Fenster:** Das Rollo fährt in die Verschattungsposition, wenn es weiter offen steht. Ein Rollo, das schon tiefer steht, bleibt.
- **Sonne geht oder Automatik Verschattung der Wohnung aus:** Das Rollo fährt ganz auf, wenn es noch in der Verschattungsposition steht. Nicht, wenn die Sonne unter die Mindest-Sonnenhöhe gesunken ist und das Rollo heute noch automatisch schließt.
- **Schalter Verschattung des Rollos aus:** keine Verschattung, ein gerade verschattetes Rollo bleibt stehen.
- Gefahren wird nur beim Wechsel. Wer ein verschattetes Rollo von Hand verstellt, behält seine Position.

## Fahrt und Position

Die Position kommt aus der Status-Variable. Ein eigenes Telegramm liefert Symcon zweimal an die Instanz, beim Schreiben und vom Bus zurück; das Modul zählt beide als eigene, solange der Wert stimmt. Der Aktor meldet nicht, ob das Rollo fährt. Das Modul leitet es aus den Telegrammen auf den Adressen des Rollos ab, auch aus denen anderer Geräte: Ein Fahrbefehl beginnt die Fahrt, ein Stopp oder die neue Position vom Aktor beendet sie. Bleibt die Meldung aus, endet die Fahrt nach der doppelten Fahrzeit. Unterwegs zeigt „Position“ das Ziel, nach einem Stopp die geschätzte Position, bis der Aktor die echte meldet. Solange der Aktor nichts gemeldet hat, spart das Modul keine Fahrt ein und gibt jeden Stopp weiter. Fährt jemand das Rollo von außen, steht „von Extern“ im Grund.

## Start

Nach dem Start gelten die beiden Zeitpunkte sofort. Danach wartet das Modul auf den Anstoß `IPS_RequestAction(ID, "Startzustand", 0)` aus einem Skript, das vorher die Position gelesen hat. Kommt er nicht, liest es sie nach 5 bis 6 Minuten selbst. Dann setzt es die LEDs und prüft die Verschattung. Auch die Rollogruppe wartet auf diesen Anstoß. Dasselbe passiert nach dem Übernehmen der Einstellungen, bei Sonne auf dem Fenster kann das Rollo dabei sofort in die Verschattungsposition fahren.

## Skripte und Gruppen

`ROLLOCONTROLLER_Befehl(ID, Befehl, Quelle)` mit den Befehlen `auf`, `ab`, `stopp` und `lueften`. Das Rollo führt den Befehl mit seiner Sperre und seiner Lüftungsposition aus, die Quelle steht im Grund. Darüber steuert auch die Rollogruppe ihre Rollos.

## Rollogruppe

Eine Instanz fährt mehrere Rollocontroller gemeinsam, zum Beispiel mit einer Wippe für den ganzen Raum. Sie bedient sich wie ein einzelnes Rollo:

- **Kurz:** alle Rollos auf oder ab. Fährt schon eines in diese Richtung, halten alle an.
- **Lang unten:** jedes Rollo fährt in seine eigene Lüftungsposition. **Lang oben:** ohne Funktion.
- Gesperrte Rollos bleiben stehen.
- **LEDs:** Grün in der Richtung, in die noch mindestens ein Rollo fährt, Blau, wenn alle stehen. Sie zeigen jede Fahrt, auch die der Automatik. Beim Druck wird die LED Grün, sobald das erste Rollo fährt. Gesendet wird nur, was sich ändert, nach dem Start und nach dem Übernehmen alles.

Eingestellt werden die Liste der Rollos und die Wippen und LEDs der Taster (MDT und Jung, wie beim Rollocontroller). Wippen und LEDs der Gruppe gehören nicht zusätzlich in die Rollocontroller. „Grund“ (versteckt) nennt den letzten Befehl, zum Beispiel „Ab: Wohnen Wippe 1“.

## Voraussetzung

- KNX-DPT-Instanzen mit „Status emulieren“: DPT 1 für Auf/Ab fahren, Stopp, Sperren, Taster und Jung-LEDs, DPT 5 für Position, Status und MDT-LEDs.
- Der Aktor meldet die Position am Ende der Fahrt und nach einem Stopp, nicht laufend unterwegs.
- Location Control für den Sonnenstand der Verschattung. Symcon ab 8.0.

## Tests

Die Tests lassen das Modul gegen einen Nachbau von Symcon mit einem simulierten Rolloaktor laufen. Die Uhr wird dafür ersetzt:

```bash
php -d disable_functions=time,microtime tests/test.php
php -d disable_functions=time,microtime tests/gruppe.php
```
