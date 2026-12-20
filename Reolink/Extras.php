<?php

trait ReolinkExtras
{
    // Stable IDs, independent of translation, order and firmware.
    private const OPTIONS = [
        'EnableApiIR'=>['IR-Beleuchtung','Nachtsicht steuern','Schaltet die Infrarotbeleuchtung je nach Modell aus, ein oder auf Automatik.'],
        'EnableApiWhiteLed'=>['Scheinwerfer','Weisslicht und Helligkeit','Schaltet das Licht und stellt Helligkeit und Betriebsart ein.'],
        'EnableApiEmail'=>['E-Mail','Alarmmeldungen per E-Mail','Benötigt ein eingerichtetes E-Mail-Konto auf der Kamera oder dem Rekorder.'],
        'EnableApiPush'=>['App-Push','Benachrichtigungen der Reolink-App','Die App-Benachrichtigung ist unabhängig vom Ereignisempfang in Symcon.'],
        'EnableApiFTP'=>['FTP','Uploads der Kamera schalten','Der Zielserver und der Zeitplan werden in Reolink eingerichtet.'],
        'EnableApiSensitivity'=>['Empfindlichkeit','Bewegung und KI einstellen','Regelt die Empfindlichkeit für Bewegung und unterstützte Objektarten.'],
        'EnableApiSiren'=>['Sirene','Alarmton aktivieren oder abspielen','Automatischen Alarmton konfigurieren oder die Sirene manuell auslösen.'],
        'EnableApiRecord'=>['Aufzeichnung','Aufnahme nach Zeitplan','Schaltet die in Reolink konfigurierte Aufzeichnung für Kamera oder Kanal.'],
        'EnableApiAutoTracking'=>['Auto-Tracking','Objekten automatisch folgen','Verfolgung und verfügbare Objektarten bei kompatiblen Kameras.'],
        'EnableApiPTZ'=>['PTZ und Zoom','Kamera bewegen und ausrichten','Schwenken, Neigen, Zoom und gespeicherte Positionen der Kamera.'],
        'EnableFirmwareVariables'=>['Firmware','Versionsinformationen anzeigen','Bei einem NVR beziehen sich diese Angaben auf den Rekorder.'],
        'LedProgram'=>['Lichtprogramme','Weitere Scheinwerfermodi','Ohne Modusliste ist das aktuelle Lichtprogramm nur lesbar. Der bisherige LED-Schalter bleibt erhalten.'],
        'PushConfig'=>['Push-Status','App-Push am Gerät prüfen','Liest den geräteweiten Push-Status. Ändert weder Benachrichtigungen noch den Ereignisempfang.'],
        'ExtendedEvents'=>['Ereignisse','Bewegung, KI und Klingel abfragen','Verwendet GetEvents im Polling und als TCP-Rückfall. Bei fehlender Unterstützung bleibt GetAiState verfügbar.'],
        'ManualRec'=>['Manuelle Aufnahme','Auf Kamera oder NVR aufnehmen','Startet eine Aufnahme für bis zu zehn Minuten. Benötigt Gerätespeicher. Kein Video wird auf Symcon gespeichert.'],
        'Volume'=>['Lautsprecher','Lautstärke einstellen','Ändert die Kameralautstärke über die lokale HTTP-API, sofern unterstützt.'],
        'RecordAudio'=>['Tonaufnahme','Ton im Kamerastream','Schaltet die Audiospur des Encoders. Das kann auch Aufnahmen betreffen.'],
        'DayNight'=>['Tag und Nacht','Farbe, Schwarzweiss oder Auto','Regelt den Bildmodus unabhängig von der Infrarotbeleuchtung.'],
        'PowerLed'=>['Status-LED','Betriebsanzeige schalten','Regelt die Statusleuchte der Kamera. Der Türgong und die Tastenbeleuchtung bleiben unverändert.'],
        'Storage'=>['Speicher','SD-Karte oder Festplatten prüfen','Zeigt den Zustand und die Belegung pro Datenträger. Am NVR gilt dies für den gesamten Rekorder.'],
        'Wifi'=>['WLAN','Signalstärke des Geräts','Zeigt den vom Gerät gemeldeten Signalwert. Bei einem NVR bezieht er sich auf den Rekorder.'],
        'Battery'=>['Akku','Ladestand in Prozent','Nur verfügbar, wenn das Gerät Batteriedaten über die API bereitstellt.'],
        'ChannelInfo'=>['NVR-Kamera','Modell, Hardware und Firmware','Fragt die Daten der angeschlossenen Kamera über den gewählten NVR-Kanal ab.'],
        'Guard'=>['PTZ-Rückkehr','Zur Ruheposition zurückkehren','Aktiviert die automatische Rückkehr zu einer in Reolink gespeicherten Position. Die Position wird nicht überschrieben.'],
        'LocalVideo'=>['Video aufzeichnen','Livebild ansehen und Clips lokal speichern','Livebild direkt über Symcon. Start und Stopp speichern einen WebM-Clip ohne Ton im gewählten Ordner oder als Browser-Download.']
    ];

    private const EXTRA_POSITIONS = [
        'LedProgram'=>204, 'DayNight'=>205, 'PowerLed'=>206, 'PushConfig'=>215,
        'Guard'=>235, 'Volume'=>242, 'ManualRec'=>251, 'RecordAudio'=>253,
        'Storage'=>260, 'Wifi'=>261, 'Battery'=>262, 'ChannelInfo'=>263
    ];

    // Read command, result node, field, write command, variable type.
    private const EXTRA = [
        'LedProgram'=>['GetWhiteLed','WhiteLed','mode','SetWhiteLed','program'],
        'PushConfig'=>['GetPushCfg','PushCfg','enable',null,'bool'],
        'ManualRec'=>['GetManualRec','Rec','enable','SetManualRec','bool'],
        'Volume'=>['GetAudioCfg','AudioCfg','volume','SetAudioCfg','percent'],
        'RecordAudio'=>['GetEnc','Enc','audio','SetEnc','bool'],
        'DayNight'=>['GetIsp','Isp','dayNight','SetIsp','day'],
        'PowerLed'=>['GetPowerLed','PowerLed','state','SetPowerLed','led'],
        'Storage'=>['GetHddInfo','HddInfo','',null,'text'],
        'Wifi'=>['GetWifiSignal','','wifiSignal',null,'signal'],
        'Battery'=>['GetBatteryInfo','Battery','batteryPercent',null,'percent'],
        'ChannelInfo'=>['GetChnTypeInfo','','typeInfo',null,'text'],
        'Guard'=>['GetPtzGuard','PtzGuard','benable','SetPtzGuard','bool']
    ];
    private const ENUMS = [
        'program'=>[0=>'Aus',1=>'Auto',2=>'Nachts an',3=>'Zeitplan',4=>'Auto adaptiv',5=>'Adaptiv'],
        'day'=>['Auto'=>'Auto','Color'=>'Farbe','Black&White'=>'Schwarzweiss'],
        'led'=>['Off'=>'Auto','On'=>'Nachts an','KeepOff'=>'Aus','KeepOn'=>'An','Always'=>'Immer an'],
    ];

    // Keep the 3.2 property defaults intact. Remember the origin before creating any children.
    private function usesLegacyApiDefaults(): bool
    {
        $mode = $this->ReadAttributeString('ApiDefaults');
        if ($mode !== '') return $mode === 'legacy';
        if ($this->ReadAttributeString('ManagedOptions') !== '{}' || $this->ReadAttributeString('ConnectionHash') !== '') return true;
        if (@$this->GetIDForIdent('StreamURL') || @$this->GetIDForIdent('ApiOnline')) return true;
        // A disabled beta instance may have a saved address but no children yet.
        return !$this->ReadPropertyBoolean('InstanceStatus') && trim($this->ReadPropertyString('CameraIP')) !== ''
            && $this->ReadPropertyString('DiscoveryInfo') === '';
    }

    private function selected(string $key): bool
    {
        if ($key === 'ChannelInfo' && !$this->ReadPropertyBoolean('ExperimentalNvr')) return false;
        $rows = json_decode($this->ReadPropertyString('ApiSelection'), true);
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (($row['option'] ?? null) === $key && is_bool($row['active'] ?? null)) return $row['active'];
        }
        return str_starts_with($key, 'Enable') && $this->usesLegacyApiDefaults() && $this->ReadPropertyBoolean($key);
    }

    private function selectionColumns(bool $technical): array
    {
        $columns = [
            ['name'=>'option','caption'=>'ID','width'=>'0px','visible'=>false,'save'=>true],
            ['name'=>'active','caption'=>'Aktiv','width'=>'65px','edit'=>['type'=>'CheckBox'],'save'=>true],
            ['name'=>'feature','caption'=>'Funktion','width'=>'200px','save'=>false,
                'onClick'=>'IPS_RequestAction($id, "ApiHelp", $ApiSelection["option"]);'],
            ['name'=>'summary','caption'=>'Beschreibung','width'=>'auto','save'=>false],
            ['name'=>'status','caption'=>'Erkennung','width'=>'195px','save'=>false]
        ];
        foreach (['version'=>['Variante',145], 'readCmd'=>['Lesen',240],
            'writeCmd'=>['Schreiben',310], 'interval'=>['Zielintervall',120]] as $key=>[$label,$width]) {
            $columns[] = ['name'=>$key,'caption'=>$label,'width'=>$width.'px','visible'=>$technical,'save'=>false];
        }
        return $columns;
    }

    private function selectionForm(): array
    {
        $rows = $this->selectionRows();
        foreach ($rows as $key=>$_) unset($rows[$key]['details']);
        return ['type'=>'List','name'=>'ApiSelection','rowCount'=>10,'add'=>false,'delete'=>false,
            'loadValuesFromConfiguration'=>false,
            'columns'=>$this->selectionColumns(false), 'values'=>array_values($rows)];
    }

    private function selectionRows(): array
    {
        $ability = $this->apiGetAbilityCached(true);
        $seen = json_decode($this->ReadAttributeString('ApiCache'), true) ?: [];
        $extra = json_decode($this->GetBuffer('ExtraSeen'), true) ?: [];
        $errors = json_decode($this->GetBuffer('FeatureErrors'), true) ?: [];
        $nvr = $this->ReadPropertyBoolean('ExperimentalNvr');
        $parts = [];
        foreach ($this->featureDefinitions() as $domain=>$def) {
            $key = $def['prop'] ?? 'EnableApiPTZ';
            $versioned = !empty($def['versioned']);
            $version = $versioned ? $this->apiVersionGet($domain) : null;
            $variant = $versioned ? match ($version) {
                'v20'=>'V20', 'legacy'=>'Legacy', default=>'Unbestimmt'
            } : 'Standard';
            $read = $this->resolveApiCommand($def, 'get', $version);
            $write = $this->resolveApiCommand($def, 'set', $version);
            $confirmed = $versioned ? $version !== null : ($seen[$read] ?? 0) > time()-86400;
            $reported = $this->apiAbilitySupportsDomain($domain === 'presets' ? 'ptz' : $domain, $ability);
            $status = $confirmed ? 'Bestätigt' : ($reported ? 'Gemeldet' : 'Noch nicht geprüft');
            if ($read && isset($errors[$read])) $status = $errors[$read];
            if (!$read && isset($errors[$def['getV20']], $errors[$def['getLegacy']])) {
                $status = $errors[$def['getV20']] === 'Nicht unterstützt' && $errors[$def['getLegacy']] === 'Nicht unterstützt'
                    ? 'Nicht unterstützt' : 'Abfrage fehlgeschlagen';
            }
            if (!$confirmed && in_array($domain,['presets','zoom'],true)) {
                $cap = $domain === 'zoom' ? 'ptzCtrl' : 'ptzPreset';
                if (in_array($ability['abilityChn'][$this->channel()][$cap]['ver'] ?? null,[0,'0'],true)) $status = 'Nicht unterstützt';
            }
            if ($this->definitionBlocked($def)) $status = 'Nicht unterstützt';
            $parts[$key][] = [$variant,$read,$write,$status,$def['label']];
        }
        foreach (self::EXTRA as $key=>[$cmd,,,$write]) {
            $variant = 'Standard';
            if ($key === 'PushConfig' && $this->usePushFallback() && $this->GetBuffer('PushCfgSource') !== '') {
                $cmd = 'GetPushV20';
                $variant = 'V20 (Ersatz)';
                $extra[$key] = $this->GetBuffer('PushCfgSource') === 'GetPushV20';
            }
            $status = $errors[$cmd] ?? (isset($extra[$key])
                ? ($extra[$key] ? 'Bestätigt' : 'Daten fehlen') : 'Noch nicht geprüft');
            if ($key === 'LedProgram' && $status === 'Bestätigt' && $this->GetBuffer('LedReadOnly') === '1') {
                $status = 'Nur lesbar';
                $write = null;
            }
            if ($this->readBlocked($this->extraRequest($key))) $status = 'Nicht unterstützt';
            $parts[$key][] = [$variant,$cmd,$write,$status,self::OPTIONS[$key][0]];
        }
        $parts['EnableFirmwareVariables'][] = ['Standard','GetDevInfo',null,
            $errors['GetDevInfo'] ?? (($seen['GetDevInfo'] ?? 0) > time()-86400 ? 'Bestätigt' : 'Noch nicht geprüft'),'Geräteinfo'];
        $tcpActive = $this->tcpSubscriptionActive();
        $eventStatus = $errors['GetEvents'] ?? (isset($extra['ExtendedEvents'])
            ? ($extra['ExtendedEvents'] ? 'Bestätigt' : 'Daten fehlen') : 'Noch nicht geprüft');
        if ($this->commandBlocked('GetEvents')) $eventStatus = 'Nicht unterstützt';
        $parts['ExtendedEvents'][] = ['Standard','GetEvents / GetAiState',null,
            $tcpActive ? 'TCP-Push aktiv' : $eventStatus,'Ereignisse'];
        $parts['LocalVideo'][] = ['Lokal','Stream / Snap',null,'Lokale Funktion','Video'];
        $intervals = [];
        foreach (self::API_POLL_MAP as $task=>$cfg) $intervals[$cfg['property']] = $this->pollInterval($task).' s';
        $rows = [];
        foreach (self::OPTIONS as $key=>[$name,$summary]) {
            if (($key === 'ChannelInfo' && !$nvr) || ($key === 'ExtendedEvents' && $nvr)) continue;
            $entries = $parts[$key];
            $states = array_unique(array_column($entries,3));
            $status = count($states) === 1 ? reset($states)
                : (in_array('Bestätigt',$states,true) ? 'Teilweise bestätigt'
                : (in_array('Gemeldet',$states,true) ? 'Gemeldet' : 'Teilweise geprüft'));
            $join = static fn(int $index) => implode(' / ',array_unique(array_filter(array_column($entries,$index)))) ?: '–';
            $details = [];
            foreach ($entries as [, $read, $write, $state, $label]) {
                $details[] = implode(' · ',array_filter([$label,$state,$read,$write]));
            }
            $write = $join(2);
            if ($key === 'EnableApiPTZ') $write .= ' / PtzCtrl';
            if ($key === 'EnableApiSiren') $write = ($write === '–' ? '' : $write.' / ') . 'AudioAlarmPlay';
            $interval = match ($key) {
                'EnableFirmwareVariables'=>'10 min / 24 h',
                'ExtendedEvents'=>$tcpActive ? 'Bei TCP-Ausfall' : 'Bei Polling',
                'LocalVideo'=>'Bei Bedarf',
                default=>$intervals[$key] ?? $this->pollInterval($key).' s'
            };
            $active = $this->selected($key);
            $rows[$key] = ['option'=>$key,'active'=>$active,'feature'=>$name,'summary'=>$summary,'status'=>$status,
                'version'=>$join(0),'readCmd'=>$join(1),'writeCmd'=>$write,'interval'=>$active && $status !== 'Nicht unterstützt' ? $interval : '–',
                'details'=>implode(' | ',$details)];
        }
        return $rows;
    }

    private function restartForm(): array
    {
        return ['type'=>'ExpansionPanel','caption'=>'Kamera-Neustart','items'=>[
            ['type'=>'Button','caption'=>'Kamera jetzt neu starten',
                'confirm'=>'Die Kamera an der gespeicherten Adresse neu starten? Livebild und Aufnahmen werden unterbrochen.',
                'onClick'=>'IPS_RequestAction($id, "RebootCamera", true);'],
            ['type'=>'Label','name'=>'RebootResult','caption'=>$this->restartState()['message'] ?? ''],
            ['type'=>'Select','name'=>'RebootSchedule','caption'=>'Automatischer Neustart','options'=>[
                ['caption'=>'Aus','value'=>'off'], ['caption'=>'Täglich','value'=>'daily'],
                ['caption'=>'Wöchentlich am Montag','value'=>'weekly'],
                ['caption'=>'Monatlich am 1.','value'=>'monthly']
            ]],
            ['type'=>'Select','name'=>'RebootHour','caption'=>'Uhrzeit (Symcon)',
                'options'=>array_map(static fn($h)=>['caption'=>sprintf('%02d:00',$h),'value'=>$h],range(0,23))]
        ]];
    }

    public function CheckCameraRestart(): void
    {
        $result = $this->cameraRestart(false, time());
        if ($result !== '') {
            $this->dbg('REBOOT', $result);
            $this->UpdateFormField('RebootResult','caption',$result);
        }
    }

    private function restartDue(int $now): bool
    {
        if ((int)date('G',$now) !== $this->ReadPropertyInteger('RebootHour') || date('i',$now) !== '00') return false;
        return match ($this->ReadPropertyString('RebootSchedule')) {
            'daily' => true,
            'weekly' => date('N',$now) === '1',
            'monthly' => date('j',$now) === '1',
            default => false
        };
    }

    private function directCameraInfo(array $device): bool
    {
        $known = false;
        foreach (['type','exactType'] as $field) {
            $type = $device[$field] ?? '';
            if ($type === '') continue;
            if (!is_string($type) || !in_array(strtoupper(trim($type)), ['IPC','WIFI_SOLO_IPC'], true)) return false;
            $known = true;
        }
        $model = $device['model'] ?? '';
        return $known && is_string($model) && !preg_match('/^(?:Reolink[ _-]*)?(?:RLN|NVS|RP[ _-]*PN|DVR|NVR|Home[ _-]*Hub)/i',trim($model));
    }

    private function restartState(): array
    {
        $state = json_decode($this->ReadAttributeString('RestartMonitor'), true);
        return ($state['host'] ?? null) === $this->ReadPropertyString('CameraIP')
            && !$this->ReadPropertyBoolean('ExperimentalNvr') ? $state : [];
    }

    private function restartPending(): bool
    {
        return !empty($this->restartState()['pending']);
    }

    // Reuse the locked API timer. Never send credentials while the web service is down.
    private function monitorRestart(int $now): bool
    {
        $state = $this->restartState();
        if (empty($state['pending'])) return false;
        $elapsed = $now - $state['start'];
        $timeout = $elapsed >= 300 || $elapsed < 0;
        if ($timeout) {
            $state['pending'] = false;
            $state['message'] = 'Erreichbarkeit 5 Minuten nach dem Kamera-Neustart nicht bestätigt. Bitte Kamera prüfen.';
        } else {
            $ch = curl_init($this->apiBase().'/api.cgi');
            $verify = $this->ReadPropertyBoolean('VerifyTLS');
            curl_setopt_array($ch, [
                CURLOPT_NOBODY=>true, CURLOPT_RETURNTRANSFER=>true, CURLOPT_FOLLOWLOCATION=>false,
                CURLOPT_PROXY=>'', CURLOPT_CONNECTTIMEOUT_MS=>1000, CURLOPT_TIMEOUT_MS=>1000,
                CURLOPT_SSL_VERIFYPEER=>$verify, CURLOPT_SSL_VERIFYHOST=>$verify ? 2 : 0
            ]);
            curl_exec($ch);
            $available = curl_errno($ch) === 0 && curl_getinfo($ch,CURLINFO_RESPONSE_CODE) >= 200;
            curl_close($ch);
            $this->checkTimerGeneration();
            if (!$available) {
                $state['offline'] = true;
                // The restart probe checks the web server, not the authenticated API.
                $this->SetValueIfChanged('KameraOnline',false);
            } elseif ($state['offline'] || $elapsed >= 20) {
                $answer = $this->apiCall([['cmd'=>'GetDevInfo']], 'REBOOT-PROBE', true);
                $dev = $answer[0]['value']['DevInfo'] ?? null;
                if (is_array($dev) && $this->directCameraInfo($dev)) {
                    $state['pending'] = false;
                    $at = time();
                    $state['message'] = $state['offline']
                        ? sprintf('Wieder erreichbar am %s nach %d Sekunden.',date('d.m.Y H:i:s',$at),$at-$state['start'])
                        : sprintf('API erreichbar am %s nach %d Sekunden. Keine Unterbrechung gemessen.',date('d.m.Y H:i:s',$at),$at-$state['start']);
                }
            }
            if ($state['pending']) $state['message'] = 'Bitte warten, bis die Kamera wieder erreichbar ist … ('.$elapsed.' s)';
        }
        $this->checkTimerGeneration();
        $current = $this->restartState();
        if (!empty($current['pending']) && $current['start'] === $state['start']) {
            $this->WriteAttributeString('RestartMonitor',json_encode($state));
            $this->UpdateFormField('RebootResult','caption',$state['message']);
            if (!$state['pending']) {
                $this->LogMessage($state['message'], $timeout ? KL_WARNING : KL_MESSAGE);
                $this->dbg('REBOOT',$state['message']);
                if (!$timeout) $this->SetValueIfChanged('KameraOnline', true);
                $this->resetPollSchedule();
                $this->SetBuffer('PushStart', (string)microtime(true));
            }
        }
        return $state['pending'];
    }

    private function cameraRestart(bool $manual, int $now): string
    {
        if (!$this->isActive() || $this->ReadPropertyBoolean('ExperimentalNvr')) return 'Nur für aktive Direktkameras verfügbar.';
        if (!$manual && !$this->restartDue($now)) return '';
        $lock = 'REOCAM_Restart_' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($lock, 0)) return 'Neustart wird bereits geprüft.';
        try {
            $state = $this->restartState();
            if (!empty($state['pending']) && $now >= $state['start'] && $now - $state['start'] < 300) {
                return $manual ? $state['message'] : '';
            }
            $last = $this->ReadAttributeInteger('LastRebootAttempt');
            if ($now - $last < 120 || (!$manual && date('Y-m-d',$last) === date('Y-m-d',$now))) {
                return $manual ? 'Bitte zwei Minuten bis zum nächsten Versuch warten.' : '';
            }
            // Reboot affects the whole host. Require a fresh positive camera identification.
            $host = $this->ReadPropertyString('CameraIP');
            $reply = $this->apiCall([['cmd'=>'GetDevInfo']], 'REBOOT', true);
            $device = $reply[0]['value']['DevInfo'] ?? [];
            if (!is_array($device) || !$device) return 'Gerätedaten nicht abrufbar. Neustart abgebrochen.';
            if (!$this->directCameraInfo($device) || $this->ReadPropertyBoolean('ExperimentalNvr')
                || $this->ReadPropertyString('CameraIP') !== $host) {
                $this->dbg('REBOOT','Gerätetyp nicht bestätigt',array_intersect_key($device,array_flip(['type','exactType','model'])));
                return 'Keine Direktkamera bestätigt. Neustart abgebrochen.';
            }
            $this->WriteAttributeInteger('LastRebootAttempt', $now);
            $reply = $this->apiCall([['cmd'=>'Reboot']], 'REBOOT', true);
            if (($reply[0]['value']['rspCode'] ?? null) !== 200) return 'Neustart nicht bestätigt. Verbindung und Rechte prüfen.';
            $this->invalidateToken($this->ReadAttributeString('ApiToken'));
            $message = 'Neustart bestätigt. Bitte warten, bis die Kamera wieder erreichbar ist …';
            $this->WriteAttributeString('RestartMonitor',json_encode([
                'host'=>$host,'start'=>time(),'pending'=>true,'offline'=>false,'message'=>$message
            ]));
            $this->SetTimerInterval('TokenRenewalTimer', 0);
            $this->resetSession();
            foreach (['Receiver','SocketMiss','HandshakeTimeouts','PushFallback','NextPoll'] as $key) $this->SetBuffer($key, '');
            $this->LogMessage($manual ? 'Manueller Kamera-Neustart gestartet.' : 'Geplanter Kamera-Neustart gestartet.', KL_MESSAGE);
            return $message;
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }

    private function registerExtraVariable(string $key, array $modes = []): void
    {
        $type = self::EXTRA[$key][4];
        $host = in_array($key, ['Storage','Wifi','PushConfig'], true);
        $name = self::OPTIONS[$key][0];
        if ($host && $this->ReadPropertyBoolean('ExperimentalNvr')) $name = 'NVR · ' . $name;
        if ($key === 'Wifi') $name .= ' · Signalwert';
        if ($key === 'ChannelInfo') $name .= ' · Gerätedaten';
        if ($type === 'bool') $this->RegisterVariableBoolean($key,$name,'~Switch',self::EXTRA_POSITIONS[$key]);
        elseif ($type === 'text') $this->RegisterVariableString($key,$name,'',self::EXTRA_POSITIONS[$key]);
        else {
            $profile = $type === 'percent' ? '~Intensity.100' : '';
            if (isset(self::ENUMS[$type])) {
                $profile = 'REOCAM.' . $key;
                if ($modes) $profile .= '.' . implode('', $modes);
                if (!IPS_VariableProfileExists($profile)) {
                    IPS_CreateVariableProfile($profile,1);
                    foreach (array_values(self::ENUMS[$type]) as $i=>$label) {
                        if ($modes && !in_array($i,$modes,true)) continue;
                        IPS_SetVariableProfileAssociation($profile,$i,$label,'',-1);
                    }
                }
            }
            $this->RegisterVariableInteger($key,$name,$profile,self::EXTRA_POSITIONS[$key]);
        }
    }

    private function configureExtras(array $disabled): void
    {
        $this->resetPollSchedule();
        $this->SetBuffer('EventsRetry','0');
        $this->SetBuffer('ChannelDetails','');
        foreach (self::EXTRA as $key=>$def) {
            if ($this->selected($key)) {
                // Existing variables keep their value and confirmed action across unrelated changes.
                if (!@$this->GetIDForIdent($key)) {
                    $this->registerExtraVariable($key);
                    if ($def[3] !== null) $this->DisableAction($key);
                }
            } elseif (isset($disabled[$key])) {
                $this->UnregisterVariableIfExists($key);
            }
        }
        if ($this->selected('LocalVideo')) {
            $this->RegisterVariableString('LocalVideo','Video aufzeichnen','~HTMLBox',252);
        } elseif (isset($disabled['LocalVideo'])) {
            $this->WriteAttributeString('VideoReadKey', '');
            $this->UnregisterVariableIfExists('LocalVideo');
        }
    }

    private function prepareLocalVideo(): void
    {
        $key = $this->ReadAttributeString('VideoReadKey');
        if ($key === '') {
            $key = bin2hex(random_bytes(32));
            $this->WriteAttributeString('VideoReadKey', $key);
        }
        $this->SetValueIfChanged('LocalVideo', strtr(file_get_contents(__DIR__ . '/LocalVideo.html'), [
            '__MEDIA_ID__' => (string)(int)$this->GetIDForIdent('StreamURL'),
            '__INSTANCE_ID__' => (string)(int)$this->InstanceID,
            '__VIDEO_KEY__' => $key
        ]));
    }

    private function allowVideoFrame(string $method, string $provided): bool
    {
        $key = $this->ReadAttributeString('VideoReadKey');
        return $method === 'POST' && $key !== '' && hash_equals($key, $provided) && $this->selected('LocalVideo');
    }

    private function serveVideoFrame(string $key): void
    {
        header('Cache-Control: private, no-store');
        if (!$this->allowVideoFrame($_SERVER['REQUEST_METHOD'] ?? '', $key)) {
            $this->debugState('VIDEO', 'frame', 'Leseschlüssel ungültig oder Video deaktiviert');
            header('HTTP/1.1 403 Forbidden');
            return;
        }
        // Sandboxed HTML boxes have an opaque origin. Only authenticated, cookie-free frame reads.
        if (($_SERVER['HTTP_ORIGIN'] ?? '') === 'null' && isset($_GET['video'])) {
            header('Access-Control-Allow-Origin: *');
        }
        $lock = 'REOCAM_Video_' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($lock, 0)) {
            header('HTTP/1.1 429 Too Many Requests');
            return;
        }
        try {
            $frame = $this->fetchSnapshot(true);
            if ($frame === null) {
                $this->debugState('VIDEO', 'frame', 'Kamera liefert kein JPEG für die Vorschau');
                header('HTTP/1.1 502 Bad Gateway');
                return;
            }
            $this->debugState('VIDEO', 'frame', 'Vorschau über Symcon aktiv');
            header('Content-Type: image/jpeg');
            echo $frame;
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }

    // Share the five-second API timer and its lock. At most one optional read per tick.
    private function storageSummary(array $drives): ?string
    {
        if (isset($drives['capacity'])) $drives = [$drives];
        $lines = [];
        foreach ($drives as $drive) {
            if (!is_array($drive)) continue;
            $size = $drive['size'] ?? null;
            $capacity = $drive['capacity'] ?? null;
            $state = [];
            if (isset($drive['mount'])) $state[] = $drive['mount'] == 1 ? 'eingebunden' : 'nicht eingebunden';
            if (isset($drive['format']) && $drive['format'] != 1) $state[] = 'Format prüfen';
            if (is_numeric($capacity) && $capacity > 0 && is_numeric($size) && $size >= 0 && $size <= $capacity) {
                $state[] = round(100 * (1 - $size / $capacity), 1) . ' % belegt';
            }
            if ($state) $lines[] = 'Speicher ' . (count($lines)+1) . ' · ' . implode(', ', $state);
        }
        return $lines ? implode(' | ', $lines) : null;
    }

    private function extraValue(string $key, array $node): mixed
    {
        [,,$field,,$type] = self::EXTRA[$key];
        if ($key === 'Storage') return $this->storageSummary($node);
        if ($key === 'ChannelInfo') {
            $parts = [];
            foreach (['typeInfo'=>'Modell','boardInfo'=>'HW','firmVer'=>'Firmware'] as $k=>$label) {
                if (is_string($node[$k] ?? null) && trim($node[$k]) !== '') $parts[] = $label . ' ' . trim(strip_tags($node[$k]));
            }
            return $parts ? implode(' · ',$parts) : null;
        }
        $raw = $node[$field] ?? null;
        if ($type === 'program') return $this->ledMode($raw);
        if (isset(self::ENUMS[$type])) {
            $index = array_search($raw, array_keys(self::ENUMS[$type]), true);
            return $index === false ? null : $index;
        }
        if ($type === 'bool' && is_bool($raw)) return $raw;
        if (filter_var($raw,FILTER_VALIDATE_INT) === false) return null;
        $v = (int)$raw;
        return match ($type) {
            'bool'=>($v === 0 || $v === 1 || ($key === 'ManualRec' && $v > 1)) ? (bool)$v : null,
            'percent'=>$v >= 0 && $v <= 100 ? $v : null,
            'signal'=>$v >= -120 && $v <= 100 ? $v : null,
            default=>null
        };
    }

    private function ledMode(mixed $value): ?int
    {
        if (!is_int($value) && !(is_string($value) && preg_match('/^[0-9]$/D', $value))) return null;
        return isset(self::ENUMS['program'][(int)$value]) ? (int)$value : null;
    }

    private function ledModes(mixed $range): array
    {
        if (!is_array($range)) return [];
        if (isset($range['min'], $range['max']) && is_int($range['min']) && is_int($range['max'])
            && $range['min'] >= 0 && $range['max'] <= 5 && $range['max'] >= $range['min']
            && ($range['step'] ?? 1) === 1) {
            $range = range($range['min'], $range['max']);
        }
        if (!array_is_list($range)) return [];
        $modes = [];
        foreach ($range as $raw) {
            $mode = $this->ledMode($raw);
            if ($mode !== null) $modes[$mode] = true;
        }
        return array_keys(array_intersect_key(self::ENUMS['program'], $modes));
    }

    private function usePushFallback(): bool
    {
        return !$this->ReadPropertyBoolean('ExperimentalNvr')
            && ($this->commandBlocked('GetPushCfg') || (int)$this->GetBuffer('PushCfgRetry') > time())
            && !$this->commandBlocked('GetPushV20')
            && (!$this->selected('EnableApiPush') || $this->apiVersionGet('push') === 'v20');
    }

    private function extraRequest(string $key): array
    {
        if ($key === 'PushConfig' && $this->usePushFallback()) {
            return ['cmd'=>'GetPushV20','action'=>0,'param'=>['channel'=>$this->channel()]];
        }
        $cmd = self::EXTRA[$key][0];
        $host = in_array($key,['Storage','Wifi','PushConfig'],true);
        $param = $host ? (object)[] : ['channel'=>$this->channel()];
        return ['cmd'=>$cmd,'action'=>in_array($key,['PowerLed','LedProgram'],true) ? 1 : 0,'param'=>$param];
    }

    private function readExtra(string $key, ?array $result = null): ?array
    {
        [, $nodeName, , $write] = self::EXTRA[$key];
        $host = in_array($key,['Storage','Wifi','PushConfig'],true);
        $ownRead = $result === null;
        $result ??= $this->apiCall([$this->extraRequest($key)],'EXTRA',true);
        $data = $result[0]['value'] ?? null;
        $node = $nodeName === '' ? $data : ($data[$nodeName] ?? null);
        if ($key === 'PushConfig') {
            $cmd = $result[0]['cmd'] ?? ($this->usePushFallback() ? 'GetPushV20' : 'GetPushCfg');
            if ($cmd === 'GetPushV20' && $this->usePushFallback()) {
                // Never use scheduleEnable or a channel schedule as the device switch.
                $node = $data['Push'] ?? null;
            } elseif ($cmd !== 'GetPushCfg') {
                return null;
            } elseif (is_array($data) && !array_key_exists('PushCfg',$data)) {
                $node = $data['pushCfg'] ?? null;
                if ($node === null && !array_key_exists('channel',$data) && array_key_exists('enable',$data)) {
                    $node = ['enable'=>$data['enable']];
                }
            }
            $lastSource = $this->GetBuffer('PushCfgSource');
            if (!is_array($node) || !in_array($node['enable'] ?? null,[0,1,'0','1',false,true],true)) {
                $this->SetBuffer('PushCfgSource', $cmd === 'GetPushV20' ? 'missing' : '');
                if ($cmd === 'GetPushCfg' && !$this->ReadPropertyBoolean('ExperimentalNvr') && isset($result[0])) {
                    $this->SetBuffer('PushCfgRetry', (string)(time()+300));
                }
                $this->debugState('API','push-field',"$cmd – geräteweiter Push-Schalter fehlt");
                return null;
            }
            if ($cmd === 'GetPushV20') {
                if ($lastSource !== $cmd) $this->dbg('API','Push-Status – V20-Rückfall erfolgreich · GetPushV20 liefert den Hauptschalter');
                $this->SetBuffer('PushCfgSource', $cmd);
            } else {
                $this->SetBuffer('PushCfgSource','');
                $this->SetBuffer('PushCfgRetry','');
            }
            $node = ['enable'=>$node['enable']];
        }
        if (!is_array($node)) return null;
        if ($write && $this->ReadPropertyBoolean('ExperimentalNvr') && !isset($node['channel']) && !isset($data['channel'])) return null;
        if (!$host && isset($node['channel']) && !in_array($node['channel'],[$this->channel(),(string)$this->channel()],true)) return null;
        $modes = [];
        if ($key === 'LedProgram') {
            if ($ownRead && $this->selected('EnableApiWhiteLed')) $this->apiUpdateMappedFeature('whiteLed', 'LED', $node);
            $mode = $this->ledMode($node['mode'] ?? null);
            $range = $result[0]['range'] ?? [];
            $modes = $this->ledModes($range['WhiteLed']['mode'] ?? $range['mode'] ?? null);
            if (count($modes) < 2 || !in_array($mode,$modes,true)) $modes = [];
            $node['_supported'] = $modes;
            $this->SetBuffer('LedReadOnly', $modes ? '' : '1');
            if (!$modes) {
                if ($mode === null && ($id = @$this->GetIDForIdent($key)) && IPS_GetVariable($id)['VariableAction'] === $this->InstanceID) {
                    $this->DisableAction($key);
                }
                $this->debugState('API','led-modes',$mode === null ? 'GetWhiteLed – gültiger Modus fehlt'
                    : 'GetWhiteLed – Modus lesbar, keine passende Modusliste');
            }
        }
        $value = $this->extraValue($key,$node);
        if ($value === null) return null;
        if ($key === 'ChannelInfo') {
            $this->detectDoorbell($node['typeInfo'] ?? '');
            $this->SetBuffer('ChannelDetails',json_encode(['channel'=>$this->channel(),'ip'=>$this->ReadPropertyString('CameraIP'),
                'model'=>is_string($node['typeInfo'] ?? null) ? trim(strip_tags($node['typeInfo'])) : '']));
        }
        // A response from an earlier selection must never recreate a removed variable.
        if (!$this->selected($key) || !@$this->GetIDForIdent($key)) return null;
        if ($key === 'LedProgram') $this->registerExtraVariable($key, $modes ?: [$value]);
        if ($write !== null) {
            $canWrite = ($key !== 'Guard' || ($node['bexistPos'] ?? 0) == 1)
                && ($key !== 'LedProgram' || count($modes) > 1);
            $enabled = IPS_GetVariable($this->GetIDForIdent($key))['VariableAction'] === $this->InstanceID;
            if ($canWrite && !$enabled) $this->EnableAction($key);
            if (!$canWrite && $enabled) $this->DisableAction($key);
        }
        $this->SetValueIfChanged($key,$value);
        return $node;
    }

    private function writeExtra(string $key, mixed $value): bool
    {
        if (!$this->isActive() || !$this->selected($key)) return false;
        [, $nodeName,$field,$cmd,$type] = self::EXTRA[$key];
        if (!$cmd) return false;
        if ($type === 'bool') {
            if (!in_array($value,[true,false,0,1],true)) return false;
            $value = (bool)$value;
            $raw = (int)$value;
        } elseif (isset(self::ENUMS[$type])) {
            if (!is_int($value)) return false;
            $raw = array_keys(self::ENUMS[$type])[$value] ?? null;
            if ($raw === null) return false;
        } else {
            if (!is_int($value) || $value < 0 || $value > 100) return false;
            $raw = $value;
        }
        $lock = 'REOCAM_' . $this->InstanceID . '_Exec';
        if (!IPS_SemaphoreEnter($lock,2000)) return false;
        try {
            $current = $this->readExtra($key);
            if (!$current || ($key === 'Guard' && ($current['bexistPos'] ?? 0) != 1)) return false;
            if ($key === 'LedProgram' && !in_array($raw,$current['_supported'],true)) return false;
            if ($this->extraValue($key,$current) === $value) return true;
            // Some firmwares expect the complete encoder or ISP configuration.
            $payload = in_array($key,['RecordAudio','DayNight'],true) ? $current : [];
            $payload['channel'] = $this->channel();
            $payload[$field] = $raw;
            if ($key === 'ManualRec' && $value) $payload['duration'] = 600;
            if ($key === 'Guard') $payload['cmdStr'] = 'setPos';
            $result = $this->apiCall([['cmd'=>$cmd,'action'=>0,'param'=>[$nodeName=>$payload]]],'EXTRA-SET');
            if (!$result) return false;
            $after = $this->readExtra($key);
            return $after !== null && $this->extraValue($key,$after) === $value;
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }

    private function extendedEvents(bool &$hasMotion, bool &$hasVisitor): ?array
    {
        $nvr = $this->ReadPropertyBoolean('ExperimentalNvr');
        if ((!$nvr && !$this->selected('ExtendedEvents')) || time() < (int)$this->GetBuffer('EventsRetry')) return null;
        $response = $this->apiCall([['cmd'=>'GetEvents','action'=>0,'param'=>['channel'=>$this->channel()]]],'POLLING',true);
        $data = $response[0]['value'] ?? null;
        $ai = is_array($data['ai'] ?? null) ? $data['ai'] : [];
        $valid = false;
        foreach (['people','vehicle','dog_cat','other'] as $key) {
            if (in_array($ai[$key]['alarm_state'] ?? null,[0,1,'0','1',false,true],true)
                && ($ai[$key]['support'] ?? 1) == 1) $valid = true;
            else unset($ai[$key]);
        }
        if (!isset($data['md']['alarm_state']) && !isset($data['visitor']['alarm_state']) && !$valid) {
            $seen = json_decode($this->GetBuffer('ExtraSeen'),true) ?: [];
            $seen['ExtendedEvents'] = false;
            $this->SetBuffer('ExtraSeen',json_encode($seen));
            $this->SetBuffer('EventsRetry',(string)(time()+600));
            $this->debugState('POLLING','events','GetEvents nicht verfügbar. GetAiState wird verwendet.');
            return null;
        }
        $motion = ($data['md']['support'] ?? 1) == 1 ? ($data['md']['alarm_state'] ?? null) : null;
        if (!$nvr) $motion ??= $ai['other']['alarm_state'] ?? null;
        $hasMotion = in_array($motion,[0,1,'0','1',false,true],true);
        if ($hasMotion) $this->updateDetectionState('motion',(int)$motion,'POLLING');
        $visitor = $data['visitor']['alarm_state'] ?? null;
        if ($this->visitorEnabled() && ($data['visitor']['support'] ?? 1) == 1
            && in_array($visitor,[0,1,'0','1',false,true],true)) {
            $hasVisitor = true;
            $switch = @$this->GetIDForIdent('Push_Besucher');
            if (!$switch || GetValue($switch)) $this->updateDetectionState('visitor',(int)$visitor,'POLLING');
        }
        $seen = json_decode($this->GetBuffer('ExtraSeen'),true) ?: [];
        $seen['ExtendedEvents'] = true;
        $this->SetBuffer('ExtraSeen',json_encode($seen));
        return $valid && (!$nvr || isset($ai['people']) || isset($ai['vehicle']) || isset($ai['dog_cat'])) ? $ai : null;
    }
}
