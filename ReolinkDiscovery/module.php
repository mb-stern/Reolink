<?php

require_once __DIR__ . '/../libs/ReolinkLan.php';

class ReolinkDeviceSearch extends IPSModuleStrict
{
    use ReolinkLan;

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
        if (time() - ($cache['time'] ?? 0) >= 15 && IPS_SemaphoreEnter($lock, 0)) {
            try {
                $found = $this->discoverLan();
                $cache = ['time' => time(), 'devices' => $found];
                $this->WriteAttributeString('LastResults', json_encode($cache, JSON_INVALID_UTF8_SUBSTITUTE));
            } finally {
                IPS_SemaphoreLeave($lock);
            }
        }
        $devices = $cache['devices'] ?? [];
        $message = !isset($cache['devices'])
            ? 'Suche läuft oder UDP-Port 3000 ist nicht verfügbar.'
            : ($devices ? 'Gerät prüfen und anlegen. Danach Zugangsdaten und gegebenenfalls NVR-Modus einrichten.'
                : 'Keine LAN-Antwort. Geräte können auch per IP eingerichtet werden.');
        return json_encode(['actions' => [
            ['type' => 'Label', 'caption' => $message],
            ['type' => 'Label', 'caption' => 'NVR experimentell. Kanäle aus der letzten Abfrage am eingerichteten Rekorder.'],
            ['type' => 'Configurator', 'name' => 'ReolinkDevices', 'caption' => 'Reolink-Kameras und NVR',
                'discoveryInterval' => 300, 'rowCount' => 12,
                'columns' => [
                    ['name' => 'name', 'caption' => 'Gerät', 'width' => '210px'],
                    ['name' => 'address', 'caption' => 'IP-Adresse', 'width' => '140px'],
                    ['name' => 'kind', 'caption' => 'Gerätetyp', 'width' => '120px'],
                    ['name' => 'connection', 'caption' => 'Zugriffsweg', 'width' => '270px'],
                    ['name' => 'state', 'caption' => 'Hinweis', 'width' => 'auto']
                ],
                'values' => $this->groupRecorders($this->deviceRows($devices, $this->existingDevices()), $devices)]
        ]], JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }

    private function groupRecorders(array $rows, array $devices): array
    {
        $result = [];
        $parents = [];
        foreach ($rows as $row) {
            if (str_starts_with($row['connection'], 'Über NVR ')) {
                $ip = $row['address'];
                if (!isset($parents[$ip])) {
                    $parents[$ip] = count($parents) + 1;
                    $result[] = ['id' => $parents[$ip], 'expanded' => true,
                        'name' => $devices[$ip]['name'] ?? 'Reolink NVR', 'kind' => 'NVR',
                        'address' => $ip, 'connection' => 'Rekorder', 'state' => 'Kameras nach Kanal'];
                }
                $row['parent'] = $parents[$ip];
            }
            $result[] = $row;
        }
        return $result;
    }

    private function existingDevices(): array
    {
        $known = [];
        foreach (IPS_GetInstanceListByModuleID(self::CAMERA) as $id) {
            $ip = trim((string)IPS_GetProperty($id, 'CameraIP'));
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
            $known[$id] = ['ip' => $ip, 'key' => (string)IPS_GetProperty($id, 'DiscoveryKey'),
                'name' => IPS_GetName($id), 'nvr' => $nvr, 'channel' => $nvr ? (int)IPS_GetProperty($id, 'Channel') : 0,
                'channels' => is_array($channels) ? $channels : []];
        }
        return $known;
    }

    private function deviceRows(array $devices, array $known): array
    {
        $rows = [];
        $used = [];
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
                $rows[] = ['name' => $device['name'], 'address' => $ip, 'kind' => 'Unklar', 'connection' => 'Zuordnung prüfen',
                    'state' => 'Kennung oder IP doppelt. Zuordnung prüfen.', 'instanceID' => 0];
                continue;
            }
            if (!$matches) {
                $rows[] = $this->newRow($device, 0, $device['name'], $device['nvr'] ? 'NVR' : 'Gerät');
                continue;
            }
            $configured = [];
            $channels = [];
            foreach ($matches as $id => $saved) {
                $used[$id] = true;
                $moved = $saved['ip'] !== $ip;
                $rows[] = $this->existingRow($saved, $id, $ip, $moved ? 'IP geändert. Bisher ' . $saved['ip'] :
                    ($saved['key'] === '' ? 'Über IP zugeordnet' : 'Kennung erkannt'));
                if ($saved['nvr']) {
                    $configured[$saved['channel']] = true;
                    if (!$moved) $channels += $saved['channels'];
                }
            }
            foreach ($channels as $number => $name) {
                if (isset($configured[$number])) continue;
                $device['nvr'] = true;
                $rows[] = $this->newRow($device, (int)$number, $name, 'Kamera');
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
                    $rows[] = $this->newRow($group['device'], (int)$number, $name, 'Kamera');
                }
            }
        }
        return $rows;
    }

    private function existingRow(array $saved, int $id, string $ip, string $state): array
    {
        return ['name' => $saved['name'], 'address' => $ip, 'instanceID' => $id, 'state' => $state,
            'kind' => 'Kamera',
            'connection' => $saved['nvr'] ? sprintf('Über NVR %s · Kanal %02d', $ip, $saved['channel'] + 1) : 'Direkt',
            'create' => ['moduleID' => self::CAMERA, 'configuration' => ['CameraIP' => $saved['ip']]]];
    }

    private function newRow(array $device, int $channel, string $name, string $kind): array
    {
        $create = ['moduleID' => self::CAMERA, 'configuration' => [
            'CameraIP' => $device['ip'], 'DiscoveryKey' => $device['key'],
            'ExperimentalNvr' => $device['nvr'], 'Channel' => $channel
        ]];
        // Some recorders announce only a user-assigned name.
        if ($kind === 'Gerät') {
            $recorder = $create;
            $recorder['configuration']['ExperimentalNvr'] = true;
            $create = ['Direkte Kamera' => $create, 'NVR (experimentell)' => $recorder];
        }
        return ['name' => $name, 'address' => $device['ip'], 'kind' => $kind, 'instanceID' => 0,
            'connection' => $kind === 'Kamera' ? sprintf('Über NVR %s · Kanal %02d', $device['ip'], $channel + 1) : 'Direkt',
            'state' => 'Neu · Zugangsdaten ergänzen',
            'create' => $create];
    }
}
