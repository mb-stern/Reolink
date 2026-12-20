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
        $this->RegisterPropertyInteger('BatchSize', 5);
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
        if (!$this->ReadPropertyBoolean('ExperimentalNvr')) {
            $warning = $this->GetBuffer('DirectWarning');
            return [['type'=>'Label','name'=>'DirectWarning','caption'=>$warning,'visible'=>$warning !== '']];
        }
        $channels = $this->isActive() ? $this->readNvrChannels() : [];
        return [
            ['type' => 'Label', 'name' => 'NvrModels',
                'caption' => 'Experimentell · z. B. RLN8-410, RLN16-410, RP-PN8, NVS8 und NVS16. Praxistest ausstehend.'],
            ['type' => 'Button', 'name' => 'NvrScan',
                'caption' => 'Kameras am NVR suchen', 'onClick' => 'IPS_RequestAction($id, "ScanNvr", $CameraIP);'],
            ['type' => 'Label', 'name' => 'NvrResult',
                'caption' => $channels ? $this->channelNotice($channels)
                    : 'Zuerst Zugangsdaten übernehmen. Dann suchen oder Kanal manuell wählen.'],
            ['type' => 'Select', 'name' => 'Channel',
                'caption' => 'Kamera am NVR', 'options' => $this->channelOptions($channels)],
        ];
    }

    private function channelStatus(array $channels): string
    {
        $matches = [];
        foreach ($channels as $entry) {
            if (is_array($entry) && in_array($entry['channel'] ?? null, [$this->channel(), (string)$this->channel()], true)) {
                $matches[] = $entry['online'] ?? null;
            }
        }
        return match (count($matches) === 1 ? $matches[0] : null) {
            1, '1', true => 'online', 0, '0', false => 'offline', default => 'Status unbekannt'
        };
    }

    private function channelNotice(array $channels): string
    {
        $status = $this->channelStatus($channels);
        return $this->debugChannel() . ' – ' . $status . ($status === 'online' ? '.' : '. Kanaländerungen gesperrt.');
    }

    public function DiscoveryChannelOffline(): bool
    {
        $cache = $this->cachedDiscoveryChannels();
        return ($cache['offlineChannel'] ?? null) === $this->channel();
    }

    private function readNvrChannels(): array
    {
        $result = $this->apiCall([['cmd' => 'GetChannelstatus', 'action' => 0, 'param' => (object)[]]], 'NVR');
        $channels = $result[0]['value']['status'] ?? null;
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
            'time' => time(), 'ip' => trim($this->ReadPropertyString('CameraIP')), 'channels' => $available, 'models' => $models,
            'offlineChannel' => $this->channelStatus($channels) === 'offline' ? $this->channel() : null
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
            ? $this->channelNotice($channels)
            : 'Keine Kanäle gemeldet. Zugang, Rechte und Firmware prüfen oder Kanal manuell wählen.');
    }

    private function channel(): int
    {
        if (!$this->ReadPropertyBoolean('ExperimentalNvr')) return 0;
        $channel = $this->ReadPropertyInteger('Channel');
        if ($channel < 0 || $channel > 63) throw new InvalidArgumentException('Ungültiger Kamerakanal');
        return $channel;
    }

    private function configureDiagnosticVariables(bool $diagnostics): void
    {
        if ($diagnostics) {
            $this->RegisterVariableBoolean('ApiOnline', 'Kamera-API erreichbar', '~Alert.Reversed', 400);
            $this->RegisterVariableInteger('ApiLastSuccess', 'Letzter API-Erfolg', '~UnixTimestamp', 401);
            $this->RegisterVariableInteger('ApiLatency', 'API-Antwortzeit (ms)', '', 402);
            $this->RegisterVariableInteger('ApiErrors', 'Fehlerhafte API-Anfragen', '', 408);
            $this->RegisterVariableInteger('ApiSuccess60m', 'Erfolgreiche API-Anfragen (60 Min.)', '', 403);
            $this->RegisterVariableInteger('ApiErrors60m', 'Fehlerhafte API-Anfragen (60 Min.)', '', 404);
            $this->RegisterVariableInteger('ApiRejected60m', 'Davon abgelehnt (60 Min.)', '', 405);
            $this->RegisterVariableFloat('ApiRate60m', 'API-Erfolgsquote (60 Min.) in %', '', 406);
            $this->RegisterVariableString('ApiLastError', 'Letzter API-Fehler', '', 407);
            $this->SetValueIfChanged('ApiOnline', $this->ReadAttributeInteger('ApiConnectionFailures') < 3);
        } elseif (@$this->GetIDForIdent('ApiOnline')) {
            // Existing diagnostic sets are enabled by Migrate until explicitly switched off.
            foreach (['ApiOnline','ApiLastSuccess','ApiLatency','ApiErrors','ApiSuccess60m','ApiErrors60m',
                      'ApiRejected60m','ApiRate60m','ApiLastError'] as $ident) {
                $this->UnregisterVariableIfExists($ident);
            }
            $this->WriteAttributeString('ApiMinuteCounts', '{}');
        }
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
        $diagnostics = $this->ReadPropertyBoolean('ApiDiagnostics');
        $this->configureDiagnosticVariables($diagnostics);
        if ($this->ReadAttributeString('ConnectionHash') !== $hash) {
            $this->WriteAttributeString('ApiMinuteCounts', '{}');
            $this->WriteAttributeInteger('ApiConnectionFailures', 0);
            $this->SetBuffer('LastApiSuccess', '');
            if ($diagnostics) $this->SetValue('ApiLastError', '');
            // A changed password or transport does not change the device's capabilities.
            $this->WriteAttributeString('ReadSupport',json_encode($this->readSupport()));
            $this->clearApiChecks();
            $this->WriteAttributeString('DiscoveryChannelCache', '{}');
            foreach (['EventsRetry','DirectSession','DirectWarning'] as $key) $this->SetBuffer($key, '');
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
            if ($diagnostics) {
                $this->SetValueIfChanged('ApiOnline', true);
                foreach (['ApiLastSuccess','ApiErrors','ApiLatency'] as $name) $this->SetValue($name, 0);
            }
            $this->WriteAttributeString('ConnectionHash', $hash);
        }
        if ($diagnostics) $this->updateApiDiagnostics();
    }

    private function authorizedHook(bool $ptz, mixed $bodyKey = null): bool
    {
        if ($ptz) {
            $key = $this->ReadAttributeString('PtzKey');
            $provided = $bodyKey ?? $_SERVER['HTTP_X_REOLINK_PTZ'] ?? '';
            return $this->selected('EnableApiPTZ') && $key !== ''
                && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
                && is_string($provided) && hash_equals($key, $provided);
        }
        $expected = $this->ReadPropertyString('WebhookSecret');
        $provided = $_SERVER['HTTP_X_REOLINK_KEY'] ?? $_GET['key'] ?? '';
        return $expected === '' || (is_string($provided) && hash_equals($expected, $provided));
    }

    // Count each HTTP request once, including batches and individual retries.
    private function recordApi(float $start, ?bool $success, bool $reachable, string $error = '', bool $rejected = false): void
    {
        if ($this->restartPending()) return;
        $ms = (int)round((microtime(true) - $start) * 1000);
        if ($this->pollSample !== null) {
            $this->pollSample['requests']++;
            $this->pollSample['peak'] = max($this->pollSample['peak'], $ms);
            if (!$reachable) $this->pollSample['failed'] = true;
        }
        // A purely unsupported group proves reachability but contributes no statistical sample.
        $this->updateApiDiagnostics($success, $reachable, $error, $rejected, $ms);
    }

    private function updateApiDiagnostics(?bool $success = null, bool $reachable = false, string $error = '', bool $rejected = false, int $ms = 0): void
    {
        $lock = 'REOCAM_' . $this->InstanceID . '_Diagnostics';
        if (!IPS_SemaphoreEnter($lock, 1000)) return;
        try {
            $now = time();
            // Operational health must never depend on optional Symcon variables.
            if ($success !== null || $reachable) {
                $previous = $this->ReadAttributeInteger('ApiConnectionFailures');
                $failures = $reachable ? 0 : min(3, $previous + 1);
                if ($previous >= 3 && $reachable) $this->beginFeatureSweep();
                if ($previous !== $failures) $this->WriteAttributeInteger('ApiConnectionFailures', $failures);
                if ($success) $this->SetBuffer('LastApiSuccess', (string)$now);
                if ($reachable) $this->SetValueIfChanged('KameraOnline', true);
                if ($success === null && $reachable) $this->SetValueIfChanged('ApiOnline', true);
            }
            if (!@$this->GetIDForIdent('ApiOnline')) return;
            $minute = intdiv($now, 60);
            $stored = $this->ReadAttributeString('ApiMinuteCounts');
            $minutes = json_decode($stored, true) ?: [];
            foreach ($minutes as $key => $counts) {
                if ($key <= $minute - 60 || $key > $minute) unset($minutes[$key]);
            }
            if ($success !== null) {
                $this->SetValueIfChanged('ApiOnline', $failures < 3);
                $minutes[$minute] ??= [0, 0, 0];
                $minutes[$minute][$success ? 0 : 1]++;
                $this->SetValueIfChanged('ApiLatency', $ms);
                if ($success) {
                    $this->SetValueIfChanged('ApiLastSuccess', $now);
                } else {
                    if ($rejected) $minutes[$minute][2]++;
                    $id = @$this->GetIDForIdent('ApiErrors');
                    if ($id) $this->SetValue('ApiErrors', (int)GetValue($id) + 1);
                    $this->SetValueIfChanged('ApiLastError', date('d.m.Y H:i:s', $now) . ' · ' . $error);
                }
            }
            $encoded = json_encode((object)$minutes);
            if ($stored !== $encoded) $this->WriteAttributeString('ApiMinuteCounts', $encoded);
            $ok = array_sum(array_column($minutes, 0));
            $failed = array_sum(array_column($minutes, 1));
            $this->SetValueIfChanged('ApiSuccess60m', $ok);
            $this->SetValueIfChanged('ApiErrors60m', $failed);
            $this->SetValueIfChanged('ApiRejected60m', array_sum(array_column($minutes, 2)));
            $this->SetValueIfChanged('ApiRate60m', ($ok + $failed) > 0 ? round(100 * $ok / ($ok + $failed), 2) : 0.0);
            $this->SetBuffer('ApiStatsMinute', (string)$minute);
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }

    private function UpdateOnlineStatus(): void
    {
        $now = time();
        if ($now - $this->ReadAttributeInteger('LastProbe') < 30) return;
        $this->WriteAttributeInteger('LastProbe', $now);
        $ip = trim($this->ReadPropertyString('CameraIP'));
        $recent = $this->ReadAttributeInteger('ApiConnectionFailures') < 3 && $now - (int)$this->GetBuffer('LastApiSuccess') < 30;
        if (!$recent && $ip !== '') {
            $recent = $this->apiGetDevInfoCached(true) !== [];
            if ($recent && !$this->ReadPropertyBoolean('ExperimentalNvr')) $this->WriteAttributeInteger('DevInfoLastRefresh', $now);
        }
        // Only a completed request can change API reachability. A cache miss is not a failed connection.
        $this->SetValueIfChanged('KameraOnline', $recent || ($ip !== '' && function_exists('Sys_Ping') && @Sys_Ping($ip, 1000)));
    }

    private function pollGroup(array $group): array
    {
        $first = self::API_POLL_MAP[$group[0]] ?? [];
        if (isset($first['method'])) {
            $ok = $this->{$first['method']}(...($first['args'] ?? []));
            return [$group[0] => $ok !== false];
        }

        $requests = $tasks = $result = [];
        foreach ($group as $task) {
            if ($this->pauseBackgroundReads()) break;
            if (isset(self::EXTRA[$task])) {
                $request = $this->extraRequest($task);
            } else {
                $domain = self::API_POLL_MAP[$task]['domain'];
                $cmd = $this->apiCmd($domain, 'get');
                if (!$cmd) {
                    if ($this->pauseBackgroundReads()) break;
                    $result[$task] = false;
                    continue;
                }
                // A successful version probe has already read the current value.
                if (isset($this->pollSample['probed'][$domain])) {
                    $result[$task] = $this->apiUpdateMappedFeature($domain, $task, $this->pollSample['probed'][$domain]);
                    continue;
                }
                $def = self::API_DEFS[$domain];
                $request = ['cmd'=>$cmd,'action'=>$def['actionGet'],'param'=>$def['paramGet']];
                if ($task === 'WhiteLed' && $this->selected('LedProgram')) $request['action'] = 1;
            }
            if ($this->readBlocked($request)) {
                if (!in_array($task,['IR','WhiteLed'],true)) continue;
                $request['action'] = 1 - $request['action'];
                if ($this->readBlocked($request)) continue;
            }
            $requests[] = $request;
            $tasks[$request['cmd']] = $task;
        }
        if (!$requests || $this->pauseBackgroundReads()) return $result;
        $answers = $this->apiCall($requests, 'BATCH', true);
        $batch = count($requests) > 1;
        $byCommand = $batch ? array_column($answers ?? [], null, 'cmd') : [];
        if ($batch && array_diff_key($tasks, $byCommand)) {
            $this->WriteAttributeInteger('BatchRetry', time() + 600);
        }
        $seen = json_decode($this->ReadAttributeString('ExtraSeen'),true) ?: [];
        foreach ($tasks as $cmd => $task) {
            $answer = $batch ? ($byCommand[$cmd] ?? null) : ($answers[0] ?? null);
            if (!$answer && $batch) continue; // Missing replies stay due for a single read.
            $valid = ($answer['code'] ?? -1) === 0 && ($answer['value']['rspCode'] ?? 200) === 200;
            if (isset(self::EXTRA[$task])) {
                $result[$task] = $seen[$task] = $valid && $this->readExtra($task, [$answer]) !== null;
                continue;
            }
            $domain = self::API_POLL_MAP[$task]['domain'];
            if ($task === 'WhiteLed' && $this->selected('LedProgram')) {
                $seen['LedProgram'] = $valid && $this->readExtra('LedProgram', [$answer]) !== null;
            }
            $node = $valid ? $this->apiExtractNode([$answer], $domain) : null;
            if (!$node && ($task === 'IR' || ($task === 'WhiteLed' && $this->selected('LedProgram')))) {
                if ($this->pauseBackgroundReads()) continue;
                $fallback = $this->apiCall([['cmd'=>$cmd,'action'=>$task === 'IR' ? 1 : 0,
                    'param'=>['channel'=>$this->channel()]]], 'LED', true);
                $node = $this->apiExtractNode($fallback ?? [], $domain);
                if ($node && $task === 'WhiteLed' && $this->selected('LedProgram')) {
                    $seen['LedProgram'] = $this->readExtra('LedProgram', $fallback) !== null;
                }
            }
            $result[$task] = $node !== null && $this->apiUpdateMappedFeature($domain, $task, $node);
        }
        $this->storeFeatureResult('ExtraSeen', json_encode($seen));
        return $result;
    }
}
