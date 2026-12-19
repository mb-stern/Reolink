<?php

trait ReolinkEvents
{
    private const PUSH_SOCKET = '{3CFF0FD9-E306-41DB-9B5A-9D06D38576C3}';

    private function eventMode(): string
    {
        $mode = $this->ReadPropertyString('EventMode');
        $nvr = $this->ReadPropertyBoolean('ExperimentalNvr');
        if ($mode === 'tcp' || $mode === 'poll' || ($mode === 'webhook' && !$nvr)) return $mode;
        if ($this->newSetup()) return $this->GetBuffer('AutoEvent') ?: 'tcp';
        if ($this->ReadPropertyBoolean('EnableTcpPush')) return 'tcp';
        if ($this->ReadPropertyBoolean('EnablePolling')) return 'poll';
        return $nvr ? 'off' : 'webhook';
    }

    public function UsesTcpPush(): bool
    {
        return $this->eventMode() === 'tcp';
    }

    private function eventFields(string $url): array
    {
        $nvr = $this->ReadPropertyBoolean('ExperimentalNvr');
        $mode = $this->eventMode();
        $options = $this->eventOptions();
        return [
            ['type'=>'Label', 'name'=>'TransportStatus', 'caption'=>$this->transportLabel()],
            ['type'=>'Select', 'name'=>'EventMode', 'caption'=>'Ereignisempfang', 'options'=>$options,
                'onChange'=>'IPS_RequestAction($id, "PreviewEvents", $EventMode);'],
            ...$this->eventDetails($mode, $nvr, $url)
        ];
    }

    private function eventOptions(): array
    {
        $mode = $this->eventMode();
        $nvr = $this->ReadPropertyBoolean('ExperimentalNvr');
        $choices = ['tcp'=>'TCP-Push'];
        if (!$nvr) $choices['webhook'] = 'Webhook';
        $choices['poll'] = 'Polling';
        if ($mode === 'off') $choices['off'] = 'Aus (bisherige Einstellung)';
        $options = [];
        foreach ($choices as $key => $caption) {
            // Keep old boolean settings until a different option is explicitly applied.
            $options[] = ['caption'=>$caption, 'value'=>$mode === $key ? $this->ReadPropertyString('EventMode') : $key];
        }
        return $options;
    }

    private function eventDetails(string $mode, bool $nvr, string $url): array
    {
        return [
            ['type'=>'Label', 'name'=>'PushPort', 'caption'=>$this->pushPortStatus()],
            ['type'=>'Label', 'name'=>'SocketHint', 'visible'=>$mode === 'tcp',
                'caption'=>'Symcon Client Socket auf Port 9000 verwenden. Bis zur Bestätigung läuft Polling.'],
            ['type'=>'NumberSpinner', 'name'=>'PollingInterval', 'caption'=>'Polling-Intervall', 'suffix'=>'Sekunden',
                'minimum'=>2, 'maximum'=>3600, 'visible'=>$mode === 'poll'],
            ...($nvr ? [['type'=>'Label','caption'=>'NVR ohne Webhook. Der Empfang gilt für den gewählten Kanal.']] : [
                ['type'=>'ColumnLayout', 'name'=>'WebhookSettings', 'visible'=>$mode === 'webhook', 'items'=>[
                    ['type'=>'Label', 'name'=>'WebhookFull', 'caption'=>'Webhook-Pfad: ' . $url],
                    ['type'=>'PasswordTextBox', 'name'=>'WebhookSecret', 'caption'=>'Schlüssel für Alarm-Webhooks'],
                    ['type'=>'Label','caption'=>'Leer erlaubt Alarme ohne Schlüssel. Sonst X-Reolink-Key oder ?key=… senden.'],
                    ['type'=>'Button', 'caption'=>'Fehlenden Webhook auf Kamera einrichten',
                        'confirm'=>'Gespeicherte Kamera verwenden und angezeigte HTTP-Adresse eintragen? Ein konfigurierter Webhook-Schlüssel wird in der URL mitgesendet und ist auf der Kamera sichtbar.',
                        'onClick'=>'IPS_RequestAction($id, "AddCameraWebhook", true);'],
                    ['type'=>'Label', 'name'=>'WebhookResult', 'caption'=>'Zuerst Einstellungen übernehmen und die Adresse prüfen.']
                ]]
            ]),
            ['type'=>'Button', 'caption'=>'Verbindung prüfen', 'onClick'=>'IPS_RequestAction($id, "CheckConnection", $CameraIP);',
                'confirm'=>$this->UsesHttps() ? '' : 'Gespeicherte Verbindung prüfen und bei erfolgreicher HTTPS-Anmeldung auf HTTPS wechseln?'],
            ['type'=>'Label', 'name'=>'ConnectionResult', 'caption'=>'Änderungen vor dem Prüfen übernehmen. Geprüft werden die gespeicherten Daten.'],
            ['type'=>'Label', 'name'=>'EventStatus', 'caption'=>$this->eventStatus()]
        ];
    }

    private function previewEvents(string $choice): void
    {
        $mode = $choice === 'default' ? $this->eventMode() : $choice;
        $this->UpdateFormField('PollingInterval', 'visible', $mode === 'poll');
        $this->UpdateFormField('SocketHint', 'visible', $mode === 'tcp');
        if (!$this->ReadPropertyBoolean('ExperimentalNvr')) {
            $this->UpdateFormField('WebhookSettings', 'visible', $mode === 'webhook');
        }
        $this->UpdateFormField('EventStatus', 'caption', $mode === $this->eventMode() ? $this->eventStatus() : 'Auswahl mit Übernehmen aktivieren.');
    }

    private function checkConnection(string $address): void
    {
        if (!$this->isActive() || trim($address) !== trim($this->ReadPropertyString('CameraIP'))
            || trim($address) === '' || $this->ReadPropertyString('Username') === '' || $this->ReadPropertyString('Password') === '') {
            $this->UpdateFormField('ConnectionResult', 'caption', 'Zuerst Adresse und Zugangsdaten übernehmen und Instanz aktivieren.');
            return;
        }
        $this->UpdateFormField('PushPort', 'caption', $this->pushPortStatus(true));
        if ($this->newSetup() && $this->ReadPropertyString('EventMode') === 'default') {
            $port = json_decode($this->GetBuffer('PortCheck'), true);
            if (!empty($port['open']) !== $this->UsesTcpPush()) {
                $this->SetTimerInterval('Maintain', 0);
                $this->resetSession();
                $this->configureEvents();
            }
            $this->UpdateFormField('EventMode', 'options', json_encode($this->eventOptions()));
            $this->previewEvents($this->eventMode());
        }
        $previous = $this->ReadAttributeString('ApiTransport');
        $wasHttp = !$this->UsesHttps();
        if ($wasHttp) $this->checkTransport(true);
        $upgrade = $wasHttp && $this->UsesHttps();
        if ($upgrade) $this->clearTransportToken();
        $dev = $this->apiGetDevInfoCached(true);
        if ($upgrade && !$dev) {
            $this->WriteAttributeString('ApiTransport', $previous);
            $this->clearTransportToken();
        }
        $this->UpdateFormField('TransportStatus', 'caption', $this->transportLabel());
        $channel = '';
        if ($dev && $this->ReadPropertyBoolean('ExperimentalNvr')) {
            $this->readNvrChannels();
            $channel = isset($this->DiscoveryChannels()[$this->channel()])
                ? ' · Kanal online' : ' · Kanal nicht als online gemeldet';
        }
        $this->UpdateFormField('ConnectionResult', 'caption', $dev
            ? 'API-Verbindung bestätigt. ' . ($dev['model'] ?? '') . $channel : 'API-Verbindung fehlgeschlagen. Adresse, Zugriff und Anmeldung prüfen.');
        if ($dev) {
            $this->updateDeviceHeader($dev);
            if ($this->eventMode() === 'poll') $this->pollAiState();
        }
        $this->UpdateFormField('EventStatus', 'caption', $this->eventStatus());
    }

    private function clearTransportToken(): void
    {
        $this->WriteAttributeString('ApiToken', '');
        $this->WriteAttributeInteger('ApiTokenExpiresAt', 0);
        $this->SetTimerInterval('TokenRenewalTimer', 0);
    }

    private function pushPortStatus(bool $refresh = false): string
    {
        $host = trim($this->ReadPropertyString('CameraIP'));
        if (!$this->isActive() || $host === '' || $this->ReadPropertyString('Username') === ''
            || $this->ReadPropertyString('Password') === '') return 'TCP 9000 · Zuerst Zugangsdaten übernehmen und Instanz aktivieren.';
        if (!filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
            && !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) return 'TCP 9000 · IPv4-Adresse oder Hostname erforderlich.';
        $cached = json_decode($this->GetBuffer('PortCheck'), true);
        if ($refresh || ($cached['host'] ?? '') !== $host || time() - ($cached['ts'] ?? 0) >= 300) {
            if (!function_exists('stream_socket_client')) return 'TCP 9000 · Portprüfung nicht verfügbar.';
            $connection = @stream_socket_client('tcp://' . $host . ':9000', $errno, $error, 0.7);
            $cached = ['host'=>$host, 'ts'=>time(), 'open'=>is_resource($connection)];
            if ($connection) fclose($connection);
            $this->SetBuffer('PortCheck', json_encode($cached));
        }
        $this->debugState('TCP', 'port', $cached['open'] ? 'Port 9000 erreichbar' : 'Port 9000 nicht erreichbar');
        return $cached['open'] ? 'TCP 9000 offen. Ereignisempfang separat prüfen.'
            : 'TCP 9000 nicht erreichbar. Medienport und Firewall prüfen.';
    }

    private function eventStatus(): string
    {
        if (!$this->isActive()) return 'Ereignisempfang pausiert.';
        if (!$this->UsesTcpPush()) {
            return match ($this->eventMode()) {
                'poll' => $this->GetBuffer('EventReceipt') ?: 'Polling gewählt. Warte auf eine gültige Antwort.',
                'webhook' => $this->GetBuffer('EventReceipt') ?: 'Webhook gewählt. Warte auf einen Kamera-Alarm oder Test.',
                default => 'Ereignisempfang ausgeschaltet.'
            };
        }
        return $this->GetBuffer('PushStatus') ?: 'TCP-Push noch nicht bestätigt. Polling aktiv.';
    }

    private function confirmReceipt(string $message): void
    {
        if ($this->GetBuffer('EventReceipt') === $message) return;
        $this->SetBuffer('EventReceipt', $message);
        $this->UpdateFormField('EventStatus', 'caption', $message);
    }

    private function showEventStatus(string $message): void
    {
        if ($this->GetBuffer('PushStatus') === $message) return;
        $this->dbg(str_contains($message, 'Polling aktiv') ? 'FALLBACK' : 'TCP', $this->debugChannel() . ' – ' . $message);
        $this->SetBuffer('PushStatus', $message);
        $this->UpdateFormField('EventStatus', 'caption', $message);
    }

    private function configureEvents(): void
    {
        $this->SetBuffer('PushStatus', '');
        $this->SetBuffer('PushSeen', '{}');
        $this->SetBuffer('PushTypes', '{}');
        $this->SetBuffer('PushStart', (string)microtime(true));
        $this->SetBuffer('NextPoll', '0');
        $this->SetBuffer('Receiver', '');
        $this->SetBuffer('EventReceipt', '');
        if ($this->newSetup() && $this->ReadPropertyString('EventMode') === 'default') {
            $this->UpdateFormField('PushPort', 'caption', $this->pushPortStatus());
            $port = json_decode($this->GetBuffer('PortCheck'), true);
            $pending = $this->ReadPropertyString('Username') === '' || $this->ReadPropertyString('Password') === '';
            $open = ($port['host'] ?? '') === trim($this->ReadPropertyString('CameraIP')) && !empty($port['open']);
            $fallback = $this->ReadPropertyBoolean('ExperimentalNvr') ? 'poll' : 'webhook';
            $this->SetBuffer('AutoEvent', ($pending || $open) ? 'tcp' : $fallback);
        }
        $push = $this->UsesTcpPush();
        $poll = $this->eventMode() === 'poll';
        $this->SetTimerInterval('PollingTimer', $push ? 1000 :
            ($poll ? max(1, $this->ReadPropertyInteger('PollingInterval')) * 1000 : 0));
        if (!$push) {
            $this->debugState('POLLING', 'config', $this->eventStatus());
            return;
        }

        $host = trim($this->ReadPropertyString('CameraIP'));
        $user = $this->ReadPropertyString('Username');
        if ($host === '' || $user === '' || $this->ReadPropertyString('Password') === '') return;
        if (!function_exists('openssl_decrypt') || !function_exists('simplexml_load_string')) {
            $this->showEventStatus('TCP-Push benötigt OpenSSL und SimpleXML. Polling aktiv.');
            return;
        }
        $this->SetTimerInterval('Maintain', 5000);
        $this->showEventStatus('TCP-Push wird geprüft. Polling aktiv.');
    }

    private function attachSocket(): bool
    {
        // Respect the connection selected by Symcon. Never change another I/O's settings.
        if (IPS_GetInstance($this->InstanceID)['ConnectionID']) return true;
        $host = trim($this->ReadPropertyString('CameraIP'));
        $matches = [];
        foreach (IPS_GetInstanceListByModuleID(self::PUSH_SOCKET) as $id) {
            if (IPS_GetProperty($id, 'Host') === $host && IPS_GetProperty($id, 'Port') === 9000) {
                $matches[] = $id;
            }
        }
        if (count($matches) !== 1) {
            $this->debugState('TCP', 'attach', count($matches) . ' passende Client Sockets für TCP 9000 – eindeutige Zuordnung fehlt');
            return false;
        }
        $ok = IPS_ConnectInstance($this->InstanceID, $matches[0]);
        $this->debugState('TCP', 'attach', 'Client Socket #' . $matches[0] . ($ok ? ' zugeordnet' : ' – Zuordnung fehlgeschlagen'));
        return $ok;
    }

    private function consumePush(): bool
    {
        $id = (int)$this->GetBuffer('Receiver');
        if (!$id) return false;
        try {
            if (!$this->validSocket() || !IPS_InstanceExists($id)) {
                $this->debugState('FALLBACK', 'socket', $this->debugChannel() . ' – Client Socket oder Empfangsinstanz nicht verfügbar');
                return false;
            }
            if ($id === $this->InstanceID) {
                $state = $this->ChannelState($this->channel());
            } else {
                $owner = IPS_GetInstance($id);
                if ($owner['ModuleInfo']['ModuleID'] !== self::CAMERA
                    || $owner['ConnectionID'] !== IPS_GetInstance($this->InstanceID)['ConnectionID']
                    || IPS_GetProperty($id, 'Username') !== $this->ReadPropertyString('Username')) return false;
                $state = REOCAM_ChannelState($id, $this->channel());
            }
            $row = json_decode($state, true);
        } catch (Throwable $e) {
            $this->debugState('FALLBACK', 'data', $this->debugChannel() . ' – TCP-Status nicht lesbar (' . get_class($e) . ')');
            return false;
        }
        if (empty($row['state'])) {
            $this->debugState('FALLBACK', 'data', $this->debugChannel() . ' – keine aktuelle TCP-Kanalmeldung');
            return false;
        }
        $previous = json_decode($this->GetBuffer('PushSeen'), true) ?: [];
        $observed = json_decode($this->GetBuffer('PushTypes'), true) ?: [];
        $names = ['people'=>'Person','vehicle'=>'Fahrzeug','dog_cat'=>'Tier','motion'=>'Bewegung','visitor'=>'Klingeln'];
        foreach ($row['state'] as $type => $state) {
            $last = $row['positive'][$type] ?? 0;
            $new = $last > ($previous[$type] ?? (float)$this->GetBuffer('PushStart'));
            if ($new && isset($names[$type])) $observed[$type] = $names[$type];
            if ($type === 'visitor') {
                $switch = @$this->GetIDForIdent('Push_Besucher');
                if (!$this->ReadPropertyBoolean('ShowVisitorElements') || ($switch && !GetValue($switch))) continue;
            }
            // A short alarm may already have ended before the next timer tick.
            $this->updateDetectionState($type, (int)($new || ($state && time() - $row['seen'] <= 10)), 'TCP');
        }
        $this->SetBuffer('PushTypes', json_encode($observed));
        $this->SetBuffer('PushSeen', json_encode($row['positive'] ?? []));
        if (in_array(1, $row['state'], true) && time() - $row['seen'] > 10) {
            $this->debugState('FALLBACK', 'data', $this->debugChannel() . ' – aktiver Alarm seit über 10 s ohne Aktualisierung');
            return false;
        }
        if (time() - ($row['ai'] ?? 0) > 120) {
            $this->debugState('FALLBACK', 'data', $this->debugChannel() . ' – kein aktueller KI-Status über TCP');
            return false;
        }
        return true;
    }

    private function observedEvents(): string
    {
        $types = json_decode($this->GetBuffer('PushTypes'), true);
        return $types ? ' Per TCP empfangen – ' . implode(', ', $types) : '';
    }

    private function receiveOrPoll(): void
    {
        if ($this->UsesTcpPush()) {
            if ($this->consumePush()) {
                $this->showEventStatus('TCP-Push für diesen Kanal bestätigt. Polling in Bereitschaft.' . $this->observedEvents());
                return;
            }
            if ((int)$this->GetBuffer('Receiver')) {
                $this->showEventStatus('TCP-Push nicht bestätigt oder unterbrochen. Polling aktiv.' . $this->observedEvents());
            }
            if (time() < (int)$this->GetBuffer('NextPoll')) return;
            $this->SetBuffer('NextPoll', (string)(time() + max(2, $this->ReadPropertyInteger('PollingInterval'))));
        }
        $this->pollAiState();
    }
}
