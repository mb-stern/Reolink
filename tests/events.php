<?php
$receiver = $upgrade;
$socketID = 0;
assert($module['parentRequirements'] === ['{79827379-F36E-4ADA-8A95-5F8D1DC92FA9}']);
assert($module['implemented'] === ['{018EF6B5-AB94-40C6-AA53-46943E824ACF}']);
$parent = json_decode($upgrade->GetCompatibleParents(), true)['modules'][0];
assert($parent['configuration'] === ['Port'=>9000,'Host'=>'camera.local']);
assert($parent['moduleID'] === '{3CFF0FD9-E306-41DB-9B5A-9D06D38576C3}');
$connected = true;
$upgrade->p['EnableTcpPush'] = true;
$upgrade->p['ExperimentalNvr'] = true;
$upgrade->p['Channel'] = 2;
$installed = $upgrade->p;
$setup = new ReflectionMethod($upgrade, 'configureEvents');
$setup->invoke($upgrade);
assert($upgrade->t['PollingTimer'] === 1000);
if (!function_exists('openssl_encrypt') || !function_exists('simplexml_load_string')) {
    $queue = [$on];
    $upgrade->Polling();
    assert(!$queue && end($calls)[0]['cmd']==='GetAiState' && end($calls)[0]['param']['channel']===2);
    assert(!$upgrade->GetBuffer('Receiver'));
    echo "TCP fallback passed. Enable OpenSSL and SimpleXML for the protocol checks.\n";
    return;
}
$beforeConnect = count($calls);
$receiver->Polling();
assert($beforeConnect === count($calls));
foreach ([[],[99902,99903]] as $sockets) {
    $receiver->SetBuffer('PortCheck', json_encode(['host'=>'camera.local','ts'=>time(),'open'=>!empty($sockets)]));
    $receiver->Maintain();
    assert(!$socketID && !$receiver->sent);
    if (!$sockets) {
        $receiver->Polling();
        assert(count($calls) === $beforeConnect);
    } else {
        assert(str_contains($receiver->GetBuffer('PushStatus'),'Polling aktiv'));
    }
}
$sockets = [];
$receiver->SetBuffer('PortCheck', json_encode(['host'=>'camera.local','ts'=>time(),'open'=>true]));
$receiver->Maintain();
assert($createdIO === ['Host'=>'camera.local','Port'=>9000,'Open'=>true]);
assert(!$receiver->fields['RetryPort']['visible']);
$socketID = 0;
assert((new ReflectionMethod($receiver, 'attachSocket'))->invoke($receiver) && $sockets === [99902]);
assert($socketID === 99902 && $receiver->GetBuffer('Receiver') === '12345');
assert(strlen($receiver->sent[0]) === 20);
$encode = new ReflectionMethod($receiver, 'loginEncoding');
$deliver = static function($bytes) use ($receiver) {
    $receiver->ReceiveData(json_encode(['Buffer'=>bin2hex($bytes)]));
};
$frame = static fn($cmd,$body='',$code=200) => hex2bin('f0debc0a') . pack('V3vnV',$cmd,strlen($body),250,$code,0x1464,0) . $body;
$nonce = $encode->invoke($receiver,'<body><Encryption><nonce>test123</nonce></Encryption></body>',250);
$challenge = hex2bin('f0debc0a') . pack('V3vn',1,strlen($nonce),250,0xdd12,0x1466) . $nonce;
$deliver(substr($challenge, 0, 11));
assert(count($receiver->sent) === 1);
$deliver(substr($challenge, 11));
assert(count($receiver->sent) === 2 && !str_contains($receiver->sent[1], 'private'));
$deliver($frame(1));
assert(unpack('V', $receiver->sent[2], 4)[1] === 31);
$deliver($frame(31));
$receiver->Polling();
assert($beforeConnect === count($calls) && !$receiver->GetBuffer('PushFallback'));
assert(json_decode($receiver->ChannelState(2),true) === ['subscribed'=>true]);
$alarm = static function(int $channel,string $ai) use ($frame) {
    $xml = "<body><AlarmEventList><AlarmEvent><channelId>$channel</channelId><status>MD</status><AItype>$ai</AItype></AlarmEvent></AlarmEventList></body>";
    return $frame(33,openssl_encrypt($xml,'aes-128-cfb',substr(strtoupper(md5('test123-private')),0,16),OPENSSL_RAW_DATA,'0123456789abcdef'));
};
$cameraIDs = [99901,12345];
$secondChannel = new Reolink();
$secondChannel->InstanceID = 99901;
$secondChannel->Create();
$secondChannel->p = array_replace($upgrade->p,['Channel'=>1]);
$setup->invoke($secondChannel);
$secondChannel->Maintain();
assert(!$secondChannel->sent && $secondChannel->GetBuffer('Receiver') === '12345');
$secondChannel->Polling();
assert(count($calls) === $beforeConnect && str_contains($secondChannel->GetBuffer('PushStatus'),'bestätigt'));
$deliver($alarm(1,'people'));
$secondChannel->Polling();
assert(str_contains($secondChannel->GetBuffer('PushStatus'),'bestätigt'));
assert(json_decode($receiver->ChannelState(2),true) === ['subscribed'=>true]);
$debugStart = count($upgrade->debug);
$values['Person'] = false;
$deliver($alarm(2,'people,vehicle') . $alarm(2,'none'));
$prior = count($calls);
$upgrade->Polling();
assert(GetValue(42) && $prior === count($calls));
$log = implode("\n", array_slice($upgrade->debug, $debugStart));
assert(str_contains($log, 'TCP | NVR-Kanal 03 – Person erkannt'));
assert(!str_contains($log, 'POLLING |'));
assert(str_contains(implode("\n",$upgrade->debug),'TCP | Ereignisabonnement bestätigt'));
assert(str_contains($upgrade->GetBuffer('PushStatus'),'bestätigt'));
assert(str_contains($upgrade->GetBuffer('PushStatus'),'Person, Fahrzeug, Bewegung'));
$deliver($alarm(2,'dog_cat'));
$upgrade->Polling();
assert(str_contains($upgrade->GetBuffer('PushStatus'),'Tier'));
assert(!str_contains($upgrade->GetBuffer('PushStatus'),'Klingeln'));
$channels = json_decode($receiver->GetBuffer('Channels'),true);
// No motion or AI messages are needed while heartbeat replies continue.
$prior = count($calls);
foreach ([11,121,3600] as $age) {
    $channels[2]['seen'] = time() - $age;
    $receiver->SetBuffer('Channels',json_encode($channels));
    $deliver($frame(93));
    $receiver->Polling();
    $secondChannel->Polling();
    assert($prior === count($calls));
}
assert(json_decode($receiver->ChannelState(2),true) === ['subscribed'=>true]);
// Missed heartbeat: retry the session before allowing any API poll.
$receiver->SetBuffer('Received',(string)(time()-26));
$receiver->Maintain();
$receiver->Polling();
assert($receiver->ChannelState(2)==='{}' && count($calls) === $prior);
$receiver->Maintain();
$receiver->Polling();
assert($receiver->GetBuffer('Phase') === 'challenge' && count($calls) === $prior);
$deliver($challenge . $frame(1) . $frame(31));
$receiver->Polling();
assert(count($calls) === $prior && !$receiver->GetBuffer('PushFallback'));
// Socket interruption alone does not start polling. A failed retry does.
$connected = false;
$upgrade->Polling();
$receiver->Maintain();
$upgrade->Polling();
assert(count($calls) === $prior);
$receiver->Maintain();
$queue = [$on];
$upgrade->Polling();
assert(!$queue && end($calls)[0]['cmd'] === 'GetAiState');
assert(str_contains($upgrade->GetBuffer('PushStatus'),'Polling aktiv'));
$connected = true;
$receiver->Maintain();
$deliver($challenge . $frame(1) . $frame(31));
$prior = count($calls);
$receiver->SetBuffer('NextPoll','0');
$receiver->Polling();
assert(count($calls) === $prior && !$receiver->GetBuffer('PushFallback'));
assert(str_contains($receiver->GetBuffer('PushStatus'),'bestätigt'));
// A rejected login is an actual failure and must also reach sibling channels.
$receiver->SetBuffer('Received',(string)(time()-26));
$receiver->Maintain();
$receiver->Maintain();
$deliver($frame(1,'',401));
assert($receiver->GetBuffer('Phase') === '' && (int)$receiver->GetBuffer('Retry') > time());
$queue = [$on];
$receiver->Polling();
assert(!$queue && $receiver->GetBuffer('PushFallback') === '1');
$queue = [$on];
$secondChannel->Polling();
assert(!$queue && $secondChannel->GetBuffer('PushFallback') === '1');
$receiver->SetBuffer('Retry','0');
$receiver->Maintain();
$deliver($challenge . $frame(1) . $frame(31));
$prior = count($calls);
foreach ([$receiver,$secondChannel] as $cam) {
    $cam->SetBuffer('NextPoll','0');
    $cam->Polling();
    assert(!$cam->GetBuffer('PushFallback') && count($calls) === $prior);
}
// Direct camera: no channel data, then subscription rejection after a heartbeat timeout.
$cameraIDs = [12345];
$receiver->p['ExperimentalNvr'] = false;
$receiver->Polling();
assert(count($calls) === $prior);
$receiver->SetBuffer('Received',(string)(time()-26));
$receiver->Maintain();
$receiver->Maintain();
$deliver($challenge . $frame(1));
$receiver->Polling();
assert(count($calls) === $prior && $receiver->GetBuffer('Phase') === 'subscribe');
$deliver($frame(31,'',403));
$queue = [$on];
$receiver->Polling();
assert(!$queue && end($calls)[0]['cmd'] === 'GetAiState' && end($calls)[0]['param']['channel'] === 0);
$receiver->SetBuffer('Retry','0');
$receiver->Maintain();
$deliver($challenge . $frame(1) . $frame(31));
$prior = count($calls);
$receiver->SetBuffer('NextPoll','0');
$receiver->Polling();
assert(count($calls) === $prior && !$receiver->GetBuffer('PushFallback'));
$log = implode("\n",$upgrade->debug);
assert(str_contains($log, 'Direktkamera – Ereignisabonnement aktiv. Polling beendet.'));
assert(str_contains($log,'FALLBACK | NVR-Kanal 03'));
assert(str_contains($log,'Anmeldung abgelehnt – Reolink-Code 401'));
assert(!str_contains($log,'test123') && !str_contains($log,'private'));
echo "TCP push protocol checks passed\n";
