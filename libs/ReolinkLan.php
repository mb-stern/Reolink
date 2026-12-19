<?php

// Legacy local Reolink discovery. Protocol reference in the module README.
trait ReolinkLan
{
    // Match the reported model only, never the user-defined display name.
    private const NVR_MODELS = [
        'RLN4-410', 'RLN4-211W', 'RLN4-210W', 'RLN4E', 'RLN8-410', 'RLN8-410-E',
        'RLN16-410', 'RLN12W', 'RLN36', 'NVS4', 'NVS4E', 'NVS8', 'NVS12W',
        'NVS16', 'NVS36', 'RP-PN8', 'RP-PN16', 'RP-PN64'
    ];

    private function parseLanReply(string $packet, string $sender): ?array
    {
        if (strlen($packet) !== 388 || substr($packet, 104, 4) !== "\xaa\xaa\x00\x00") return null;
        $field = static fn(int $offset, int $size): string =>
            trim(explode("\0", substr($packet, $offset, $size), 2)[0]);
        if (!filter_var($sender, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || $field(108, 20) !== $sender) return null;
        $uid = strtoupper($field(228, 32));
        $mac = strtolower(str_replace([':', '-'], '', $field(164, 18)));
        if (!preg_match('/^[0-9a-f]{12}$/D', $mac)) $mac = bin2hex(substr($packet, 80, 6));
        if (preg_match('/^[A-Z0-9]{12,32}$/D', $uid) && !preg_match('/^(.)\1+$/D', $uid)) {
            $identifier = 'uid:' . $uid;
        } elseif (!in_array($mac, ['000000000000', 'ffffffffffff'], true) && !(hexdec(substr($mac, 0, 2)) & 1)) {
            $identifier = 'mac:' . $mac;
        } else {
            return null;
        }
        $clean = static fn(string $s): string => trim(preg_replace('/[^\p{L}\p{N} ._-]/u', '', $s) ?? '');
        $label = $clean($field(132, 32));
        $model = $clean($field(58, 18));
        $nvr = in_array(strtoupper($field(58, 18)), self::NVR_MODELS, true);
        return [
            'ip' => $sender, 'key' => hash('sha256', $identifier), 'nvr' => $nvr,
            'name' => $label ?: ($model ?: 'Reolink'), 'model' => $model
        ];
    }

    private function discoverLan(): ?array
    {
        if (!function_exists('stream_socket_server') || !function_exists('stream_socket_sendto')
            || !function_exists('stream_socket_recvfrom') || !function_exists('stream_select')) return null;
        $context = stream_context_create(['socket' => ['so_broadcast' => true]]);
        $socket = @stream_socket_server('udp://0.0.0.0:3000', $errno, $error, STREAM_SERVER_BIND, $context);
        if (!$socket) return null;
        try {
            if (@stream_socket_sendto($socket, "\xaa\xaa\x00\x00", 0, '255.255.255.255:2000') !== 4) return null;
            $devices = [];
            $until = microtime(true) + 2;
            for ($i = 0; $i < 256 && microtime(true) < $until; ++$i) {
                $read = [$socket];
                $write = $except = null;
                $count = @stream_select($read, $write, $except, 0, 100000);
                if ($count === false) return null;
                if (!$count) continue;
                $packet = @stream_socket_recvfrom($socket, 1024, 0, $peer);
                if (!$packet) continue;
                $entry = $this->parseLanReply($packet, explode(':', $peer, 2)[0]);
                if ($entry) $devices[$entry['ip']] = $entry;
            }
            ksort($devices, SORT_NATURAL);
            return $devices;
        } finally {
            fclose($socket);
        }
    }
}
