<?php

require_once __DIR__ . '/../libs/ReolinkLan.php';

require_once __DIR__ . '/AuthenticatedDiscovery.php';

class ReolinkDeviceSearch extends IPSModuleStrict
{
    use ReolinkLan, AuthenticatedDiscovery;

    private const CAMERA = '{37A9DF25-CC0D-6EAB-1E0A-18EEB0D09E99}';

    public function Create(): void
    {
        parent::Create();
        $this->RegisterAttributeString('LastResults', '{}');
    }

    public function GetConfigurationForm(): string
    {
        $cache = json_decode($this->ReadAttributeString('LastResults'), true) ?: [];
        $lock = 'REOCAM_LAN_DISCOVERY';
        $expired = time() - ($cache['time'] ?? 0) >= 15;
        $unconfirmed = array_filter($cache['devices'] ?? [], static fn($d) => empty($d['https']) && empty($d['http']));
        if (($expired || $unconfirmed) && IPS_SemaphoreEnter($lock, 0)) {
            try {
                // A refresh may retry missing service replies without repeating the LAN broadcast.
                $found = $expired ? $this->discoverLan() : $unconfirmed;
                if ($found) $this->preferHttps($found, $this->existingDevices(), !$expired);
                $cache = $expired ? ['time' => time(), 'devices' => $found]
                    : ['time' => $cache['time'], 'devices' => array_replace($cache['devices'], $found)];
                $this->WriteAttributeString('LastResults', json_encode($cache, JSON_INVALID_UTF8_SUBSTITUTE));
            } finally {
                IPS_SemaphoreLeave($lock);
            }
        }
        $devices = $cache['devices'] ?? [];
        $known = $this->existingDevices();
        $message = !isset($cache['devices'])
            ? 'Suche läuft oder UDP-Port 3000 ist nicht verfügbar.'
            : ($devices ? 'Geräte prüfen und anlegen. Zugangsdaten können auch später in der Instanz ergänzt werden.'
                : 'Keine LAN-Antwort. Geräte können auch per IP eingerichtet werden.');
        $rows = $this->deviceRows($devices, $known);
        $existing = count(array_filter($rows, static fn($row) => !empty($row['instanceID'])));
        $new = count(array_filter($rows, static fn($row) => empty($row['instanceID']) && isset($row['create'])));
        $summary = sprintf('%d Netzwerkantworten, %d eingerichtet, %d neu, %d unklar',
            count($devices), $existing, $new, count($rows) - $existing - $new);
        if (!isset($cache['devices'])) $summary .= ' – Suche läuft oder UDP-Port 3000 nicht verfügbar';
        if ($this->GetBuffer('DiscoverySummary') !== $summary) {
            $this->SetBuffer('DiscoverySummary', $summary);
            $this->SendDebug('DISCOVERY', $summary, 0);
        }
        return json_encode(['actions' => [
            ['type' => 'Label', 'caption' => $message],
            ['type' => 'Label', 'caption' => count($known) . ' eingerichtete Instanzen. Bestehende Einstellungen bleiben unverändert.'],
            ['type' => 'Label', 'caption' => 'NVR experimentell. Mit Zugangsdaten lassen sich Kameras direkt am Rekorder abfragen.'],
            ...$this->credentialFields($rows),
            ['type' => 'Configurator', 'name' => 'ReolinkDevices', 'caption' => 'Reolink-Kameras und NVR',
                'discoveryInterval' => 300, 'rowCount' => 12,
                'columns' => [
                    ['name' => 'name', 'caption' => 'Gerät', 'width' => '210px'],
                    ['name' => 'model', 'caption' => 'Modell', 'width' => '185px'],
                    ['name' => 'address', 'caption' => 'IP-Adresse', 'width' => '140px'],
                    ['name' => 'communication', 'caption' => 'Kommunikation', 'width' => '155px'],
                    ['name' => 'connection', 'caption' => 'Zugriffsweg', 'width' => '190px'],
                    ['name' => 'state', 'caption' => 'Status', 'width' => 'auto']
                ],
                'values' => $rows]
        ]], JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }

    private function loginCandidate(array $row): bool
    {
        $cfg = $row['create']['configuration'] ?? null;
        if (!$cfg || $cfg['CameraIP'] !== $row['address']) return false;
        return $row['instanceID'] === 0 || ($cfg['ExperimentalNvr'] && !str_contains($row['state'],'IP geändert'));
    }

    // Bind each choice to the device identities shown when this form was opened.
    private function credentialTargets(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            if (!$this->loginCandidate($row)) continue;
            $cfg = $row['create']['configuration'];
            $groups[$cfg['CameraIP']][] = [$cfg['DiscoveryKey'], $cfg['ExperimentalNvr'], $cfg['Channel'], $row['instanceID'], $row['communication']];
        }
        ksort($groups);
        $targets = [];
        foreach ($groups as $ip => $ids) {
            $targets[hash('sha256', json_encode([$ip,$ids]))] = $ip;
        }
        if (count($groups) > 1) $targets[hash('sha256', json_encode($groups))] = '*';
        return $targets;
    }

    private function credentialFields(array $rows): array
    {
        $targets = $this->credentialTargets($rows);
        if (!$targets) return [];
        $options = [['caption'=>'Gerät wählen','value'=>'']];
        $labels = ['*'=>'Alle aufgeführten Adressen'];
        foreach ($rows as $row) {
            if (!$this->loginCandidate($row)) continue;
            $cfg = $row['create']['configuration'];
            $ip = $cfg['CameraIP'];
            $labels[$ip] = $ip . ' · ' . ($cfg['ExperimentalNvr'] ? 'NVR (neue Kanäle)' : $row['name']);
        }
        foreach ($targets as $key => $address) {
            $options[] = ['caption'=>$labels[$address], 'value'=>$key];
        }
        return [['type'=>'ExpansionPanel','caption'=>'Zugangsdaten (optional)','items'=>[
            ['type'=>'Select','name'=>'LoginTarget','caption'=>'Gerät oder Rekorder','options'=>$options],
            ['type'=>'ValidationTextBox','name'=>'LoginUser','caption'=>'Benutzername'],
            ['type'=>'PasswordTextBox','name'=>'LoginPassword','caption'=>'Passwort'],
            ['type'=>'Label','caption'=>'Nur geprüfte Adressen auswählen. Die Anmeldung erfolgt sofort. Bei HTTP werden Zugangsdaten unverschlüsselt übertragen.'],
            ['type'=>'RowLayout','items'=>[
                ['type'=>'Button','caption'=>'Geräte abfragen und Zugangsdaten vormerken',
                    'onClick'=>'IPS_RequestAction($id, "PrepareLogin", json_encode([$LoginTarget, $LoginUser, $LoginPassword]));'],
                ['type'=>'Button','caption'=>'Vormerkung entfernen',
                    'onClick'=>'IPS_RequestAction($id, "ClearLogin", true);']
            ]],
            ['type'=>'Label','name'=>'LoginStatus','caption'=>'']
        ]]];
    }

    public function RequestAction(string $Ident, mixed $Value): void
    {
        if (!in_array($Ident, ['PrepareLogin','ClearLogin'], true)) return;
        $cache = json_decode($this->ReadAttributeString('LastResults'), true);
        $known = $this->existingDevices();
        $rows = $this->deviceRows($cache['devices'] ?? [], $known);
        $message = 'Keine Zugangsdaten vorgemerkt.';
        if ($Ident === 'PrepareLogin') {
            $input = is_string($Value) ? json_decode($Value,true) : null;
            $target = is_string($input[0] ?? null) ? ($this->credentialTargets($rows)[$input[0]] ?? null) : null;
            $user = is_string($input[1] ?? null) ? trim($input[1]) : '';
            $password = is_string($input[2] ?? null) ? $input[2] : '';
            if ($target === null || $user === '' || $password === '') {
                $this->UpdateFormField('LoginStatus','caption','Gerät, Benutzername und Passwort prüfen. Bei geänderter Geräteliste die Suche neu öffnen. Die bisherige Vormerkung bleibt bestehen.');
                return;
            }
            $lock = 'REOCAM_Query_' . $this->InstanceID;
            if (!IPS_SemaphoreEnter($lock, 0)) return;
            try {
                $this->UpdateFormField('LoginStatus','caption','Geräte und NVR-Kanäle werden abgefragt …');
                [$rows,$message] = $this->authenticatedRows($rows,$known,$target,$user,$password);
            } finally {
                IPS_SemaphoreLeave($lock);
            }
        }
        // Only the current form receives the creation values. No credentials in LastResults or debug.
        $this->UpdateFormField('ReolinkDevices','values',json_encode($rows,JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
        foreach (['LoginPassword','LoginUser','LoginTarget'] as $field) $this->UpdateFormField($field,'value','');
        $this->UpdateFormField('LoginStatus','caption',$message);
    }

    // Only contact newly discovered endpoints. No credentials, redirects or login.
    private function preferHttps(array &$devices, array $known, bool $retryOnly = false): void
    {
        if (!function_exists('curl_multi_init')) return;
        $ips = array_column($known, 'ip');
        $keys = array_filter(array_column($known, 'key'));
        $pending = [];
        foreach ($devices as $ip => $device) {
            if (in_array($ip, $ips, true) || in_array($device['key'], $keys, true)) continue;
            if (!empty($device['https']) || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) continue;
            $pending[] = $ip;
        }
        if (!$pending) return;
        $total = count($pending);
        for ($attempt = $retryOnly ? 2 : 1; $attempt <= 2 && $pending; ++$attempt) {
            $confirmed = $attempt === 1
                ? $this->probeServices($pending, ['https', 'http'], 2000, true)
                : $this->probeServices($pending, $retryOnly ? ['https', 'http'] : ['https'], 3000, false);
            foreach ($confirmed as $scheme => $addresses) {
                foreach ($addresses as $ip) $devices[$ip][$scheme] = true;
            }
            $pending = array_diff($pending, $confirmed['https'] ?? []);
            $this->SendDebug('DISCOVERY', sprintf('HTTPS-Prüfung %d – %d von %d bestätigt, %d offen',
                $attempt, $total - count($pending), $total, count($pending)), 0);
        }
    }

    private function probeServices(array $ips, array $schemes, int $timeoutMs, bool $headOnly): array
    {
        $confirmed = [];
        $multi = curl_multi_init();
        $handles = [];
        try {
            foreach ($schemes as $scheme) {
                foreach ($ips as $ip) {
                    $ch = curl_init($scheme . '://' . $ip . '/api.cgi');
                    curl_setopt_array($ch, [
                        // Some camera firmwares ignore HEAD. Discard the anonymous GET body on retry.
                        CURLOPT_NOBODY => $headOnly, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false,
                        CURLOPT_WRITEFUNCTION => static fn($handle, $data) => strlen($data),
                        CURLOPT_PROXY => '', CURLOPT_CONNECTTIMEOUT_MS => $timeoutMs, CURLOPT_TIMEOUT_MS => $timeoutMs,
                        // A self-signed camera can advertise HTTPS. This does not authenticate it.
                        CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0
                    ]);
                    $handles[] = [$scheme, $ip, $ch];
                    curl_multi_add_handle($multi, $ch);
                }
            }
            $until = microtime(true) + $timeoutMs / 1000 + 0.1;
            do {
                $status = curl_multi_exec($multi, $running);
                if ($running && curl_multi_select($multi, 0.05) === -1) usleep(10000);
            } while ($running && $status === CURLM_OK && microtime(true) < $until);
            foreach ($handles as [$scheme, $ip, $ch]) {
                if (curl_getinfo($ch, CURLINFO_RESPONSE_CODE) >= 200) $confirmed[$scheme][] = $ip;
            }
        } finally {
            foreach ($handles as [, , $ch]) curl_multi_remove_handle($multi, $ch);
            curl_multi_close($multi);
        }
        return $confirmed;
    }

    private function existingDevices(): array
    {
        $known = [];
        foreach (IPS_GetInstanceListByModuleID(self::CAMERA) as $id) {
            $configuredIP = (string)IPS_GetProperty($id, 'CameraIP');
            $ip = trim($configuredIP);
            if ($ip === '') continue;
            $nvr = (bool)IPS_GetProperty($id, 'ExperimentalNvr');
            $channels = [];
            if ($nvr && function_exists('REOCAM_DiscoveryChannels')) {
                try {
                    $channels = REOCAM_DiscoveryChannels($id);
                } catch (Throwable $e) {
                    $channels = [];
                }
            }
            $models = [];
            if (function_exists('REOCAM_DiscoveryModels')) {
                try {
                    $models = REOCAM_DiscoveryModels($id);
                } catch (Throwable $e) {
                    // Keep the existing instance visible during a library reload.
                }
            }
            $https = (bool)IPS_GetProperty($id, 'UseHttps');
            if (function_exists('REOCAM_UsesHttps')) {
                try { $https = REOCAM_UsesHttps($id); } catch (Throwable $e) {
                    // Use the saved property while the camera module reloads.
                }
            }
            $offline = false;
            if ($nvr && function_exists('REOCAM_DiscoveryChannelOffline')) {
                try { $offline = REOCAM_DiscoveryChannelOffline($id); } catch (Throwable $e) {
                    // Module reload. Unknown does not mean offline.
                }
            }
            $known[$id] = ['offline' => $offline, 'models' => is_array($models) ? $models : [], 'ip' => $ip, 'configuredIP' => $configuredIP, 'key' => (string)IPS_GetProperty($id, 'DiscoveryKey'),
                'https' => $https, 'verifyTLS' => (bool)IPS_GetProperty($id, 'VerifyTLS'),
                'name' => IPS_GetName($id), 'nvr' => $nvr, 'channel' => $nvr ? (int)IPS_GetProperty($id, 'Channel') : 0,
                'channels' => is_array($channels) ? $channels : []];
        }
        return $known;
    }

    private function modelName(mixed $value): string
    {
        $model = is_string($value) ? trim(strip_tags($value)) : '';
        return in_array(strtoupper($model), ['', 'IPC', 'NVR', 'UNKNOWN', 'NULL'], true) ? '–' : $model;
    }

    private function communication(array $device): string
    {
        if (!empty($device['https'])) return 'HTTPS';
        return !empty($device['http']) ? 'HTTP' : 'Unbestätigt';
    }

    private function deviceRows(array $devices, array $known): array
    {
        $rows = [];
        $used = [];
        // An authenticated sibling can supply the model for another channel at the same recorder.
        $recorderModels = [];
        foreach ($known as $saved) {
            if (!$saved['nvr']) continue;
            $host = $saved['ip'];
            $recorderModels[$host] = ($recorderModels[$host] ?? []) + ($saved['models'] ?? []);
        }
        foreach ($known as $id => $saved) {
            if ($saved['nvr']) $known[$id]['models'] = $recorderModels[$saved['ip']];
        }
        $counts = array_count_values(array_column($devices, 'key'));
        foreach ($devices as $ip => $device) {
            $matches = [];
            $conflict = $counts[$device['key']] > 1;
            foreach ($known as $id => $saved) {
                if ($saved['key'] !== '' && $saved['key'] === $device['key']) {
                    $matches[$id] = $saved;
                } elseif ($saved['ip'] === $ip) {
                    if ($saved['key'] !== '') $conflict = true;
                    else $matches[$id] = $saved;
                }
            }
            if ($conflict) {
                $rows[] = ['name' => $device['name'], 'address' => $ip, 'kind' => 'Unklar',
                    'model' => $this->modelName($device['model'] ?? ''), 'communication' => $this->communication($device),
                    'connection' => 'Kennung oder IP doppelt – prüfen',
                    'state' => 'Kennung oder IP doppelt. Zuordnung prüfen.', 'instanceID' => 0];
                continue;
            }
            if (!$matches) {
                $rows[] = $this->newRow($device, $device['name']);
                continue;
            }
            $configured = [];
            $channels = [];
            foreach ($matches as $id => $saved) {
                $used[$id] = true;
                $moved = $saved['ip'] !== $ip;
                if (!$saved['nvr'] && !$device['nvr']) $saved['broadcastModel'] = $device['model'] ?? '';
                $rows[] = $this->existingRow($saved, $id, $ip, $moved ? 'IP geändert. Bisher ' . $saved['ip'] :
                    ($saved['key'] === '' ? 'IP erkannt' : 'Kennung erkannt'));
                if ($saved['nvr']) {
                    $configured[$saved['channel']] = true;
                    if (!$moved) {
                        $channels += $saved['channels'];
                        $device['models'] = $saved['models'];
                        $device['https'] = !empty($device['https']) || !empty($saved['https']);
                        $device['verifyTLS'] = !empty($device['verifyTLS']) || !empty($saved['verifyTLS']);
                    }
                }
            }
            foreach ($channels as $number => $name) {
                if (isset($configured[$number])) continue;
                $device['nvr'] = true;
                $rows[] = $this->newRow($device, $name, (int)$number);
            }
        }
        // A recorder may expose CGI but not answer the legacy LAN broadcast.
        $offline = [];
        foreach ($known as $id => $saved) {
            if (isset($used[$id])) continue;
            if ($saved['nvr'] && !isset($devices[$saved['ip']])) {
                $offline[$saved['ip']]['device'] = $saved;
                $offline[$saved['ip']]['configured'][$saved['channel']] = true;
                $offline[$saved['ip']]['channels'] = ($offline[$saved['ip']]['channels'] ?? []) + $saved['channels'];
            }
            $rows[] = $this->existingRow($saved, $id, $saved['ip'], 'Keine eindeutige LAN-Antwort');
        }
        foreach ($offline as $group) {
            foreach ($group['channels'] as $number => $name) {
                if (!isset($group['configured'][$number])) {
                    $rows[] = $this->newRow($group['device'], $name, (int)$number);
                }
            }
        }
        return $rows;
    }

    private function existingRow(array $saved, int $id, string $ip, string $state): array
    {
        $model = $this->modelName($saved['models'][$saved['channel']] ?? '');
        if ($model === '–') $model = $this->modelName($saved['broadcastModel'] ?? '');
        return ['model' => $model, 'communication' => !empty($saved['https']) ? 'HTTPS' : 'HTTP',
            'name' => $saved['name'], 'address' => $saved['ip'] === $ip ? $ip : $ip . ' (neu)', 'instanceID' => $id,
            'state' => 'Eingerichtet · ' . (!empty($saved['offline']) ? 'Kanal offline · ' : '') . $state,
            'kind' => 'Kamera',
            'connection' => $saved['nvr'] ? sprintf('Über NVR · Kanal %02d', $saved['channel'] + 1) : 'Direkt',
            'create' => ['moduleID' => self::CAMERA, 'configuration' => [
                'CameraIP' => $saved['configuredIP'] ?? $saved['ip'], 'ExperimentalNvr' => $saved['nvr'],
                'DiscoveryKey' => $saved['key']
            ] + ($saved['nvr'] ? ['Channel' => $saved['channel']] : [])]];
    }

    private function newRow(array $device, string $name, ?int $channel = null): array
    {
        $kind = $channel === null && $device['nvr'] ? 'NVR' : 'Kamera';
        $viaNvr = $channel !== null || $device['nvr'];
        $model = $this->modelName($channel === null ? ($device['model'] ?? '') : ($device['models'][$channel] ?? ''));
        $create = ['moduleID' => self::CAMERA, 'configuration' => [
            'CameraIP' => $device['ip'], 'DiscoveryKey' => $device['key'],
            'ExperimentalNvr' => $viaNvr, 'Channel' => $channel ?? 0, 'EnablePolling' => $viaNvr,
            'DiscoveryInfo' => json_encode(['ip'=>$device['ip'], 'name'=>$name, 'model'=>$model, 'channel'=>$channel]),
            'EnableTcpPush' => $viaNvr,
            'UseHttps' => !empty($device['https']), 'VerifyTLS' => !empty($device['verifyTLS'])
        ]];
        return ['name' => $name, 'address' => $device['ip'], 'kind' => $kind, 'instanceID' => 0,
            'connection' => $channel !== null ? sprintf('Über NVR · Kanal %02d', $channel + 1)
                : ($device['nvr'] ? 'NVR einrichten' : 'Direkt'),
            'model' => $model === '–' ? ($channel === null ? 'Nach Anmeldung' : 'Nicht gemeldet') : $model,
            'communication' => $channel === null ? $this->communication($device) : (!empty($device['https']) ? 'HTTPS' : 'HTTP'),
            'state' => $channel === null && empty($device['https']) && empty($device['http']) ? 'Neu · Zugriff prüfen' : 'Neu',
            'create' => $create];
    }
}
