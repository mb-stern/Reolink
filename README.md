# Reolink für IP-Symcon

## Vorschau auf Version 4.0 Beta

- **Neue [Reolink Discovery](REOCAM/README.md#reolink-discovery)** – Findet Kameras und Rekorder im lokalen Netz ohne ONVIF und zeigt bereits eingerichtete Geräte an.
- **Deutlich erweiterte Kamera-API** – Lichtprogramme, Tag- und Nachtmodus, Lautstärke, Tonaufnahme, manuelle Aufzeichnung und weitere Funktionen lassen sich einzeln auswählen. Der Umfang hängt von Modell, Firmware und Benutzerrechten ab.
- **[Experimentelle NVR-Unterstützung](REOCAM/README.md#nvr-und-kamerasuche-experimentell)** – Kameras an einem Netzwerk-Videorekorder (NVR) lassen sich erstmals als eigene Instanzen einrichten. Einstellungen für einzelne Kameras und den gesamten Rekorder sind getrennt.

### Erste Einrichtung

**Bitte zuerst eine Instanz „Reolink Discovery“ anlegen.** Anschliessend in der Gerätesuche die gewünschten Kameras auswählen und erstellen. Eine Discovery-Instanz genügt für mehrere Kameras und Rekorder.

Das Modul benötigt IP-Symcon ab Version 8.2. Direkt erreichbare Kameras lassen sich auch ohne Discovery als **Reolink**-Instanz mit Kamera-IP und Zugangsdaten einrichten.

Für Kameras **über einen NVR** den Rekorder in der Discovery auswählen und seine Zugangsdaten eingeben. Anschliessend die gewünschten Kameras anhand ihrer Kanalnummer anlegen. Eine separate Rekorderinstanz ist dafür nicht erforderlich.

**Bestehende Instanzen** müssen weder neu angelegt noch auf Discovery umgestellt werden.

**TCP-Push** ist ab 4.0 der bevorzugte Weg für den Ereignisempfang. Neue Kameras und NVR-Kanäle nutzen [TCP-Push](REOCAM/README.md#tcp-push-experimentell), wenn der Medienport TCP 9000 erreichbar ist. Bestehende Instanzen behalten ihre bisherige Einstellung.

### Funktionen

Das Modul kann unter anderem:

- Bewegungen, Personen, Tiere, Fahrzeuge und Besucher (Doorbell) erkennen und als IP-Symcon-Variablen bereitstellen.
- Bei erkannten Ereignissen automatisch Schnappschüsse aufnehmen.
- Schnappschuss-Archive mit einstellbarer Anzahl gespeicherter Bilder erstellen.
- Einen RTSP-Stream als Main- oder Substream für das Live-Bild bereitstellen.
- Die Kamera über die Reolink-API steuern und [Videoclips auf dem Visu-PC speichern](REOCAM/README.md#videospeicher).
- Eine zusätzliche Bewegungsmelder-/Lichtsteuerung nutzen, die abhängig von Mensch, Tier oder Fahrzeug sowie optional einem Helligkeitsschwellwert ein Licht schalten kann.

Eine ausführliche Beschreibung aller Funktionen und Einstellungen befindet sich in der [Dokumentation](REOCAM).

### Entwicklung und Tests

Lokale Tests ohne Kamerazugriff mit `php -n -d zend.assertions=1 -d assert.exception=1 tests/check.php` aus dem Repository-Stamm ausführen.
