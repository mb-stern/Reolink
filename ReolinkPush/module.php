<?php

// Compatibility for installations that already have a receiver from development.
// Keep the old GUID loadable without starting a second login on the same socket.
class ReolinkEventReceiver extends IPSModuleStrict
{
    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyString('Host', '');
        $this->RegisterPropertyString('Account', '');
        $this->RegisterTimer('Maintain', 0, '');
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        $this->SetTimerInterval('Maintain', 0);
        $this->SetBuffer('Key', '');
        $this->SetStatus(104);
    }

    public function GetConfigurationForm(): string
    {
        return json_encode(['elements'=>[['type'=>'Label', 'caption'=>
            'Stillgelegt. Die Kamera verwendet den Symcon Client Socket direkt. Nach Prüfung der Verbindung kann diese alte Instanz entfernt werden. Den Client Socket behalten.']]]);
    }

    public function ReceiveData(string $JSONString): string
    {
        return '';
    }
}
