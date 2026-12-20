<?php
// Run with php -n -d zend.assertions=1 -d assert.exception=1 tests/check.php
if ((int)ini_get('zend.assertions') !== 1) throw new RuntimeException('Enable assertions');
error_reporting(E_ALL);
const CURLM_OK = 0, KR_READY = 1, KL_ERROR = 1, KL_MESSAGE = 10201, KL_WARNING = 10204, IPS_KERNELMESSAGE = 10001, CURLINFO_RESPONSE_CODE = 99;
foreach (explode(' ', 'SSL_VERIFYPEER SSL_VERIFYHOST RETURNTRANSFER HTTPHEADER POST POSTFIELDS CONNECTTIMEOUT TIMEOUT NOBODY FOLLOWLOCATION PROXY CONNECTTIMEOUT_MS TIMEOUT_MS WRITEFUNCTION') as $i => $k) {
    define("CURLOPT_" . $k, $i);
}
function curl_init($url) { global $urls; $urls[] = $url; return $url; }
function curl_setopt_array($ch, $a) {
    global $calls, $tls;
    $tls = [$a[CURLOPT_SSL_VERIFYPEER], $a[CURLOPT_SSL_VERIFYHOST]];
    if (isset($a[CURLOPT_WRITEFUNCTION])) {
        global $serviceChecks;
        $timeout = $a[CURLOPT_NOBODY] ? 2000 : 3000;
        assert($a[CURLOPT_CONNECTTIMEOUT_MS] === $timeout && $a[CURLOPT_TIMEOUT_MS] === $timeout);
        assert(!$a[CURLOPT_FOLLOWLOCATION] && !isset($a[CURLOPT_POSTFIELDS]) && str_ends_with($ch,'/api.cgi'));
        assert($a[CURLOPT_WRITEFUNCTION]($ch,'test') === 4);
        $serviceChecks[] = [$ch, $a[CURLOPT_NOBODY], $timeout];
        return;
    }
    if (!empty($a[CURLOPT_NOBODY])) {
        assert($a[CURLOPT_CONNECTTIMEOUT_MS] === 1000 && $a[CURLOPT_TIMEOUT_MS] === 1000);
        assert(!$a[CURLOPT_FOLLOWLOCATION] && !isset($a[CURLOPT_POSTFIELDS]) && !str_contains($ch,'@'));
        return;
    }
    $calls[] = json_decode($a[CURLOPT_POSTFIELDS] ?? '[]', true);
}
function IPS_Sleep($milliseconds) { assert(in_array($milliseconds,[60,160,250],true)); }
function curl_errno($ch) { global $probeErrors; return $probeErrors[$ch] ?? 0; }
function REOCAM_UsesTcpPush($id) { global $upgrade,$secondChannel; return ($id === 12345 ? $upgrade : $secondChannel)->UsesTcpPush(); }
function curl_exec($ch) {
    if (str_ends_with($ch, '/api.cgi')) return '';
    global $queue, $duringRequest, $calls, $mockOnline;
    if (isset($mockOnline) && (end($calls)[0]['cmd'] ?? '') === 'GetChannelstatus') {
        return json_encode([['cmd'=>'GetChannelstatus','code'=>0,'value'=>['status'=>$mockOnline]]]);
    }
    if (isset($duringRequest)) {
        $callback = $duringRequest;
        $duringRequest = null;
        $callback();
    }
    if (!$queue) throw new RuntimeException('Unexpected request');
    $item = array_shift($queue);
    if ($item === false) return false;
    return is_string($item) ? $item : json_encode(array_is_list($item) ? $item : [$item]);
}
function curl_multi_init() { return true; }
function curl_multi_add_handle($multi, $ch) {}
function curl_multi_exec($multi, &$running) { $running = 0; return CURLM_OK; }
function curl_multi_remove_handle($multi, $ch) {}
function curl_multi_close($multi) {}
function curl_getinfo($ch, $option) {
    global $httpsStatus;
    if (is_array($httpsStatus[$ch] ?? null)) return array_shift($httpsStatus[$ch]);
    return $httpsStatus[$ch] ?? 200;
}
function curl_close($ch) {}
function IPS_GetKernelDir() { return '/test/'; }
function IPS_SetMediaFile($id,$file,$cached) {}
function IPS_SetMediaContent($id,$data) { global $snapshotData; $snapshotData[$id] = base64_decode($data); }
function IPS_SendMediaEvent($id) {}
function IPS_MediaExists($id) { return $id === 45678; }
function IPS_GetMedia($id) { assert($id === 45678); return ['MediaFile'=>'rtsp://user:private@camera.local:554/h264Preview_01_sub']; }
function IPS_VariableProfileExists($name) { return true; }
function IPS_GetInstanceListByModuleID($guid) { global $module, $sockets, $cameraIDs;
    if ($guid === '{3CFF0FD9-E306-41DB-9B5A-9D06D38576C3}') return $sockets ?? [99902];
    assert($guid === $module['id']);
    return $cameraIDs ?? [12345]; }
function IPS_GetInstanceList() { return [12345,99901,99902]; }
function IPS_HasChanges($id) { global $pendingIO; return $pendingIO ?? false; }
function IPS_InstanceExists($id) { return in_array($id,[12345,99901,99902],true); }
function IPS_GetInstance($id) {
    global $module,$connected,$socketID,$foreignIO;
    return ['ModuleInfo'=>['ModuleID'=>$id===99902?'{3CFF0FD9-E306-41DB-9B5A-9D06D38576C3}':($id===99901 && !empty($foreignIO)?'other':$module['id'])],
        'InstanceStatus'=>$connected?102:104, 'ConnectionID'=>$socketID ?? 0];
}
function REOCAM_QueuePush($id,$owner,$channel,$payload) {
    global $secondChannel;
    assert($id === $secondChannel->InstanceID);
    return $secondChannel->QueuePush($owner,$channel,$payload);
}
function REOCAM_ProcessPush($id) {
    global $secondChannel;
    assert($id === $secondChannel->InstanceID);
    $secondChannel->ProcessPush();
}
function IPS_RunScriptText($script) { global $snapshotJobs; $snapshotJobs[] = $script; return true; }
function REOCAM_ChannelState($id,$channel) {
    global $receiver;
    assert($id === $receiver->InstanceID);
    return $receiver->ChannelState($channel);
}
function IPS_CreateInstance($moduleID) {
    global $sockets,$createdIO;
    assert($moduleID === '{3CFF0FD9-E306-41DB-9B5A-9D06D38576C3}' && !$sockets);
    $sockets = [99902];
    $createdIO = [];
    return 99902;
}
function IPS_SetProperty($id,$key,$value) {
    global $createdIO;
    assert($id === 99902 && is_array($createdIO));
    $createdIO[$key] = $value;
    return true;
}
function IPS_ApplyChanges($id) {
    global $createdIO,$applyCount,$onSocketApply;
    $applyCount = ($applyCount ?? 0) + 1;
    assert($id === 99902 && $createdIO === ['Host'=>'camera.local','Port'=>9000,'Open'=>true]);
    if (isset($onSocketApply)) $onSocketApply();
    return true;
}
function IPS_ConnectInstance($id,$parent) {
    global $socketID;
    assert($id === 12345 && $parent === 99902 && !$socketID);
    $socketID = $parent;
    return true;
}
function IPS_GetProperty($id, $key) {
    global $installed;
    if ($id===99902 || $id===99903) return $key==='Host' ? 'camera.local' : 9000;
    return $installed[$key];
}
function IPS_GetName($id) { global $socketName, $videoName; if ($id === 'LocalVideo') return $videoName ?? 'Video am Visu-PC'; return $id === 99902 ? ($socketName ?? '') : 'Bestehender Eingang'; }
function IPS_SetName($id,$name) { global $socketName; assert($id === 99902, 'Only the test client socket may be renamed'); $socketName = $name; return true; }
function IPS_GetKernelRunlevel() { return KR_READY; }
function IPS_SemaphoreEnter($name, $timeout) {
    global $busyLocks;
    return empty($busyLocks[$name]);
}
function IPS_SemaphoreLeave($name) { global $released; $released[] = $name; }
function GetValue($id) { global $values; return $values[[42=>'Person',43=>'Tier',44=>'Fahrzeug'][$id] ?? $id] ?? false; }
function IPS_GetVariable($id) { global $actions; return ['VariableAction'=>$actions[$id] ?? 0]; }
function IPS_GetObject($id) { global $hidden; return ['ObjectPosition'=>20,'ObjectIsHidden'=>$hidden[$id] ?? false]; }
function IPS_SetHidden($id, $state) { global $hidden; $hidden[$id] = $state; }
class IPSModuleStrict
{
    public $InstanceID = 12345, $a = [], $p = [], $t = [], $debug = [], $fields = [], $timers = [];
    public $buffers = [], $sent = [], $registered = [];
    public function SetBuffer($key,$s) { $this->buffers[$key] = $s; }
    public function GetBuffer($key) { return $this->buffers[$key] ?? ''; }
    public function SendDataToParent($s) { $this->sent[] = hex2bin(json_decode($s,true)['Buffer']); }
    public function Create(): void {}
    public function ApplyChanges(): void {}
    public function Migrate(string $JSONData): string { return ''; }
    public function SetStatus($status) { assert($status === 102); }
    public function __call($method, $args) {
        [$name, $value] = array_pad($args, 2, null);
        if (str_starts_with($method, 'RegisterProperty')) $this->p[$name] = $value;
        elseif (str_starts_with($method, 'RegisterAttribute') || str_starts_with($method, 'WriteAttribute')) $this->a[$name] = $value;
        elseif (str_starts_with($method, 'ReadAttribute')) return $this->a[$name] ?? throw new Exception($name);
        elseif (str_starts_with($method, 'ReadProperty')) return $this->p[$name] ?? throw new Exception($name);
        elseif (str_starts_with($method,'RegisterVariable')) $this->registered[$name] = $args;
        elseif ($method === 'RegisterTimer') $this->timers[$name] = $args[2];
        elseif (!in_array($method, ['RegisterMessage','RegisterHook','RegisterVariableInteger','RegisterVariableBoolean'])) throw new Exception($method);
    }
    public function EnableAction($ident) { global $actions; $actions[$ident] = $this->InstanceID; }
    public function DisableAction($ident) { global $actions; $actions[$ident] = 0; }
    public function GetStatus() { return 102; }
    public function GetIDForIdent($k) { if (isset($this->registered[$k])) return ['Tier'=>43,'Fahrzeug'=>44][$k] ?? $k; if ($k === 'StreamURL') return 45678; if ($k === 'Person') return 42; return in_array($k, ['Person','ApiLastSuccess','ApiOnline','ApiErrors','ApiLatency','KameraOnline','IRLights','WhiteLed','NvrPush','NvrFTP','NvrRecord','NvrEmail','EmailNotify','FTPEnabled','PushNotify','RecEnabled','EmailInterval','EmailContent','SirenEnabled']) ? $k : false; }
    public function SetTimerInterval($k, $v) { assert(isset($this->timers[$k])); $this->t[$k] = $v; }
    public function SendDebug($k, $msg, $f) { assert($f === 0); $this->debug[] = $k . ' | ' . $msg; }
    public array $log = [];
    public function LogMessage($msg, $f) { $this->log[] = [$f,$msg]; $this->debug[] = $msg; }
    public function SetValue($k, $x) { global $values; $values[$k] = $x; }
    public function UpdateFormField($k, $field, $value) { $this->fields[$k][$field] = $value; }
}
$root = dirname(__DIR__);
foreach (['library.json','Reolink/module.json','Reolink/locale.json'] as $file) {
    $json[$file] = json_decode(file_get_contents("$root/$file"), true, 512, JSON_THROW_ON_ERROR);
}
$module = $json['Reolink/module.json'];
assert($module['type'] === 3 && $module['prefix'] === 'REOCAM' && $module['name'] === 'Reolink');
require "$root/Reolink/module.php";
$r = new Reolink();
$r->Create();
$r->p['ApiDiagnostics'] = json_decode($r->Migrate('{"configuration":{},"attributes":{}}'),true)['configuration']['ApiDiagnostics'];
assert($r->p['ApiDiagnostics']);
foreach ($r->timers as $script) {
    assert(preg_match('/REOCAM_(\w+)\(/', $script, $match) && is_callable([$r, $match[1]]));
}
$call = static fn($name, ...$args) => (new ReflectionMethod($r, $name))->invoke($r, ...$args);
$r->SetBuffer('PortCheck', json_encode(['host'=>'camera.local','ts'=>time(),'open'=>true]));
assert(!$r->p['ExperimentalNvr'] && $call('channel') === 0);
$r->p = array_replace($r->p, ['EnablePolling'=>true, 'PollingInterval'=>4, 'ShowSnapshots'=>false,
    'CameraIP'=>'camera.local', 'Username'=>'user', 'Password'=>'private', 'VerifyTLS'=>true, 'UseHttps'=>true]);
$call('configureRuntime');
// Existing installations retain their direct RTSP endpoints, credentials and options.
$before = $r->p;
$oldURL = 'rtsp://user:private@camera.local:554/h264Preview_01_sub';
assert($call('GetStreamURL', $oldURL) === $oldURL);
$r->p['StreamType'] = 'main';
assert($call('GetStreamURL', $oldURL) === 'rtsp://user:private@camera.local:554');
$r->p['StreamType'] = 'sub';
$r->a['ApiVersionCache'] = json_encode(['push'=>['ts'=>time(),'ver'=>'legacy'],
    'record'=>['ts'=>time(),'ver'=>'legacy','v20First'=>true]]);
$r->a['LastFeatureCheck'] = time();
$call('configureRuntime');
assert($r->p === $before && $r->a['LastFeatureCheck'] === 0 && $r->a['ApiVersionCache'] === '{}');
$r->a['ManagedOptions'] = json_encode($call('managedOptions'));
$call('apiVersionSet', 'push', 'legacy');
$call('configureRuntime');
assert($call('apiVersionGet', 'push') === 'legacy');
$r->ResetApiCache();
$login = ['code'=>0, 'value'=>['Token'=>['name'=>'SECRET','leaseTime'=>600]]];
$on = ['code'=>0, 'value'=>['people'=>['alarm_state'=>1]]];
$eventOn = ['cmd'=>'GetEvents','code'=>0,'value'=>['md'=>['alarm_state'=>0],'ai'=>$on['value']]];
$eventOff = ['cmd'=>'GetEvents','code'=>0,'value'=>['md'=>['alarm_state'=>0],'ai'=>['people'=>['alarm_state'=>0]]]];
$queue = [$login, $eventOn, $eventOn, $eventOn, ['code'=>1,'error'=>['rspCode'=>-6]], $login, $eventOff];
$r->Polling();
assert(GetValue('Person') && $r->t['TokenRenewalTimer'] === 500000 && $calls[1][0]['param']['channel'] === 0);
assert($tls === [true, 2] && GetValue('ApiOnline') && GetValue('ApiLastSuccess') > 0);
$r->t['Person_Reset'] = 1;
$r->Polling();
assert($r->t['Person_Reset'] === 9000);
$r->Polling();
assert(GetValue('Person'));
$r->Polling();
assert(GetValue('Person') && !$queue && count($calls) === 7 && GetValue('ApiErrors') === 1);
assert(in_array('POLLING | Direktkamera – Person erkannt', $r->debug, true));
assert(in_array('POLLING | Direktkamera – Person nicht mehr gemeldet', $r->debug, true));
assert(count(array_keys($r->debug, 'POLLING | Direktkamera – Person erkannt', true)) === 1);
$startDebug = count($r->debug);
$call('ProcessAllData', ['alarm'=>['type'=>'PEOPLE','serial'=>'hide-serial']]);
$call('ProcessAllData', ['alarm'=>['type'=>'hide-unknown']]);
$hookLog = implode("\n", array_slice($r->debug,$startDebug));
assert(str_contains($hookLog,'WEBHOOK | Direktkamera – Person empfangen') && !str_contains($hookLog,'POLLING'));
assert(!str_contains($hookLog,'hide-'));
$call('dbg', 'test', 'https://user:hide-password@cam/?token=hide-query', [
    'serialNumber'=>'hide-serial','User'=>['password'=>'hide-secret'],'api_key'=>'hide-key',
    'path'=>'http://cam/?key=hide-hook','uid'=>'hide-uid','hookBody'=>'hide-body',
    'child'=>(object)['WebHookSecret'=>'hide-nested','Authorization'=>'hide-header']]);
assert(!str_contains(end($r->debug),'hide-'));
$call('debugState','TEST','health','stabil');
$call('debugState','TEST','health','stabil');
assert(count(array_keys($r->debug,'TEST | stabil',true)) === 1);
$r->ResetMoveTimer('Person');
assert(!GetValue('Person'));
$capture = clone $r;
$opts = new ReflectionMethod($capture,'snapshotOptions');
assert(!$opts->invoke($capture)['visible']);
$capture->RequestAction('PreviewSnapshots',true);
assert($capture->fields['SnapshotTypes']['visible'] && !$capture->p['ShowSnapshots']);
$capture->p['ShowSnapshots'] = true;
$allowed = new ReflectionMethod($capture,'snapshotEnabled');
foreach (['Person','Tier','Fahrzeug','Bewegung'] as $type) {
    assert($allowed->invoke($capture,$type));
    $capture->p['Capture'.$type] = false;
    assert(!$allowed->invoke($capture,$type));
}
assert($allowed->invoke($capture,'Besucher') && $allowed->invoke($capture,'Test'));
$beforeImages = count($calls);
(new ReflectionMethod($capture,'ProcessAllData'))->invoke($capture,['alarm'=>['type'=>'PEOPLE']]);
assert(GetValue('Person') && count($calls)===$beforeImages);
$capture->ResetMoveTimer('Person');
(new ReflectionMethod($capture,'updateDetectionState'))->invoke($capture,'people',1,'POLLING');
assert(GetValue('Person') && count($calls)===$beforeImages);
$capture->ResetMoveTimer('Person');
$r->p['WebhookSecret'] = 'key';
assert(!$call('authorizedHook', false));
$_SERVER['HTTP_X_REOLINK_KEY'] = 'key';
assert($call('authorizedHook', false) && !$call('authorizedHook', true));
$r->p['EnableApiPTZ'] = true;
$_SERVER['REQUEST_METHOD'] = 'POST';
assert($call('authorizedHook', true, $r->a['PtzKey']));
assert(!$call('authorizedHook', true, ['invalid']) && !$call('authorizedHook', true, 'wrong'));
$_SERVER['REQUEST_METHOD'] = 'GET';
assert(!$call('authorizedHook', true, $r->a['PtzKey']));
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTP_X_REOLINK_PTZ'] = $r->a['PtzKey'];
assert($call('authorizedHook', true));
$r->RequestAction('ScanNvr', true);
assert(str_contains($r->fields['NvrResult']['caption'], 'aktivieren'));
$r->p['Channel'] = 2;
assert($call('channel') === 0);
$r->p['ExperimentalNvr'] = true;
$call('configureRuntime');
assert($call('authorizedHook', true) && $r->a['ApiToken'] === '');
assert(in_array('PTZ', $call('buildApiPollingQueue'), true));
assert(!$r->p['EnableNvrWrites']);
$queue = [$login, ['cmd'=>'GetChannelstatus', 'code'=>0, 'value'=>['status'=>[
    ['channel'=>2, 'name'=>'Garten', 'online'=>1, 'typeInfo'=>'RLC-810A'], ['channel'=>5, 'name'=>'Hof', 'online'=>0], ['channel'=>-1]
]]]];
$r->RequestAction('ScanNvr', true);
$options = json_decode($r->fields['Channel']['options'], true);
assert($r->DiscoveryModels() === [2=>'RLC-810A']);
assert($r->DiscoveryChannels() === [2 => 'Garten']);
assert(count($options) === 64 && $options[0]['value'] === 2 && str_contains($options[0]['caption'], 'Garten · RLC-810A (online'));
assert(str_contains($options[1]['caption'], 'Hof (offline') && $r->p['Channel'] === 2);
assert(str_ends_with($call('GetStreamURL'), '/Preview_03_sub'));
assert($call('apiCall', [['cmd'=>'SetPushV20']]) === null && !$queue);
$queue = [['code'=>1],['code'=>0,'value'=>['state'=>0]],$on, 'not a JPEG', "\xff\xd8\xfftest\xff\xd9"];
$r->Polling();
assert(end($calls)[0]['param']['channel'] === 2);
assert($call('fetchSnapshot') === null && $call('fetchSnapshot') !== null);
assert(str_contains(end($urls), 'channel=2') && !str_contains(end($urls), 'password='));
$queue = [[['cmd'=>'GetWhiteLed','code'=>0,'value'=>['WhiteLed'=>['state'=>1]]],
    ['cmd'=>'GetIrLights','code'=>0,'value'=>['IrLights'=>['state'=>'Auto']]]]];
$call('pollGroup', ['IR','WhiteLed']);
assert(count(end($calls)) === 2 && GetValue('WhiteLed') && GetValue('IRLights') === 2);
$r->a['DevInfoCache'] = json_encode(['ip'=>'camera.local', 'ts'=>time(), 'devInfo'=>['buildDay'=>'test']]);
$r->a['AbilityCache'] = json_encode(['ts'=>time(), 'ability'=>['abilityChn'=>[2=>['ptz'=>['ver'=>1]]]]]);
$call('apiVersionSet', 'email', 'v20');
$call('apiVersionSet', 'ftp', 'legacy');
$r->RequestAction('ScanNvr', '192.0.2.15');
assert(!$queue);
$queue = [['cmd'=>'GetChannelstatus','code'=>0,'value'=>['status'=>[['channel'=>2,'name'=>'Garten','online'=>1]]]]];
$form = $r->GetConfigurationForm();
assert($r->t['FeatureCheck'] === 1000 && $r->a['FeatureCursor'] === 1);
assert(str_contains($form, 'EnableNvrWrites'));
assert(str_contains($form, 'Garten') && !$queue);
$elements = json_decode($form, true, 512, JSON_THROW_ON_ERROR)['elements'];
assert(!in_array('ApiFeatureMatrix', array_column($elements, 'name'), true));
$panel = array_column($elements, null, 'caption')['API-Funktionen'];
$items = array_column($panel['items'],null,'name');
assert(!str_contains($form, 'ApiFeatureMatrix') && !$items['ApiTechnical']['value']);
assert(end($panel['items'])['name']==='ApiDiagnostics');
$list=$items['ApiSelection'];
assert(count(array_filter($panel['items'],fn($item)=>$item['type']==='List'))===1);
$rows = array_column($list['values'],null,'option');
assert(!isset($rows['ApiDiagnostics']) && isset($rows['ChannelInfo']) && !isset($rows['ExtendedEvents']));
assert($rows['EnableApiIR']['status']==='Bestätigt' && $rows['EnableApiIR']['version']==='Standard');
assert($rows['EnableApiWhiteLed']['status']==='Bestätigt');
assert($rows['EnableApiPTZ']['status']==='Gemeldet');
assert($rows['EnableApiFTP']['version']==='Legacy' && $rows['EnableApiEmail']['version']==='V20');
assert($rows['EnableApiRecord']['version']==='Unbestimmt');
assert($rows['EnableApiEmail']['readCmd']==='GetEmailV20' && $rows['EnableApiEmail']['writeCmd']==='SetEmailV20');
assert($rows['EnableApiFTP']['readCmd']==='GetFtp' && $rows['EnableApiFTP']['writeCmd']==='SetFtp');
assert($rows['EnableApiIR']['readCmd']==='GetIrLights' && $rows['EnableApiIR']['writeCmd']==='SetIrLights');
assert($rows['EnableApiRecord']['readCmd']==='–' && $rows['EnableApiRecord']['writeCmd']==='–');
assert($rows['PowerLed']['readCmd']==='GetPowerLed' && $rows['PowerLed']['writeCmd']==='SetPowerLed');
assert($rows['Battery']['writeCmd']==='–' && $rows['ChannelInfo']['readCmd']==='GetChnTypeInfo');
assert(!str_contains($form, 'nicht gemeldet'));
$selectionBefore = $r->p['ApiSelection'];
foreach ([true,false] as $technical) {
    $r->RequestAction('ApiTechnical',$technical);
    $cols=json_decode($r->fields['ApiSelection']['columns'],true);
    assert(array_column(array_filter($cols,fn($col)=>$col['save']),'name')===['option','active']);
    assert(count(array_filter($cols,fn($col)=>$col['visible']??true))===($technical?8:4));
    assert(!isset($r->fields['ApiSelection']['values']) && $selectionBefore===$r->p['ApiSelection']);
    if (!$technical) assert($cols===$list['columns']);
}
foreach (['ExperimentalNvr','FindLan','FindDevices','DiscoveredDevice','ShowNvr','ONVIF'] as $removed) assert(!str_contains($form, $removed));
$r->p['ExperimentalNvr'] = false;
$adviceCamera = clone $r;
$adviceCamera->SetBuffer('PortCheck', json_encode(['host'=>'camera.local','ts'=>time(),'open'=>true]));
foreach (['webhook'=>true, 'poll'=>true, 'tcp'=>false, 'off'=>false] as $mode=>$expected) {
    $adviceCamera->RequestAction('PreviewEvents',$mode);
    assert($adviceCamera->fields['PushAdvice']['visible'] === $expected);
}
$adviceCamera->p['EventMode']='webhook';
$adviceFields = new ReflectionMethod($adviceCamera, 'eventFields');
assert(array_column($adviceFields->invoke($adviceCamera,'url'),null,'name')['PushAdvice']['visible']);
$adviceCamera->p['Password']='';
assert(!array_column($adviceFields->invoke($adviceCamera,'url'),null,'name')['PushAdvice']['visible']);
$directForm = $r->GetConfigurationForm();
assert(!str_contains($directForm, 'EnableNvrWrites'));
assert(!str_contains($directForm,'TCP 9000 offen') && !str_contains($directForm,'SocketHint') && str_contains($directForm,'EventMode') && !str_contains($directForm,'EnableTcpPush') && !str_contains($directForm,'UseHttps'));
$r->SetBuffer('PortCheck', json_encode(['host'=>'camera.local','ts'=>time(),'open'=>false]));
assert($call('portOpen') === false);
$items = array_column($call('eventDetails','tcp',false,'url'),null,'name');
assert($items['RetryPort']['visible'] && !$items['EventStatus']['visible']);
$items = array_column($call('eventDetails','webhook',false,'url'),null,'name');
assert(array_keys(array_filter($items, static fn($field)=>$field['visible'])) === ['WebhookFull','SendWebhook']);
assert($items['SendWebhook']['caption'] === 'Webhook an Kamera senden');
$r->RequestAction('AddCameraWebhook', 'different.local');
assert($r->fields['WebhookResult']['visible'] && str_contains($r->fields['WebhookResult']['caption'], 'übernehmen'));
$r->RequestAction('PreviewEvents','poll');
assert(!$r->fields['SendWebhook']['visible'] && !$r->fields['WebhookResult']['visible']);
assert(!$r->fields['PushAdvice']['visible']);
assert(str_contains(array_column($adviceFields->invoke($adviceCamera,'url'),null,'name')['PushAdvice']['caption'], 'Mit TCP-Push können mehrere Symcon-Instanzen Benachrichtigungen von derselben Kamera erhalten.'));
assert(str_contains($directForm, 'Kamera-IP') && !str_contains($directForm, 'ScanNvr') && !str_contains($directForm, 'ExperimentalNvr'));
$r->p['ExperimentalNvr'] = true;
$r->ResetApiCache();
$r->a['AbilityCache'] = json_encode(['ts'=>time(), 'ability'=>[]]);
$cleared = $call('selectionRows');
assert($cleared['EnableApiIR']['status'] === 'Noch nicht geprüft' && $cleared['EnableApiEmail']['version'] === 'Unbestimmt');
assert(isset(json_decode($form, true, 512, JSON_THROW_ON_ERROR)['elements']));
foreach (['ScanNvr','RLN8-410','ApiSelection','EventMode','VerifyTLS'] as $key) assert(str_contains($form, $key));
assert(!str_contains($form, $r->a['PtzKey']) && !str_contains(implode($r->debug), 'SECRET'));
// An upgrade has no previous snapshot and must not clean up existing objects.
$options = $call('managedOptions');
assert(!$call('disabledOptions', $options));
$options['ShowSnapshots'] = true;
$r->a['ManagedOptions'] = json_encode($options);
assert(!$call('disabledOptions', $options));
$options['ShowSnapshots'] = false;
assert($call('disabledOptions', $options) === ['ShowSnapshots'=>true]);
assert(!str_contains($form, 'SendWebhook') && !str_contains($form, 'AddCameraWebhook') && str_contains($directForm, 'AddCameraWebhook'));
$r->RequestAction('AddCameraWebhook',true);
assert(str_contains($r->fields['WebhookResult']['caption'], 'Direktkameras') && !$queue);
$mockOnline = [['channel'=>2,'online'=>1]];
// Isolate channel writes even when the NVR reports a different master state.
$success = ['code'=>0,'value'=>['rspCode'=>200]];
$call('registerRecorderSwitches');
assert($hidden['NvrPush'] && !$actions['NvrPush']);
$call('configureCameraAction','IRLights');
assert($actions['IRLights'] === $r->InstanceID);
foreach (['push'=>['Push','PushNotify','NvrPush'], 'record'=>['Rec','RecEnabled','NvrRecord'],
          'ftp'=>['Ftp','FTPEnabled','NvrFTP'], 'email'=>['Email','EmailNotify','NvrEmail']] as $domain=>[$key,$local,$global]) {
    $call('apiVersionSet', $domain, 'v20');
    $current = ['code'=>0, 'value'=>[$key=>['enable'=>1,'scheduleEnable'=>0,'schedule'=>['channel'=>2]]]];
    assert($call('nvrChannelValue', $domain, $current['value'][$key]) === false);
    $call('apiUpdateMappedFeature', $domain, 'test', $current['value'][$key]);
    assert(GetValue($global) && !GetValue($local) && !$hidden[$global]);
    assert(!$actions[$global] && $actions[$local] === $r->InstanceID);
    $changed = $current;
    $changed['value'][$key]['scheduleEnable'] = 1;
    $queue = [$current, $success, $changed];
    $r->RequestAction($local, true);
    assert(!$queue && $calls[count($calls)-2][0]['cmd'] === 'Set'.$key.'V20');
    assert($calls[count($calls)-2][0]['param'] === [$key=>($domain === 'record' ? ['scheduleEnable'=>1, 'schedule'=>['channel'=>2]] : ['schedule'=>['channel'=>2], 'scheduleEnable'=>1])]);
    $r->RequestAction($global, false); // opt-in off: no request
    $r->p['EnableNvrWrites'] = true;
    $call('apiUpdateMappedFeature', $domain, 'test', $current['value'][$key]);
    assert($actions[$global] === $r->InstanceID);
    $changed = $current;
    $changed['value'][$key]['enable'] = 0;
    $queue = [$current, $success, $changed];
    $r->RequestAction($global, false);
    assert(!$queue && $calls[count($calls)-2][0]['param'] === [$key=>['enable'=>0]]);
    $r->p['EnableNvrWrites'] = false;
    $call('apiUpdateMappedFeature', $domain, 'test', ['enable'=>1]);
    assert(!$actions[$global] && !$actions[$local]);
    foreach ([['enable'=>1], ['schedule'=>['channel'=>3], 'scheduleEnable'=>1]] as $invalid) {
        $queue = [['code'=>0, 'value'=>[$key=>$invalid]]];
        assert(!$call('writeNvrSchedule', $domain, $local, false) && !$queue);
    }
    $call('apiVersionSet', $domain, 'legacy');
    $queue = [['code'=>0,'value'=>[$key=>['schedule'=>['channel'=>2,'enable'=>0]]]], $success,
        ['code'=>0,'value'=>[$key=>['schedule'=>['channel'=>2,'enable'=>1]]]]];
    assert($call('writeNvrSchedule', $domain, $local, true));
    assert($calls[count($calls)-2][0]['param'] === [$key=>['schedule'=>['channel'=>2,'enable'=>1]]]);
}
$call('apiVersionSet','alarm','v20');
$queue = [['code'=>0,'value'=>['Audio'=>['enable'=>0,'schedule'=>['channel'=>2]]]],$success,
    ['code'=>0,'value'=>['Audio'=>['enable'=>1,'schedule'=>['channel'=>2]]]]];
assert($call('writeNvrSchedule','alarm','SirenEnabled',true));
assert($calls[count($calls)-2][0]['param'] === ['Audio'=>['schedule'=>['channel'=>2],'enable'=>1]]);
assert(!$call('writeNvrSchedule','email','EmailInterval',60));
$r->p['EnableNvrWrites'] = true;
$call('apiVersionSet','email','v20');
$queue = [['code'=>0,'value'=>['Email'=>['interval'=>'5 Minutes']]],$success,
    ['code'=>0,'value'=>['Email'=>['interval'=>'1 Minute']]]];
assert($call('writeNvrSchedule','email','EmailInterval',60));
assert($calls[count($calls)-2][0]['param'] === ['Email'=>['interval'=>'1 Minute']]);
$r->p['EnableNvrWrites'] = false;
foreach (['SetIrLights'=>'IrLights','SetWhiteLed'=>'WhiteLed','SetMdAlarm'=>'MdAlarm','SetAlarm'=>'Alarm',
          'SetAiAlarm'=>'AiAlarm','SetAiCfg'=>'','AudioAlarmPlay'=>'','PtzCtrl'=>'','SetPtzPreset'=>'PtzPreset','StartZoomFocus'=>'ZoomFocus'] as $cmd=>$wrapper) {
    $params = ['channel'=>0];
    $queue = [$success];
    assert($call('apiCall', [['cmd'=>$cmd,'param'=>$wrapper ? [$wrapper=>$params] : $params]]) !== null);
    $sent = end($calls)[0]['param'];
    assert(($wrapper ? $sent[$wrapper] : $sent)['channel'] === 2);
    assert($call('apiCall', [['cmd'=>$cmd,'param'=>['enable'=>1]]]) === null);
}
assert($call('apiCall', [['cmd'=>'SetPushV20','param'=>['Push'=>['enable'=>1]]]]) === null);
assert($call('apiCall', [['cmd'=>'SetOther','param'=>['channel'=>2]]]) === null);
$call('apiVersionSet','push','v20');
$unchanged = ['code'=>0,'value'=>['Push'=>['enable'=>1,'scheduleEnable'=>0,'schedule'=>['channel'=>2]]]];
$queue = [$unchanged, $success, $unchanged];
assert(!$call('writeNvrSchedule','push','PushNotify',true) && !$queue);
assert(!GetValue('PushNotify'));
assert(in_array('NVR | NVR-Kanal 03 – PushNotify – Änderung nicht bestätigt', $r->debug, true));
assert(in_array('NVR | NVR-Kanal 03 – PushNotify – Änderung durch Rücklesen bestätigt', $r->debug, true));
assert(!$call('nvrCommandAllowed', ['cmd'=>'SetPushV20','param'=>['Push'=>[
    'scheduleEnable'=>1,'schedule'=>['channel'=>2,'table'=>[]]]]], false));
$queue = [['code'=>0,'value'=>['AiAlarm'=>['channel'=>2,'ai_type'=>'people','sensitivity'=>35,'stay_time'=>9]]],$success];
$queue[] = ['code'=>0,'value'=>['AiAlarm'=>['channel'=>2,'ai_type'=>'people','sensitivity'=>47]]];
assert($r->SetAiSensitivity('AiSensitivityPerson', 47));
assert($calls[count($calls)-2][0]['param'] === ['AiAlarm'=>['channel'=>2,'ai_type'=>'people','sensitivity'=>47]]);
$queue = [['code'=>0,'value'=>['channel'=>2,'aiTrack'=>3,'bSmartTrack'=>0,'trackType'=>['people'=>1]]],$success];
assert($call('apiWriteMappedValue','aiCfg','AutoTracking',true));
assert(end($calls)[0]['param'] === ['channel'=>2,'bSmartTrack'=>1]);
$queue = [['code'=>0,'value'=>['channel'=>2,'trackType'=>['people'=>1,'vehicle'=>1]]],$success];
assert($call('apiWriteMappedValue','aiCfg','AutoTrackPerson',false));
assert(end($calls)[0]['param'] === ['channel'=>2,'trackType'=>['people'=>0,'vehicle'=>1]]);
$queue = [$success,$success,$success,$success];
assert($call('SirenPlayTimes',2) && end($calls)[0]['param'] === ['alarm_mode'=>'times','manual_switch'=>0,'times'=>2,'channel'=>2]);
assert($call('SirenManualSwitch',false) && end($calls)[0]['param'] === ['alarm_mode'=>'manul','manual_switch'=>0,'channel'=>2]);
assert($call('ptzSetPreset',4) && end($calls)[0]['param'] === ['PtzPreset'=>['channel'=>2,'id'=>4,'enable'=>1]]);
assert($call('ptzClearPreset',4) && end($calls)[0]['param']['PtzPreset']['enable'] === 0);
assert(!$queue);
$queue = [['code'=>0, 'value'=>['ZoomFocus'=>['channel'=>2,'zoom'=>['pos'=>3]]],
    'range'=>['ZoomFocus'=>['zoom'=>['pos'=>['min'=>0,'max'=>34]]]]], $success];
assert($call('setZoomPos', 24));
assert(end($calls)[0]['param'] === ['ZoomFocus'=>['channel'=>2,'op'=>'ZoomPos','pos'=>24]]);
$call('apiVersionSet','sensitivityMd','legacy');
$queue = [['code'=>0, 'value'=>['Alarm'=>['channel'=>2,'scope'=>['cols'=>2,'rows'=>1,'table'=>'10']]]],$success];
assert($call('SetMdDetectionAreaEnabled',false));
assert(end($calls)[0]['param']['Alarm'] === ['channel'=>2,'scope'=>['cols'=>2,'rows'=>1,'table'=>'00'],'type'=>'md']);
$call('apiVersionSet','sensitivityMd','v20');
$queue = [['code'=>0, 'value'=>['MdAlarm'=>['channel'=>2,'newSens'=>['sensDef'=>7]]]],$success];
$queue[] = ['code'=>0,'value'=>['MdAlarm'=>['channel'=>2,'newSens'=>['sensDef'=>26]]]];
assert($r->SetMdSensitivity(25));
assert($calls[count($calls)-2][0]['param'] === ['MdAlarm'=>['useNewSens'=>1,'newSens'=>['sensDef'=>26],'channel'=>2]]);
unset($mockOnline);
// Require a single online channel, even when a previous request found it online.
foreach ([[['channel'=>2,'online'=>0]], [['channel'=>2]], [['channel'=>1,'online'=>1]],
          [['channel'=>2,'online'=>1],['channel'=>2,'online'=>0]], []] as $statuses) {
    $queue = [['cmd'=>'GetChannelstatus','code'=>0,'value'=>['status'=>$statuses]]];
    assert($call('apiCall', [['cmd'=>'PtzCtrl','param'=>['channel'=>2,'op'=>'Left']]]) === null);
    assert(!$queue && end($calls)[0]['cmd'] === 'GetChannelstatus');
    assert($r->DiscoveryChannelOffline() === ($statuses === [['channel'=>2,'online'=>0]]));
    assert(str_contains($r->fields['NvrResult']['caption'],'gesperrt'));
}
$call('apiVersionSet','record','v20');
$rec = ['enable'=>0,'scheduleEnable'=>0,'schedule'=>['channel'=>2,'table'=>['MD'=>str_repeat('1',168)]],'preRecord'=>1];
$recAfter = array_replace($rec,['scheduleEnable'=>1]);
$queue = [['code'=>0,'value'=>['Rec'=>$rec]], ['cmd'=>'GetChannelstatus','code'=>0,'value'=>['status'=>[['channel'=>'2','online'=>'1']]]],
    $success,['code'=>0,'value'=>['Rec'=>$recAfter]]];
assert($call('writeNvrSchedule','record','RecEnabled',true) && !$queue);
$recRequest = $calls[count($calls)-2][0];
assert($recRequest['cmd']==='SetRecV20' && $recRequest['param']['Rec'] === array_diff_key($recAfter,['enable'=>0]));
$recRequest['param']['Rec']['preRecord']=0;
assert(!$call('nvrCommandAllowed',$recRequest,false,$rec));
// A mismatched camera must not update the selected channel.
$queue = [['code'=>0, 'value'=>['channel'=>1]]];
assert($call('apiCall', [['cmd'=>'GetAiState', 'param'=>['channel'=>0]]]) === null);
$queue = [['code'=>0, 'value'=>['status'=>[]]]];
$r->RequestAction('ScanNvr', true);
assert(str_contains($r->fields['NvrResult']['caption'], 'Keine Kanäle') && $r->p['Channel'] === 2);
$r->p['ExperimentalNvr'] = false;
$r->p['VerifyTLS'] = false;
$r->a['MdAlarmScopeBackup'] = 'preserved';
$call('configureRuntime');
assert($r->a['MdAlarmScopeBackup'] === 'preserved');
$ok = ['code'=>0, 'value'=>['rspCode'=>200]];
$queue = [$login, ['cmd'=>'GetDevInfo','code'=>0,'value'=>['DevInfo'=>['type'=>'NVR','model'=>'RLN8-410']]]];
$call('apiVersionSet', 'push', 'v20');
assert(!$call('apiWritePushPayloads', true) && !$queue && end($calls)[0]['cmd']==='GetDevInfo');
assert($r->fields['DirectWarning']['visible'] && !$r->p['ExperimentalNvr']);
foreach ([['type'=>'IPC','model'=>'NVS16'],['type'=>'IPC','model'=>'RP-PN8'],[]] as $unknown) {
    $queue = [['cmd'=>'GetDevInfo','code'=>0,'value'=>['DevInfo'=>$unknown]]];
    assert(!$call('apiWritePushPayloads', true) && !$queue);
}
$queue = [['cmd'=>'GetDevInfo','code'=>0,'value'=>['DevInfo'=>['type'=>'IPC']]], $ok, $ok];
$call('apiVersionSet', 'push', 'v20');
assert($call('apiWritePushPayloads', true));
assert(end($calls)[0]['param'] === ['Push'=>['enable'=>1]]);
$call('apiVersionSet', 'push', 'legacy');
assert($call('apiWritePushPayloads', false));
assert(end($calls)[0]['param'] === ['Push'=>['schedule'=>['channel'=>0, 'enable'=>0]]]);
assert(!$queue);
$queue = [['code'=>0,'value'=>['rspCode'=>500]]];
assert(!$call('apiWritePushPayloads', true));
// HTMLBox: the request key travels in the body, not a custom request header.
$r->registered['PTZ_HTML'] = ['PTZ_HTML'];
$r->a['PtzPresetsCache'] = '[{"id":1,"name":"Test"}]';
$zoomResult = ['code'=>0,'value'=>['ZoomFocus'=>['zoom'=>['pos'=>4]]]];
$queue = [$zoomResult];
$call('CreateOrUpdatePTZHtml');
$htmlPtz = GetValue('PTZ_HTML');
assert(str_contains($htmlPtz,'id="ptz-msg"') && str_contains($htmlPtz,'body: JSON.stringify(payload)'));
assert(str_contains($htmlPtz,'new URL(path, candidate)') && str_contains($htmlPtz,'mode: "cors"'));
assert(str_contains($htmlPtz,'!window.isSecureContext') && !str_contains($htmlPtz,'{$localHook}'));
assert(!str_contains($htmlPtz,'X-Reolink-PTZ') && !str_contains($htmlPtz,'Gesendet'));
assert(str_contains($htmlPtz, 'ptzKey: "' . $r->a['PtzKey'] . '"'));
$queue = [$success,$success];
assert($call('HandlePtzCommand','left') && !$queue);
assert($calls[count($calls)-2][0]['param'] === ['channel'=>0,'op'=>'Left','speed'=>5]);
assert(end($calls)[0]['param'] === ['channel'=>0,'op'=>'Stop']);
$_REQUEST['pos'] = 7;
$queue = [$zoomResult,$success];
assert($call('HandlePtzCommand','zoompos') && !$queue);
assert(end($calls)[0]['param']['ZoomFocus']['pos'] === 7);
unset($_REQUEST['pos']);
foreach (['email'=>['Email','EmailNotify'], 'ftp'=>['Ftp','FTPEnabled'],
          'record'=>['Rec','RecEnabled'], 'alarm'=>['Audio','SirenEnabled']] as $domain=>[$key,$ident]) {
    foreach (['v20','legacy'] as $variant) {
        $call('apiVersionSet', $domain, $variant);
        $queue = [$success];
        assert($call('apiWriteMappedValue', $domain, $ident, true) && !$queue);
        $data = $variant === 'legacy' ? ['schedule'=>['channel'=>0,'enable'=>1]] : ['enable'=>1];
        if ($domain === 'alarm' && $variant === 'v20') $data['schedule'] = ['channel'=>0];
        assert(end($calls)[0]['param'] === [$key=>$data] && end($calls)[0]['action'] === 0);
    }
}
$queue = [['code'=>0,'value'=>['Email'=>['attachment'=>'picture']]], $success];
assert($call('apiWriteMappedValue','email','EmailContent',0));
assert(end($calls)[0]['param'] === ['Email'=>['attachment'=>'no']]);
$queue = [['code'=>0,'value'=>['Email'=>['textType'=>1,'attachmentType'=>1]]], $success];
assert($call('apiWriteMappedValue','email','EmailContent',3));
assert(end($calls)[0]['param'] === ['Email'=>['textType'=>1,'attachmentType'=>2]]);
assert(!$call('apiWriteMappedValue','whiteLed','Bright',101));
$queue = [$success,$success];
assert($call('apiWriteMappedValue','ir','IRLights',2));
assert(end($calls)[0]['param'] === ['IrLights'=>['channel'=>0,'state'=>'Auto']]);
assert($call('apiWriteMappedValue','whiteLed','Bright',65));
assert(end($calls)[0]['param'] === ['WhiteLed'=>['channel'=>0,'bright'=>65]]);
// Existing, disabled and ambiguous webhooks must never be overwritten.
$target = 'http://192.0.2.1:3777/hook/reolink_12345?key=not-for-logs';
$slots = static fn($items) => ['code'=>0,'value'=>['WebHook'=>$items]];
$used = ['index'=>0,'indexEnable'=>1,'hookUrl'=>'http://other.example/callback'];
$free = ['index'=>1,'indexEnable'=>-1,'hookUrl'=>''];
$added = ['index'=>1,'indexEnable'=>1,'hookUrl'=>$target];
foreach ([[$used], [$free,$added], [$used,$added], [$free,['index'=>2,'indexEnable'=>0,'hookUrl'=>explode('?', $target)[0]]],
          [array_replace($free, ['hookUrl'=>'http://existing.example/'])], []] as $case) {
    $queue = [$slots($case)];
    $call('installMissingWebhook', $target);
    assert(!$queue && end($calls)[0]['cmd'] === 'GetWebHook');
}
$queue = [$slots([$used,$free]), $success, $slots([$used,$added])];
assert(str_contains($call('installMissingWebhook',$target), 'gespeichert'));
$write = $calls[count($calls)-2][0];
assert($write['cmd'] === 'SetWebHook' && $write['param']['WebHook']['index'] === 1);
assert($write['param']['WebHook']['hookUrl'] === $target && !str_contains(implode($r->debug),'not-for-logs'));
$queue = ['invalid JSON'];
$call('pollGroup', ['IR', 'WhiteLed']);
assert($r->a['BatchRetry'] > time() && !$queue);
// Check all missing features asynchronously, including disabled flags. No writes or motor commands.
$r->p['EnableApiPTZ'] = false;
$r->p['EnableApiFTP'] = false;
$r->RequestAction('ResetApiCache', true);
assert($r->t['FeatureCheck'] === 1000 && !$queue);
$call('apiVersionSet', 'email', 'v20');
$versions = json_decode($r->a['ApiVersionCache'], true);
$versions['record'] = ['ts'=>time(), 'ver'=>'legacy'];
$r->a['ApiVersionCache'] = json_encode($versions);
$start = count($calls);
$queue = [['cmd'=>'GetAbility','code'=>0,'value'=>['Ability'=>['scheduleVersion'=>['ver'=>0]]]],
    ['cmd'=>'GetFtpV20','code'=>1,'error'=>['rspCode'=>-3]]];
foreach (['GetFtp','GetRecV20','GetAudioAlarmV20','GetWhiteLed','GetIrLights','GetMdAlarm',
          'GetAiAlarm','GetPushV20','GetAiCfg','GetPtzPreset','GetZoomFocus'] as $command) {
    $node = ['GetFtp'=>'Ftp','GetRecV20'=>'Rec','GetAudioAlarmV20'=>'Audio',
        'GetMdAlarm'=>'MdAlarm','GetPushV20'=>'Push'][$command] ?? 'data';
    $queue[] = ['cmd'=>$command, 'code'=>0, 'value'=>[$node=>['channel'=>0]]];
}
$r->CheckNextFeature();
assert($r->a['FeatureCursor'] === 3 && $r->t['FeatureCheck'] === 1000);
$call('scheduleFeatureCheck');
assert($r->a['FeatureCursor'] === 3);
for ($i=0; $i<15 && $r->t['FeatureCheck']; ++$i) $r->CheckNextFeature();
assert(!$queue && $r->t['FeatureCheck'] === 0 && $r->a['LastFeatureCheck'] > 0);
$updated = $call('selectionRows');
assert(!isset($r->fields['ApiSelection']['values']));
foreach ($updated as $key=>$row) {
    if (str_starts_with($key,'EnableApi')) assert($row['status']==='Bestätigt', $key);
}
assert(end($calls)[0] === ['cmd'=>'GetZoomFocus','action'=>0,'param'=>['channel'=>0]]);
assert($updated['EnableApiFTP']['version'] === 'Legacy');
assert(str_contains(implode("\n",$r->debug), 'Legacy bestätigt (GetFtp)'));
assert(str_contains(implode("\n",$r->debug), 'rspCode=-3'));
assert(array_map(fn($batch) => $batch[0]['cmd'], array_slice($calls, $start, 4)) ===
    ['GetAbility', 'GetFtpV20', 'GetFtp', 'GetRecV20']);
assert($updated['EnableApiRecord']['version'] === 'V20' && $updated['EnableApiRecord']['readCmd'] === 'GetRecV20');
assert($updated['EnableApiSensitivity']['readCmd'] === 'GetMdAlarm / GetAiAlarm');
assert($updated['EnableApiSensitivity']['writeCmd'] === 'SetMdAlarm / SetAiAlarm');
assert(str_contains($updated['EnableApiPTZ']['writeCmd'],'PtzCtrl'));
$countBefore = count($calls);
assert($call('apiCmd', 'ftp', 'set') === 'SetFtp' && $call('apiCmd', 'record', 'set') === 'SetRecV20');
assert(count($calls) === $countBefore);
foreach (array_slice($calls, $start) as $requests) {
    foreach ($requests as $request) assert(str_starts_with($request['cmd'], 'Get') && $request['cmd'] !== 'GetEmailV20');
}
$call('scheduleFeatureCheck');
assert(!$r->t['FeatureCheck']);
// An inconclusive probe must not turn a device hint into a confirmed command.
$r->a['LastFeatureCheck'] = time() - 301;
$versions = json_decode($r->a['ApiVersionCache'], true);
unset($versions['ftp']);
$r->a['ApiVersionCache'] = json_encode($versions);
$r->a['AbilityCache'] = json_encode(['ts'=>time(), 'ability'=>['abilityChn'=>[['ftp'=>['ver'=>1]]]]]);
$queue = array_fill(0, 2, ['code'=>1, 'error'=>['rspCode'=>-3]]);
$call('scheduleFeatureCheck');
$r->CheckNextFeature();
$r->CheckNextFeature();
assert(!$queue && !$r->t['FeatureCheck']);
$inconclusive = $call('selectionRows')['EnableApiFTP'];
assert($inconclusive['version'] === 'Unbestimmt' && $inconclusive['status'] === 'Abfrage fehlgeschlagen');
// Device rejections must not be inferred from a numeric error alone.
foreach ([['not supported','Nicht unterstützt'],['login failed','Abfrage fehlgeschlagen'],['','Abfrage fehlgeschlagen']] as [$detail,$expected]) {
    $r->ResetApiCache(); // Simulate independent devices, not another request after a definitive rejection.
    $queue=[['cmd'=>'GetBatteryInfo','code'=>1,'error'=>['rspCode'=>-9,'detail'=>$detail]]];
    $call('pollGroup',['Battery']);
    assert($call('selectionRows')['Battery']['status']===$expected);
    $r->RequestAction('ApiHelp','Battery');
    assert(str_contains($r->fields['ApiDetails']['caption'],$expected));
    assert(!str_contains($r->ReadAttributeString('FeatureErrors'),'login failed'));
}
$r->WriteAttributeString('ExtraSeen',json_encode(['Battery'=>true]));
$call('rememberReadErrors',[['cmd'=>'GetBatteryInfo']],[['code'=>0,'value'=>['Battery'=>['batteryPercent'=>90]]]],false,true);
assert($call('selectionRows')['Battery']['status']==='Bestätigt');
$r->p['InstanceStatus'] = false;
$r->RequestAction('ResetApiCache', true);
assert($call('selectionRows')['Battery']['status']==='Noch nicht geprüft');
assert(!$r->t['FeatureCheck'] && !$queue);

require "$root/ReolinkDiscovery/module.php";
$manifest = json_decode(file_get_contents("$root/ReolinkDiscovery/module.json"), true, 512, JSON_THROW_ON_ERROR);
assert($manifest['type'] === 5 && $manifest['id'] !== $module['id']);
$search = new ReolinkDeviceSearch();
$search->Create();
$parse = static fn($data, $peer) => (new ReflectionMethod($search, 'parseLanReply'))->invoke($search, $data, $peer);
$rowsFor = static fn($devices, $known) => (new ReflectionMethod($search, 'deviceRows'))->invoke($search, $devices, $known);
$ip = '192.0.2.7';
$packet = str_repeat("\0", 388);
foreach ([104=>"\xaa\xaa\0\0",108=>$ip,132=>'Entrance',164=>'02:00:00:00:00:01',228=>'ABCDEF1234567890'] as $offset=>$v) {
    $packet = substr_replace($packet, $v, $offset, strlen($v));
}
$cam = $parse($packet, $ip);
assert($cam['name'] === 'Entrance' && !$cam['nvr'] && strlen($cam['key']) === 64);
assert($parse($packet, '192.0.2.8') === null && $parse(substr($packet, 0, 200), $ip) === null);
$macCam = $parse(substr_replace($packet, str_repeat("\0", 32), 228, 32), $ip);
assert($macCam && $macCam['key'] !== $cam['key']);
$rows = $rowsFor([$ip=>$cam], []);
assert($rows[0]['connection'] === 'Direkt');
$direct = $rows[0]['create']['configuration'];
assert($direct['CameraIP'] === $ip && !$direct['ExperimentalNvr'] && !$direct['EnablePolling']);
// Batch creation must never offer a second configuration, even for ambiguous names.
$ip2 = '192.0.2.8';
$packet2 = substr_replace($packet, $ip2, 108, strlen($ip2));
$packet2 = substr_replace($packet2, 'NVR RLN8-410', 132, 12);
$packet2 = substr_replace($packet2, 'ZZZZZZ1234567890', 228, 16);
foreach (['', 'IPC', 'RLN8-410X', 'NVR Eingang', 'RLC-810A'] as $reported) {
    $second = $parse(substr_replace($packet2, $reported, 58, strlen($reported)), $ip2);
    $batch = $rowsFor([$ip=>$cam, $ip2=>$second], []);
    assert(count($batch) === 2);
    assert($batch[1]['model'] === (in_array($reported, ['', 'IPC'], true) ? 'Nach Anmeldung' : $reported));
    assert($batch[0]['communication'] === 'Unbestätigt' && !$batch[0]['create']['configuration']['UseHttps']);
    foreach ($batch as $row) {
        assert($row['kind'] === 'Kamera' && $row['connection'] === 'Direkt');
        assert($row['create']['moduleID'] === $module['id']);
        assert($row['create']['configuration']['ExperimentalNvr'] === false);
    }
}
assert(!str_contains(json_encode($rows), 'ABCDEF1234567890') && !str_contains(json_encode($rows), 'Password'));
$saved = $cam + ['channel'=>0,'channels'=>[]];
$saved['ip'] = '192.0.2.9';
$rows = $rowsFor([$ip=>$cam], [42=>$saved]);
assert($rows[0]['connection'] === 'Direkt');
assert(count($rows) === 1 && $rows[0]['instanceID'] === 42 && str_contains($rows[0]['state'], 'IP geändert'));
assert($rows[0]['create']['configuration']['CameraIP'] === '192.0.2.9');
$manual = array_replace($saved, ['ip'=>$ip, 'key'=>'', 'name'=>'Bestehender Eingang']);
foreach ([[$ip=>$cam], []] as $devices) {
    $existing = $rowsFor($devices, [12345=>$manual]);
    assert(count($existing) === 1 && $existing[0]['instanceID'] === 12345);
    assert($existing[0]['name'] === 'Bestehender Eingang' && str_starts_with($existing[0]['state'], 'Eingerichtet'));
    assert($existing[0]['create']['configuration']['DiscoveryKey'] === '');
}
$dup = $rowsFor([$ip=>$cam, '192.0.2.8'=>$cam], []);
assert(!isset($dup[0]['create']) && !isset($dup[1]['create']));
$nvr = $parse(substr_replace($packet, 'RLN8-410', 58, 8), $ip);
assert($nvr['nvr'] && $rowsFor([$ip=>$nvr], [])[0]['create']['configuration']['ExperimentalNvr']);
assert($rowsFor([$ip=>$nvr], [])[0]['connection'] === 'NVR einrichten');
assert($rowsFor([$ip=>$nvr], [])[0]['create']['configuration']['EnablePolling']);
assert($rowsFor([$ip=>$nvr], [])[0]['model'] === 'RLN8-410');
$known = [77=> $nvr + ['models'=>[1=>'Duo 2 WiFi',2=>'RLC-810A'], 'channel'=>0, 'channels'=>[0=>'A', 1=>'B', 2=>'C']],
          78=> $nvr + ['channel'=>2, 'channels'=>[], 'offline'=>true]];
foreach ([[$ip=>$nvr], []] as $devices) {
    $rows = $rowsFor($devices, $known);
    assert(array_column($rows, 'model') === ['–','RLC-810A','Duo 2 WiFi']);
    assert($rows[0]['connection'] === 'Über NVR · Kanal 01');
    assert(str_contains($rows[1]['state'],'Kanal offline'));
    assert($rows[1]['create']['configuration']['Channel'] === 2);
    assert($rows[2]['connection'] === 'Über NVR · Kanal 02');
    foreach ($rows as $row) assert(!isset($row['parent']) && !isset($row['expanded']));
    assert(count($rows) === 3 && array_column($rows, 'instanceID') === [77,78,0]);
    assert($rows[2]['create']['configuration']['ExperimentalNvr'] === true);
    assert($rows[2]['create']['configuration']['EnablePolling'] === true);
    assert($rows[2]['create']['configuration']['EnableTcpPush'] === true);
    assert(!isset($rows[0]['create']['configuration']['EnablePolling']));
    assert($rows[2]['create']['configuration']['Channel'] === 1 && $rows[2]['name'] === 'B');
}
$rec2 = array_replace($known[77],['ip'=>$ip2,'key'=>'recorder2','channels'=>[0=>'B',1=>'C']]);
$multi = $rowsFor([$ip=>$nvr,$ip2=>$rec2], $known + [79=>$rec2]);
assert(array_column($multi,'instanceID') === [77,78,0,79,0]);
assert($multi[2]['address'] !== $multi[4]['address'] && $multi[2]['connection'] === $multi[4]['connection']);
$discoverySource = null;
function REOCAM_DiscoveryModels($id) { global $discoverySource; return $discoverySource?->DiscoveryModels() ?? []; }
// Existing direct cameras remain linked by ID, including HTTPS-only and offline instances.
$installed = ['CameraIP'=>$ip,'UseHttps'=>true,'VerifyTLS'=>true,'ExperimentalNvr'=>false,'DiscoveryKey'=>''];
$search->a['LastResults'] = json_encode(['time'=>time(),'devices'=>[$ip=>$cam]]);
$discoveryForm = json_decode($search->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR);
$linked = array_column($discoveryForm['actions'], null, 'name')['ReolinkDevices']['values'];
assert(str_starts_with(end($search->debug),'DISCOVERY | 1 Netzwerkantworten, 1 eingerichtet'));
assert(count($linked) === 1 && $linked[0]['instanceID'] === 12345);
assert($linked[0]['communication'] === 'HTTPS' && $linked[0]['model'] === '–');
assert(!isset($linked[0]['create']['configuration']['UseHttps']));
assert($installed['UseHttps'] && $installed['VerifyTLS']);
// Optional credentials apply to the shown new endpoints only, never to saved instances.
$loginSearch = clone $search;
$third = array_replace($second,['ip'=>'192.0.2.10','key'=>'third-device']);
$loginSearch->a['LastResults']=json_encode(['time'=>time(),'devices'=>[$ip=>$cam,$ip2=>$second,$third['ip']=>$third]]);
$loginForm=json_decode($loginSearch->GetConfigurationForm(),true);
$panel=array_column($loginForm['actions'],null,'caption')['Zugangsdaten (optional)'];
$inputs=array_column($panel['items'],null,'name');
assert($inputs['LoginPassword']['type']==='PasswordTextBox');
$targets=[];
foreach ($inputs['LoginTarget']['options'] as $option) $targets[explode(' · ',$option['caption'])[0]]=$option['value'];
$nvrFields=(new ReflectionMethod($loginSearch,'credentialFields'))->invoke($loginSearch,$multi);
assert(str_contains(json_encode($nvrFields),'NVR (neue Kan'));
assert(count($nvrFields[0]['items'][0]['options'])===4);
assert(!isset($targets[$ip]) && isset($targets[$ip2],$targets['Alle aufgeführten Adressen']));
$loginRows=static fn()=>json_decode($loginSearch->fields['ReolinkDevices']['values'],true);
$pass='  beispiel-"&$ä  ';
$authenticatedCamera=['cmd'=>'GetDevInfo','code'=>0,'value'=>['DevInfo'=>['type'=>'IPC','model'=>'E Series E540']]];
$logout=['cmd'=>'Logout','code'=>0,'value'=>['rspCode'=>200]];
$priorCalls=count($calls);
$queue=[$login,$authenticatedCamera,$logout];
$loginSearch->RequestAction('PrepareLogin',json_encode([$targets[$ip2],'user',$pass]));
$prepared=$loginRows();
assert(!$queue && count($calls)===$priorCalls+3);
assert($prepared[2]['create']['configuration']['Password']===$pass && $prepared[2]['model']==='E Series E540');
assert(!isset($prepared[0]['create']['configuration']['Username']) && !isset($prepared[1]['create']['configuration']['Username']));
assert(!str_contains(json_encode([$loginSearch->a,$loginSearch->debug,$loginSearch->GetConfigurationForm()]),'beispiel-'));
assert($loginSearch->fields['LoginPassword']['value']==='');
$queue=[$login,$authenticatedCamera,$logout,$login,$authenticatedCamera,$logout];
$loginSearch->RequestAction('PrepareLogin',json_encode([$targets['Alle aufgeführten Adressen'],'shared',$pass]));
$prepared=$loginRows();
assert(!isset($prepared[0]['create']['configuration']['Password']));
assert($prepared[1]['create']['configuration']['Username']==='shared' && $prepared[2]['create']['configuration']['Password']===$pass);
// An authenticated recorder replaces the provisional host row with occupied channels only.
$nvrInfo=['cmd'=>'GetDevInfo','code'=>0,'value'=>['DevInfo'=>['type'=>'NVR','model'=>'RLN8-410']]];
$channelStatus=['cmd'=>'GetChannelstatus','code'=>0,'value'=>['status'=>[
    ['channel'=>2,'name'=>'Garten','online'=>1,'typeInfo'=>'RLC-810A'],
    ['channel'=>0,'name'=>'Eingang','online'=>1],
    ['channel'=>1,'name'=>'Camera 2','online'=>0],
    ['channel'=>3,'online'=>0,'uid'=>'private-camera-uid','model'=>'Duo WiFi'],
    ['channel'=>2,'online'=>0,'typeInfo'=>'stale'],
    ['channel'=>64,'online'=>1],['channel'=>true,'online'=>1]
]]];
$detail=['cmd'=>'GetChnTypeInfo','code'=>0,'value'=>['channel'=>0,'typeInfo'=>'Video Doorbell WiFi']];
$queue=[$login,$nvrInfo,$channelStatus,$detail,$logout,$login,$nvrInfo,$channelStatus,$detail,$logout];
$loginSearch->RequestAction('PrepareLogin',json_encode([$targets['Alle aufgeführten Adressen'],'shared',$pass]));
$probed=$loginRows();
assert(!$queue && count($probed)===7 && $probed[0]===$linked[0]);
assert(array_column(array_slice($probed,1,3),'model')===['Video Doorbell WiFi','RLC-810A','Duo WiFi']);
assert(str_contains($probed[3]['state'],'Offline') && str_contains($probed[2]['connection'],'03'));
foreach (array_slice($probed,1) as $i=>$entry) {
    $cfg=$entry['create']['configuration'];
    assert($cfg['CameraIP']===($i<3?$ip2:$third['ip']) && $cfg['Channel']===[0,2,3][$i%3]);
    assert($cfg['ExperimentalNvr'] && $cfg['EnableTcpPush'] && $cfg['Password']===$pass);
    assert(json_decode($cfg['DiscoveryInfo'],true)['model']===$entry['model']);
}
assert(!str_contains(json_encode($probed),'private-camera-uid'));
assert(!str_contains(json_encode($probed),'SECRET') && !str_contains(implode($loginSearch->debug),'beispiel-'));
$authenticatedRows=new ReflectionMethod($loginSearch,'authenticatedRows');
$queue=[$login,$nvrInfo,$channelStatus,$logout];
[$partial]=$authenticatedRows->invoke($loginSearch,$rowsFor([$ip=>$nvr],$known),$known,$ip,'shared',$pass);
assert(!$queue && array_column($partial,'instanceID')===[77,78,0]);
assert($partial[2]['create']['configuration']['Channel']===3);
assert(!isset($partial[0]['create']['configuration']['Password']) && !isset($partial[1]['create']['configuration']['Password']));
$queue=[['cmd'=>'Login','code'=>1],$login,$nvrInfo,['code'=>1],$logout];
$loginSearch->RequestAction('PrepareLogin',json_encode([$targets['Alle aufgeführten Adressen'],'shared',$pass]));
$failed=$loginRows();
assert(!$queue && end($calls)[0]['cmd']==='Logout');
assert(!isset($failed[1]['create']) && !isset($failed[2]['create']) && !str_contains(json_encode($failed),'beispiel-'));
// Never retry a failed HTTPS login via HTTP. Do not turn vacant NVR ports into instances.
$dual=array_replace($second,['https'=>true,'http'=>true]);
$queue=[$login,$authenticatedCamera,$logout];
[$loggedIn]=$authenticatedRows->invoke($loginSearch,$rowsFor([$ip2=>$dual],[]),[],'*','user',$pass);
assert(!$queue && $loggedIn[0]['communication']==='HTTPS' && $loggedIn[0]['create']['configuration']['UseHttps']);
assert($loggedIn[0]['state']==='Neu · Anmeldung erfolgreich');
$queue=[['code'=>1]];
[$denied]=$authenticatedRows->invoke($loginSearch,$rowsFor([$ip2=>$dual],[]),[],'*','user',$pass);
assert(!$queue && end($urls)==="https://$ip2/api.cgi?cmd=Login" && !isset($denied[0]['create']));
$queue=[$login,$nvrInfo,['code'=>0,'value'=>['status'=>[['channel'=>0,'online'=>0,'name'=>'Camera 1']]]],$logout];
[$vacant]=$authenticatedRows->invoke($loginSearch,$rowsFor([$ip2=>$dual],[]),[],'*','user',$pass);
assert(!$queue && !isset($vacant[0]['create']) && end($calls)[0]['cmd']==='Logout');
$loginSearch->RequestAction('ClearLogin',true);
assert(!str_contains(json_encode($loginRows()),'Password'));
assert(!$queue);
$priorCalls=count($calls);
$loginSearch->a['LastResults']=json_encode(['time'=>time(),'devices'=>[$ip2=>array_replace($second,['key'=>'changed'])]]);
$loginSearch->RequestAction('PrepareLogin',json_encode([$targets[$ip2],'user',$pass]));
assert(!str_contains(json_encode($loginRows()),'Password') && count($calls)===$priorCalls);
$httpsStatus = ['https://192.0.2.7/api.cgi'=>405, 'https://192.0.2.8/api.cgi'=>0];
$probe = new ReflectionMethod($search, 'preferHttps');
$targets = [$ip=>$cam, $ip2=>$second];
$count = count($urls);
$probe->invokeArgs($search, [&$targets, [12345=>$manual]]);
assert(count($urls) === $count + 3 && !isset($targets[$ip]['https']) && !isset($targets[$ip2]['https']));
$probe->invokeArgs($search, [&$targets, []]);
assert($targets[$ip]['https'] && !isset($targets[$ip2]['https']));
$secure = $rowsFor($targets, []);
assert(array_column($secure, 'communication') === ['HTTPS','HTTP']);
assert($secure[0]['create']['configuration']['UseHttps']);
assert(!$secure[1]['create']['configuration']['UseHttps']);
// The first discovery run must retry only the slow camera before building rows.
$httpsStatus = ['https://192.0.2.7/api.cgi'=>[0,401], 'http://192.0.2.7/api.cgi'=>0, 'https://192.0.2.8/api.cgi'=>[200]];
$targets = [$ip=>$cam, $ip2=>$second];
$offset = count($urls);
$serviceChecks=[];
$probe->invokeArgs($search, [&$targets, []]);
assert(array_slice($urls, $offset) === ['https://192.0.2.7/api.cgi','https://192.0.2.8/api.cgi','http://192.0.2.7/api.cgi','http://192.0.2.8/api.cgi','https://192.0.2.7/api.cgi']);
assert(array_column($rowsFor($targets, []), 'communication') === ['HTTPS','HTTPS']);
foreach ($rowsFor($targets, []) as $row) {
    assert($row['state'] === 'Neu' && $row['create']['configuration']['UseHttps'] === true);
}
assert(str_contains(end($search->debug), 'HTTPS-Prüfung 2 – 2 von 2 bestätigt'));
assert(array_column($serviceChecks,2) === [2000,2000,2000,2000,3000]);
assert(end($serviceChecks) === ['https://192.0.2.7/api.cgi',false,3000]);
// A refresh within the 15-second cache window retries only unresolved new devices.
$cachedSearch = clone $search;
$stamp=time()-2;
$cachedSearch->a['LastResults']=json_encode(['time'=>$stamp,'devices'=>[$ip=>$cam,$ip2=>$second,$third['ip']=>$third+['https'=>true]]]);
$serviceChecks=[];
$httpsStatus=['https://192.0.2.8/api.cgi'=>401,'http://192.0.2.8/api.cgi'=>0];
$cachedSearch->GetConfigurationForm();
$rechecked=json_decode($cachedSearch->a['LastResults'],true);
assert($rechecked['time']===$stamp && $rechecked['devices'][$ip2]['https'] && $rechecked['devices'][$third['ip']]['https']);
assert(array_column($serviceChecks,0)===['https://192.0.2.8/api.cgi','http://192.0.2.8/api.cgi']);
$cachedSearch->GetConfigurationForm();
assert(count($serviceChecks)===2);
$known[77]['https'] = $known[77]['verifyTLS'] = true;
$inherited = $rowsFor([$ip=>$nvr], $known)[2]['create']['configuration'];
assert($inherited['UseHttps'] && $inherited['VerifyTLS'] && $inherited['Channel'] === 1);

// Simulate a library upgrade and a second reload. No deletion, profile update,
// stream replacement, property write or camera SET is permitted by these mocks.
$upgrade = new Reolink();
$upgrade->Create();
$upgrade->p['ApiDiagnostics'] = json_decode($upgrade->Migrate('{"configuration":{},"attributes":{}}'),true)['configuration']['ApiDiagnostics'];
assert($upgrade->p['ApiDiagnostics']);
assert(!$upgrade->p['EnableTcpPush'] && !$upgrade->p['EnablePolling'] && $upgrade->p['PollingInterval'] === 2);
foreach ($upgrade->p as $key=>$default) {
    if (str_starts_with($key, 'Enable') || str_starts_with($key, 'Show')) $upgrade->p[$key] = false;
}
$upgrade->p = array_replace($upgrade->p, ['CameraIP'=>'camera.local','Username'=>'user','Password'=>'private',
    'UseHttps'=>true,'EnableApiPush'=>true]);
$upgrade->a['ApiVersionCache'] = json_encode(['push'=>['ts'=>time(), 'ver'=>'legacy']]);
$config = $upgrade->p;
$start = count($calls);
$dev = ['cmd'=>'GetDevInfo','code'=>0,'value'=>['DevInfo'=>['model'=>'RLC']]];
$read = ['cmd'=>'GetPushV20','code'=>0,'value'=>['Push'=>['enable'=>1]]];
// Each apply needs one read. The first successful V20 probe supplies the value.
$queue = [$login, $dev, $read, $read];
$upgrade->ApplyChanges();
$upgrade->ApplyChanges();
assert(!$queue && $config === $upgrade->p && $upgrade->GetIDForIdent('StreamURL') === 45678);
assert(json_decode($upgrade->a['ApiVersionCache'], true)['push']['ver'] === 'v20');
foreach (array_slice($calls, $start) as $batch) {
    foreach ($batch as $req) assert(in_array($req['cmd'], ['Login','GetDevInfo','GetPushV20'], true));
}
$discoverySource = $upgrade;
$installed['CameraIP'] = 'camera.local';
$beforeConfig = $installed;
$search->a['LastResults'] = json_encode(['time'=>time(),'devices'=>[]]);
$refreshed = json_decode($search->GetConfigurationForm(), true, 512, JSON_THROW_ON_ERROR);
$offline = array_column($refreshed['actions'], null, 'name')['ReolinkDevices']['values'];
assert($offline[0]['model'] === 'RLC' && $offline[0]['communication'] === 'HTTPS');
$upgrade->p['CameraIP'] = 'changed.local';
assert($upgrade->DiscoveryModels() === []);
$upgrade->p['CameraIP'] = $config['CameraIP'];
assert($installed === $beforeConfig && $config === $upgrade->p);
// Discovery hints are displayed only for the matching device. No unauthenticated firmware guesses.
$new = new Reolink();
$new->Create();
$new->p = array_replace($new->p, $direct, ['Username'=>'user','Password'=>'private']);
$invoke = static fn($fn,...$args) => (new ReflectionMethod($new,$fn))->invoke($new,...$args);
assert(str_contains(implode(' ', $invoke('deviceLines', [])), 'Entrance'));
$new->p['CameraIP'] = 'changed.local';
assert(!str_contains(implode(' ', $invoke('deviceLines', [])), 'Entrance'));
$new->p['CameraIP'] = $ip;
$httpsStatus = [];
$probeErrors = ["https://$ip/api.cgi"=>60];
$invoke('checkTransport');
assert($new->UsesHttps() && end($urls) === "https://$ip/api.cgi");
$probeErrors = ["https://$ip/api.cgi"=>7];
$invoke('checkTransport');
assert(!$new->UsesHttps() && str_contains($invoke('transportLabel'), 'unverschlüsselt'));
// Existing HTTP installation: offering HTTPS must not change the transport or event mode.
$httpCam = clone $new;
$httpCam->p['EventMode'] = 'webhook';
$httpCam->p['InstanceStatus'] = true;
$httpCam->a['ApiToken'] = 'old';
$properties = $httpCam->p;
$transportFields = static fn() => array_column((new ReflectionMethod($httpCam, 'eventFields'))->invoke($httpCam, ''), null, 'name');
assert(!$transportFields()['SwitchHttps']['visible']);
$probeErrors = [];
assert($transportFields()['SwitchHttps']['visible'] && !$httpCam->UsesHttps());
assert(str_contains($transportFields()['PushAdvice']['caption'], 'Empfohlen ist ein Wechsel'));
$countUrls = count($urls);
$httpCam->RequestAction('SwitchHttps', 'other.local');
assert(count($urls) === $countUrls);
$queue = [['code'=>1], $login];
$httpCam->RequestAction('SwitchHttps', $ip);
assert(!$httpCam->UsesHttps() && $httpCam->a['ApiToken'] === 'old');
$httpCam->RequestAction('SwitchHttps', $ip);
assert($httpCam->UsesHttps() && $httpCam->a['ApiToken'] === 'SECRET');
assert(array_slice($urls, $countUrls) === array_fill(0, 2, "https://$ip/api.cgi?cmd=Login"));
assert(!$transportFields()['SwitchHttps']['visible'] && $httpCam->p === $properties);
$new->p['VerifyTLS'] = true;
assert($new->UsesHttps());
$new->p['VerifyTLS'] = false;
$probeErrors = [];
$invoke('checkTransport');
assert($new->UsesHttps());
$probeErrors = ["https://$ip/api.cgi"=>28];
$invoke('checkTransport');
assert($new->UsesHttps());
$new->SetBuffer('PortCheck',json_encode(['host'=>$ip,'ts'=>time(),'open'=>true]));
$invoke('configureEvents');
assert($new->UsesTcpPush() && $new->t['PollingTimer'] === 1000);
$new->SetBuffer('PortCheck',json_encode(['host'=>$ip,'ts'=>time(),'open'=>false]));
$invoke('configureEvents');
assert($invoke('eventMode') === 'webhook' && !$new->t['PollingTimer']);
$new->RequestAction('PreviewEvents','poll');
assert($new->fields['PollingInterval']['visible'] && !$new->fields['WebhookFull']['visible']);
assert(array_column($invoke('eventOptions'), 'caption') === ['TCP-Push','Webhook','Polling']);
$new->p['ExperimentalNvr'] = true;
$invoke('configureEvents');
assert(array_column($invoke('eventOptions'), 'caption') === ['TCP-Push','Polling']);
assert($invoke('eventMode') === 'tcp' && $new->t['PollingTimer'] === 1000);
$new->p['EventMode'] = 'poll';
$new->SetBuffer('PortCheck',json_encode(['host'=>$ip,'ts'=>time(),'open'=>true]));
$invoke('configureEvents');
assert(!$new->UsesTcpPush());
$new->p['EventMode'] = 'webhook';
$new->p['ExperimentalNvr'] = false;
$invoke('configureEvents');
assert(!$new->UsesTcpPush() && !$new->t['PollingTimer']);
$invoke('updateDeviceHeader', ['model'=>'Duo 2 WiFi','hardVer'=>'HW1','buildDay'=>'build 123','serial'=>'example']);
assert($new->fields['DevLine1']['caption'] === 'Gerät: Duo 2 WiFi');
assert($new->fields['DevLine3']['caption'] === 'Build: 123');
assert($new->fields['DevLine4']['caption'] === 'Seriennr.: example');
$new->RequestAction('CheckConnection','other.local');
assert(str_contains($new->fields['ConnectionResult']['caption'],'übernehmen'));
// Diagnostics remain independent of the historical counter and reject no existing configuration.
$savedValues = $values;
$diag = clone $r;
$diag->p['ExperimentalNvr'] = false;
$diag->p['InstanceStatus'] = true;
$diag->a['ApiToken'] = 'SECRET';
$diag->a['ApiTokenExpiresAt'] = time()+600;
$diag->a['ApiConnectionFailures'] = 0;
$diag->a['ApiMinuteCounts'] = '{}';
$inspect = static fn($fn,...$args) => (new ReflectionMethod($diag,$fn))->invoke($diag,...$args);
// Invalid UTF-8 in an FTP text field must not discard a combined Push/FTP status response.
$utf = clone $diag;
$utf->debug = [];
$utf->a['BatchRetry'] = 0;
$probeUtf = static fn($fn,...$args) => (new ReflectionMethod($utf,$fn))->invoke($utf,...$args);
$probeUtf('apiVersionSet','push','v20');
$probeUtf('apiVersionSet','ftp','v20');
$values['FTPEnabled'] = $values['PushNotify'] = false;
$beforeUtf = GetValue('ApiErrors');
$beforeCalls = count($calls);
$ftpJson = '{"cmd":"GetFtpV20","code":0,"value":{"Ftp":{"enable":1,"server":"valid-�","password":"private-'
    . "\xff" . '","userName":"private-user","private-key":"private-data' . "\xc3" . '"}}}';
$queue = ['[' . $ftpJson . ',{"cmd":"GetPushV20","code":0,"value":{"Push":{"enable":1}}}]'];
$probeUtf('pollGroup',['Push','FTP']);
assert(!$queue && count($calls) === $beforeCalls + 1 && $utf->a['BatchRetry'] === 0);
assert(GetValue('PushNotify') && GetValue('FTPEnabled') && GetValue('ApiErrors') === $beforeUtf);
$messages = implode("\n",$utf->debug);
assert(str_contains($messages,'GetFtpV20.value.Ftp.password') && str_contains($messages,'GetFtpV20.value.Ftp.Feld #5'));
assert(!str_contains($messages,'private') && !str_contains($messages,'SECRET') && !str_contains($messages,'Ftp.server'));
$queue = ['['.str_replace('GetFtpV20','GetFtp',$ftpJson).']'];
$corrected = $probeUtf('apiCall',[['cmd'=>'GetFtp']]);
assert($corrected[0]['value']['Ftp']['password'] === "private-\u{FFFD}");
assert($corrected[0]['value']['Ftp']['server'] === "valid-\u{FFFD}");
foreach (['{"invalid":"bad'."\xff".'"}', '['.$ftpJson, str_replace('"enable":1','"enable":"1'."\xff".'"','['.$ftpJson.']'),
    str_replace('"password"', '"pass'."\xff".'word"', '['.$ftpJson.']')] as $invalid) {
    assert($probeUtf('recoverStatusUtf8',$invalid,[['cmd'=>'GetFtpV20']]) === null);
}
assert($probeUtf('recoverStatusUtf8','['.$ftpJson.']',[['cmd'=>'SetFtpV20']]) === null);
// Opening Debug between two identical requests must still show the next outcome.
$utf->debug = [];
$reply = ['cmd'=>'GetFtpV20','code'=>0,'value'=>['Ftp'=>['enable'=>1]]];
$queue = [$reply,$reply,'bad json','bad json'];
for ($i=0; $i<4; $i++) $probeUtf('apiCall',[['cmd'=>'GetFtpV20']]);
assert(count(array_keys($utf->debug,'API | GetFtpV20 – erfolgreich',true)) === 2);
assert(substr_count(implode("\n",$utf->debug),'GetFtpV20 – Ungültige JSON-Antwort') === 2);
$values = $savedValues;
$historical = GetValue('ApiErrors');
$inspect('recordApi',microtime(true),true,true);
$queue = ['{invalid SECRET', ['cmd'=>'GetZoomFocus','code'=>1,'error'=>['rspCode'=>-17]]];
$inspect('apiCall', [['cmd'=>'GetFtpV20']]);
assert(GetValue('ApiOnline') && GetValue('ApiRejected60m') === 0);
assert(str_contains(GetValue('ApiLastError'), 'GetFtpV20') && !str_contains(GetValue('ApiLastError'), 'SECRET'));
$inspect('apiCall', [['cmd'=>'GetZoomFocus']]);
assert(GetValue('ApiOnline') && GetValue('ApiRejected60m') === 1);
assert(str_contains(GetValue('ApiLastError'), 'GetZoomFocus') && str_contains(GetValue('ApiLastError'), '-17'));
assert(GetValue('ApiSuccess60m') === 1 && GetValue('ApiErrors60m') === 2 && GetValue('ApiRate60m') === 33.33);
assert(GetValue('ApiErrors') === $historical + 2);
$failConnection = static fn() => $inspect('recordApi',microtime(true),false,false,'GetDevInfo – Timeout');
$failConnection();
$failConnection();
assert(GetValue('ApiOnline'));
$inspect('recordApi',microtime(true),false,true,'GetZoomFocus – abgelehnt',true);
$failConnection();
$failConnection();
assert(GetValue('ApiOnline'));
$failConnection();
assert(!GetValue('ApiOnline'));
$queue = [['cmd'=>'GetAlarm','code'=>0,'value'=>['Alarm'=>['channel'=>0]]]];
$inspect('apiCall', [['cmd'=>'GetAlarm','action'=>1]]);
assert(end($calls)[0]['param'] === ['Alarm'=>['channel'=>0,'type'=>'md']]);
assert(GetValue('ApiOnline') && str_contains(GetValue('ApiLastError'), 'Timeout'));
$minute = intdiv(time(),60);
$diag->a['ApiMinuteCounts'] = json_encode([$minute-60=>[12,9,5],$minute-58=>[3,1,1]]);
$inspect('updateApiDiagnostics');
assert(GetValue('ApiRate60m') === 75.0 && GetValue('ApiErrors60m') === 1 && GetValue('ApiSuccess60m') === 3);
$diag->a['ApiMinuteCounts'] = json_encode([$minute-61=>[1,0,0]]);
$inspect('updateApiDiagnostics');
assert(GetValue('ApiSuccess60m') === 0 && GetValue('ApiRate60m') === 0.0);
$diag->a['AbilityCache'] = json_encode(['ts'=>time(),'ability'=>['abilityChn'=>[['ptzCtrl'=>['ver'=>0]]]]]);
$diag->a['FeatureCursor'] = 12;
$diag->a['ApiCache'] = '{}';
$beforeProbe = count($calls);
$diag->CheckNextFeature();
assert(count($calls) === $beforeProbe && !$diag->a['FeatureCursor']);
// Unsupported reads are neutral for diagnostics; other errors in the same packet still count.
$diag->ResetApiCache();
$diag->p['ApiSelection']='[{"option":"Battery","active":true},{"option":"ManualRec","active":true}]';
$unchanged=$diag->p;
$fw=static fn($version)=>['cmd'=>'GetDevInfo','code'=>0,'value'=>['DevInfo'=>['firmVer'=>$version]]];
$unsupported=static fn($cmd)=>['cmd'=>$cmd,'code'=>1,'error'=>['rspCode'=>-9,'detail'=>'not support']];
$queue=[$fw('v1')];
$inspect('apiCall',[['cmd'=>'GetDevInfo']]);
$failConnection();
$failConnection();
$failConnection();
$counts=$diag->a['ApiMinuteCounts'];
$priorError=GetValue('ApiLastError');
$priorTotal=GetValue('ApiErrors');
$queue=[$unsupported('GetBatteryInfo')];
assert($inspect('apiCall',[['cmd'=>'GetBatteryInfo']])===null && !$queue);
assert(GetValue('ApiOnline') && $diag->a['ApiConnectionFailures']===0);
assert($diag->a['ApiMinuteCounts']===$counts && GetValue('ApiErrors')===$priorTotal && GetValue('ApiLastError')===$priorError);
assert(!in_array('Battery',$inspect('buildApiPollingQueue'),true));
$beforeProbe=count($calls);
$inspect('pollGroup',['Battery']);
assert(count($calls)===$beforeProbe);
$priorOk=GetValue('ApiSuccess60m');
$queue=[[$unsupported('Unknown'), ['cmd'=>'GetWifiSignal','code'=>0,'value'=>['wifiSignal'=>3]]]];
$inspect('apiCall',[['cmd'=>'GetWifiSignal'],['cmd'=>'GetManualRec']]);
assert(GetValue('ApiSuccess60m')===$priorOk+1 && GetValue('ApiErrors')===$priorTotal && GetValue('ApiLastError')===$priorError);
$queue=[[$unsupported('GetAudioCfg'),['cmd'=>'GetIsp','code'=>1,'error'=>['rspCode'=>-17]]]];
$inspect('apiCall',[['cmd'=>'GetAudioCfg'],['cmd'=>'GetIsp']]);
assert(GetValue('ApiErrors')===$priorTotal+1 && str_contains(GetValue('ApiLastError'),'GetIsp') && GetValue('ApiRejected60m')===1);
assert(!$inspect('commandBlocked','GetIsp'));
$queue=[$unsupported('GetAiAlarm')];
$inspect('apiCall',[['cmd'=>'GetAiAlarm','param'=>['ai_type'=>'people']]]);
assert($inspect('readBlocked',['cmd'=>'GetAiAlarm','param'=>['ai_type'=>'people']]));
assert(!$inspect('readBlocked',['cmd'=>'GetAiAlarm','param'=>['ai_type'=>'vehicle']]));
$restart=clone $diag;
$restart->buffers=[];
$restored=static fn($method,...$args)=>(new ReflectionMethod($restart,$method))->invoke($restart,...$args);
assert($restored('selectionRows')['ManualRec']['status']==='Nicht unterstützt');
assert(!in_array('Battery',$restored('buildApiPollingQueue'),true));
$restart->p['CameraIP']='different.local';
assert(in_array('Battery',$restored('buildApiPollingQueue'),true));
$queue=[$fw(''),$fw('v1'),$fw('v2')];
foreach ([true,true,false] as $blocked) {
    $inspect('apiCall',[['cmd'=>'GetDevInfo']]);
    assert($inspect('commandBlocked','GetBatteryInfo')===$blocked);
}
assert(!$queue && in_array('ManualRec',$inspect('buildApiPollingQueue'),true) && $diag->p===$unchanged);
$queue=[$unsupported('GetFtpV20'),['cmd'=>'GetFtp','code'=>0,'value'=>['Ftp'=>['enable'=>1]]]];
assert($inspect('apiCmd','ftp','get')==='GetFtp' && !$queue);
$diag->a['ApiVersionCache']='{}';
$queue=[['cmd'=>'GetFtp','code'=>0,'value'=>['Ftp'=>['enable'=>1]]]];
assert($inspect('apiCmd','ftp','get')==='GetFtp' && !$queue);
$diag->ResetApiCache();
assert(!$inspect('commandBlocked','GetFtpV20') && $diag->p===$unchanged);
$values = $savedValues;
// Module replacement during an in-flight timer must not process the old response.
$stale = clone $upgrade;
$stale->p['EnablePolling'] = true;
$stale->p['EventMode'] = 'poll';
$stale->a['ApiToken'] = 'old';
$stale->a['ApiTokenExpiresAt'] = time()+90;
$beforeValues = $values;
$beforeDebug = $stale->debug;
$queue = [$on];
$duringRequest = static fn() => $stale->SetBuffer('TimerGeneration','replacement');
$released = [];
$stale->Polling();
assert(!$queue && $values === $beforeValues && $stale->debug === $beforeDebug);
assert(in_array('REOCAM_12345_AiPoll',$released,true));
$stale->a['ApiToken'] = '';
$queue = [$login];
$duringRequest = static fn() => $stale->SetBuffer('TimerGeneration','next');
$released = [];
$stale->Polling();
assert(!$queue && $stale->a['ApiToken'] === '');
assert(in_array('REOCAM_12345_GetToken',$released,true) && in_array('REOCAM_12345_AiPoll',$released,true));
$queue = [$login,$eventOn];
$stale->Polling();
assert(!$queue && $stale->a['ApiToken'] === 'SECRET');
$values = $beforeValues;
require __DIR__ . '/v4.php';
require __DIR__ . '/events.php';
echo "Reolink checks passed\n";
