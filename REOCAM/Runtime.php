<?php

trait ReolinkRuntime
{
    private function registerRuntime(): void
    {
        $this->RegisterPropertyString('DiscoveryKey', '');
        $this->RegisterPropertyString('DiscoveryInfo', '');
        $this->RegisterPropertyString('EventMode', 'default');
        $this->RegisterAttributeBoolean('NewSetup', false);
        $this->RegisterAttributeString('ApiTransport', '');
        $this->RegisterAttributeString('DiscoveryChannelCache', '{}');
        $this->RegisterPropertyBoolean('ExperimentalNvr', false);
        $this->RegisterPropertyBoolean('EnableNvrWrites', false);
        $this->RegisterPropertyInteger('Channel', 0);
        $this->RegisterPropertyBoolean('VerifyTLS', false);
        $this->RegisterPropertyString('WebhookSecret', '');
        $this->RegisterPropertyBoolean('LegacySnapshot', false);
        $this->RegisterPropertyInteger('ApiInterval', 5); // Retain the property from development builds.
        $this->RegisterPropertyInteger('BatchSize', 3);
        $this->RegisterPropertyInteger('MotionHold', 5);
        $this->RegisterPropertyInteger('SnapshotCooldown', 0);
        $this->RegisterAttributeString('PtzKey', '');
        $this->RegisterAttributeString('ConnectionHash', '');
        $this->RegisterAttributeInteger('LastProbe', 0);
        $this->RegisterAttributeInteger('BatchRetry', 0);
        foreach (['Person','Tier','Fahrzeug','Bewegung','Besucher','Test'] as $type) {
            $this->RegisterAttributeInteger('LastSnapshot' . $type, 0);
        }
    }

    private function runtimeForm(): array
    {
        $number = static fn($name, $caption, $min, $max) => [
            'type' => 'NumberSpinner', 'name' => $name, 'caption' => $caption,
            'minimum' => $min, 'maximum' => $max
        ];
        return ['type'=>'PopupButton','caption'=>'Erweiterte Einstellungen','popup'=>['caption'=>'Erweiterte Einstellungen','items'=>[
            ...($this->ReadPropertyBoolean('ExperimentalNvr') ? [] : [
                ['type'=>'PasswordTextBox', 'name'=>'WebhookSecret', 'caption'=>'Webhook-Schlüssel (optional)']
            ]),
            ['type' => 'CheckBox', 'name' => 'VerifyTLS', 'caption' => 'Bei HTTPS Zertifikat und Hostnamen prüfen'],
            ['type' => 'CheckBox', 'name' => 'LegacySnapshot', 'caption' => 'Snapshots mit Benutzer und Passwort in der URL statt Token (ältere Firmware)'],
            $number('BatchSize', 'Lesebefehle pro Anfrage (1 = einzeln)', 1, 5),
            $number('MotionHold', 'Nachlaufzeit in Sekunden', 1, 3600),
            $number('SnapshotCooldown', 'Bildsperre je Ereignistyp in Sekunden', 0, 86400)
        ]]];
    }

    private function nvrFields(): array
    {
        if (!$this->ReadPropertyBoolean('ExperimentalNvr')) return [];
        $channels = $this->isActive() ? $this->readNvrChannels() : [];
        return [
            ['type' => 'Label', 'name' => 'NvrModels',
                'caption' => 'Experimentell · z. B. RLN8-410, RLN16-410, RP-PN8, NVS8 und NVS16. Praxistest ausstehend.'],
            ['type' => 'Button', 'name' => 'NvrScan',
                'caption' => 'Kameras am NVR suchen', 'onClick' => 'IPS_RequestAction($id, "ScanNvr", $CameraIP);'],
            ['type' => 'Label', 'name' => 'NvrResult',
                'caption' => $channels ? 'Eine Instanz je Kamera. Kanal wählen und übernehmen.'
                    : 'Zuerst Zugangsdaten übernehmen. Dann suchen oder Kanal manuell wählen.'],
            ['type' => 'Select', 'name' => 'Channel',
                'caption' => 'Kamera am NVR', 'options' => $this->channelOptions($channels)],
        ];
    }

    private function readNvrChannels(): array
    {
        $result = $this->apiCall([['cmd' => 'GetChannelstatus', 'action' => 0, 'param' => (object)[]]], 'NVR');
        $channels = $result[0]['value']['status'] ?? [];
        if (!is_array($channels)) return [];
        $available = [];
        $models = [];
        foreach ($channels as $entry) {
            if (!is_array($entry) || !in_array($entry['online'] ?? null, [1, '1', true], true)) continue;
            $number = filter_var($entry['channel'] ?? null, FILTER_VALIDATE_INT);
            if ($number === false || $number < 0 || $number > 63 || is_bool($entry['channel'])) continue;
            $name = is_string($entry['name'] ?? null) ? trim(strip_tags($entry['name'])) : '';
            $available[$number] = $name ?: 'Reolink Kanal ' . ($number + 1);
            $model = $entry['typeInfo'] ?? '';
            if (!is_string($model) || trim($model) === '') $model = $entry['model'] ?? '';
            if (is_string($model) && trim($model) !== '') $models[$number] = trim(strip_tags($model));
        }
        $this->debugState('DISCOVERY', 'channels', sprintf('NVR – %d Kanäle gemeldet, %d online', count($channels), count($available)));
        $this->WriteAttributeString('DiscoveryChannelCache', json_encode([
            'time' => time(), 'ip' => trim($this->ReadPropertyString('CameraIP')), 'channels' => $available, 'models' => $models
        ], JSON_INVALID_UTF8_SUBSTITUTE));
        if ($this->ReadPropertyBoolean('ExperimentalNvr')) $this->detectDoorbell($models[$this->channel()] ?? '');
        return $channels;
    }

    // Expose only model names. Discovery must not trigger logins or return device identifiers.
    public function DiscoveryModels(): array
    {
        if ($this->ReadPropertyBoolean('ExperimentalNvr')) {
            $models = $this->cachedDiscoveryChannels()['models'] ?? [];
            $details = json_decode($this->GetBuffer('ChannelDetails'),true);
            if ($this->selected('ChannelInfo') && !empty($details['model']) && $details['ip'] === $this->ReadPropertyString('CameraIP')
                && $details['channel'] === $this->channel()) $models[$this->channel()] = $details['model'];
            return $models;
        }
        $cached = json_decode($this->ReadAttributeString('DevInfoCache'), true);
        if (($cached['ip'] ?? null) !== $this->ReadPropertyString('CameraIP')) return [];
        $model = $cached['devInfo']['model'] ?? '';
        return is_string($model) && trim($model) !== '' ? [0 => trim(strip_tags($model))] : [];
    }

    public function DiscoveryChannels(): array
    {
        return $this->cachedDiscoveryChannels()['channels'] ?? [];
    }

    private function cachedDiscoveryChannels(): array
    {
        if (!$this->ReadPropertyBoolean('ExperimentalNvr') || !$this->isActive()) return [];
        $cached = json_decode($this->ReadAttributeString('DiscoveryChannelCache'), true);
        if (($cached['ip'] ?? '') !== trim($this->ReadPropertyString('CameraIP'))
            || time() - ($cached['time'] ?? 0) > 900) return [];
        return $cached;
    }

    private function channelOptions(array $channels): array
    {
        $options = [];
        foreach ($channels as $item) {
            if (!is_array($item) || is_bool($item['channel'] ?? null)) continue;
            $id = filter_var($item['channel'] ?? null, FILTER_VALIDATE_INT);
            if ($id === false || $id < 0 || $id > 63) continue;
            $name = is_string($item['name'] ?? null) ? trim(strip_tags($item['name'])) : '';
            if (is_string($item['typeInfo'] ?? null) && $item['typeInfo'] !== '') {
                $name .= ' · ' . trim(strip_tags($item['typeInfo']));
            }
            $state = match ($item['online'] ?? null) {
                1, '1', true => 'online', 0, '0', false => 'offline', default => 'Status unbekannt'
            };
            $options[$id] = ['caption' => sprintf('%02d · %s (%s, API %d)', $id + 1, $name ?: 'Ohne Namen', $state, $id), 'value' => $id];
        }
        ksort($options);
        foreach (range(0, 63) as $id) {
            $options[$id] ??= ['caption' => sprintf('%02d · manuell (API %d)', $id + 1, $id), 'value' => $id];
        }
        return array_values($options);
    }

    private function scanNvr(): void
    {
        if (!$this->ReadPropertyBoolean('ExperimentalNvr') || !$this->isActive()) {
            $this->UpdateFormField('NvrResult', 'caption', 'Zuerst die über Discovery angelegte NVR-Instanz aktivieren und speichern.');
            return;
        }
        $channels = $this->readNvrChannels();
        $options = $this->channelOptions($channels);
        $this->UpdateFormField('Channel', 'options', json_encode($options, JSON_INVALID_UTF8_SUBSTITUTE));
        $this->UpdateFormField('NvrResult', 'caption', $channels
            ? 'Gemeldete Kanäle stehen zuerst. Kanal auswählen und Änderungen übernehmen.'
            : 'Keine Kanäle gemeldet. Zugang, Rechte und Firmware prüfen oder Kanal manuell wählen.');
    }

    private function channel(): int
    {
        if (!$this->ReadPropertyBoolean('ExperimentalNvr')) return 0;
        $channel = $this->ReadPropertyInteger('Channel');
        if ($channel < 0 || $channel > 63) throw new InvalidArgumentException('Ungültiger Kamerakanal');
        return $channel;
    }

    private function configureRuntime(): void
    {
        // Re-evaluate all old fallback decisions once, even on development
        // installations that already have a recent connection hash.
        if ($this->ReadAttributeString('ManagedOptions') === '{}') {
            $this->WriteAttributeString('ApiVersionCache', '{}');
            $this->WriteAttributeInteger('LastFeatureCheck', 0);
        }
        if ($this->ReadAttributeString('PtzKey') === '') {
            $this->WriteAttributeString('PtzKey', bin2hex(random_bytes(32)));
        }
        $hash = hash_hmac('sha256', serialize([
            $this->ReadPropertyString('CameraIP'), $this->ReadPropertyString('Username'),
            $this->ReadPropertyString('Password'), $this->ReadPropertyBoolean('ExperimentalNvr'), $this->channel(),
            $this->UsesHttps(), $this->ReadPropertyBoolean('VerifyTLS')
        ]), $this->ReadAttributeString('PtzKey'));
        $this->RegisterVariableBoolean('ApiOnline', 'Kamera-API erreichbar', '~Alert.Reversed', 14);
        $this->RegisterVariableInteger('ApiLastSuccess', 'Letzter API-Erfolg', '~UnixTimestamp', 15);
        $this->RegisterVariableInteger('ApiLatency', 'API-Antwortzeit (ms)', '', 16);
        $this->RegisterVariableInteger('ApiErrors', 'Fehlerhafte API-Anfragen', '', 17);
        if ($this->ReadAttributeString('ConnectionHash') !== $hash) {
            $this->ResetApiCache();
            $this->WriteAttributeString('DiscoveryChannelCache', '{}');
            foreach (['Person','Tier','Fahrzeug','Bewegung','Besucher','Test'] as $type) {
                $this->WriteAttributeInteger('LastSnapshot' . $type, 0);
            }
            foreach (['ApiToken','PtzStyle','PtzPresetsCache','DevInfoCache'] as $name) {
                $this->WriteAttributeString($name, '');
            }
            foreach (['ApiTokenExpiresAt','LastTokenErrorTs','DevInfoLastRefresh','LastProbe','BatchRetry'] as $name) {
                $this->WriteAttributeInteger($name, 0);
            }
            $this->SetTimerInterval('TokenRenewalTimer', 0);
            $this->SetValue('ApiOnline', false);
            foreach (['ApiLastSuccess','ApiErrors','ApiLatency'] as $name) $this->SetValue($name, 0);
            $this->WriteAttributeString('ConnectionHash', $hash);
        }
    }

    private function authorizedHook(bool $ptz): bool
    {
        if ($ptz) {
            $key = $this->ReadAttributeString('PtzKey');
            return $this->selected('EnableApiPTZ') && $key !== ''
                && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
                && hash_equals($key, $_SERVER['HTTP_X_REOLINK_PTZ'] ?? '');
        }
        $expected = $this->ReadPropertyString('WebhookSecret');
        $provided = $_SERVER['HTTP_X_REOLINK_KEY'] ?? $_GET['key'] ?? '';
        return $expected === '' || (is_string($provided) && hash_equals($expected, $provided));
    }

    private function recordApi(float $start, bool $success, bool $reachable): void
    {
        $this->SetValueIfChanged('ApiLatency', (int)round((microtime(true) - $start) * 1000));
        if ($success) {
            $this->SetValueIfChanged('ApiLastSuccess', time());
        } else {
            $id = @$this->GetIDForIdent('ApiErrors');
            if ($id) $this->SetValue('ApiErrors', (int)GetValue($id) + 1);
        }
        if ($reachable) {
            $this->SetValueIfChanged('ApiOnline', true);
            $this->SetValueIfChanged('KameraOnline', true);
        } elseif (!$success) {
            $this->SetValueIfChanged('ApiOnline', false);
        }
    }

    private function UpdateOnlineStatus(): void
    {
        $now = time();
        if ($now - $this->ReadAttributeInteger('LastProbe') < 30) return;
        $this->WriteAttributeInteger('LastProbe', $now);
        $ip = trim($this->ReadPropertyString('CameraIP'));
        $last = @$this->GetIDForIdent('ApiLastSuccess');
        $online = @$this->GetIDForIdent('ApiOnline');
        $recent = $last && $online && GetValue($online) && ($now - (int)GetValue($last) < 30);
        if (!$recent && $ip !== '') {
            $recent = $this->apiGetDevInfoCached(true) !== [];
            if ($recent && !$this->ReadPropertyBoolean('ExperimentalNvr')) $this->WriteAttributeInteger('DevInfoLastRefresh', $now);
        }
        $this->SetValueIfChanged('ApiOnline', $recent);
        $this->SetValueIfChanged('KameraOnline', $recent || ($ip !== '' && function_exists('Sys_Ping') && @Sys_Ping($ip, 1000)));
    }

    private function pollGroup(array $group): void
    {
        if (count($group) === 1 || time() < $this->ReadAttributeInteger('BatchRetry')) {
            foreach ($group as $task) $this->runApiPollingTask($task);
            return;
        }
        $requests = [];
        foreach ($group as $task) {
            $domain = self::API_POLL_MAP[$task]['domain'];
            $cmd = $this->apiCmd($domain, 'get');
            if (!$cmd) continue;
            $def = self::API_DEFS[$domain];
            $requests[$cmd] = ['cmd' => $cmd, 'action' => $def['actionGet'], 'param' => $def['paramGet']];
        }
        if (!$requests) return;
        $answers = $this->apiCall(array_values($requests), 'BATCH', true);
        $valid = [];
        foreach ($answers ?? [] as $answer) {
            $cmd = $answer['cmd'] ?? '';
            if (is_string($cmd) && isset($requests[$cmd]) && ($answer['code'] ?? -1) === 0 && ($answer['value']['rspCode'] ?? 200) === 200) {
                $valid[$cmd] = $answer;
            }
        }
        if (count($valid) !== count($requests)) $this->WriteAttributeInteger('BatchRetry', time() + 600);
        if (!$answers) return; // Bei Ausfall keine zusätzlichen Anfragen in diesem Zyklus.
        foreach ($group as $task) {
            $domain = self::API_POLL_MAP[$task]['domain'];
            $cmd = $this->apiCmd($domain, 'get');
            if (!$cmd) continue;
            $node = isset($valid[$cmd]) ? $this->apiExtractNode([$valid[$cmd]], $domain) : null;
            if ($node === null) $this->runApiPollingTask($task);
            else $this->apiUpdateMappedFeature($domain, $task, $node);
        }
    }
}
