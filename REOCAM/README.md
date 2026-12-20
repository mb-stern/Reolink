# Reolink für IP-Symcon

## Inhaltsverzeichnis
1. [Funktionsumfang](#1-funktionsumfang)  
2. [Voraussetzungen](#2-voraussetzungen)  
3. [Software-Installation](#3-software-installation)  
4. [Einrichtung der Instanzen in IP-Symcon](#4-einrichtung-der-instanzen-in-ip-symcon)  
5. [Statusvariablen und Profile](#5-statusvariablen-und-profile)  
6. [WebFront](#6-webfront)  
7. [Webhook](#7-webhook)  
8. [Erweiterte Instanzfunktionen](#8-erweiterte-instanzfunktionen)  
9. [Lichtsteuerung](#9-lichtsteuerung)  
10. [Versionen](#10-versionen)  
11. [Lizenz](#11-lizenz)

---

## 1. Funktionsumfang

**Ab Version 4.0 bevorzugt das Modul TCP-Push für den Ereignisempfang.** Bei neuen Kameras und NVR-Kanälen prüft das Modul automatisch, ob der Medienport TCP 9000 erreichbar ist. Bei aktivem [TCP-Push](#tcp-push-experimentell) empfängt IP-Symcon Ereignisse direkt von der Kamera oder dem NVR. Dafür ist kein Webhook nötig.

Bestehende Instanzen behalten beim Update ihren bisherigen Kommunikationsweg. Wer wechseln möchte, wählt in der Instanz unter **Ereignisempfang** die Option **TCP-Push** und übernimmt die Änderung.

### Hauptfunktionen
- **Ereignisempfang** über TCP-Push oder Polling, bei Direktkameras auch über Webhook  
- **Automatische Schnappschüsse** bei jeder erkannten Bewegung  
- **Bildarchiv-Funktion** mit frei definierbarer Anzahl gespeicherter Bilder  
- **Intelligente Bewegungserkennung** (Person, Tier, Fahrzeug, Besucher) als IP-Symcon-Variablen  
- **Zusätzliche Bewegungsmelder-/Lichtsteuerung** mit frei wählbaren Auslösern (Mensch, Tier, Fahrzeug), Helligkeitsschwellwert und Nachlaufzeit  
- **RTSP-Stream-Integration** (Main- oder Substream auswählbar)  
- **API-Funktionen** zur Kamerasteuerung:
  - LED-Licht (Ein/Aus, Helligkeit, Automatik)
  - E-Mail-Benachrichtigung
  - PTZ-Steuerung mit Presets und Zoom
  - IR-Beleuchtung
  - Push-Benachrichtigung
  - FTP-Upload
  - Sirene / Audio-Alarm
  - Kameraaufzeichnung
  - Bewegungserkennung und Sensitivität
  - AI-Sensitivität (Person, Fahrzeug, Tier)
  - Auto-Tracking
  - Firmware-Prüfung mit Online-Abgleich
- **Automatische Webhook-Erstellung** in IP-Symcon  
- **Optimierte IP-Adress-Erkennung** (Sollte nun auch unter Linux-Systemen funktionieren)

### Unterstützte Kameras (getestet)
| Modell | Webhook | Bemerkung |
|--------|----------|-----------|
| Reolink Duo 2 | ✅ | Voll unterstützt |
| Reolink RLC-810A | ✅ | Empfohlen |
| Reolink Doorbell | ✅ | Besuchervariable bei erkanntem Modell automatisch aktiv |
| Reolink E1 Outdoor | ⚠️ | Nur bestimmte Hardware-Revisionen |
| Reolink RLC-520A | ✅ | Voll unterstützt |
| Reolink E1 Zoom | ✅ | Unterstützt PTZ |
| Reolink E540 | ✅ | Voll unterstützt |
| Reolink Duo 2V PoE | ✅ | Voll unterstützt |


> ⚠️ **Akkubetriebene Modelle** (z. B. *Argus-Reihe*) sind nicht konstant mit dem WLAN verbunden, unterstützen keine Webhooks und sind daher nicht mit dem Modul kompatibel.

---

## 2. Voraussetzungen

IP-Symcon ab Version 8.2 und eine lokale Reolink-API werden benötigt. Modell, Hardwareversion und Firmware bestimmen, welche Dienste verfügbar sind. Siehe [Reolink-Kompatibilität](https://support.reolink.com/articles/900000617826-Which-Reolink-Products-Support-CGI-RTSP-ONVIF/) und [Porteinstellungen](https://support.reolink.com/articles/900000621783-How-to-Configure-Reolink-Ports-Settings/).

| Ziel | Was muss eingeschaltet oder erreichbar sein? |
|---|---|
| Discovery | Gerät einschalten und mit dem lokalen Netz verbinden. IPv4-Broadcast von Symcon zum Gerät über UDP 2000 und Antworten an UDP 3000 zulassen. WLAN-Client-Isolation und VLAN-Grenzen können die Suche verhindern. ONVIF und Login sind für die Suche entbehrlich. |
| API und Schnappschüsse | Unter **Netzwerk → Erweitert → Porteinstellungen** HTTPS (TCP 443) oder HTTP (TCP 80) aktivieren. Das Modul verwendet die Standardports. Passenden Dienst und lokales Konto mit den benötigten Rechten wählen. Am NVR zählen die Adresse und das Konto des Rekorders. |
| Livebild | RTSP (TCP 554) an Kamera bzw. NVR einschalten. Bei Problemen zuerst den Substream testen. |
| Erkennung | Gewünschte Erkennungsarten, Zonen und Zeitpläne am Gerät prüfen. In Symcon die Erkennungsvariablen einschalten. Bei Direktkameras Webhook, TCP-Push oder Polling wählen. Am NVR stehen TCP-Push und Polling zur Verfügung. |
| E-Mail, Push, FTP und Aufnahme | Empfänger, App, FTP-Ziel bzw. Speicher und Zeitpläne am Gerät einrichten. Am NVR zusätzlich den Hauptschalter prüfen. |
| Webhook | Die Kamera muss den Symcon-Server unter der angezeigten Adresse erreichen können (lokal TCP 3777). Keine Portweiterleitung ins Internet einrichten. [Einrichtung](#7-webhook) |

### Bestehende Installationen

Bestehende Instanzen behalten IDs und Einstellungen. Die Suche zeigt auch manuell angelegte Kameras als **Eingerichtet** an. Sie ändert weder Zugangsdaten noch Adressen. Beim ersten Anwenden nach dem Update prüft das Modul die Befehlsvarianten erneut. Für jede Funktion mit zwei Varianten versucht es zuerst die neuere Leseabfrage, danach bei Bedarf Legacy. Dabei ändert es keine Kameraeinstellungen. Das ausdrückliche Abschalten einer zuvor aktiven Anzeigeoption kann die zugehörigen Variablen oder Archive entfernen.

---

## 3. Software-Installation

Das Modul kann direkt über den **IP-Symcon Module Store** installiert werden.

---

## 4. Einrichtung der Instanzen in IP-Symcon

### Instanzen anlegen

**Bitte zuerst eine Instanz „Reolink Discovery“ anlegen.** Anschliessend die [Gerätesuche](#reolink-discovery) öffnen. Dort lassen sich eine oder mehrere Kameras auswählen und als eigene Instanzen erstellen. Bereits eingerichtete Kameras müssen nicht erneut angelegt werden.

- **Direktkamera ohne Discovery** – Unter **Instanz hinzufügen** das Modul **Reolink** wählen, Kamera-IP, Benutzername und Passwort eintragen und die Änderungen übernehmen.
- **Kamera über NVR (experimentell)** – In der Discovery den Rekorder auswählen und mit dessen Zugangsdaten die Kameras abfragen. Für jeden gewünschten Kanal eine Instanz erstellen. Die Discovery setzt den NVR-Modus und die Kanalnummer. Die Rekorder-IP allein aktiviert diesen Modus in einer manuell angelegten Direktkamera nicht. [Einrichtung am NVR](#nvr-und-kamerasuche-experimentell)

### Konfigurationsparameter

| Name | Beschreibung |
|------|---------------|
| **Webhook** | Bei Direktkameras den Pfad prüfen und über die Schaltfläche oder manuell eintragen. |
| **Instanz aktivieren** | Deaktiviert die Instanz temporär, um Fehlermeldungen zu vermeiden. |
| **Kamera-API** | Neue Instanzen prüfen automatisch zuerst HTTPS. Bleibt der Verbindungsaufbau zweimal erfolglos und antwortet HTTP, erscheint ein Hinweis auf die unverschlüsselte Verbindung. Bei aktiven HTTP-Instanzen erscheint **Auf HTTPS umstellen**, wenn die Kamera über HTTPS antwortet. Erst nach erfolgreicher HTTPS-Anmeldung mit den gespeicherten Zugangsdaten wechselt die Kamera-API. Die Webhook-Adresse bleibt unverändert. Bei bestätigtem HTTPS, aktivierter Zertifikatsprüfung in der neuen Instanz oder einem Anmeldefehler gibt es keinen automatischen Wechsel auf HTTP. |
| **IP-Adresse** | IP-Adresse der Kamera. |
| **Benutzername** | Benutzername für den Zugriff. |
| **Passwort** | Passwort des lokalen Gerätekontos. |
| **Stream-Typ** | Auswahl zwischen *Mainstream* und *Substream*. Achtung: *Mainstream* ist oft H.265-codiert und kann von IP-Symcon nicht direkt angezeigt werden. |
| **API-Funktionen** | Gewünschte Funktionen auswählen. Eine Zeile zeigt weitere Informationen an. Unter **Technische Details** stehen Befehlsvarianten und API-Cache. |
| **Ereignisempfang** | Oben im Formular TCP-Push, Webhook oder Polling wählen. Bei Polling erscheint das Intervall, bei Webhook der Pfad und **Webhook an Kamera senden**. NVR-Kanäle bieten TCP-Push und Polling. |
| **Intelligente Bewegungserkennung** | Erstellt Variablen für Personen, Tiere, Fahrzeuge, Bewegung und Besucher. |
| **Schnappschüsse anzeigen** | Zeigt den letzten Schnappschuss jeder Erkennungsart. |
| **Bildarchive anzeigen** | Erstellt Archive mit Schnappschüssen; Anzeige über separate Verlinkung im WebFront. |
| **Anzahl Archivbilder** | Maximale Bildanzahl pro Archiv (Standard 20). |
| **Webhook-Test anzeigen** | Nur für den Testalarm der Webhook-Funktion. Für TCP-Push eine echte Erkennung auslösen. |
| **Besuchererkennung manuell aktivieren** | Bei einem erkannten Doorbell-Modell erstellt das Modul die Besuchervariable automatisch. Der Schalter bleibt für Geräte ohne eindeutige Modellangabe verfügbar. |
| **Lichtsteuerung aktivieren** | Aktiviert die zusätzliche Lichtsteuerung. Die normale Kamera-Erkennung bleibt davon unabhängig. |
| **Mensch / Tier / Fahrzeug als Auslöser** | Legt fest, welche Erkennungsarten die Lichtsteuerung auslösen dürfen. Mehrere Arten können kombiniert werden. |
| **Schaltvariable** | Boolean-Variable mit Standardaktion oder Aktionsskript. Sie wird über `RequestAction` ein- und ausgeschaltet. |
| **Helligkeitsvariable** | Numerische Variable eines Helligkeitssensors in lux. |
| **Einschalten unter Schwellwert** | Einschalten und Verlängern der Nachlaufzeit erfolgt nur bei einer Helligkeit unterhalb dieses Werts. Standard: 30 lux. |
| **Nachlaufzeit** | Zeit seit der letzten passenden Erkennung bis zum Ausschalten. Standard: 120 Sekunden. |

---

### Optionale Funktionen

Bei neuen Instanzen sind alle Einträge unter **API-Funktionen** ausgeschaltet. Das gilt auch für die Discovery und NVR-Kanäle. Die gewünschten Einträge aktivieren und übernehmen. Bestehende Instanzen behalten ihre Auswahl. Der separate Schalter **API-Diagnose** direkt unter **Technische Details** steuert die neun Diagnosevariablen. Beim Ausschalten werden diese Variablen entfernt. Die interne Verbindungsüberwachung bleibt aktiv.

Neue Objekte erhalten feste Positionen. Gerätestatus und Stream stehen im Bereich 10–19, Bewegungserkennung und Bilder bei 20–49, Kamerafunktionen bei 200–299, NVR-Schalter bei 300–399 und die API-Diagnose bei 400–408. Vorhandene Positionen bleiben erhalten.

Beim Übernehmen legt das Modul die ausgewählten API-Variablen sofort an und entfernt abgewählte Variablen. Auch bei einer nicht erreichbaren Kamera ist die Auswahl damit sofort sichtbar. Die zusätzlichen Gerätefunktionen werden erst nach einer gültigen Antwort bedienbar. Eine fehlende Antwort wird nach fünf Minuten erneut geprüft. Schreibbefehle werden zurückgelesen. Die Verfügbarkeit hängt von Gerät, Firmware und Benutzerrechten ab.

| Funktion | Bedeutung |
|---|---|
| Manuelle Aufnahme | `GetManualRec` und `SetManualRec` starten oder stoppen eine Aufnahme auf der Kamera oder dem NVR. Beim Start werden 600 Sekunden angefordert. Der Zeitplan bleibt unverändert. |
| Lautsprecher und Tonaufnahme | `GetAudioCfg` steuert die Lautstärke bei unterstützter CGI-Schnittstelle. `GetEnc` und `SetEnc` schalten die Audiospur des Kamerastreams. |
| Tag und Nacht | `GetIsp` und `SetIsp` wählen Automatik, Farbe oder Schwarzweiss. |
| Status-LED und Lichtprogramme | Die Betriebsanzeige nutzt `GetPowerLed`. Zusätzliche Scheinwerfermodi erscheinen nur bei explizit gemeldeter Modusliste. |
| PTZ-Rückkehr | `SetPtzGuard` schaltet die automatische Rückkehr zu einer zuvor in Reolink gespeicherten Ruheposition. |
| Speicher, WLAN und Push-Status | Nur lesend. Zeigt Datenträgerstatus, Belegung, den unveränderten WLAN-Signalwert und den geräteweiten Push-Status an. Bei NVRs betreffen diese Angaben den Rekorder. |
| Akku und NVR-Kamera | `GetBatteryInfo` liefert den Akkustand. `GetChnTypeInfo` ergänzt Modell, Hardware und Firmware des ausgewählten Kanals. |
| Ereignisse | Bei Polling oder TCP-Ausfall liest `GetEvents` auch allgemeine Bewegung und Klingeln, soweit verfügbar. Fehlen KI-Daten, verwendet das Modul `GetAiState`. Bei aktivem TCP-Abo läuft keine dieser Ereignisabfragen. |

### Kamera-Neustart

Bei Direktkameras startet **Kamera jetzt neu starten** nach Rückfrage die Kamera an der gespeicherten Adresse neu. Livebild und laufende Aufnahmen werden unterbrochen. Der automatische Neustart ist standardmässig ausgeschaltet. Für einen monatlichen Neustart **Monatlich am 1.** und die gewünschte volle Stunde wählen, zum Beispiel 04:00 Uhr. Alternativ stehen täglich und wöchentlich am Montag zur Auswahl. Massgeblich ist die lokale Uhrzeit von Symcon. Verpasste Termine werden nicht nachgeholt.

Nach einem bestätigten Neustart pausiert die Kamera-Instanz reguläre API-Abfragen, TCP-Push, Polling, Webhooks, Schnappschüsse sowie die Token- und Firmwareprüfung. Der API-Timer prüft alle fünf Sekunden die Erreichbarkeit. Sobald der Webdienst antwortet, bestätigt eine angemeldete Geräteabfrage die Rückkehr. Diese Prüfungen zählen nicht zur API-Statistik. Livebild und Ereignisempfang können später bereit sein.

Das Modul protokolliert den Start und die bestätigte Rückkehr mit Dauer. War keine Unterbrechung messbar, steht das ebenfalls in der Abschlussmeldung. Fehlt die Bestätigung nach fünf Minuten, meldet das Modul einmalig eine Warnung. Danach läuft die normale Überwachung wieder. Der eigenständige Symcon Client Socket kann Verbindungswechsel separat protokollieren.

Vor jedem Neustart muss die Kamera über die API erreichbar sein und sich als Direktkamera (IPC) melden. Das Konto braucht die Berechtigung zum Neustart. Bei einer komplett blockierten Kamera kann Symcon den Neustart nicht auslösen. Für NVR-Kanäle ist diese Funktion gesperrt, da der HTTP-Befehl das gesamte Gerät betrifft.

### Videospeicher

**Manuelle Aufnahme** benötigt eine geeignete SD-Karte oder Speicher im Rekorder. Symcon sendet nur den Steuerbefehl. Die getrennten Einstellungen für Schnappschüsse und Bildarchive belegen weiterhin Speicher auf dem Symcon-Server, wenn sie eingeschaltet sind.

**Video aufzeichnen** lädt das Livebild der Instanz beim Öffnen automatisch. Der Recorder versucht den H.264-Stream über den WebFront-Proxy der aktuellen Visualisierung. Ist er dort nicht verfügbar, zeigt „Live · Einzelbilder“ eine langsamere Bildfolge vom gewählten Kamerakanal über Symcon an. Jede JPEG-Abfrage verwendet den eigenen Leseschlüssel der Instanz. Die Kamera-Zugangsdaten bleiben in Symcon. Das Laden der Einzelbilder verursacht zusätzliche Kamera- und Netzwerklast.

1. Die Kachel öffnen und auf das Livebild warten. Bei HTTPS in Chrome oder Edge optional **Zielordner wählen** und Schreibzugriff erlauben.
2. **Start** drücken und die Ansicht bis zum Ende der Aufnahme geöffnet lassen. **Stopp** schliesst den WebM-Clip ohne Ton ab. Weitere Clips können im selben Ordner gespeichert werden.
3. Ohne Ordnerwahl oder bei HTTP wird der Clip im Arbeitsspeicher des Browsers gesammelt und ab etwa 128 MiB automatisch beendet. Der Browser speichert ihn als Download. Für eine Pfadauswahl pro Clip in den Browsereinstellungen die Nachfrage nach dem Speicherort aktivieren. Blockiert die Visu den automatischen Download, den angezeigten Downloadlink verwenden.

Clips werden nicht auf Symcon gespeichert. Für den Zugriff auf die Visu HTTPS verwenden, damit Bilder und Leseschlüssel verschlüsselt übertragen werden. Der Recorder verwendet immer das Protokoll der Visu. Das Protokoll der Kamera-API ist davon unabhängig.

### Reolink Discovery

In der Symcon-Gerätesuche **Reolink Discovery** öffnen. Falls der Eintrag fehlt, die Discovery-Instanz einmal anlegen. Die automatische Suche verwendet den lokalen Reolink-Broadcast ohne ONVIF und ohne Anmeldung. Wer keine Zugangsdaten vorgibt, kann die Geräte wie bisher anlegen und die Anmeldung in der jeweiligen Instanz einrichten.

**Direkt in der Discovery anmelden**

1. In der Discovery-Instanz **Zugangsdaten (optional)** öffnen. Die Geräteadresse kontrollieren und auswählen. **Alle aufgeführten Adressen** nur verwenden, wenn alle angezeigten Ziele vertrauenswürdig sind und dasselbe Konto verwenden. Bei unterschiedlichen Konten die Geräte einzeln abfragen und jeweils direkt erstellen.
2. Benutzername und Passwort des lokalen Gerätekontos eingeben. **Geräte abfragen und Zugangsdaten vormerken** meldet sich direkt an und liest mit `GetDevInfo` Modell und Gerätetyp. Für einen NVR dessen Zugangsdaten verwenden. Die Kamera-Passwörter werden dafür nicht benötigt.
3. Die Ergebnisse kontrollieren. Über den Konfigurator einzelne Kameras oder mit **Alle erstellen** alle angebotenen Instanzen anlegen. Bei fehlgeschlagener Anmeldung oder Kanalabfrage erscheint ein Hinweis in der Statusspalte. Für diese Adresse wird keine neue Instanz angeboten, bis die Abfrage gelingt oder die Vormerkung entfernt wird.

- **Kameras am NVR** — Ein erkannter Rekorder wird mit `GetChannelstatus` abgefragt. Für jede neu erkannte Kamera erscheint eine Zeile mit Name, Modell, NVR-Adresse und Kanal. „Über NVR · Kanal 03“ entspricht API-Kanal 2. Für die erste Einrichtung ist keine separate Rekorderinstanz nötig. Bei fehlendem Modell fragt die Discovery für Online-Kanäle zusätzlich `GetChnTypeInfo` ab, soweit das Gerät dies unterstützt und das Zeitbudget reicht. Offline-Kanäle werden nur mit Modell oder Gerätekennung angeboten. Leere Anschlüsse bleiben ausgeblendet.
- **Vorhandene Instanzen** — Die Discovery übernimmt keine Passwörter aus vorhandenen Instanzen und ändert diese nicht. Bei einem bereits eingerichteten NVR werden nur zusätzliche Kameras angeboten. Ohne erneute Anmeldung können höchstens 15 Minuten alte Kanaldaten aus bestehenden Instanzen verwendet werden. Die Schaltfläche **Kameras am NVR suchen** in der Instanz aktualisiert diese Daten.
- **Gültigkeit** — Die Vormerkung gilt nur für das aktuelle Formular. Eine neue Abfrage ersetzt die vorige Vormerkung. **Vormerkung entfernen** oder erneutes Öffnen verwirft sie. Nach der Abfrage meldet die Discovery die temporäre Sitzung ab. Die Zugangsdaten stehen im Formular für die Erstellung bereit und werden in den neu erstellten Instanzen gespeichert. Suchcache und Debug enthalten keine Zugangsdaten.
- **Kommunikation** — Die Suche prüft HTTPS (443) und HTTP (80) parallel ohne Anmeldung für bis zu zwei Sekunden. Fehlt die HTTPS-Antwort, folgt ein weiterer Versuch mit bis zu drei Sekunden per GET. Bei „Unbestätigt“ prüft **Aktualisieren** beide Protokolle auch innerhalb des 15-Sekunden-Suchcaches erneut. Bei erreichbarem HTTPS wird dieses bevorzugt. Bei unbestätigtem Zugriff versucht die angemeldete Abfrage ausschliesslich HTTPS. Nach einem fehlgeschlagenen Login wird kein anderes Protokoll versucht. Bei HTTP werden Zugangsdaten unverschlüsselt übertragen. Die Portprüfung bestätigt keine Geräteidentität. Insbesondere bei selbstsignierten Zertifikaten die Adressen vor der Anmeldung prüfen.
- **Ohne Anmeldung** — Nur eine bekannte Modellkennung im Gerätefeld der LAN-Antwort aktiviert den NVR-Modus. Ein frei gewählter Gerätename genügt nicht. Fehlende Kameramodelle ergänzt die Discovery nach einer erfolgreichen Anmeldung in der Instanz bei der nächsten Aktualisierung.
- **Wiedererkennung** — Bei Neuanlage über die native Suche speichert das Modul einen Hash aus der gemeldeten Kennung, ersatzweise der MAC-Adresse. Bei einer IP-Änderung die Adresse manuell prüfen und korrigieren. Ältere und manuell erstellte Instanzen werden über ihre IP zugeordnet. Am NVR zählt zusätzlich der Kanal. Ein Kameratausch am selben Anschluss ändert diese Zuordnung nicht.
- **Grenzen** — Die Suche verwendet das [lokale Reolink-Protokoll](https://github.com/xannor/ha_reolink_discovery) mit UDP 2000 und Antwortport 3000. Der Port muss frei sein. Broadcasts erreichen in der Regel nur das eigene Netz. Schlafende Geräte, andere Firmwarevarianten oder Geräte ohne verwertbare Kennung können fehlen. Die Geräteangaben sind keine authentifizierten Identitätsnachweise.

### NVR und Kamerasuche (experimentell)

Ein Netzwerk-Videorekorder (NVR) stellt die angeschlossenen Kameras über seine eigene IP-Adresse bereit. Direkte Kameras verwenden weiterhin API-Kanal 0. Für den Test empfiehlt sich eine neue Instanz, damit vorhandene Kamera- und Lichtfunktionen unverändert bleiben.

[Reolink nennt alle eigenen NVRs mit CGI- und RTSP-Zugriff](https://support.reolink.com/articles/900000617826-Which-Reolink-Products-Support-CGI-RTSP-ONVIF/), beispielsweise **RLN8-410, RLN16-410, RP-PN8, NVS8 und NVS16**. Das Modul wurde mit simulierten Antworten geprüft. Ein Gerätetest dieser Modelle steht aus. Firmware, Berechtigungen und angeschlossene Kameras bestimmen den Funktionsumfang.

Mit Zugangsdaten in der [Discovery](#reolink-discovery) die Kameras direkt anlegen. Alternativ lässt sich der Rekorder zuerst ohne Anmeldung in der Discovery einrichten.

1. Den Rekorder in **Reolink Discovery** auswählen und die Instanz anlegen. Vor dem Anlegen prüfen, ob **NVR einrichten** angezeigt wird.
2. In der Instanz die NVR-IP kontrollieren, Zugangsdaten eintragen und **Übernehmen** wählen. Die Instanz übernimmt den Zugriffsweg aus Discovery.
3. Beim Öffnen des Formulars mit gespeichertem NVR lädt das Modul die Kanäle. **Kameras am NVR suchen** aktualisiert die Liste über `GetChannelstatus`. Die Suche fragt nur den gespeicherten Rekorder ab und legt keine Instanzen an.
4. Unter **Kamera am NVR** den Eintrag mit Kameraname, Modell (soweit gemeldet) und Status wählen. Offline-Einträge können unbesetzte Anschlüsse sein. Ohne Antwort sind die Kanäle 01 bis 64 manuell wählbar. Bei Fehlern Zugangsdaten, Dienste und Benutzerrechte prüfen.
5. **Übernehmen** und Bild sowie Erkennung der ausgewählten Kamera kontrollieren. Die Auswahl speichert die Kanalnummer. Nach einem Umstecken erneut prüfen.

| Kanal im Formular | API-Kanal | RTSP-Substream |
|---|---|---|
| 01 | 0 | Preview_01_sub |
| 02 | 1 | Preview_02_sub |
| 03 | 2 | Preview_03_sub |

### Kamerakanal und Rekorder getrennt bedienen (experimentell)

Vor dem ersten Schreibzugriff einer Sitzung prüft das Modul bei Direktkameras den Gerätetyp mit `GetDevInfo`. Erkennt es einen Rekorder oder kann es die Kamera nicht bestätigen, bleiben Schreibzugriffe gesperrt. Die Instanz wird nicht automatisch umgestellt.

Vor jeder Kanaländerung prüft das Modul mit `GetChannelstatus`, ob der gespeicherte Kanal eindeutig online ist. Bei fehlender, widersprüchlicher oder negativer Rückmeldung unterbleibt der Schreibbefehl. Die Discovery zeigt für eingerichtete Kanäle den zuletzt gemeldeten Offline-Status an.

Unter **API-Funktionen** die gewünschten Kamerafunktionen einschalten. Die Instanz verwendet den gespeicherten Kanal auch für Schreibbefehle. Verfügbarkeit und Rechte hängen von Kamera, Firmware und NVR-Benutzer ab. Die Schreibfunktionen wurden mit simulierten Antworten getestet, ein Praxistest am Rekorder steht aus.

| Bereich | Wirkung |
|---|---|
| Kamera | IR, Weisslicht, Bewegungserkennung, KI-Empfindlichkeit, Erkennungsbereich, Auto-Tracking, Sirene und PTZ mit Zoom und Presets beziehen sich auf den ausgewählten Kanal. |
| Zeitpläne | Push, E-Mail, FTP und Aufnahme schalten den Zeitplan des Kanals. Die Schalter werden erst nach einer passenden API-Antwort bedienbar. Eine ausgeschaltete Hauptfunktion kann den aktiven Kanal übersteuern. |
| Rekorder · alle Kanäle | Die mit „NVR“ bezeichneten Hauptschalter sowie E-Mail-Intervall und -Inhalt betreffen den gesamten Rekorder. Geräteinformationen und Firmware beziehen sich auf den NVR. |

**Rekorderweite Änderungen** sind standardmässig gesperrt. Bei Bedarf die Freigabe unter **Rekorder · alle Kanäle** in einer Instanz dieses Rekorders einschalten und übernehmen. Die Freigabe ändert selbst keine Geräteeinstellung. Schalter erscheinen nach erfolgreicher Abfrage der jeweiligen Funktion. Andere Instanzen aktualisieren ihren Stand im nächsten Abfragezyklus.

Das Modul unterscheidet bei V20 zwischen dem Hauptschalter `enable` und dem Kanalwert `scheduleEnable` mit `schedule.channel`. Bei älteren Varianten wird `schedule.enable` verwendet. Meldet die Firmware keinen passenden Kanalwert, bleibt der Kanalschalter gesperrt. Der Hauptschalter dient nie als Ersatz. Für `SetRecV20` liest das Modul die Aufnahmeeinstellungen vor dem Schreiben neu ein, übernimmt den Zeitplan des Kanals und ändert nur `scheduleEnable`. Der Hauptschalter `enable` wird dabei nicht mitgesendet. Anschliessend prüft das Modul die Werte durch Rücklesen.

**Ereignisse am NVR** — Reolink bietet [keinen zentralen NVR-Webhook](https://support.reolink.com/articles/46238508855193-Overview-of-Webhook-in-Reolink-Cameras/). Bei neuen NVR-Instanzen übernimmt Polling erst nach einem fehlgeschlagenen TCP-Verbindungsversuch. Das Intervall beträgt zunächst zwei Sekunden je Instanz. Bestehende Einstellungen bleiben erhalten. Beim Polling fragt das Modul zuerst `GetEvents` für den gewählten Kanal ab. Fehlen KI-Daten, fragt es `GetAiState` ab. Fehlt der Bewegungsstatus, verwendet es `GetMdState`. Klingeln lässt sich über diese beiden Ersatzbefehle nicht erkennen. Sehr kurze Ereignisse können zwischen zwei Abfragen liegen. Bei neuen NVR-Instanzen versucht das Modul zuerst TCP-Push. ONVIF-Ereignisse sind nicht implementiert.

Nach dem Schalten eines NVR-Zeitplans oder Hauptschalters liest das Modul die Einstellung erneut. Bei einer Abweichung wird kein anderer Schalter als Ersatz betätigt. Für die Sirene gilt bei V20 `Audio.enable` mit `schedule.channel`.

### TCP-Push (experimentell)

Die Instanz prüft den [Reolink-Medienport](https://support.reolink.com/articles/900000628846-What-is-the-Media-Port-for-Reolink-Cameras/) automatisch. Er heisst je nach Firmware auch **Basic Service Port** und ist üblicherweise auf TCP 9000 voreingestellt. Den Port nur im lokalen Netz für Symcon freigeben. Nur wenn der Port bei ausgewähltem TCP-Push nicht erreichbar ist, erscheint **TCP 9000 nicht erreichbar – erneut prüfen**. Ein erreichbarer Port allein belegt keine Unterstützung für Ereignisse.

1. Neue Kameras und NVR-Kanäle bevorzugen TCP-Push bei erreichbarem Port 9000. Bei geschlossenem Port verwenden neue Direktkameras Webhook. NVR-Kanäle versuchen die Verbindung erneut. Den Webhook bei Bedarf über die Schaltfläche einrichten. Eine manuelle Auswahl hat Vorrang. Bisherige Instanzen behalten beim Update ihren Ereignisempfang und die API-Verbindung.
2. Für eine manuelle Umstellung **TCP-Push** auswählen und übernehmen. Die Kamera verarbeitet die Daten des [Symcon Client Socket](https://www.symcon.de/de/service/dokumentation/modulreferenz/io/clientsocket/) direkt. Ein bereits verbundener Socket bleibt zugeordnet. Ohne Verbindung übernimmt das Modul einen eindeutig passenden Socket mit derselben Adresse und Port 9000. Fehlt ein passender Socket und ist Port 9000 erreichbar, legt das Modul automatisch einen Symcon Client Socket an und öffnet ihn. Bei mehreren Treffern den passenden Socket in Symcon zuordnen. Bestehende Sockets werden nicht umkonfiguriert. Kanäle desselben Rekorders und Kontos können sich den Socket teilen. OpenSSL und SimpleXML sind erforderlich. Der TCP-Dienst verwendet sein eigenes Protokoll, unabhängig von der HTTP/HTTPS-Auswahl.
3. Eine Erkennung auslösen. Das Formular zeigt pro Kanal den Empfangsstatus und die tatsächlich seit dem letzten Anwenden über TCP beobachteten Ereignisarten. Unterstützt werden Person, Tier, Fahrzeug, allgemeine Bewegung und Klingeln, sofern das Gerät diese Daten liefert. Die App-Push-Einstellung und der Webhook werden dabei nicht geändert.
4. Bei aktivem Ereignisabo bleibt die KI-Abfrage `GetAiState` aus, auch wenn kein Alarm eintrifft. Der gemeinsame TCP-Empfänger prüft die Verbindung etwa alle zehn Sekunden. Bleibt eine Antwort länger als 25 Sekunden aus, versucht er zuerst eine neue Anmeldung. Bleibt eine Anmelde- oder Abo-Anfrage länger als zwölf Sekunden unbeantwortet, versucht das Modul beim nächsten Prüflauf nach etwa fünf Sekunden eine neue Anmeldung. Zuvor fordert es eine Neuinitialisierung des Client Sockets an, sofern keine Änderungen ausstehen und ausschliesslich Reolink-Instanzen verbunden sind. Erst nach dem zweiten Timeout übernimmt Polling. Die folgenden Wartezeiten steigen von 30 auf maximal 120 Sekunden. Eine ausdrückliche Ablehnung durch das Gerät, ein wiederholt fehlender Socket oder fehlende PHP-Erweiterungen führen ebenfalls zum Rückfall. Nach erfolgreichem Abo endet es automatisch, ohne auf ein Ereignis zu warten. Die regelmässigen API-Abfragen für Kameraeinstellungen und manuell gewähltes Polling bleiben unabhängig davon aktiv.
5. Einen funktionierenden Webhook erst nach dem Praxistest manuell deaktivieren. Paralleler Empfang kann zu doppelten Auslösungen führen. Bei Bedarf im Dropdown zurück auf Webhook oder Polling wechseln. Der Socket bleibt erhalten.

**Umstieg von der ersten Testversion** — Alte Instanzen „Reolink Ereignisse“ bleiben aus Kompatibilitätsgründen im Objektbaum und sind stillgelegt. Nach einem erfolgreichen Empfangstest können diese alten Einträge entfernt werden. Den zugehörigen Client Socket und die Kamera-Instanzen behalten.

Das Protokoll orientiert sich an [reolink_aio](https://github.com/starkillerOG/reolink_aio/tree/main/reolink_aio/baichuan). Die Unterstützung hängt von Modell, Firmware und Konto ab. Protokoll und Rückfall wurden mit simulierten Antworten geprüft. Ein Hardwaretest steht aus.

### Diagnose im Symcon-Debugfenster

Das Debugfenster der Kamera öffnen und ein Ereignis auslösen. Die Ausgabe unterscheidet **TCP**, **WEBHOOK** und **POLLING**. **TIMER** meldet das Zurücksetzen nach der Nachlaufzeit. Eine Meldung über ein empfangenes Ereignis bedeutet noch nicht, dass die zugehörige Variable aktiviert ist.

- **TCP** zeigt Socket-ID, zuständige Instanz, Anmeldung und Abonnement. Bei gemeinsamem Socket stehen die Anmeldedetails in der zuständigen Kamera-Instanz. Der API-Kanal beginnt bei 0, die Kanalnummer im Formular bei 01.
- **FALLBACK** zeigt, weshalb die Instanz auf Polling zurückgreift. **POLLING** meldet die KI-Abfrage und Zustandswechsel.
- **API** meldet ersetzte ungültige UTF-8-Zeichen in Textfeldern von FTP-, Push- und E-Mail-Statusantworten. Der Debug nennt den Befehl und den Feldpfad, zum Beispiel `GetFtpV20.value.Ftp.password`. Unbekannte Feldnamen erscheinen als Feldnummer. Feldwerte und Zugangsdaten werden dabei nicht ausgegeben. Verwertbare Statusantworten zählen als erfolgreich. Die Kameraeinstellungen bleiben unverändert.
- **API** zeigt Befehle, bestätigte Varianten und verfügbare Fehlercodes. **NVR** zeigt, ob das Rücklesen den Schreibvorgang bestätigt hat.
- **DISCOVERY** zeigt im Debug der Gerätesuche eine Zusammenfassung der Treffer. In der Kamera-Instanz steht die Anzahl der gemeldeten und erreichbaren NVR-Kanäle.

Jeder ausgeführte API-Befehl meldet sein Ergebnis im Debugfenster, auch bei unveränderten Werten. Gleichbleibende Verbindungsstatusmeldungen werden für fünf Minuten zusammengefasst. Die Kamera-Instanz gibt keine TCP-Rohdaten aus. Vor dem Teilen von Protokollen auch den Debug des separaten Client Socket auf vertrauliche Inhalte prüfen.

### Technische Einstellungen

Für den normalen Betrieb reichen die Standardwerte. Unter **API-Funktionen → Technische Details → Erweiterte Einstellungen** lassen sich bei Bedarf die Zertifikatsprüfung, der Webhook-Schlüssel, die Kompatibilität mit älterer Firmware, die Anzahl gebündelter Lesebefehle sowie die Nachlaufzeit und die Bildsperre anpassen.

- **Alarm-Webhooks** bleiben bei leerem Schlüssel aus Kompatibilitätsgründen offen. Einen langen zufälligen Schlüssel hinterlegen und denselben Wert als Header `X-Reolink-Key` oder URL-codiert als `?key=…` an den angezeigten Pfad anhängen. Header bevorzugen, da URLs in Protokollen landen können. Den Hook nur über vertrauenswürdige Netze oder einen abgesicherten HTTPS-Zugang bereitstellen.
- **PTZ** verwendet einen eigenen zufälligen Schlüssel, den die HTML-Steuerung mit POST im Header `X-Reolink-PTZ` übermittelt. Alte GET-Aufrufe sind gesperrt. Lesezugriff auf das PTZ-HTML nur berechtigten Personen geben.
- **HTTPS** am Gerät einschalten und die Zertifikatsprüfung aktivieren, sobald der Kameraname und die Zertifikatskette zum Vertrauensspeicher des Symcon-Servers passen. Die Prüfung ist wegen bestehender selbstsignierter Zertifikate standardmässig aus. RTSP enthält weiterhin Zugangsdaten.
- **Snapshots** verwenden standardmässig den Sitzungstoken. Die Option für ältere Firmware überträgt Benutzer und Passwort in der Adresse. Nur bei Bedarf aktivieren. Das Archiv übernimmt dasselbe JPEG. Die Bildsperre gilt je Ereignistyp und ist ab Werk ausgeschaltet.
- **Nachlaufzeit** für Erkennungen ab Werk 5 Sekunden. Beim Polling gilt mindestens das Doppelte des Polling-Intervalls plus eine Sekunde, damit ein einzelner ausgefallener Abruf die Anzeige nicht unterbricht. Die Lichtsteuerung hat eine eigene Nachlaufzeit.
- **API-Intervall** fest auf fünf Sekunden eingestellt. Pro Durchlauf wird eine Gruppe mit standardmässig bis zu drei einfachen Lesebefehlen und höchstens eine fällige Zusatzfunktion abgefragt. Vier Gruppen brauchen regulär 20 Sekunden, sechs Gruppen 30 Sekunden. Bei laufender API-Abfrage wird der nächste reguläre Timeraufruf übersprungen. Im Debug meldet das Modul die tatsächliche Dauer jeder abgeschlossenen Abfragerunde beim Start der nächsten Runde. Die Variable „API-Antwortzeit (ms)“ misst eine einzelne Anfrage. Bei unvollständigen Antworten fällt das Modul für zehn Minuten auf Einzelabrufe zurück. KI-Polling und komplexe Funktionen wie Sensitivität sind separat.
- **API-Funktionen** enthält die Tabelle „Erkannte API-Funktionen“. **Bestätigt** bedeutet, dass eine Leseabfrage erfolgreich war. **Gemeldet** beruht auf der Geräteauskunft (`GetAbility`). **Unbekannt** bedeutet, dass ein Nachweis fehlt. Die Verfügbarkeit einzelner Schreibbefehle kann davon abweichen.
- **Variante** zeigt die pro Funktion gewählte Befehlsfamilie. Das Modul prüft zuerst **V20**, auch bei `scheduleVersion = 0`. Scheitert der Leseversuch, folgt **Legacy**. Erst ein erfolgreicher Leseversuch legt die Variante fest. **Standard** steht für einen festen Befehl. Bei **Offen** bleiben beide Befehle ungeklärt.
- **Lesen** und **Schreiben** zeigen die zugehörigen API-Befehle. Bei der MD-Sensitivität heissen sie beispielsweise `GetMdAlarm` und `SetMdAlarm` oder bei Legacy `GetAlarm` und `SetAlarm`. Die Prüfung führt keine Schreibbefehle aus und bestätigt keine Schreibrechte. Für PTZ zeigt die Tabelle die Preset-Befehle. Bewegungen verwenden `PtzCtrl`.
- Beim Verbinden und beim Öffnen der Konfiguration prüft das Modul fehlende Einträge im Hintergrund. Die Tabelle aktualisiert sich automatisch. Auch für deaktivierte Funktionen werden Lesebefehle gesendet, ohne die Funktion einzuschalten. Bestätigte Ergebnisse gelten bis zu 24 Stunden. Für offene Einträge gilt eine Wartezeit von fünf Minuten zwischen automatischen Prüfläufen. „API-Cache zurücksetzen und neu prüfen“ startet eine neue Prüfung.
- **Kamera-API erreichbar** meldet bei aktiven Instanzen erst nach drei Verbindungsfehlern in Folge Alarm. Eine empfangene HTTP-Antwort beendet die Fehlerfolge, auch wenn die Kamera einen Befehl ablehnt oder ungültiges JSON liefert. „Letzter API-Erfolg“ zeigt die letzte erfolgreiche Anfrage. „API-Antwortzeit“ misst die letzte Anfrage in Millisekunden.
- **Letzte 60 Minuten** zeigt erfolgreiche und fehlerhafte Anfragen, die darin enthaltenen Ablehnungen und die Erfolgsquote in Prozent. Die Auswertung umfasst die laufende und die 59 vorigen Minuten. Jede HTTP-Anfrage zählt einmal, auch bei mehreren Befehlen. Ein Fehler in der Gruppe zählt als eine fehlerhafte Anfrage. Wiederholungen, Anmeldungen, Funktionsprüfungen und Schnappschüsse zählen einzeln. Ohne Anfragen stehen beide Zähler und die Quote auf null.
- **Letzter API-Fehler** enthält Zeit, Befehl und Fehlergrund und bleibt bis zum nächsten Fehler oder Verbindungswechsel sichtbar. Der bisherige Gesamtzähler „Fehlerhafte API-Anfragen“ bleibt für bestehende Automationen erhalten. Die Stundenstatistik beginnt mit der ersten Messung nach dem Update.

## 5. Statusvariablen und Profile

### Statusvariablen
Je nach Konfiguration werden automatisch angelegt:

| Variable | Typ | Beschreibung |
|-----------|-----|--------------|
| LED Status / LED Modus / LED Helligkeit | Integer / Boolean | LED-Licht-Parameter |
| E-Mail Alarm / E-Mail Inhalt / E-Mail Intervall | Integer / Boolean | E-Mail-Steuerung |
| FTP | Boolean | FTP-Upload-Steuerung |
| Bewegungserkennung / Sensitivität |  Integer / Boolean | Sensitivität für MD (Motion Detection) und AI (Artificial Intelligence) und Bewegungserkennung für MD aktivieren / deaktivieren, die voreingestellten Bereiche werden beibehalten |
| Sirene / Sirenenaktion | Integer / Boolean | Sirenen-Steuerung |
| Kameraaufzeichnung | Boolean | Aufnahme-Steuerung |
| Auto-Tracking  | Boolen | Auto-Tracking aktivieren / deaktivieren und anpassen der Objekte welche verfolgt werden sollen |
| PTZ | String | HTML-Element für PTZ-Steuerung |
| Push-Benachrichtigung | Boolean | Aktivieren / Deaktivieren der Pushbenachrichtigung. Vorsicht, ist diese Funkion deaktiviert, empfängt das Modul auch die bewegungserkennungen über den Webhook nicht mehr |
| Neue Firmware vorhanden / Firmware Download | Boolean  / String | Firmware gefunden mit Downloadmöglichkeit |
| Person | Boolean | Bewegung durch Person erkannt |
| Tier | Boolean | Bewegung durch Tier erkannt |
| Fahrzeug | Boolean | Bewegung durch Fahrzeug erkannt |
| Bewegung | Boolean | Allgemeine Bewegung erkannt |
| Besucher | Boolean | Besucher erkannt (Doorbell) |
| Bewegungsmelder aktiv | Boolean | Reine Statusanzeige der zusätzlichen Lichtsteuerung. An, wenn der Hauptschalter und mindestens eine Erkennungsart aktiviert sind. |

### Profile

| Profilname | Typ | Beschreibung |
|-------------|-----|--------------|
| `REOCAM.WLED` | Integer | LED-Modus (Aus / Auto / Zeit) |
| `REOCAM.EmailInterval` | Integer | Versandintervall |
| `REOCAM.EmailContent` | Integer | E-Mail-Inhalt (Text / Bild / Video) |
| `REOCAM.Sensitivity50` | Integer | MD-Sensitivität 1-50 |
| `REOCAM.AiSensitivity100` | Integer | AI-Sensitivität 0-100 |
| `REOCAM.SirenAction` | Integer | Sirenensteuerung |

---

## 6. WebFront

- Anzeige des **Live-Streams** über RTSP-Medienobjekt  
- Darstellung der **Schnappschüsse** und **Bildarchive**  
- Direkte **PTZ-Steuerung** über ein integriertes HTML-Element  
- Klare Trennung der Ereignis-Kategorien (Person, Tier, Fahrzeug, Besucher)

---

## 7. Webhook

Symcon registriert den lokalen Empfangspfad beim Erstellen der Instanz. Die Kamera wird nur auf ausdrücklichen Wunsch konfiguriert. [Reolink nennt unterstützte Kameras, Hardwareversionen und Firmware-Voraussetzungen](https://support.reolink.com/articles/46238508855193-Overview-of-Webhook-in-Reolink-Cameras/).

1. Bei der Direktkamera **Webhook** wählen und die Zugangsdaten übernehmen. Die angezeigte IP muss aus dem Kameranetz erreichbar sein. Bei mehreren Netzwerkkarten oder Docker die Adresse besonders prüfen.
2. **Webhook an Kamera senden** wählen. Das Modul liest mit `GetWebHook` die Einträge. Ein vorhandener Pfad bleibt auch dann erhalten, wenn der Eintrag deaktiviert ist. Nur bei eindeutig freiem Platz sendet das Modul `SetWebHook` mit Standardinhalt und liest die Einstellung zurück.
3. Ist die Liste nicht verfügbar oder der Pfad schon belegt, die Konfiguration am Gerät prüfen. Je nach Modell im Browser unter **Push-Benachrichtigungen → Webhook** oder in der App den vollständigen Link mit Standardinhalt eintragen. Push, Ereignistypen und Zeitplan am Gerät kontrollieren.
4. Testmeldung auslösen und anschliessend eine echte Erkennung prüfen. Der gespeicherte Eintrag allein bestätigt die Zustellung noch nicht.

**Optionaler Schlüssel** — Unter **API-Funktionen → Technische Details → Erweiterte Einstellungen** kann ein Schlüssel hinterlegt werden. Die Schaltfläche verwendet die lokale HTTP-Adresse und hängt den gespeicherten Schlüssel URL-codiert als `?key=…` an. Er ist auf dem Gerät und möglicherweise in Protokollen sichtbar. Nur im vertrauenswürdigen Netz verwenden. Für eine abweichende Adresse oder einen HTTPS-Rückruf den Eintrag manuell konfigurieren. Die automatische HTTPS-Prüfung betrifft die Verbindung von Symcon zur Kamera.

---

## 8. Erweiterte Instanzfunktionen

- REOCAM_SetInstanceStatus (Beispiel: 'REOCAM_SetInstanceStatus (INSTANZ-ID, false);' deaktiviert die Instanz)
- REOCAM_PTZ_GotoPreset (Beispiel: 'REOCAM_PTZ_GotoPreset (INSTANZ-ID, 0);' fährt auf Preset mit ID 0, in der Regel der erste Preset)
- REOCAM_PTZ_GotoPresetByName (Beispiel: 'REOCAM_PTZ_GotoPresetByName (INSTANZ-ID, "Türe", true);' fährt auf Preset mit dem Namen 'Türe')

---

## 9. Lichtsteuerung

Die zusätzliche Bewegungsmelder-/Lichtsteuerung verwendet die vorhandenen Erkennungen der Reolink-Kamera, um eine beliebige Boolean-Schaltvariable in IP-Symcon zu steuern. Die bestehende Kamera-Erkennung, die Rücksetztimer, Schnappschüsse und Archive bleiben unverändert.

### Einrichtung

1. **Lichtsteuerung aktivieren** einschalten.
2. Gewünschte Auslöser **Mensch**, **Tier** und/oder **Fahrzeug** auswählen. Die entsprechenden Erkennungsvariablen der Kamera müssen in der Modulkonfiguration aktiviert sein.
3. Eine **Boolean-Schaltvariable** mit Standardaktion oder Aktionsskript auswählen.
4. Optional eine numerische **Helligkeitsvariable** in lux auswählen und den gewünschten Schwellwert festlegen. Bei **Kein(e)** entfällt die Helligkeitsprüfung; der Schwellwert wird ignoriert.
5. Die **Nachlaufzeit** in Sekunden einstellen und die Änderungen übernehmen.

### Funktionsweise

- Ohne ausgewählte Helligkeitsvariable schaltet eine passende Erkennung das Ziel unabhängig von der Helligkeit ein und verlängert die Nachlaufzeit. Nach Ablauf wird wie gewohnt ausgeschaltet.
- Mit ausgewählter Helligkeitsvariable schaltet eine positive Erkennung das Ziel nur ein, wenn die gemessene Helligkeit **unter** dem eingestellten Schwellwert liegt.
- Bei ausgewählter Helligkeitsvariable verlängern weitere passende Erkennungen die Nachlaufzeit ebenfalls nur unterhalb des Helligkeitsschwellwerts.
- Negative Erkennungen und die normalen Rücksetzungen der Kamera schalten das Licht nicht aus und verlängern die Nachlaufzeit nicht.
- Helligkeitsänderungen allein schalten das Licht nicht ein; dafür ist eine neue passende Erkennung erforderlich.
- Ein bereits eingeschaltetes Licht bleibt unverändert und wird von der Automatik nicht übernommen.
- Wird das Licht durch die Automatik eingeschaltet, wird es nach Ablauf der Nachlaufzeit wieder ausgeschaltet.
- Wird die Automatik oder die Reolink-Instanz deaktiviert, wird ein von dieser Automatik eingeschaltetes Licht ausgeschaltet.

> **Hinweis:** Wird ein von der Automatik eingeschaltetes Licht während der Nachlaufzeit manuell bedient, bleibt die geplante automatische Ausschaltung bestehen.

### Beispiel

Für ein Einfahrtslicht können **Mensch** und **Fahrzeug** als Auslöser aktiviert und **Tier** deaktiviert werden. Bei einem Schwellwert von 30 lux und einer Nachlaufzeit von 120 Sekunden schaltet eine erkannte Person oder ein erkanntes Fahrzeug das zuvor ausgeschaltete Licht nur unter 30 lux ein. Jede weitere passende Erkennung unter 30 lux startet die 120 Sekunden erneut. Danach wird das Licht automatisch ausgeschaltet.

Die Boolean-Variable **Bewegungsmelder aktiv** ist nur eine Statusanzeige. Sie zeigt an, dass der Hauptschalter und mindestens eine Erkennungsart aktiviert sind; sie zeigt weder eine aktuelle Bewegung noch den Lichtzustand oder die vollständige Betriebsbereitschaft an.

---

## 10. Versionen

### Version 4.0 (Beta-Vorschau)
- Neue Reolink Discovery für Direktkameras und Netzwerk-Videorekorder. Bei der ersten Einrichtung empfiehlt sich die Discovery. Direktkameras bleiben manuell einrichtbar.
- Experimentelle NVR-Unterstützung mit einer Instanz je Kamerakanal und getrennt freigebbaren Rekordereinstellungen.
- Deutlich erweiterte Kamera-API mit einer Auswahltabelle. Beim Übernehmen erscheinen die gewählten Variablen sofort, auch wenn die Kamera offline ist.
- Manuelle Aufnahme am Gerät, Tonaufnahme, Lautstärke, Status-LED, Lichtprogramme, Tag-/Nachtmodus und PTZ-Rückkehr ergänzt.
- Speicher, WLAN, Akku und geräteweiten Push-Status anzeigen. Am NVR stehen Kameramodell, Hardware und Firmware pro Kanal zur Verfügung.
- Erweiterte Ereignisabfrage für Bewegung, Personen, Tiere, Fahrzeuge und Besucher. Doorbell-Modelle aktivieren die Besuchervariable automatisch.
- Livevorschau und lokale Aufnahme auf dem Visu-PC ergänzt.

- Experimenteller TCP-Ereignisempfang für Direktkameras und NVR-Kanäle mit Portprüfung und automatischem KI-Polling als Rückfall.

- Bestehende Instanzen in Discovery erkennen, bisherige Direktstreams und Profile beim Update erhalten.
- HTTPS und TCP-Push bei der Neuanlage bevorzugen. Bei fehlgeschlagener TCP-Verbindung kann Polling den Ereignisempfang übernehmen.
- V20 pro Funktion prüfen, Schreibparameter für Kamera und Rekorder trennen und NVR-Schalter zurücklesen.
- Fehlende Webhooks auf unterstützten Direktkameras nach Bestätigung eintragen.

- API-Diagnose, gebündelte Abfragen, Geräteerkennung und konfigurierbare Ereignistimer
- Getrennte Webhook- und PTZ-Authentifizierung, optionale TLS-Prüfung und Token für Snapshots
- PHP-Tests mit simulierten Antworten und aufgeteilte Moduldateien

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

---

9. Lizenz
Dieses Modul steht unter der MIT-Lizenz.
© 2025 Stefan Künzli
https://opensource.org/licenses/MIT
