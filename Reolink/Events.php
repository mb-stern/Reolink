<?php

trait ReolinkEvents
{
    private const PUSH_CHECK_SECONDS = 300;
    private const PUSH_DETECTIONS = ['people'=>'Person','vehicle'=>'Fahrzeug','dog_cat'=>'Tier','motion'=>'Bewegung','visitor'=>'Besucher'];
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
            ['type'=>'Label', 'name'=>'TransportStatus', 'visible'=>!$this->UsesHttps(), 'caption'=>$this->transportLabel()],
            ['type'=>'Button', 'name'=>'SwitchHttps', 'visible'=>$this->canSwitchHttps(), 'caption'=>'Auf HTTPS umstellen',
                'onClick'=>'IPS_RequestAction($id, "SwitchHttps", $CameraIP);'],
            ['type'=>'Select', 'name'=>'EventMode', 'caption'=>'Ereignisempfang', 'options'=>$options,
                'onChange'=>'IPS_RequestAction($id, "PreviewEvents", $EventMode);'],
            ['type'=>'Label', 'name'=>'PushAdvice', 'visible'=>$this->recommendTcpPush($mode),
                'caption'=>"Port 9000 ist erreichbar. Empfohlen ist ein Wechsel auf TCP-Push.\nMit TCP-Push können mehrere Symcon-Instanzen Benachrichtigungen von derselben Kamera erhalten."],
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
        $retry = $this->needsPortRetry($mode);
        return [
            ['type'=>'Button', 'name'=>'RetryPort', 'visible'=>$retry,
                'caption'=>'TCP 9000 nicht erreichbar – erneut prüfen',
                'onClick'=>'IPS_RequestAction($id, "CheckPushPort", $CameraIP);'],
            ['type'=>'NumberSpinner', 'name'=>'PollingInterval', 'caption'=>'Polling-Intervall', 'suffix'=>'Sekunden',
                'minimum'=>2, 'maximum'=>3600, 'visible'=>$mode === 'poll'],
            ...($nvr ? [] : [
                ['type'=>'Label', 'name'=>'WebhookFull', 'visible'=>$mode === 'webhook', 'caption'=>'Webhook-Pfad: ' . $url],
                ['type'=>'Button', 'name'=>'SendWebhook', 'visible'=>$mode === 'webhook',
                    'caption'=>'Webhook an Kamera senden',
                    'confirm'=>$this->ReadPropertyString('WebhookSecret') === '' ? '' : 'Der gespeicherte Schlüssel wird in der Webhook-Adresse mitgesendet. Fortfahren?',
                    'onClick'=>'IPS_RequestAction($id, "AddCameraWebhook", $CameraIP);'],
                ['type'=>'Label', 'name'=>'WebhookResult', 'visible'=>false, 'caption'=>'']
            ]),
            ['type'=>'Label', 'name'=>'ConnectionResult', 'caption'=>'', 'visible'=>false],
            ['type'=>'Label', 'name'=>'EventStatus', 'visible'=>!$retry && $mode === 'tcp', 'caption'=>$this->eventStatus()]
        ];
    }

    private function previewEvents(string $choice): void
    {
        $mode = $choice === 'default' ? $this->eventMode() : $choice;
        $this->UpdateFormField('PushAdvice', 'visible', $this->recommendTcpPush($mode));
        $this->UpdateFormField('PollingInterval', 'visible', $mode === 'poll');
        $retry = $this->needsPortRetry($mode);
        $this->UpdateFormField('RetryPort', 'visible', $retry);
        $this->UpdateFormField('EventStatus', 'visible', !$retry && $mode === 'tcp');
        if (!$this->ReadPropertyBoolean('ExperimentalNvr')) {
            $this->UpdateFormField('WebhookFull', 'visible', $mode === 'webhook');
            $this->UpdateFormField('ShowTestElements','visible',$mode === 'webhook');
            $this->UpdateFormField('SendWebhook', 'visible', $mode === 'webhook');
            $this->UpdateFormField('WebhookResult', 'visible', false);
        }
        $this->UpdateFormField('EventStatus', 'caption', $mode === $this->eventMode() ? $this->eventStatus() : '');
    }

    private function recommendTcpPush(string $mode): bool
    {
        return in_array($mode, ['webhook', 'poll'], true) && $this->portOpen() === true;
    }

    private function needsPortRetry(string $mode): bool
    {
        return $mode === 'tcp' && $this->portOpen() === false;
    }

    private function checkConnection(string $address, bool $portOnly = false): void
    {
        if (!$this->isActive() || trim($address) !== trim($this->ReadPropertyString('CameraIP'))
            || trim($address) === '' || $this->ReadPropertyString('Username') === '' || $this->ReadPropertyString('Password') === '') {
            $this->UpdateFormField('ConnectionResult', 'caption', 'Zuerst Adresse und Zugangsdaten übernehmen und Instanz aktivieren.');
            return;
        }
        $open = $this->portOpen(true);
        if ($portOnly && !$open && !$this->UsesTcpPush()) return;
        if ($open !== null && $this->newSetup() && $this->ReadPropertyString('EventMode') === 'default') {
            if (($open || $this->ReadPropertyBoolean('ExperimentalNvr')) !== $this->UsesTcpPush()) {
                $this->SetTimerInterval('Maintain', 0);
                $this->resetSession();
                $this->configureEvents();
            }
            $this->UpdateFormField('EventMode', 'options', json_encode($this->eventOptions()));
        }
        $this->previewEvents($this->eventMode());
        if ($this->UsesTcpPush() && $this->portOpen() && function_exists('openssl_decrypt') && function_exists('simplexml_load_string')) {
            $this->Maintain();
        }
        if ($portOnly) return;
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
        $this->UpdateFormField('TransportStatus', 'visible', !$this->UsesHttps());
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

    private function portOpen(bool $refresh = false): ?bool
    {
        if ($this->restartPending()) return null;
        $host = trim($this->ReadPropertyString('CameraIP'));
        if (!$this->isActive() || $host === '' || $this->ReadPropertyString('Username') === ''
            || $this->ReadPropertyString('Password') === '') return null;
        if (!filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
            && !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) return null;
        $cached = json_decode($this->GetBuffer('PortCheck'), true);
        if ($refresh || ($cached['host'] ?? '') !== $host || time() - ($cached['ts'] ?? 0) >= 300) {
            if (!function_exists('stream_socket_client')) return null;
            $connection = @stream_socket_client('tcp://' . $host . ':9000', $errno, $error, 0.7);
            $cached = ['host'=>$host, 'ts'=>time(), 'open'=>is_resource($connection)];
            if ($connection) fclose($connection);
            $this->SetBuffer('PortCheck', json_encode($cached));
        }
        $this->debugState('TCP', 'port', $cached['open'] ? 'Port 9000 erreichbar' : 'Port 9000 nicht erreichbar');
        return (bool)$cached['open'];
    }

    private function tcpSubscriptionActive(): bool
    {
        return $this->isActive() && $this->UsesTcpPush() && !$this->restartPending()
            && $this->GetBuffer('PushFallback') !== '1'
            && str_starts_with($this->GetBuffer('PushStatus'), 'TCP-Push bestätigt.');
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
        $status = $this->GetBuffer('PushStatus');
        return $this->tcpSubscriptionActive() ? 'TCP-Push verbunden' : ($status ?: 'TCP-Push wird verbunden.');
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
        $this->UpdateFormField('EventStatus', 'caption', $this->eventStatus());
    }

    private function startFallback(string $reason): void
    {
        if ($this->GetBuffer('PushFallback') === '1') return;
        $this->SetBuffer('PushFallback', '1');
        $this->releasePushDetections();
        $this->showEventStatus($reason . ' Polling aktiv.');
    }

    private function socketAttemptFailed(string $reason): void
    {
        if ($this->GetBuffer('SocketMiss') === '1') {
            $this->startFallback($reason);
            return;
        }
        $this->SetBuffer('SocketMiss', '1');
        if ($this->GetBuffer('PushFallback') !== '1') $this->showEventStatus('TCP-Push wird neu verbunden.');
    }

    private function configureEvents(): void
    {
        $this->SetBuffer('PushStatus', '');
        $this->SetBuffer('PushFallback', '');
        $this->SetBuffer('HandshakeTimeouts', '');
        $this->SetBuffer('SocketMiss', '');
        $this->SetBuffer('PushQueue', '');
        $this->SetBuffer('TcpInbox', '');
        $this->SetBuffer('PushTypes', '{}');
        $this->SetBuffer('NextPoll', '0');
        $this->SetBuffer('Receiver', '');
        $this->SetBuffer('EventReceipt', '');
        if ($this->newSetup() && $this->ReadPropertyString('EventMode') === 'default') {
            $open = $this->portOpen();
            // NVRs stay in TCP mode so a temporary port failure gets a retry and automatic recovery.
            $directFallback = $open === false && !$this->ReadPropertyBoolean('ExperimentalNvr');
            $this->SetBuffer('AutoEvent', $directFallback ? 'webhook' : 'tcp');
        }
        $push = $this->UsesTcpPush();
        $poll = $this->eventMode() === 'poll';
        $this->SetTimerInterval('PollingTimer', $push ? 1000 :
            ($poll ? max(1, $this->ReadPropertyInteger('PollingInterval')) * 1000 : 0));
        if (!$push) {
            $this->releasePushDetections();
            if ($this->newSetup() && $this->ReadPropertyString('EventMode') === 'default') {
                $this->SetTimerInterval('Maintain', 60000);
            }
            $this->debugState('POLLING', 'config', $this->eventStatus());
            return;
        }

        $host = trim($this->ReadPropertyString('CameraIP'));
        $user = $this->ReadPropertyString('Username');
        if ($host === '' || $user === '' || $this->ReadPropertyString('Password') === '') return;
        // Variable values survive a kernel restart, runtime deadlines do not.
        foreach (self::PUSH_DETECTIONS as $ident) {
            $id = @$this->GetIDForIdent($ident);
            if ($id && GetValue($id) && !$this->GetBuffer('PushDue_' . $ident)) {
                $this->SetBuffer('PushDue_' . $ident, (string)(time() + self::PUSH_CHECK_SECONDS));
                $this->SetTimerInterval($ident . '_Reset', 0);
            }
        }
        if (!function_exists('openssl_decrypt') || !function_exists('simplexml_load_string')) {
            $this->startFallback('TCP-Push benötigt OpenSSL und SimpleXML.');
            return;
        }
        // ApplyChanges discards our session key, but the parent may still be logged in.
        // Defer any socket operation to the elected receiver's maintenance tick.
        $this->SetBuffer('StartupSocket', $this->validSocket()
            ? (string)IPS_GetInstance($this->InstanceID)['ConnectionID'] : '');
        $this->SetTimerInterval('Maintain', 5000);
        $this->showEventStatus('TCP-Push wird verbunden.');
    }

    private function namePushSocket(int $id, bool $created = false): void
    {
        if (!$id || $this->GetBuffer('NamedSocket') === (string)$id) return;
        try {
            $host = trim($this->ReadPropertyString('CameraIP'));
            if ($host === '' || IPS_GetInstance($id)['ModuleInfo']['ModuleID'] !== self::PUSH_SOCKET
                || IPS_GetProperty($id,'Host') !== $host || IPS_GetProperty($id,'Port') !== 9000) return;
            $name = trim(IPS_GetName($id));
            if ($name === '' || ($created && $name === 'Client Socket')) {
                // A shared recorder socket must not carry an individual channel name.
                $device = $this->ReadPropertyBoolean('ExperimentalNvr')
                    ? 'NVR · ' . $host : (trim(IPS_GetName($this->InstanceID)) ?: $host);
                if (!IPS_SetName($id, 'Reolink · ' . $device)) return;
            }
            $this->SetBuffer('NamedSocket', (string)$id);
        } catch (Throwable $e) {
            $this->debugState('TCP','name',"Name für Client Socket #$id konnte nicht gesetzt werden");
        }
    }

    private function attachSocket(): bool
    {
        $parent = IPS_GetInstance($this->InstanceID)['ConnectionID'];
        if ($parent) {
            $this->namePushSocket($parent);
            return true;
        }
        $retry = $this->GetBuffer('SocketMiss') === '1' && !$this->GetBuffer('PushFallback');
        if (!$this->portOpen() && !($retry && $this->portOpen(true))) return false;
        $host = trim($this->ReadPropertyString('CameraIP'));
        $lock = 'REOCAM_Socket_' . md5(strtolower($host));
        if (!IPS_SemaphoreEnter($lock, 0)) return false;
        try {
            return $this->connectSocket($host);
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }

    private function connectSocket(string $host): bool
    {
        if (IPS_GetInstance($this->InstanceID)['ConnectionID']) return true;
        $matches = [];
        foreach (IPS_GetInstanceListByModuleID(self::PUSH_SOCKET) as $id) {
            if (IPS_GetProperty($id, 'Host') === $host && IPS_GetProperty($id, 'Port') === 9000) {
                $matches[] = $id;
            }
        }
        if (!$matches) {
            $id = IPS_CreateInstance(self::PUSH_SOCKET);
            if (!$id) return false;
            $configured = false;
            try {
                $configured = IPS_SetProperty($id, 'Host', $host) && IPS_SetProperty($id, 'Port', 9000)
                    && IPS_SetProperty($id, 'Open', true) && IPS_ApplyChanges($id);
            } finally {
                if (!$configured) IPS_DeleteInstance($id);
            }
            if (!$configured) return false;
            $this->namePushSocket($id, true);
            $matches[] = $id;
        }
        if (count($matches) !== 1) {
            $this->debugState('TCP', 'attach', count($matches) . ' passende Client Sockets für TCP 9000 – eindeutige Zuordnung fehlt');
            return false;
        }
        $ok = IPS_ConnectInstance($this->InstanceID, $matches[0]);
        if ($ok) $this->namePushSocket($matches[0]);
        $this->debugState('TCP', 'attach', 'Client Socket #' . $matches[0] . ($ok ? ' zugeordnet' : ' – Zuordnung fehlgeschlagen'));
        return $ok;
    }

    // Called by the decoder on the socket owner, also for sibling NVR channels.
    public function QueuePush(int $owner, int $channel, string $payload): bool
    {
        if ($channel !== $this->channel() || !$this->isActive() || !$this->UsesTcpPush()
            || $this->restartPending() || !$this->validSocket()
            || (int)$this->GetBuffer('Receiver') !== $owner) return false;
        if ($owner !== $this->InstanceID && (!IPS_InstanceExists($owner)
            || IPS_GetInstance($owner)['ConnectionID'] !== IPS_GetInstance($this->InstanceID)['ConnectionID']
            || IPS_GetProperty($owner, 'Username') !== $this->ReadPropertyString('Username'))) return false;
        $row = json_decode($payload, true);
        if (!is_array($row['state'] ?? null)) return false;
        return (bool)$this->pushBufferLock(function () use ($row) {
            $this->SetBuffer('PushQueue', $this->GetBuffer('PushQueue') . json_encode($row['state']) . "\n");
            return true;
        });
    }

    public function ProcessPush(): void
    {
        $lock = 'REOCAM_PushApply_' . $this->InstanceID;
        while ($this->GetBuffer('PushQueue') !== '') {
            if (!IPS_SemaphoreEnter($lock, 0)) return;
            try {
                if (!$this->UsesTcpPush() || !$this->isActive() || $this->restartPending()) return;
                $batch = $this->GetBuffer('PushQueue');
                foreach (explode("\n", rtrim($batch, "\n")) as $line) {
                    if ($line === '') continue;
                    $this->applyPush(json_decode($line, true));
                    // Acknowledge only after successful processing. Keep concurrent arrivals.
                    $this->pushBufferLock(function () use ($line) {
                        $queue = $this->GetBuffer('PushQueue');
                        if (str_starts_with($queue, $line . "\n")) {
                            $this->SetBuffer('PushQueue', substr($queue, strlen($line) + 1));
                        }
                    });
                }
            } finally {
                IPS_SemaphoreLeave($lock);
            }
        }
    }

    private function consumePush(): bool
    {
        $id = (int)$this->GetBuffer('Receiver');
        if (!$id) return false;
        try {
            if (!$this->validSocket() || !IPS_InstanceExists($id)) {
                $this->debugState('TCP', 'socket', $this->debugChannel() . ' – Client Socket oder Empfangsinstanz nicht verfügbar');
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
            $this->debugState('TCP', 'data', $this->debugChannel() . ' – TCP-Status nicht lesbar (' . get_class($e) . ')');
            return false;
        }
        if (!empty($row['failed'])) $this->startFallback('TCP-Anmeldung oder Ereignisabonnement fehlgeschlagen.');
        return !empty($row['subscribed']);
    }

    private function applyPush(array $states): void
    {
        $observed = json_decode($this->GetBuffer('PushTypes'), true) ?: [];
        $this->SetBuffer('PushRevision', (string)((int)$this->GetBuffer('PushRevision') + 1));
        $names = self::PUSH_DETECTIONS;
        $names['visitor'] = 'Klingeln';
        if (!empty($states['_firstReport'])) {
            foreach (self::PUSH_IMAGES as $ident => $_) $this->SetBuffer('Detection_TCP_' . $ident, '');
        }
        $snapshots = 0;
        foreach ($names as $type => $name) {
            if (!isset($states[$type])) continue;
            if ($type === 'visitor' && $states[$type]) {
                $switch = @$this->GetIDForIdent('Push_Besucher');
                if (!$this->visitorEnabled() || ($switch && !GetValue($switch))) continue;
            }
            $state = (int)(bool)$states[$type];
            if ($state) $observed[$type] = $name;
            $this->updateDetectionState($type, $state, 'TCP', $snapshots);
        }
        if ($snapshots) $this->startPushSnapshot($snapshots);
        $this->SetBuffer('PushTypes', json_encode($observed));
        foreach (['people','vehicle','dog_cat'] as $type) {
            if (!empty($states[$type])) $this->MotionLightingCameraDetection($names[$type]);
        }
    }

    private function releasePushDetections(): void
    {
        foreach (self::PUSH_DETECTIONS as $ident) {
            if ($this->GetBuffer('PushDue_' . $ident) === '') continue;
            $this->SetBuffer('PushDue_' . $ident, '');
            $seconds = max($this->ReadPropertyInteger('MotionHold'), 2 * $this->ReadPropertyInteger('PollingInterval') + 1);
            $this->SetTimerInterval($ident . '_Reset', $seconds * 1000);
        }
    }

    private function readEventCommand(string $cmd, string $topic): array
    {
        $channel = $this->channel();
        $result = $this->apiCall([['cmd'=>$cmd,'action'=>0,'param'=>['channel'=>$channel]]], $topic, true);
        $data = $result[0]['value'] ?? null;
        return is_array($data) && in_array($data['channel'] ?? $channel, [$channel, (string)$channel], true)
            ? $data : [];
    }

    private static function eventAlarm(mixed $node): ?int
    {
        $state = $node['alarm_state'] ?? null;
        return ($node['support'] ?? 1) == 1 && in_array($state, [0,1,'0','1',false,true], true) ? (int)$state : null;
    }

    private function verifyPushDetections(): void
    {
        $due = [];
        foreach (self::PUSH_DETECTIONS as $type => $ident) {
            $at = (int)$this->GetBuffer('PushDue_' . $ident);
            if ($at && $at <= time()) $due[$type] = $ident;
        }
        if (!$due) return;

        // Reserve the next check before I/O so concurrent events or failures cannot cause a request loop.
        $lock = 'REOCAM_PushApply_' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($lock, 0)) return;
        try {
            $revision = $this->GetBuffer('PushRevision');
            foreach ($due as $type => $ident) {
                $at = (int)$this->GetBuffer('PushDue_' . $ident);
                if (!$at || $at > time()) unset($due[$type]);
                else $this->SetBuffer('PushDue_' . $ident, (string)(time() + self::PUSH_CHECK_SECONDS));
            }
        } finally {
            IPS_SemaphoreLeave($lock);
        }
        if (!$due) return;

        // Never hold the push lock during network I/O.
        $read = fn(string $cmd) => $this->readEventCommand($cmd, 'TCP');
        $alarm = self::eventAlarm(...);
        $events = $read('GetEvents');
        $states = [];
        $ai = null;
        foreach ($due as $type => $ident) {
            if ($revision !== $this->GetBuffer('PushRevision')) return;
            if ($type === 'motion') {
                $states[$type] = $alarm($events['md'] ?? null) ?? $alarm(['alarm_state'=>$read('GetMdState')['state'] ?? null]);
            } elseif ($type === 'visitor') {
                $states[$type] = $alarm($events['visitor'] ?? null);
            } else {
                $states[$type] = $alarm($events['ai'][$type] ?? null);
                if ($states[$type] === null) {
                    $ai ??= $read('GetAiState');
                    $states[$type] = $alarm($ai[$type] ?? null);
                }
            }
        }
        $this->checkTimerGeneration();
        if (!IPS_SemaphoreEnter($lock, 0)) return;
        try {
            if ($revision !== $this->GetBuffer('PushRevision') || $this->GetBuffer('PushQueue') !== ''
                || !$this->UsesTcpPush() || $this->GetBuffer('PushFallback') || $this->restartPending()) return;
            foreach ($due as $type => $ident) {
                $state = $states[$type];
                $result = match ($state) { 0=>'beendet', 1=>'weiterhin aktiv', default=>'keine eindeutige Antwort' };
                $this->dbg('TCP', $this->debugChannel() . " – Sicherheitsprüfung $ident – $result");
                if ($state === 0 || !@$this->GetIDForIdent($ident)) {
                    $this->SetBuffer('PushDue_' . $ident, '');
                    $this->updateDetectionState($type, 0, 'TCP');
                }
            }
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }

    private function observedEvents(): string
    {
        $types = json_decode($this->GetBuffer('PushTypes'), true);
        return $types ? ' Per TCP empfangen – ' . implode(', ', $types) : '';
    }

    private function receiveOrPoll(): void
    {
        if ($this->UsesTcpPush()) {
            $this->ProcessPush();
            if ($this->consumePush()) {
                if ($this->GetBuffer('PushFallback') === '1') {
                    $this->SetBuffer('PushFallback', '');
                    $this->SetBuffer('NextPoll', '0');
                    $this->dbg('TCP', $this->debugChannel() . ' – Ereignisabonnement aktiv. Polling beendet.');
                }
                $this->showEventStatus('TCP-Push bestätigt.' . $this->observedEvents());
                $this->verifyPushDetections();
                return;
            }
            if ($this->GetBuffer('PushFallback') !== '1') return;
            if (time() < (int)$this->GetBuffer('NextPoll')) return;
            $this->SetBuffer('NextPoll', (string)(time() + max(2, $this->ReadPropertyInteger('PollingInterval'))));
        }
        $this->pollAiState();
    }
}
