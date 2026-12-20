<?php

trait ReolinkMedia
{
    private const PUSH_IMAGES = ['Person'=>1, 'Fahrzeug'=>2, 'Tier'=>4, 'Bewegung'=>8, 'Besucher'=>16];

    private const SNAPSHOT_TYPES = [
        'Person'=>'Personen', 'Tier'=>'Tiere', 'Fahrzeug'=>'Fahrzeuge', 'Bewegung'=>'Allgemeine Bewegung'
    ];

    private function snapshotEnabled(string $ident): bool
    {
        return $this->ReadPropertyBoolean('ShowSnapshots')
            && (!isset(self::SNAPSHOT_TYPES[$ident]) || $this->ReadPropertyBoolean('Capture' . $ident));
    }

    private function snapshotOptions(): array
    {
        $items = [];
        foreach (self::SNAPSHOT_TYPES as $ident => $caption) {
            $items[] = ['type'=>'CheckBox','name'=>'Capture' . $ident,'caption'=>$caption];
        }
        return ['type'=>'RowLayout','name'=>'SnapshotTypes','visible'=>$this->ReadPropertyBoolean('ShowSnapshots'),
            'items'=>$items];
    }

    private function setMotionDeadlines(array $deadlines): void
    {
        $this->SetBuffer('MotionDeadlines', json_encode($deadlines));
        $delay = $deadlines ? max(1, (int)ceil(($deadlines[0] - microtime(true)) * 1000)) : 0;
        $this->SetTimerInterval('MotionSnapshot', $delay);
    }

    // Called under PushApply. Match a later AI event to at most one pending motion.
    private function schedulePushSnapshot(int $mask, float $received): void
    {
        $motion = self::PUSH_IMAGES['Bewegung'];
        $ai = self::PUSH_IMAGES['Person'] | self::PUSH_IMAGES['Tier'] | self::PUSH_IMAGES['Fahrzeug'];
        $pending = json_decode($this->GetBuffer('MotionDeadlines'), true) ?: [];
        if (($mask & $motion) && !($mask & $ai)) {
            $pending[] = $received + 1.0;
            $this->setMotionDeadlines($pending);
            $this->SetBuffer('PushPriorityUntil', (string)(microtime(true) + 2));
            $this->dbg('SNAPSHOT', 'TCP-Push – Bewegungsbild wartet bis zu 1 Sekunde auf KI');
            $mask &= ~$motion;
        } elseif (($mask & $ai) && !($mask & $motion) && $pending && end($pending) >= $received) {
            array_pop($pending);
            $this->setMotionDeadlines($pending);
            $mask |= $motion;
            $this->dbg('SNAPSHOT', 'TCP-Push – gemeinsames Bild für KI und Bewegung');
        }
        if ($mask) $this->startPushSnapshot($mask);
    }

    public function FlushMotionSnapshot(): void
    {
        $this->runApiTimer(function () {
            $this->ProcessPush();
            $lock = 'REOCAM_PushApply_' . $this->InstanceID;
            if (!IPS_SemaphoreEnter($lock, 0)) {
                $this->SetTimerInterval('MotionSnapshot', 25);
                return;
            }
            try {
                $this->checkTimerGeneration();
                if (!$this->isActive() || !$this->UsesTcpPush() || $this->restartPending()
                    || !$this->snapshotEnabled('Bewegung')) {
                    $this->setMotionDeadlines([]);
                    return;
                }
                if ($this->GetBuffer('PushQueue') !== '') {
                    $this->SetTimerInterval('MotionSnapshot', 25);
                    return;
                }
                $pending = json_decode($this->GetBuffer('MotionDeadlines'), true) ?: [];
                $now = microtime(true);
                $due = 0;
                while ($pending && $pending[0] <= $now) {
                    array_shift($pending);
                    ++$due;
                }
                $this->setMotionDeadlines($pending);
            } finally {
                IPS_SemaphoreLeave($lock);
            }
            // Never hold the event lock while retrieving a JPEG.
            for ($i = 0; $i < $due; ++$i) $this->startPushSnapshot(self::PUSH_IMAGES['Bewegung']);
        });
    }

    private function startPushSnapshot(int $mask): void
    {
        $id = (int)$this->InstanceID;
        $this->SetBuffer('PushPriorityUntil', (string)(microtime(true) + 2));
        $this->dbg('SNAPSHOT', 'TCP-Push – Bildabruf gestartet');
        // Only numeric arguments. Do not block the socket or subsequent alarms on camera HTTP.
        if (!IPS_RunScriptText("if (IPS_InstanceExists($id)) REOCAM_PushSnapshot($id, $mask);")) {
            $this->PushSnapshot($mask);
        }
    }

    public function PushSnapshot(int $mask): void
    {
        if (!$this->isActive() || !$this->UsesTcpPush() || $this->restartPending()
            || !$this->ReadPropertyBoolean('ShowSnapshots')) return;
        $start = microtime(true);
        $image = null;
        $saved = [];
        foreach (self::PUSH_IMAGES as $ident => $bit) {
            if (!($mask & $bit) || !$this->snapshotEnabled($ident) || ($ident === 'Besucher' && !$this->visitorEnabled())) continue;
            $id = @$this->GetIDForIdent($ident);
            if (!$id) continue;
            $attr = 'LastSnapshot' . $ident;
            $cooldown = $this->ReadPropertyInteger('SnapshotCooldown');
            if (time() - $this->ReadAttributeInteger($attr) < $cooldown) continue;
            // One frame for all detections in the same alarm. Only serialize media writes.
            $image ??= $this->fetchSnapshot();
            if ($image === null) return;
            $lock = 'REOCAM_' . $this->InstanceID . '_Snapshot_' . $ident;
            if (!IPS_SemaphoreEnter($lock, 10000)) {
                $this->dbg('SNAPSHOT', "$ident – Medienobjekt weiter belegt");
                continue;
            }
            try {
                if (time() - $this->ReadAttributeInteger($attr) < $cooldown) continue;
                $this->storeSnapshot($ident, IPS_GetObject($id)['ObjectPosition'] + 1, $image);
                $this->WriteAttributeInteger($attr, time());
                $saved[] = $ident;
            } finally {
                IPS_SemaphoreLeave($lock);
            }
        }
        if ($saved) $this->dbg('SNAPSHOT', sprintf('TCP-Push – %s gespeichert in %.0f ms',
            implode(', ', $saved), (microtime(true) - $start) * 1000));
    }

    private function CreateSnapshotAtPosition(string $booleanIdent, int $position): void
    {
        if (!$this->snapshotEnabled($booleanIdent)) return;
        if ($booleanIdent === 'Test' && !$this->ReadPropertyBoolean('ShowTestElements')) return;
        if ($booleanIdent === 'Besucher' && !$this->visitorEnabled()) return;
        $lock = 'REOCAM_' . $this->InstanceID . '_Snapshot_' . $booleanIdent;
        if (!IPS_SemaphoreEnter($lock, 0)) return;
        try {
            $attr = 'LastSnapshot' . $booleanIdent;
            if (time() - $this->ReadAttributeInteger($attr) < $this->ReadPropertyInteger('SnapshotCooldown')) return;
            $imageData = $this->fetchSnapshot();
            if ($imageData === null) return;
            $this->storeSnapshot($booleanIdent, $position, $imageData);
            $this->WriteAttributeInteger($attr, time());
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }

    private function storeSnapshot(string $booleanIdent, int $position, string $imageData): void
    {

        $snapshotIdent = "Snapshot_" . $booleanIdent;
        $mediaID = @$this->GetIDForIdent($snapshotIdent);

        if (!$mediaID) {
            $mediaID = IPS_CreateMedia(1);
            IPS_SetParent($mediaID, $this->InstanceID);
            IPS_SetIdent($mediaID, $snapshotIdent);
            IPS_SetPosition($mediaID, $position);
            IPS_SetName($mediaID, "Snapshot von " . $booleanIdent);
            IPS_SetMediaCached($mediaID, false);
            $this->dbg('SNAPSHOT', "Neues Medienobjekt", ['ident' => $snapshotIdent, 'mediaID' => $mediaID]);
        }


        $fileName = $booleanIdent . "_" . $mediaID . ".jpg";
        $filePath = IPS_GetKernelDir() . "media/" . $fileName;


        IPS_SetMediaFile($mediaID, $filePath, false);
        IPS_SetMediaContent($mediaID, base64_encode($imageData));
        IPS_SendMediaEvent($mediaID);

        $this->dbg('SNAPSHOT', "Erstellt", ['boolean' => $booleanIdent, 'file' => $fileName]);

        if ($this->ReadPropertyBoolean('ShowArchives') && $this->ReadPropertyInteger('MaxArchiveImages') > 0) {
            $this->CreateArchiveSnapshot($booleanIdent, $this->CreateOrGetArchiveCategory($booleanIdent), $imageData);
        }
    }

    private function RemoveSnapshots()
    {
        foreach (["Snapshot_Person","Snapshot_Tier","Snapshot_Fahrzeug","Snapshot_Test","Snapshot_Besucher","Snapshot_Bewegung"] as $ident) {
            $mid = @$this->GetIDForIdent($ident);
            if ($mid) IPS_DeleteMedia($mid, true);
        }
    }

    private function CreateOrUpdateArchives()
    {
        foreach (["Person","Tier","Fahrzeug","Bewegung","Besucher","Test"] as $cat) {
            if (isset(self::SNAPSHOT_TYPES[$cat]) && !$this->ReadPropertyBoolean('Capture' . $cat)) continue;
            if ($cat === 'Test' && !$this->ReadPropertyBoolean('ShowTestElements')) continue;
            if ($cat === 'Besucher' && !$this->visitorEnabled()) continue;
            $this->CreateOrGetArchiveCategory($cat);
        }
    }

    private function RemoveArchives()
    {
        foreach (["Person","Tier","Fahrzeug","Bewegung","Besucher","Test"] as $cat) {
            $archiveIdent = "Archive_" . $cat;
            $cid = @$this->GetIDForIdent($archiveIdent);
            if ($cid && IPS_ObjectExists($cid)) {
                foreach (IPS_GetChildrenIDs($cid) as $childID) {
                    if (IPS_MediaExists($childID)) {
                        IPS_DeleteMedia($childID, true);
                    } else {
                        @IPS_DeleteObject($childID);
                    }
                }
                IPS_DeleteCategory($cid);
                $this->dbg('SNAPSHOT', 'Archiv-Kategorie entfernt', ['ident' => $archiveIdent, 'id' => $cid]);
            }
        }
    }

    private function CreateOrGetArchiveCategory(string $booleanIdent)
    {
        $archiveIdent = "Archive_" . $booleanIdent;
        $categoryID = @$this->GetIDForIdent($archiveIdent);
        if (!$categoryID) {
            $categoryID = IPS_CreateCategory();
            IPS_SetParent($categoryID, $this->InstanceID);
            IPS_SetIdent($categoryID, $archiveIdent);
            IPS_SetName($categoryID, "Bildarchiv " . $booleanIdent);
            $pos = [
                "Person" => 22, "Tier" => 27, "Fahrzeug" => 32,
                "Bewegung" => 37, "Besucher" => 42, "Test" => 47
            ][$booleanIdent] ?? 99;
            IPS_SetPosition($categoryID, $pos);
        }
        return $categoryID;
    }

    private function PruneArchive(int $categoryID, string $booleanIdent)
    {
        $maxImages = max(0, (int)$this->ReadPropertyInteger("MaxArchiveImages"));
        $children  = IPS_GetChildrenIDs($categoryID);

        $this->dbg('SNAPSHOT', 'Archiv prüfen', ['cat' => $booleanIdent, 'anzahl' => count($children), 'max' => $maxImages]);

        if (count($children) > $maxImages) {
            usort($children, function ($a, $b) {
                $A = @IPS_GetObject($a) ?: ['ObjectPosition' => 0];
                $B = @IPS_GetObject($b) ?: ['ObjectPosition' => 0];
                return $B['ObjectPosition'] <=> $A['ObjectPosition'];
            });

            while (count($children) > $maxImages) {
                $oldestID = array_shift($children);
                if (@IPS_ObjectExists($oldestID) && IPS_MediaExists($oldestID)) {
                    IPS_DeleteMedia($oldestID, true);
                    $this->dbg('SNAPSHOT', 'Archiv: entfernt', ['id' => $oldestID]);
                }
            }
        }
    }

    private function CreateArchiveSnapshot(string $booleanIdent, int $categoryID, string $imageData): void
    {
        $archiveIdent = "Archive_" . $booleanIdent . "_" . time() . '_' . bin2hex(random_bytes(3));
        $mediaID = IPS_CreateMedia(1);
        IPS_SetParent($mediaID, $categoryID);
        IPS_SetIdent($mediaID, $archiveIdent);
        IPS_SetPosition($mediaID, -time());
        IPS_SetName($mediaID, $booleanIdent . " " . date("Y-m-d H:i:s"));
        IPS_SetMediaCached($mediaID, false);


        $archiveImagePath = IPS_GetKernelDir() . "media/" . $booleanIdent . "_" . $mediaID . ".jpg";


        IPS_SetMediaFile($mediaID, $archiveImagePath, false);
        IPS_SetMediaContent($mediaID, base64_encode($imageData));
        IPS_SendMediaEvent($mediaID);
        $this->dbg('SNAPSHOT', 'Archivbild erstellt', ['boolean' => $booleanIdent, 'mediaID' => $mediaID]);
        $this->PruneArchive($categoryID, $booleanIdent);

    }

    private function CreateOrUpdateStream(string $ident, string $name)
    {
        $mediaID = @$this->GetIDForIdent($ident);
        $existing = $mediaID && IPS_MediaExists($mediaID);
        if (!$existing) {
            $mediaID = IPS_CreateMedia(3);
            IPS_SetParent($mediaID, $this->InstanceID);
            IPS_SetIdent($mediaID, $ident);
            IPS_SetName($mediaID, $name);
            IPS_SetPosition($mediaID, 10);
            IPS_SetMediaCached($mediaID, true);
        }
        $file = $existing ? (string)IPS_GetMedia($mediaID)['MediaFile'] : '';
        $url = $this->GetStreamURL($file);
        if ($file !== $url) IPS_SetMediaFile($mediaID, $url, false);
    }

    private function GetStreamURL(string $existing = ''): string
    {
        $cameraIP = $this->ReadPropertyString("CameraIP");
        $username = rawurlencode($this->ReadPropertyString('Username'));
        $password = rawurlencode($this->ReadPropertyString('Password'));
        $stream = $this->ReadPropertyString('StreamType') === 'main' ? 'main' : 'sub';
        // Keep the working RTSP path of pre-discovery cameras on upgrade.
        if (!$this->ReadPropertyBoolean('ExperimentalNvr') && str_starts_with($existing, 'rtsp://')) {
            $path = parse_url($existing, PHP_URL_PATH);
            if ($path === null || $path === '/h264Preview_01_sub') {
                $suffix = $stream === 'main' ? '' : '/h264Preview_01_sub';
                return sprintf('rtsp://%s:%s@%s:554%s', urlencode($this->ReadPropertyString('Username')),
                    urlencode($this->ReadPropertyString('Password')), $cameraIP, $suffix);
            }
        }
        return sprintf('rtsp://%s:%s@%s:554/Preview_%02d_%s', $username, $password, $cameraIP, $this->channel() + 1, $stream);
    }

    private function fetchSnapshot(bool $video = false): ?string
    {
        if ($video) return $this->requestSnapshot(true);
        // Several alarms may fetch images concurrently. Expire abandoned markers.
        $key = bin2hex(random_bytes(8));
        $this->markSnapshot($key, true);
        try {
            return $this->requestSnapshot(false);
        } finally {
            $this->markSnapshot($key, false);
        }
    }

    private function markSnapshot(string $key, bool $active): void
    {
        $this->pushBufferLock(function () use ($key, $active) {
            $workers = json_decode($this->GetBuffer('SnapshotWorkers'), true) ?: [];
            $workers = array_filter($workers, static fn($until) => $until > time());
            if ($active) $workers[$key] = time() + 30;
            else unset($workers[$key]);
            $this->SetBuffer('SnapshotWorkers', json_encode($workers));
        });
    }

    private function requestSnapshot(bool $video): ?string
    {
        $legacy = $this->ReadPropertyBoolean('LegacySnapshot');
        $compact = $video && $this->GetBuffer('VideoNativeSize') === '1';
        for ($attempt = 0; $attempt < 2; $attempt++) {
            if ($this->restartPending()) return null;
            $params = ['cmd' => 'Snap', 'channel' => $this->channel(), 'rs' => bin2hex(random_bytes(8)),
                'width' => 1024, 'height' => 768];
            if ($compact) unset($params['width'], $params['height']);
            if ($legacy) {
                $params['user'] = $this->ReadPropertyString('Username');
                $params['password'] = $this->ReadPropertyString('Password');
            } else {
                if (!$this->apiEnsureToken()) return null;
                $params['token'] = $this->ReadAttributeString('ApiToken');
            }
            $start = microtime(true);
            $ch = curl_init($this->apiBase() . '/cgi-bin/api.cgi?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986));
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 8,
                CURLOPT_SSL_VERIFYPEER => $this->ReadPropertyBoolean('VerifyTLS'),
                CURLOPT_SSL_VERIFYHOST => $this->ReadPropertyBoolean('VerifyTLS') ? 2 : 0
            ]);
            $raw = curl_exec($ch);
            $http = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $errno = curl_errno($ch);
            curl_close($ch);
            $ok = $http === 200 && is_string($raw) && str_starts_with($raw, "\xFF\xD8\xFF") && str_ends_with($raw, "\xFF\xD9");
            $code = $ok ? null : (json_decode((string)$raw, true)[0]['error']['rspCode'] ?? null);
            $problem = $errno ? "cURL-Fehler $errno" : (is_numeric($code) ? "rspCode=$code" : "HTTP $http, kein gültiges JPEG");
            $this->recordApi($start, $ok, $http > 0 && !$errno, "Snap – $problem", is_numeric($code) || in_array($http, [401, 403], true));
            if ($ok) {
                if ($video && $compact) $this->SetBuffer('VideoNativeSize', '1');
                return $raw;
            }
            if ($video && !$attempt && !$compact && ($http === 400 || ($http === 200 && $code === -4))) {
                // Some cameras reject explicit JPEG dimensions.
                $compact = true;
                continue;
            }
            if ($legacy || $attempt || ($http !== 401 && $code !== -6)) break;
            $this->invalidateToken($params['token']);
        }
        $this->dbg('SNAPSHOT', 'Kein gültiges JPEG', ['http' => $http, 'rspCode' => is_numeric($code) ? (int)$code : null]);
        return null;
    }
}
