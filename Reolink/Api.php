<?php

trait ReolinkApi
{
    // ---------------------------
    // API / HTTP / Token
    // ---------------------------

    private function cameraWebhooks(): ?array
    {
        $response = $this->apiCall([['cmd'=>'GetWebHook', 'action'=>0, 'param'=>['channel'=>0]]], 'HOOK-GET', true);
        $value = $response[0]['value'] ?? [];
        $slots = $value['WebHook'] ?? null;
        if (($value['channel'] ?? 0) !== 0 || !is_array($slots) || !array_is_list($slots)) return null;
        $indexed = [];
        foreach ($slots as $slot) {
            $id = $slot['index'] ?? null;
            if (!is_int($id) || $id < 0 || isset($indexed[$id]) || ($slot['channel'] ?? 0) !== 0
                || !in_array($slot['indexEnable'] ?? null, [-1,0,1], true)
                || !is_string($slot['hookUrl'] ?? null)) return null;
            $indexed[$id] = $slot;
        }
        return $indexed;
    }

    private function addCameraWebhook(): string
    {
        if (!$this->isActive() || $this->ReadPropertyBoolean('ExperimentalNvr')) return 'Nur für aktive Direktkameras verfügbar.';
        $path = $this->ReadAttributeString('CurrentHook');
        $url = $this->BuildWebhookFullUrl($path);
        if ($path !== '/hook/reolink_' . $this->InstanceID || str_starts_with($url, 'http://127.')) {
            return 'Lokale Symcon-Adresse nicht ermittelbar. Webhook manuell eintragen.';
        }
        $secret = $this->ReadPropertyString('WebhookSecret');
        if ($secret !== '') $url .= '?key=' . rawurlencode($secret);
        if (strlen($url) > 750) return 'Webhook-Adresse zu lang.';
        $lock = 'REOCAM_HOOK_' . hash('sha256', trim($this->ReadPropertyString('CameraIP')));
        if (!IPS_SemaphoreEnter($lock, 0)) return 'Einrichtung läuft bereits.';
        try {
            return $this->installMissingWebhook($url);
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }

    private function installMissingWebhook(string $url): string
    {
        $slots = $this->cameraWebhooks();
        if ($slots === null) return 'Webhook-Liste nicht lesbar. Firmware und Berechtigungen prüfen.';
        $free = null;
        foreach ($slots as $id => $slot) {
            $target = trim($slot['hookUrl']);
            if ($target !== '' && rtrim((string)parse_url($target, PHP_URL_PATH), '/') === parse_url($url, PHP_URL_PATH)) {
                return $target === $url && $slot['indexEnable'] === 1
                    ? 'Webhook bereits aktiv.' : 'Pfad bereits vorhanden. Adresse, Schlüssel und Aktivierung manuell prüfen.';
            }
            if ($target === '' && $slot['indexEnable'] === -1 && ($slot['hookBody'] ?? '') === '') $free ??= $id;
        }
        if ($free === null) return 'Kein eindeutig freier Platz. Keine Änderung.';
        $slot = ['channel'=>0, 'index'=>$free, 'indexEnable'=>1, 'hookUrl'=>$url, 'bCustom'=>0, 'hookBody'=>''];
        $res = $this->apiCall([['cmd'=>'SetWebHook', 'action'=>0, 'param'=>['WebHook'=>$slot]]], 'HOOK-SET', true);
        if ($res === null) return 'Speichern nicht bestätigt. Webhook auf Kamera prüfen.';
        $saved = $this->cameraWebhooks()[$free] ?? [];
        return ($saved['hookUrl'] ?? null) === $url && ($saved['indexEnable'] ?? null) === 1
            ? 'Webhook gespeichert. Ereignisse und Testmeldung in der Kamera prüfen.'
            : 'Änderung nicht bestätigt. Webhook auf Kamera prüfen.';
    }

    public function ResetApiCache(): void
    {
        $cache = $this->readSupport();
        unset($cache['blocked']);
        $this->WriteAttributeString('ReadSupport',json_encode($cache));
        $this->clearApiChecks();
        $this->WriteAttributeInteger('DevInfoLastRefresh', 0);
        $this->dbg('API','Cache manuell gelöscht');
    }

    private function storeFeatureResult(string $key, string $value): void
    {
        if ($this->ReadAttributeString($key) !== $value) $this->WriteAttributeString($key, $value);
    }

    private function clearApiChecks(): void
    {
        $this->stopFeatureCheck();
        $this->WriteAttributeInteger('LastFeatureCheck', 0);
        $this->WriteAttributeString('ApiVersionCache', '{}');
        $this->WriteAttributeString('ApiCache', '{}');
        $this->storeFeatureResult('FeatureErrors','{}');
        foreach (['PushCfgRetry','PushCfgSource','LedReadOnly'] as $key) $this->storeFeatureResult($key,'');
        $this->storeFeatureResult('ExtraSeen','{}');
        $this->WriteAttributeString('AbilityCache', '');
        $this->SetBuffer('EventsRetry','0');
        $this->resetPollSchedule();
        $this->WriteAttributeInteger('BatchRetry', 0);
    }

    // Persist only the target, firmware versions and explicitly rejected read variants.
    private function readSupport(): array
    {
        $target = [trim($this->ReadPropertyString('CameraIP')), $this->ReadPropertyBoolean('ExperimentalNvr'), $this->channel()];
        $cache = json_decode($this->ReadAttributeString('ReadSupport'), true);
        return ($cache['target'] ?? null) === $target ? $cache : ['target'=>$target];
    }

    private function readKey(array $request): string
    {
        $cmd = $request['cmd'];
        return match ($cmd) {
            'GetAiAlarm' => $cmd . ':' . ($request['param']['ai_type'] ?? ''),
            'GetWhiteLed','GetIrLights','GetMdAlarm','GetAlarm' => $cmd . ':' . ($request['action'] ?? 0),
            default => $cmd
        };
    }

    private function readBlocked(array $request): bool
    {
        return isset($this->readSupport()['blocked'][$this->readKey($request)]);
    }

    private function commandBlocked(string $cmd): bool
    {
        $blocked = $this->readSupport()['blocked'] ?? [];
        if ($cmd === 'GetAiAlarm') return isset($blocked['GetAiAlarm:people'], $blocked['GetAiAlarm:vehicle'], $blocked['GetAiAlarm:dog_cat']);
        if (in_array($cmd,['GetWhiteLed','GetIrLights','GetMdAlarm','GetAlarm'],true)) {
            return isset($blocked[$cmd.':0'], $blocked[$cmd.':1']);
        }
        return isset($blocked[$cmd]);
    }

    private function definitionBlocked(array $def): bool
    {
        return !empty($def['versioned'])
            ? $this->commandBlocked($def['getV20']) && $this->commandBlocked($def['getLegacy'])
            : $this->commandBlocked($def['get']);
    }

    private function explicitUnsupported(array $item): bool
    {
        $detail = $item['error']['detail'] ?? '';
        return ($item['code'] ?? null) === 1 && is_string($detail)
            && preg_match('/^(?:(?:cmd|command|function|feature) )?(?:not support(?:ed)?|unsupported)[.!]?$/i', trim($detail)) === 1;
    }

    private function rememberUnsupported(array $request): void
    {
        $cache = $this->readSupport();
        $key = $this->readKey($request);
        if (isset($cache['blocked'][$key])) return;
        $cache['blocked'][$key] = true;
        $this->WriteAttributeString('ReadSupport',json_encode($cache));
    }

    private function observeFirmware(string $cmd, array $value): void
    {
        $version = $cmd === 'GetDevInfo' ? ($value['DevInfo']['firmVer'] ?? '') : ($value['firmVer'] ?? '');
        if (!is_string($version) || trim($version) === '') return;
        $cache = $this->readSupport();
        $previous = $cache['firmware'][$cmd] ?? null;
        $version = trim($version);
        if ($version === $previous) return;
        $cache['firmware'][$cmd] = $version;
        if ($previous !== null) {
            unset($cache['blocked']);
            $this->clearApiChecks();
            $this->dbg('API','Firmwarewechsel erkannt – API-Funktionen werden erneut geprüft');
        }
        $this->WriteAttributeString('ReadSupport',json_encode($cache));
    }

    private function stopFeatureCheck(): void
    {
        $this->SetTimerInterval('FeatureCheck', 0);
        $this->WriteAttributeInteger('FeatureCursor', 0);
    }

    private function scheduleFeatureCheck(): void
    {
        if (!$this->isActive() || $this->ReadAttributeInteger('FeatureCursor') !== 0
            || time() - $this->ReadAttributeInteger('LastFeatureCheck') < 300) return;
        foreach (['CameraIP', 'Username', 'Password'] as $key) {
            if ($this->ReadPropertyString($key) === '') return;
        }
        $this->WriteAttributeInteger('FeatureCursor', 1);
        $this->SetTimerInterval('FeatureCheck', 1000);
    }

    private function featureProgress(): string
    {
        if ($this->ReadAttributeInteger('FeatureCursor') > 0) return 'API-Funktionen werden im Hintergrund geprüft …';
        if (!$this->isActive()) return 'Prüfung pausiert. Instanz ist inaktiv.';
        if ($this->GetBuffer('InitialReads') || in_array(0, json_decode($this->GetBuffer('PollDue'), true) ?: [], true)) {
            return 'Aktivierte API-Funktionen werden geprüft …';
        }
        $last = $this->ReadAttributeInteger('LastFeatureCheck');
        if ($last === 0) return 'Prüfung startet nach der Verbindung mit der Kamera.';
        return 'Letzter Prüflauf um ' . date('H:i:s', $last) . '.';
    }

    private function featureCells(array $rows): array
    {
        // Explicit allowlist: never send the editable checkbox, row or list back to the form.
        $columns = array_flip(['status','version','readCmd','writeCmd','interval']);
        return array_map(static fn($row) => array_intersect_key($row, $columns), $rows);
    }

    private function refreshFeatureTable(): void
    {
        $progress = $this->featureProgress();
        if ($progress !== $this->GetBuffer('FeatureProgressText')) {
            $this->UpdateFormField('FeatureProgress', 'caption', $progress);
            $this->SetBuffer('FeatureProgressText', $progress);
        }
        $before = json_decode($this->GetBuffer('FeatureCells'), true);
        if (!$before) return;
        $cells = $this->featureCells($this->selectionRows());
        // A change from direct camera to NVR changes row indices. Wait for the rebuilt form.
        if (array_keys($cells) !== array_keys($before) || $cells === $before) return;
        $index = 0;
        foreach ($cells as $key => $row) {
            foreach ($row as $column => $value) {
                if ($value !== ($before[$key][$column] ?? null)) {
                    $this->UpdateFormField('ApiSelection', "values.$index.$column", $value);
                }
            }
            ++$index;
        }
        $this->SetBuffer('FeatureCells', json_encode($cells));
    }

    // One missing feature per tick. Share the regular API lock, but never wait for it.
    public function CheckNextFeature(): void
    {
        $this->runApiTimer(fn() => $this->checkFeatureTick());
    }

    private function checkFeatureTick(): void
    {
        if ($this->restartPending() || $this->pushHasPriority()) return;
        $lock = "REOCAM_{$this->InstanceID}_Exec";
        if (!IPS_SemaphoreEnter($lock, 0)) return;
        try {
            $cursor = $this->ReadAttributeInteger('FeatureCursor');
            if (!$this->isActive() || !$cursor) {
                $this->stopFeatureCheck();
                return;
            }
            $this->SetTimerInterval('FeatureCheck', 0);
            if (!$this->apiEnsureToken()) {
                $this->stopFeatureCheck();
                $this->UpdateFormField('FeatureProgress', 'caption', 'Prüfung pausiert. Anmeldung nicht möglich.');
                return;
            }
            if ($cursor === 1) $this->apiGetAbilityCached();
            $features = $this->featureDefinitions();
            $seen = json_decode($this->ReadAttributeString('ApiCache'), true) ?: [];
            $index = 0;
            foreach ($features as $domain => $def) {
                if (++$index < $cursor || $this->definitionBlocked($def)) continue;
                if (!empty($def['versioned'])) {
                    if (in_array($this->apiVersionGet($domain), ['v20', 'legacy'], true)) continue;
                    $this->apiProbe($domain, $def['getV20'], $def['getLegacy'], $def['actionGet']);
                } elseif (($seen[$def['get']] ?? 0) > time() - 86400) {
                    continue;
                } elseif ($domain === 'sensitivityAi') {
                    $this->GetAiSensitivity('people');
                } elseif ($domain === 'presets' || $domain === 'zoom') {
                    $capability = $domain === 'zoom' ? 'ptzCtrl' : 'ptzPreset';
                    $channel = $this->channel();
                    $version = $this->apiGetAbilityCached(true)['abilityChn'][$channel][$capability]['ver'] ?? null;
                    if (in_array($version, [0, '0'], true)) continue;
                    // Probe only the documented read, without moving the camera or trying write-style parameters.
                    $this->apiCall([['cmd'=>$def['get'], 'action'=>0, 'param'=>['channel'=>$channel]]], 'PROBE', true);
                } else {
                    $this->apiFeatureGet($domain, 'PROBE');
                }
                break;
            }
            if ($this->ReadAttributeInteger('FeatureCursor') !== $cursor) return;
            if ($index >= count($features)) {
                $this->stopFeatureCheck();
                $this->WriteAttributeInteger('LastFeatureCheck', time());
            } else {
                $this->WriteAttributeInteger('FeatureCursor', $index + 1);
                $this->SetTimerInterval('FeatureCheck', 1000);
            }
            $this->refreshFeatureTable();
        } catch (ReolinkTimerExpired $e) {
            throw $e;
        } catch (Throwable $e) {
            $this->stopFeatureCheck();
            $this->dbg('PROBE', 'Funktionsprüfung abgebrochen', get_class($e));
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }

    public function GetToken(): void
    {
        $this->runApiTimer(fn() => $this->renewApiToken());
    }

    private function renewApiToken(?string $httpsHost = null, bool $restartProbe = false): void
    {
        if (!$restartProbe && $this->restartPending()) return;
        if (!$this->isActive()) {
            $this->dbg('TOKEN', 'Abgebrochen: Instanz inaktiv');
            $this->SetTimerInterval("TokenRenewalTimer", 0);
            return;
        }
        $username = $this->ReadPropertyString("Username");
        $password = $this->ReadPropertyString("Password");
        $cameraIP = trim($this->ReadPropertyString('CameraIP'));
        if ($cameraIP === "" || $username === "" || $password === "") {
            $this->dbg('TOKEN', 'Abgebrochen: Unvollständige Einstellungen');
            return;
        }

        $previousToken = $this->ReadAttributeString('ApiToken');
        $semName = "REOCAM_{$this->InstanceID}_GetToken";
        $entered = function_exists('IPS_SemaphoreEnter') ? IPS_SemaphoreEnter($semName, 5000) : true;
        if (!$entered) {
            $this->dbg('TOKEN', 'Übersprungen: anderer Login aktiv');
            return;
        }

        try {
            $this->checkTimerGeneration();
            if (!$restartProbe && $this->restartPending()) return;
            $this->WriteAttributeBoolean("TokenRefreshing", true);
            $current = $this->ReadAttributeString('ApiToken');
            if ($httpsHost === null && $current !== '' && $current !== $previousToken && $this->ReadAttributeInteger('ApiTokenExpiresAt') > time()) return;
            if ($httpsHost !== null && $httpsHost !== $cameraIP) return;
            $url = ($httpsHost === null ? $this->apiBase() : 'https://' . $httpsHost) . "/api.cgi?cmd=Login";
            $payload = [[
                "cmd"   => "Login",
                "param" => ["User" => [
                    "Version"  => "0",
                    "userName" => $username,
                    "password" => $password
                ]]
            ]];

            $this->dbg('TOKEN', 'Anmeldung gestartet');
            $ch = curl_init($url);
            $start = microtime(true);
            curl_setopt_array($ch, [
                CURLOPT_SSL_VERIFYPEER => $this->ReadPropertyBoolean('VerifyTLS'),
                CURLOPT_SSL_VERIFYHOST => $this->ReadPropertyBoolean('VerifyTLS') ? 2 : 0,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => json_encode($payload),
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT        => 8
            ] + ($httpsHost !== null ? [CURLOPT_PROXY => ''] : []));
            $response = curl_exec($ch);
            $this->checkTimerGeneration();
            $http = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            if ($response === false || $http === 0) {
                $err = curl_errno($ch);
                curl_close($ch);
                $this->recordApi($start, false, false, "Login – cURL-Fehler $err");
                $this->dbg('TOKEN', 'cURL-Fehler', $err);
                if (!$this->restartPending()) $this->LogMessage("Reolink/TOKEN: cURL-Fehler beim Login: $err", KL_ERROR);
                if ($httpsHost === null) $this->WriteAttributeInteger('LastTokenErrorTs', time());
                return;
            }

            curl_close($ch);

            $responseData = json_decode($response, true);
            $token = $responseData[0]['value']['Token']['name'] ?? null;
            if ($http !== 200 || ($responseData[0]['code'] ?? null) !== 0 || !is_string($token) || $token === "") {
                $code = (int)($responseData[0]['error']['rspCode'] ?? 0);
                $denied = in_array($http, [401, 403], true) || ($responseData[0]['code'] ?? 0) !== 0;
                $this->recordApi($start, false, true, "Login – HTTP $http, rspCode=$code", $denied);
                $this->dbg('TOKEN', "Anmeldung fehlgeschlagen (HTTP $http, rspCode=$code)");
                if (!$this->restartPending()) $this->LogMessage("Reolink/TOKEN: Ungültige Login-Antwort (rspCode=$code)", KL_ERROR);
                if ($httpsHost === null) $this->WriteAttributeInteger('LastTokenErrorTs', time());
                return;
            }


            if ($httpsHost !== null) {
                if ($httpsHost !== trim($this->ReadPropertyString('CameraIP')) || !$this->isActive()) return;
                $this->WriteAttributeString('ApiTransport', json_encode(['host'=>$httpsHost, 'https'=>true]));
                $this->debugState('API', 'transport', $this->transportLabel());
            }
            $this->SetBuffer('DirectSession', '');
            $this->WriteAttributeString("ApiToken", $token);
            $this->recordApi($start, true, true);
            $lease = filter_var($responseData[0]['value']['Token']['leaseTime'] ?? null, FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1, 'max_range' => 2147483]]) ?: 3600;
            $this->WriteAttributeInteger("ApiTokenExpiresAt", time() + $lease);
            $this->WriteAttributeInteger('LastTokenErrorTs', 0); // Fehler-Flag zurücksetzen
            $this->SetTimerInterval("TokenRenewalTimer", max(1, intdiv($lease * 5, 6)) * 1000);
            $this->dbg('TOKEN', 'Anmeldung erfolgreich – Erneuerung geplant');
        } finally {
            if ($this->timerAvailable()) $this->WriteAttributeBoolean("TokenRefreshing", false);
            if (function_exists('IPS_SemaphoreLeave')) {
                IPS_SemaphoreLeave($semName);
            }
        }
    }


    private function buildApiPollingQueue(): array
    {
        $queue = [];
        foreach (self::API_POLL_MAP as $task => $cfg) {
            if (!$this->selected($cfg['property'])) continue;
            if (isset($cfg['domain']) || $task === 'Sensitivity') {
                $def = self::API_DEFS[$cfg['domain'] ?? 'sensitivityMd'];
                if ($this->definitionBlocked($def)) continue;
            } elseif ($task === 'PTZ') {
                if ($this->commandBlocked('GetZoomFocus') && $this->commandBlocked('GetPtzPreset')) continue;
            } elseif ($cfg['method'] === 'UpdateAiSensitivityStatus') {
                $type = $this->aiTypeByIdent($task);
                if ($this->readBlocked(['cmd'=>'GetAiAlarm','param'=>['ai_type'=>$type]])) continue;
            }
            $queue[] = $task;
        }
        foreach (self::EXTRA as $key => $_) {
            if (!$this->selected($key)) continue;
            if ($key === 'LedProgram' && in_array('WhiteLed', $queue, true)) continue;
            if ($key === 'PushConfig' && $this->usePushFallback() && in_array('Push',$queue,true)) continue;
            if ($this->readBlocked($this->extraRequest($key))) continue;
            $queue[] = $key;
        }
        return $queue;
    }

    private function pollInterval(string $task): int
    {
        return match ($task) {
            'IR','WhiteLed','PowerLed','LedProgram' => 5,
            'Siren','Record','AutoTracking','ManualRec' => 10,
            'Push','PushConfig','FTP','Email','PTZ' => 15,
            'Wifi','Battery' => 120,
            'Storage','ChannelInfo' => 600,
            default => 30
        };
    }

    private function beginFeatureSweep(): void
    {
        // Use normal batched reads and the existing load budget, once per connection.
        $this->SetBuffer('InitialReads', '1');
    }

    private function resetPollSchedule(): void
    {
        $this->beginFeatureSweep();
        $this->SetBuffer('PollDue', '{}');
        $this->SetBuffer('PollLoad', '{}');
    }

    private function pushHasPriority(): bool
    {
        $workers = json_decode($this->GetBuffer('SnapshotWorkers'), true) ?: [];
        return ($workers && max($workers) > time()) || $this->GetBuffer('TcpInbox') !== '' || $this->GetBuffer('PushQueue') !== ''
            || (float)$this->GetBuffer('PushPriorityUntil') > microtime(true);
    }

    private function dueTasks(array $tasks, array $due, int $now): array
    {
        $ready = [];
        foreach ($tasks as $task) {
            $deadline = $due[$task] ?? $now;
            if ($deadline <= $now) $ready[$task] = [$deadline, $this->pollInterval($task)];
        }
        // Old deadlines move to the front even with single commands and a busy camera.
        asort($ready);
        return array_keys($ready);
    }

    private function apiGroups(array $queue): array
    {
        $groups = [];
        $limit = time() < $this->ReadAttributeInteger('BatchRetry') ? 1
            : max(1, min(5, $this->ReadPropertyInteger('BatchSize')));
        $batch = null;
        foreach ($queue as $task) {
            // PTZ and sensitivity have their own request formats. AI commands share
            // a command ID, so their answers must never be matched by command name.
            if (isset(self::API_POLL_MAP[$task]['method'])) {
                $groups[] = [$task];
                continue;
            }
            if ($batch === null || count($groups[$batch]) >= $limit) {
                $batch = count($groups);
                $groups[] = [];
            }
            $groups[$batch][] = $task;
        }
        return $groups;
    }

    // Only routine reads contribute to this measurement. A rejected camera
    // command on a responsive connection is not a transport failure.
    private ?array $pollSample = null;

    private function pauseBackgroundReads(): bool
    {
        return $this->pollSample !== null && ($this->pushHasPriority() || $this->pollSample['failed']
            || $this->pollSample['peak'] >= 750 || $this->pollSample['requests'] >= $this->pollSample['budget']);
    }

    private function adjustPollLoad(array $load, int $peakMs, bool $failed, int $now): array
    {
        $level = $load['level'] ?? 0;
        $slow = $peakMs >= 750 ? ($load['slow'] ?? 0) + 1 : 0;
        $fast = !$failed && $peakMs < 500 ? ($load['fast'] ?? 0) + 1 : 0;
        if ($failed || $peakMs >= 2000 || $slow >= 2) {
            $level = min(2, $level + 1);
            $slow = 0;
        } elseif ($fast >= 4) {
            $level = max(0, $level - 1);
            $fast = 0;
        }
        $next = $now + 5 * (1 << $level);
        return compact('level','slow','fast','next');
    }

    private function scheduledGroups(array $tasks, array $due, int $now, int $budget): array
    {
        $ready = $this->dueTasks($tasks, $due, $now);
        // Reserve the first batch for the lights only when there is room for
        // overdue work as well. With single reads keep strict deadline order.
        if ($budget > 1 && $this->ReadPropertyInteger('BatchSize') >= 3
            && time() >= $this->ReadAttributeInteger('BatchRetry')) {
            $lights = array_filter($ready, fn($task) => $this->pollInterval($task) === 5);
            $ready = array_merge($lights, array_diff($ready, $lights));
        }
        return array_slice($this->apiGroups($ready), 0, $budget);
    }

    private function pollScheduled(int $now): void
    {
        $load = json_decode($this->GetBuffer('PollLoad'), true) ?: [];
        if (($load['next'] ?? 0) > $now || $this->pushHasPriority()) return;
        $tasks = $this->buildApiPollingQueue();
        if ($this->GetBuffer('InitialReads') === '1') {
            $this->SetBuffer('InitialReads', '');
            $this->SetBuffer('PollDue', json_encode(array_fill_keys($tasks, 0)));
        }
        $due = json_decode($this->GetBuffer('PollDue'), true) ?: [];
        $due = array_intersect_key($due, array_flip($tasks)) + array_fill_keys($tasks, $now);
        $budget = [4,2,1][$load['level'] ?? 0];
        $groups = $this->scheduledGroups($tasks, $due, $now, $budget);
        if (!$groups) {
            if (!$tasks) $this->SetBuffer('PollDue', '{}');
            return;
        }
        $started = microtime(true);
        $this->pollSample = ['requests'=>0, 'peak'=>0, 'failed'=>false, 'budget'=>$budget];
        try {
            foreach ($groups as $group) {
                $this->checkTimerGeneration();
                if ($this->pushHasPriority() || $this->restartPending()) break;
                if (count($group) > 1 && time() < $this->ReadAttributeInteger('BatchRetry')) break;
                $result = $this->pollGroup($group);
                $this->checkTimerGeneration();
                foreach ($result as $task => $ok) {
                    $delay = $this->pollInterval($task);
                    if (!$ok && !$this->pollSample['failed'] && !($task === 'PushConfig' && $this->usePushFallback())) {
                        $delay = max(300, $delay);
                    }
                    $due[$task] = $now + $delay;
                }
                if ($this->pauseBackgroundReads() || microtime(true) - $started >= 1.5) break;
            }
            $this->SetBuffer('PollDue', json_encode($due));
            if (!$this->pollSample['requests']) return;
            $next = $this->adjustPollLoad($load, $this->pollSample['peak'], $this->pollSample['failed'], $now);
            $this->SetBuffer('PollLoad', json_encode($next));
            if (($load['level'] ?? 0) !== $next['level']) {
                $this->dbg('API', sprintf('Abfragetakt %d s · längste Antwort %d ms%s',
                    $next['next'] - $now, $this->pollSample['peak'], $this->pollSample['failed'] ? ' · Verbindungsfehler' : ''));
            }
        } finally {
            $this->pollSample = null;
        }
    }

    public function ExecuteApiRequests(bool $force = false)
    {
        $this->runApiTimer(fn() => $this->executeApiTick($force));
    }

    private function executeApiTick(bool $force): void
    {
        if (!$this->isActive()) {
            return;
        }


        $sem = "REOCAM_{$this->InstanceID}_Exec";
        if (function_exists('IPS_SemaphoreEnter')) {
            if (!IPS_SemaphoreEnter($sem, $force ? 2000 : 0)) {
                return;
            }
        }

        try {
            $this->checkTimerGeneration();
            $last = (int)$this->ReadAttributeInteger('ExecLastTs');
            $now  = time();

            if (!$force && ($now - $last) < 1) {
                return;
            }
            $this->WriteAttributeInteger('ExecLastTs', $now);
            if ($this->GetBuffer('ApiStatsMinute') !== (string)intdiv($now, 60) && @$this->GetIDForIdent('ApiOnline')) $this->updateApiDiagnostics();
            if ($this->restartPending()) {
                $this->monitorRestart($now);
                return;
            }
            if ($this->pushHasPriority()) return;
            $load = json_decode($this->GetBuffer('PollLoad'), true) ?: [];
            if (!$force && ($load['next'] ?? 0) > $now) return;
            $wasOffline = $this->ReadAttributeInteger('ApiConnectionFailures') >= 3;
            $this->UpdateOnlineStatus();
            if (!$this->apiEnsureToken()) {
                $this->SetBuffer('PollLoad', json_encode($this->adjustPollLoad($load, 0, true, $now)));
                return;
            }
            if ($this->ReadAttributeInteger('ApiConnectionFailures') >= 3) return;

            if ($force || $wasOffline || !$this->ReadAttributeInteger('LastFeatureCheck')) {
                $this->scheduleFeatureCheck();
            }
            $lastDev = (int)$this->ReadAttributeInteger('DevInfoLastRefresh');
            if (($now - $lastDev) > 600) {
                $this->apiGetDevInfoCached(true);
                if ($this->ReadPropertyBoolean('ExperimentalNvr')) $this->readNvrChannels();
                $this->WriteAttributeInteger('DevInfoLastRefresh', $now);
            }

            $this->pollScheduled(time());
            $this->checkTimerGeneration();
            $this->refreshFeatureTable();

        } finally {
            if (function_exists('IPS_SemaphoreLeave')) {
                IPS_SemaphoreLeave($sem);
            }
        }
    }

    private function newSetup(): bool
    {
        return $this->ReadAttributeBoolean('NewSetup') || $this->ReadPropertyString('DiscoveryInfo') !== '';
    }

    public function UsesHttps(): bool
    {
        $saved = json_decode($this->ReadAttributeString('ApiTransport'), true);
        if (($saved['host'] ?? null) === trim($this->ReadPropertyString('CameraIP'))) {
            return $saved['https'] || $this->ReadPropertyBoolean('VerifyTLS');
        }
        return $this->newSetup() || $this->ReadPropertyBoolean('UseHttps');
    }

    private function transportLabel(): string
    {
        return $this->UsesHttps() ? 'Kamera-API über HTTPS' : 'Hinweis – HTTP aktiv. Zugangsdaten und Daten werden unverschlüsselt übertragen.';
    }

    private function probeTransport(string $scheme, string $host, bool $verify): array
    {
        if ($this->restartPending()) return [0, -1];
        $ch = curl_init($scheme . '://' . $host . '/api.cgi');
        curl_setopt_array($ch, [
            CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROXY => '', CURLOPT_CONNECTTIMEOUT_MS => 1000, CURLOPT_TIMEOUT_MS => 1000,
            CURLOPT_SSL_VERIFYPEER => $verify, CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0
        ]);
        curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_errno($ch);
        curl_close($ch);
        return [$code, $error];
    }

    private function canSwitchHttps(): bool
    {
        $host = trim($this->ReadPropertyString('CameraIP'));
        if (!$this->isActive() || $this->UsesHttps() || !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) return false;
        for ($attempt = 0; $attempt < 2; $attempt++) {
            [$code, $error] = $this->probeTransport('https', $host, $this->ReadPropertyBoolean('VerifyTLS'));
            if (!in_array($error, [7, 28], true)) {
                return $error === 0 && (($code >= 200 && $code < 300) || in_array($code, [401, 403, 405], true));
            }
        }
        return false;
    }

    private function switchHttps(string $address): void
    {
        $host = trim($this->ReadPropertyString('CameraIP'));
        if ($this->UsesHttps()) return;
        if (!$this->isActive() || trim($address) !== $host || !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || $this->ReadPropertyString('Username') === '' || $this->ReadPropertyString('Password') === '') {
            $this->UpdateFormField('TransportStatus', 'caption', 'HTTP aktiv. Zuerst Adresse und Zugangsdaten übernehmen und Instanz aktivieren.');
            return;
        }
        $this->renewApiToken($host);
        $this->UpdateFormField('SwitchHttps', 'visible', !$this->UsesHttps());
        $this->UpdateFormField('TransportStatus', 'caption', $this->UsesHttps()
            ? 'Kamera-API über HTTPS verbunden.' : 'HTTPS-Anmeldung fehlgeschlagen. HTTP bleibt aktiv und unverschlüsselt.');
    }

    private function checkTransport(bool $manual = false): void
    {
        $host = trim($this->ReadPropertyString('CameraIP'));
        if ($host === '') {
            $this->WriteAttributeBoolean('NewSetup', true);
            return;
        }
        if (!$this->newSetup() && !$manual) return;
        if (!filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) return;
        $saved = json_decode($this->ReadAttributeString('ApiTransport'), true);
        $same = ($saved['host'] ?? null) === $host;
        if ($same && $saved['https']) return;
        $verify = $this->ReadPropertyBoolean('VerifyTLS');
        if ($same && $verify) $this->WriteAttributeString('ApiTransport', '');
        // Probe without credentials. Never downgrade a confirmed HTTPS connection or retry a login over HTTP.
        foreach (['https', 'https', 'http'] as $scheme) {
            if ($scheme === 'http' && ($verify || $this->ReadPropertyBoolean('UseHttps') || !$this->newSetup())) return;
            [$code, $error] = $this->probeTransport($scheme, $host, $verify);
            if ($error === 0 && $code >= 200) {
                if ($scheme === 'http' && $code >= 300 && $code < 400) return;
                $this->WriteAttributeString('ApiTransport', json_encode(['host'=>$host, 'https'=>$scheme === 'https']));
                $this->debugState('API', 'transport', $this->transportLabel());
                return;
            }
            if (!in_array($error, [7, 28], true)) return;
        }
    }

    private function apiBase(): string
    {
        // IP der Kamera
        $ip = trim($this->ReadPropertyString('CameraIP'));

        $useHttps = $this->UsesHttps();

        $scheme = $useHttps ? 'https' : 'http';

        // Basis-URL OHNE /api.cgi
        // => http(s)://IP
        return sprintf('%s://%s', $scheme, $ip);
    }

    // Compare two decodings only after a UTF-8 error. A genuine U+FFFD is identical in both.
    // Never send arbitrary camera keys or values to the debug log.
    private function locateEncodingErrors(array $fixed, array $ignored, string $path, array &$fields): bool
    {
        if (array_keys($fixed) !== array_keys($ignored)) return false;
        $index = 0;
        foreach ($fixed as $key => $value) {
            ++$index;
            if ($value === $ignored[$key]) continue;
            $safe = in_array($key, [
                'value','initial','range','Ftp','Push','Email','schedule','table','server','host','port',
                'user','userName','username','password','passWord','passwd','pwd','address','path','remoteDir',
                'dir','directory','fileName','filePrefix','prefix','suffix','name','url','token','sender','receiver',
                'smtpServer','smtpPort','smtpUser','smtpPassword','emailAddr','emailName','ftpServer','ftpUser','ftpPassword'
            ], true) ? $key : "Feld #$index";
            $field = "$path.$safe";
            if (is_array($value) && is_array($ignored[$key])) {
                if (!$this->locateEncodingErrors($value, $ignored[$key], $field, $fields)) return false;
                continue;
            }
            if (!is_string($value) || !is_string($ignored[$key])
                || in_array($key, ['cmd','code','rspCode','channel','enable','scheduleEnable','interval','intervalSec',
                    'textType','attachmentType','attachment'], true)) return false;
            if (count($fields) < 8) $fields[] = $field;
        }
        return true;
    }

    private function recoverStatusUtf8(string $raw, array $payload): ?array
    {
        $commands = array_column($payload, 'cmd');
        foreach ($commands as $cmd) {
            if (!str_starts_with($cmd, 'Get')) return null;
        }
        $data = json_decode($raw, true, 512, JSON_INVALID_UTF8_SUBSTITUTE);
        if (!is_array($data) || !array_is_list($data) || count($data) !== count($commands)) return null;
        $ignored = json_decode($raw, true, 512, JSON_INVALID_UTF8_IGNORE);
        if (!is_array($ignored) || array_keys($data) !== array_keys($ignored)) return null;
        $fields = [];
        foreach ($data as $i => $entry) {
            if (!is_array($entry) || !is_array($ignored[$i])) return null;
            if ($entry === $ignored[$i]) continue;
            $cmd = $entry['cmd'] ?? (count($commands) === 1 ? $commands[0] : null);
            if (!in_array($cmd, $commands, true)
                || !in_array($cmd, ['GetFtp','GetFtpV20','GetPush','GetPushV20','GetEmail','GetEmailV20'], true)) return null;
            if (!$this->locateEncodingErrors($entry, $ignored[$i], $cmd, $fields)) return null;
        }
        if (!$fields) return null;
        $this->dbg('API', 'Ungültiges UTF-8 ersetzt in ' . implode(', ', $fields));
        return $data;
    }

    private function apiHttpPostJson(string $url, array $payload, string $topic, bool $suppressError, int &$http, string &$problem): ?array
    {
        $commands = implode(', ', array_column($payload, 'cmd'));

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_SSL_VERIFYPEER => $this->ReadPropertyBoolean('VerifyTLS'),
            CURLOPT_SSL_VERIFYHOST => $this->ReadPropertyBoolean('VerifyTLS') ? 2 : 0,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),

            // >>> wichtige Timeouts <<<
            CURLOPT_CONNECTTIMEOUT => 5,  // Sekunden für Verbindungsaufbau
            CURLOPT_TIMEOUT        => 8,  // maximale Gesamtdauer
            // wenn du es noch aggressiver willst:
            // CURLOPT_CONNECTTIMEOUT_MS => 3000,
            // CURLOPT_TIMEOUT_MS        => 5000,
        ]);

        $raw = curl_exec($ch);
        $this->checkTimerGeneration();
        $http = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($raw === false || $http === 0) {
            $http = 0;
            $errno = curl_errno($ch);
            $problem = "cURL-Fehler $errno";
            $this->dbg('API', "$commands – cURL-Fehler $errno");
            curl_close($ch);

            if (!$suppressError && !$this->restartPending()) {
                $this->LogMessage("Reolink/$topic – cURL-Fehler $errno", KL_ERROR);
            }
            return null;
        }
        curl_close($ch);
        if ($http !== 200) $problem = "HTTP $http";
        if ($http !== 200) $this->dbg('API', "$commands – HTTP $http");
        if ($http === 401) return [['code' => 1, 'error' => ['rspCode' => -6]]];
        if ($http !== 200) return null;

        $data = json_decode($raw, true);
        $jsonError = json_last_error();
        if ($jsonError === JSON_ERROR_UTF8) $data = $this->recoverStatusUtf8($raw, $payload);
        if (!is_array($data) || !array_is_list($data) || !isset($data[0]['code'])) {
            // Never log the response body. FTP and mail settings can contain credentials.
            $detail = match ($jsonError) {
                JSON_ERROR_NONE => 'unerwartete Struktur',
                JSON_ERROR_UTF8 => 'ungültiges UTF-8',
                JSON_ERROR_CTRL_CHAR => 'Steuerzeichen',
                default => trim($raw) === '' ? 'leer' : 'Syntaxfehler'
            };
            $problem = 'Ungültige JSON-Antwort (' . $detail . ', ' . strlen($raw) . ' Bytes)';
            $this->dbg('API', "$commands – $problem");
            return null;
        }
        foreach ($data as $entry) {
            if (!is_array($entry) || (isset($entry['cmd']) && !is_string($entry['cmd']))) {
                $problem = 'Ungültiges Antwortformat';
                $this->dbg('API', "$commands – $problem");
                return null;
            }
        }
        return $data;
    }

    private function apiEnsureToken(bool $restartProbe = false): bool
    {
        if (!$restartProbe && $this->restartPending()) return false;
        if (!$this->isActive()) {
            return false;
        }


        $token = $this->ReadAttributeString("ApiToken");
        $exp   = (int)$this->ReadAttributeInteger("ApiTokenExpiresAt");
        $now   = time();

        // Der Erneuerungstimer aktualisiert den Token vor Ablauf.
        if ($token === "" || $now >= $exp) {

            // Login-Backoff: wenn der letzte Fehler < 60s her ist, NICHT erneut versuchen
            $lastError = (int)$this->ReadAttributeInteger('LastTokenErrorTs');
            if ($lastError !== 0 && ($now - $lastError) < 60) {
                $this->debugState('TOKEN', 'pause', 'Anmeldung nach Fehler für 60 Sekunden pausiert');
                return false;
            }

            if ($restartProbe) $this->renewApiToken(null, true);
            else $this->GetToken();
        }

        return $this->ReadAttributeString("ApiToken") !== ""
            && time() < $this->ReadAttributeInteger("ApiTokenExpiresAt");
    }

    private function apiCall(array $cmdPayload, string $topic = 'API', bool $suppressError = false, bool $recorderWide = false, ?array $recordSource = null): ?array
    {
        if (!$this->isActive()) {
            return null;
        }
        if (count($cmdPayload) === 1 && str_starts_with($cmdPayload[0]['cmd'] ?? '', 'Get')
            && $this->readBlocked($cmdPayload[0])) return null;
        $nvr = $this->ReadPropertyBoolean('ExperimentalNvr');
        if ($recorderWide && (!$nvr || count($cmdPayload) !== 1)) return null;
        $write = false;
        foreach ($cmdPayload as &$request) {
            if (!str_starts_with($request['cmd'] ?? '', 'Get')) $write = true;
            if (($request['cmd'] ?? '') === 'GetAlarm') {
                $request['param'] = ['Alarm'=>['channel'=>$this->channel(), 'type'=>'md']];
            }
            if (is_array($request['param'] ?? null)) $this->applyChannel($request['param']);
            if ($nvr && !$this->nvrCommandAllowed($request, $recorderWide, $recordSource)) {
                $this->dbg('NVR', 'Befehl ohne eindeutigen Geltungsbereich gesperrt', $request['cmd'] ?? '');
                return null;
            }
        }
        unset($request);
        $restartProbe = $topic === 'REBOOT-PROBE' && $cmdPayload === [['cmd'=>'GetDevInfo']];
        if (!$this->apiEnsureToken($restartProbe)) return null;
        $commands = implode(', ', array_column($cmdPayload, 'cmd'));
        for ($attempt = 0; $attempt < 2; $attempt++) {
            if (!$restartProbe && $this->restartPending()) return null;
            // These checks only issue Get commands. Repeat after a renewed login.
            if ($write && !$recorderWide && !$this->cameraWriteAllowed($nvr)) return null;
            $token = $this->ReadAttributeString('ApiToken');
            if ($write && ($token === '' || $this->restartPending()
                || (!$nvr && $this->GetBuffer('DirectSession') !== $this->cameraSession($token)))) return null;
            $url = $this->apiBase() . '/api.cgi?token=' . rawurlencode($token);
            $start = microtime(true);
            $http = 0;
            $problem = '';
            $response = $this->apiHttpPostJson($url, $cmdPayload, $topic, $suppressError, $http, $problem);
            if ($this->pollSample !== null && ($http >= 500 || $http === 429)) $this->pollSample['failed'] = true;
            $rejected = in_array($http, [401, 403], true);
            $failure = '';
            $ignored = 0;
            $batch = count($cmdPayload) > 1;
            $ok = count($response ?? []) === count($cmdPayload);
            $auth = false;
            foreach ($response ?? [] as $item) {
                if (($item['code'] ?? null) !== 0 || ($item['value']['rspCode'] ?? 200) !== 200) $ok = false;
                if (($item['error']['rspCode'] ?? null) === -6) $auth = true;
            }
            if ($nvr) {
                foreach ($response ?? [] as $item) {
                    $value = $item['value'] ?? [];
                    $channels = [$value['channel'] ?? null];
                    foreach (['Email','Push','Ftp','Rec','Audio','IrLights','WhiteLed','MdAlarm','Alarm','AiAlarm','AiCfg','ZoomFocus','PtzPreset','Enc','PowerLed','Battery','PtzGuard','Isp','AudioCfg'] as $key) {
                        $channels[] = $value[$key]['channel'] ?? null;
                        $channels[] = $value[$key]['schedule']['channel'] ?? null;
                    }
                    foreach ($channels as $returned) {
                        if ($returned === null || in_array($returned, [$this->channel(), (string)$this->channel()], true)) continue;
                        $this->dbg('NVR', $this->debugChannel() . " – $commands verworfen, Antwort für anderen Kanal");
                        $this->recordApi($start, false, true, "$commands – falscher NVR-Kanal");
                        return null;
                    }
                }
            }
            if (!$batch && isset($response[0]['cmd']) && (!is_string($response[0]['cmd']) || strcasecmp($response[0]['cmd'], $cmdPayload[0]['cmd']) !== 0)) $ok = false;
            if ($response) {
                // Some firmware returns "Unknown" instead of the requested name.
                // Resolve it only if every unmatched reply is an explicit rejection.
                if ($batch && count($response) === count($cmdPayload)) {
                    $missing = array_diff(array_column($cmdPayload,'cmd'), array_column($response,'cmd'));
                    $unknown = array_filter($response, fn($row) => is_array($row)
                        && ($row['cmd'] ?? '') === 'Unknown' && $this->explicitUnsupported($row));
                    if ($missing && count($missing) === count($unknown)) {
                        foreach (array_keys($unknown) as $index) $response[$index]['cmd'] = array_shift($missing);
                    }
                }
                $byCommand = $batch ? array_column($response, null, 'cmd') : [];
                foreach ($cmdPayload as $index => $request) {
                    $name = $request['cmd'];
                    $item = $batch ? ($byCommand[$name] ?? []) : ($response[$index] ?? []);
                    $code = (int)($item['code'] ?? -1);
                    $rsp = (int)($item['error']['rspCode'] ?? $item['value']['rspCode'] ?? ($code === 0 ? 200 : 0));
                    $success = $code === 0 && $rsp === 200 && ($batch || $ok);
                    if ($success && in_array($name, ['GetDevInfo','GetChnTypeInfo'],true) && is_array($item['value'] ?? null)) {
                        $this->observeFirmware($name,$item['value']);
                    }
                    if (!$auth && $http === 200 && $this->explicitUnsupported($item)
                        && in_array($item['cmd'] ?? $name, [$name,'Unknown'],true)) {
                        // Keep writes and the device identity check available. A rejected
                        // write must still return failure to its caller.
                        if (!$write && $name !== 'GetDevInfo') $this->rememberUnsupported($request);
                        ++$ignored;
                        $this->dbg('API', "$name – nicht unterstützt (rspCode=$rsp)");
                        continue;
                    }
                    if ($success && $name === 'GetDevInfo' && !$nvr) {
                        $info = $item['value']['DevInfo'] ?? [];
                        $this->rememberCameraType($token, is_array($info) ? $info : []);
                    }
                    $result = match (true) {
                        $success => 'erfolgreich',
                        !$item => 'Antwort fehlt',
                        $code === 0 && $rsp === 200 => 'Antwort passt nicht zur Anfrage',
                        default => "fehlgeschlagen (code=$code, rspCode=$rsp)"
                    };
                    $line = "$name – $result";
                    if (!$success) {
                        $ok = false;
                        if ($failure === '') $failure = $line;
                        if (isset($item['code']) && ($code !== 0 || $rsp !== 200)) $rejected = true;
                    }
                    // Log each completed command even if its status has not changed.
                    $this->dbg('API', $line);
                }
            }
            if ($problem !== '') $failure = "$commands – $problem";
            $statResult = $ok;
            if ($ignored && $failure === '' && count($response ?? []) === count($cmdPayload)) {
                $statResult = $ignored === count($cmdPayload) ? null : true;
            }
            $this->recordApi($start, $statResult, $http > 0, $failure ?: "$commands – unvollständige Antwort", $rejected);
            if (!$auth) {
                $this->rememberReadErrors($cmdPayload, $response ?? [], $batch, $ok);
                if ($response && ($ok || $batch)) $this->rememberFeatureReads($cmdPayload, $response);
                return ($ok || $batch) ? $response : null;
            }
            $this->invalidateToken($token);
            if ($attempt || !$this->apiEnsureToken($restartProbe)) break;
        }
        return null;
    }

    private function rememberReadErrors(array $requests, array $answers, bool $batch, bool $ok): void
    {
        $errors = json_decode($this->ReadAttributeString('FeatureErrors'),true) ?: [];
        $before = $errors;
        $byCommand = $batch ? array_column($answers,null,'cmd') : [];
        foreach ($requests as $index=>$request) {
            $cmd = $request['cmd'] ?? '';
            if (!str_starts_with($cmd,'Get')) continue;
            $answer = $batch ? ($byCommand[$cmd] ?? []) : ($answers[$index] ?? []);
            if (($batch || $ok) && ($answer['code'] ?? -1) === 0 && ($answer['value']['rspCode'] ?? 200) === 200) {
                if (is_array($answer['value'] ?? null) && $answer['value'] !== []) unset($errors[$cmd]);
                else $errors[$cmd] = 'Daten fehlen';
                continue;
            }
            // An ambiguous numeric rejection or a timeout does not prove lack of support.
            $errors[$cmd] = $this->explicitUnsupported($answer) ? 'Nicht unterstützt' : 'Abfrage fehlgeschlagen';
            if ($cmd === 'GetPushCfg' && !$this->ReadPropertyBoolean('ExperimentalNvr')
                && ($errors[$cmd] === 'Nicht unterstützt' || ($answer['error']['rspCode'] ?? null) === -9)) {
                $this->storeFeatureResult('PushCfgRetry',(string)(time()+300));
            }
        }
        if ($before !== $errors) $this->storeFeatureResult('FeatureErrors',json_encode($errors));
    }

    // Nur erfolgreiche Leseantworten speichern. Keine zusätzlichen Kameraabrufe beim Öffnen des Formulars.
    private function rememberFeatureReads(array $requests, array $answers): void
    {
        $commands = array_column($requests, 'cmd');
        $known = array_merge(array_column(self::API_DEFS, 'get'), ['GetPtzPreset', 'GetZoomFocus', 'GetDevInfo']);
        if (!array_intersect($commands, $known)) return;

        $seen = json_decode($this->ReadAttributeString('ApiCache'), true);
        if (!is_array($seen)) $seen = [];
        $changed = false;
        foreach ($answers as $answer) {
            $cmd = $answer['cmd'] ?? (count($commands) === 1 ? $commands[0] : null);
            if (!in_array($cmd, $known, true) || !in_array($cmd, $commands, true)) continue;
            if (($answer['code'] ?? null) !== 0 || ($answer['value']['rspCode'] ?? 200) !== 200) continue;
            if (!is_array($answer['value'] ?? $answer['initial'] ?? null)) continue;
            if (($seen[$cmd] ?? 0) < time() - 3600) {
                $seen[$cmd] = time();
                $changed = true;
            }
        }
        if ($changed) $this->WriteAttributeString('ApiCache', json_encode($seen));
    }

    private function invalidateToken(string $token): void
    {
        if ($this->ReadAttributeString('ApiToken') === $token) {
            $this->WriteAttributeString('ApiToken', '');
            $this->WriteAttributeInteger('ApiTokenExpiresAt', 0);
        }
    }

    private function applyChannel(array &$params): void
    {
        foreach ($params as $key => &$value) {
            if ($key === 'channel') $value = $this->channel();
            elseif (is_array($value)) $this->applyChannel($value);
        }
        unset($value);
    }

    private function apiGetAbilityCached(bool $cacheOnly = false): array
    {
        $attrName = 'AbilityCache';
        $raw = @$this->ReadAttributeString($attrName);
        $now = time();

        if (is_string($raw) && $raw !== '') {
            $obj = @json_decode($raw, true);
            if (is_array($obj) && isset($obj['ts']) && ($now - (int)$obj['ts'] < 300)) {
                return (array)$obj['ability'];
            }
        }

        if ($cacheOnly) return [];
        $res = $this->apiCall([
            ["cmd"=>"GetAbility","param"=>["User"=>["userName"=>$this->ReadPropertyString("Username")]]]
        ], 'ABILITY', /*suppress*/ true);

        $ability = is_array($res) ? ($res[0]['value']['Ability'] ?? []) : [];
        $this->WriteAttributeString($attrName, json_encode(['ts'=>$now,'ability'=>$ability]));
        return $ability;
    }

    private function apiVersionGet(string $domain): ?string
    {
        $raw = $this->ReadAttributeString('ApiVersionCache');
        $map = $raw ? @json_decode($raw, true) : [];
        if (!is_array($map) || !isset($map[$domain])) {
            return null;
        }

        $age = time() - (int)($map[$domain]['ts'] ?? 0);
        if ($age > 86400) {
            return null;
        }

        $ver = $map[$domain]['ver'] ?? null;
        // Older builds sometimes selected Legacy without trying V20 first.
        if ($ver === 'legacy' && empty($map[$domain]['v20First'])) return null;
        if (!in_array($ver,['v20','legacy'],true)) return null;
        $cmd = self::API_DEFS[$domain][$ver === 'v20' ? 'getV20' : 'getLegacy'] ?? '';
        return $this->commandBlocked($cmd) ? null : $ver;
    }

    private function apiVersionSet(string $domain, string $ver): void
    {
        if (!in_array($ver, ['v20', 'legacy'], true)) {
            return;
        }

        $raw = $this->ReadAttributeString('ApiVersionCache');
        $map = $raw ? @json_decode($raw, true) : [];
        if (!is_array($map)) {
            $map = [];
        }

        $map[$domain] = ['ver' => $ver, 'ts' => time(), 'v20First' => true];
        $this->WriteAttributeString('ApiVersionCache', json_encode($map));
    }

    private function apiProbe(string $domain, string $cmdV20, string $cmdLegacy, int $action): string
    {
        $cached = $this->apiVersionGet($domain);
        if ($cached !== null) {
            return $cached;
        }

        $versions = ['v20' => $cmdV20, 'legacy' => $cmdLegacy];
        foreach ($versions as $version => $command) {
            if ($this->pollSample !== null && ($this->pushHasPriority() || $this->pollSample['failed'])) return 'unsupported';
            $def = self::API_DEFS[$domain];
            $probe = ['cmd'=>$command, 'action'=>$action, 'param'=>['channel'=>$this->channel()]];
            if ($this->readBlocked($probe) && isset($def['actionGetFallback'])) $probe['action'] = $def['actionGetFallback'];
            if ($this->readBlocked($probe)) continue;
            $result = $this->apiCall([$probe], 'PROBE', true);
            $key = $def['node'] ?? $def[$version === 'v20' ? 'nodeV20' : 'nodeLegacy'];
            if (is_array($result[0]['value'][$key] ?? null) && $result[0]['value'][$key] !== []) {
                $variant = $version === 'v20' ? 'V20' : 'Legacy';
                $this->dbg('API', $def['label'] . " – $variant bestätigt ($command)");
                $this->apiVersionSet($domain, $version);
                if ($this->pollSample !== null) $this->pollSample['probed'][$domain] = $result[0]['value'][$key];
                return $version;
            }
        }
        $this->debugState('API', 'probe-' . $domain, "$cmdV20 und $cmdLegacy ohne gültige Funktionsdaten");
        // Auch Zeitüberschreitungen können beide Versuche scheitern lassen.
        return 'unsupported';
    }

    private function apiDef(string $domain): ?array
    {
        return self::API_DEFS[$domain] ?? null;
    }

    private function apiCmd(string $domain, string $mode): ?string
    {
        $d = $this->apiDef($domain);
        if ($d === null) {
            return null;
        }

        $ver = empty($d['versioned']) ? null
            : $this->apiProbe($domain, $d['getV20'], $d['getLegacy'], (int)$d['actionGet']);
        return $this->resolveApiCommand($d, $mode, $ver);
    }

    // Also used by the configuration form without probing the device.
    private function resolveApiCommand(array $def, string $mode, ?string $version): ?string
    {
        if (!in_array($mode, ['get', 'set'], true)) return null;
        if (empty($def['versioned'])) return $def[$mode] ?? null;
        return match ($version) {
            'v20' => $def[$mode . 'V20'],
            'legacy' => $def[$mode . 'Legacy'],
            default => null
        };
    }

    private function apiNodeName(string $domain): ?string
    {
        $d = $this->apiDef($domain);
        if ($d === null) {
            return null;
        }

        if (empty($d['versioned'])) {
            return $d['node'] ?? null;
        }

        $ver = $this->apiVersionGet($domain);
        if ($ver === 'v20' && array_key_exists('nodeV20', $d)) {
            return $d['nodeV20'];
        }
        if ($ver === 'legacy' && array_key_exists('nodeLegacy', $d)) {
            return $d['nodeLegacy'];
        }
        return $d['node'] ?? null;
    }

    private function apiFeatureGet(string $domain, string $topic = ''): ?array
    {
        $d = $this->apiDef($domain);
        if ($d === null) {
            return null;
        }

        $cmd = $this->apiCmd($domain, 'get');
        if ($cmd === null) {
            return null;
        }

        if (isset($this->pollSample['probed'][$domain])) {
            return [['cmd'=>$cmd, 'code'=>0, 'value'=>[$this->apiNodeName($domain)=>$this->pollSample['probed'][$domain]]]];
        }
        $payload = [[
            'cmd'    => $cmd,
            'action' => (int)$d['actionGet'],
        ]];
        if (array_key_exists('paramGet', $d) && is_array($d['paramGet']) && !empty($d['paramGet'])) {
            $payload[0]['param'] = $d['paramGet'];
        }

        $res = $this->apiCall($payload, $topic ?: strtoupper($domain), true);
        if (is_array($res) && (($res[0]['code'] ?? -1) === 0)) {
            return $res;
        }

        // Manche Firmware nimmt GetIrLights nur mit action=1 an.
        if (isset($d['actionGetFallback']) && !$this->pauseBackgroundReads()) {
            $payload[0]['action'] = (int)$d['actionGetFallback'];
            $res = $this->apiCall($payload, $topic ?: strtoupper($domain), false);
            if (is_array($res) && (($res[0]['code'] ?? -1) === 0)) {
                return $res;
            }
        }

        return null;
    }

    private function apiFeatureSet(string $domain, array $nodeOrParam, string $topic = ''): bool
    {
        $d = $this->apiDef($domain);
        if ($d === null) {
            return false;
        }

        $cmd = $this->apiCmd($domain, 'set');
        if ($cmd === null) {
            return false;
        }

        if (isset(self::NVR_SWITCHES[$domain]) || $domain === 'alarm') {
            // NVR writes have their own channel and recorder guards.
            if ($this->ReadPropertyBoolean('ExperimentalNvr')) return false;
            unset($nodeOrParam['channel']);
            if (isset($nodeOrParam['enable'])) {
                if (!str_ends_with($cmd, 'V20')) {
                    $nodeOrParam = ['schedule' => ['channel' => 0, 'enable' => $nodeOrParam['enable']]];
                } elseif ($domain === 'alarm') {
                    $nodeOrParam['schedule'] = ['channel' => 0];
                }
            }
        }
        if ($cmd === 'SetAlarm') $nodeOrParam['type'] = 'md';
        if ($cmd === 'SetMdAlarm') unset($nodeOrParam['type']);
        $nodeName = $this->apiNodeName($domain);
        if ($nodeName === null || array_key_exists($nodeName, $nodeOrParam)) {
            $param = $nodeOrParam;
        } else {
            $param = [$nodeName => $nodeOrParam];
        }

        $res = $this->apiCall([[
            'cmd'    => $cmd,
            'action' => (int)$d['actionSet'],
            'param'  => $param,
        ]], $topic ?: strtoupper($domain) . '-SET', false);

        return is_array($res) && (($res[0]['code'] ?? -1) === 0);
    }

    private function apiExtractNode(array $res, string $domain): ?array
    {
        $nodeName = $this->apiNodeName($domain);
        $root = $res[0] ?? [];

        if ($nodeName === null) {
            $node = $root['value'] ?? null;
        } else {
            $node = $root['value'][$nodeName] ?? null;
        }

        return is_array($node) ? $node : null;
    }

    private function apiFeatureNodeGet(string $domain, string $topic = ''): ?array
    {
        $res = $this->apiFeatureGet($domain, $topic);
        if (!is_array($res)) {
            return null;
        }
        return $this->apiExtractNode($res, $domain);
    }

    private function apiFeatureSetNode(string $domain, array $node, string $topic = ''): bool
    {
        return $this->apiFeatureSet($domain, $node, $topic);
    }


    private function apiPathGet(array $data, array $path): mixed
    {
        $cur = $data;
        foreach ($path as $key) {
            if (!is_array($cur) || !array_key_exists($key, $cur)) {
                return null;
            }
            $cur = $cur[$key];
        }
        return $cur;
    }

    private function apiPathSet(array &$data, array $path, mixed $value): void
    {
        $cur =& $data;
        $last = array_pop($path);
        foreach ($path as $key) {
            if (!isset($cur[$key]) || !is_array($cur[$key])) {
                $cur[$key] = [];
            }
            $cur =& $cur[$key];
        }
        if ($last !== null) {
            $cur[$last] = $value;
        }
    }

    private function apiFirstMappedValue(array $node, array $cfg): mixed
    {
        if (isset($cfg['method']) && method_exists($this, $cfg['method'])) {
            return $this->{$cfg['method']}($node);
        }

        foreach (($cfg['paths'] ?? []) as $path) {
            $value = $this->apiPathGet($node, $path);
            if ($value !== null) {
                return $value;
            }
        }
        return null;
    }

    private function apiConvertReadValue(mixed $value, string $type): mixed
    {
        return match ($type) {
            'bool'          => ((int)$value === 1) || $value === true || $value === 'on' || $value === 'On',
            'int'           => (int)$value,
            'emailInterval' => is_numeric($value) ? (int)$value : $this->IntervalStringToSeconds((string)$value),
            'irMode'        => $this->irModeToInt($value),
            default         => $value,
        };
    }

    private function apiConvertWriteValue(mixed $value, string $type): mixed
    {
        return match ($type) {
            'bool'              => $value ? 1 : 0,
            'int'                 => (int)$value,
            'emailIntervalString' => $this->IntervalSecondsToString((int)$value),
            'irModeString'        => $this->irModeIntToString((int)$value),
            default               => $value,
        };
    }

    private function apiUpdateMappedFeature(string $domain, string $topic = '', ?array $node = null): bool
    {
        $map = self::API_READ_MAP[$domain] ?? null;
        if (!is_array($map)) {
            return false;
        }

        $node ??= $this->readMappedSettings($domain, $topic ?: strtoupper($domain));
        if (!is_array($node)) {
            return false;
        }

        if ($domain === 'push' && $this->selected('PushConfig') && $this->usePushFallback()
            && $this->apiVersionGet('push') === 'v20') {
            $this->readExtra('PushConfig', [['cmd'=>'GetPushV20','value'=>['Push'=>$node]]]);
        }
        if ($this->ReadPropertyBoolean('ExperimentalNvr') && (isset(self::NVR_SWITCHES[$domain]) || $domain === 'alarm')) {
            $this->updateNvrSchedule($domain, $node);
            return true;
        }
        foreach ($map as $ident => $cfg) {
            $raw = $this->apiFirstMappedValue($node, $cfg);
            if ($raw === null) {
                continue;
            }

            $value = $this->apiConvertReadValue($raw, (string)($cfg['type'] ?? 'raw'));
            if ($value === null) {
                continue;
            }

            $this->SetValueIfChanged($ident, $value);
        }

        return true;
    }

    // One explicit script call, one command family. Independent RequestAction
    // calls stay synchronous and are never delayed or merged across users.
    public function SetCameraSettings(string $settings): bool
    {
        $changes = json_decode($settings, true);
        if (!$this->isActive() || $this->restartPending() || !is_array($changes) || !$changes) return false;
        $domain = self::API_ACTION_MAP[array_key_first($changes)]['domain'] ?? '';
        if (!in_array($domain, ['whiteLed','aiCfg','email'], true)
            || !$this->selected(self::API_DEFS[$domain]['prop'])
            || ($domain === 'email' && $this->ReadPropertyBoolean('ExperimentalNvr'))) return false;
        foreach ($changes as $ident => $value) {
            $cfg = self::API_ACTION_MAP[$ident] ?? null;
            if (!$cfg || $cfg['domain'] !== $domain || ($cfg['type'] === 'bool' ? !is_bool($value) : !is_int($value))) return false;
            if (($ident === 'Mode' && !in_array($value, [0,1,2], true))
                || ($ident === 'Bright' && ($value < 0 || $value > 100))
                || ($ident === 'EmailContent' && ($value < 0 || $value > 3))
                || ($ident === 'EmailInterval' && !$this->IntervalSecondsToString($value))) return false;
        }
        $lock = 'REOCAM_' . $this->InstanceID . '_Exec';
        if (!IPS_SemaphoreEnter($lock, 2000)) return false;
        try {
            $node = $domain === 'whiteLed' ? [] : $this->apiFeatureNodeGet($domain, 'SET-CHECK');
            if ($node === null) return false;
            $payload = ['channel'=>$this->channel()];
            foreach ($changes as $ident => $value) {
                if ($domain === 'whiteLed') {
                    $field = self::API_WRITE_MAP[$domain][$ident]['payloads'][0][0][0];
                    $payload[$field] = (int)$value;
                } elseif ($domain === 'aiCfg') {
                    $key = ['AutoTrackPerson'=>'people','AutoTrackVehicle'=>'vehicle','AutoTrackAnimal'=>'dog_cat'][$ident] ?? null;
                    $part = $this->apiBuildAiCfgPayload($key === null ? $value : null, $key, $value, $node);
                    if (!$part) return false;
                    $payload = array_replace($payload, $part);
                    if (isset($part['trackType'])) $node['trackType'] = $part['trackType'];
                } elseif ($ident === 'EmailNotify') {
                    if ($this->apiVersionGet('email') === 'legacy' && count($changes) > 1) return false;
                    $payload['enable'] = (int)$value;
                } else {
                    $part = $this->emailSetting($node, $ident, $value);
                    if (!$part) return false;
                    $payload += $part;
                }
            }
            if (!$this->apiFeatureSet($domain, $payload, 'SET')) return false;
            $after = $this->readMappedSettings($domain, 'SET-VERIFY');
            if (!$after || !$this->apiUpdateMappedFeature($domain, 'SET-VERIFY', $after)) return false;
            foreach ($changes as $ident => $value) {
                $map = self::API_READ_MAP[$domain][$ident];
                $raw = $this->apiFirstMappedValue($after, $map);
                if ($raw === null || $this->apiConvertReadValue($raw, $map['type']) !== $value) return false;
            }
            return true;
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }

    private function readMappedSettings(string $domain, string $topic): ?array
    {
        if ($domain === 'whiteLed' && $this->selected('LedProgram')) {
            $answer = $this->apiCall([$this->extraRequest('LedProgram')], $topic, true);
            if (isset($answer[0]['value']['WhiteLed'])) {
                $this->readExtra('LedProgram', $answer);
                return $this->apiExtractNode($answer, $domain);
            }
        }
        return $this->apiFeatureNodeGet($domain, $topic);
    }

    private function apiWriteMappedValue(string $domain, string $ident, mixed $value, string $topic = ''): bool
    {
        if ($this->ReadPropertyBoolean('ExperimentalNvr') && (isset(self::NVR_SWITCHES[$domain]) || $domain === 'alarm')) {
            return $this->writeNvrSchedule($domain, $ident, $value);
        }
        if (($ident === 'Bright' && ($value < 0 || $value > 100))
            || ($ident === 'Mode' && !in_array($value, [0, 1, 2], true))
            || ($ident === 'EmailContent' && ($value < 0 || $value > 3))) return false;
        if ($domain === 'email' && in_array($ident, ['EmailInterval', 'EmailContent'], true)) {
            $node = $this->apiFeatureGet('email', 'EMAIL-CHECK')[0]['value']['Email'] ?? null;
            $data = is_array($node) ? $this->emailSetting($node, $ident, (int)$value) : null;
            return $data !== null && $this->apiFeatureSet('email', $data, $topic);
        }
        $cfg = self::API_WRITE_MAP[$domain][$ident] ?? null;
        if (!is_array($cfg)) {
            return false;
        }

        if (isset($cfg['method']) && method_exists($this, $cfg['method'])) {
            $result = $this->{$cfg['method']}($value);

            // Spezial-Methoden dürfen den API-Aufruf komplett selbst ausführen.
            if (is_bool($result)) {
                return $result;
            }

            $payloads = is_array($result) ? $result : [];
        } else {
            $converted = $this->apiConvertWriteValue($value, (string)($cfg['type'] ?? 'raw'));
            if ($converted === null) {
                return false;
            }

            $payloads = [];
            foreach (($cfg['payloads'] ?? []) as $payloadDef) {
                $payload = ['channel' => 0];
                foreach ($payloadDef as $path) {
                    $this->apiPathSet($payload, $path, $converted);
                }
                $payloads[] = $payload;
            }
        }

        foreach ($payloads as $payload) {
            if (!$payload) continue;
            if ($this->apiFeatureSet($domain, $payload, $topic ?: strtoupper($domain) . '-SET')) {
                return true;
            }
        }
        return false;
    }

    private function apiReadEmailContentMode(array $email): ?int
    {
        if (isset($email['textType']) || isset($email['attachmentType'])) {
            $text = (int)($email['textType'] ?? 1);
            $att  = (int)($email['attachmentType'] ?? 0);
            if ($text === 1 && $att === 0) return 0;
            if ($text === 0 && $att === 1) return 1;
            if ($text === 1 && $att === 1) return 2;
            if ($text === 1 && $att === 2) return 3;
            return 0;
        }

        if (isset($email['attachment'])) {
            return [
                '0' => 0,
                'no' => 0,
                'onlyPicture' => 1,
                'picture' => 2,
                'video' => 3,
            ][(string)$email['attachment']] ?? null;
        }

        return null;
    }

    private function emailSetting(array $node, string $ident, int $value): ?array
    {
        if ($ident === 'EmailInterval') {
            $interval = $this->IntervalSecondsToString($value);
            if ($interval === null) return null;
            if (isset($node['interval'])) return ['interval' => $interval];
            return isset($node['intervalSec']) ? ['intervalSec' => $value] : null;
        }
        if ($ident !== 'EmailContent' || $value < 0 || $value > 3) return null;
        if (isset($node['textType'], $node['attachmentType'])) {
            return ['textType' => $value === 1 ? 0 : 1, 'attachmentType' => [0, 1, 1, 2][$value]];
        }
        if (!isset($node['attachment'])) return null;
        $none = (string)$node['attachment'] === '0' ? '0' : 'no';
        return ['attachment' => [$none, 'onlyPicture', 'picture', 'video'][$value]];
    }

    private function apiWritePushPayloads(mixed $value): bool
    {
        return $this->apiFeatureSet('push', ['enable' => (int)(bool)$value], 'PUSH-SET');
    }

    private function irModeToInt(mixed $raw): ?int
    {
        if (is_int($raw)) {
            return [0 => 0, 1 => 1, 2 => 2][$raw] ?? null;
        }
        if (is_string($raw)) {
            return match (strtolower($raw)) {
                'off'  => 0,
                'on'   => 1,
                'auto' => 2,
                default => null,
            };
        }
        return null;
    }

    private function irModeIntToString(int $mode): ?string
    {
        return [0 => 'Off', 1 => 'On', 2 => 'Auto'][$mode] ?? null;
    }

    // ---------------------------
    // E-Mail (V20 / Legacy)
    // ---------------------------


    private function IntervalSecondsToString(int $sec): ?string
    {
        return [
            30   => '30 Seconds',
            60   => '1 Minute',
            300  => '5 Minutes',
            600  => '10 Minutes',
            1800 => '30 Minutes',
        ][$sec] ?? null;
    }

    private function IntervalStringToSeconds(string $s): ?int
    {
        return [
            '30 Seconds' => 30,
            '1 Minute'   => 60,
            '5 Minutes'  => 300,
            '10 Minutes' => 600,
            '30 Minutes' => 1800,
        ][trim($s)] ?? null;
    }
}
