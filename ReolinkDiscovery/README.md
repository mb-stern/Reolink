# Reolink Discovery

[Kamera einrichten](../Reolink/README.md) · [Versionsverlauf](../README.md#versionsverlauf)

**Bitte zuerst eine Instanz „Reolink Discovery“ anlegen.** Eine Instanz genügt für alle erreichbaren Kameras und Rekorder im lokalen Netz.

## Geräte suchen

In der Symcon-Gerätesuche **Reolink Discovery** öffnen und **Aktualisieren** wählen. Die Suche funktioniert ohne ONVIF und ohne Anmeldung. Bei Direktkameras können die Zugangsdaten auch später in der Kamera-Instanz ergänzt werden.

Für [Kameras über einen NVR](../Reolink/README.md#nvr-und-kamerasuche-experimentell) die Zugangsdaten des Rekorders verwenden. Die NVR-Unterstützung ist experimentell.

## Kameras mit Zugangsdaten anlegen

1. In der Discovery-Instanz **Zugangsdaten (optional)** öffnen. Die Geräteadresse kontrollieren und auswählen. **Alle aufgeführten Adressen** nur verwenden, wenn alle angezeigten Ziele vertrauenswürdig sind und dasselbe Konto verwenden. Bei unterschiedlichen Konten die Geräte einzeln abfragen und jeweils direkt erstellen.
2. Benutzername und Passwort des lokalen Gerätekontos eingeben. **Geräte abfragen und Zugangsdaten vormerken** meldet sich direkt an und liest mit `GetDevInfo` Modell und Gerätetyp. Für einen NVR dessen Zugangsdaten verwenden. Die Kamera-Passwörter werden dafür nicht benötigt.
3. Die Ergebnisse kontrollieren. Über den Konfigurator einzelne Kameras oder mit **Alle erstellen** alle angebotenen Instanzen anlegen. Bei fehlgeschlagener Anmeldung oder Kanalabfrage erscheint ein Hinweis in der Statusspalte. Für diese Adresse wird keine neue Instanz angeboten, bis die Abfrage gelingt oder die Vormerkung entfernt wird.

## Ergebnisse und vorhandene Instanzen

- **Kameras am NVR** — Ein erkannter Rekorder wird mit `GetChannelstatus` abgefragt. Für jede neu erkannte Kamera erscheint eine Zeile mit Name, Modell, NVR-Adresse und Kanal. „Über NVR · Kanal 03“ entspricht API-Kanal 2. Für die erste Einrichtung ist keine separate Rekorderinstanz nötig. Bei fehlendem Modell fragt die Discovery für Online-Kanäle zusätzlich `GetChnTypeInfo` ab, soweit das Gerät dies unterstützt und das Zeitbudget reicht. Offline-Kanäle werden nur mit Modell oder Gerätekennung angeboten. Leere Anschlüsse bleiben ausgeblendet.
- **Vorhandene Instanzen** — Die Discovery übernimmt keine Passwörter aus vorhandenen Instanzen und ändert diese nicht. Bei einem bereits eingerichteten NVR werden nur zusätzliche Kameras angeboten. Ohne erneute Anmeldung können höchstens 15 Minuten alte Kanaldaten aus bestehenden Instanzen verwendet werden. Die Schaltfläche **Kameras am NVR suchen** in der Instanz aktualisiert diese Daten.
- **Gültigkeit** — Die Vormerkung gilt nur für das aktuelle Formular. Eine neue Abfrage ersetzt die vorige Vormerkung. **Vormerkung entfernen** oder erneutes Öffnen verwirft sie. Nach der Abfrage meldet die Discovery die temporäre Sitzung ab. Die Zugangsdaten stehen im Formular für die Erstellung bereit und werden in den neu erstellten Instanzen gespeichert. Suchcache und Debug enthalten keine Zugangsdaten.

## Technische Hinweise

- **Kommunikation** — Die Suche prüft HTTPS (443) und HTTP (80) parallel ohne Anmeldung für bis zu zwei Sekunden. Fehlt die HTTPS-Antwort, folgt ein weiterer Versuch mit bis zu drei Sekunden per GET. Bei „Unbestätigt“ prüft **Aktualisieren** beide Protokolle auch innerhalb des 15-Sekunden-Suchcaches erneut. Bei erreichbarem HTTPS wird dieses bevorzugt. Bei unbestätigtem Zugriff versucht die angemeldete Abfrage ausschliesslich HTTPS. Nach einem fehlgeschlagenen Login wird kein anderes Protokoll versucht. Bei HTTP werden Zugangsdaten unverschlüsselt übertragen. Die Portprüfung bestätigt keine Geräteidentität. Insbesondere bei selbstsignierten Zertifikaten die Adressen vor der Anmeldung prüfen.
- **Ohne Anmeldung** — Nur eine bekannte Modellkennung im Gerätefeld der LAN-Antwort aktiviert den NVR-Modus. Ein frei gewählter Gerätename genügt nicht. Fehlende Kameramodelle ergänzt die Discovery nach einer erfolgreichen Anmeldung in der Instanz bei der nächsten Aktualisierung.
- **Wiedererkennung** — Bei Neuanlage über die native Suche speichert das Modul einen Hash aus der gemeldeten Kennung, ersatzweise der MAC-Adresse. Bei einer IP-Änderung die Adresse manuell prüfen und korrigieren. Ältere und manuell erstellte Instanzen werden über ihre IP zugeordnet. Am NVR zählt zusätzlich der Kanal. Ein Kameratausch am selben Anschluss ändert diese Zuordnung nicht.
- **Grenzen** — Die Suche verwendet das [lokale Reolink-Protokoll](https://github.com/xannor/ha_reolink_discovery) mit UDP 2000 und Antwortport 3000. Der Port muss frei sein. Broadcasts erreichen in der Regel nur das eigene Netz. Schlafende Geräte, andere Firmwarevarianten oder Geräte ohne verwertbare Kennung können fehlen. Die Geräteangaben sind keine authentifizierten Identitätsnachweise.

[Netzwerk und erforderliche Kameradienste](../Reolink/README.md#2-voraussetzungen)
