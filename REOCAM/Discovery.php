<?php

require_once __DIR__ . '/../libs/ReolinkLan.php';

trait ReolinkDiscovery
{
    use ReolinkLan;

    private function discoveryFields(): array
    {
        return [
            ['type' => 'CheckBox', 'name' => 'ExperimentalNvr',
                'caption' => 'NVR verwenden (experimentell, nur lesend)',
                'onChange' => 'IPS_RequestAction($id, "ShowNvr", $ExperimentalNvr);'],
            ['type' => 'Button', 'caption' => 'Reolink-Kameras und NVR im LAN suchen',
                'onClick' => 'IPS_RequestAction($id, "FindLan", true);'],
            ['type' => 'Button', 'caption' => 'Alternativ über ONVIF suchen',
                'onClick' => 'IPS_RequestAction($id, "FindDevices", true);'],
            ['type' => 'Label', 'name' => 'DiscoveryResult', 'visible' => false, 'caption' => ''],
            ['type' => 'Select', 'name' => 'DiscoveredDevice', 'visible' => false,
                'caption' => 'Gefundenes Gerät', 'options' => [['caption' => 'Gerät auswählen', 'value' => '']],
                'onChange' => 'IPS_RequestAction($id, "SelectDevice", $DiscoveredDevice);']
        ];
    }

    private function showNvr(bool $enabled): void
    {
        foreach (['NvrModels', 'NvrResult', 'NvrScan', 'Channel'] as $name) {
            $this->UpdateFormField($name, 'visible', $enabled);
        }
        $this->UpdateFormField('CameraIP', 'caption', $enabled ? 'NVR-IP' : 'Kamera-IP');
    }

    private function selectDevice(string $ip): void
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) return;
        if ($ip !== trim($this->ReadPropertyString('CameraIP'))) {
            $this->UpdateFormField('Password', 'value', '');
            $this->UpdateFormField('Channel', 'options', json_encode($this->channelOptions([])));
            $this->UpdateFormField('Channel', 'value', 0);
            $this->UpdateFormField('NvrResult', 'caption', 'Zugangsdaten eingeben und übernehmen. Dann Kameras am NVR suchen.');
        }
        $this->UpdateFormField('CameraIP', 'value', $ip);
    }

    private function findDevices(bool $lan = false): void
    {
        $devices = $lan ? $this->discoverLan() : $this->discoverOnvif();
        $options = [['caption' => 'Gerät auswählen', 'value' => '']];
        foreach ($devices ?? [] as $ip => $name) {
            if ($lan) $name = $name['name'] . ($name['nvr'] ? ' (NVR)' : '');
            $options[] = ['caption' => $ip . ' · ' . $name, 'value' => $ip];
        }
        $this->UpdateFormField('DiscoveredDevice', 'options', json_encode($options, JSON_INVALID_UTF8_SUBSTITUTE));
        $this->UpdateFormField('DiscoveredDevice', 'value', '');
        $this->UpdateFormField('DiscoveredDevice', 'visible', !empty($devices));
        $this->UpdateFormField('DiscoveryResult', 'visible', true);
        $this->UpdateFormField('DiscoveryResult', 'caption', match (true) {
            $devices === null => 'Suche nicht verfügbar. Netzwerk prüfen oder IP-Adresse eintragen.',
            !$devices => 'Keine erkennbaren Reolink-Geräte. Netzwerk prüfen oder IP-Adresse eintragen.',
            default => count($devices) . ' Reolink-Treffer. Nur vertraute Reolink-Geräte wählen. Bei IP-Wechsel das Passwort neu eingeben.'
        });
    }

    // Local WS-Discovery only. Never follow device-provided URLs or send credentials.
    private function discoverOnvif(): ?array
    {
        if (!function_exists('stream_socket_server') || !function_exists('stream_socket_sendto')
            || !function_exists('stream_socket_recvfrom') || !function_exists('stream_select')) return null;
        $socket = @stream_socket_server('udp://0.0.0.0:0', $errno, $error, STREAM_SERVER_BIND);
        if (!$socket) return null;
        try {
            $id = 'urn:uuid:' . sprintf('%s-%s-4%s-8%s-%s', bin2hex(random_bytes(4)), bin2hex(random_bytes(2)),
                substr(bin2hex(random_bytes(2)), 1), substr(bin2hex(random_bytes(2)), 1), bin2hex(random_bytes(6)));
            $probe = <<<XML
<s:Envelope xmlns:s="http://www.w3.org/2003/05/soap-envelope"
 xmlns:a="http://schemas.xmlsoap.org/ws/2004/08/addressing"
 xmlns:d="http://schemas.xmlsoap.org/ws/2005/04/discovery">
 <s:Header>
  <a:MessageID>{$id}</a:MessageID>
  <a:To>urn:schemas-xmlsoap-org:ws:2005:04:discovery</a:To>
  <a:Action>http://schemas.xmlsoap.org/ws/2005/04/discovery/Probe</a:Action>
 </s:Header>
 <s:Body><d:Probe/></s:Body>
</s:Envelope>
XML;
            if (@stream_socket_sendto($socket, $probe, 0, '239.255.255.250:3702') === false) return null;
            $until = microtime(true) + 2.0;
            $devices = [];
            for ($i = 0; $i < 128 && microtime(true) < $until; $i++) {
                $read = [$socket];
                $write = $except = null;
                $ready = @stream_select($read, $write, $except, 0, 150000);
                if ($ready === false) return null;
                if (!$ready) continue;
                $xml = @stream_socket_recvfrom($socket, 65535, 0, $peer);
                if (!$xml) continue;
                $ip = explode(':', $peer, 2)[0];
                $label = $this->onvifLabel($xml, $id);
                if ($label !== null && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) $devices[$ip] = $label;
            }
            ksort($devices, SORT_NATURAL);
            return $devices;
        } finally {
            fclose($socket);
        }
    }

    private function onvifLabel(string $xml, string $id): ?string
    {
        if (!str_contains($xml, $id) || !str_contains($xml, 'ProbeMatch') || stripos($xml, 'onvif') === false) return null;
        $parts = [];
        foreach (['name', 'hardware'] as $field) {
            if (preg_match('~onvif://www\.onvif\.org/' . $field . '/([^\s<]{1,160})~i', $xml, $match)) {
                $value = trim(preg_replace('/[^\p{L}\p{N} ._-]/u', '', rawurldecode($match[1])) ?? '');
                if ($value !== '') $parts[] = $value;
            }
        }
        $label = implode(' · ', array_unique($parts));
        if (!preg_match('/\b(?:Reolink|RLC[- ]?\d{3,4}[A-Z0-9-]*|RLN\d{1,2}(?:-410)?[A-Z]?|RP-PN8|NVS8|NVS16)\b/i', $label)) return null;
        return $label;
    }
}
