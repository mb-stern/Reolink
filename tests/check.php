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
    public function GetStatus() { return 102; }
    public function GetIDForIdent($k) { if ($k === 'Person') return 42; return in_array($k, ['Person','ApiLastSuccess','ApiOnline','ApiErrors','ApiLatency','KameraOnline','IRLights','WhiteLed']) ? $k : false; }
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
assert(!$call('authorizedHook', true) && $r->a['ApiToken'] === '');
$queue = [$login, ['cmd'=>'GetChannelstatus', 'code'=>0, 'value'=>['status'=>[
    ['channel'=>2, 'name'=>'Garten', 'online'=>1], ['channel'=>5, 'name'=>'Hof', 'online'=>0], ['channel'=>-1]
]]]];
$r->RequestAction('ScanNvr', true);
$options = json_decode($r->fields['Channel']['options'], true);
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
$probe = '<d:ProbeMatches><a:RelatesTo>urn:uuid:abc</a:RelatesTo><d:Scopes>onvif://www.onvif.org/name/';
assert($call('onvifLabel', $probe . 'Reolink%20Duo</d:Scopes>', 'urn:uuid:abc') === 'Reolink Duo');
assert($call('onvifLabel', $probe . 'RLN8-410</d:Scopes>', 'urn:uuid:abc') === 'RLN8-410');
assert($call('onvifLabel', $probe . 'OtherBrand</d:Scopes>', 'urn:uuid:abc') === null);
assert($call('onvifLabel', $probe . 'Reolink</d:Scopes>', 'urn:uuid:xyz') === null);
$r->RequestAction('ShowNvr', false);
assert($r->fields['Channel']['visible'] === false);
$r->RequestAction('ShowNvr', true);
assert($r->fields['Channel']['visible'] === true);
$r->RequestAction('SelectDevice', '192.0.2.15');
assert($r->fields['CameraIP']['value'] === '192.0.2.15' && $r->fields['Password']['value'] === '');
$r->RequestAction('ScanNvr', '192.0.2.15');
assert(!$queue);
$queue = [['cmd'=>'GetChannelstatus','code'=>0,'value'=>['status'=>[['channel'=>2,'name'=>'Garten','online'=>1]]]]];
$form = $r->GetConfigurationForm();
assert(str_contains($form, 'Garten') && str_contains($form, 'FindDevices') && !$queue);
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
assert($list['rowCount'] === count($rows) && !str_contains($form, 'nicht gemeldet'));
$r->ResetApiCache();
$r->a['AbilityCache'] = json_encode(['ts'=>time(), 'ability'=>[]]);
$cleared = array_column($call('apiFeatureList')['values'], null, 'label');
assert($cleared['IR-Beleuchtung']['supported'] === 'Unbekannt' && $cleared['E-Mail Alarm']['version'] === 'Offen');
assert(isset(json_decode($form, true, 512, JSON_THROW_ON_ERROR)['elements']));
foreach (['ScanNvr','RLN8-410','ApiFeatureMatrix','WebhookSecret','VerifyTLS','ExperimentalNvr'] as $key) assert(str_contains($form, $key));
assert(!str_contains($form, $r->a['PtzKey']) && !str_contains(implode($r->debug), 'SECRET'));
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
echo "Reolink checks passed\n";
