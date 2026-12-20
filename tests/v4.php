<?php
// Simulate an empty object tree rather than the existing installation in check.php.
$savedValues4 = $values;
// The very first failed login must already see the newly selected variables.
$offlineCamera = clone $upgrade;
$offlineCamera->a['ApiToken'] = '';
$offlineCamera->a['ApiTokenExpiresAt'] = 0;
$offlineCamera->p['ApiSelection'] = '[{"option":"Volume","active":true},{"option":"Storage","active":true}]';
$duringRequest = static function () use ($offlineCamera) {
    assert(isset($offlineCamera->registered['Volume'], $offlineCamera->registered['Storage']));
};
$queue = ['invalid response'];
$offlineCamera->ApplyChanges();
assert(!$queue && !isset($duringRequest) && isset($offlineCamera->registered['Volume'], $offlineCamera->registered['Storage']));
foreach (['manual', 'discovery', 'nvr'] as $origin) {
    $fresh = new class extends Reolink {
        public function GetIDForIdent($ident) { return isset($this->registered[$ident]) ? $ident : false; }
        public function SetStatus($status) { assert($status === ($this->p['InstanceStatus'] ? 102 : 104)); }
        public function UnregisterVariable($ident) { unset($this->registered[$ident]); }
        public function SetValue($ident, $value) {
            assert(isset($this->registered[$ident]), $ident);
            parent::SetValue($ident, $value);
        }
    };
    $fresh->Create();
    if ($origin !== 'manual') {
        $fresh->p['DiscoveryInfo'] = '{"ip":"camera.local"}';
        $fresh->p['CameraIP'] = 'camera.local';
        $fresh->p['ExperimentalNvr'] = $origin === 'nvr';
    }
    $runFresh = static fn($method,...$args) => (new ReflectionMethod($fresh,$method))->invoke($fresh,...$args);
    assert($fresh->p['BatchSize'] === 5);
    assert($runFresh('apiGroups',['IR','WhiteLed','PowerLed','Volume','Wifi']) === [['IR','WhiteLed','PowerLed','Volume','Wifi']]);
    foreach ([1,2,3,4,5] as $limit) {
        $saved = json_encode(['configuration'=>['ApiDiagnostics'=>false,'BatchSize'=>$limit]]);
        assert($fresh->Migrate($saved) === '');
    }
    $implicit = $fresh->Migrate('{"configuration":{"ApiDiagnostics":false},"attributes":{}}');
    assert(json_decode($implicit,true)['configuration'] === ['ApiDiagnostics'=>false,'BatchSize'=>3]);
    assert($fresh->Migrate($implicit) === '');
    assert(!$runFresh('usesLegacyApiDefaults'));
    assert(!array_filter(array_column($runFresh('selectionForm')['values'], 'active')));
    // A prior release already has a stream or saved options, even for Discovery cameras.
    $fresh->registered['StreamURL'] = ['StreamURL'];
    assert($runFresh('usesLegacyApiDefaults') && $runFresh('selected','EnableApiIR'));
    assert(!$fresh->p['ApiDiagnostics']);
    unset($fresh->registered['StreamURL']);
    $fresh->a['ManagedOptions'] = '{"EnableApiIR":true}';
    assert($runFresh('usesLegacyApiDefaults'));
    $fresh->a['ManagedOptions'] = '{}';
    $fresh->a['ApiDefaults'] = 'off';
    $runFresh('configureRuntime');
    $fresh->a['ManagedOptions'] = json_encode($runFresh('managedOptions'));
    assert(!array_filter(array_column($runFresh('selectionForm')['values'], 'active')));
    assert(!$runFresh('buildApiPollingQueue') && !isset($fresh->registered['ApiOnline']));
    for ($i=0; $i<3; $i++) $runFresh('recordApi',microtime(true),false,false,'timeout');
    assert($fresh->a['ApiConnectionFailures'] === 3 && $fresh->a['ApiMinuteCounts'] === '{}');
    $runFresh('recordApi',microtime(true),true,true);
    assert($fresh->a['ApiConnectionFailures'] === 0);
    // Preserve explicit legacy choices independently of previous defaults, including false.
    foreach ([true,false] as $enabled) {
        $other = ['option'=>'EnableApiFTP','active'=>true];
        $legacy = ['configuration'=>['ApiSelection'=>json_encode([['option'=>'ApiDiagnostics','active'=>$enabled],$other]),'BatchSize'=>2],
            'attributes'=>['ManagedOptions'=>json_encode(['ApiDiagnostics'=>!$enabled])]];
        $migrated = $fresh->Migrate(json_encode($legacy));
        $result = json_decode($migrated,true,512,JSON_THROW_ON_ERROR);
        assert($result['configuration']['ApiDiagnostics'] === $enabled);
        assert(json_decode($result['configuration']['ApiSelection'],true) === [$other]);
        assert($result['configuration']['BatchSize'] === 2 && $result['attributes'] === $legacy['attributes']);
        assert($fresh->Migrate($migrated) === '');
    }
    $oldConfig = json_decode($fresh->Migrate('{"configuration":{},"attributes":{}}'),true)['configuration'];
    assert(!$oldConfig['ApiDiagnostics'] && $oldConfig['BatchSize'] === 3);
    $fresh->p['ApiDiagnostics'] = true;
    $runFresh('configureRuntime');
    $positions = [];
    foreach ($fresh->registered as $ident=>$args) {
        if (str_starts_with($ident, 'Api')) $positions[] = $args[3];
    }
    sort($positions);
    assert($positions === range(400,408) && !$runFresh('buildApiPollingQueue'));
    // Existing 4.0 installations have diagnostic children but no row in their old selection.
    $fresh->p['ApiSelection'] = '[{"option":"EnableApiFTP","active":true}]';
    $runFresh('recordApi',microtime(true),false,true,'GetFtpV20 – Test');
    $oldErrors = GetValue('ApiErrors');
    $runFresh('configureRuntime');
    $auto = json_decode($fresh->Migrate('{"configuration":{},"attributes":{}}'),true);
    assert($auto['configuration']['ApiDiagnostics'] && GetValue('ApiErrors') === $oldErrors);
    assert($runFresh('buildApiPollingQueue') === ['FTP']);
    $fresh->p['ApiDiagnostics'] = false;
    $runFresh('configureRuntime');
    assert(!array_intersect_key($fresh->registered,array_flip(['ApiOnline','ApiLastError','ApiErrors60m'])));
    assert($runFresh('buildApiPollingQueue') === ['FTP']);

    // Apply the entire table with no live connection, then deselect everything.
    $fresh->p['InstanceStatus'] = false;
    $rows = array_column($runFresh('selectionForm')['values'],'option');
    $before = count($calls);
    $fresh->p['ApiSelection'] = json_encode(array_map(static fn($key)=>['option'=>$key,'active'=>true],$rows));
    $fresh->p['ApiDiagnostics'] = true;
    $fresh->ApplyChanges();
    $expected = ['IRLights','WhiteLed','FTPEnabled','PTZ_HTML','FirmwareDownloadUrl','LocalVideo','ApiOnline',
        'LedProgram','PushConfig','ManualRec','Volume','RecordAudio','DayNight','PowerLed','Storage','Wifi','Battery','Guard'];
    if ($origin === 'nvr') $expected[] = 'ChannelInfo';
    foreach ($expected as $ident) assert(isset($fresh->registered[$ident]), $ident);
    assert(!IPS_GetVariable('Volume')['VariableAction']);
    $fresh->SetValue('Volume', 47);
    $fresh->EnableAction('Volume');
    $fresh->p['ApiSelection'] = json_encode(array_map(static fn($key)=>['option'=>$key,'active'=>$key!=='Battery'],$rows));
    $fresh->ApplyChanges();
    assert(!isset($fresh->registered['Battery']) && isset($fresh->registered['Volume']));
    assert(GetValue('Volume')===47 && IPS_GetVariable('Volume')['VariableAction']===$fresh->InstanceID);
    $fresh->p['ApiSelection'] = json_encode(array_map(static fn($key)=>['option'=>$key,'active'=>false],$rows));
    $fresh->p['ApiDiagnostics'] = false;
    $fresh->ApplyChanges();
    foreach ($expected as $ident) assert(!isset($fresh->registered[$ident]), $ident);
    assert(count($calls) === $before);
}
$values = $savedValues4;
// Verify static and dynamic positions, including the reserved snapshot/archive slots.
$positions = [10,21,22,26,27,31,32,36,37,41,42,46,47];
foreach (glob($root . '/Reolink/*.php') as $file) {
    preg_match_all('/RegisterVariable(?:Boolean|Integer|String|Float)\\([^\\n]+,\\s*(\\d+)\\);/', file_get_contents($file), $found);
    foreach ($found[1] as $position) $positions[] = (int)$position;
}
$reflection = new ReflectionClass(Reolink::class);
$extras = $reflection->getConstant('EXTRA_POSITIONS');
assert(!array_diff_key($reflection->getConstant('EXTRA'),$extras));
$positions = array_merge($positions, $extras, array_column($reflection->getConstant('NVR_SWITCHES'),3));
assert(count($positions) === count(array_unique($positions)));
// Baseline from beta 3.2, commit 16dc3594880fce0264dc192d4e9d8a797a57a1d7.
$beta = json_decode('{"CameraIP":"","Username":"","Password":"","StreamType":"sub","InstanceStatus":true,"ShowMoveVariables":true,"ShowSnapshots":true,"ShowArchives":true,"ShowTestElements":false,"ShowVisitorElements":false,"EnablePolling":false,"PollingInterval":2,"EnableApiWhiteLed":true,"EnableApiEmail":true,"EnableApiPTZ":false,"EnableApiFTP":true,"EnableApiSensitivity":true,"EnableApiSiren":true,"EnableApiRecord":true,"EnableApiIR":true,"EnableApiPush":true,"EnableFirmwareVariables":true,"UseHttps":false,"EnableApiAutoTracking":false,"MaxArchiveImages":20,"MotionLightEnabled":false,"MotionLightThreshold":30,"MotionLightDelay":120,"MotionLightTarget":0,"MotionLightBrightness":0,"MotionLightUsePerson":false,"MotionLightUseAnimal":false,"MotionLightUseVehicle":false}',true,512,JSON_THROW_ON_ERROR);
$beta['MotionLightThreshold'] = 30.0;
$v4 = new Reolink();
$v4->Create();
foreach ($beta as $key=>$default) assert($v4->p[$key] === $default, $key);
foreach (["Create","ApplyChanges","RequestAction","SetInstanceStatus","GetConfigurationForm","FirmwareCheckTimer","ProcessHookData","ResetMoveTimer","Polling","ResetApiCache","GetToken","ExecuteApiRequests","PTZ_SavePreset","PTZ_RenamePreset","PTZ_DeletePreset","PTZ_ListPresets","PTZ_GotoPresetByName","PTZ_GotoPreset","SetMdSensitivity","SetAiSensitivity","SetAutoTracking","SetAutoTrackingType","MessageSink","MotionLightTimer"] as $method) assert(method_exists($v4,$method));
$source = file_get_contents($root . '/Reolink/module.php') . file_get_contents($root . '/Reolink/MotionLighting.php');
foreach (["Person","Tier","Fahrzeug","Bewegung","Test","Besucher","Push_Besucher","IRLights","WhiteLed","Mode","Bright","EmailNotify","EmailInterval","EmailContent","PushNotify","FTPEnabled","MdDetectionArea","MdSensitivity","AiSensitivityPerson","AiSensitivityVehicle","AiSensitivityAnimal","SirenEnabled","SirenAction","RecEnabled","PTZ_HTML","AutoTracking","AutoTrackPerson","AutoTrackVehicle","AutoTrackAnimal","KameraOnline","FirmwareUpdateAvailable","FirmwareDownloadUrl","MotionLightActive"] as $ident) assert(str_contains($source,$ident));
assert($module['id'] === '{37A9DF25-CC0D-6EAB-1E0A-18EEB0D09E99}');
$invoke4 = static fn($fn,...$args) => (new ReflectionMethod($v4,$fn))->invoke($v4,...$args);
$flags = array_keys(array_filter($beta, static fn($k)=>str_starts_with($k,'EnableApi') || $k==='EnableFirmwareVariables', ARRAY_FILTER_USE_KEY));
assert(count($flags) === 11);
for ($mask=0;$mask<2048;$mask++) {
    foreach ($flags as $i=>$key) $v4->p[$key] = (bool)($mask & (1 << $i));
    $snapshot = $invoke4('managedOptions');
    foreach ($flags as $key) assert($snapshot[$key] === $v4->p[$key]);
    assert(!$snapshot['LocalVideo'] && !$snapshot['ManualRec'] && !isset($snapshot['ExtendedEvents']));
}
$v4->p = array_replace($v4->p,$beta,['BatchSize'=>$oldConfig['BatchSize']],['CameraIP'=>'camera.local','Username'=>'user','Password'=>'private']);
$v4->a['ApiToken']='test';
$v4->a['ApiTokenExpiresAt']=time()+500;
$v4->a['ManagedOptions']=json_encode($invoke4('managedOptions'));
assert(count($invoke4('apiGroups',$invoke4('buildApiPollingQueue'))) === 7);
$v4->p['EnableApiAutoTracking']=$v4->p['EnableApiPTZ']=true;
assert(count($invoke4('apiGroups',$invoke4('buildApiPollingQueue'))) === 8);
$v4->p['EnableApiAutoTracking']=$v4->p['EnableApiPTZ']=false;
$selection=$invoke4('selectionForm');
assert(!$selection['loadValuesFromConfiguration'] && $selection['columns'][1]['edit']['type']==='CheckBox');
$rows=array_column($selection['values'],null,'option');
assert(!isset($rows['ApiDiagnostics']));
assert(!isset($rows['ChannelInfo']) && $rows['EnableApiIR']['active'] && !$rows['ManualRec']['active']);
$stored=array_map(static fn($row)=>['option'=>$row['option'],'active'=>$row['active']],array_reverse($selection['values']));
$v4->p['ApiSelection']=json_encode($stored);
assert(!$invoke4('disabledOptions',$invoke4('managedOptions')));
$invoke4('configureExtras',[]);
assert(!in_array('ManualRec', $invoke4('buildApiPollingQueue'), true));
assert(!$queue);
$v4->RequestAction('ApiHelp','ManualRec');
assert(str_contains($v4->fields['ApiDetails']['caption'],'SetManualRec'));
$v4->p['ExperimentalNvr']=true;
$v4->p['Channel']=2;
$mockOnline = [['channel'=>2,'online'=>1]];
$all=array_column($invoke4('selectionForm')['values'],'option');
$v4->p['ApiSelection']=json_encode(array_map(static fn($key)=>['option'=>$key,'active'=>$key!=='EnableApiFTP'],$all));
assert(!$invoke4('selected','EnableApiFTP') && $v4->p['EnableApiFTP']);
assert(isset($invoke4('disabledOptions',$invoke4('managedOptions'))['EnableApiFTP']));
// The registration label is for new variables only. Preserve both old defaults and custom names.
foreach (['Video am Visu-PC', 'Eingang aufnehmen', 'Video aufzeichnen'] as $existingName) {
    $videoName = $existingName;
    $invoke4('configureExtras',[]);
    $invoke4('prepareLocalVideo');
    assert($v4->registered['LocalVideo'][1] === 'Video aufzeichnen');
    assert(IPS_GetName('LocalVideo') === $existingName);
}
$html=$values['LocalVideo'];
assert(!str_contains($html,'<h1>') && str_contains($html,'object-fit:contain') && str_contains($html,'height:100dvh'));
assert(str_contains($html,'/proxy/45678') && str_contains($html,'captureStream'));
assert(!str_contains($html,'getDisplayMedia') && !str_contains($html,'Video öffnen'));
assert(!str_contains($html,'rtsp://') && !str_contains($html,'camera.local'));
$key4=$v4->a['VideoReadKey'];
assert(strlen($key4)===64 && str_contains($html,$key4));
assert(str_contains($html,'/hook/reolink_'.$v4->InstanceID));
assert($invoke4('allowVideoFrame','POST',$key4));
assert(!$invoke4('allowVideoFrame','GET',$key4));
assert(!$invoke4('allowVideoFrame','POST',''));
assert(!$invoke4('allowVideoFrame','POST','wrong'));
$jpg4="\xff\xd8\xffpreview\xff\xd9";
$queue=[['code'=>1,'error'=>['rspCode'=>-4]],$jpg4];
assert($invoke4('fetchSnapshot',true)===$jpg4 && !$queue);
assert(!str_contains(end($urls),'width=') && str_contains(end($urls),'channel=2'));
$node4 = static fn($name,$params)=>['code'=>0,'value'=>[$name=>['channel'=>2]+$params]];
// Exercise the scheduler without waiting for wall-clock timers.
$scheduled = clone $v4;
$poll = static fn($method,...$args) => (new ReflectionMethod($scheduled,$method))->invoke($scheduled,...$args);
$enable = static function(array $keys) use ($scheduled,$poll,$all) {
    $scheduled->p['ApiSelection'] = json_encode(array_map(static fn($key)=>['option'=>$key,'active'=>in_array($key,$keys,true)],$all));
    $poll('resetPollSchedule');
};
$scheduled->a['BatchRetry'] = 0;
$scheduled->p['BatchSize'] = 3;
// Ten minutes of fast answers, all camera options, no probes or retries.
$enable($all);
$tasks4=$poll('buildApiPollingQueue');
$due4=array_fill_keys($tasks4,0);
$freq4=array_fill_keys($tasks4,0);
$groups4=0;
for ($tick4=0;$tick4<600;$tick4+=5) {
    $groupsAt4=$poll('scheduledGroups',$tasks4,$due4,$tick4,4);
    $groups4+=count($groupsAt4);
    foreach ($groupsAt4 as $batch4) {
        assert(count($batch4)<=3);
        foreach ($batch4 as $task4) {
            $freq4[$task4]++;
            $due4[$task4]=$tick4+$poll('pollInterval',$task4);
        }
    }
}
assert(min($freq4)>0 && !isset($freq4['LedProgram']));
foreach (['IR','WhiteLed','PowerLed'] as $light4) assert($freq4[$light4]===120);
echo "10 min simulated: $groups4 groups, ".array_sum($freq4)." tasks, ".count($tasks4)." distinct tasks.\n";
// With the maximum configured batch size, respect the same LED deadlines.
$scheduled->p['BatchSize']=5;
$due4=array_fill_keys($tasks4,0);
$groups5=0;
for ($tick4=0;$tick4<600;$tick4+=5) {
    $groupsAt4=$poll('scheduledGroups',$tasks4,$due4,$tick4,4);
    $groups5+=count($groupsAt4);
    assert(!array_diff(['IR','WhiteLed','PowerLed'],$groupsAt4[0]));
    foreach ($groupsAt4 as $batch4) {
        assert(count($batch4)<=5);
        foreach ($batch4 as $task4) $due4[$task4]=$tick4+$poll('pollInterval',$task4);
    }
}
assert($groups5<$groups4);
echo "Batch size 5: $groups5 groups.\n";
$scheduled->p['BatchSize']=3;
$enable(['EnableApiIR','EnableApiWhiteLed','LedProgram','PowerLed','Volume']);
$scheduledRows=$poll('selectionRows');
assert($scheduledRows['EnableApiIR']['interval']==='5 s' && $scheduledRows['Volume']['interval']==='30 s');
assert($scheduledRows['LedProgram']['interval']==='5 s' && $scheduledRows['Battery']['interval']==='–');
assert($scheduledRows['LocalVideo']['status']==='Lokale Funktion');
$withoutZoom=clone $scheduled;
$withoutZoom->a['ApiCache']=json_encode(['GetPtzPreset'=>time()]);
$withoutZoom->a['AbilityCache']=json_encode(['ts'=>time(),'ability'=>['abilityChn'=>[2=>['ptzCtrl'=>['ver'=>0]]]]]);
$withoutZoom->RequestAction('ApiHelp','EnableApiPTZ');
assert(str_contains($withoutZoom->fields['ApiDetails']['caption'],'Nicht unterstützt'));
assert((new ReflectionMethod($withoutZoom,'selectionRows'))->invoke($withoutZoom)['EnableApiPTZ']['status']==='Teilweise bestätigt');
$ledAnswers = [
    $node4('PowerLed',['state'=>'KeepOn']) + ['cmd'=>'GetPowerLed'],
    $node4('WhiteLed',['state'=>1,'mode'=>3]) + ['cmd'=>'GetWhiteLed','range'=>['WhiteLed'=>['mode'=>[0,1,3]]]],
    $node4('IrLights',['state'=>'Auto']) + ['cmd'=>'GetIrLights']
];
$now4 = time();
// Live first pass for slow tasks, including a saved selection and an unsaved checkbox edit.
$live = clone $scheduled;
$liveCall = static fn($method,...$args) => (new ReflectionMethod($live,$method))->invoke($live,...$args);
$liveKeys = ['DayNight','Storage','Wifi','Guard'];
$live->p['BatchSize'] = 5;
$live->p['ApiSelection'] = json_encode(array_map(static fn($key)=>['option'=>$key,'active'=>in_array($key,$liveKeys,true)],$all));
$live->fields = [];
$live->p['ApiDiagnostics']=true;
$liveCall('configureRuntime');
$liveCall('clearApiChecks');
$live->a['ApiToken']='SECRET';
$live->a['ApiTokenExpiresAt']=time()+600;
$live->SetBuffer('InitialReads','');
$live->SetBuffer('PollDue',json_encode(array_fill_keys($liveKeys,$now4+600)));
$formRows = $liveCall('selectionForm')['values'];
$liveIndices = array_flip(array_column($formRows,'option'));
$formRows[$liveIndices['Wifi']]['active'] = false;
$liveCall('beginFeatureSweep');
$liveAnswers = [[
    ['cmd'=>'GetHddInfo','code'=>0,'value'=>['HddInfo'=>[['capacity'=>1000,'size'=>250,'mount'=>1]]]],
    $node4('PtzGuard',['benable'=>0,'bexistPos'=>1])+['cmd'=>'GetPtzGuard'],
    ['cmd'=>'GetWifiSignal','code'=>0,'value'=>['wifiSignal'=>3]],
    $node4('Isp',['dayNight'=>'Auto'])+['cmd'=>'GetIsp']
]];
$queue = $liveAnswers;
$liveCall('pollScheduled',$now4);
$liveCall('refreshFeatureTable');
assert(!$queue && count(end($calls))===4);
foreach ($live->fields['ApiSelection'] as $path=>$value) {
    assert(preg_match('/^values\\.(\\d+)\\.(status|version|readCmd|writeCmd|interval)$/D',$path,$match)===1);
    $formRows[$match[1]][$match[2]]=$value;
}
foreach ($liveKeys as $key) assert($formRows[$liveIndices[$key]]['status']==='Bestätigt',$key);
assert(!$formRows[$liveIndices['Wifi']]['active'] && $liveCall('selected','Wifi'));
$live->fields=[];
$liveCall('refreshFeatureTable');
assert(!isset($live->fields['ApiSelection']));
$live->buffers=[];
foreach ($liveKeys as $key) assert($liveCall('selectionRows')[$key]['status']==='Bestätigt');
$live->a['ApiConnectionFailures']=3;
$liveCall('updateApiDiagnostics',true,true);
assert($live->GetBuffer('InitialReads')==='1');
$live->SetBuffer('PollDue',json_encode(array_fill_keys($liveKeys,$now4+600)));
$live->SetBuffer('PushQueue',"pending\n");
$liveCall('pollScheduled',$now4+5);
assert($live->GetBuffer('InitialReads')==='1');
$live->SetBuffer('PushQueue','');
$live->a['BatchRetry']=0;
$live->a['ApiToken']='SECRET';
$live->a['ApiTokenExpiresAt']=time()+600;
$queue = $liveAnswers;
$liveCall('pollScheduled',$now4+5);
assert(!$queue && !$live->GetBuffer('InitialReads'));
$afterSweep=json_decode($live->GetBuffer('PollDue'),true);
foreach (['Storage'=>600,'Wifi'=>120,'DayNight'=>30,'Guard'=>30] as $key=>$seconds)
    assert($afterSweep[$key]===$now4+5+$seconds);
$liveCall('pollScheduled',$now4+10);
$live->p['Channel']=3;
$liveCall('configureRuntime');
assert($liveCall('selectionRows')['Storage']['status']==='Noch nicht geprüft');
$before4 = count($calls);
$queue = [$ledAnswers,$node4('AudioCfg',['volume'=>34])];
$poll('pollScheduled',$now4);
assert(!$queue && count($calls)===$before4+2 && $values['Volume']===34 && $values['LedProgram']===3);
assert(array_column($calls[$before4],'cmd') === ['GetIrLights','GetWhiteLed','GetPowerLed']);
assert($calls[$before4][1]['action']===1 && array_column(array_column($calls[$before4],'param'),'channel')===[2,2,2]);
$poll('pollScheduled',$now4+4);
$queue=[$ledAnswers];
$poll('pollScheduled',$now4+5);
assert(!$queue && count($calls)===$before4+3);
$poll('markSnapshot','first',true);
$poll('markSnapshot','second',true);
$poll('markSnapshot','first',false);
$poll('pollScheduled',$now4+10);
assert(count($calls)===$before4+3);
$poll('markSnapshot','second',false);
$queue=[$ledAnswers];
$poll('pollScheduled',$now4+10);
assert(!$queue);
// Three changes share one channel-scoped write and a single verification.
$before4=count($calls);
$queue=[$success,$node4('WhiteLed',['state'=>1,'mode'=>1,'bright'=>65])+['range'=>['WhiteLed'=>['mode'=>[0,1]]]]];
assert($scheduled->SetCameraSettings('{"WhiteLed":true,"Mode":1,"Bright":65}'));
assert(!$queue && $values['LedProgram']===1);
$writes4=array_values(array_filter(array_slice($calls,$before4),static fn($c)=>str_starts_with($c[0]['cmd'],'Set')));
assert(count($writes4)===1 && $writes4[0][0]['param']===['WhiteLed'=>['channel'=>2,'state'=>1,'mode'=>1,'bright'=>65]]);
assert(end($calls)[0]['cmd']==='GetWhiteLed');
assert(!$scheduled->SetCameraSettings('{"WhiteLed":true,"Bright":101}'));
assert(!$scheduled->SetCameraSettings('{"WhiteLed":true,"AutoTracking":false}'));
assert(!$scheduled->SetCameraSettings('{"EmailInterval":60,"EmailContent":2}'));
$enable(['EnableApiAutoTracking']);
$queue=[['code'=>0,'value'=>['channel'=>2,'bSmartTrack'=>0,'trackType'=>['people'=>1,'vehicle'=>0,'dog_cat'=>1]]],
    $success,['code'=>0,'value'=>['channel'=>2,'bSmartTrack'=>1,'trackType'=>['people'=>0,'vehicle'=>1,'dog_cat'=>1]]]];
assert($scheduled->SetCameraSettings('{"AutoTracking":true,"AutoTrackPerson":false,"AutoTrackVehicle":true}'));
assert(!$queue && $calls[count($calls)-2][0]['param']===['channel'=>2,'bSmartTrack'=>1,'trackType'=>['people'=>0,'vehicle'=>1,'dog_cat'=>1]]);
$enable(['EnableApiEmail']);
assert(!$scheduled->SetCameraSettings('{"EmailInterval":60,"EmailContent":2}'));
$direct4=clone $scheduled;
$direct4->p['ExperimentalNvr']=false;
$direct4->SetBuffer('DirectSession',(new ReflectionMethod($direct4,'cameraSession'))->invoke($direct4,$direct4->a['ApiToken']));
(new ReflectionMethod($direct4,'apiVersionSet'))->invoke($direct4,'email','v20');
$queue=[['code'=>0,'value'=>['Email'=>['intervalSec'=>30,'attachment'=>'no']]],$success,
    ['code'=>0,'value'=>['Email'=>['intervalSec'=>60,'attachment'=>'picture']]]];
assert($direct4->SetCameraSettings('{"EmailInterval":60,"EmailContent":2}'));
assert(!$queue && $calls[count($calls)-2][0]['param']===['Email'=>['intervalSec'=>60,'attachment'=>'picture']]);
// A valid mode without a usable list is readable, never a licence to write.
$enable(['EnableApiWhiteLed','LedProgram']);
$queue=[$node4('WhiteLed',['mode'=>'1','state'=>1])];
$poll('pollGroup',['WhiteLed']);
assert($values['LedProgram']===1 && IPS_GetVariable('LedProgram')['VariableAction']===0);
assert($poll('selectionRows')['LedProgram']['status']==='Nur lesbar');
assert($poll('selectionRows')['LedProgram']['writeCmd']==='–');
$queue=[$node4('WhiteLed',['mode'=>1])];
assert(!$poll('writeExtra','LedProgram',3) && !$queue);
$queue=[$node4('WhiteLed',['mode'=>1])+['range'=>['WhiteLed'=>['mode'=>['0','1','3']]]]];
$poll('pollGroup',['WhiteLed']);
assert(IPS_GetVariable('LedProgram')['VariableAction']===$scheduled->InstanceID);
assert($poll('selectionRows')['LedProgram']['status']==='Bestätigt');
assert($poll('ledModes',['min'=>0,'max'=>2])===[0,1,2]);
assert($poll('ledModes',['min'=>0,'max'=>999999])===[]);
$queue=[$node4('WhiteLed',['state'=>1])];
$poll('pollGroup',['WhiteLed']);
assert($poll('selectionRows')['LedProgram']['status']==='Daten fehlen');
assert($poll('selectionRows')['EnableApiWhiteLed']['status']==='Bestätigt');
// The NVR push master must never be guessed from a channel schedule.
$enable(['PushConfig']);
$queue=[['code'=>0,'value'=>['PushCfg'=>['token'=>'private']]]];
$poll('pollGroup',['PushConfig']);
assert(!$poll('usePushFallback') && $poll('selectionRows')['PushConfig']['status']==='Daten fehlen');
$scheduled->p['ExperimentalNvr']=false;
$values['PushConfig']=true;
$queue=[['code'=>0,'value'=>['enable'=>'0']]];
$poll('pollGroup',['PushConfig']);
assert($values['PushConfig']===false && $poll('selectionRows')['PushConfig']['status']==='Bestätigt');
$queue=[['code'=>0,'value'=>['PushCfg'=>['token'=>'private']]]];
$poll('pollGroup',['PushConfig']);
assert($poll('usePushFallback') && !str_contains(implode("\n",$scheduled->debug),'private'));
$queue=[['cmd'=>'GetPushV20','code'=>0,'value'=>['Push'=>['scheduleEnable'=>1]]]];
$poll('pollGroup',['PushConfig']);
assert(end($calls)[0]['cmd']==='GetPushV20' && $values['PushConfig']===false);
assert($poll('selectionRows')['PushConfig']['status']==='Daten fehlen');
$poll('apiVersionSet','push','v20');
$enable(['PushConfig','EnableApiPush']);
assert($poll('buildApiPollingQueue')===['Push']);
$queue=[['cmd'=>'GetPushV20','code'=>0,'value'=>['Push'=>['enable'=>1,'scheduleEnable'=>0]]]];
$poll('pollGroup',['Push']);
assert($values['PushConfig']===true && $poll('selectionRows')['PushConfig']['readCmd']==='GetPushV20');
assert($poll('selectionRows')['PushConfig']['status']==='Bestätigt');
assert(substr_count(implode("\n",$scheduled->debug),'V20-Rückfall erfolgreich')===1);
$queue=[['cmd'=>'GetPushV20','code'=>0,'value'=>['Push'=>['enable'=>0]]]];
$poll('pollGroup',['Push']);
assert(substr_count(implode("\n",$scheduled->debug),'V20-Rückfall erfolgreich')===1);
$scheduled->WriteAttributeString('PushCfgRetry','');
$queue=[['code'=>0,'value'=>['PushCfg'=>['enable'=>false]]]];
$poll('pollGroup',['PushConfig']);
assert($values['PushConfig']===false && $poll('selectionRows')['PushConfig']['readCmd']==='GetPushCfg');
$scheduled->p['EventMode']='tcp';
$scheduled->SetBuffer('PushStatus','TCP-Push bestätigt.');
$scheduled->SetBuffer('PushFallback','');
foreach ([true,false] as $oldSetting) {
    $scheduled->p['ApiSelection'] = json_encode([['option'=>'ExtendedEvents','active'=>$oldSetting],['option'=>'Volume','active'=>true]]);
    $rows = $poll('selectionRows');
    assert(!isset($rows['ExtendedEvents']) && $rows['Volume']['active'] && $scheduled->UsesTcpPush());
    assert(!str_contains(json_encode($rows), 'TCP-Push'));
}
$scheduled->SetBuffer('PushFallback','1');
$scheduled->p['ExperimentalNvr']=true;
$enable(['PowerLed','Battery']);
$queue=[[$ledAnswers[0],['cmd'=>'GetBatteryInfo','code'=>1,'error'=>['rspCode'=>-9]]]];
$poll('pollScheduled',$now4);
$deadlines=json_decode($scheduled->GetBuffer('PollDue'),true);
assert(!$queue && $deadlines['Battery']===$now4+300 && $deadlines['PowerLed']===$now4+5);
assert($scheduled->a['BatchRetry']===0 && json_decode($scheduled->GetBuffer('PollLoad'),true)['level']===0);
$enable(['EnableApiSensitivity']);
$poll('apiVersionSet','sensitivityMd','v20');
$before4=count($calls);
$queue=[$node4('MdAlarm',['scope'=>['cols'=>2,'rows'=>1,'table'=>'01'],'newSens'=>['sensDef'=>20]]),
    $node4('AiAlarm',['sensitivity'=>11]),$node4('AiAlarm',['sensitivity'=>12]),$node4('AiAlarm',['sensitivity'=>13])];
$poll('pollScheduled',$now4);
assert(!$queue && array_column(array_map(static fn($c)=>$c[0],array_slice($calls,$before4)),'cmd')
    === ['GetMdAlarm','GetAiAlarm','GetAiAlarm','GetAiAlarm']);
assert($poll('dueTasks',['Wifi','IR','Record','Email'],['Wifi'=>11,'IR'=>12,'Record'=>12,'Email'=>12],12)
    === ['Wifi','IR','Record','Email']);
foreach (['WhiteLed'=>5,'AutoTracking'=>10,'PTZ'=>15,'Volume'=>30,'Battery'=>120,'Storage'=>600] as $task=>$delay)
    assert($poll('pollInterval',$task)===$delay);
$load4=$poll('adjustPollLoad',[],800,false,100);
assert($load4['next']===105);
$load4=$poll('adjustPollLoad',$load4,850,false,105);
assert($load4['next']===115);
$load4=$poll('adjustPollLoad',$load4,0,true,115);
assert($load4['next']===135);
for ($i=1;$i<=8;$i++) {
    $load4=$poll('adjustPollLoad',$load4,100,false,$load4['next']);
    assert($load4['level']===2-intdiv($i,4));
}
$enable(['EnableApiIR','PowerLed','Volume','Wifi','Battery']);
$scheduled->p['BatchSize']=5;
assert(count($poll('apiGroups',$poll('buildApiPollingQueue'))[0])===5);
$scheduled->p['BatchSize']=1;
assert(count($poll('apiGroups',$poll('buildApiPollingQueue')))===5);
$before4=count($calls);
$queue=[$ledAnswers[2]];
$duringRequest = static fn() => $scheduled->SetBuffer('PushQueue','busy');
$poll('pollScheduled',$now4);
assert(!$queue && count($calls)===$before4+1);
$scheduled->SetBuffer('PushQueue','');
// A transport outage stops the tick even if other tasks are ready.
$poll('resetPollSchedule');
$before4=count($calls);
$queue=[false];
$poll('pollScheduled',$now4);
assert(!$queue && count($calls)===$before4+1);
assert(json_decode($scheduled->GetBuffer('PollLoad'),true)['next']===$now4+10);
$poll('pollScheduled',$now4+5);
assert(count($calls)===$before4+1);
$queue=[$ledAnswers[0],$node4('AudioCfg',['volume'=>32])];
$poll('pollScheduled',$now4+10);
assert(!$queue && count($calls)===$before4+3);
foreach ([
    ['ManualRec','Rec','enable',0,1,true,'SetManualRec'],
    ['Volume','AudioCfg','volume',20,55,55,'SetAudioCfg'],
    ['RecordAudio','Enc','audio',0,1,true,'SetEnc'],
    ['DayNight','Isp','dayNight','Auto','Black&White',2,'SetIsp'],
    ['PowerLed','PowerLed','state','Off','On',1,'SetPowerLed'],
    ['Guard','PtzGuard','benable',0,1,true,'SetPtzGuard']
] as [$key,$name,$field,$old,$target,$input,$cmd]) {
    $extra=match($key) {
        'Guard'=>['bexistPos'=>1,'timeout'=>45],
        'RecordAudio'=>['mainStream'=>['bitRate'=>1024]],
        'DayNight'=>['rotation'=>1],
        default=>[]
    };
    $queue=[$node4($name,[$field=>$old]+$extra),$success,$node4($name,[$field=>$target]+$extra)];
    $v4->RequestAction($key,$input);
    assert(!$queue && $values[$key] === $input, $key);
    $write=$calls[count($calls)-2][0];
    assert($write['cmd']===$cmd && $write['param'][$name]['channel']===2 && $write['param'][$name][$field]===$target);
    if ($key==='Guard') assert($write['param'][$name]['cmdStr']==='setPos' && !isset($write['param'][$name]['bSaveCurrentPos']));
    if ($key==='ManualRec') assert($write['param']['Rec']['duration']===600);
    if ($key==='RecordAudio') assert($write['param']['Enc']['mainStream']['bitRate']===1024);
}
$queue=[$node4('Rec',['enable'=>1]),$success,$node4('Rec',['enable'=>0])];
assert($invoke4('writeExtra','ManualRec',false) && !isset($calls[count($calls)-2][0]['param']['Rec']['duration']));
$queue=[$node4('AudioCfg',['volume'=>20]),$success,$node4('AudioCfg',['volume'=>20])];
assert(!$invoke4('writeExtra','Volume',35) && $values['Volume']===20);
assert(!$invoke4('writeExtra','Volume',101));
$queue=[['code'=>0,'value'=>['PowerLed'=>['channel'=>3,'state'=>'Off']]]];
assert(!$invoke4('writeExtra','PowerLed',1) && !$queue);
$queue=[$node4('PtzGuard',['bexistPos'=>0,'benable'=>0])];
assert(!$invoke4('writeExtra','Guard',true) && !$queue);
$queue=[$node4('WhiteLed',['mode'=>1])+['range'=>['WhiteLed'=>['mode'=>[0,1,3]]]], $success,
    $node4('WhiteLed',['mode'=>3])+['range'=>['WhiteLed'=>['mode'=>[0,1,3]]]]];
assert($invoke4('writeExtra','LedProgram',3));
$queue=[['code'=>0,'value'=>['HddInfo'=>[['capacity'=>1000,'size'=>250,'mount'=>1]]]],
    ['code'=>0,'value'=>['wifiSignal'=>3]],$node4('Battery',['batteryPercent'=>82]),
    ['code'=>0,'value'=>['typeInfo'=>'RLC-810A','boardInfo'=>'board','firmVer'=>'3.x']],
    ['code'=>0,'value'=>['PushCfg'=>['enable'=>1]]]];
foreach (['Storage','Wifi','Battery','ChannelInfo','PushConfig'] as $key) assert($invoke4('readExtra',$key)!==null);
assert(str_contains($values['Storage'],'75 %') && $values['Wifi']===3 && $values['Battery']===82);
assert($v4->DiscoveryModels()[2]==='RLC-810A' && str_contains($values['ChannelInfo'],'3.x'));
assert($values['PushConfig'] === true);
// Direct cameras use the same automatic selection, regardless of the old checkbox.
$directPoll = clone $v4;
$directPoll->p['ExperimentalNvr'] = false;
$directPoll->p['EventMode'] = 'poll';
$directPoll->p['ShowSnapshots'] = false;
foreach ([true,false] as $oldSetting) {
    $directPoll->p['ApiSelection'] = json_encode([['option'=>'ExtendedEvents','active'=>$oldSetting]]);
    $directPoll->SetBuffer('EventsRetry','');
    $queue = [$eventOn];
    $directPoll->Polling();
    assert(!$queue && end($calls)[0]['cmd']==='GetEvents');
    $queue = [['code'=>0,'value'=>['md'=>['alarm_state'=>0]]],$on];
    $directPoll->Polling();
    assert(!$queue && end($calls)[0]['cmd']==='GetAiState');
    $queue = [['code'=>0,'value'=>['ai'=>$on['value']]],['code'=>0,'value'=>['state'=>1]]];
    $directPoll->Polling();
    assert(!$queue && end($calls)[0]['cmd']==='GetMdState' && $directPoll->GetBuffer('Detection_POLLING_Bewegung')==='1');
}
$v4->p['ShowVisitorElements']=true;
$v4->p['ShowSnapshots']=false;
$v4->p['EventMode']='poll';
$queue=[['code'=>0,'value'=>['channel'=>2,'md'=>['alarm_state'=>1],'visitor'=>['alarm_state'=>1],
    'ai'=>['people'=>['support'=>1,'alarm_state'=>1]]]]];
$v4->Polling();
assert(!$queue && end($calls)[0]['cmd']==='GetEvents' && end($calls)[0]['param']['channel']===2);
assert($v4->GetBuffer('Detection_POLLING_Besucher')==='1' && $v4->GetBuffer('Detection_POLLING_Bewegung')==='1');
unset($mockOnline);
$queue=[['cmd'=>'GetEvents','code'=>0,'value'=>['channel'=>2,'ai'=>['people'=>['alarm_state'=>0]]]],
    ['cmd'=>'GetMdState','code'=>0,'value'=>['channel'=>2,'state'=>1]]];
$v4->Polling();
assert(!$queue && end($calls)[0]['cmd']==='GetMdState' && $v4->GetBuffer('Detection_POLLING_Person')==='0');
$mdFallback = ['cmd'=>'GetMdState','code'=>0,'value'=>['channel'=>2,'state'=>0]];
$queue=[['code'=>1],$mdFallback,$on,$mdFallback,$on];
$v4->Polling();
$v4->Polling();
assert(!$queue && end($calls)[0]['cmd']==='GetAiState');
assert($v4->GetBuffer('Detection_POLLING_Bewegung')==='0');
assert($calls[count($calls)-2][0]['param']['channel']===2);


$v4->p['ShowVisitorElements']=false;
$v4->p['ShowArchives']=false;
$v4->p['ShowSnapshots']=false;
$v4->p['ExperimentalNvr']=false;
$queue=[['code'=>0,'value'=>['DevInfo'=>['model'=>'E Series E540']]]];
$invoke4('apiGetDevInfoCached',true);
assert(!$invoke4('showManualVisitorOption') && !$v4->fields['ShowVisitorElements']['visible']);
assert(!$invoke4('visitorEnabled'));
$v4->p['ShowVisitorElements']=true;
assert(!$invoke4('showManualVisitorOption') && $invoke4('visitorEnabled'));
$v4->p['ShowVisitorElements']=false;
$queue=[['code'=>0,'value'=>['DevInfo'=>['model'=>'Reolink Video Doorbell WiFi']]]];
$invoke4('apiGetDevInfoCached',true);
assert(!$invoke4('showManualVisitorOption') && isset($v4->registered['Push_Besucher']));
assert($invoke4('visitorEnabled') && isset($v4->registered['Besucher']) && $values['Push_Besucher']);
$v4->RequestAction('Push_Besucher',false);
$invoke4('detectDoorbell','Reolink Video Doorbell PoE');
assert(!$values['Push_Besucher']);
$v4->p['ExperimentalNvr']=true;
assert(!$invoke4('visitorEnabled'));
$queue=[['code'=>0,'value'=>['status'=>[['channel'=>2,'online'=>1,'typeInfo'=>'Video Doorbell PoE']]]]];
$invoke4('readNvrChannels');
assert($invoke4('visitorEnabled') && !$values['Push_Besucher']);
$v4->p['Channel']=3;
assert(!$invoke4('visitorEnabled') && $invoke4('showManualVisitorOption'));
$hint = ['ip'=>$v4->p['CameraIP'],'model'=>'RLN8-410','channel'=>null];
$v4->p['DiscoveryInfo']=json_encode($hint);
assert($invoke4('showManualVisitorOption'));
$hint['channel']=3;
foreach (['IPC','–','UNKNOWN','RLC-810A'] as $model) {
    $hint['model']=$model;
    $v4->p['DiscoveryInfo']=json_encode($hint);
    assert($invoke4('showManualVisitorOption') === ($model !== 'RLC-810A'));
}
$v4->p['DiscoveryInfo']='';
assert(!$values['Push_Besucher'] && isset($v4->registered['Besucher'],$v4->registered['Push_Besucher']));
$v4->RequestAction('PreviewEvents','tcp');
assert(!isset($v4->fields['ShowTestElements']));
$v4->p['ExperimentalNvr']=false;
$v4->RequestAction('PreviewEvents','webhook');
assert($v4->fields['ShowTestElements']['visible']);
$v4->RequestAction('PreviewEvents','tcp');
assert(!$v4->fields['ShowTestElements']['visible']);

assert($upgrade->t['ApiRequestTimer'] === 5000 && !str_contains($form,'ApiInterval'));
$header4=$elements[0]['items'][1];
$column4=$header4['type']==='RowLayout' ? $header4['items'][1] : $header4;
$labels4=array_column($column4['items'],'name');
assert($labels4[0]==='DevLine1' && end($labels4)==='FirmwareCheck');
assert(in_array('Bewegungserkennung',array_column($elements,'caption'),true));
assert(in_array('Lichtsteuerung',array_column($elements,'caption'),true));
assert(!in_array('Sicherheit und Intervalle',array_column($elements,'caption'),true));
$when=strtotime('2026-06-01 04:00:10');
assert(!$invoke4('restartDue',$when) && $upgrade->t['RebootCheck']===0);
foreach (['daily','weekly','monthly'] as $period) {
    $v4->p['RebootSchedule']=$period;
    assert($invoke4('restartDue',$when) && !$invoke4('restartDue',$when+60));
    assert($invoke4('restartDue',$when+86400)===($period==='daily'));
}
$v4->p['ExperimentalNvr']=true;
assert(str_contains($invoke4('cameraRestart',true,$when),'Direktkameras') && !$queue);
$v4->p['ExperimentalNvr']=false;
foreach ([[],['type'=>'NVR'],['type'=>'IPC','exactType'=>'HOMEHUB'],['type'=>'IPC','exactType'=>'WIFI_NVR'],
    ['type'=>'IPC','exactType'=>'unknown'],['type'=>'IPC','model'=>'Reolink Home Hub'],['type'=>'IPC','model'=>'RLN8-410']] as $dev4) {
    $queue=[['code'=>0,'value'=>['DevInfo'=>$dev4]]];
    assert(str_contains($invoke4('cameraRestart',true,$when),'abgebrochen') && !$queue);
}
$queue=[['code'=>0,'value'=>['DevInfo'=>['type'=>'IPC']]],['cmd'=>'Reboot','code'=>0,'value'=>['rspCode'=>200]]];
$v4->log=[];
assert(str_contains($invoke4('cameraRestart',false,$when),'bestätigt') && !$queue);
assert(end($calls)===[['cmd'=>'Reboot']] && $invoke4('cameraRestart',false,$when+1)==='');
assert(count($v4->log)===1 && $v4->log[0][0]===KL_MESSAGE && str_contains($v4->log[0][1],'Geplanter'));
assert($invoke4('directCameraInfo',['type'=>'IPC','exactType'=>'WIFI_SOLO_IPC']));
$devWifi=['code'=>0,'value'=>['DevInfo'=>['type'=>'IPC','exactType'=>'WIFI_SOLO_IPC','model'=>'E Series E540']]];
$v4->a['RestartMonitor']='';
$v4->a['LastRebootAttempt']=0;
$v4->a['ApiToken']='test';
$v4->a['ApiTokenExpiresAt']=time()+500;
$queue=[$devWifi,['cmd'=>'Reboot','code'=>0,'value'=>['rspCode'=>200]]];
$v4->log=[];
$v4->RequestAction('RebootCamera',true);
assert(!$queue && str_contains($v4->fields['RebootResult']['caption'],'Bitte warten'));
$watch=$invoke4('restartState');
assert($watch['pending'] && !$watch['offline']);
assert(count($v4->log)===1 && $v4->log[0][0]===KL_MESSAGE && str_contains($v4->log[0][1],'Manueller'));
$paused=clone $v4;
$paused->p['LegacySnapshot']=true;
$paused->p['EventMode']='tcp';
$paused->a['FeatureCursor']=1;
$paused->SetBuffer('PushFallback','1');
$paused->SetBuffer('Phase','listen');
$beforeRequests=count($urls);
$beforeFrames=count($paused->sent);
$paused->Maintain();
$paused->ReceiveData('{"Buffer":"bad"}');
$paused->Polling();
$paused->GetToken();
$paused->FirmwareCheckTimer();
$paused->CheckNextFeature();
assert((new ReflectionMethod($paused,'fetchSnapshot'))->invoke($paused)===null);
assert((new ReflectionMethod($paused,'apiCall'))->invoke($paused,[['cmd'=>'GetDevInfo']])===null);
assert((new ReflectionMethod($paused,'portOpen'))->invoke($paused,true)===null);
assert($paused->a['FeatureCursor']===1 && count($urls)===$beforeRequests && count($paused->sent)===$beforeFrames);
assert($paused->GetBuffer('Phase')==='listen' && count($paused->log)===1);
$watch['start']=time()-35;
$v4->a['RestartMonitor']=json_encode($watch);
$probeErrors=[$invoke4('apiBase').'/api.cgi'=>7];
assert($invoke4('monitorRestart',time()) && $invoke4('restartState')['offline']);
assert(str_contains($v4->fields['RebootResult']['caption'],'Bitte warten'));
$probeErrors=[];
$errorsBefore = [GetValue('ApiErrors'),GetValue('ApiLastError'),$v4->a['ApiConnectionFailures'],$v4->a['ApiMinuteCounts']];
$queue=[['code'=>1,'error'=>['rspCode'=>-6]]];
assert($invoke4('monitorRestart',time()) && !$queue && count($v4->log)===1);
$v4->a['LastTokenErrorTs']=0;
$queue=[$login,'bad json'];
assert($invoke4('monitorRestart',time()) && !$queue && count($v4->log)===1);
assert($errorsBefore === [GetValue('ApiErrors'),GetValue('ApiLastError'),$v4->a['ApiConnectionFailures'],$v4->a['ApiMinuteCounts']]);
$queue=[$devWifi];
assert(!$invoke4('monitorRestart',time()) && !$queue);
assert(str_contains($v4->fields['RebootResult']['caption'],'Wieder erreichbar am'));
assert(str_contains($invoke4('restartForm')['items'][1]['caption'],'Sekunden'));
assert(!$invoke4('monitorRestart',time()));
assert(count($v4->log)===2 && $v4->log[1][0]===KL_MESSAGE && str_contains($v4->log[1][1],'Sekunden'));
assert($v4->t['TokenRenewalTimer'] > 0 && !$invoke4('restartPending'));
$queue=[$devWifi];
assert($invoke4('apiCall',[['cmd'=>'GetDevInfo']])!==null && !$queue);
$v4->a['RestartMonitor']=json_encode($watch);
$queue=[$devWifi];
assert(!$invoke4('monitorRestart',time()) && !$queue);
assert(str_contains($v4->fields['RebootResult']['caption'],'Keine Unterbrechung'));
$v4->a['RestartMonitor']=json_encode($watch);
// The normal timer must not run regular API work in the same tick as recovery or timeout.
$timerCam=clone $v4;
$timerCam->log=[];
$watchTimer=$watch;
$watchTimer['start']=time()-295;
$timerCam->a['RestartMonitor']=json_encode($watchTimer);
$probeErrors=[$invoke4('apiBase').'/api.cgi'=>7];
$oldUrlCount=count($urls);
$timerCam->ExecuteApiRequests(true);
assert(count($urls)===$oldUrlCount+1 && end($urls)===$invoke4('apiBase').'/api.cgi' && !$timerCam->log);
$watchTimer['start']=time()-301;
$timerCam->a['RestartMonitor']=json_encode($watchTimer);
$timerCam->ExecuteApiRequests(true);
assert(count($urls)===$oldUrlCount+1 && count($timerCam->log)===1 && $timerCam->log[0][0]===KL_WARNING);
assert(!json_decode($timerCam->a['RestartMonitor'],true)['pending']);
$probeErrors=[];
$v4->log=[];
assert(!$invoke4('monitorRestart',$watch['start']+300) && !$queue);
assert(!$invoke4('monitorRestart',$watch['start']+305));
assert(count($v4->log)===1 && $v4->log[0][0]===KL_WARNING && str_contains($v4->log[0][1],'5 Minuten'));
assert(str_contains($v4->fields['RebootResult']['caption'],'nicht bestätigt'));
echo "4.0 features and beta 3.2 compatibility checks passed\n";
