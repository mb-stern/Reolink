# Reolink für IP-Symcon

Das Modul bindet Reolink-Kameras in IP-Symcon ab Version 8.2 ein. Für jede Kamera wird eine eigene Instanz angelegt. So lassen sich Livebilder anzeigen und Ereignisse jeder Kamera einzeln für Automationen nutzen.

**Für die Ersteinrichtung bitte zuerst eine Instanz „Reolink Discovery“ anlegen.** Sie findet Kameras und Netzwerk-Videorekorder (NVR) im lokalen Netz ohne ONVIF und zeigt bereits eingerichtete Geräte an. Direkt erreichbare Kameras lassen sich auch manuell einrichten.

## Funktionen

- **Intelligente Bewegungserkennung** – Das Modul stellt Bewegung sowie erkannte Personen, Tiere und Fahrzeuge als Symcon-Variablen bereit. Bei einer Reolink Doorbell wird auch das Klingeln als Besucherereignis erfasst.
- **Ereignisempfang** – Empfohlen ist TCP-Push. Damit empfängt Symcon Ereignisse direkt von der Kamera oder dem Rekorder, ohne dass ein Webhook eingerichtet werden muss. Alternativ stehen Polling und bei Direktkameras auch Webhooks zur Verfügung.
- **Livebild und Aufnahmen** – RTSP-Livebild als Haupt- oder Substream anzeigen, bei Ereignissen automatisch Schnappschüsse aufnehmen und die Anzahl der Archivbilder festlegen. Videoclips lassen sich lokal auf dem Visu-PC speichern.
- **Erweiterte Kamera-API** – Funktionen wie Scheinwerfer, Infrarotbeleuchtung, Sirene, Lautstärke, Aufzeichnung, PTZ und Auto-Tracking lassen sich in der Konfiguration einzeln auswählen.
- **Lichtsteuerung** – Bei Erkennung einer Person, eines Tiers oder eines Fahrzeugs ein Licht einschalten. Nachlaufzeit und optionaler Helligkeitsschwellwert sind einstellbar.
- **NVR-Unterstützung (experimentell)** – Mit den Zugangsdaten des Rekorders kann die Discovery angeschlossene Kameras auflisten und je Kanal eine Instanz anlegen. Einstellungen für einzelne Kameras und den gesamten Rekorder sind getrennt.

Der Funktionsumfang hängt von Modell, Firmware und Benutzerrechten ab. Für die bestmögliche Unterstützung empfiehlt sich eine aktuelle Gerätefirmware.

Bestehende Instanzen behalten beim Update ihre Einstellungen. Der Wechsel auf TCP-Push ist optional.

## Dokumentation

[Versionsverlauf](https://github.com/mb-stern/Reolink/blob/beta/README.md#versionsverlauf)

- [Reolink Discovery](https://github.com/mb-stern/Reolink/blob/beta/ReolinkDiscovery/README.md) – Geräte ohne ONVIF suchen und vorhandene Instanzen zuordnen.
- [Kamerafunktionen](https://github.com/mb-stern/Reolink/blob/development/Reolink/README.md#optionale-funktionen) – API-Funktionen und Variablen auswählen.
- [NVR einrichten](https://github.com/mb-stern/Reolink/blob/development/Reolink/README.md#nvr-und-kamerasuche-experimentell) – Kamerakanäle und Rekordereinstellungen getrennt steuern.
- [Ereignisempfang](https://github.com/mb-stern/Reolink/blob/development/Reolink/README.md#tcp-push) – TCP-Push, Webhook und Polling einrichten.
- [Video aufzeichnen](https://github.com/mb-stern/Reolink/blob/development/Reolink/README.md#videospeicher) – Clips auf dem Visu-PC speichern.
- [Lichtsteuerung](https://github.com/mb-stern/Reolink/blob/development/Reolink/README.md#9-lichtsteuerung) – Licht abhängig von Erkennung und Helligkeit schalten.

## Versionsverlauf

### Version 4.0 (20.12.2026)

- **Reolink Discovery** findet Kameras und Rekorder und erkennt vorhandene Instanzen.
- **Erweiterte Kamera-API** mit einzeln wählbaren Funktionen für Licht, Bild, Ton, Aufnahme und Diagnose.
- **NVR-Unterstützung (experimentell)** mit einer Instanz je Kamera und getrennten Rekordereinstellungen.
- **TCP-Push** ist der empfohlene Ereignisempfang. Bei einem Verbindungsfehler übernimmt nach erfolglosen Versuchen automatisch Polling.

### Version 3.2 (10.10.2026)
- Fehler behoben: Die Helligkeitsvariable der Lichtsteuerung ist optional. Ohne Auswahl wird unabhängig von der Helligkeit eingeschaltet und nachgetriggert. Ausgewählte ungültige Sensoren bleiben Konfigurationsfehler.

### Version 3.1 (25.09.2026)
- Bewegungsmelder-/Lichtsteuerung ergänzt – vielen Dank an [**Sol-IoTiv**](https://community.symcon.de/u/sol-iotiv) für die Umsetzung.

### Version 3.0 (16.05.2026)
- Massiver interner Umbau mit Zentralisierung der API-Konfiguration.
- Änderung der API-Abfrage. Es wird nun alle Endpunkt der Reihe nach im Sekunden-Abstand abgefragt, um eine Überlastung der API zu verhindern.
- Verbesserung der V20-Erkennung (neuere Bereiche in der API).
- Sensitivität nun für MD (Motion Detection) und AI (Artificial Intelligence) einstellbar.
- Bewegungserkennung für MD (Motion Detection) lässt sich aktivieren und deaktivieren, die voreingestellten Bereiche werden beibehalten.
- Push-Benachrichtigung lässt sich aktivieren und deaktivieren. Vorsicht, diese Funktion deaktiviert auch die komplette Bewegungserkennung von der Kamera über Webhook, nicht nur die Benachrichtigung in der Reolink-App.
- Konfigurationsformalar überarbeitet.

### Version 2.17 (02.05.2026)
- Die Auto-Tracking Funktion lässt sich nun ein- und ausschalten und der Tracking-Typ bestimmen.

### Version 2.16 (22.02.2026)
- Eine zusätzliche Variable zum deaktivieren der Besuchererkennung wurde hinzugefügt.
- Einige Fehlfunktionen unter Linux behoben, unter anderem wurden die Bilder-Kategorien beim erstellen des Moduls nicht angelegt und der aktuelle Schnappschuss nicht erstellt.
- Die Firmware-Variablen wurden beim erstellen der Instanz nicht korrekt befüllt.

### Version 2.15 (15.02.2026)
- Fehlermeldungen unter Linux behoben, dass einige Variablen nicht existieren.
- Einige Variablen wurden doppelt registriert.
- Funktion der Firmwarevariablen unter Linux verbessert.

### Version 2.14 (03.01.2026)
- Umbau auf IPSModuleStrict und Kompatibilität hochgezogen auf 8.2.
- Verbesserung der Variablenprofile zur Darstellung einer Auswahlliste

### Version 2.13 (24.12.2025)
- Kamera-Infos und Produktbild werden im Konfigurationsformular angezeigt.
- Die aktuelle Firmware wird auf https://raw.githubusercontent.com/AT0myks/reolink-fw-archive/main/README.md (inoffiziell) geprüft und eine neuere Version kann direkt im Konfigurationsformualer oder in der entsprechenden Variable heruntergeladen werden.
- Timeout-Problem bei fehlerhafter Verbindungen behoben.
- Die Kommunikation mit der Kamera kann von http auf https umgeschaltet werden.

### Version 2.12 (09.11.2025)
- Fehler beim setzen der Sensitivität behoben.
- Aktivieren/Deaktivieren der Instanz über 'REOCAM_SetInstanceStatus'  hinzugefügt.
- Anfahren der PTZ Presets über 'REOCAM_PTZ_GotoPreset' oder 'REOCAM_PTZ_GotoPresetByName' möglich.
- API-Punkt 'IR-Beleuchtung' hinzugefügt.
- Online-Check der Kamera hinzugefügt.

### Version 2.11 (28.10.2025)
- API-Abfrage und Debug-Log weiter umgebaut und vereinheitlicht.
- Zurücksetzen des Versions-Cache in die API-Funktionen eingefügt, falls Kamera nach Update die neue API unterstützt.
- Konfigurationsformular überarbeitet.

### Version 2.10 (26.10.2025)
- Einige Variablen konnten nicht über das Konfigurationsformular gelöscht werden.
- API-Punkt 'FTP-Upload', 'Sensitivität', 'Kameraaufzeichnung' und 'Sirene' hinzugefügt.
- Weitere Code-Optimierungen

### Version 2.9 (23.10.2025)
- Verbesserte Erkennung der Server-IP-Adresse im Konfigurationsformular
- Einige Variablen konnten nicht über das Konfigurationsformular gelöscht werden
- API-Punkt 'FTP-Upload' hinzugefügt

### Version 2.8 (30.09.2025)
- Neuer Schalter *Instanz deaktivieren*  
- Vollständiger Webhook-Pfad im Formular  
- Überarbeitete Debug-Ausgabe  
- Optimierte API-Abfragen

### Version 2.7 (04.09.2025)
- Neue API-Funktion *PTZ-Steuerung* (Zoom & Presets)  
- Eigene Rubrik für API-Funktionen im Formular

### Version 2.6 (25.08.2025)
- Neue API-Funktion *E-Mail-Versand*  
- Diverse interne Code-Anpassungen

### Version 2.5 (15.06.2025)
- Code-Optimierungen für LED-Parameter

### Version 2.4 (14.02.2025)
- `urlencode()`-Erweiterung für einfache Sonderzeichen

### Version 2.3 (02.01.2025)
- Fehlerbehebung bei Instanz-Erstellung  
- Verbesserte Debug-Ausgabe und API-Verarbeitung

### Version 2.2 (28.12.2024)
- Verbesserte Fehlerbehandlung in `SendApiRequest`  
- Automatische Aktualisierung der API-Werte

### Version 2.1 (22.12.2024)
- Anpassung Modulname  
- Überarbeitete Readme-URL

### Version 2.0 (07.12.2024)
- Vorbereitung auf Store-Kompatibilität  
- Diverse interne Anpassungen

### Version 1.2 (19.11.2024)
- Unterstützung für Kameras ohne Webhook (Polling)

### Version 1.1 (17.11.2024)
- Unterstützung Doorbell  
- Neue API-Funktion LED-Licht

### Version 1.0 (16.11.2024)
- Initiale Beta-Version

## Entwicklung und Tests

Lokale Tests ohne Kamerazugriff im Repository-Stamm ausführen.

```sh
php -n -d zend.assertions=1 -d assert.exception=1 tests/check.php
node tests/video.cjs
```

[Lizenz](https://github.com/mb-stern/Reolink/blob/development/Reolink/README.md#10-lizenz)
