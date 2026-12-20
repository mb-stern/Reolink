<?php

require_once __DIR__ . '/MotionLighting.php';
require_once __DIR__ . '/Runtime.php';
require_once __DIR__ . '/Events.php';
require_once __DIR__ . '/Tcp.php';
require_once __DIR__ . '/Nvr.php';
require_once __DIR__ . '/Media.php';
require_once __DIR__ . '/Api.php';
require_once __DIR__ . '/Extras.php';
require_once __DIR__ . '/Ptz.php';

final class ReolinkTimerExpired extends RuntimeException {}

class Reolink extends IPSModuleStrict
{
    use ReolinkExtras, ReolinkMotionLighting, ReolinkEvents, ReolinkTcp;
    use ReolinkNvr, ReolinkRuntime, ReolinkMedia, ReolinkApi, ReolinkPtz;
    /**
     * Zentrale API-Definitionen.
     * versioned=true: V20/Legacy wird über apiProbe() erkannt.
     * versioned=false: normaler Get/Set-Befehl ohne V20-Umschaltung.
     */
    private const API_DEFS = [
        'email' => [
            'prop'       => 'EnableApiEmail',
            'label'      => 'E-Mail Alarm',
            'getV20'     => 'GetEmailV20',
            'setV20'     => 'SetEmailV20',
            'getLegacy'  => 'GetEmail',
            'setLegacy'  => 'SetEmail',
            'node'       => 'Email',
            'actionGet'  => 0,
            'actionSet'  => 0,
            'paramGet'   => ['channel' => 0],
            'versioned'  => true,
        ],
        'ftp' => [
            'prop'       => 'EnableApiFTP',
            'label'      => 'FTP Upload',
            'getV20'     => 'GetFtpV20',
            'setV20'     => 'SetFtpV20',
            'getLegacy'  => 'GetFtp',
            'setLegacy'  => 'SetFtp',
            'node'       => 'Ftp',
            'actionGet'  => 0,
            'actionSet'  => 0,
            'paramGet'   => ['channel' => 0],
            'versioned'  => true,
        ],
        'record' => [
            'prop'       => 'EnableApiRecord',
            'label'      => 'Aufnahme / Record',
            'getV20'     => 'GetRecV20',
            'setV20'     => 'SetRecV20',
            'getLegacy'  => 'GetRec',
            'setLegacy'  => 'SetRec',
            'node'       => 'Rec',
            'actionGet'  => 1,
            'actionSet'  => 0,
            'paramGet'   => ['channel' => 0],
            'versioned'  => true,
        ],
        'alarm' => [
            'prop'       => 'EnableApiSiren',
            'label'      => 'Sirene / AudioAlarm',
            'getV20'     => 'GetAudioAlarmV20',
            'setV20'     => 'SetAudioAlarmV20',
            'getLegacy'  => 'GetAudioAlarm',
            'setLegacy'  => 'SetAudioAlarm',
            'node'       => 'Audio',
            'actionGet'  => 1,
            'actionSet'  => 0,
            'paramGet'   => ['channel' => 0],
            'versioned'  => true,
        ],
        'whiteLed' => [
            'prop'       => 'EnableApiWhiteLed',
            'label'      => 'Spotlight / Weißlicht',
            'get'        => 'GetWhiteLed',
            'set'        => 'SetWhiteLed',
            'node'       => 'WhiteLed',
            'actionGet'  => 0,
            'actionSet'  => 0,
            'paramGet'   => ['channel' => 0],
            'versioned'  => false,
        ],
        'ir' => [
            'prop'       => 'EnableApiIR',
            'label'      => 'IR-Beleuchtung',
            'get'        => 'GetIrLights',
            'set'        => 'SetIrLights',
            'node'       => 'IrLights',
            'actionGet'  => 0,
            'actionGetFallback' => 1,
            'actionSet'  => 0,
            'paramGet'   => ['channel' => 0],
            'versioned'  => false,
        ],
        'sensitivityMd' => [
            'prop'       => 'EnableApiSensitivity',
            'label'      => 'MD-Sensitivität',
            'getV20'     => 'GetMdAlarm',
            'setV20'     => 'SetMdAlarm',
            'getLegacy'  => 'GetAlarm',
            'setLegacy'  => 'SetAlarm',
            'nodeV20'    => 'MdAlarm',
            'nodeLegacy' => 'Alarm',
            'actionGet'  => 1,
            'actionGetFallback' => 0,
            'actionSet'  => 0,
            'paramGet'   => ['channel' => 0],
            'versioned'  => true,
        ],
        'sensitivityAi' => [
            'prop'       => 'EnableApiSensitivity',
            'label'      => 'AI-Sensitivität',
            'get'        => 'GetAiAlarm',
            'set'        => 'SetAiAlarm',
            'node'       => null,
            'actionGet'  => 0,
            'actionSet'  => 0,
            'paramGet'   => ['channel' => 0],
            'versioned'  => false,
        ],
        'push' => [
            'prop'       => 'EnableApiPush',
            'label'      => 'Push-Benachrichtigung',
            'getV20'     => 'GetPushV20',
            'setV20'     => 'SetPushV20',
            'getLegacy'  => 'GetPush',
            'setLegacy'  => 'SetPush',
            'node'       => 'Push',
            'actionGet'  => 0,
            'actionSet'  => 0,
            'paramGet'   => ['channel' => 0],
            'versioned'  => true,
        ],
        'aiCfg' => [
            'prop'       => 'EnableApiAutoTracking',
            'label'      => 'Auto-Tracking',
            'get'        => 'GetAiCfg',
            'set'        => 'SetAiCfg',
            'node'       => null,
            'actionGet'  => 0,
            'actionSet'  => 0,
            'paramGet'   => ['channel' => 0],
            'versioned'  => false,
        ],
    ];

    /**
     * Zentrales Lese-Mapping: Welche Variable wird aus welchem JSON-Pfad befüllt.
     * paths = Fallback-Reihenfolge, falls Firmware V20/Legacy unterschiedlich liefert.
     * type  = Ziel-/Umwandlungstyp.
     */
    private const API_READ_MAP = [
        'whiteLed' => [
            'WhiteLed' => ['paths' => [['state']],  'type' => 'bool'],
            'Mode'     => ['paths' => [['mode']],   'type' => 'int'],
            'Bright'   => ['paths' => [['bright']], 'type' => 'int'],
        ],
        'email' => [
            'EmailNotify'   => ['paths' => [['enable'], ['schedule', 'enable']], 'type' => 'bool'],
            'EmailInterval' => ['paths' => [['interval'], ['intervalSec']],       'type' => 'emailInterval'],
            'EmailContent'  => ['method' => 'apiReadEmailContentMode',            'type' => 'int'],
        ],
        'ftp' => [
            'FTPEnabled' => ['paths' => [['enable'], ['schedule', 'enable']], 'type' => 'bool'],
        ],
        'alarm' => [
            'SirenEnabled' => ['paths' => [['enable'], ['schedule', 'enable']], 'type' => 'bool'],
        ],
        'record' => [
            'RecEnabled' => ['paths' => [['enable'], ['schedule', 'enable']], 'type' => 'bool'],
        ],
        'ir' => [
            'IRLights' => ['paths' => [['state']], 'type' => 'irMode'],
        ],
        'push' => [
            'PushNotify' => ['paths' => [['enable'], ['schedule', 'enable']], 'type' => 'bool'],
        ],
        'aiCfg' => [
            'AutoTracking'     => ['paths' => [['bSmartTrack'], ['aiTrack']], 'type' => 'bool'],
            'AutoTrackPerson'  => ['paths' => [['trackType', 'people']],     'type' => 'bool'],
            'AutoTrackVehicle' => ['paths' => [['trackType', 'vehicle']],    'type' => 'bool'],
            'AutoTrackAnimal'  => ['paths' => [['trackType', 'dog_cat']],    'type' => 'bool'],
        ],
    ];

    /**
     * Zentrales Schreib-Mapping: Welche Variable schreibt auf welchen API-Pfad.
     * payloads = Fallback-Reihenfolge, falls Firmware direkte Felder oder schedule.* erwartet.
     */
    private const API_WRITE_MAP = [
        'whiteLed' => [
            'WhiteLed' => ['payloads' => [[['state']]],  'type' => 'bool'],
            'Mode'     => ['payloads' => [[['mode']]],   'type' => 'int'],
            'Bright'   => ['payloads' => [[['bright']]], 'type' => 'int'],
        ],
        'email' => [
            'EmailNotify'   => ['payloads' => [[['enable']]], 'type' => 'bool'],
        ],
        'ftp' => [
            'FTPEnabled' => ['payloads' => [[['enable']]], 'type' => 'bool'],
        ],
        'alarm' => [
            'SirenEnabled' => ['payloads' => [[['enable']]], 'type' => 'bool'],
        ],
        'record' => [
            'RecEnabled' => ['payloads' => [[['enable']]], 'type' => 'bool'],
        ],
        'ir' => [
            'IRLights' => ['payloads' => [[['state']]], 'type' => 'irModeString'],
        ],
        'push' => [
            'PushNotify' => ['method' => 'apiWritePushPayloads'],
        ],
        'sensitivityMd' => [
            'MdDetectionArea' => ['method' => 'apiWriteMdDetectionArea'],
        ],
        'aiCfg' => [
            'AutoTracking'     => ['method' => 'apiWriteAiCfgMasterPayloads'],
            'AutoTrackPerson'  => ['method' => 'apiWriteAiCfgPersonPayloads'],
            'AutoTrackVehicle' => ['method' => 'apiWriteAiCfgVehiclePayloads'],
            'AutoTrackAnimal'  => ['method' => 'apiWriteAiCfgAnimalPayloads'],
        ],
    ];

    /**
     * Zentrale Action-Definition: einfache RequestAction-Zweige laufen hierüber.
     * Spezialfälle bleiben in RequestAction separat.
     */
    private const API_ACTION_MAP = [
        'WhiteLed'      => ['domain' => 'whiteLed', 'type' => 'bool'],
        'Mode'          => ['domain' => 'whiteLed', 'type' => 'int'],
        'Bright'        => ['domain' => 'whiteLed', 'type' => 'int'],
        'EmailNotify'   => ['domain' => 'email',    'type' => 'bool'],
        'EmailInterval' => ['domain' => 'email',    'type' => 'int'],
        'EmailContent'  => ['domain' => 'email',    'type' => 'int'],
        'FTPEnabled'    => ['domain' => 'ftp',      'type' => 'bool'],
        'SirenEnabled'  => ['domain' => 'alarm',    'type' => 'bool'],
        'RecEnabled'    => ['domain' => 'record',   'type' => 'bool'],
        'IRLights'      => ['domain' => 'ir',       'type' => 'int'],
        'PushNotify'   => ['domain' => 'push',     'type' => 'bool'],
        'MdDetectionArea' => ['domain' => 'sensitivityMd', 'type' => 'bool'],
        'AutoTracking'  => ['domain' => 'aiCfg',    'type' => 'bool'],
        'AutoTrackPerson'  => ['domain' => 'aiCfg', 'type' => 'bool'],
        'AutoTrackVehicle' => ['domain' => 'aiCfg', 'type' => 'bool'],
        'AutoTrackAnimal'  => ['domain' => 'aiCfg', 'type' => 'bool'],
    ];

    // Selected API settings and their readers. Intervals are defined in pollInterval().
    private const API_POLL_MAP = [
        'IR'           => ['property' => 'EnableApiIR',           'domain' => 'ir'],
        'WhiteLed'     => ['property' => 'EnableApiWhiteLed',     'domain' => 'whiteLed'],
        'Email'        => ['property' => 'EnableApiEmail',        'domain' => 'email'],
        'Push'         => ['property' => 'EnableApiPush',         'domain' => 'push'],
        'FTP'          => ['property' => 'EnableApiFTP',          'domain' => 'ftp'],
        'Sensitivity'  => ['property' => 'EnableApiSensitivity',  'method' => 'UpdateSensitivityStatus'],
        'Siren'        => ['property' => 'EnableApiSiren',        'domain' => 'alarm'],
        'Record'       => ['property' => 'EnableApiRecord',       'domain' => 'record'],
        'AutoTracking' => ['property' => 'EnableApiAutoTracking', 'domain' => 'aiCfg'],
        'AiSensitivityPerson' => ['property'=>'EnableApiSensitivity', 'method'=>'UpdateAiSensitivityStatus', 'args'=>['AiSensitivityPerson']],
        'AiSensitivityVehicle'=> ['property'=>'EnableApiSensitivity', 'method'=>'UpdateAiSensitivityStatus', 'args'=>['AiSensitivityVehicle']],
        'AiSensitivityAnimal' => ['property'=>'EnableApiSensitivity', 'method'=>'UpdateAiSensitivityStatus', 'args'=>['AiSensitivityAnimal']],
        'PTZ'          => ['property' => 'EnableApiPTZ',          'method' => 'CreateOrUpdatePTZHtml', 'args' => [false]],
    ];

    public function Create(): void
    {
        parent::Create();
        $this->SetBuffer('TimerGeneration', bin2hex(random_bytes(12)));
        $this->CreateMotionLighting();
        $this->registerRuntime();
        $this->RegisterPropertyString('ApiSelection','[]');
        $this->RegisterPropertyBoolean('ApiDiagnostics', false);
        $this->RegisterAttributeString('ApiDefaults', '');

        // Basis
        $this->RegisterPropertyString("CameraIP", "");
        $this->RegisterPropertyString("Username", "");
        $this->RegisterPropertyString("Password", "");
        $this->RegisterPropertyString("StreamType", "sub");
        $this->RegisterPropertyBoolean("InstanceStatus", true);

        // Sichtbarkeit / UI
        $this->RegisterPropertyBoolean("ShowMoveVariables", true);
        $this->RegisterPropertyBoolean("ShowSnapshots", true);
        foreach (self::SNAPSHOT_TYPES as $ident => $_) {
            $this->RegisterPropertyBoolean('Capture' . $ident, true);
        }
        $this->RegisterPropertyBoolean("ShowArchives", true);
        $this->RegisterPropertyBoolean("ShowTestElements", false);
        $this->RegisterPropertyBoolean("ShowVisitorElements", false);
        $this->RegisterAttributeString('DoorbellSource','');

        // Polling
        $this->RegisterPropertyBoolean("EnablePolling", false);
        $this->RegisterPropertyBoolean('EnableTcpPush', false);
        $this->RegisterPropertyInteger("PollingInterval", 2);

        // API-Feature-Schalter
        $this->RegisterPropertyBoolean("EnableApiWhiteLed", true);
        $this->RegisterPropertyBoolean("EnableApiEmail", true);
        $this->RegisterPropertyBoolean("EnableApiPTZ", false);
        $this->RegisterPropertyBoolean("EnableApiFTP", true);
        $this->RegisterPropertyBoolean('EnableApiSensitivity', true);
        $this->RegisterPropertyBoolean('EnableApiSiren', true); 
        $this->RegisterPropertyBoolean('EnableApiRecord', true);
        $this->RegisterPropertyBoolean("EnableApiIR", true);
        $this->RegisterPropertyBoolean("EnableApiPush", true);
        $this->RegisterPropertyBoolean('EnableFirmwareVariables', true);
        $this->RegisterPropertyBoolean("UseHttps", false);
        $this->RegisterPropertyBoolean("EnableApiAutoTracking", false);

        // Archiv
        $this->RegisterPropertyInteger("MaxArchiveImages", 20);

        // Attribute
        $this->RegisterAttributeBoolean("TokenRefreshing", false);
        $this->RegisterAttributeInteger("ApiTokenExpiresAt", 0);
        $this->RegisterAttributeString('VideoReadKey', '');
        $this->RegisterAttributeString("CurrentHook", "");
        $this->RegisterAttributeString("ApiToken", "");
        $this->RegisterAttributeString("PtzStyle", "");
        $this->RegisterAttributeString("PtzPresetsCache", "");
        $this->RegisterAttributeString("AbilityCache", "");
        $this->RegisterAttributeInteger("ExecLastTs", 0);
        $this->RegisterAttributeString('ApiVersionCache', '{}');
        $this->RegisterAttributeString('ApiCache', '{}');
        foreach (['ExtraSeen','FeatureErrors','PushCfgSource','PushCfgRetry','LedReadOnly'] as $key) {
            $this->RegisterAttributeString($key, '');
        }
        $this->RegisterAttributeString('ReadSupport', '{}');
        $this->RegisterAttributeInteger('FeatureCursor', 0);
        $this->RegisterAttributeInteger('LastFeatureCheck', 0);
        $this->RegisterPropertyString('RebootSchedule', 'off');
        $this->RegisterPropertyInteger('RebootHour', 4);
        $this->RegisterAttributeInteger('LastRebootAttempt', 0);
        $this->RegisterAttributeString('RestartMonitor', '');
        $this->RegisterTimer('RebootCheck', 0, 'REOCAM_CheckCameraRestart($_IPS["TARGET"]);');
        $this->RegisterTimer('MotionSnapshot', 0, 'REOCAM_FlushMotionSnapshot($_IPS[\'TARGET\']);');
        $this->RegisterTimer('Maintain', 0, 'REOCAM_Maintain($_IPS[\'TARGET\']);');
        $this->RegisterTimer('FeatureCheck', 0, 'REOCAM_CheckNextFeature($_IPS[\'TARGET\']);');
        $this->RegisterAttributeString('DevInfoCache', '');
        $this->RegisterAttributeString('ModelImageCache', '{}');
        $this->RegisterAttributeInteger('DevInfoLastRefresh', 0);
        $this->RegisterAttributeInteger('FirmwareLastCheckTs', 0);
        $this->RegisterAttributeInteger('ApiConnectionFailures', 0);
        $this->RegisterAttributeString('ApiMinuteCounts', '{}');
        $this->RegisterAttributeInteger('LastTokenErrorTs', 0);
        $this->RegisterAttributeInteger('ApiQueueIndex', 0);
        $this->RegisterAttributeString('MdAlarmScopeBackup', '');
        $this->RegisterAttributeString('ManagedOptions', '{}');

        // Hook-Adresse (ohne /hook/)
        $address = 'reolink_' . $this->InstanceID;   
        $this->RegisterHook($address);
        $this->WriteAttributeString('CurrentHook', '/hook/' . $address);

        // Timer
        $this->RegisterTimer("Person_Reset",   0, 'REOCAM_ResetMoveTimer($_IPS[\'TARGET\'], "Person");');
        $this->RegisterTimer("Tier_Reset",     0, 'REOCAM_ResetMoveTimer($_IPS[\'TARGET\'], "Tier");');
        $this->RegisterTimer("Fahrzeug_Reset", 0, 'REOCAM_ResetMoveTimer($_IPS[\'TARGET\'], "Fahrzeug");');
        $this->RegisterTimer("Bewegung_Reset", 0, 'REOCAM_ResetMoveTimer($_IPS[\'TARGET\'], "Bewegung");');
        $this->RegisterTimer("Test_Reset",     0, 'REOCAM_ResetMoveTimer($_IPS[\'TARGET\'], "Test");');
        $this->RegisterTimer("Besucher_Reset", 0, 'REOCAM_ResetMoveTimer($_IPS[\'TARGET\'], "Besucher");');
        $this->RegisterTimer("PollingTimer",      0, 'REOCAM_Polling($_IPS[\'TARGET\']);');
        $this->RegisterTimer("ApiRequestTimer",   0, 'REOCAM_ExecuteApiRequests($_IPS[\'TARGET\'], false);');
        $this->RegisterTimer("TokenRenewalTimer", 0, 'REOCAM_GetToken($_IPS[\'TARGET\']);');
        $this->RegisterTimer("FirmwareCheckTimer", 0, 'REOCAM_FirmwareCheckTimer($_IPS[\'TARGET\']);');

    }

    public function Migrate(string $JSONData): string
    {
        parent::Migrate($JSONData);
        $data = json_decode($JSONData);
        if (!is_object($data)) return '';
        if (($data->configuration ?? []) === []) $data->configuration = new stdClass();
        $config = $data->configuration;
        if (!is_object($config)) return '';

        // Only existing instances pass through Migrate. Preserve their former implicit limit.
        $missingBatchSize = !property_exists($config, 'BatchSize');
        if ($missingBatchSize) $config->BatchSize = 3;
        if (property_exists($config, 'ApiDiagnostics')) return $missingBatchSize ? json_encode($data) : '';

        // Older releases used a table row, or always registered diagnostics.
        $stored = $data->attributes->ManagedOptions ?? '{}';
        $options = is_string($stored) ? json_decode($stored, true) : (array)$stored;
        $enabled = $options['ApiDiagnostics'] ?? (bool)@$this->GetIDForIdent('ApiOnline');
        $storedRows = $config->ApiSelection ?? '[]';
        $rows = is_string($storedRows) ? json_decode($storedRows) : $storedRows;
        if (is_array($rows)) {
            foreach ($rows as $index => $row) {
                if (($row->option ?? '') !== 'ApiDiagnostics' || !is_bool($row->active ?? null)) continue;
                $enabled = $row->active;
                unset($rows[$index]);
                $config->ApiSelection = json_encode(array_values($rows));
                break;
            }
        }
        $config->ApiDiagnostics = (bool)$enabled;
        return json_encode($data);
    }

    // On upgrade there is no baseline. Only an explicit on -> off transition
    // may remove previously managed objects, never a reload of the same options.
    private function managedOptions(): array
    {
        $options = [];
        foreach (['ShowMoveVariables','ShowSnapshots','ShowArchives','ShowTestElements','ShowVisitorElements','ExperimentalNvr','ApiDiagnostics'] as $key) {
            $options[$key] = $this->ReadPropertyBoolean($key);
        }
        foreach (self::OPTIONS as $key=>$details) $options[$key] = $this->selected($key);
        return $options;
    }

    private function disabledOptions(array $current): array
    {
        $previous = json_decode($this->ReadAttributeString('ManagedOptions'), true);
        $disabled = [];
        foreach ($current as $key => $enabled) {
            if (!$enabled && ($previous[$key] ?? false) === true) $disabled[$key] = true;
        }
        return $disabled;
    }

    private function deviceLines(array $dev): array
    {
        $hint = json_decode($this->ReadPropertyString('DiscoveryInfo'), true);
        if (($hint['ip'] ?? null) !== trim($this->ReadPropertyString('CameraIP'))
            || (($hint['channel'] ?? null) !== null && $hint['channel'] !== $this->channel())) $hint = [];
        $nvr = $this->ReadPropertyBoolean('ExperimentalNvr');
        $model = $dev['model'] ?? '';
        if (!$model && ($hint['model'] ?? '–') !== '–' && !isset($hint['channel'])) $model = $hint['model'];
        $lines = [];
        if ($model) $lines[] = ($nvr ? 'NVR: ' : 'Gerät: ') . $model;
        if (!$dev && !empty($hint['name'])) $lines[] = 'Gefunden: ' . $hint['name'];
        if ($nvr) {
            $camera = $this->DiscoveryModels()[$this->channel()] ?? (isset($hint['channel']) ? $hint['model'] : '–');
            if ($camera !== '–') $lines[] = 'Kamera: ' . $camera;
        }
        foreach (['firmVer'=>'Firmware', 'hardVer'=>'HW', 'buildDay'=>'Build', 'serial'=>'Seriennr.', 'detail'=>'Detail'] as $key=>$title) {
            if (!empty($dev[$key])) $lines[] = $title . ': ' . ($key === 'buildDay' ? preg_replace('/^build /i', '', $dev[$key]) : $dev[$key]);
        }
        if (!$dev) $lines[] = $this->ReadPropertyString('Username') === '' || $this->ReadPropertyString('Password') === ''
            ? 'Gerätedetails nach erfolgreicher Anmeldung verfügbar.' : 'Keine Gerätedaten erhalten. Verbindung prüfen.';
        return array_pad($lines, 7, '');
    }

    private function updateDeviceHeader(array $dev, bool $firmware = true): void
    {
        foreach ($this->deviceLines($dev) as $i=>$line) {
            $this->UpdateFormField('DevLine' . ($i + 1), 'caption', $line);
            $this->UpdateFormField('DevLine' . ($i + 1), 'visible', $line !== '');
        }
        if ($firmware) $this->UpdateFormField('FirmwareCheck', 'caption', $this->FirmwareCheckMessage($dev, $this->FirmwareCheck($dev)));
    }

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        if ($this->ReadAttributeString('ApiDefaults') === '') {
            $this->WriteAttributeString('ApiDefaults', $this->usesLegacyApiDefaults() ? 'legacy' : 'off');
        }
        $this->SetBuffer('TimerGeneration', bin2hex(random_bytes(12)));
        $this->WriteAttributeBoolean('TokenRefreshing', false);
        $this->SetTimerInterval('RebootCheck', 0);
        $this->SetTimerInterval('Maintain', 0);
        $this->setMotionDeadlines([]);
        $this->resetSession();
        $this->stopFeatureCheck();

        $enabled = $this->ReadPropertyBoolean("InstanceStatus");
        $options = $this->managedOptions();
        $disabled = $this->disabledOptions($options);
        // Create the selected objects before any network access, even with no camera response.
        $syncApi = $enabled || json_decode($this->ReadPropertyString('ApiSelection'), true)
            || array_intersect_key($disabled, self::OPTIONS);
        if ($syncApi) {
            $this->CreateOrUpdateApiVariablesUnified($disabled);
            $this->configureExtras($disabled);
        }
        if (!$enabled) {
            $this->configureDiagnosticVariables($options['ApiDiagnostics']);
            if ($syncApi) {
                // Leave motion and media changes pending until activation.
                $previous = json_decode($this->ReadAttributeString('ManagedOptions'), true);
                $saved = array_intersect_key($options, self::OPTIONS + ['ApiDiagnostics'=>true]);
                $this->WriteAttributeString('ManagedOptions', json_encode($saved + (is_array($previous) ? $previous : [])));
            }
            $this->ApplyMotionLighting();
            $this->SetValueIfChanged('ApiOnline', false);
            $this->SetStatus(104);
            foreach ([
                "Person_Reset","Tier_Reset","Fahrzeug_Reset","Bewegung_Reset",
                "Test_Reset","Besucher_Reset","PollingTimer","ApiRequestTimer","TokenRenewalTimer","FirmwareCheckTimer"
            ] as $t) {
                $this->SetTimerInterval($t, 0);
            }
            $this->WriteAttributeString("ApiToken", "");
            $this->WriteAttributeInteger("ApiTokenExpiresAt", 0);
            $this->WriteAttributeBoolean("TokenRefreshing", false);
            return;
        }

        $this->SetStatus(102);

        $this->checkTransport();
        $this->configureRuntime();
        $this->scheduleFeatureCheck();

        $this->CreateOrUpdateStream("StreamURL", "Kamera Stream");
        if ($options['LocalVideo']) $this->prepareLocalVideo();
        if ($options['ShowMoveVariables']) { $this->CreateMoveVariables(); } elseif (isset($disabled['ShowMoveVariables'])) { $this->RemoveMoveVariables(); }
        $this->ApplyMotionLighting();
        if (isset($disabled['ShowSnapshots'])) { $this->RemoveSnapshots(); }
        if ($options['ShowArchives']) { $this->CreateOrUpdateArchives(); } elseif (isset($disabled['ShowArchives'])) { $this->RemoveArchives(); }
        if ($options['ShowTestElements']) { $this->CreateTestElements(); } elseif (isset($disabled['ShowTestElements'])) { $this->RemoveTestElements(); }
        if ($this->visitorEnabled()) { $this->CreateVisitorElements(); } elseif (isset($disabled['ShowVisitorElements'])) { $this->RemoveVisitorElements(); }

        $this->configureEvents();
        if (!$this->ReadPropertyBoolean('ExperimentalNvr') && in_array($this->ReadPropertyString('RebootSchedule'), ['daily','weekly','monthly'], true)) {
            $this->SetTimerInterval('RebootCheck', 60000);
        }

        $this->WriteAttributeString('ManagedOptions', json_encode($options));

        $this->SetTimerInterval("ApiRequestTimer", 5000);
        $this->ExecuteApiRequests(true);
        $this->UpdateFormField('SwitchHttps', 'visible', $this->canSwitchHttps());
        $this->UpdateFormField('TransportStatus', 'caption', $this->transportLabel());
        $this->UpdateFormField('TransportStatus', 'visible', !$this->UsesHttps());
        $this->UpdateFormField('EventMode', 'options', json_encode($this->eventOptions()));
        $this->previewEvents($this->eventMode());
        $cached = json_decode($this->ReadAttributeString('DevInfoCache'), true);
        if (($cached['ip'] ?? null) === $this->ReadPropertyString('CameraIP') && !empty($cached['devInfo'])) {
            $this->updateDeviceHeader($cached['devInfo'], false);
        }

        // Firmware-Check-Timer: einmal pro Tag
        if ($this->selected('EnableFirmwareVariables')) {
            $this->SetTimerInterval('FirmwareCheckTimer', 24 * 60 * 60 * 1000);
            $this->FirmwareCheckTimer();
        } else {
            $this->SetTimerInterval('FirmwareCheckTimer', 0);
        }

    }

    public function RequestAction(string $Ident, mixed $Value): void
    {
        if ($Ident === 'RebootCamera') {
            if ($Value !== true) return;
            $result = $this->cameraRestart(true, time());
            $this->dbg('REBOOT', $result);
            $this->UpdateFormField('RebootResult', 'caption', $result);
            return;
        }
        if ($Ident === 'ApiTechnical') {
            // Changing columns must never replace the editable rows or reload the form.
            $this->UpdateFormField('ApiSelection', 'columns', json_encode($this->selectionColumns((bool)$Value)));
            return;
        }
        if ($Ident === 'ApiHelp') {
            if (is_string($Value) && isset(self::OPTIONS[$Value])) {
                $row = $this->selectionRows()[$Value] ?? null;
                if ($row) $this->UpdateFormField('ApiDetails','caption',self::OPTIONS[$Value][2] . ' ' . $row['details']);
            }
            return;
        }
        if (isset(self::EXTRA[$Ident])) {
            if (!$this->writeExtra($Ident,$Value)) $this->dbg('API', $Ident . ' – Änderung nicht bestätigt');
            return;
        }
        if ($this->ReadPropertyBoolean('ExperimentalNvr')) {
            foreach (self::NVR_SWITCHES as $domain => [$local, $global]) {
                if ($Ident === $global) {
                    if ($this->writeNvrSchedule($domain, $Ident, (bool)$Value)) {
                        $this->SetValueIfChanged($Ident, (bool)$Value);
                    }
                    return;
                }
            }
        }
        $cfg = self::API_ACTION_MAP[$Ident] ?? null;
        if ($cfg !== null) {
            $value = match ($cfg['type']) {
                'bool'  => (bool)$Value,
                'int'   => (int)$Value,
                default => $Value,
            };

            $ok = $this->apiWriteMappedValue($cfg['domain'], $Ident, $value, strtoupper($cfg['domain']) . '-SET');
            $verifiedNvr = $this->ReadPropertyBoolean('ExperimentalNvr')
                && (isset(self::NVR_SWITCHES[$cfg['domain']]) || $cfg['domain'] === 'alarm');
            if (!$ok || !$verifiedNvr) {
                if (!$this->apiUpdateMappedFeature($cfg['domain'], strtoupper($cfg['domain']))) {
                    $this->dbg('API', $Ident . ' – Rücklesen fehlgeschlagen');
                }
            }
            return;
        }

        switch ($Ident) {
            case 'PreviewSnapshots':
                $this->UpdateFormField('SnapshotTypes', 'visible', (bool)$Value);
                return;
            case 'PreviewEvents':
                $this->previewEvents((string)$Value);
                return;
            case 'SwitchHttps':
                $this->switchHttps((string)$Value);
                return;
            case 'CheckConnection':
                $this->checkConnection((string)$Value);
                return;
            case 'CheckPushPort':
                $this->checkConnection(is_string($Value) ? $Value : $this->ReadPropertyString('CameraIP'), true);
                return;
            case 'AddCameraWebhook':
                $message = is_string($Value) && trim($Value) !== trim($this->ReadPropertyString('CameraIP'))
                    ? 'Neue Adresse zuerst übernehmen.' : $this->addCameraWebhook();
                $this->dbg('WEBHOOK', $message);
                $this->UpdateFormField('WebhookResult', 'caption', $message);
                $this->UpdateFormField('WebhookResult', 'visible', true);
                return;
            case 'ScanNvr':
                if (is_string($Value) && trim($Value) !== trim($this->ReadPropertyString('CameraIP'))) {
                    $this->UpdateFormField('NvrResult', 'caption', 'Neue IP und Zugangsdaten zuerst übernehmen.');
                    break;
                }
                $this->scanNvr();
                break;
            case "MdSensitivity":
                $lvl = max(1, min(50, (int)$Value));
                $this->SetMdSensitivity($lvl);
                break;

            case "AiSensitivityPerson":
            case "AiSensitivityVehicle":
            case "AiSensitivityAnimal":
                $lvl = max(0, min(100, (int)$Value));
                $this->SetAiSensitivity($Ident, $lvl);
                break;


            case "SirenAction":
                $val = (int)$Value;
                $ok = match (true) {
                    $val === 0 => $this->SirenManualSwitch(false),
                    $val === 100 => $this->SirenManualSwitch(true),
                    $val >= 1 && $val <= 5 => $this->SirenPlayTimes($val),
                    default => false,
                };
                if ($ok) {
                    $this->SetValue('SirenAction', 0);
                }
                break;

            case "ResetApiCache":
                $this->ResetApiCache();
                $this->scheduleFeatureCheck();
                $this->refreshFeatureProgress();
                break;

            case "Push_Besucher":
                $this->SetValue("Push_Besucher", (bool)$Value);
                break;

            default:
                throw new Exception("Invalid Ident");
        }
    }

    public function SetInstanceStatus(bool $value): bool
    {
        IPS_SetProperty($this->InstanceID, 'InstanceStatus', $value);

        $result = IPS_ApplyChanges($this->InstanceID);

        return $result;
    }


    private function isActive(): bool
    {
        return $this->ReadPropertyBoolean("InstanceStatus") && ($this->GetStatus() === 102);
    }

    // Suppress repeated health reports, not actual events or user commands.
    private function debugState(string $topic, string $key, string $message): void
    {
        $buffer = 'Debug_' . md5($topic . '/' . $key);
        $last = json_decode($this->GetBuffer($buffer), true);
        $hash = hash('sha256', $message);
        if (($last[0] ?? '') === $hash && time() - $last[1] < 300) return;
        $this->SetBuffer($buffer, json_encode([$hash, time()]));
        $this->dbg($topic, $message);
    }

    private function debugChannel(): string
    {
        return $this->ReadPropertyBoolean('ExperimentalNvr')
            ? sprintf('NVR-Kanal %02d', $this->channel() + 1) : 'Direktkamera';
    }

    private function dbg(string $topic, string $message, mixed $data = null): void
    {
        if ($data !== null) {
            $safe = $this->redactDeep($data);
            $message .= ' | ' . (is_string($safe) ? $safe : json_encode($safe,
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        }
        $this->SendDebug(strtoupper($topic), $this->redactDeep($message), 0);
    }

    private function redactDeep(mixed $value): mixed
    {
        if (is_object($value)) $value = (array)$value;
        if (is_array($value)) {
            $out = [];
            foreach ($value as $key => $field) {
                $name = strtolower(preg_replace('/[^a-z0-9]/i', '', (string)$key));
                $out[$key] = preg_match('/password|token|secret|authorization|serial|key$|^sn$|^uid$|^user(name)?$|^pass$|^pwd$|^auth$|bearer|hookurl|hookbody|cookie|^mac(address)?$/', $name)
                    ? '***' : $this->redactDeep($field);
            }
            return $out;
        }
        if (!is_string($value)) return $value;
        $text = str_replace(["\r","\n"], ' ', $value);
        $text = preg_replace('~((?:https?|rtsp)://)[^/\s]*@~i', '$1***@', $text);
        $text = preg_replace('~(Authorization:\s*(?:Bearer|Basic)\s+)\S+~i', '$1***', $text);
        return preg_replace('~\b(user(?:name)?|pass(?:word)?|pwd|token|(?:api|ptz)?key|secret|serial(?:number|no|nr)?|sn|uid)\s*[:=]\s*[^&\s,]+~i', '$1=***', $text);
    }

    // ---------------------------
    // Webhook + Formular
    // ---------------------------

   public function GetConfigurationForm(): string
    {
        // Webhook ermitteln/registrieren
        $hookPath = $this->ReadAttributeString('CurrentHook');
        $webhookFull = $this->BuildWebhookFullUrl($hookPath);

        $dev = $this->apiGetDevInfoCached();

        // Fallback, falls die Abfrage schiefgeht
        if (!is_array($dev)) {
            $dev = [];
        }

        $nvrFields = $this->nvrFields();
        $lines = $this->deviceLines($dev);

        // Bild holen (Base64, bereits verkleinert)
        $imageData = $this->getModelImageBase64($dev);

        // Firmwarecheck-Text vorbereiten
        $firmwareCheckMessage = $dev ? $this->FirmwareCheckMessage($dev, $this->FirmwareCheck($dev)) : '';
        $infoColumn = ['type'=>'ColumnLayout', 'items'=>[]];
        foreach ($lines as $i=>$line) {
            $infoColumn['items'][] = ['type'=>'Label', 'name'=>'DevLine' . ($i + 1), 'caption'=>$line, 'visible'=>$line !== ''];
        }
        $infoColumn['items'][] = ['type'=>'Label', 'name'=>'FirmwareCheck', 'caption'=>$firmwareCheckMessage];
        $deviceHeaderElement = empty($imageData) ? $infoColumn : [
            'type'=>'RowLayout', 'items'=>[['type'=>'Image', 'name'=>'DeviceImage', 'image'=>$imageData], $infoColumn]
        ];

        $this->scheduleFeatureCheck();
        $form = [
           'elements' => [
                [
                    'type'  => 'RowLayout',
                    'items' => [
                        [
                            'type'  => 'ColumnLayout',
                            'items' => [
                                [
                                    'type'    => 'CheckBox',
                                    'name'    => 'InstanceStatus',
                                    'caption' => 'Instanz aktivieren'
                                ],
                                [
                                    'type'    => 'ValidationTextBox',
                                    'name'    => 'CameraIP',
                                    'caption' => $this->ReadPropertyBoolean('ExperimentalNvr') ? 'NVR-IP' : 'Kamera-IP'
                                ],
                                [
                                    'type'    => 'ValidationTextBox',
                                    'name'    => 'Username',
                                    'caption' => 'Benutzername'
                                ],
                                [
                                    'type'    => 'PasswordTextBox',
                                    'name'    => 'Password',
                                    'caption' => 'Passwort'
                                ],
                                ...$nvrFields,
                                ...$this->eventFields($webhookFull),
                                [
                                    'type'    => 'Select',
                                    'name'    => 'StreamType',
                                    'caption' => 'Stream-Typ',
                                    'options' => [
                                        ['caption' => 'Mainstream', 'value' => 'main'],
                                        ['caption' => 'Substream',  'value' => 'sub'],
                                    ],
                                ],
                            ],
                        ],
                        $deviceHeaderElement,
                    ],
                ],
                [
                    'type'    => 'ExpansionPanel',
                    'caption' => 'API-Funktionen',
                    'items'   => [
                        ['type'=>'CheckBox','name'=>'ApiTechnical','caption'=>'Technische Details anzeigen','value'=>false,
                            'onChange'=>'IPS_RequestAction($id, "ApiTechnical", $ApiTechnical);'],
                        $this->selectionForm(),
                        ['type'=>'Label','name'=>'ApiDetails','caption'=>'Für den aktuellen Prüfstatus auf den Funktionsnamen klicken.'],
                        ['type'=>'ExpansionPanel','caption'=>'API-Prüfung und Einstellungen','items'=>[
                            ['type'=>'Button','caption'=>'API-Cache zurücksetzen und neu prüfen',
                                'onClick'=>'IPS_RequestAction($id, "ResetApiCache", true);'],
                            ['type'=>'Label','name'=>'FeatureProgress','caption'=>$this->featureProgress()],
                            $this->runtimeForm(),
                            ['type'=>'Label','caption'=>'Bestätigt bedeutet erfolgreich gelesen. Schreibrechte werden dabei nicht geprüft.']
                        ]],
                        ['type'=>'CheckBox','name'=>'ApiDiagnostics','caption'=>'Variablen für API-Diagnose einblenden']
                    ]
                ],
                [
                    'type'    => 'ExpansionPanel',
                    'caption' => 'Bewegungserkennung',
                    'items'   => [
                        [
                            'type'    => 'CheckBox',
                            'name'    => 'ShowTestElements',
                            'visible' => !$this->ReadPropertyBoolean('ExperimentalNvr') && $this->eventMode() === 'webhook',
                            'caption' => 'Webhook-Test anzeigen'
                        ],
                        [
                            'type'    => 'CheckBox',
                            'name'    => 'ShowVisitorElements',
                            'visible' => $this->showManualVisitorOption(),
                            'caption' => 'Besuchererkennung manuell aktivieren'
                        ],
                        [
                            'type'    => 'CheckBox',
                            'name'    => 'ShowMoveVariables',
                            'caption' => 'Intelligente Bewegungserkennung'
                        ],
                        [
                            'type'    => 'CheckBox',
                            'name'    => 'ShowSnapshots',
                            'caption' => 'Schnappschüsse anzeigen',
                            'onChange' => 'IPS_RequestAction($id, "PreviewSnapshots", $ShowSnapshots);'
                        ],
                        $this->snapshotOptions(),
                        [
                            'type'    => 'CheckBox',
                            'name'    => 'ShowArchives',
                            'caption' => 'Bildarchive anzeigen'
                        ],
                        [
                            'type'    => 'NumberSpinner',
                            'name'    => 'MaxArchiveImages',
                            'caption' => 'Maximale Anzahl Archivbilder',
                            'minimum' => 1,
                            'suffix'  => 'Bilder'
                        ],
                    ],
                ],
                ...$this->recorderForm(),
                $this->MotionLightingForm(),
            ],

                'actions' => [
                [
                    'type'  => 'RowLayout',
                    'items' => [
                        [
                                'type'   => 'Image',
                                'onClick'=> "echo 'https://paypal.me/mbstern';",
                                'image'=> "data:image/jpeg;base64,/9j/4QAYRXhpZgAASUkqAAgAAAAAAAAAAAAAAP/sABFEdWNreQABAAQAAAA8AAD/7gAOQWRvYmUAZMAAAAAB/9sAhAAGBAQEBQQGBQUGCQYFBgkLCAYGCAsMCgoLCgoMEAwMDAwMDBAMDg8QDw4MExMUFBMTHBsbGxwfHx8fHx8fHx8fAQcHBw0MDRgQEBgaFREVGh8fHx8fHx8fHx8fHx8fHx8fHx8fHx8fHx8fHx8fHx8fHx8fHx8fHx8fHx8fHx8fHx//wAARCABLAGQDAREAAhEBAxEB/8QAqwABAAICAwEBAAAAAAAAAAAAAAUGAgcDBAgJAQEBAAIDAQAAAAAAAAAAAAAAAAMEAgUGARAAAQMCAwMEDwMICwAAAAAAAgEDBAAFERIGIRMHMdEUFkFRcSKyk6PDJFSEFTZGZmEyCIGxQlKSIzODkaFigmOz00QlVRgRAAICAQIDBQYFBQAAAAAAAAABAgMREgQhMQVBUWEiE/BxgaGxBpHRQhQVwfEyUiP/2gAMAwEAAhEDEQA/AN+WWywr/CS63VDfkPmeUc5CICJKKCKCqbNlAd/qNpr1YvGHz0A6jaa9WLxh89AOo2mvVi8YfPQDqNpr1YvGHz0A6jaa9WLxh89AOo2mvVi8YfPQDqNpr1YvGHz0A6jaa9WLxh89AOo2mvVi8YfPQDqNpr1YvGHz0A6jaa9WLxh89ARnuVr3/wC4t+97o3PSui51+9jly5vvZezhQEnob4ajd1zw1oCeoBQCgFAeZtWfik1ZbtT3W3W22284MKU7GYceR4nCFk1DMSi4KbVHHYldDT0eEoJtvLRrrN7JSaSIr/1nr3/q7Z+y/wD6tS/wtXfL5GH76Xci4aC/FPFul1j2zVFtC3dKMWmrhGMiZEyXAd6B98Iqv6WZcOzVTc9HcYuUHnHYTVb1N4Zv6tIXhQCgFAV/569g85QGWhvhqN3XPDWgJ6gFAKA4LhLbhwJMxxcG4zRvGq9psVJfzVlGOWkeN4WT53SZJyZD0lxcTfMnTVe2aqS/nru0sLBz74s6XSj7SVD6rJfTR+g+6ZIAjiRKgiiY44rsSitZ44JcT6E6Nv8ADvunok2Kpd6KNPgf3wdbREISw/prkd3t5U2OMjZbHeQ3FanHkTdVi2KAUBX/AJ69g85QGWhvhqN3XPDWgJ6gFAKAp/F+6LbOGOpZaLlLoLrIL/afTcp/W5VrYw1XRXiRXvEGeElElHKAqRLsERTFVVewiJXZS5GjTXNmAWi7GSCEJ9SXYibo+aq2h9xk9zUuco/ii26T0VKalt3C6AjaMrmYjLgpKachHhyYdqrNVLzlmj6l1aMouuvjnm/yPWPBCG8zpJ19xFQZUozax7IiIhin94VrnOuTTuS7om5+2q3Hbtv9UvyRsKtMdEKAUBX/AJ69g85QGWhvhqN3XPDWgJ6gFAKA1F+KK59E4XnGQsCuE2Oxh2xFVeX/ACq2nSIZuz3JlTeSxA8waGY3l9RzDYy0Z4/auAp4VdZHmct1aeKH4tI2xpzTl11Fcfd9uESfQCdJXCyigjgiqq7eyqVjudzCmOqXI5/Z7Ke4nohz5l8snAu6HIA7zMaZjIuJtRlI3CTtZiQRHu7a1F/XYJeRNvxOg232xNyzbJKPhzNwwYMWBDZhxG0ajRwRtpseRBHYlc3ZNzk5Pi2djVXGuKjFYijnrAzFAKAr/wA9ewecoDLQ3w1G7rnhrQE9QCgFAUzidwvtnEC3QoNwmyITcJ5XwWPkXMRAod8hiXIi7Kt7TduhtpJ5IbqVNYZp7UfBCFodyO7ZnZ10dnIYPKbYkLYtqKphuhTaSr2e1XRdO6h6revTHByv3BtmowjBOXF9hduB1knx7hc50qM6wKNAw0roEGZSJSLDMicmVKq9cvjKMYpp8cnv2ztpxnOUk1wxx9vA29XOHXigFAKAUBX/AJ69g85QGWhvhqN3XPDWgNAyeKvFSdB1ZqS36lhQbTY5xsQ7e+wwrj4K4qADSqKqSoOXl5a6JbOhOEHFuUlz4mud02m0+CNl2HjvpKPpawytX3Fm3Xy5xQffiNg4eVCVUF0hBD3YuCmdM3YWtfZ06bnJVrMUyxHcR0rVzJ5njHw3eisTG7yBRJMz3czI3TyNlJyiWTMoYJ3pouK7KgexuTxp44z8CRXw7yQvOvdM2y7rYXZo+/SiuS24IiZkjbYEeYyEVEEwBfvKlY1bWc0pY8ucGN16hFvtSbNadfNfsabjaiO7xXAefVkbcTTe8JBVcSwFEXL3tdB+w27tdWh8Fzyzj/5TdxpVznHjLGnCybGd4kaSiOtxbhPCPOyCUhlEM0aNRRVAiEVRFTkwrSrpt0lmMcx+p0b6xt4NRnLEscefDwIy6a2emah0tGsEpCgXQ3XJJ7vabTRYKnfpmH7h7anq2SjXY7F5o4x737IrX9Sc7qY0vyTznh2L3+5lh1pqVrTGlLpf3W98NuYJ4WVLLnNNgBmwXDMSonJWv29XqTUe83Vk9MWzWjf4jrYPDTrZJgC3dHJbkGNZhexzutoJqSuKCKgI2aES5fs7NbB9Kl62hPy4zkr/ALtaNXaWuBxb04xpOy3vVD7Vll3ljpLFuQjkO5FxUVEQDeEmXBVXLhVaWym5yjDzKPaSq9KKcuGS02DUNk1Da2rrZZjc63vYo2+3jhiK4EioqIqKi8qKlVrKpQlpksMkjJSWUdD569g85UZkcGmSlDolSiBvZQtSFjtoqIpOIpZBxXBExKsoYys8jx8jWHCf8PVhTTrczXdl3uoCkOuE068RCLeKICELR7tccFL8tbje9TlrxVLy4KdO1WPMuJxM6R4h6Y1/q2XbNJRb/Evyf8ZOdeZaajMoK5WVA9uVBwBQRExypguFeu+qyqCc3Fx5rvGicZPCzkgLzojqx+G9+FqdBtt8W5dOhMKQkayVcRsGx3akmJMivIuxO5U1e49Td5hxjpx8P7kcq9NWHweS5aI4d6kj6KvmpLuBzteapj/vd4oi40w5gIspjlQVyd8SdwexUM93X68IrhVBkW5oslt54WbJL6lt0hwv0/CtsCVcbeJXoAE3ycMjQXeX7mZW1y9yot51SyUpKMvJ/T6kHT+iUwhGU4/9O33/AEKzE01re3WO+WIbA1MdnOOGt2J1vExPBO9QlzKX6Q4qmC1fnuaJ2Qs1uOn9OGauGz3VdVlXpqTlnzZXt7iW01o++QdR2WTIiKMS0Wnd5s4LjKczEYIiLjji6u3kqtut5XKqaT805/L2Rc2XT7YX1uS8sK/D/J5z9SF11B4q604XJa5tjbg3i43NtqVEYdBRagNkh70yJxUVVIU2Cv5Kh28qKrtSlmKj8zdWKc4YxxyQnEfgA63EusvS7DlxuF7ksNNxl3bbUCNsKQYKRJmU1aBFXlw2VNtepZaU+CivxfYYW7b/AF7Tk1fw51fbeIQXq2QblcbMlsj26CdlnNQpUbo4CCtkryLi2WVS2duvKN1XKrS3FS1NvUspns6ZKWVnGOw2bwp0m3pjR0eAkJ23OvOuypEJ+QMtxs3S5CeAQElyiOOCcta7eXepZnOfhgsUw0xwd/569g85VUlMtDfDUb7Ccx/bWgJ6gFAdO42a0XJWVuMJiYsY95H6Q0Du7P8AWDOi5V+1KzjZKPJ4PHFPmdysD0UAoBQCgFAKAUBX8U69YY7egcn8ygIeLj0iZuen/wAc83unDo2P879L9bLsoDs+k/UHkKAek/UHkKAek/UHkKAek/UHkKAek/UHkKAek/UHkKAek/UHkKAek/UHkKAek/UHkKAek/UHkKAek/UHkKAiv3fvf/db/P8A4nvT+H4nd0B//9k="
                        ],
                        [
                            'type'    => 'Label',
                            'caption' => "Sag danke und unterstütze den Modulentwickler: paypal.me/mbstern"
                        ],
                    ],
                ],
            ],
        ];

        if (!$this->ReadPropertyBoolean('ExperimentalNvr')) $form['elements'][] = $this->restartForm();
        return json_encode($form, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }

    // ---------------------------
    // Firmware und Gerätecheck
    // ---------------------------

    // 1) Reiner Check: holt README, parst, vergleicht -> gibt Info-Array zurück (oder null bei Fehler)
    private function FirmwareCheck(array $dev): ?array
    {
        if ($this->restartPending()) return null;
        $firm = trim((string)($dev['firmVer'] ?? ''));
        $this->dbg('FW', 'firmVer', ['firmVer' => $firm]);

        if (!$firm) return null;

        $readme = $this->fetchFirmwareReadme();
        $this->dbg('FW', 'readme', ['ok' => is_string($readme) && $readme !== '', 'len' => is_string($readme) ? strlen($readme) : 0]);

        if (!$readme) return null;

        $info = $this->findLatestFirmwareForInstalled($readme, $firm);
        $this->dbg('FW', 'Firmwareinformationen ausgewertet');

        return $info;
    }

    // 2) Reine Darstellung fürs Formular (kein SetValue, keine Seiteneffekte)
    private function FirmwareCheckMessage(array $dev, ?array $info): string
    {
        $firm = trim((string)($dev['firmVer'] ?? ''));
        $buildDay = trim((string)($dev['buildDay'] ?? ''));
        if (stripos($buildDay, 'build ') === 0) {
            $buildDay = trim(substr($buildDay, 6));
        }

        if ($firm === '') {
            return 'ℹ️ Firmware: unbekannt – Online-Firmwareprüfung nicht möglich (keine Firmwareangabe).';
        }

        $base = 'ℹ️ Firmware: ' . $firm;
        if ($buildDay !== '') {
            $base .= ' (Build ' . $buildDay . ')';
        }

        if ($info === null || !is_array($info) || !array_key_exists('installed_found', $info)) {
            return $base . ' – Online-Firmwareprüfung nicht möglich.';
        }

        if (!$info['installed_found']) {
            return $base . ' – Firmware im README nicht gefunden.';
        }

        if (empty($info['is_newer'])) {
            return 'Es wurde keine neuere Firmware gefunden.';
        }

        $latest = (string)($info['latest_version'] ?? '');
        $url    = (string)($info['download_url'] ?? '');

        if ($latest !== '' && $url !== '') {
            return 'Neue Firmware gefunden: ' . $latest . ' – Download: ' . $url;
        }

        return 'Neue Firmware gefunden.';
    }

    private function fetchFirmwareReadme(): ?string
    {
        $url = 'https://raw.githubusercontent.com/AT0myks/reolink-fw-archive/main/README.md';
        $this->dbg('FW', 'Versionshinweise werden geladen');

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_HTTPHEADER     => ['User-Agent: IP-Symcon Reolink Module'],

            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $result = curl_exec($ch);
        if (!$result) {
            $err  = curl_error($ch);
            $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            $this->dbg('FW', 'Download fehlgeschlagen', ['http' => $code]);
            return null;
        }

        $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if ($code >= 400 || $result === '') {
            $this->dbg('FirmwareCheck', 'README leer/HTTP Fehler', ['http' => $code, 'len' => strlen((string)$result)]);
            return null;
        }

        $this->dbg('FirmwareCheck', 'README OK', ['len' => strlen($result)]);
        return $result;
    }

    private function findLatestFirmwareForInstalled(string $readme, string $firmVer): ?array
    {
        $firmVer = trim($firmVer);
        if ($firmVer === '') {
            return null;
        }

        // Wir suchen mit führendem "v", weil die README-Tabellen so aussehen:
        // [v3.0.0.3471_2406116464](...)
        $searchVer = $firmVer;
        if ($searchVer[0] !== 'v') {
            $searchVer = 'v' . $searchVer;
        }

        // 1) Position der installierten Firmware im gesamten README finden
        $posInstalled = strpos($readme, $searchVer);
        if (!$posInstalled) {
            // Firmware kommt nirgendwo im README vor
            return [
                'installed_found'   => false,
                'installed_version' => $searchVer,
                'latest_version'    => null,
                'download_url'      => null,
                'is_newer'          => false
            ];
        }

        // 2) Start des passenden Abschnitts (### IPC_...) nach oben suchen
        $before       = substr($readme, 0, $posInstalled);
        $sectionStart = strrpos($before, "\n  ### ");
        if (!$sectionStart) {
            // Fallback: kein Abschnitts-Header gefunden → gesamte Datei verwenden (sollte nicht vorkommen)
            $sectionText = $readme;
        } else {
            $sectionText = substr($readme, $sectionStart);

            // Bis zum nächsten Abschnitt (nächste ###) begrenzen
            $nextHeadingPos = strpos($sectionText, "\n  ### ", 6);
            if ($nextHeadingPos !== false) {
                $sectionText = substr($sectionText, 0, $nextHeadingPos);
            }
        }

        // 3) Nur in diesem Abschnitt die Firmware-Tabelle parsen
        $lines   = preg_split("/\r\n|\r|\n/", $sectionText);
        $entries = [];

        foreach ($lines as $line) {
            // Zeilen wie:
            // [v3.0.0.3471_2406116464](https://...) | 2024-06-11 | ...
            if (preg_match('/\[(v[^\]]+)\]\(([^)]+)\)\s*\|/u', $line, $m)) {
                $entries[] = [
                    'version' => $m[1],
                    'url'     => $m[2]
                ];
            }
        }

        if ($entries === []) {
            // Im Abschnitt keine Firmware-Zeilen → besser ein "not found" zurückgeben
            return [
                'installed_found'   => false,
                'installed_version' => $searchVer,
                'latest_version'    => null,
                'download_url'      => null,
                'is_newer'          => false
            ];
        }

        // 4) In dieser Tabelle die installierte Version und die neueste Version bestimmen
        $installedFound = false;
        $latest         = null;

        foreach ($entries as $entry) {
            if ($entry['version'] === $searchVer) {
                $installedFound = true;
            }

            if ($latest === null || $this->compareFirmwareStrings($entry['version'], $latest['version']) > 0) {
                $latest = $entry;
            }
        }

        // Falls aus irgendeinem Grund kein "latest" gesetzt ist, lieber ein defensives Ergebnis zurückgeben
        if ($latest === null) {
            return [
                'installed_found'   => $installedFound,
                'installed_version' => $searchVer,
                'latest_version'    => null,
                'download_url'      => null,
                'is_newer'          => false
            ];
        }

        return [
            'installed_found'   => $installedFound,
            'installed_version' => $searchVer,
            'latest_version'    => $latest['version'],
            'download_url'      => $latest['url'],
            'is_newer'          => $installedFound
                                && $this->compareFirmwareStrings($latest['version'], $searchVer) > 0
        ];
    }

    private function UpdateFirmwareVariables(?array $info): void
    {
        $enableFwVars = $this->selected('EnableFirmwareVariables');
        if (!$enableFwVars) {
            return;
        }

        $latest = $info['latest_version'] ?? null;
        $url    = $info['download_url'] ?? null;
        $isNewer = $info['is_newer'] ?? false;

        if (!$isNewer || !$latest || !$url) {
            $this->SetValue('FirmwareUpdateAvailable', false);
            $this->SetValue('FirmwareDownloadUrl', 'Keine neuere Firmware vorhanden');
        } else {
            $this->SetValue('FirmwareUpdateAvailable', true);
            $this->SetValue('FirmwareDownloadUrl', sprintf('<a href="%s" target="_blank">%s</a>', $url, $url));
        }
    }

    private function compareFirmwareStrings(string $a, string $b): int
    {
        // führendes "v" ignorieren
        if ($a !== '' && $a[0] === 'v') {
            $a = substr($a, 1);
        }
        if ($b !== '' && $b[0] === 'v') {
            $b = substr($b, 1);
        }

        // Hauptversion und Build trennen: 3.0.0.3471_2406116464
        [$va, $ba] = array_pad(explode('_', $a, 2), 2, '');
        [$vb, $bb] = array_pad(explode('_', $b, 2), 2, '');

        $partsA = array_map('intval', explode('.', $va));
        $partsB = array_map('intval', explode('.', $vb));

        $len = max(count($partsA), count($partsB));
        for ($i = 0; $i < $len; $i++) {
            $pa = $partsA[$i] ?? 0;
            $pb = $partsB[$i] ?? 0;
            if ($pa === $pb) {
                continue;
            }
            return $pa <=> $pb;
        }

        // gleiche Hauptversion → Build vergleichen
        $baInt = ctype_digit($ba) ? (int)$ba : 0;
        $bbInt = ctype_digit($bb) ? (int)$bb : 0;
        return $baInt <=> $bbInt;
    }

    public function FirmwareCheckTimer(): void
    {
        if ($this->restartPending()) return;
        if (!$this->isActive() || !$this->selected('EnableFirmwareVariables')) {
            $this->SetTimerInterval('FirmwareCheckTimer', 0);
            return;
        }

        $dev = $this->apiGetDevInfoFresh();
        if (!is_array($dev)) {
            $dev = [];
        }

        $info = $this->FirmwareCheck($dev);
        $this->UpdateFirmwareVariables($info);

        $this->WriteAttributeInteger('FirmwareLastCheckTs', time());
    }

    private function apiGetDevInfoFresh(): array
    {
        $attr     = 'DevInfoCache';
        $now      = time();
        $cameraIP = $this->ReadPropertyString('CameraIP');

        // Frische Abfrage
        $res = $this->apiCall([['cmd' => 'GetDevInfo']], 'DEVINFO', /*suppress*/ true);

        $devInfo = [];
        if (is_array($res) && isset($res[0]['code']) && $res[0]['code'] === 0) {
            $devInfo = $res[0]['value']['DevInfo'] ?? [];
        }

        // Cache aktualisieren
        $this->WriteAttributeString($attr, json_encode([
            'ts'      => $now,
            'ip'      => $cameraIP,
            'devInfo' => $devInfo,
        ]));

        if (!$this->ReadPropertyBoolean('ExperimentalNvr')) $this->detectDoorbell($devInfo['model'] ?? '');
        return $devInfo;
    }

    private function getModelImageBase64(array $dev): ?string
    {
        if (empty($dev['model'])) {
            return null;
        }

        // Modellname aus DevInfo, evtl. "(IPC)" o.ä. abschneiden
        $modelName = preg_replace('/\s*\(.*$/', '', $dev['model']);

        // URL nach Reolink-Muster aufbauen
        $encodedModel = rawurlencode($modelName);
        $url          = 'https://home-cdn.reolink.us/wp-content/assets/app/model-images/' .
                        $encodedModel . '/product.png';

        $this->debugState('MODELLBILD', 'download', 'Modellbild wird geladen');

        $imgData = @file_get_contents($url);
        if (!$imgData || $imgData === '') {
            $this->SendDebug('ModelImage', 'Download fehlgeschlagen', 0);
            return null;
        }

        // Bild nach Download 4x kleiner
        if (function_exists('imagecreatefromstring')) {
            $src = @imagecreatefromstring($imgData);
            if ($src !== false) {
                $srcWidth  = imagesx($src);
                $srcHeight = imagesy($src);

                if ($srcWidth > 0 && $srcHeight > 0) {
                    $factor    = 4; // 4x kleiner
                    $newWidth  = max(1, (int)round($srcWidth / $factor));
                    $newHeight = max(1, (int)round($srcHeight / $factor));

                    $this->SendDebug('ModelImage', sprintf(
                        'Resize von %dx%d auf %dx%d',
                        $srcWidth,
                        $srcHeight,
                        $newWidth,
                        $newHeight
                    ), 0);

                    $dst = imagecreatetruecolor($newWidth, $newHeight);

                    // Transparenz erhalten (PNG)
                    imagealphablending($dst, false);
                    imagesavealpha($dst, true);

                    imagecopyresampled(
                        $dst,
                        $src,
                        0,
                        0,
                        0,
                        0,
                        $newWidth,
                        $newHeight,
                        $srcWidth,
                        $srcHeight
                    );

                    ob_start();
                    imagepng($dst);
                    $imgData = ob_get_clean();

                    imagedestroy($dst);
                    imagedestroy($src);
                } else {
                    imagedestroy($src);
                }
            }
        } else {
            $this->SendDebug('ModelImage', 'GD/Image-Funktionen nicht verfügbar, kein Resize möglich', 0);
        }

        // Bild in Base64 wandeln
        $base64 = 'data:image/png;base64,' . base64_encode($imgData);

        return $base64;
    }

    private function apiGetDevInfoCached(bool $forceFresh = false): array
    {
        $attr     = 'DevInfoCache';
        $now      = time();
        $cameraIP = $this->ReadPropertyString('CameraIP');

        // 1) Cache lesen (nur wenn nicht "forceFresh")
        if (!$forceFresh) {
            $raw = @$this->ReadAttributeString($attr);
            if (is_string($raw) && $raw !== '') {
                $obj = @json_decode($raw, true);
                if (
                    is_array($obj)
                    && isset($obj['ts'], $obj['devInfo'], $obj['ip'])
                ) {
                    // Nur benutzen, wenn IP noch gleich und Cache < 1h
                    if (
                        $obj['ip'] === $cameraIP
                        && ($now - (int)$obj['ts']) < 3600
                        && !empty($obj['devInfo'])
                    ) {
                        return (array)$obj['devInfo'];
                    }
                }
            }
        }

        // 2) Frische Abfrage
        $res = $this->apiCall([['cmd' => 'GetDevInfo']], 'DEVINFO', /*suppress*/ true);


        $devInfo = [];
        if (is_array($res) && isset($res[0]['code']) && $res[0]['code'] === 0) {
            $devInfo = $res[0]['value']['DevInfo'] ?? [];
        }

        $this->debugState('GERÄT', 'info', 'Geräteinformationen empfangen');

        if (!$this->ReadPropertyBoolean('ExperimentalNvr')) $this->detectDoorbell($devInfo['model'] ?? '');
        // Nur cachen, wenn wirklich etwas drin ist
        if (!empty($devInfo)) {
            $this->WriteAttributeString($attr, json_encode([
                'ts'      => $now,
                'ip'      => $cameraIP,
                'devInfo' => $devInfo
            ]));
        }

        return $devInfo;
    }

    // ---------------------------
    // API-Fähigkeiten für Formular & Cache
    // ---------------------------

    private function apiAbilitySupportsDomain(string $domain, array $ability): bool
    {
        $chn = $ability['abilityChn'][$this->channel()] ?? [];
        if (!is_array($chn)) $chn = [];

        return match ($domain) {
            'whiteLed'    => (($chn['floodLight']['ver'] ?? 0) > 0) || (($chn['whiteLed']['ver'] ?? 0) > 0),
            'ir'          => (($chn['irLights']['ver'] ?? 0) > 0) || (($chn['led']['ver'] ?? 0) > 0),
            'email' => (int)($ability['supportEmailEnable']['ver'] ?? $ability['supportEmailEnable'] ?? 0) > 0,
            'ftp'         => (($chn['ftp']['ver'] ?? 0) > 0),
            'sensitivityMd' => (($chn['alarmMd']['ver'] ?? 0) > 0) || (($chn['md']['ver'] ?? 0) > 0),

            'alarm'       => (($chn['AudioAlarm']['ver'] ?? 0) > 0) || (($chn['audioAlarm']['ver'] ?? 0) > 0),
            'record'      => (($chn['recCfg']['ver'] ?? 0) > 0),


            'ptz'         => (($chn['ptzPreset']['ver'] ?? $chn['ptz']['ver'] ?? 0) > 0),
            'zoom'        => (($chn['ptzCtrl']['ver'] ?? 0) > 0),
            default       => false,
        };
    }

    private function featureDefinitions(): array
    {
        $features = self::API_DEFS;
        $features['presets'] = ['label' => 'PTZ / Presets', 'get' => 'GetPtzPreset', 'set' => 'SetPtzPreset'];
        $features['zoom'] = ['label' => 'Zoom / Fokus', 'get' => 'GetZoomFocus', 'set' => 'StartZoomFocus'];
        return $features;
    }

    private function getLocalIPv4(string $probe='8.8.8.8:53'): string {
        $ip = '127.0.0.1';
        if ($sock = @stream_socket_client('udp://'.$probe, $e1, $e2, 1)) {
            $name = stream_socket_get_name($sock, false);
            fclose($sock);
            if (is_string($name) && ($p = strrpos($name, ':')) !== false) {
                $ip = substr($name, 0, $p);
            }
        }
        return $ip;
    }

    private function BuildWebhookFullUrl(string $hookPath): string
    {
        $camera = trim($this->ReadPropertyString('CameraIP'));
        $host = filter_var($camera, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
            ? $this->getLocalIPv4($camera . ':443') : $this->getLocalIPv4();
        $port = 3777;   
        return "http://{$host}:{$port}{$hookPath}";
    }

    public function ProcessHookData(): void
    {
        if (!$this->ReadPropertyBoolean("InstanceStatus") || $this->GetStatus() !== 102 || $this->restartPending()) {
            while (ob_get_level() > 0) { @ob_end_clean(); }
            header('HTTP/1.1 204 No Content');
            return;
        }
        while (ob_get_level() > 0) { @ob_end_clean(); }

        if (isset($_GET['video']) || isset($_SERVER['HTTP_X_REOLINK_VIDEO'])) {
            // Keep video requests separate from alarm and PTZ data, even with a missing key.
            $key = isset($_GET['video']) ? file_get_contents('php://input', false, null, 0, 65) : $_SERVER['HTTP_X_REOLINK_VIDEO'];
            $this->serveVideoFrame(is_string($key) ? $key : '');
            return;
        }

        $raw = file_get_contents('php://input', false, null, 0, 65537);
        if ($raw === false || strlen($raw) > 65536) {
            $this->debugState('WEBHOOK', 'size', 'Eingang verworfen – Nachricht zu gross oder nicht lesbar');
            header('HTTP/1.1 413 Payload Too Large');
            return;
        }
        $data = json_decode($raw, true);
        $ptz = $data['ptz'] ?? $_POST['ptz'] ?? $_GET['ptz'] ?? null;
        if ($ptz !== null) {
            header('Cache-Control: no-store');
            // The HTMLBox sends no cross-origin cookies. Each command still requires the PTZ key.
            if (($_SERVER['HTTP_ORIGIN'] ?? '') === 'null') {
                header('Access-Control-Allow-Origin: *');
            }
            $this->dbg('PTZ', 'Steuerbefehl empfangen');
        }
        if (!$this->authorizedHook($ptz !== null, $data['ptzKey'] ?? null)) {
            $this->debugState($ptz === null ? 'WEBHOOK' : 'PTZ', 'auth', 'Eingang verworfen – Authentifizierung fehlgeschlagen');
            header('HTTP/1.1 403 Forbidden');
            return;
        }
        if (is_string($ptz)) {
            foreach (['id', 'name', 'step', 'pos'] as $field) {
                $value = $data[$field] ?? $_POST[$field] ?? $_GET[$field] ?? null;
                $_REQUEST[$field] = is_scalar($value) ? $value : null;
            }
            header('Content-Type: text/plain; charset=utf-8');
            $ok = $this->HandlePtzCommand($ptz);
            $this->dbg('PTZ', $this->debugChannel() . ($ok ? ' – Steuerbefehl bestätigt' : ' – Steuerbefehl nicht bestätigt'));
            echo $ok ? 'OK' : 'ERROR';
            return;
        }
        if ($ptz === null && is_array($data)) {
            $source = $data['alarm']['channel'] ?? $data['channel'] ?? null;
            if ($this->ReadPropertyBoolean('ExperimentalNvr') && filter_var($source, FILTER_VALIDATE_INT) !== $this->channel()) {
                $this->debugState('WEBHOOK', 'channel', $this->debugChannel() . ' – Kanal fehlt oder stimmt nicht überein');
                header('HTTP/1.1 204 No Content');
                return;
            }
            if (is_string($data['alarm']['type'] ?? null)) {
                if ($this->eventMode() === 'webhook') $this->confirmReceipt('Webhook-Empfang bestätigt.');
                elseif ($this->ReadPropertyString('EventMode') !== 'default' || $this->newSetup()) {
                    header('HTTP/1.1 204 No Content');
                    return;
                }
                $this->ProcessAllData($data);

                header('Content-Type: text/plain; charset=utf-8');
                echo "OK";
                return;
            }
        }

        $this->debugState('WEBHOOK', 'payload', 'Nachricht ohne verwertbares Ereignis');
        header('HTTP/1.1 400 Bad Request');
        header('Content-Type: text/plain; charset=utf-8');
        echo "ERROR";
    }

    // ---------------------------
    // Bewegungen / Snapshots / Archiv
    // ---------------------------

    private function ProcessAllData($data)
    {
        if (!is_string($data['alarm']['type'] ?? null)) return;
        $type = $data['alarm']['type'];
        $label = ['PEOPLE'=>'Person','ANIMAL'=>'Tier','VEHICLE'=>'Fahrzeug','MD'=>'Bewegung','VISITOR'=>'Klingeln','TEST'=>'Test'][$type] ?? null;
        if ($label === null) {
            $this->debugState('WEBHOOK', 'unknown', 'Unbekannte Ereignisart ignoriert');
            return;
        }
        $this->dbg('WEBHOOK', $this->debugChannel() . ' – ' . $label . ' empfangen');
        $motionIdent = ['PEOPLE' => 'Person', 'ANIMAL' => 'Tier', 'VEHICLE' => 'Fahrzeug'][$type] ?? null;
        if ($motionIdent !== null) $this->MotionLightingCameraDetection($motionIdent);

        switch ($type) {
            case "PEOPLE":
                if ($this->ReadPropertyBoolean("ShowSnapshots")) $this->CreateSnapshotAtPosition("Person", 21);
                $this->SetMoveTimer("Person");
                break;
            case "ANIMAL":
                if ($this->ReadPropertyBoolean("ShowSnapshots")) $this->CreateSnapshotAtPosition("Tier", 26);
                $this->SetMoveTimer("Tier");
                break;
            case "VEHICLE":
                if ($this->ReadPropertyBoolean("ShowSnapshots")) $this->CreateSnapshotAtPosition("Fahrzeug", 31);
                $this->SetMoveTimer("Fahrzeug");
                break;
            case "MD":
                if ($this->ReadPropertyBoolean("ShowSnapshots")) $this->CreateSnapshotAtPosition("Bewegung", 36);
                $this->SetMoveTimer("Bewegung");
                break;
            case "VISITOR":
                if ($this->ReadPropertyBoolean("ShowSnapshots")) $this->CreateSnapshotAtPosition("Besucher", 41);
                $pushID = @$this->GetIDForIdent("Push_Besucher");
                $pushEnabled = (!$pushID) ? true : GetValueBoolean($pushID);
                if ($this->visitorEnabled() && $pushEnabled) $this->SetMoveTimer("Besucher");
                break;
            case "TEST":
                if ($this->ReadPropertyBoolean("ShowSnapshots")) $this->CreateSnapshotAtPosition("Test", 46);
                if ($this->ReadPropertyBoolean("ShowTestElements")) $this->SetMoveTimer("Test");
                break;
        }
    }

    private function SetMoveTimer(string $ident)
    {
        $timerName = $ident . "_Reset";
        if (!@$this->GetIDForIdent($ident)) return;
        $this->SetValue($ident, true);
        $this->SetTimerInterval($timerName, max(1, $this->ReadPropertyInteger('MotionHold')) * 1000);
    }

    public function ResetMoveTimer(string $ident): void
    {
        $timerName = $ident . "_Reset";
        if (!in_array($ident, ['Person','Tier','Fahrzeug','Bewegung','Besucher','Test'], true)) return;
        $this->SetTimerInterval($timerName, 0);
        // A reset queued before TCP took over must not end a live alarm.
        if ($this->GetBuffer('PushDue_' . $ident) !== '') return;
        if (@$this->GetIDForIdent($ident)) {
            $this->SetValue($ident, false);
            $this->dbg('TIMER', $this->debugChannel() . " – $ident nach Nachlauf zurückgesetzt");
        }
    }

    private function CreateMoveVariables()
    {
        $this->RegisterVariableBoolean("Person",   "Person",             "~Motion", 20);
        $this->RegisterVariableBoolean("Tier",     "Tier",               "~Motion", 25);
        $this->RegisterVariableBoolean("Fahrzeug", "Fahrzeug",           "~Motion", 30);
        $this->RegisterVariableBoolean("Bewegung", "Bewegung allgemein", "~Motion", 35);
    }

    private function RemoveMoveVariables()
    {
        foreach (["Person","Tier","Fahrzeug","Bewegung"] as $ident) {
            $id = @$this->GetIDForIdent($ident);
            if ($id !== false) $this->UnregisterVariable($ident);
        }
    }

    private function CreateTestElements()
    {
        $this->RegisterVariableBoolean("Test", "Test", "~Motion", 45);

        if (!IPS_ObjectExists(@$this->GetIDForIdent("Snapshot_Test"))) {
            $mediaID = IPS_CreateMedia(1);
            IPS_SetParent($mediaID, $this->InstanceID);
            IPS_SetIdent($mediaID, "Snapshot_Test");
            IPS_SetPosition($mediaID, 46);
            IPS_SetName($mediaID, "Snapshot Test");
            IPS_SetMediaCached($mediaID, false);
        }

        if (!IPS_ObjectExists(@$this->GetIDForIdent("Archive_Test"))) {
            $categoryID = IPS_CreateCategory();
            IPS_SetParent($categoryID, $this->InstanceID);
            IPS_SetIdent($categoryID, "Archive_Test");
            IPS_SetPosition($categoryID, 47);
            IPS_SetName($categoryID, "Bildarchiv Test");
        }
    }

    private function RemoveTestElements()
    {
        $id = @$this->GetIDForIdent("Test");
        if ($id) $this->UnregisterVariable("Test");

        $mid = @$this->GetIDForIdent("Snapshot_Test");
        if ($mid) IPS_DeleteMedia($mid, true);

        $cid = @$this->GetIDForIdent("Archive_Test");
        if ($cid) {
            foreach (IPS_GetChildrenIDs($cid) as $childID) {
                IPS_DeleteMedia($childID, true);
            }
            IPS_DeleteCategory($cid);
        }
    }

    private function doorbellSource(): string
    {
        return json_encode([trim($this->ReadPropertyString('CameraIP')), $this->ReadPropertyBoolean('ExperimentalNvr'), $this->channel()]);
    }

    private function isDoorbell(): bool
    {
        return $this->ReadAttributeString('DoorbellSource') === $this->doorbellSource();
    }

    private function visitorEnabled(): bool
    {
        return $this->ReadPropertyBoolean('ShowVisitorElements') || $this->isDoorbell();
    }

    private function knownCameraModel(mixed $model): bool
    {
        return is_string($model) && !in_array(strtoupper(trim($model)),
            ['', '-', '–', 'IPC', 'UNKNOWN', 'NVR', 'N/A', 'UNBEKANNT', 'NICHT GEMELDET', 'NACH ANMELDUNG'], true);
    }

    private function showManualVisitorOption(): bool
    {
        if ($this->isDoorbell()) return false;
        $channel = $this->ReadPropertyBoolean('ExperimentalNvr') ? $this->channel() : null;
        if ($this->knownCameraModel($this->DiscoveryModels()[$channel ?? 0] ?? null)) return false;

        // A recorder model or a discovery hint for a different channel is not a camera model.
        $hint = json_decode($this->ReadPropertyString('DiscoveryInfo'), true);
        return ($hint['ip'] ?? null) !== trim($this->ReadPropertyString('CameraIP'))
            || ($hint['channel'] ?? null) !== $channel
            || !$this->knownCameraModel($hint['model'] ?? null);
    }

    private function detectDoorbell(mixed $model): void
    {
        if (!$this->knownCameraModel($model)) return;
        $this->UpdateFormField('ShowVisitorElements','visible',false);
        $found = stripos($model,'doorbell') !== false;
        if ($found === $this->isDoorbell()) return;
        $this->WriteAttributeString('DoorbellSource',$found ? $this->doorbellSource() : '');
        if ($found) $this->CreateVisitorElements();
    }

    private function CreateVisitorElements()
    {
        $this->RegisterVariableBoolean("Besucher", "Besucher erkannt", "~Motion", 40);

        // Prüfen ob Push_Besucher schon existiert, ansonsten erstellen
        $pushID = @$this->GetIDForIdent("Push_Besucher");
        if (!$pushID) {
            $this->RegisterVariableBoolean("Push_Besucher", "Besuchererkennung aktiviert", "~Switch", 43);
            $this->SetValue("Push_Besucher", true);
            $this->EnableAction("Push_Besucher");
        }

        if ($this->ReadPropertyBoolean('ShowSnapshots') && !@$this->GetIDForIdent("Snapshot_Besucher")) {
            $mediaID = IPS_CreateMedia(1);
            IPS_SetParent($mediaID, $this->InstanceID);
            IPS_SetIdent($mediaID, "Snapshot_Besucher");
            IPS_SetPosition($mediaID, 41);
            IPS_SetName($mediaID, "Snapshot Besucher");
            IPS_SetMediaCached($mediaID, false);
        }

        if ($this->ReadPropertyBoolean('ShowArchives') && !@$this->GetIDForIdent("Archive_Besucher")) {
            $categoryID = IPS_CreateCategory();
            IPS_SetParent($categoryID, $this->InstanceID);
            IPS_SetIdent($categoryID, "Archive_Besucher");
            IPS_SetPosition($categoryID, 42);
            IPS_SetName($categoryID, "Bildarchiv Besucher");
        }
    }

    private function RemoveVisitorElements()
    {
        $id = @$this->GetIDForIdent("Besucher");
        if ($id) $this->UnregisterVariable("Besucher");

        $id = @$this->GetIDForIdent("Push_Besucher");
        if ($id) $this->UnregisterVariable("Push_Besucher");

        $mid = @$this->GetIDForIdent("Snapshot_Besucher");
        if ($mid) IPS_DeleteMedia($mid, true);

        $cid = @$this->GetIDForIdent("Archive_Besucher");
        if ($cid) {
            foreach (IPS_GetChildrenIDs($cid) as $childID) {
                IPS_DeleteMedia($childID, true);
            }
            IPS_DeleteCategory($cid);
        }
    }

    // ---------------------------
    // Polling (AI State)
    // ---------------------------

    // An HTTP request may outlive its PHP module interface during a library reload.
    private ?string $timerGeneration = null;

    private function timerAvailable(): bool
    {
        if ($this->timerGeneration === null) return true;
        if (IPS_GetKernelRunlevel() !== KR_READY || !IPS_InstanceExists($this->InstanceID)) return false;
        // The ID can already refer to a replacement while the old interface is gone.
        return @$this->GetBuffer('TimerGeneration') === $this->timerGeneration;
    }

    private function checkTimerGeneration(): void
    {
        if (!$this->timerAvailable()) throw new ReolinkTimerExpired();
    }

    private function runApiTimer(callable $action): void
    {
        if ($this->timerGeneration !== null) {
            $this->checkTimerGeneration();
            $action();
            return;
        }
        if (IPS_GetKernelRunlevel() !== KR_READY || !IPS_InstanceExists($this->InstanceID)) return;
        $generation = @$this->GetBuffer('TimerGeneration');
        if (!is_string($generation) || $generation === '') return;
        $this->timerGeneration = $generation;
        try {
            $action();
        } catch (ReolinkTimerExpired $e) {
            // Only the replacement instance may process subsequent responses.
        } finally {
            $this->timerGeneration = null;
        }
    }

    public function Polling(): void
    {
        $this->runApiTimer(fn() => $this->pollEvents());
    }

    private function pollEvents(): void
    {
        if ($this->restartPending()) return;
        if (!$this->isActive() || !in_array($this->eventMode(), ['poll','tcp'], true)) {
            $this->SetTimerInterval("PollingTimer", 0);
            return;
        }
        $lock = 'REOCAM_' . $this->InstanceID . '_AiPoll';
        if (!IPS_SemaphoreEnter($lock, 0)) return;
        try {
            $this->checkTimerGeneration();
            $this->receiveOrPoll();
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }

    private function pollAiState(): void
    {
        $this->checkTimerGeneration();
        $read = fn(string $cmd) => $this->readEventCommand($cmd, 'POLLING');
        $alarm = self::eventAlarm(...);
        $tryEvents = time() >= (int)$this->GetBuffer('EventsRetry');
        $events = $tryEvents ? $read('GetEvents') : [];
        $motion = $alarm($events['md'] ?? null);
        if (!$this->ReadPropertyBoolean('ExperimentalNvr')) $motion ??= $alarm($events['ai']['other'] ?? null);
        $visitor = $alarm($events['visitor'] ?? null);
        $aiStates = static function ($data) use ($alarm): array {
            $states = [];
            foreach (['dog_cat','people','vehicle'] as $type) {
                $state = $alarm($data[$type] ?? null);
                if ($state !== null) $states[$type] = $state;
            }
            return $states;
        };
        $ai = $aiStates($events['ai'] ?? []);
        $sources = [];
        if ($motion !== null || $visitor !== null || $ai) {
            $sources[] = 'GetEvents';
        } elseif ($tryEvents) {
            $this->SetBuffer('EventsRetry', (string)(time()+600));
            $this->debugState('POLLING','events','GetEvents ohne verwertbare Daten. Einzelabfragen werden verwendet.');
        }
        if ($motion === null) {
            $motion = $alarm(['alarm_state'=>$read('GetMdState')['state'] ?? null]);
            if ($motion !== null) $sources[] = 'GetMdState';
        }
        if ($visitor !== null && $this->visitorEnabled()) {
            $switch = @$this->GetIDForIdent('Push_Besucher');
            if (!$switch || GetValue($switch)) $this->updateDetectionState('visitor', $visitor, 'POLLING');
        }
        if (!$ai) {
            $ai = $aiStates($read('GetAiState'));
            if ($ai) $sources[] = 'GetAiState';
        }
        if (!$sources) {
            if ($this->eventMode() === 'poll') $this->confirmReceipt('Polling ohne gültige Antwort. Kanal und Berechtigungen prüfen.');
            $this->debugState('POLLING', 'health', $this->debugChannel() . ' – Keine gültigen Ereignisdaten');
            return;
        }
        $cmd = implode(' + ', $sources);
        if ($this->eventMode() === 'poll') $this->confirmReceipt("Polling bestätigt. $cmd empfangen.");
        $this->debugState('POLLING', 'health', $this->debugChannel() . " – $cmd empfangen");
        foreach ($ai as $type => $state) $this->updateDetectionState($type, $state, 'POLLING');
        if ($motion !== null) $this->updateDetectionState('motion', $motion, 'POLLING');
    }

    private function updateDetectionState(string $type, int $state, string $source, ?int &$snapshots = null): void
    {
        $mapping = [ "dog_cat" => "Tier", "people" => "Person", "vehicle" => "Fahrzeug", "motion" => "Bewegung", "visitor" => "Besucher" ];
        if (!isset($mapping[$type])) return;

        $ident = $mapping[$type];
        $key = 'Detection_' . $source . '_' . $ident;
        $old = $this->GetBuffer($key);
        if ($old !== (string)$state) {
            $this->SetBuffer($key, (string)$state);
            if ($state || $old === '1') {
                $this->dbg($source, $this->debugChannel() . ' – ' . $ident . ($state ? ' erkannt' : ' nicht mehr gemeldet'));
            }
        }
        if ($snapshots === null && $state === 1 && in_array($type, ['dog_cat','people','vehicle'], true)) $this->MotionLightingCameraDetection($ident);
        $variableID = @$this->GetIDForIdent($ident);
        if (!$variableID) return;

        $currentValue = (bool)GetValue($variableID);
        $newValue     = ($state == 1);

        $timerName = $ident . "_Reset";
        if ($source === 'TCP') {
            $due = 'PushDue_' . $ident;
            if (!$newValue || $this->GetBuffer($due) === '') {
                $this->SetBuffer($due, $newValue ? (string)(time() + self::PUSH_CHECK_SECONDS) : '');
            }
            $this->SetTimerInterval($timerName, 0);
            if ($currentValue !== $newValue) $this->SetValue($ident, $newValue);
            if ($snapshots !== null && $newValue && $old !== '1' && $this->snapshotEnabled($ident)) {
                $snapshots |= self::PUSH_IMAGES[$ident];
            }
            return;
        }
        if ($newValue) {
            // Bei andauernder Erkennung erst nach dem letzten positiven Poll zurücksetzen.
            $seconds = max($this->ReadPropertyInteger('MotionHold'), 2 * $this->ReadPropertyInteger('PollingInterval') + 1);
            $this->SetTimerInterval($timerName, $seconds * 1000);
        } elseif ($currentValue) {
            // Der Reset-Timer hält das Ereignis auch nach einem negativen Poll sichtbar.
            return;
        }
        if ($currentValue !== $newValue) $this->SetValue($ident, $newValue);
        if ($newValue && !$currentValue && $this->snapshotEnabled($ident)) {
            $this->CreateSnapshotAtPosition($ident, IPS_GetObject($variableID)['ObjectPosition'] + 1);
        }
    }

    // ---------------------------
    // API Variablen erstellen/löschen
    // ---------------------------

    private function UnregisterVariableIfExists(string $ident): void
    {
        $id = @$this->GetIDForIdent($ident);
        if ($id !== false) {
            $this->UnregisterVariable($ident);
        }
    }

    // Positions on first registration: 10–19 device, 20–49 motion and media,
    // 200–299 camera controls, 300–399 recorder, 400–409 API diagnostics.
    private function CreateOrUpdateApiVariablesUnified(array $disabled): void
    {
        $this->registerRecorderSwitches($disabled);
        $prefix = $this->ReadPropertyBoolean('ExperimentalNvr') ? 'NVR · ' : '';
        // -------- IR (Infrared) --------
        if ($this->selected("EnableApiIR")) {
            if (!IPS_VariableProfileExists("REOCAM.IR")) {
                IPS_CreateVariableProfile("REOCAM.IR", 1);
                IPS_SetVariableProfileValues("REOCAM.IR", 0, 2, 0);
                IPS_SetVariableProfileAssociation("REOCAM.IR", 0, "Aus",  "", -1);
                IPS_SetVariableProfileAssociation("REOCAM.IR", 1, "An",   "", -1);
                IPS_SetVariableProfileAssociation("REOCAM.IR", 2, "Auto", "", -1);
            }

            $this->RegisterVariableInteger("IRLights", "IR Beleuchtung", "REOCAM.IR", 200);
            $this->configureCameraAction("IRLights");
        } elseif (isset($disabled['EnableApiIR'])) {
            $this->UnregisterVariableIfExists("IRLights");
        }

        // -------- White LED --------
        if ($this->selected("EnableApiWhiteLed")) {
            if (!IPS_VariableProfileExists("REOCAM.WLED")) {
                IPS_CreateVariableProfile("REOCAM.WLED", 1);
                IPS_SetVariableProfileValues("REOCAM.WLED", 0, 2, 0);
                IPS_SetVariableProfileAssociation("REOCAM.WLED", 0, "Aus", "", -1);
                IPS_SetVariableProfileAssociation("REOCAM.WLED", 1, "Automatisch", "", -1);
                IPS_SetVariableProfileAssociation("REOCAM.WLED", 2, "Zeitabhängig", "", -1);
            }

            $this->RegisterVariableBoolean("WhiteLed", "LED Status", "~Switch", 201);
            $this->configureCameraAction("WhiteLed");

            $this->RegisterVariableInteger("Mode", "LED Modus", "REOCAM.WLED", 202);
            $this->configureCameraAction("Mode");

            $this->RegisterVariableInteger("Bright", "LED Helligkeit", "~Intensity.100", 203);
            $this->configureCameraAction("Bright");
        } elseif (isset($disabled['EnableApiWhiteLed'])) {
            $this->UnregisterVariableIfExists("WhiteLed");
            $this->UnregisterVariableIfExists("Mode");
            $this->UnregisterVariableIfExists("Bright");
        }

        // -------- Email --------
        if ($this->selected("EnableApiEmail")) {
            if (!IPS_VariableProfileExists("REOCAM.EmailInterval")) {
                IPS_CreateVariableProfile("REOCAM.EmailInterval", 1);
                IPS_SetVariableProfileValues("REOCAM.EmailInterval", 30, 1800, 0);
                IPS_SetVariableProfileAssociation("REOCAM.EmailInterval", 30,   "30 Sek.",    "", -1);
                IPS_SetVariableProfileAssociation("REOCAM.EmailInterval", 60,   "1 Minute",   "", -1);
                IPS_SetVariableProfileAssociation("REOCAM.EmailInterval", 300,  "5 Minuten",  "", -1);
                IPS_SetVariableProfileAssociation("REOCAM.EmailInterval", 600,  "10 Minuten", "", -1);
                IPS_SetVariableProfileAssociation("REOCAM.EmailInterval", 1800, "30 Minuten", "", -1);
            }

            if (!IPS_VariableProfileExists("REOCAM.EmailContent")) {
                IPS_CreateVariableProfile("REOCAM.EmailContent", 1);
                IPS_SetVariableProfileValues("REOCAM.EmailContent", 0, 3, 0);
                IPS_SetVariableProfileAssociation("REOCAM.EmailContent", 0, "Text",             "", -1);
                IPS_SetVariableProfileAssociation("REOCAM.EmailContent", 1, "Bild (ohne Text)", "", -1);
                IPS_SetVariableProfileAssociation("REOCAM.EmailContent", 2, "Text + Bild",      "", -1);
                IPS_SetVariableProfileAssociation("REOCAM.EmailContent", 3, "Text + Video",     "", -1);
            }

            $this->RegisterVariableBoolean("EmailNotify", "E-Mail Alarm", "~Switch", 210);
            $this->configureCameraAction("EmailNotify");

            $this->RegisterVariableInteger("EmailInterval", $prefix . "E-Mail Intervall", "REOCAM.EmailInterval", 211);
            $this->configureCameraAction("EmailInterval");

            $this->RegisterVariableInteger("EmailContent", $prefix . "E-Mail Inhalt", "REOCAM.EmailContent", 212);
            $this->configureCameraAction("EmailContent");
        } elseif (isset($disabled['EnableApiEmail'])) {
            $this->UnregisterVariableIfExists("EmailNotify");
            $this->UnregisterVariableIfExists("EmailInterval");
            $this->UnregisterVariableIfExists("EmailContent");
        }

        // -------- Push-Benachrichtigung --------
        if ($this->selected("EnableApiPush")) {
            $this->RegisterVariableBoolean("PushNotify", "Push-Benachrichtigung", "~Switch", 213);
            $this->configureCameraAction("PushNotify");
        } elseif (isset($disabled['EnableApiPush'])) {
            $this->UnregisterVariableIfExists("PushNotify");
        }

        // -------- FTP --------
        if ($this->selected("EnableApiFTP")) {
            $this->RegisterVariableBoolean("FTPEnabled", "FTP", "~Switch", 214);
            $this->configureCameraAction("FTPEnabled");
        } elseif (isset($disabled['EnableApiFTP'])) {
            $this->UnregisterVariableIfExists("FTPEnabled");
        }

        // -------- Bewegungssensitivität (1..50) + AI-Sensitivität (0..100) --------
        if ($this->selected("EnableApiSensitivity")) {
            if (!IPS_VariableProfileExists("REOCAM.Sensitivity50")) {
                IPS_CreateVariableProfile("REOCAM.Sensitivity50", 1); // Integer
                IPS_SetVariableProfileValues("REOCAM.Sensitivity50", 1, 50, 1);
            }

            if (!IPS_VariableProfileExists("REOCAM.AiSensitivity100")) {
                IPS_CreateVariableProfile("REOCAM.AiSensitivity100", 1); // Integer
                IPS_SetVariableProfileValues("REOCAM.AiSensitivity100", 0, 100, 1);
            }

            $this->RegisterVariableBoolean("MdDetectionArea", "MD Bewegungserkennung", "~Switch", 220);
            $this->configureCameraAction("MdDetectionArea");

            $this->RegisterVariableInteger("MdSensitivity", "MD Sensitivität", "REOCAM.Sensitivity50", 221);
            $this->configureCameraAction("MdSensitivity");

            $this->RegisterVariableInteger("AiSensitivityPerson", "AI Sensitivität Person", "REOCAM.AiSensitivity100", 222);
            $this->configureCameraAction("AiSensitivityPerson");

            $this->RegisterVariableInteger("AiSensitivityVehicle", "AI Sensitivität Fahrzeug", "REOCAM.AiSensitivity100", 223);
            $this->configureCameraAction("AiSensitivityVehicle");

            $this->RegisterVariableInteger("AiSensitivityAnimal", "AI Sensitivität Tier", "REOCAM.AiSensitivity100", 224);
            $this->configureCameraAction("AiSensitivityAnimal");
        } elseif (isset($disabled['EnableApiSensitivity'])) {
            $this->UnregisterVariableIfExists("MdDetectionArea");
            $this->UnregisterVariableIfExists("MdSensitivity");
            $this->UnregisterVariableIfExists("AiSensitivityPerson");
            $this->UnregisterVariableIfExists("AiSensitivityVehicle");
            $this->UnregisterVariableIfExists("AiSensitivityAnimal");
        }

        // -------- Sirene--------
        if ($this->selected("EnableApiSiren")) {
            $this->RegisterVariableBoolean("SirenEnabled", "Sirene", "~Switch", 240);
            $this->configureCameraAction("SirenEnabled");

            if (!IPS_VariableProfileExists("REOCAM.SirenAction")) {
                IPS_CreateVariableProfile("REOCAM.SirenAction", 1); // Integer
                IPS_SetVariableProfileValues("REOCAM.SirenAction", 0, 100, 0);
                IPS_SetVariableProfileAssociation("REOCAM.SirenAction", 100, "Start (manuell)", "", -1);
                IPS_SetVariableProfileAssociation("REOCAM.SirenAction", 0,   "Stop",            "", -1);
                IPS_SetVariableProfileAssociation("REOCAM.SirenAction", 1,   "1× abspielen",    "", -1);
                IPS_SetVariableProfileAssociation("REOCAM.SirenAction", 2,   "2× abspielen",    "", -1);
                IPS_SetVariableProfileAssociation("REOCAM.SirenAction", 3,   "3× abspielen",    "", -1);
                IPS_SetVariableProfileAssociation("REOCAM.SirenAction", 4,   "4× abspielen",    "", -1);
                IPS_SetVariableProfileAssociation("REOCAM.SirenAction", 5,   "5× abspielen",    "", -1);
            }
            $this->RegisterVariableInteger("SirenAction", "Sirenenaktion", "REOCAM.SirenAction", 241);
            $this->configureCameraAction("SirenAction");

        } elseif (isset($disabled['EnableApiSiren'])) {
            $this->UnregisterVariableIfExists("SirenEnabled");
            $this->UnregisterVariableIfExists("SirenAction");
        }

        // -------- Recording / Schedule --------
        if ($this->selected("EnableApiRecord")) {
            $this->RegisterVariableBoolean("RecEnabled", "Kameraaufzeichnung", "~Switch", 250);
            $this->configureCameraAction("RecEnabled");
        } elseif (isset($disabled['EnableApiRecord'])) {
            $this->UnregisterVariableIfExists("RecEnabled");
        }

        // -------- PTZ (HTML Box) --------
        if ($this->selected("EnableApiPTZ")) {
            $this->RegisterVariableString("PTZ_HTML", "PTZ", "~HTMLBox", 234);
        } elseif (isset($disabled['EnableApiPTZ'])) {
            $this->UnregisterVariableIfExists("PTZ_HTML");
        }

        // -------- Auto-Tracking / AI --------
        if ($this->selected("EnableApiAutoTracking")) {
            $this->dbg('API-VARS', 'Erstelle AutoTracking/AI Variablen');

            $this->RegisterVariableBoolean("AutoTracking", "Auto-Tracking", "~Switch", 230);
            $this->configureCameraAction("AutoTracking");

            $this->RegisterVariableBoolean("AutoTrackPerson", "Auto-Tracking Person", "~Switch", 231);
            $this->configureCameraAction("AutoTrackPerson");

            $this->RegisterVariableBoolean("AutoTrackVehicle", "Auto-Tracking Fahrzeug", "~Switch", 232);
            $this->configureCameraAction("AutoTrackVehicle");

            $this->RegisterVariableBoolean("AutoTrackAnimal", "Auto-Tracking Tier", "~Switch", 233);
            $this->configureCameraAction("AutoTrackAnimal");
        } elseif (isset($disabled['EnableApiAutoTracking'])) {
            $this->dbg('API-VARS', 'Entferne AutoTracking/AI Variablen');
            $this->UnregisterVariableIfExists("AutoTracking");
            $this->UnregisterVariableIfExists("AutoTrackPerson");
            $this->UnregisterVariableIfExists("AutoTrackVehicle");
            $this->UnregisterVariableIfExists("AutoTrackAnimal");
        }

        // -------- Kamera online --------
        if ($this->ReadPropertyBoolean('InstanceStatus') && !@$this->GetIDForIdent('KameraOnline')) {
            $this->RegisterVariableBoolean('KameraOnline', 'Kamera online', '~Alert.Reversed', 11);
            $this->SetValue('KameraOnline', false);
        }

        // -------- Firmwarevariablen--------
        if ($this->selected("EnableFirmwareVariables")) {
            $this->RegisterVariableBoolean("FirmwareUpdateAvailable", "Neue Firmware vorhanden", "~Switch", 12);
            $this->RegisterVariableString("FirmwareDownloadUrl", "Firmware Download", "~HTMLBox", 13);
        } elseif (isset($disabled['EnableFirmwareVariables'])) {
            $this->UnregisterVariableIfExists("FirmwareUpdateAvailable");
            $this->UnregisterVariableIfExists("FirmwareDownloadUrl");
        }
    }

    private function configureCameraAction(string $ident): void
    {
        if ($this->ReadPropertyBoolean('ExperimentalNvr') && in_array($ident,
            ['EmailNotify','EmailInterval','EmailContent','PushNotify','FTPEnabled','RecEnabled','SirenEnabled'], true)) {
            $this->DisableAction($ident);
        } else {
            $this->EnableAction($ident);
        }
    }

    // ---------------------------
    // Sensitivity
    // ---------------------------

    private function GetMdAlarmNodeForScope(string $topic = 'MD-SCOPE', bool $preferInitial = false): ?array
    {
        $res = $this->apiFeatureGet('sensitivityMd', $topic);
        if (!is_array($res)) {
            return null;
        }

        $nodeName = $this->apiNodeName('sensitivityMd') ?? 'MdAlarm';
        $root = $res[0] ?? [];

        // Für die Erkennungsfläche brauchen wir nur scope.table.
        // Beim Schreiben wird bewusst nur scope gesendet, damit die MdSensitivity
        // nicht durch initial/value-Dummywerte der Firmware überschrieben wird.
        $node = $preferInitial
            ? ($root['initial'][$nodeName] ?? $root['value'][$nodeName] ?? null)
            : ($root['value'][$nodeName] ?? null);

        return $this->validateMdScope($node, $topic);
    }

    private function validateMdScope(mixed $node, string $topic): ?array
    {
        if (!is_array($node) || !isset($node['scope']) || !is_array($node['scope'])) {
            return null;
        }

        $scope = $node['scope'];
        $cols  = (int)($scope['cols'] ?? 0);
        $rows  = (int)($scope['rows'] ?? 0);
        $table = (string)($scope['table'] ?? '');

        if ($cols <= 0 || $rows <= 0 || strlen($table) !== ($cols * $rows)) {
            $this->dbg($topic, 'Scope ungültig', [
                'cols' => $cols,
                'rows' => $rows,
                'tableLen' => strlen($table),
                'expected' => max(0, $cols * $rows),
            ]);
            return null;
        }

        return $node;
    }

    private function apiWriteMdDetectionArea(bool $enable): bool
    {
        return $this->SetMdDetectionAreaEnabled($enable);
    }

    private function SetMdDetectionAreaEnabled(bool $enable): bool
    {
        $node = $this->GetMdAlarmNodeForScope('MD-SCOPE', false);
        if (!is_array($node)) {
            return false;
        }

        $scope = $node['scope'] ?? [];
        $cols  = (int)($scope['cols'] ?? 0);
        $rows  = (int)($scope['rows'] ?? 0);
        $table = (string)($scope['table'] ?? '');
        $len   = $cols * $rows;

        if ($cols <= 0 || $rows <= 0 || strlen($table) !== $len) {
            return false;
        }

        if (!$enable) {
            if (strpos($table, '1') !== false) {
                $this->WriteAttributeString('MdAlarmScopeBackup', json_encode([
                    'host' => trim($this->ReadPropertyString('CameraIP')),
                    'channel' => $this->channel(),
                    'nvr' => $this->ReadPropertyBoolean('ExperimentalNvr'),
                    'cols'  => $cols,
                    'rows'  => $rows,
                    'table' => $table,
                    'ts'    => time(),
                ]));
            }
            $table = str_repeat('0', $len);
        } else {
            $backup = @json_decode($this->ReadAttributeString('MdAlarmScopeBackup'), true);
            if (
                is_array($backup)
                && (!isset($backup['host']) || $backup['host'] === trim($this->ReadPropertyString('CameraIP')))
                && ($backup['channel'] ?? 0) === $this->channel()
                && ($backup['nvr'] ?? false) === $this->ReadPropertyBoolean('ExperimentalNvr')
                && (int)($backup['cols'] ?? 0) === $cols
                && (int)($backup['rows'] ?? 0) === $rows
                && is_string($backup['table'] ?? null)
                && strlen((string)$backup['table']) === $len
            ) {
                $table = (string)$backup['table'];
            } else {
                $table = str_repeat('1', $len);
            }
        }

        $payload = [
            'channel' => (int)($node['channel'] ?? 0),
            'scope'   => [
                'cols'  => $cols,
                'rows'  => $rows,
                'table' => $table,
            ],
        ];

        $ok = $this->apiFeatureSet('sensitivityMd', $payload, 'MD-SCOPE-SET');
        if ($ok) {
            $this->SetValueIfChanged('MdDetectionArea', $enable);
        }
        return $ok;
    }

    private function GetMdSensitivity(?array $node = null): ?array
    {
        $node ??= $this->apiFeatureNodeGet('sensitivityMd', 'SENS');
        if (!is_array($node)) {
            return null;
        }

        $isV20 = $this->apiVersionGet('sensitivityMd') === 'v20';
        if ($isV20 && !is_array($node['newSens'] ?? null) && empty($node['sens'])) return null;
        if (!$isV20 && empty($node['sens'])) return null;
        $sensDef = $isV20 ? (int)($node['newSens']['sensDef'] ?? 10) : null;
        $segments = $this->mdSegments($isV20 ? ($node['newSens']['sens'] ?? $node['sens'] ?? []) : ($node['sens'] ?? []));

        return [
            'apiVer'   => $isV20 ? 'V20' : 'LEGACY',
            'isV20'    => $isV20,
            'sensDef'  => $sensDef,
            'segments' => $segments,
            'active'   => $this->mdActive($segments, $sensDef),
        ];
    }

    public function SetMdSensitivity(int $level): bool
    {
        $levelCam = 51 - max(1, min(50, $level));
        $st = $this->GetMdSensitivity();
        if (!$st) {
            return false;
        }

        $segments = $st['segments'];
        if (!$segments && !$st['isV20']) return false;
        foreach ($segments as &$segment) {
            $segment['sensitivity'] = $levelCam;
        }
        unset($segment);

        $payload = !empty($st['isV20'])
            ? ['useNewSens' => 1, 'newSens' => ['sensDef' => $levelCam] + ($segments ? ['sens' => $segments] : []), 'channel' => 0]
            : ['type' => 'md', 'sens' => $segments, 'channel' => 0];

        $ok = $this->apiFeatureSet('sensitivityMd', $payload, 'SENS-SET');
        if (!$ok) return false;
        $confirmed = $this->GetMdSensitivity();
        if (!isset($confirmed['active'])) return false;
        $actual = max(1,min(50,(int)$confirmed['active']));
        $this->SetValueIfChanged('MdSensitivity',51 - $actual);
        return $actual === $levelCam;
    }

    private function UpdateSensitivityStatus(): bool
    {
        $node = $this->apiFeatureNodeGet('sensitivityMd', 'SENS');
        if ($node === null) return false;
        if ($this->validateMdScope($node, 'MD-SCOPE-STATUS')) {
            $this->SetValueIfChanged('MdDetectionArea', str_contains((string)$node['scope']['table'], '1'));
        }
        $st = $this->GetMdSensitivity($node);
        if ($st && $st['active'] !== null) {
            $this->SetValueIfChanged('MdSensitivity', 51 - max(1, min(50, (int)$st['active'])));
        }
        return true;
    }

    private function aiTypeByIdent(string $ident): ?string
    {
        return match ($ident) {
            'AiSensitivityPerson'  => 'people',
            'AiSensitivityVehicle' => 'vehicle',
            'AiSensitivityAnimal'  => 'dog_cat',
            default => null,
        };
    }

    private function GetAiSensitivity(string $aiType): ?array
    {
        $d = $this->apiDef('sensitivityAi');
        if ($d === null) {
            return null;
        }

        $res = $this->apiCall([[
            'cmd'    => $d['get'],
            'action' => (int)$d['actionGet'],
            'param'  => ['channel' => 0, 'ai_type' => $aiType]
        ]], 'AI-SENS', true);

        if (!is_array($res) || (($res[0]['code'] ?? -1) !== 0)) {
            return null;
        }

        $value = $res[0]['value'] ?? null;
        if (!is_array($value)) {
            return null;
        }

        $node = $value['AiAlarm'] ?? $value;
        return is_array($node) ? $node : null;
    }

    public function SetAiSensitivity(string $ident, int $level): bool
    {
        $aiType = $this->aiTypeByIdent($ident);
        if ($aiType === null) {
            return false;
        }

        $level = max(0, min(100, $level));
        $node = $this->GetAiSensitivity($aiType);
        if (!is_array($node)) {
            return false;
        }

        if (!isset($node['sensitivity']) || ($node['ai_type'] ?? $aiType) !== $aiType) return false;
        $ok = $this->apiFeatureSet('sensitivityAi', ['AiAlarm' => [
            'channel' => $this->channel(), 'ai_type' => $aiType, 'sensitivity' => $level
        ]], 'AI-SENS-SET');
        if (!$ok) return false;
        $confirmed = $this->GetAiSensitivity($aiType);
        if (!isset($confirmed['sensitivity']) || ($confirmed['ai_type'] ?? $aiType) !== $aiType) return false;
        $actual = (int)$confirmed['sensitivity'];
        $this->SetValueIfChanged($ident,$actual);
        return $actual === $level;
    }

    private function UpdateAiSensitivityStatus(string $ident): bool
    {
        $type = $this->aiTypeByIdent($ident);
        $node = $type === null ? null : $this->GetAiSensitivity($type);
        if (!isset($node['sensitivity'])) return false;
        $this->SetValueIfChanged($ident, max(0, min(100, (int)$node['sensitivity'])));
        return true;
    }

    private function mdSegments(mixed $raw): array
    {
        $segments = [];
        $walk = function ($node) use (&$walk, &$segments): void {
            if (!is_array($node)) {
                return;
            }
            if (isset($node['beginHour']) || isset($node['endHour'])) {
                $segments[] = [
                    'beginHour'   => max(0, min(23, (int)($node['beginHour'] ?? 0))),
                    'beginMin'    => max(0, min(59, (int)($node['beginMin'] ?? 0))),
                    'endHour'     => max(0, min(23, (int)($node['endHour'] ?? 23))),
                    'endMin'      => max(0, min(59, (int)($node['endMin'] ?? 59))),
                    'sensitivity' => max(1, min(50, (int)($node['sensitivity'] ?? ($node['sens'] ?? 10)))),
                    'enable'      => (int)($node['enable'] ?? 1),
                ];
                return;
            }
            foreach ($node as $child) {
                $walk($child);
            }
        };
        $walk($raw);
        return $segments;
    }

    private function mdActive(array $segments, ?int $fallback = null): ?int
    {
        $now = ((int)date('G') * 60) + (int)date('i');
        $hasEnabledSegment = false;

        foreach ($segments as $s) {
            // Wenn Reolink die Zeitblöcke mit enable=0 liefert, ist die MD-Erkennung
            // über die Zeitblöcke deaktiviert. In diesem Zustand darf die Variable
            // MdSensitivity nicht aus sensDef/Defaultwerten überschrieben werden.
            if (array_key_exists('enable', $s) && (int)$s['enable'] === 0) {
                continue;
            }

            $hasEnabledSegment = true;
            $start = $s['beginHour'] * 60 + $s['beginMin'];
            $end   = $s['endHour'] * 60 + $s['endMin'];
            if (($start <= $end && $now >= $start && $now <= $end) || ($start > $end && ($now >= $start || $now <= $end))) {
                return (int)$s['sensitivity'];
            }
        }

        if (!$hasEnabledSegment) {
            return (int)($fallback ?? ($segments[0]['sensitivity'] ?? 10));
        }

        return (int)($fallback ?? ($segments[0]['sensitivity'] ?? 10));
    }


    // ---------------------------
    // Sirene ansteuern
    // ---------------------------

    private function SirenPlayTimes(int $times): bool
    {
        $times = max(1, min(10, $times)); 
        $payload = [[
            "cmd"   => "AudioAlarmPlay",
            "action" => 0,
            "param" => [
                "alarm_mode" => "times",
                "manual_switch" => 0,
                "times"      => $times,
                "channel"    => 0
            ]
        ]];
        $res = $this->apiCall($payload, 'AUDIO_PLAY');
        $ok  = is_array($res) && (($res[0]['code'] ?? -1) === 0);
        if (!$ok) $this->dbg('SIRENE', 'Wiedergabe fehlgeschlagen');
        return $ok;
    }

    private function SirenManualSwitch(bool $on): bool
    {
        $payload = [[
            "cmd"   => "AudioAlarmPlay",
            "action" => 0,
            "param" => [
                "alarm_mode"    => "manul",
                "manual_switch" => $on ? 1 : 0,
                "channel"       => 0
            ]
        ]];
        $res = $this->apiCall($payload, 'AUDIO_MANU');
        $ok  = is_array($res) && (($res[0]['code'] ?? -1) === 0);
        if (!$ok) $this->dbg('SIRENE', 'Manuelles Schalten fehlgeschlagen');
        return $ok;
    }

    // ---------------------------
    // Auto-Tracking / AI-Konfiguration
    // ---------------------------

    private function apiBuildAiCfgPayload(?bool $masterEnabled = null, ?string $trackKey = null, ?bool $trackValue = null, ?array $node = null): array
    {
        $node ??= $this->apiFeatureNodeGet('aiCfg', 'AICFG');
        if (!$node) return [];

        $payload = ['channel' => $this->channel()];
        if ($masterEnabled !== null) {
            // aiTrack may be a tracking method when bSmartTrack is present.
            $key = isset($node['bSmartTrack']) ? 'bSmartTrack' : 'aiTrack';
            if (!in_array($node[$key] ?? null, [0, 1, '0', '1', true, false], true)) return [];
            $payload[$key] = (int)$masterEnabled;
        } else {
            if (!is_array($node['trackType'] ?? null) || !isset($node['trackType'][$trackKey])) return [];
            $payload['trackType'] = $node['trackType'];
            $payload['trackType'][$trackKey] = (int)$trackValue;
        }
        return $payload;
    }

    private function apiWriteAiCfgMasterPayloads(mixed $value): array
    {
        return [$this->apiBuildAiCfgPayload((bool)$value)];
    }

    private function apiWriteAiCfgPersonPayloads(mixed $value): array
    {
        return [$this->apiBuildAiCfgPayload(null, 'people', (bool)$value)];
    }

    private function apiWriteAiCfgVehiclePayloads(mixed $value): array
    {
        return [$this->apiBuildAiCfgPayload(null, 'vehicle', (bool)$value)];
    }

    private function apiWriteAiCfgAnimalPayloads(mixed $value): array
    {
        return [$this->apiBuildAiCfgPayload(null, 'dog_cat', (bool)$value)];
    }

    public function SetAutoTracking(bool $enabled): bool
    {
        return $this->apiWriteMappedValue('aiCfg', 'AutoTracking', $enabled, 'AICFG-SET');
    }

    public function SetAutoTrackingType(string $trackKey, bool $enabled): bool
    {
        return match ($trackKey) {
            'people'  => $this->apiWriteMappedValue('aiCfg', 'AutoTrackPerson', $enabled, 'AICFG-SET'),
            'vehicle' => $this->apiWriteMappedValue('aiCfg', 'AutoTrackVehicle', $enabled, 'AICFG-SET'),
            'dog_cat' => $this->apiWriteMappedValue('aiCfg', 'AutoTrackAnimal', $enabled, 'AICFG-SET'),
            default   => false,
        };
    }

    private function SetValueIfChanged(string $ident, mixed $value): void
    {
        $id = @$this->GetIDForIdent($ident);
        if ($id !== false && GetValue($id) !== $value) {
            $this->SetValue($ident, $value);
        }
    }
}
