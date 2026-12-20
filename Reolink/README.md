# Reolink für IP-Symcon

[Reolink Discovery](../ReolinkDiscovery/README.md) · [Versionsverlauf](../README.md#versionsverlauf)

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
10. [Lizenz](#10-lizenz)

---

## 1. Funktionsumfang

**Für den Ereignisempfang empfehlen wir [TCP-Push](#tcp-push).** Die Kamera oder der NVR meldet Ereignisse direkt an IP-Symcon. Dafür ist kein Webhook nötig.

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

**Bitte zuerst eine Instanz „Reolink Discovery“ anlegen.** Anschliessend die [Gerätesuche](../ReolinkDiscovery/README.md) öffnen. Dort lassen sich eine oder mehrere Kameras auswählen und als eigene Instanzen erstellen. Bereits eingerichtete Kameras müssen nicht erneut angelegt werden.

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
| **API-Funktionen** | Funktionen auswählen und übernehmen. **Technische Details anzeigen** blendet Variante, Lesen, Schreiben und Zielintervall in derselben Tabelle ein. Ein Klick auf den Funktionsnamen zeigt den aktuellen Prüfstatus. |
| **Ereignisempfang** | Oben im Formular TCP-Push, Webhook oder Polling wählen. Bei Polling erscheint das Intervall, bei Webhook der Pfad und **Webhook an Kamera senden**. NVR-Kanäle bieten TCP-Push und Polling. |
| **Intelligente Bewegungserkennung** | Erstellt Variablen für Personen, Tiere, Fahrzeuge, Bewegung und Besucher. |
| **Schnappschüsse anzeigen** | Bilder für **Personen**, **Tiere**, **Fahrzeuge** und **Allgemeine Bewegung** einzeln auswählen. Alle vier sind standardmässig aktiv. Die Auswahl gilt auch für neue Archivbilder. Bestehende Bilder, Erkennungsvariablen, Klingeln und Lichtsteuerung bleiben beim Abwählen einer Art erhalten. |
| **Bildarchive anzeigen** | Erstellt Archive mit Schnappschüssen; Anzeige über separate Verlinkung im WebFront. |
| **Anzahl Archivbilder** | Maximale Bildanzahl pro Archiv (Standard 20). |
| **Webhook-Test anzeigen** | Nur für den Testalarm der Webhook-Funktion. Für TCP-Push eine echte Erkennung auslösen. |
| **Besuchererkennung manuell aktivieren** | Der Schalter erscheint nur bei unbekanntem Kameramodell. Am NVR zählt das Modell des gewählten Kanals. Bei einer erkannten Doorbell legt das Modul **Besucher erkannt** und **Besuchererkennung aktiviert** automatisch an. |
| **Lichtsteuerung aktivieren** | Aktiviert die zusätzliche Lichtsteuerung. Die normale Kamera-Erkennung bleibt davon unabhängig. |
| **Mensch / Tier / Fahrzeug als Auslöser** | Legt fest, welche Erkennungsarten die Lichtsteuerung auslösen dürfen. Mehrere Arten können kombiniert werden. |
| **Schaltvariable** | Boolean-Variable mit Standardaktion oder Aktionsskript. Sie wird über `RequestAction` ein- und ausgeschaltet. |
| **Helligkeitsvariable** | Numerische Variable eines Helligkeitssensors in lux. |
| **Einschalten unter Schwellwert** | Einschalten und Verlängern der Nachlaufzeit erfolgt nur bei einer Helligkeit unterhalb dieses Werts. Standard: 30 lux. |
| **Nachlaufzeit** | Zeit seit der letzten passenden Erkennung bis zum Ausschalten. Standard: 120 Sekunden. |

---

### Optionale Funktionen

Bei neuen Instanzen sind alle Einträge unter **API-Funktionen** ausgeschaltet. Das gilt auch für die Discovery und NVR-Kanäle. Die gewünschten Einträge aktivieren und übernehmen. Bestehende Instanzen behalten ihre Auswahl. Der separate Schalter **Variablen für API-Diagnose einblenden** direkt unter **API-Prüfung und Einstellungen** steuert die neun Diagnosevariablen. Beim Ausschalten entfernt das Modul diese Variablen und setzt die 60-Minuten-Statistik zurück. Die interne Verbindungsüberwachung bleibt aktiv.

Neue Objekte erhalten feste Positionen. Gerätestatus und Stream stehen im Bereich 10–19, Bewegungserkennung und Bilder bei 20–49, Kamerafunktionen bei 200–299, NVR-Schalter bei 300–399 und die API-Diagnose bei 400–408. Vorhandene Positionen bleiben erhalten.

Beim Übernehmen legt das Modul die ausgewählten API-Variablen sofort an und entfernt abgewählte Variablen. Auch bei einer nicht erreichbaren Kamera ist die Auswahl damit sofort sichtbar. Die zusätzlichen Gerätefunktionen werden erst nach einer gültigen Antwort bedienbar. Eine fehlende Antwort wird nach fünf Minuten erneut geprüft. Schreibbefehle werden zurückgelesen. Die Verfügbarkeit hängt von Gerät, Firmware und Benutzerrechten ab.

| Funktion | Bedeutung |
|---|---|
| Manuelle Aufnahme | `GetManualRec` und `SetManualRec` starten oder stoppen eine Aufnahme auf der Kamera oder dem NVR. Beim Start werden 600 Sekunden angefordert. Der Zeitplan bleibt unverändert. |
| Lautsprecher und Tonaufnahme | `GetAudioCfg` steuert die Lautstärke bei unterstützter CGI-Schnittstelle. `GetEnc` und `SetEnc` schalten die Audiospur des Kamerastreams. |
| Tag und Nacht | `GetIsp` und `SetIsp` wählen Automatik, Farbe oder Schwarzweiss. |
| Status-LED und Lichtprogramme | Die Betriebsanzeige nutzt `GetPowerLed`. Liefert `GetWhiteLed` den aktuellen Modus ohne passende Auswahl, zeigt die Variable das Lichtprogramm als **Nur lesbar** an. Erst mit einer passenden Modusliste ist die Auswahl schaltbar. |
| PTZ-Rückkehr | `SetPtzGuard` schaltet die automatische Rückkehr zu einer zuvor in Reolink gespeicherten Ruheposition. |
| Speicher, WLAN und Push-Status | Nur lesend. Zeigt Datenträgerstatus, Belegung, den unveränderten WLAN-Signalwert und den geräteweiten Push-Status an. Bei NVRs betreffen diese Angaben den Rekorder. Fehlt bei einer Direktkamera der Schalter in `GetPushCfg`, kann das Modul den Hauptschalter `Push.enable` aus `GetPushV20` verwenden. Der Kanalzeitplan zählt dabei nicht als Hauptschalter. |
| Akku und NVR-Kamera | `GetBatteryInfo` liefert den Akkustand. `GetChnTypeInfo` ergänzt Modell, Hardware und Firmware des ausgewählten Kanals. |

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

Die [Anleitung zur Gerätesuche](../ReolinkDiscovery/README.md) beschreibt die Anmeldung, die Kamerasuche am NVR und die Zuordnung bestehender Instanzen.

### NVR und Kamerasuche (experimentell)

Ein Netzwerk-Videorekorder (NVR) stellt die angeschlossenen Kameras über seine eigene IP-Adresse bereit. Direkte Kameras verwenden weiterhin API-Kanal 0. Für den Test empfiehlt sich eine neue Instanz, damit vorhandene Kamera- und Lichtfunktionen unverändert bleiben.

[Reolink nennt alle eigenen NVRs mit CGI- und RTSP-Zugriff](https://support.reolink.com/articles/900000617826-Which-Reolink-Products-Support-CGI-RTSP-ONVIF/), beispielsweise **RLN8-410, RLN16-410, RP-PN8, NVS8 und NVS16**. Das Modul wurde mit simulierten Antworten geprüft. Ein Gerätetest dieser Modelle steht aus. Firmware, Berechtigungen und angeschlossene Kameras bestimmen den Funktionsumfang.

Mit Zugangsdaten in der [Discovery](../ReolinkDiscovery/README.md) die Kameras direkt anlegen. Alternativ lässt sich der Rekorder zuerst ohne Anmeldung in der Discovery einrichten.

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

Beim Polling verwendet das Modul automatisch `GetEvents`. Fehlen Bewegungs- oder KI-Daten, fragt es sie mit `GetMdState` bzw. `GetAiState` ab. Diese Ersatzbefehle liefern keine Klingelereignisse. Das gilt auch beim automatischen Rückfall auf Polling.

### TCP-Push

Die Instanz prüft den [Reolink-Medienport](https://support.reolink.com/articles/900000628846-What-is-the-Media-Port-for-Reolink-Cameras/) automatisch. Er heisst je nach Firmware auch **Basic Service Port** und ist üblicherweise auf TCP 9000 voreingestellt. Den Port nur im lokalen Netz für Symcon freigeben. Nur wenn der Port bei ausgewähltem TCP-Push nicht erreichbar ist, erscheint **TCP 9000 nicht erreichbar – erneut prüfen**. Ein erreichbarer Port allein belegt keine Unterstützung für Ereignisse.

1. Neue Kameras und NVR-Kanäle bevorzugen TCP-Push bei erreichbarem Port 9000. Bei geschlossenem Port verwenden neue Direktkameras Webhook. NVR-Kanäle versuchen die Verbindung erneut. Den Webhook bei Bedarf über die Schaltfläche einrichten. Eine manuelle Auswahl hat Vorrang. Bisherige Instanzen behalten beim Update ihren Ereignisempfang und die API-Verbindung.
2. Für eine manuelle Umstellung **TCP-Push** auswählen und übernehmen. Die Kamera verarbeitet die Daten des [Symcon Client Socket](https://www.symcon.de/de/service/dokumentation/modulreferenz/io/clientsocket/) direkt. Ein bereits verbundener Socket bleibt zugeordnet. Ohne Verbindung übernimmt das Modul einen eindeutig passenden Socket mit derselben Adresse und Port 9000. Fehlt ein passender Socket und ist Port 9000 erreichbar, legt das Modul automatisch einen Symcon Client Socket an und öffnet ihn. Bei mehreren Treffern den passenden Socket in Symcon zuordnen. Bestehende Sockets werden nicht umkonfiguriert. Kanäle desselben Rekorders und Kontos können sich den Socket teilen. OpenSSL und SimpleXML sind erforderlich. Der TCP-Dienst verwendet sein eigenes Protokoll, unabhängig von der HTTP/HTTPS-Auswahl.
3. Eine Erkennung auslösen. Das Formular zeigt pro Kanal den Empfangsstatus und die tatsächlich seit dem letzten Anwenden über TCP beobachteten Ereignisarten. Unterstützt werden Person, Tier, Fahrzeug, allgemeine Bewegung und Klingeln, sofern das Gerät diese Daten liefert. Die App-Push-Einstellung und der Webhook werden dabei nicht geändert.
4. Bei aktivem Ereignisabo entfällt das regelmässige Ereignis-Polling. Der gemeinsame TCP-Empfänger prüft die Verbindung etwa alle zehn Sekunden. Bleibt eine Antwort länger als 25 Sekunden aus, versucht er zuerst eine neue Anmeldung. Ist der Client Socket beim Neuladen bereits verbunden, initialisiert ihn die empfangende Instanz vor der ersten Anmeldung einmal neu. Das gilt nur für passende Sockets ohne ausstehende Änderungen, an denen ausschliesslich Reolink-Instanzen hängen. Weitere NVR-Kanäle verwenden dieselbe Sitzung. Bleibt die erste Anmeldeanfrage unbeantwortet, startet das Modul frühestens nach fünf Sekunden einen zweiten Versuch. Für die weiteren Anmeldeschritte und das Abo gilt eine Wartezeit von über zwölf Sekunden. Erst nach dem zweiten Timeout übernimmt Polling. Die folgenden Wartezeiten steigen von 30 auf maximal 120 Sekunden. Eine ausdrückliche Ablehnung durch das Gerät, ein wiederholt fehlender Socket oder fehlende PHP-Erweiterungen führen ebenfalls zum Rückfall. Nach erfolgreichem Abo endet es automatisch, ohne auf ein Ereignis zu warten. Die regelmässigen API-Abfragen für Kameraeinstellungen und manuell gewähltes Polling bleiben unabhängig davon aktiv.
5. Einen funktionierenden Webhook erst nach dem Praxistest manuell deaktivieren. Paralleler Empfang kann zu doppelten Auslösungen führen. Bei Bedarf im Dropdown zurück auf Webhook oder Polling wechseln. Der Socket bleibt erhalten.

**Umstieg von der ersten Testversion** — Alte Instanzen „Reolink Ereignisse“ bleiben aus Kompatibilitätsgründen im Objektbaum und sind stillgelegt. Nach einem erfolgreichen Empfangstest können diese alten Einträge entfernt werden. Den zugehörigen Client Socket und die Kamera-Instanzen behalten.

Das Protokoll orientiert sich an [reolink_aio](https://github.com/starkillerOG/reolink_aio/tree/main/reolink_aio/baichuan). Die Unterstützung hängt von Modell, Firmware und Konto ab. Protokoll und Rückfall wurden mit simulierten Antworten geprüft. Ein Hardwaretest steht aus.

### Diagnose im Symcon-Debugfenster

Das Debugfenster der Kamera öffnen und ein Ereignis auslösen. Die Ausgabe unterscheidet **TCP**, **WEBHOOK** und **POLLING**. **TIMER** meldet das Zurücksetzen nach der Nachlaufzeit. Eine Meldung über ein empfangenes Ereignis bedeutet noch nicht, dass die zugehörige Variable aktiviert ist.

- **TCP** zeigt für jedes vollständig empfangene Paket die Befehls-ID, auch für unbekannte Befehle und Verbindungsprüfungen (ID 93). Bei gemeinsamem Socket erscheinen die Pakete im Debug der zuständigen Kamera-Instanz.
- **ID 78** zeigt Bildwerte, **ID 79** Angaben zur seriellen Schnittstelle, **ID 291** den LED-Scheinwerfer und **ID 547** den Sirenenstatus. Bei ID 547 unterscheidet der Debug zwischen einem gemeldeten Schaltzustand und einer leeren Liste. Fehlt ein erkennbares Statusfeld, zeigt er zur Diagnose XML-Elementnamen ohne deren Inhalte. Eine fehlende Meldung bedeutet nicht, dass die Sirene ausgeschaltet ist. Jede empfangene Meldung erscheint im Debug, auch bei unverändertem Wert. Die Auswertung dient nur der Diagnose. Sie ändert keine Variablen und löst keine Abfragen aus. Um spontane Meldungen zu prüfen, nach dem Verbindungsaufbau den Scheinwerfer in der Reolink-App ein- und ausschalten und im Debug auf weitere Meldungen mit ID 291 achten.
- **ID 580** meldet eine Konfigurationsänderung. Beispiel für FTP am dritten Kanal: `TCP | Empfangen · ID 580 · Konfigurationsänderung · Befehl 70 · FTP · API-Kanal 2 (Kanal 03)`. Fehlt die Kanalangabe, wird kein Kanal angenommen. Die IDs gehören zum TCP-Protokoll. Bei ID 580 protokolliert das Modul keine Einstellungswerte und löst keine zusätzliche API-Abfrage aus.
- **FALLBACK** zeigt, weshalb die Instanz auf Polling zurückgreift. **POLLING** meldet die KI-Abfrage und Zustandswechsel.
- **API** meldet ersetzte ungültige UTF-8-Zeichen in Textfeldern von FTP-, Push- und E-Mail-Statusantworten. Der Debug nennt den Befehl und den Feldpfad, zum Beispiel `GetFtpV20.value.Ftp.password`. Unbekannte Feldnamen erscheinen als Feldnummer. Feldwerte und Zugangsdaten werden dabei nicht ausgegeben. Verwertbare Statusantworten zählen als erfolgreich. Die Kameraeinstellungen bleiben unverändert.
- **API** zeigt Befehle, bestätigte Varianten und verfügbare Fehlercodes. **NVR** zeigt, ob das Rücklesen den Schreibvorgang bestätigt hat.
- **DISCOVERY** zeigt im Debug der Gerätesuche eine Zusammenfassung der Treffer. In der Kamera-Instanz steht die Anzahl der gemeldeten und erreichbaren NVR-Kanäle.

Jeder ausgeführte API-Befehl meldet sein Ergebnis im Debugfenster, auch bei unveränderten Werten. Gleichbleibende Verbindungsstatusmeldungen werden für fünf Minuten zusammengefasst. Die Kamera-Instanz gibt keine TCP-Rohdaten aus. Vor dem Teilen von Protokollen auch den Debug des separaten Client Socket auf vertrauliche Inhalte prüfen.

### Technische Einstellungen

Für den normalen Betrieb reichen die Standardwerte. Unter **API-Funktionen → API-Prüfung und Einstellungen → Erweiterte Einstellungen** lassen sich bei Bedarf die Zertifikatsprüfung, der Webhook-Schlüssel, die Kompatibilität mit älterer Firmware, die Anzahl gebündelter Lesebefehle sowie die Nachlaufzeit und die Bildsperre anpassen.

- **Alarm-Webhooks** bleiben bei leerem Schlüssel aus Kompatibilitätsgründen offen. Einen langen zufälligen Schlüssel hinterlegen und denselben Wert als Header `X-Reolink-Key` oder URL-codiert als `?key=…` an den angezeigten Pfad anhängen. Header bevorzugen, da URLs in Protokollen landen können. Den Hook nur über vertrauenswürdige Netze oder einen abgesicherten HTTPS-Zugang bereitstellen.
- **PTZ** verwendet einen eigenen zufälligen Schlüssel, den die HTML-Steuerung mit POST im Header `X-Reolink-PTZ` übermittelt. Alte GET-Aufrufe sind gesperrt. Lesezugriff auf das PTZ-HTML nur berechtigten Personen geben.
- **HTTPS** am Gerät einschalten und die Zertifikatsprüfung aktivieren, sobald der Kameraname und die Zertifikatskette zum Vertrauensspeicher des Symcon-Servers passen. Die Prüfung ist wegen bestehender selbstsignierter Zertifikate standardmässig aus. RTSP enthält weiterhin Zugangsdaten.
- **KI-Bilder bevorzugen** – Deaktiviere unter **Schnappschüsse anzeigen** die Option **Allgemeine Bewegung**, wenn nur KI-Ereignisse ein Bewegungsbild auslösen sollen. So belegt eine vorab gemeldete Bewegung die Kamera nicht mit einem zusätzlichen Bildabruf. Bei gleichzeitigen Meldungen im selben TCP-Paket verwendet das Modul ein gemeinsames Bild und speichert die KI-Bilder zuerst.
- **Snapshots** verwenden standardmässig den Sitzungstoken. Die Option für ältere Firmware überträgt Benutzer und Passwort in der Adresse. Nur bei Bedarf aktivieren. Das Archiv übernimmt dasselbe JPEG. Die Bildsperre gilt je Ereignistyp und ist ab Werk ausgeschaltet.
- **TCP-Push** schaltet Erkennungsvariablen bei Beginn und Ende sofort. Nach fünf Minuten durchgehender Aktivität prüft das Modul den Kamerakanal mit `GetEvents` und bei Bedarf mit `GetMdState` oder `GetAiState`. Nur ein bestätigtes Ende schaltet die Variable aus. Bei anhaltender Aktivität oder unklarer Antwort folgt nach fünf Minuten die nächste Prüfung. Die Prüfung löst weder Bilder noch Lichtaktionen aus.
- **Nachlaufzeit** für Webhook und Polling ab Werk 5 Sekunden. Beim Polling gilt mindestens das Doppelte des Polling-Intervalls plus eine Sekunde, damit ein einzelner ausgefallener Abruf die Anzeige nicht unterbricht. Die Lichtsteuerung hat eine eigene Nachlaufzeit.
- **API-Abfragen** laufen automatisch nach Priorität. Zielwerte sind 5 Sekunden für IR, Spotlight und Status-LED, 10 Sekunden für Sirene, Aufnahme und Auto-Tracking, 15 Sekunden für Push-Benachrichtigungen, E-Mail, FTP und PTZ sowie 30 Sekunden für Sensitivität, Bild und Ton. WLAN und Akku werden alle 2 Minuten geprüft, Speicher und Kanalinformationen alle 10 Minuten.
- **Kameralast** schätzt das Modul anhand von Antwortzeiten und Verbindungsfehlern. Neue Instanzen bündeln standardmässig bis zu fünf kompatible Lesebefehle pro Anfrage. Bestehende Instanzen behalten ihren bisherigen Wert. Bei langsamen Antworten oder Verbindungsproblemen verlängert es den Takt von 5 auf 10 oder 20 Sekunden und reduziert die Anzahl der Abfragegruppen. Nach jeweils vier schnellen Durchläufen erhöht es das Tempo schrittweise. Änderungen des Takts erscheinen im Debug. Bei unvollständigen Sammelantworten verwendet das Modul zehn Minuten lang Einzelabrufe.
- **TCP-Push und Ereignisbilder** haben Vorrang. Während der Verarbeitung können fällige Abfragen länger warten. Bereits laufende Anfragen werden abgeschlossen. Kurze Zustandswechsel zwischen zwei Abfragen können unbemerkt bleiben.
- **Nicht unterstützte Lesebefehle** merkt sich die Instanz für das Gerät und den gewählten Kanal auch über einen Neustart hinweg. Nach einem erkannten Firmwarewechsel oder **API-Cache zurücksetzen und neu prüfen** werden sie wieder geprüft. Zeitüberschreitungen, fehlende Daten und ein Fehlercode allein lösen keine dauerhafte Sperre aus. Der Debug meldet einen erfolgreichen Wechsel des Push-Status auf `GetPushV20` einmal beim Wechsel.
- **Erkennung** zeigt je Funktion den Prüfstand. **Bestätigt** bedeutet erfolgreich gelesen, **Gemeldet** beruht auf der Geräteauskunft. **Noch nicht geprüft** bedeutet, dass kein Ergebnis vorliegt. **Daten fehlen** bedeutet, dass die Abfrage erfolgreich war, aber der benötigte Wert fehlt oder unbrauchbar ist. **Abfrage fehlgeschlagen** zeigt einen Übertragungsfehler oder einen abgelehnten Befehl an. **Nicht unterstützt** setzt einen ausdrücklichen Hinweis des Geräts voraus. Bei mehreren Befehlen zeigt ein Klick auf den Funktionsnamen die Einzelergebnisse. Die Erkennung prüft keine Schreibrechte.
- **Variante** zeigt die pro Funktion gewählte Befehlsfamilie. Das Modul prüft zuerst **V20**, auch bei `scheduleVersion = 0`. Scheitert der Leseversuch, folgt **Legacy**. Erst ein erfolgreicher Leseversuch legt die Variante fest. **Standard** steht für einen festen Befehl. Bei **Unbestimmt** steht die Variante noch nicht fest. Ein Strich bedeutet, dass kein Befehl feststeht oder kein Intervall aktiv ist. Bei Firmware stehen 10 Minuten für Geräteinformationen und 24 Stunden für die Online-Prüfung.
- **Lesen** und **Schreiben** zeigen die zugehörigen API-Befehle. Bei der MD-Sensitivität heissen sie beispielsweise `GetMdAlarm` und `SetMdAlarm` oder bei Legacy `GetAlarm` und `SetAlarm`. Die Prüfung führt keine Schreibbefehle aus und bestätigt keine Schreibrechte. Für PTZ zeigt die Tabelle die Preset-Befehle. Bewegungen verwenden `PtzCtrl`.
- Beim Verbindungsaufbau und nach einem Ausfall prüft das Modul die aktivierten API-Funktionen einmal in kleinen Gruppen. Bekannte, ausdrücklich nicht unterstützte Befehle bleiben gesperrt. TCP-Push und Schnappschüsse haben Vorrang. Danach gelten die normalen Abfrageintervalle. Die Grundprüfung kann auch deaktivierte Grundfunktionen erkennen.
- Die Tabelle bleibt während der Bearbeitung unverändert. Ein Klick auf den Funktionsnamen zeigt den aktuellen Prüfstatus. Beim erneuten Öffnen der Konfiguration lädt die gesamte Tabelle die gespeicherten Ergebnisse. Die Instanz speichert die Ergebnisse über Modulupdates hinweg. Ein Wechsel der Verbindung, des NVR-Kanals oder der Firmware löst eine neue Prüfung aus. Mit **API-Cache zurücksetzen und neu prüfen** lassen sich auch gesperrte Befehle erneut testen.
- **Kamera-API erreichbar** meldet bei aktiven Instanzen erst nach drei Verbindungsfehlern in Folge Alarm. Eine empfangene HTTP-Antwort beendet die Fehlerfolge, auch wenn die Kamera einen Befehl ablehnt oder ungültiges JSON liefert. „Letzter API-Erfolg“ zeigt die letzte erfolgreiche Anfrage. „API-Antwortzeit“ misst die letzte Anfrage in Millisekunden.
- **Letzte 60 Minuten** zeigt erfolgreiche und fehlerhafte Anfragen, die darin enthaltenen Ablehnungen und die Erfolgsquote in Prozent. Die Auswertung umfasst die laufende und die 59 vorigen Minuten. Jede HTTP-Anfrage zählt höchstens einmal. Ausdrücklich nicht unterstützte Befehle bleiben aus der Statistik und dem letzten Fehler ausgeschlossen. Enthält eine Gruppe nur solche Antworten, zählt sie weder als Erfolg noch als Fehler. Bei gemischten Antworten entscheiden die übrigen Befehle. Ein echter Fehler in der Gruppe zählt als eine fehlerhafte Anfrage. Wiederholungen, Anmeldungen, Funktionsprüfungen und Schnappschüsse zählen einzeln. Ohne Anfragen stehen beide Zähler und die Quote auf null.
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

**Optionaler Schlüssel** — Unter **API-Funktionen → API-Prüfung und Einstellungen → Erweiterte Einstellungen** kann ein Schlüssel hinterlegt werden. Die Schaltfläche verwendet die lokale HTTP-Adresse und hängt den gespeicherten Schlüssel URL-codiert als `?key=…` an. Er ist auf dem Gerät und möglicherweise in Protokollen sichtbar. Nur im vertrauenswürdigen Netz verwenden. Für eine abweichende Adresse oder einen HTTPS-Rückruf den Eintrag manuell konfigurieren. Die automatische HTTPS-Prüfung betrifft die Verbindung von Symcon zur Kamera.

---

## 8. Erweiterte Instanzfunktionen

### Einstellungen gemeinsam senden

Mit `REOCAM_SetCameraSettings` übergibt ein Skript mehrere Werte einer aktivierten Funktion in einem Aufruf. Das Modul sendet einen gemeinsamen Schreibbefehl und prüft die Werte durch Rücklesen. Ist die Bestätigung unvollständig oder weicht ein Wert ab, liefert die Funktion `false`. Die Kamera kann dann schon einzelne Änderungen übernommen haben.

```php
$ok = REOCAM_SetCameraSettings($instanzID, json_encode([
    'WhiteLed' => true,
    'Mode' => 1,
    'Bright' => 65
]));
```

Je Aufruf ist eine der folgenden Gruppen möglich.

- Spotlight mit `WhiteLed` (Boolean), `Mode` (0–2) und `Bright` (0–100).
- Auto-Tracking mit `AutoTracking`, `AutoTrackPerson`, `AutoTrackVehicle` und `AutoTrackAnimal` (jeweils Boolean). Unveränderte Erkennungsarten bleiben erhalten.
- E-Mail bei Direktkameras mit `EmailInterval` (30, 60, 300, 600 oder 1800 Sekunden) und `EmailContent` (0–3). `EmailNotify` (Boolean) lässt sich bei V20 mit den beiden Werten kombinieren. Bei Legacy muss es einzeln gesetzt werden.

Einzelne Schaltaktionen in der Visualisierung werden weiterhin sofort ausgeführt. Rekorderweite Einstellungen bleiben separat.

### Weitere Funktionen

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

## 10. Lizenz

Dieses Modul steht unter der MIT-Lizenz.
© 2025 Stefan Künzli
https://opensource.org/licenses/MIT
