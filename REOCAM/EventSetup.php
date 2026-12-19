<?php

trait ReolinkEventSetup
{
    private function eventSetupFields(): array
    {
        $fields = [['type'=>'ValidationTextBox','name'=>'EventConsent','caption'=>'','visible'=>false]];
        foreach (['Socket'=>'Client Socket löschen','Hook'=>'Webhook deaktivieren'] as $kind=>$caption) {
            $fields[] = ['type'=>'PopupAlert','name'=>'Clean'.$kind,'visible'=>false,'popup'=>[
                'caption'=>$caption.'?', 'closeCaption'=>'Behalten',
                'items'=>[['type'=>'Label','name'=>'Clean'.$kind.'Text','caption'=>'']],
                'buttons'=>[['caption'=>$caption,
                    'onClick'=>'IPS_RequestAction($id, "ConfirmEventMode", json_encode(["'.$kind.'", $EventConsent]));']]
            ]];
        }
        return $fields;
    }

    // Only the form in which the selection was made receives the one-use token.
    private function askEventMode(string $value): void
    {
        $input = json_decode($value, true);
        if (!is_array($input) || !is_string($input[0] ?? null) || !is_string($input[1] ?? null)) return;
        [$choice,$host] = $input;
        if (!in_array($choice, array_column($this->eventOptions(),'value'), true)) return;
        $mode = match ($choice) {
            'default' => $this->eventMode(), 'setup' => 'tcp', default => $choice
        };
        $this->previewEvents($mode);
        if ($choice === 'setup') $this->UpdateFormField('EventMode','value',$this->ReadPropertyString('EventMode'));
        $id = IPS_GetInstance($this->InstanceID)['ConnectionID'];
        $plan = ['token'=>bin2hex(random_bytes(16)), 'mode'=>$mode, 'host'=>trim($host), 'parent'=>$id,
            'setup'=>$mode === 'tcp' && !$id && in_array($choice,['tcp','setup'],true), 'offer'=>'', 'cleanup'=>false];
        $text = '';
        if ($plan['host'] === trim($this->ReadPropertyString('CameraIP')) && $this->eventMode() !== $mode) {
            if ($this->UsesTcpPush() && $id && $this->removableSocket($id)) {
                $plan['offer'] = 'Socket';
                $plan['proof'] = $this->ReadAttributeString('ManagedPushSocket');
                $text = 'Den von dieser Kamera erstellten Client Socket #'.$id.' beim Übernehmen trennen und löschen?';
            } elseif ($mode === 'tcp' && $this->eventMode() === 'webhook' && $this->hasManagedHook()) {
                $plan['offer'] = 'Hook';
                $plan['proof'] = $this->ReadAttributeString('ManagedCameraHook');
                $text = 'Den vom Modul eingerichteten Kamera-Webhook nach bestätigtem TCP-Ereignisabo deaktivieren?';
            }
        }
        $this->SetBuffer('EventPlan', json_encode($plan));
        $this->UpdateFormField('EventConsent','value',$plan['token']);
        if ($text !== '') {
            $this->UpdateFormField('Clean'.$plan['offer'].'Text','caption',$text);
            $this->UpdateFormField('Clean'.$plan['offer'],'visible',true);
        }
    }

    private function confirmEventMode(string $value): void
    {
        $plan = json_decode($this->GetBuffer('EventPlan'),true);
        if (!$plan || !$plan['offer'] || json_decode($value,true) !== [$plan['offer'],$plan['token']]) return;
        $plan['cleanup'] = true;
        $this->SetBuffer('EventPlan', json_encode($plan));
        $this->UpdateFormField('Clean'.$plan['offer'],'visible',false);
    }

    private function applyEventConsent(): void
    {
        $plan = json_decode($this->GetBuffer('EventPlan'),true);
        if (!$plan || $plan['token'] !== $this->ReadPropertyString('EventConsent')) return;
        $this->SetBuffer('EventPlan','');
        $host = trim($this->ReadPropertyString('CameraIP'));
        if ($plan['mode'] !== $this->eventMode() || $host === '' || $plan['host'] !== $host
            || !filter_var($host,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)) return;
        $lock = 'REOCAM_Socket_' . md5(strtolower($host));
        if (!IPS_SemaphoreEnter($lock, 1000)) return;
        try {
            if ($plan['setup'] && !IPS_GetInstance($this->InstanceID)['ConnectionID']) {
                $this->setupPushSocket($host);
            }
            if (!$plan['cleanup']) return;
            if ($plan['offer'] === 'Socket' && !$this->UsesTcpPush()
                && $plan['proof'] === $this->ReadAttributeString('ManagedPushSocket')) {
                $id = $plan['parent'];
                if ($this->removableSocket($id) && IPS_DisconnectInstance($this->InstanceID)
                    && $this->removableSocket($id, true) && IPS_DeleteInstance($id)) {
                    $this->WriteAttributeString('ManagedPushSocket','');
                } else {
                    $this->dbg('TCP','Client Socket beibehalten. Zuordnung oder Nutzung prüfen.');
                }
            } elseif ($plan['offer'] === 'Hook' && $this->UsesTcpPush() && $this->hasManagedHook()
                && $plan['proof'] === $this->ReadAttributeString('ManagedCameraHook')) {
                $this->SetBuffer('PauseHookAfterPush',$plan['proof']);
            }
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }

    private function setupPushSocket(string $host): void
    {
        $matches = [];
        foreach (IPS_GetInstanceListByModuleID(self::PUSH_SOCKET) as $id) {
            if (IPS_GetProperty($id,'Host') === $host && IPS_GetProperty($id,'Port') === 9000) $matches[] = $id;
        }
        if (count($matches) > 1) {
            $this->showEventStatus('Mehrere passende Client Sockets. Bitte in Symcon zuordnen.');
            return;
        }
        $id = $matches[0] ?? 0;
        if (!$id) {
            $id = IPS_CreateInstance(self::PUSH_SOCKET);
            if (!$id) return;
            $device = $this->ReadPropertyBoolean('ExperimentalNvr') ? 'NVR · '.$host : (trim(IPS_GetName($this->InstanceID)) ?: $host);
            if (!IPS_SetName($id,'Reolink · '.$device) || !IPS_SetProperty($id,'Host',$host)
                || !IPS_SetProperty($id,'Port',9000) || !IPS_SetProperty($id,'Open',true) || !IPS_ApplyChanges($id)) {
                $this->dbg('TCP','Einrichtung fehlgeschlagen. Client Socket #'.$id.' prüfen.');
                return;
            }
            $this->WriteAttributeString('ManagedPushSocket',$this->socketProof($id));
        }
        if (!IPS_GetInstance($this->InstanceID)['ConnectionID'] && !IPS_HasChanges($id)) {
            $ok = IPS_ConnectInstance($this->InstanceID,$id);
            $this->dbg('TCP','Client Socket #'.$id.($ok?' zugeordnet':' nicht verbunden'));
        }
    }

    private function socketProof(int $id): string
    {
        return hash('sha256',json_encode([$id,IPS_GetName($id),IPS_GetInstance($id)['InstanceChanged'],
            IPS_GetConfiguration($id),IPS_GetParent($id)]));
    }

    private function removableSocket(int $id, bool $detached = false): bool
    {
        if (!$id || $this->ReadAttributeString('ManagedPushSocket') === '' || !IPS_InstanceExists($id)
            || IPS_GetInstance($this->InstanceID)['ConnectionID'] !== ($detached ? 0 : $id)
            || IPS_GetInstance($id)['ModuleInfo']['ModuleID'] !== self::PUSH_SOCKET
            || IPS_GetProperty($id,'Host') !== trim($this->ReadPropertyString('CameraIP'))
            || IPS_HasChanges($id) || IPS_GetChildrenIDs($id)
            || $this->socketProof($id) !== $this->ReadAttributeString('ManagedPushSocket')) return false;
        foreach (IPS_GetInstanceList() as $other) {
            if ($other !== $this->InstanceID && IPS_GetInstance($other)['ConnectionID'] === $id) return false;
            if (in_array($id,IPS_GetReferenceList($other),true)) return false;
        }
        foreach (IPS_GetLinkList() as $link) if (IPS_GetLink($link)['TargetID'] === $id) return false;
        return true;
    }

    private function hookProof(array $slot): string
    {
        ksort($slot);
        return hash('sha256', json_encode([$this->ReadPropertyString('CameraIP'),$slot]));
    }

    private function rememberCameraHook(array $slot): void
    {
        $this->WriteAttributeString('ManagedCameraHook', json_encode([
            'host'=>$this->ReadPropertyString('CameraIP'), 'index'=>$slot['index'],
            'enabled'=>$slot['indexEnable'], 'proof'=>$this->hookProof($slot)
        ]));
    }

    private function ownedHook(array $slot): bool
    {
        $saved = json_decode($this->ReadAttributeString('ManagedCameraHook'),true);
        return !$this->ReadPropertyBoolean('ExperimentalNvr') && ($saved['proof'] ?? '') === $this->hookProof($slot);
    }

    private function hasManagedHook(): bool
    {
        $saved = json_decode($this->ReadAttributeString('ManagedCameraHook'),true);
        return !$this->ReadPropertyBoolean('ExperimentalNvr') && ($saved['enabled'] ?? null) === 1
            && $saved['host'] === $this->ReadPropertyString('CameraIP');
    }

    private function setHookEnabled(array $slot, int $enabled): string
    {
        if (!$this->ownedHook($slot)) return 'Webhook unverändert.';
        $slot['indexEnable'] = $enabled;
        $write = array_intersect_key($slot,array_flip(['index','hookUrl','bCustom','hookBody','indexEnable']));
        $write += ['channel'=>0,'bCustom'=>0,'hookBody'=>''];
        $result = $this->apiCall([['cmd'=>'SetWebHook','action'=>0,'param'=>['WebHook'=>$write]]],'HOOK-SET',true);
        $actual = $result ? ($this->cameraWebhooks()[$slot['index']] ?? []) : [];
        if ($this->hookProof($actual) !== $this->hookProof($slot)) return 'Webhook-Änderung nicht bestätigt.';
        $this->rememberCameraHook($actual);
        return $enabled ? 'Webhook wieder aktiviert.' : 'Webhook deaktiviert.';
    }

    private function pauseConfirmedHook(): void
    {
        $proof = $this->GetBuffer('PauseHookAfterPush');
        $this->SetBuffer('PauseHookAfterPush','');
        if (!$this->UsesTcpPush() || !$this->hasManagedHook() || !$this->validSocket()
            || $proof !== $this->ReadAttributeString('ManagedCameraHook')) return;
        $lock = 'REOCAM_HOOK_' . hash('sha256', trim($this->ReadPropertyString('CameraIP')));
        if (!IPS_SemaphoreEnter($lock, 0)) return;
        try {
            $index = json_decode($proof,true)['index'];
            $slot = $this->cameraWebhooks()[$index] ?? [];
            if ($this->ownedHook($slot) && $this->UsesTcpPush() && $this->validSocket()) {
                $this->dbg('WEBHOOK',$this->setHookEnabled($slot,0));
            } else {
                $this->dbg('WEBHOOK','Webhook nicht eindeutig zugeordnet. Keine Änderung.');
            }
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }
}
