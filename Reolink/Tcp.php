<?php

// The camera receives the native Client Socket data directly.
// Protocol reference: reolink_aio/baichuan (including floodlight 291 and siren 547).
trait ReolinkTcp
{
    private const CAMERA = '{37A9DF25-CC0D-6EAB-1E0A-18EEB0D09E99}';
    private const MAGIC = "\xf0\xde\xbc\x0a";

    public function GetCompatibleParents(): string
    {
        $host = trim($this->ReadPropertyString('CameraIP'));
        $config = ['Port'=>9000];
        if ($host !== '') $config['Host'] = $host;
        return json_encode(['type'=>'connect','modules'=>[[
            'moduleID'=>self::PUSH_SOCKET, 'configuration'=>$config, 'initial'=>['Open'=>true]
        ]]]);
    }

    private function resetSession(int $wait = 0): void
    {
        // Losing an established session is not itself a failed reconnect.
        if ($wait > 0 && $this->GetBuffer('Phase') === 'listen') {
            $wait = 0;
            $this->showEventStatus('TCP-Push wird neu verbunden.');
        }
        $this->SetBuffer('SessionFailed', $wait > 0 ? '1' : '');
        if ($wait > 0) $this->debugState('TCP', 'retry', "Neuer Verbindungsversuch frühestens in $wait Sekunden");
        foreach (['Phase','Pending','Key','Channels','Received','Sent'] as $name) $this->SetBuffer($name, '');
        $this->SetBuffer('Retry', (string)(time() + $wait));
    }

    private function validSocket(): bool
    {
        $id = IPS_GetInstance($this->InstanceID)['ConnectionID'];
        if (!$id || !IPS_InstanceExists($id)) return false;
        $io = IPS_GetInstance($id);
        return $io['ModuleInfo']['ModuleID'] === self::PUSH_SOCKET && $io['InstanceStatus'] === 102
            && IPS_GetProperty($id, 'Host') === trim($this->ReadPropertyString('CameraIP'))
            && IPS_GetProperty($id, 'Port') === 9000;
    }

    // Only one camera logs in per socket. Other channels read its event buffer.
    private function socketOwner(): int
    {
        $socket = IPS_GetInstance($this->InstanceID)['ConnectionID'];
        if (!$socket || !$this->validSocket()) return 0;
        $owner = 0;
        foreach (IPS_GetInstanceListByModuleID(self::CAMERA) as $id) {
            if (IPS_GetInstance($id)['ConnectionID'] !== $socket || !IPS_GetProperty($id, 'InstanceStatus')
                || !($id === $this->InstanceID ? $this->UsesTcpPush() : REOCAM_UsesTcpPush($id))) continue;
            if (trim(IPS_GetProperty($id,'CameraIP')) !== trim($this->ReadPropertyString('CameraIP'))) continue;
            if (IPS_GetProperty($id,'Username') !== $this->ReadPropertyString('Username')) return 0;
            if (!$owner || $id < $owner) $owner = $id;
        }
        return $owner;
    }

    // Only the owner may reinitialize a dedicated Client Socket. Never apply pending user edits.
    private function refreshPushSocket(int $socket): bool
    {
        if (IPS_HasChanges($socket) || !$this->validSocket() || $this->socketOwner() !== $this->InstanceID) return false;
        foreach (IPS_GetInstanceList() as $id) {
            if ($id === $socket || !IPS_InstanceExists($id)) continue;
            $info = IPS_GetInstance($id);
            if ($info['ConnectionID'] === $socket && $info['ModuleInfo']['ModuleID'] !== self::CAMERA) {
                $this->dbg('TCP', "Client Socket #$socket wird von einem anderen Modul verwendet. Kein Neustart.");
                return false;
            }
        }
        if (IPS_HasChanges($socket) || IPS_GetInstance($this->InstanceID)['ConnectionID'] !== $socket) return false;
        $ok = IPS_ApplyChanges($socket);
        $this->dbg('TCP', "Client Socket #$socket" . ($ok ? ' neu initialisiert' : ' konnte nicht neu initialisiert werden'));
        return (bool)$ok;
    }

    private function displayRetry(bool $retry): void
    {
        $flag = $retry ? '1' : '0';
        if ($this->GetBuffer('PortRetryVisible') === $flag) return;
        $this->SetBuffer('PortRetryVisible', $flag);
        $this->UpdateFormField('RetryPort', 'visible', $retry);
        $this->UpdateFormField('EventStatus', 'visible', !$retry);
    }

    private function startChallenge(): void
    {
        $this->dbg('TCP', 'Anmeldung gestartet');
        $this->SetBuffer('Phase', 'challenge');
        $this->sendFrame(1, '', true);
    }

    public function Maintain(): void
    {
        if (!$this->isActive() || $this->restartPending()) return;
        if (!$this->UsesTcpPush()) {
            if ($this->newSetup() && $this->ReadPropertyString('EventMode') === 'default') {
                $this->checkConnection($this->ReadPropertyString('CameraIP'), true);
            }
            return;
        }
        $this->locked(function () {
            if (!$this->isActive() || $this->restartPending() || !$this->UsesTcpPush()) return;
            try {
                $ready = $this->attachSocket() && $this->validSocket();
            } catch (Throwable $e) {
                $this->debugState('TCP', 'attach-error', 'Client Socket nicht verfügbar – ' . get_class($e));
                $ready = false;
            }
            if (!$ready) {
                $this->SetBuffer('StartupSocket', '');
                $this->debugState('TCP', 'socket', 'Client Socket nicht verbunden oder Adresse bzw. Port unpassend');
                $this->SetBuffer('Receiver', '');
                if ($this->GetBuffer('Phase') !== '') $this->resetSession();
                $retry = $this->portOpen() === false;
                $this->displayRetry($retry);
                $this->socketAttemptFailed('Client Socket nicht verbunden.');
                return;
            }
            $this->displayRetry(false);
            $socket = IPS_GetInstance($this->InstanceID)['ConnectionID'];
            $owner = $this->socketOwner();
            $reused = (int)$this->GetBuffer('StartupSocket') === $socket;
            if ($this->GetBuffer('StartupSocket') !== '') $this->SetBuffer('StartupSocket', '');
            $this->debugState('TCP', 'socket', "Client Socket #$socket verbunden – Empfang über Instanz #$owner");
            if (!$owner) $this->socketAttemptFailed('Client Socket und Benutzerkonto prüfen.');
            else $this->SetBuffer('SocketMiss', '');
            $this->SetBuffer('Receiver', (string)$owner);
            if ($owner !== $this->InstanceID || !function_exists('openssl_decrypt')
                || !function_exists('simplexml_load_string')) {
                if ($this->GetBuffer('Phase') !== '') $this->resetSession();
                return;
            }
            $now = time();
            $phase = $this->GetBuffer('Phase');
            $age = $now - (int)$this->GetBuffer('Sent');
            if ($phase === '') {
                if ($now < (int)$this->GetBuffer('Retry')) return;
                if ($reused) {
                    try {
                        $this->refreshPushSocket($socket);
                    } catch (Throwable $e) {
                        $this->dbg('TCP', "Client Socket #$socket vor Anmeldung nicht neu initialisiert – " . get_class($e));
                    }
                    // A socket can still be connecting after ApplyChanges. Do not start the
                    // challenge timeout until the right parent and receiver are ready.
                    if (!$this->validSocket() || IPS_GetInstance($this->InstanceID)['ConnectionID'] !== $socket
                        || $this->socketOwner() !== $this->InstanceID) {
                        $this->SetBuffer('Receiver', '');
                        return;
                    }
                }
                $this->startChallenge();
            } elseif ($phase !== 'listen') {
                // A stale socket after a reload can swallow the initial challenge.
                $firstChallenge = $phase === 'challenge' && !$this->GetBuffer('HandshakeTimeouts');
                if ($age > 12 || ($firstChallenge && $age >= 5)) {
                    $step = ['challenge'=>'Anmeldeanfrage','login'=>'Anmeldung','subscribe'=>'Ereignisabonnement'][$phase] ?? 'Verbindung';
                    $this->dbg('TCP', "Zeitüberschreitung – $step nach $age Sekunden");
                    $attempt = (int)$this->GetBuffer('HandshakeTimeouts') + 1;
                    $this->SetBuffer('HandshakeTimeouts', (string)$attempt);
                    if ($attempt === 1) {
                        $this->resetSession();
                        $this->showEventStatus('TCP-Push wird neu verbunden.');
                        try {
                            if ($this->refreshPushSocket($socket) && $this->validSocket()
                                && IPS_GetInstance($this->InstanceID)['ConnectionID'] === $socket
                                && $this->socketOwner() === $this->InstanceID) {
                                $this->startChallenge();
                            }
                        } catch (Throwable $e) {
                            $this->dbg('TCP', "Client Socket #$socket konnte nicht neu initialisiert werden – " . get_class($e));
                        }
                    } else {
                        $this->resetSession(min(120, 30 * ($attempt - 1)));
                    }
                }
            } elseif ($now - (int)$this->GetBuffer('Received') > 25) {
                $this->dbg('TCP', 'Verbindung unterbrochen – seit über 25 Sekunden keine Antwort');
                $this->resetSession();
                $this->showEventStatus('TCP-Push wird neu verbunden.');
            } elseif ($age >= 10) {
                $this->sendFrame(93);
            }
        });
    }

    // Only buffer operations are allowed here. No socket, API or instance calls.
    private function pushBufferLock(callable $action): mixed
    {
        $lock = 'REOCAM_PushBuffer_' . $this->InstanceID;
        while (!IPS_SemaphoreEnter($lock, 1000)) {
            if (IPS_GetKernelRunlevel() !== KR_READY) return null;
        }
        try {
            return $action();
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }

    private function locked(?callable $action = null): void
    {
        $lock = 'REOCAM_TCP_' . $this->InstanceID;
        $notify = [];
        do {
            // A busy decoder will drain our bytes before it goes idle.
            if (!IPS_SemaphoreEnter($lock, 0)) break;
            try {
                $this->drainInput($notify);
                if ($action !== null) $action();
            } catch (Throwable $e) {
                $this->resetSession(120);
                $this->dbg('TCP', 'Sitzung unterbrochen – ' . get_class($e));
            } finally {
                IPS_SemaphoreLeave($lock);
            }
            $action = null;
            // Recheck after unlock to cover arrivals during maintenance or handoff.
        } while ($this->GetBuffer('TcpInbox') !== '');

        foreach (array_keys($notify) as $id) {
            try {
                if ($id === $this->InstanceID) $this->ProcessPush();
                elseif (IPS_InstanceExists($id)) REOCAM_ProcessPush($id);
            } catch (Throwable $e) {
                $this->dbg('TCP', "Instanz #$id – erneute Zustellung beim nächsten Timerlauf");
            }
        }
    }

    private function drainInput(array &$notify): void
    {
        $hex = $this->pushBufferLock(function () {
            $data = $this->GetBuffer('TcpInbox');
            $this->SetBuffer('TcpInbox', '');
            return $data;
        });
        if (is_string($hex) && $hex !== '') $this->decodeInput($hex, $notify);
    }

    private function sendFrame(int $cmd, string $body = '', bool $challenge = false): void
    {
        if ($this->restartPending()) return;
        $seq = ((int)$this->GetBuffer('Seq') + 1) & 0xffffff;
        $this->SetBuffer('Seq', (string)$seq);
        $id = ($seq << 8) | ($cmd === 31 ? 251 : 250);
        $frame = self::MAGIC . pack('V3', $cmd, strlen($body), $id)
            . ($challenge ? "\x12\xdc\x14\x65" : "\0\0\x14\x64\0\0\0\0") . $body;
        $this->SetBuffer('Sent', (string)time());
        $this->SendDataToParent(json_encode(['DataID'=>'{79827379-F36E-4ADA-8A95-5F8D1DC92FA9}', 'Buffer'=>bin2hex($frame)]));
    }

    private function loginEncoding(string $body, int $offset): string
    {
        $bytes = "\x1f\x2d\x3c\x4b\x5a\x69\x78\xff";
        $mask = '';
        for ($i = 0; $i < 8; ++$i) $mask .= chr(ord($bytes[($i + $offset) % 8]) ^ $offset);
        return $body ^ str_repeat($mask, intdiv(strlen($body), 8) + 1);
    }

    public function ReceiveData(string $JSONString): string
    {
        if ($this->restartPending()) return '';
        $hex = json_decode($JSONString, true)['Buffer'] ?? '';
        if (!is_string($hex) || $hex === '' || $this->GetBuffer('Phase') === '') return '';
        $this->pushBufferLock(function () use ($hex) {
            $this->SetBuffer('TcpInbox', $this->GetBuffer('TcpInbox') . $hex);
        });
        $this->locked();
        return '';
    }

    private function decodeInput(string $hex, array &$notify): void
    {
        if ($this->GetBuffer('Phase') === '' || !$this->validSocket()) return;
        $input = $this->GetBuffer('Pending') . $hex;
        if (!preg_match('/^[a-f0-9]*$/iD', $input) || strlen($input) % 2) {
            $this->dbg('TCP', 'Ungültige Hex-Daten');
            $this->resetSession(60);
            return;
        }
        $data = hex2bin($input);
        while (strlen($data) >= 20) {
            $h = unpack('a4magic/Vcmd/Vsize/Vid/vcode/nclass', $data);
            $len = match ($h['class']) { 0x1465,0x1466=>20, 0x1464,0=>24, default=>0 };
            if (!$len || $h['magic'] !== self::MAGIC || $h['size'] > 524288) {
                $this->dbg('TCP', 'Ungültiger Paketkopf oder Paket zu gross');
                $this->resetSession(60);
                return;
            }
            if (strlen($data) < $len + $h['size']) break;
            $offset = $len === 24 ? unpack('V', $data, 20)[1] : 0;
            if ($offset > $h['size']) { $this->dbg('TCP', 'Ungültige Paketlänge'); $this->resetSession(60); return; }
            $body = substr($data, $len + $offset, $h['size'] - $offset);
            // Log once per complete frame, including unknown commands and rejected requests.
            $this->debugTcpFrame($h, $body, $offset && in_array($h['cmd'], [78,79,291,547,580], true) ? substr($data, $len, $offset) : '');
            $data = substr($data, $len + $h['size']);
            if ($len === 24 && !in_array($h['code'], [200,201,300], true)) {
                if (in_array($h['cmd'], [1,31,93], true)) {
                    $step = [1=>'Anmeldung',31=>'Ereignisabonnement',93=>'Verbindungsprüfung'][$h['cmd']];
                    $this->dbg('TCP', $step . ' abgelehnt – Reolink-Code ' . $h['code']);
                    $this->resetSession($h['code'] === 401 ? 3600 : 300);
                    return;
                }
                continue;
            }
            $this->handleFrame($h, $body, $notify);
            if ($this->GetBuffer('Phase') === '') return;
        }
        $this->SetBuffer('Pending', bin2hex($data));
    }

    private function debugTcpFrame(array $header, string $body, string $extension): void
    {
        $id = $header['cmd'];
        $label = match ($id) {
            1 => 'Anmeldung', 31 => 'Ereignisabonnement', 33 => 'Ereignis',
            78 => 'Bildeinstellungen', 79 => 'Serielle Schnittstelle',
            93 => 'Verbindungsprüfung', 291 => 'LED-Scheinwerfer',
            547 => 'Sirenenstatus', 580 => 'Konfigurationsänderung',
            default => 'Unbekannter Befehl'
        };
        $message = "Empfangen · ID $id · $label";
        if (in_array($id, [78,79,291,547,580], true)) {
            // Diagnostics must not change the session, schedule reads or expose arbitrary XML.
            try {
                $offset = $header['id'] & 255;
                if ($id === 580) $message .= $this->configChangeDetails($body, $extension, $offset);
                elseif (in_array($header['code'], [200,201,300], true)) {
                    $message .= $this->tcpStatusDetails($id, $body, $extension, $offset);
                } else $message .= ' · Reolink-Code ' . $header['code'];
            } catch (Throwable) {
                $message .= ' · Details nicht lesbar';
            }
        }
        $this->dbg('TCP', $message);
    }

    private function configMessageXml(string $data, int $offset): ?SimpleXMLElement
    {
        if ($data === '') return null;
        $key = $this->GetBuffer('Key');
        if (strlen($key) === 16) {
            $plain = openssl_decrypt($data, 'aes-128-cfb', $key, OPENSSL_RAW_DATA, '0123456789abcdef');
            $xml = $this->parseXml($plain ?: '');
            if ($xml !== null) return $xml;
        }
        return $this->parseXml($this->loginEncoding($data, $offset)) ?? $this->parseXml(trim($data));
    }

    // ID 547 is diagnostic only. Match local names across XML namespaces and firmware casing.
    private function sirenDetails(SimpleXMLElement $xml, string $extension, int $offset): string
    {
        $name = "translate(local-name(),'ABCDEFGHIJKLMNOPQRSTUVWXYZ','abcdefghijklmnopqrstuvwxyz')";
        $status = "./*[$name='status' or $name='state'] | ./@*[$name='status' or $name='state']";
        $channel = "./*[$name='channel' or $name='channelid'] | ./@*[$name='channel' or $name='channelid']";
        $siren = "$name='siren' or $name='sirenstatus' or $name='sirenstatuslist' or $name='sirenstate'";
        $nodes = $xml->xpath("//*[($status) and (ancestor-or-self::*[$siren] or ($channel) or $name='body')]") ?: [];
        if (!$nodes) {
            $empty = $xml->xpath("//*[$name='sirenstatuslist' and not(*) and not(normalize-space(.))]") ?: [];
            if ($empty) return ' · Leere Sirenenliste · kein Status gemeldet';
            // Expose only bounded element names, never XML content or attribute values.
            $tags = [];
            foreach ($xml->xpath('(//*)[position() <= 16]') ?: [] as $element) {
                $tag = $element->getName();
                if (preg_match('/^[a-z][a-z0-9_-]{0,31}$/iD', $tag)
                    && !preg_match('/pass|secret|token|user|key|auth|credential/i', $tag)) $tags[$tag] = true;
            }
            return ' · Kein Statusfeld erkannt · XML-Elemente: ' . (implode(', ', array_keys($tags)) ?: 'unbekannt');
        }
        $fallback = count($nodes) === 1 && $extension !== ''
            ? ($this->configMessageXml($extension, $offset)?->xpath("//*[$name='channel' or $name='channelid']") ?: []) : [];
        $details = [];
        foreach (array_slice($nodes, 0, 64) as $node) {
            $channels = $node->xpath($channel) ?: $fallback;
            $number = count($channels) === 1 ? trim((string)$channels[0]) : '';
            $label = preg_match('/^[0-9]{1,2}$/D', $number) && (int)$number <= 63
                ? sprintf('API-Kanal %d (Kanal %02d)', $number, (int)$number + 1)
                : 'Kanal nicht eindeutig gemeldet';
            $states = $node->xpath($status) ?: [];
            $raw = count($states) === 1 ? trim((string)$states[0]) : '';
            $value = 'Status nicht eindeutig';
            if (preg_match('/^-?[0-9]{1,5}$/D', $raw)) {
                $value = "Status $raw";
                if ($node->xpath("ancestor-or-self::*[$siren]")) {
                    $value = match ($raw) { '0'=>'AUS (0)', '1'=>'EIN (1)', default=>$value };
                }
            }
            $details[] = "$label · $value";
        }
        return ' · ' . implode(' | ', $details);
    }

    private function tcpStatusDetails(int $id, string $body, string $extension, int $offset): string
    {
        $xml = $this->configMessageXml($body, $offset);
        if ($xml === null) return ' · Details nicht lesbar';
        if ($id === 547) return $this->sirenDetails($xml, $extension, $offset);
        // The floodlight list container varies by model. Keep each status with its own channel.
        $path = match ($id) {
            78 => '//VideoInput', 79 => '//Serial', 291 => '//*[status]'
        };
        $nodes = $xml->xpath($path) ?: [];
        if (!$nodes) return ' · Keine passenden Daten';
        $fallback = $extension !== '' && count($nodes) === 1
            ? ($this->configMessageXml($extension, $offset)?->xpath('//channelId | //channel') ?: []) : [];
        $details = [];
        foreach (array_slice($nodes, 0, 64) as $node) {
            $channels = $node->xpath('./channelId | ./channel') ?: $fallback;
            $channel = count($channels) === 1 ? trim((string)$channels[0]) : '';
            $label = preg_match('/^[0-9]{1,2}$/D', $channel) && (int)$channel <= 63
                ? sprintf('API-Kanal %d (Kanal %02d)', $channel, (int)$channel + 1)
                : 'Kanal nicht eindeutig gemeldet';
            $values = [];
            if ($id === 291) {
                $status = count($node->status) === 1 ? trim((string)$node->status) : '';
                $values[] = match ($status) {
                    '0'=>'AUS (0)', '1'=>'EIN (1)',
                    default=>preg_match('/^-?[0-9]{1,5}$/D', $status) ? "Status $status" : 'Status nicht eindeutig'
                };
            } else {
                $fields = $id === 78
                    ? ['bright'=>'Helligkeit','contrast'=>'Kontrast','saturation'=>'Sättigung','hue'=>'Farbton']
                    : ['baudRate'=>'Baudrate','stopBit'=>'Stoppbits','controlAddress'=>'Steueradresse'];
                foreach ($fields as $field=>$name) {
                    $raw = trim((string)$node->{$field});
                    if (preg_match('/^-?[0-9]{1,7}$/D', $raw)) $values[] = "$name $raw";
                }
                if ($id === 79) {
                    $protocol = strtoupper(trim((string)$node->controlProtocol));
                    if (in_array($protocol, ['PELCO_D','PELCO_P','NONE'], true)) $values[] = "Protokoll $protocol";
                }
            }
            $details[] = $label . ' · ' . ($values ? implode(', ', $values) : 'Keine lesbaren Werte');
        }
        return ' · ' . implode(' | ', $details);
    }

    private function configChangeDetails(string $body, string $extension, int $offset): string
    {
        $xml = $this->configMessageXml($body, $offset);
        if ($xml === null) return ' · Details nicht lesbar';
        $commands = $xml->xpath('//cmdId') ?: [];
        $channels = $xml->xpath('//channelId') ?: [];
        if (!$channels && $extension !== '') {
            $channels = $this->configMessageXml($extension, $offset)?->xpath('//channelId') ?: [];
        }
        $areas = [
            54=>'Aufzeichnung', 56=>'Encoder', 70=>'FTP', 81=>'Aufzeichnung',
            208=>'Status-LED / IR', 212=>'PIR', 217=>'E-Mail', 232=>'Sirene',
            264=>'Audio', 342=>'KI-Alarm', 527=>'Linienüberquerung', 529=>'Eindringen',
            531=>'Verweilen', 549=>'Zurückgelassener Gegenstand', 551=>'Entfernter Gegenstand',
            574=>'Privatsphäre'
        ];
        $details = [];
        $count = count($commands);
        foreach (array_slice($commands, 0, 32) ?: [null] as $command) {
            $raw = trim((string)$command);
            $cmd = preg_match('/^[0-9]{1,10}$/D', $raw) && (int)$raw <= 4294967295 ? (int)$raw : null;
            $label = $cmd === null ? 'Befehl nicht gemeldet' : "Befehl $cmd · " . ($areas[$cmd] ?? 'unbekannt');
            $local = $command?->xpath('../channelId') ?: [];
            $values = $local ?: ($count <= 1 || count($channels) === 1 ? $channels : []);
            $channel = count($values) === 1 ? trim((string)$values[0]) : '';
            $label .= preg_match('/^[0-9]{1,2}$/D', $channel) && (int)$channel <= 63
                ? sprintf(' · API-Kanal %d (Kanal %02d)', $channel, (int)$channel + 1)
                : ' · Kanal nicht eindeutig gemeldet';
            $details[] = $label;
        }
        if ($count > 32) $details[] = 'Weitere Änderungen: ' . ($count - 32);
        return ' · ' . implode(' | ', $details);
    }

    private function handleFrame(array $h, string $body, array &$notify): void
    {
        $phase = $this->GetBuffer('Phase');
        $cmd = $h['cmd'];
        if ($cmd === 1 && $phase === 'challenge') {
            $xml = $this->parseXml($this->loginEncoding($body, $h['id'] & 255));
            $nonce = (string)($xml->Encryption->nonce ?? '');
            if ($this->socketOwner() !== $this->InstanceID || $nonce === '' || strlen($nonce) > 256) {
                $this->dbg('TCP', 'Anmeldung abgebrochen – Verbindung gewechselt oder ungültige Geräteantwort');
                $this->resetSession(300);
                return;
            }
            $password = $this->ReadPropertyString('Password');
            $digest = static fn(string $v): string => substr(strtoupper(md5($v . $nonce)), 0, 31);
            $user = $digest($this->ReadPropertyString('Username'));
            $pass = $digest($password);
            $this->SetBuffer('Key', substr(strtoupper(md5($nonce . '-' . $password)), 0, 16));
            $this->SetBuffer('Phase', 'login');
            $login = '<?xml version="1.0" encoding="UTF-8"?><body><LoginUser version="1.1"><userName>' .
                $user . '</userName><password>' . $pass . '</password><userVer>1</userVer></LoginUser>' .
                '<LoginNet version="1.1"><type>LAN</type><udpPort>0</udpPort></LoginNet></body>';
            $this->sendFrame(1, $this->loginEncoding($login, 250));
        } elseif ($cmd === 1 && $phase === 'login' && $h['code'] === 200) {
            $this->dbg('TCP', 'Anmeldung erfolgreich – Ereignisabonnement angefordert');
            $this->SetBuffer('Phase', 'subscribe');
            $this->sendFrame(31);
        } elseif ($cmd === 31 && $phase === 'subscribe') {
            $this->dbg('TCP', 'Ereignisabonnement bestätigt');
            $this->SetBuffer('HandshakeTimeouts', '');
            $this->SetBuffer('SessionFailed', '');
            $this->SetBuffer('Phase', 'listen');
            $this->SetBuffer('Received', (string)time());
        } elseif ($cmd === 93 && $phase === 'listen') {
            $this->SetBuffer('Received', (string)time());
        } elseif ($cmd === 33 && in_array($phase, ['subscribe','listen'], true)) {
            $plain = openssl_decrypt($body, 'aes-128-cfb', $this->GetBuffer('Key'), OPENSSL_RAW_DATA, '0123456789abcdef');
            $xml = $this->parseXml($plain ?: '') ?? $this->parseXml($this->loginEncoding($body, $h['id'] & 255));
            if ($xml !== null) $this->events($xml, $notify);
            else $this->debugState('TCP', 'xml', 'Ereignispaket nicht lesbar');
        }
    }

    private function parseXml(string $data): ?SimpleXMLElement
    {
        if (!str_starts_with($data, '<') || stripos($data, '<!DOCTYPE') !== false) return null;
        return @simplexml_load_string($data, SimpleXMLElement::class, LIBXML_NONET) ?: null;
    }

    private function events(SimpleXMLElement $xml, array &$notify): void
    {
        $channels = json_decode($this->GetBuffer('Channels'), true) ?: [];
        foreach ($xml->xpath('//AlarmEvent') ?: [] as $event) {
            $id = filter_var((string)$event->channelId, FILTER_VALIDATE_INT);
            if ($id === false || $id < 0 || $id > 63 || (!isset($event->AItype) && !isset($event->status))) continue;
            $types = array_map('trim', explode(',', strtolower((string)$event->AItype)));
            $status = array_map('trim', explode(',', strtolower((string)$event->status)));
            if (in_array('md', $status, true) || in_array('other', $types, true)) $types[] = 'motion';
            if (in_array('visitor', $status, true)) $types[] = 'visitor';
            if (!isset($channels[$id])) $this->dbg('TCP', sprintf('Erste Ereignismeldung für API-Kanal %d', $id));
            $row = $channels[$id] ?? [];
            $row['seen'] = time();
            $this->SetBuffer('HandshakeTimeouts', '');
            $this->SetBuffer('SessionFailed', '');
            $row['state'] = [];
            foreach (self::PUSH_DETECTIONS as $type => $_) {
                $active = in_array($type, $types, true);
                // A partial report must not clear alarms from the missing field.
                $hasField = in_array($type, ['motion','visitor'], true) ? isset($event->status) : isset($event->AItype);
                if (!$active && !$hasField) continue;
                if ($active) $row['positive'][$type] = microtime(true);
                $row['state'][$type] = (int)$active;
            }
            $firstReport = !isset($channels[$id]);
            $channels[$id] = $row;
            // Keep the session boundary ordered with queued events, also for shared NVR channels.
            if ($firstReport) $row['state']['_firstReport'] = true;
            $socket = IPS_GetInstance($this->InstanceID)['ConnectionID'];
            foreach (IPS_GetInstanceListByModuleID(self::CAMERA) as $target) {
                try {
                    if ($target === $this->InstanceID) {
                        $accepted = $this->QueuePush($target, $id, json_encode($row));
                    } elseif (IPS_GetInstance($target)['ConnectionID'] === $socket) {
                        $accepted = REOCAM_QueuePush($target, $this->InstanceID, $id, json_encode($row));
                    } else continue;
                    if ($accepted) $notify[$target] = true;
                } catch (Throwable $e) {
                    $this->dbg('TCP', "Ereignis für Instanz #$target konnte nicht vorgemerkt werden");
                }
            }
            $this->SetBuffer('Phase', 'listen');
            $this->SetBuffer('Received', (string)time());
        }
        $this->SetBuffer('Channels', json_encode($channels));
    }

    public function ChannelState(int $channel): string
    {
        if (!$this->UsesTcpPush() || !$this->isActive() || !$this->validSocket()) return '{}';
        if ($this->GetBuffer('SessionFailed') === '1') return '{"failed":true}';
        if ($this->GetBuffer('Phase') !== 'listen' || time() - (int)$this->GetBuffer('Received') > 25) return '{}';
        // The subscription belongs to the socket. A quiet NVR channel can have no alarm data at all.
        $row = json_decode($this->GetBuffer('Channels'), true)[$channel] ?? [];
        // Expire old alarm data independently of the subscription.
        if (time() - ($row['seen'] ?? 0) > 120) $row = [];
        return json_encode(['subscribed'=>true] + $row);
    }
}
