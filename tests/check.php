<?php
// Run with php -n -d zend.assertions=1 -d assert.exception=1 tests/check.php
if ((int)ini_get('zend.assertions') !== 1) throw new RuntimeException('Enable assertions');
error_reporting(E_ALL);
const KR_READY = 1, KL_ERROR = 1, IPS_KERNELMESSAGE = 10001, CURLINFO_RESPONSE_CODE = 99;
foreach (explode(' ', 'SSL_VERIFYPEER SSL_VERIFYHOST RETURNTRANSFER HTTPHEADER POST POSTFIELDS CONNECTTIMEOUT TIMEOUT') as $i => $k) {
    define("CURLOPT_" . $k, $i);
}
function curl_init($url) { global $urls; $urls[] = $url; return $url; }
function curl_setopt_array($ch, $a) {
    global $calls, $tls;
    $tls = [$a[CURLOPT_SSL_VERIFYPEER], $a[CURLOPT_SSL_VERIFYHOST]];
    $calls[] = json_decode($a[CURLOPT_POSTFIELDS] ?? '[]', true);
}
function curl_exec($ch) {
    global $queue;
    if (!$queue) throw new RuntimeException('Unexpected request');
    $item = array_shift($queue);
    return is_string($item) ? $item : json_encode(array_is_list($item) ? $item : [$item]);
}
function curl_getinfo($ch, $option) { return 200; }
function curl_close($ch) {}
function IPS_GetKernelRunlevel() { return KR_READY; }
function IPS_SemaphoreEnter($name, $timeout) { return true; }
function IPS_SemaphoreLeave($name) {}
function GetValue($id) { global $values; return $values[$id === 42 ? 'Person' : $id] ?? false; }
function IPS_GetVariable($id) { global $actions; return ['VariableAction'=>$actions[$id] ?? 0]; }
function IPS_GetObject($id) { global $hidden; return ['ObjectIsHidden'=>$hidden[$id] ?? false]; }
function IPS_SetHidden($id, $state) { global $hidden; $hidden[$id] = $state; }
class IPSModuleStrict
{
    public $InstanceID = 12345, $a = [], $p = [], $t = [], $debug = [], $fields = [], $timers = [];
    public function Create(): void {}
    public function __call($method, $args) {
        [$name, $value] = array_pad($args, 2, null);
        if (str_starts_with($method, 'RegisterProperty')) $this->p[$name] = $value;
        elseif (str_starts_with($method, 'RegisterAttribute') || str_starts_with($method, 'WriteAttribute')) $this->a[$name] = $value;
        elseif (str_starts_with($method, 'ReadAttribute')) return $this->a[$name] ?? throw new Exception($name);
        elseif (str_starts_with($method, 'ReadProperty')) return $this->p[$name] ?? throw new Exception($name);
        elseif ($method === 'RegisterTimer') $this->timers[$name] = $args[2];
        elseif (!in_array($method, ['RegisterMessage','RegisterHook','RegisterVariableInteger','RegisterVariableBoolean'])) throw new Exception($method);
    }
    public function EnableAction($ident) { global $actions; $actions[$ident] = $this->InstanceID; }
    public function DisableAction($ident) { global $actions; $actions[$ident] = 0; }
    public function GetStatus() { return 102; }
    public function GetIDForIdent($k) { if ($k === 'Person') return 42; return in_array($k, ['Person','ApiLastSuccess','ApiOnline','ApiErrors','ApiLatency','KameraOnline','IRLights','WhiteLed','NvrPush','NvrFTP','NvrRecord','NvrEmail','EmailNotify','FTPEnabled','PushNotify','RecEnabled','EmailInterval','EmailContent','SirenEnabled']) ? $k : false; }
    public function SetTimerInterval($k, $v) { assert(isset($this->timers[$k])); $this->t[$k] = $v; }
    public function SendDebug($k, $msg, $f) { $this->debug[] = $msg; }
    public function LogMessage($msg, $f) { $this->debug[] = $msg; }
    public function SetValue($k, $x) { global $values; $values[$k] = $x; }
    public function UpdateFormField($k, $field, $value) { $this->fields[$k][$field] = $value; }
}
$root = dirname(__DIR__);
foreach (['library.json','REOCAM/module.json','REOCAM/locale.json'] as $file) {
    $json[$file] = json_decode(file_get_contents("$root/$file"), true, 512, JSON_THROW_ON_ERROR);
}
$module = $json['REOCAM/module.json'];
assert($module['type'] === 3 && $module['prefix'] === 'REOCAM' && $module['name'] === 'Reolink');
require "$root/REOCAM/module.php";
$r = new Reolink();
$r->Create();
foreach ($r->timers as $script) {
    assert(preg_match('/REOCAM_(\w+)\(/', $script, $match) && is_callable([$r, $match[1]]));
}
$call = static fn($name, ...$args) => (new ReflectionMethod($r, $name))->invoke($r, ...$args);
assert(!$r->p['ExperimentalNvr'] && $call('channel') === 0);
$r->p = array_replace($r->p, ['EnablePolling'=>true, 'PollingInterval'=>4, 'ShowSnapshots'=>false,
    'CameraIP'=>'camera.local', 'Username'=>'user', 'Password'=>'private', 'VerifyTLS'=>true, 'UseHttps'=>true]);
$call('configureRuntime');
$login = ['code'=>0, 'value'=>['Token'=>['name'=>'SECRET','leaseTime'=>600]]];
$on = ['code'=>0, 'value'=>['people'=>['alarm_state'=>1]]];
$queue = [$login, $on, $on, ['code'=>0,'value'=>[]], ['code'=>1,'error'=>['rspCode'=>-6]], $login,
    ['code'=>0,'value'=>['people'=>['alarm_state'=>0]]]];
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
$r->ResetMoveTimer('Person');
assert(!GetValue('Person'));
$r->p['WebhookSecret'] = 'key';
assert(!$call('authorizedHook', false));
$_SERVER['HTTP_X_REOLINK_KEY'] = 'key';
assert($call('authorizedHook', false) && !$call('authorizedHook', true));
$r->p['EnableApiPTZ'] = true;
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
    ['channel'=>2, 'name'=>'Garten', 'online'=>1], ['channel'=>5, 'name'=>'Hof', 'online'=>0], ['channel'=>-1]
]]]];
$r->RequestAction('ScanNvr', true);
$options = json_decode($r->fields['Channel']['options'], true);
assert($r->DiscoveryChannels() === [2 => 'Garten']);
assert(count($options) === 64 && $options[0]['value'] === 2 && str_contains($options[0]['caption'], 'Garten (online'));
assert(str_contains($options[1]['caption'], 'Hof (offline') && $r->p['Channel'] === 2);
assert(str_ends_with($call('GetStreamURL'), '/Preview_03_sub'));
assert($call('apiCall', [['cmd'=>'SetPushV20']]) === null && !$queue);
$queue = [$on, 'not a JPEG', "\xff\xd8\xfftest\xff\xd9"];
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
$list = array_column($panel['items'], null, 'name')['ApiFeatureMatrix'];
$rows = array_column($list['values'], null, 'label');
assert($rows['IR-Beleuchtung']['supported'] === 'Bestätigt' && $rows['IR-Beleuchtung']['version'] === 'Standard');
assert($rows['Spotlight / Weißlicht']['supported'] === 'Bestätigt');
assert($rows['PTZ / Presets']['supported'] === 'Gemeldet');
assert($rows['Zoom / Fokus']['supported'] === 'Unbekannt');
assert($rows['FTP Upload']['version'] === 'Legacy' && $rows['E-Mail Alarm']['version'] === 'V20');
assert($rows['Aufnahme / Record']['version'] === 'Offen');
assert($rows['E-Mail Alarm']['readCmd'] === 'GetEmailV20' && $rows['E-Mail Alarm']['writeCmd'] === 'SetEmailV20');
assert($rows['FTP Upload']['readCmd'] === 'GetFtp' && $rows['FTP Upload']['writeCmd'] === 'SetFtp');
assert($rows['IR-Beleuchtung']['readCmd'] === 'GetIrLights' && $rows['IR-Beleuchtung']['writeCmd'] === 'SetIrLights');
assert($rows['Aufnahme / Record']['readCmd'] === '–' && $rows['Aufnahme / Record']['writeCmd'] === '–');
assert($list['rowCount'] === count($rows) && !str_contains($form, 'nicht gemeldet'));
foreach (['ExperimentalNvr','FindLan','FindDevices','DiscoveredDevice','ShowNvr','ONVIF'] as $removed) assert(!str_contains($form, $removed));
$r->p['ExperimentalNvr'] = false;
$directForm = $r->GetConfigurationForm();
assert(!str_contains($directForm, 'EnableNvrWrites'));
assert(str_contains($directForm, 'Kamera-IP') && !str_contains($directForm, 'ScanNvr') && !str_contains($directForm, 'ExperimentalNvr'));
$r->p['ExperimentalNvr'] = true;
$r->ResetApiCache();
$r->a['AbilityCache'] = json_encode(['ts'=>time(), 'ability'=>[]]);
$cleared = array_column($call('apiFeatureList')['values'], null, 'label');
assert($cleared['IR-Beleuchtung']['supported'] === 'Unbekannt' && $cleared['E-Mail Alarm']['version'] === 'Offen');
assert(isset(json_decode($form, true, 512, JSON_THROW_ON_ERROR)['elements']));
foreach (['ScanNvr','RLN8-410','ApiFeatureMatrix','WebhookSecret','VerifyTLS'] as $key) assert(str_contains($form, $key));
assert(!str_contains($form, $r->a['PtzKey']) && !str_contains(implode($r->debug), 'SECRET'));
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
    $queue = [$current, $success];
    $r->RequestAction($local, true);
    assert(!$queue && end($calls)[0]['cmd'] === 'Set'.$key.'V20');
    assert(end($calls)[0]['param'] === [$key=>['schedule'=>['channel'=>2], 'scheduleEnable'=>1]]);
    $r->RequestAction($global, false); // opt-in off: no request
    $r->p['EnableNvrWrites'] = true;
    $call('apiUpdateMappedFeature', $domain, 'test', $current['value'][$key]);
    assert($actions[$global] === $r->InstanceID);
    $queue = [$current, $success];
    $r->RequestAction($global, false);
    assert(!$queue && end($calls)[0]['param'] === [$key=>['enable'=>0]]);
    $r->p['EnableNvrWrites'] = false;
    $call('apiUpdateMappedFeature', $domain, 'test', ['enable'=>1]);
    assert(!$actions[$global] && !$actions[$local]);
    foreach ([['enable'=>1], ['schedule'=>['channel'=>3], 'scheduleEnable'=>1]] as $invalid) {
        $queue = [['code'=>0, 'value'=>[$key=>$invalid]]];
        assert(!$call('writeNvrSchedule', $domain, $local, false) && !$queue);
    }
    $call('apiVersionSet', $domain, 'legacy');
    $queue = [['code'=>0,'value'=>[$key=>['schedule'=>['channel'=>2,'enable'=>0]]]], $success];
    assert($call('writeNvrSchedule', $domain, $local, true));
    assert(end($calls)[0]['param'] === [$key=>['schedule'=>['channel'=>2,'enable'=>1]]]);
}
$call('apiVersionSet','alarm','v20');
$queue = [['code'=>0,'value'=>['Audio'=>['enable'=>0,'schedule'=>['channel'=>2]]]],$success];
assert($call('writeNvrSchedule','alarm','SirenEnabled',true));
assert(end($calls)[0]['param'] === ['Audio'=>['schedule'=>['channel'=>2],'enable'=>1]]);
assert(!$call('writeNvrSchedule','email','EmailInterval',60));
$r->p['EnableNvrWrites'] = true;
$call('apiVersionSet','email','v20');
$queue = [['code'=>0,'value'=>['Email'=>['interval'=>'5 Minutes']]],$success];
assert($call('writeNvrSchedule','email','EmailInterval',60));
assert(end($calls)[0]['param'] === ['Email'=>['interval'=>'1 Minute']]);
$r->p['EnableNvrWrites'] = false;
foreach (['SetIrLights'=>'IrLights','SetWhiteLed'=>'WhiteLed','SetMdAlarm'=>'MdAlarm','SetAlarm'=>'Alarm',
          'SetAiAlarm'=>'','SetAiCfg'=>'','AudioAlarmPlay'=>'','PtzCtrl'=>'','SetPtzPreset'=>'PtzPreset','StartZoomFocus'=>'ZoomFocus'] as $cmd=>$wrapper) {
    $params = ['channel'=>0];
    $queue = [$success];
    assert($call('apiCall', [['cmd'=>$cmd,'param'=>$wrapper ? [$wrapper=>$params] : $params]]) !== null);
    $sent = end($calls)[0]['param'];
    assert(($wrapper ? $sent[$wrapper] : $sent)['channel'] === 2);
    assert($call('apiCall', [['cmd'=>$cmd,'param'=>['enable'=>1]]]) === null);
}
assert($call('apiCall', [['cmd'=>'SetPushV20','param'=>['Push'=>['enable'=>1]]]]) === null);
assert($call('apiCall', [['cmd'=>'SetOther','param'=>['channel'=>2]]]) === null);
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
$queue = [$login, $ok, $ok];
$call('apiVersionSet', 'push', 'v20');
assert($call('apiWritePushPayloads', true));
assert(end($calls)[0]['param']['Push'] === ['channel'=>0, 'enable'=>1]);
$call('apiVersionSet', 'push', 'legacy');
assert($call('apiWritePushPayloads', false));
assert(end($calls)[0]['param']['Push']['schedule'] === ['channel'=>0, 'enable'=>0]);
assert(!$queue);
$queue = [['code'=>0,'value'=>['rspCode'=>500]]];
assert(!$call('apiWritePushPayloads', true));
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
    $queue[] = ['cmd'=>$command, 'code'=>0, 'value'=>['channel'=>0]];
}
$r->CheckNextFeature();
assert($r->a['FeatureCursor'] === 3 && $r->t['FeatureCheck'] === 1000);
$call('scheduleFeatureCheck');
assert($r->a['FeatureCursor'] === 3);
for ($i=0; $i<15 && $r->t['FeatureCheck']; ++$i) $r->CheckNextFeature();
assert(!$queue && $r->t['FeatureCheck'] === 0 && $r->a['LastFeatureCheck'] > 0);
$updated = json_decode($r->fields['ApiFeatureMatrix']['values'], true);
assert(count($updated) === 12 && array_unique(array_column($updated, 'supported')) === ['Bestätigt']);
assert($updated[1]['version'] === 'Legacy');
assert(array_map(fn($batch) => $batch[0]['cmd'], array_slice($calls, $start, 4)) ===
    ['GetAbility', 'GetFtpV20', 'GetFtp', 'GetRecV20']);
assert($updated[2]['version'] === 'V20' && $updated[2]['readCmd'] === 'GetRecV20');
assert($updated[6]['readCmd'] === 'GetMdAlarm' && $updated[6]['writeCmd'] === 'SetMdAlarm');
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
$inconclusive = json_decode($r->fields['ApiFeatureMatrix']['values'], true);
assert($inconclusive[1]['version'] === 'Offen' && $inconclusive[1]['supported'] === 'Gemeldet');
$r->p['InstanceStatus'] = false;
$r->RequestAction('ResetApiCache', true);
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
assert($direct['CameraIP'] === $ip && !$direct['ExperimentalNvr']);
// Batch creation must never offer a second configuration, even for ambiguous names.
$ip2 = '192.0.2.8';
$packet2 = substr_replace($packet, $ip2, 108, strlen($ip2));
$packet2 = substr_replace($packet2, 'NVR RLN8-410', 132, 12);
$packet2 = substr_replace($packet2, 'ZZZZZZ1234567890', 228, 16);
foreach (['', 'IPC', 'RLN8-410X', 'NVR Eingang', 'RLC-810A'] as $reported) {
    $second = $parse(substr_replace($packet2, $reported, 58, strlen($reported)), $ip2);
    $batch = $rowsFor([$ip=>$cam, $ip2=>$second], []);
    assert(count($batch) === 2);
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
$dup = $rowsFor([$ip=>$cam, '192.0.2.8'=>$cam], []);
assert(!isset($dup[0]['create']) && !isset($dup[1]['create']));
$nvr = $parse(substr_replace($packet, 'RLN8-410', 58, 8), $ip);
assert($nvr['nvr'] && $rowsFor([$ip=>$nvr], [])[0]['create']['configuration']['ExperimentalNvr']);
assert($rowsFor([$ip=>$nvr], [])[0]['connection'] === 'NVR einrichten');
$known = [77=> $nvr + ['channel'=>0, 'channels'=>[0=>'A', 1=>'B', 2=>'C']],
          78=> $nvr + ['channel'=>2, 'channels'=>[]]];
foreach ([[$ip=>$nvr], []] as $devices) {
    $rows = $rowsFor($devices, $known);
    assert($rows[0]['connection'] === 'Über NVR · Kanal 01');
    assert($rows[2]['connection'] === 'Über NVR · Kanal 02');
    foreach ($rows as $row) assert(!isset($row['parent']) && !isset($row['expanded']));
    assert(count($rows) === 3 && array_column($rows, 'instanceID') === [77,78,0]);
    assert($rows[2]['create']['configuration']['ExperimentalNvr'] === true);
    assert($rows[2]['create']['configuration']['Channel'] === 1 && $rows[2]['name'] === 'B');
}
echo "Reolink checks passed\n";
