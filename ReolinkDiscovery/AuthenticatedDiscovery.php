<?php

trait AuthenticatedDiscovery
{
    // Called only from the optional form action. Never use credentials from installed cameras.
    private function authenticatedRows(array $rows, array $known, string $target, string $user, string $password): array
    {
        $hosts = [];
        $installed = [];
        foreach ($rows as $row) {
            if (!$this->loginCandidate($row)) continue;
            $ip = $row['address'];
            if ($target !== '*' && $ip !== $target) continue;
            $cfg = $row['create']['configuration'];
            $saved = $known[$row['instanceID']] ?? [];
            if ($saved) $installed[$ip][$cfg['Channel']] = true;
            $hosts[$ip] ??= [
                'ip'=>$ip, 'key'=>$cfg['DiscoveryKey'], 'name'=>$row['name'], 'nvr'=>$cfg['ExperimentalNvr'],
                'model'=>$cfg['ExperimentalNvr'] ? '' : $row['model'], 'https'=>false, 'http'=>false, 'verifyTLS'=>false
            ];
            $hosts[$ip]['verifyTLS'] = $hosts[$ip]['verifyTLS'] || ($saved['verifyTLS'] ?? $cfg['VerifyTLS'] ?? false);
            $hosts[$ip]['https'] = $hosts[$ip]['https'] || ($saved['https'] ?? $cfg['UseHttps'] ?? false);
            $hosts[$ip]['http'] = $hosts[$ip]['http'] || in_array($row['communication'],['HTTP','HTTPS / HTTP'],true);
        }
        $result = [];
        $count = 0;
        $errors = 0;
        foreach ($rows as $row) {
            $ip = $row['address'];
            if (!isset($hosts[$ip]) || !$this->loginCandidate($row) || $row['instanceID']) {
                $result[] = $row;
            }
        }
        foreach ($hosts as $ip => $device) {
            $device['https'] = $device['verifyTLS'] || $device['https'] || !$device['http'];
            $found = $this->queryDevice($device,$user,$password,$installed[$ip] ?? []);
            foreach ($found as $item) {
                if (isset($item['create'])) {
                    $item['create']['configuration'] += ['Username'=>$user,'Password'=>$password];
                    $count++;
                } else {
                    $errors++;
                }
                $result[] = $item;
            }
        }
        $message = $count === 1 ? 'Eine neue Instanz mit Zugangsdaten vorgemerkt.'
            : sprintf('%d neue Instanzen mit Zugangsdaten vorgemerkt.', $count);
        if ($errors) $message .= ' Hinweise in der Statusspalte prüfen.';
        return [$result,$message];
    }

    private function deviceNotice(array $device, string $message): array
    {
        $row = $this->newRow($device,$device['name']);
        unset($row['create']);
        $row['state'] = $message;
        $row['connection'] = $device['nvr'] ? 'NVR' : 'Direkt';
        return [$row];
    }

    private function queryDevice(array $device, string $user, string $password, array $installed): array
    {
        $ip = $device['ip'];
        if (!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4) || !function_exists('curl_init')) {
            return $this->deviceNotice($device,'Keine lokale IPv4-Adresse oder cURL fehlt');
        }
        $url = ($device['https'] ? 'https://' : 'http://') . $ip . '/api.cgi';
        $verify = (bool)$device['verifyTLS'];
        $login = $this->discoveryRequest($url,$verify,'Login','',[
            'User'=>['Version'=>'0','userName'=>$user,'password'=>$password]
        ]);
        $token = $login['Token']['name'] ?? '';
        if (!is_string($token) || $token === '') {
            return $this->deviceNotice($device,'Anmeldung fehlgeschlagen – Verbindung und Zugangsdaten prüfen');
        }
        try {
            $info = $this->discoveryRequest($url,$verify,'GetDevInfo',$token)['DevInfo'] ?? null;
            if (!is_array($info) || !$info) return $this->deviceNotice($device,'Gerätedaten nicht verfügbar');
            $model = $this->modelName($info['model'] ?? '');
            $types = [];
            foreach (['type','exactType'] as $key) {
                if (is_string($info[$key] ?? null)) $types[] = strtoupper(trim($info[$key]));
            }
            if (array_intersect($types,['HOMEHUB','HOME_HUB','DVR']) || preg_match('/home[ _-]*hub/i',$model)) {
                return $this->deviceNotice($device,'Gerätetyp nicht unterstützt');
            }
            $recorder = array_intersect($types,['NVR','WIFI_NVR']) || in_array(strtoupper($model),self::NVR_MODELS,true);
            if ($device['nvr'] && !$recorder && in_array('IPC',$types,true)) {
                return $this->deviceNotice($device,'Widersprüchliche Geräteangaben – Adresse prüfen');
            }
            $device['nvr'] = $device['nvr'] || $recorder;
            if ($model !== '–') $device['model'] = $model;
            if (!$device['nvr']) {
                $row = $this->newRow($device,$device['name']);
                if ($row['model'] === 'Nach Anmeldung') $row['model'] = 'Nicht gemeldet';
                $row['state'] = 'Neu · Anmeldung erfolgreich';
                return [$row];
            }
            $status = $this->discoveryRequest($url,$verify,'GetChannelstatus',$token)['status'] ?? null;
            if (!is_array($status)) return $this->deviceNotice($device,'Kanalabfrage fehlgeschlagen – Rechte prüfen');
            $channels = [];
            foreach ($status as $entry) {
                if (!is_array($entry) || is_bool($entry['channel'] ?? null)) continue;
                $ch = filter_var($entry['channel'] ?? null,FILTER_VALIDATE_INT);
                if ($ch === false || $ch < 0 || $ch > 63 || isset($installed[$ch])) continue;
                $online = in_array($entry['online'] ?? null,[1,'1',true],true);
                $name = is_string($entry['name'] ?? null) ? trim(strip_tags($entry['name'])) : '';
                $camera = $this->modelName($entry['typeInfo'] ?? '');
                if ($camera === '–') $camera = $this->modelName($entry['model'] ?? '');
                // A recorder can list all empty ports as offline, often with a default name.
                if (!$online && $camera === '–' && empty($entry['uid'])) continue;
                if (isset($channels[$ch]) && !$online) continue;
                $channels[$ch] = [$name,$camera,$online];
            }
            if (!$channels) return $this->deviceNotice($device,'Keine weiteren belegten Kanäle gemeldet');
            ksort($channels);
            $rows = [];
            // Do not let missing optional model details block an entire recorder.
            $detailDeadline = microtime(true) + 5;
            foreach ($channels as $ch => [$name,$camera,$online]) {
                if ($online && $camera === '–' && microtime(true) < $detailDeadline) {
                    $detail = $this->discoveryRequest($url,$verify,'GetChnTypeInfo',$token,['channel'=>$ch]);
                    if (in_array($detail['channel'] ?? $ch,[$ch,(string)$ch],true)) {
                        $camera = $this->modelName($detail['typeInfo'] ?? '');
                    }
                }
                $device['models'][$ch] = $camera;
                $row = $this->newRow($device,$name ?: 'Reolink Kanal '.($ch+1),$ch);
                $row['state'] = 'Neu · '.($online ? 'Online' : 'Offline');
                if ($model !== '–') $row['state'] .= ' · '.$model;
                $rows[] = $row;
            }
            return $rows;
        } finally {
            $this->discoveryRequest($url,$verify,'Logout',$token);
        }
    }

    private function discoveryRequest(string $url, bool $verify, string $cmd, string $token, array $param = []): ?array
    {
        $url .= '?cmd='.$cmd.($token === '' ? '' : '&token='.rawurlencode($token));
        $ch = curl_init($url);
        if (!$ch) return null;
        try {
            curl_setopt_array($ch,[
                CURLOPT_POST=>true, CURLOPT_RETURNTRANSFER=>true, CURLOPT_FOLLOWLOCATION=>false, CURLOPT_PROXY=>'',
                CURLOPT_SSL_VERIFYPEER=>$verify, CURLOPT_SSL_VERIFYHOST=>$verify ? 2 : 0,
                CURLOPT_CONNECTTIMEOUT_MS=>3000, CURLOPT_TIMEOUT_MS=>5000,
                CURLOPT_HTTPHEADER=>['Content-Type: application/json'],
                CURLOPT_POSTFIELDS=>json_encode([['cmd'=>$cmd,'action'=>0,'param'=>(object)$param]],JSON_THROW_ON_ERROR)
            ]);
            $raw = curl_exec($ch);
            if (!is_string($raw) || curl_getinfo($ch,CURLINFO_RESPONSE_CODE) !== 200) return null;
            $item = json_decode($raw,true)[0] ?? null;
            if (($item['code'] ?? null) !== 0 || !is_string($item['cmd'] ?? $cmd) || strcasecmp($item['cmd'] ?? $cmd,$cmd) !== 0
                || ($item['value']['rspCode'] ?? 200) !== 200) return null;
            return is_array($item['value'] ?? null) ? $item['value'] : null;
        } finally {
            curl_close($ch);
        }
    }
}
