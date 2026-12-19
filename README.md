# Reolink für IP-Symcon

Folgende Module beinhaltet das Reolink Repository:
- __Reolink__ ([Dokumentation](REOCAM))
- __Reolink Discovery__ ([Gerätesuche ohne ONVIF](REOCAM/README.md#reolink-discovery))

Integration von Reolink-Kameras in IP-Symcon. Bei Verwendung mehrerer Reolink-Kameras kann das Modul mehrfach installiert werden.

Der Schwerpunkt des Moduls liegt auf der intelligenten Bewegungserkennung für Personen, Tiere, Besucher und Fahrzeuge sowie der Verarbeitung dieser Ereignisse über TCP-Push, Webhook oder Polling. Zusätzlich stehen verschiedene Funktionen zur Kamerasteuerung und eine optionale Bewegungsmelder-/Lichtsteuerung zur Verfügung.

Version 4.0 ergänzt die manuelle Aufnahme auf Kamera oder NVR, zusätzliche Bild- und Audioeinstellungen, Gerätedaten und eine automatische Doorbell-Erkennung. [Video am Visu-PC](REOCAM/README.md#videospeicher) ermöglicht die Wiedergabe lokaler Dateien und die Aufnahme eines freigegebenen Livebild-Fensters auf dem PC.

Das Modul kann unter anderem:

- Bewegungen, Personen, Tiere, Fahrzeuge und Besucher (Doorbell) erkennen und als IP-Symcon-Variablen bereitstellen.
- Bei erkannten Ereignissen automatisch Schnappschüsse aufnehmen.
- Schnappschuss-Archive mit einstellbarer Anzahl gespeicherter Bilder erstellen.
- Einen RTSP-Stream als Main- oder Substream für das Live-Bild bereitstellen.
- Verschiedene Reolink-API-Funktionen zur Kamerasteuerung verwenden.
- Eine zusätzliche Bewegungsmelder-/Lichtsteuerung nutzen, die abhängig von Mensch, Tier oder Fahrzeug sowie optional einem Helligkeitsschwellwert ein Licht schalten kann.

Eine ausführliche Beschreibung aller Funktionen und Einstellungen befindet sich in der [Dokumentation](REOCAM).

### Entwicklungsversion 4.0

Die [Einrichtung und Kamerasuche am NVR](REOCAM/README.md#nvr-und-kamerasuche-experimentell) ist experimentell und standardmässig deaktiviert. Die Anleitung beschreibt auch die Umstellung externer PTZ-Aufrufe und die neuen Sicherheitseinstellungen.

Lokale Tests ohne Kamerazugriff mit `php -n -d zend.assertions=1 -d assert.exception=1 tests/check.php` aus dem Repository-Stamm ausführen.
