<?php

trait ReolinkEvents
{
    private const PUSH_SOCKET = '{3CFF0FD9-E306-41DB-9B5A-9D06D38576C3}';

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
        if (!$this->ReadPropertyBoolean('EnableTcpPush')) {
            if ($this->ReadPropertyBoolean('EnablePolling')) return 'Polling aktiv. TCP-Push ist ausgeschaltet.';
            return $this->ReadPropertyBoolean('ExperimentalNvr') ? 'Ereignisempfang ausgeschaltet.' : 'TCP-Push und Polling aus. Webhook separat einrichten.';
        }
        return $this->GetBuffer('PushStatus') ?: 'TCP-Push noch nicht bestätigt. Polling aktiv.';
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
        $push = $this->ReadPropertyBoolean('EnableTcpPush');
        $poll = $this->ReadPropertyBoolean('EnablePolling');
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
        if ($this->ReadPropertyBoolean('EnableTcpPush')) {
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
