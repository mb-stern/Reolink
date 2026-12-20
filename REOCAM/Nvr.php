<?php

trait ReolinkNvr
{
    private function cameraSession(string $token): string
    {
        return hash('sha256', $this->apiBase() . '|' . $token);
    }

    private function rememberCameraType(string $token, array $info): void
    {
        $confirmed = $this->directCameraInfo($info);
        $this->SetBuffer('DirectSession', $confirmed ? $this->cameraSession($token) : '');
        $warning = $confirmed ? '' :
            'Direktkamera nicht bestätigt. Schreibzugriffe gesperrt. Bei einem Rekorder den NVR-Kanal über Discovery einrichten.';
        if ($warning !== $this->GetBuffer('DirectWarning')) {
            $this->SetBuffer('DirectWarning', $warning);
            $this->UpdateFormField('DirectWarning', 'caption', $warning);
            $this->UpdateFormField('DirectWarning', 'visible', !$confirmed);
        }
    }

    private function cameraWriteAllowed(bool $nvr): bool
    {
        if ($nvr) {
            $status = $this->channelStatus($this->readNvrChannels());
            if ($status === 'online') {
                $this->UpdateFormField('NvrResult', 'caption', $this->debugChannel() . ' – online.');
                return true;
            }
            $message = $this->debugChannel() . ' – ' . $status . '. Kanaländerung gesperrt.';
            $this->UpdateFormField('NvrResult', 'caption', $message);
        } else {
            if ($this->GetBuffer('DirectSession') !== $this->cameraSession($this->ReadAttributeString('ApiToken'))) {
                $this->apiCall([['cmd'=>'GetDevInfo']], 'DEVICE-CHECK', true);
            }
            if ($this->GetBuffer('DirectSession') === $this->cameraSession($this->ReadAttributeString('ApiToken'))) return true;
            $message = $this->GetBuffer('DirectWarning') ?: 'Gerätetyp unbekannt. Schreibzugriff gesperrt.';
            $this->SetBuffer('DirectWarning', $message);
            $this->UpdateFormField('DirectWarning', 'caption', $message);
            $this->UpdateFormField('DirectWarning', 'visible', true);
        }
        $this->dbg('NVR', $message);
        return false;
    }

    // V20 uses separate master switches and per-channel scheduleEnable fields.
    private const NVR_SWITCHES = [
        'email'  => ['EmailNotify', 'NvrEmail', 'E-Mail', 300],
        'push'   => ['PushNotify', 'NvrPush', 'Push', 301],
        'ftp'    => ['FTPEnabled', 'NvrFTP', 'FTP', 302],
        'record' => ['RecEnabled', 'NvrRecord', 'Aufzeichnung', 303]
    ];

    private function recorderForm(): array
    {
        if (!$this->ReadPropertyBoolean('ExperimentalNvr')) return [];
        return [[
            'type' => 'ExpansionPanel', 'caption' => 'Rekorder · alle Kanäle',
            'items' => [
                ['type' => 'Label', 'caption' => 'Die Kameraschalter steuern nur den gewählten Kanal. Ein ausgeschalteter Hauptschalter kann alle Kanäle blockieren.'],
                ['type' => 'CheckBox', 'name' => 'EnableNvrWrites', 'caption' => 'Rekorderweite Änderungen über diese Instanz erlauben'],
                ['type' => 'Label', 'caption' => 'Gilt für NVR-Hauptschalter, E-Mail-Intervall und E-Mail-Inhalt. Nur in einer Instanz je Rekorder freigeben.'],

            ]
        ]];
    }

    private function registerRecorderSwitches(array $disabled = []): void
    {
        foreach (self::NVR_SWITCHES as $domain => [$local, $global, $title, $position]) {
            if (!$this->ReadPropertyBoolean('ExperimentalNvr') || !$this->selected(self::API_DEFS[$domain]['prop'])) {
                if (isset($disabled['ExperimentalNvr']) || isset($disabled[self::API_DEFS[$domain]['prop']])) {
                    $this->UnregisterVariableIfExists($global);
                }
                continue;
            }
            $this->RegisterVariableBoolean($global, 'NVR · ' . $title . ' (alle Kanäle)', '~Switch', $position);
            $this->DisableAction($global);
            IPS_SetHidden($this->GetIDForIdent($global), true);
        }
    }

    private function nvrChannelValue(string $domain, array $node): ?bool
    {
        $schedule = $node['schedule'] ?? null;
        if (!is_array($schedule) || !in_array($schedule['channel'] ?? null, [$this->channel(), (string)$this->channel()], true)) return null;
        $raw = match ($this->apiVersionGet($domain)) {
            'v20' => $domain === 'alarm' ? ($node['enable'] ?? null) : ($node['scheduleEnable'] ?? null),
            'legacy' => $schedule['enable'] ?? null,
            default => null
        };
        return in_array($raw, [0, 1, '0', '1', false, true], true) ? (bool)$raw : null;
    }

    private function setNvrControl(string $ident, bool $supported, bool $global): void
    {
        $id = @$this->GetIDForIdent($ident);
        if (!$id) return;
        $enabled = $supported && (!$global || $this->ReadPropertyBoolean('EnableNvrWrites'));
        $var = IPS_GetVariable($id);
        if (($var['VariableAction'] === $this->InstanceID) !== $enabled) {
            if ($enabled) $this->EnableAction($ident);
            else $this->DisableAction($ident);
        }
        if ($global && IPS_GetObject($id)['ObjectIsHidden'] !== !$supported) IPS_SetHidden($id, !$supported);
    }

    private function updateNvrSchedule(string $domain, array $node): void
    {
        $local = self::NVR_SWITCHES[$domain][0] ?? 'SirenEnabled';
        $state = $this->nvrChannelValue($domain, $node);
        $this->setNvrControl($local, $state !== null, false);
        if ($state !== null) $this->SetValueIfChanged($local, $state);
        if ($domain === 'alarm') return;

        $global = self::NVR_SWITCHES[$domain][1];
        $master = $this->apiVersionGet($domain) === 'v20' && in_array($node['enable'] ?? null, [0,1,'0','1',false,true], true);
        $this->setNvrControl($global, $master, true);
        if ($master) $this->SetValueIfChanged($global, (bool)$node['enable']);
        if ($domain === 'email') {
            foreach (['EmailInterval', 'EmailContent'] as $ident) {
                $cfg = self::API_READ_MAP['email'][$ident];
                $raw = $this->apiFirstMappedValue($node, $cfg);
                $value = $raw === null ? null : $this->apiConvertReadValue($raw, $cfg['type']);
                $this->setNvrControl($ident, $value !== null, true);
                if ($value !== null) $this->SetValueIfChanged($ident, $value);
            }
        }
    }

    private function writeNvrSchedule(string $domain, string $ident, mixed $value): bool
    {
        $scope = $ident === (self::NVR_SWITCHES[$domain][0] ?? 'SirenEnabled') ? $this->debugChannel() : 'Rekorderweit';
        $ok = $this->applyNvrSchedule($domain, $ident, $value);
        $this->dbg('NVR', "$scope – $ident – " . ($ok ? 'Änderung durch Rücklesen bestätigt' : 'Änderung nicht bestätigt'));
        return $ok;
    }

    private function applyNvrSchedule(string $domain, string $ident, mixed $value): bool
    {
        $local = self::NVR_SWITCHES[$domain][0] ?? 'SirenEnabled';
        $global = $ident !== $local;
        if (!$this->selected(self::API_DEFS[$domain]['prop'])) return false;
        if ($global && !$this->ReadPropertyBoolean('EnableNvrWrites')) {
            $this->dbg('NVR', 'Rekorderweite Änderung gesperrt');
            return false;
        }
        // Never derive a write from factory defaults or a cached value.
        $response = $this->apiFeatureGet($domain, 'NVR-CHECK');
        $name = self::API_DEFS[$domain]['node'];
        $node = $response[0]['value'][$name] ?? null;
        if (!is_array($node)) return false;
        $v20 = $this->apiVersionGet($domain) === 'v20';
        if (!$global) {
            if ($this->nvrChannelValue($domain, $node) === null) {
                $this->dbg('NVR', $this->debugChannel() . ' – kein eindeutiger Kanalwert, Schreibzugriff abgebrochen');
                return false;
            }
            $data = ['schedule' => ['channel' => $this->channel()]];
            if ($v20 && $domain === 'record') {
                // Preserve the recorder's channel settings, never send the master switch.
                $data = $node;
                unset($data['enable']);
                $data['schedule']['channel'] = $this->channel();
            }
            if (!$v20) $data['schedule']['enable'] = (int)(bool)$value;
            else $data[$domain === 'alarm' ? 'enable' : 'scheduleEnable'] = (int)(bool)$value;
        } elseif ($ident === (self::NVR_SWITCHES[$domain][1] ?? null) && $v20
            && in_array($node['enable'] ?? null, [0,1,'0','1',false,true], true)) {
            $data = ['enable' => (int)(bool)$value];
        } elseif ($domain === 'email') {
            $data = $this->emailSetting($node, $ident, (int)$value);
            if ($data === null) return false;
        } else {
            return false;
        }
        $def = self::API_DEFS[$domain];
        $cmd = $def[$v20 ? 'setV20' : 'setLegacy'];
        $result = $this->apiCall([['cmd' => $cmd, 'action' => $def['actionSet'], 'param' => [$name => $data]]],
            $global ? 'NVR-MASTER' : 'NVR-CHANNEL', false, $global,
            !$global && $v20 && $domain === 'record' ? $node : null);
        if ($result === null) return false;

        // A recorder can acknowledge a partial setting without applying it.
        // Never retry a channel change as a recorder-wide write.
        $after = $this->apiFeatureGet($domain, 'NVR-VERIFY')[0]['value'][$name] ?? null;
        if (!is_array($after)) {
            $this->dbg('NVR', "$cmd – Rücklesen fehlgeschlagen");
            return false;
        }
        $this->updateNvrSchedule($domain, $after);
        if (!$global) {
            if ($v20 && $domain !== 'alarm' && isset($node['enable'])
                && (string)($after['enable'] ?? '') !== (string)$node['enable']) {
                $this->dbg('NVR', "$cmd – Hauptschalter weicht nach Kanaländerung ab");
                return false;
            }
            return $this->nvrChannelValue($domain, $after) === (bool)$value;
        }
        if (isset($data['enable'])) {
            return in_array($after['enable'] ?? null, [0,1,'0','1',false,true], true)
                && (bool)$after['enable'] === (bool)$value;
        }
        $cfg = self::API_READ_MAP['email'][$ident];
        $actual = $this->apiFirstMappedValue($after, $cfg);
        return $actual !== null && $this->apiConvertReadValue($actual, $cfg['type']) === (int)$value;
    }

    private function nvrCommandAllowed(array $request, bool $global, ?array $recordSource = null): bool
    {
        $cmd = $request['cmd'] ?? '';
        if (str_starts_with($cmd, 'Get')) return !$global;
        $param = $request['param'] ?? [];
        if (!$param || !is_array($param)) return false;
        foreach (['email','push','ftp','record','alarm'] as $domain) {
            $def = self::API_DEFS[$domain];
            if ($cmd !== $def['setV20'] && $cmd !== $def['setLegacy']) continue;
            $node = $param[$def['node']] ?? null;
            if (!is_array($node) || count($param) !== 1) return false;
            if ($global) {
                if (!$this->ReadPropertyBoolean('EnableNvrWrites') || $domain === 'alarm') return false;
                if (array_keys($node) === ['enable']) return $cmd === $def['setV20'] && in_array($node['enable'], [0, 1], true);
                return $domain === 'email' && in_array(array_keys($node), [['interval'], ['intervalSec'], ['textType','attachmentType'], ['attachment']], true);
            }
            if (($node['schedule']['channel'] ?? null) !== $this->channel()) return false;
            if ($cmd === 'SetRecV20' && $recordSource !== null) {
                if ($this->nvrChannelValue('record', $recordSource) === null
                    || !in_array($node['scheduleEnable'] ?? null, [0, 1], true)) return false;
                unset($recordSource['enable']);
                $recordSource['schedule']['channel'] = $this->channel();
                $recordSource['scheduleEnable'] = $node['scheduleEnable'];
                return $node === $recordSource;
            }
            if ($cmd === $def['setLegacy']) return count($node) === 1 && count($node['schedule']) === 2
                && in_array($node['schedule']['enable'] ?? null, [0, 1], true);
            return count($node) === 2 && count($node['schedule']) === 1
                && in_array($node[$domain === 'alarm' ? 'enable' : 'scheduleEnable'] ?? null, [0, 1], true);
        }
        if ($global) return false;
        foreach (self::EXTRA as $key=>[, $nodeName, $field, $write]) {
            if ($cmd !== $write || $write === null || $key === 'LedProgram') continue;
            $body = $param[$nodeName] ?? null;
            return $this->selected($key) && count($param) === 1 && is_array($body)
                && ($body['channel'] ?? null) === $this->channel() && isset($body[$field]);
        }
        $body = match ($cmd) {
            'SetWhiteLed' => $param['WhiteLed'] ?? [],
            'SetIrLights' => $param['IrLights'] ?? [],
            'SetMdAlarm' => $param['MdAlarm'] ?? [],
            'SetAlarm' => $param['Alarm'] ?? [],
            'SetAiAlarm' => $param['AiAlarm'] ?? [],
            'SetAiCfg', 'AudioAlarmPlay' => $param,
            'PtzCtrl', 'PtzPreset', 'SetPtzPreset', 'StartZoomFocus' => $param['PtzCtrl'] ?? $param['PtzPreset'] ?? $param['ZoomFocus'] ?? $param,
            default => []
        };
        return is_array($body) && ($body === $param || count($param) === 1)
            && ($body['channel'] ?? null) === $this->channel();
    }
}
