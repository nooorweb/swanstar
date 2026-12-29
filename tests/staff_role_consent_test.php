<?php
declare(strict_types=1);
// Real HTTP/JSON endpoint tests, entirely within a generated disposable database.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$checks = 0;
function consent_assert(bool $ok, string $message): void {
    global $checks;
    if (!$ok) { throw new RuntimeException($message); }
    $checks++;
}
function consent_http(array $body, int $expected = 200, bool $auth = true, string $path = 'flutter_staff_hierarchy_api.php'): array {
    global $port;
    $ch = curl_init('http://127.0.0.1:' . $port . '/' . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . ($auth ? 'fixture-token' : 'wrong')]]);
    $raw = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    consent_assert($http === $expected, 'HTTP ' . $http . ' expected ' . $expected . ': ' . $raw);
    $result = json_decode((string) $raw, true, 512, JSON_THROW_ON_ERROR);
    consent_assert(($result['status'] ?? '') === ($expected === 200 ? 'success' : 'error'), 'Envelope: ' . $raw);
    return $result;
}
function consent_assignment(string $action, int $actor, int $target, string $role, string $hat = 'manager'): array {
    return ['action' => $action, 'actor_user_id' => $actor, 'user_id' => $actor,
        'actor_role' => $hat, 'target_user_id' => $target, 'role' => $role];
}
function consent_reply(int $actor, int $requestId, string $decision): array {
    return ['action' => 'respond_role_request', 'actor_user_id' => $actor, 'user_id' => $actor,
        'request_id' => $requestId, 'decision' => $decision];
}
function consent_count(string $table, string $where = '1'): int {
    global $conn;
    return (int) $conn->query('SELECT COUNT(*) AS n FROM ' . $table . ' WHERE ' . $where)->fetch_assoc()['n'];
}
function consent_race(array $bodies): array {
    global $port;
    $multi = curl_multi_init(); $handles = [];
    foreach ($bodies as $body) {
        $ch = curl_init('http://127.0.0.1:' . $port . '/flutter_staff_hierarchy_api.php');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer fixture-token']]);
        curl_multi_add_handle($multi, $ch); $handles[] = $ch;
    }
    do { curl_multi_exec($multi, $active); if ($active) { curl_multi_select($multi, 0.2); } } while ($active);
    $results = [];
    foreach ($handles as $ch) {
        $results[] = ['http' => curl_getinfo($ch, CURLINFO_HTTP_CODE),
            'body' => json_decode(curl_multi_getcontent($ch), true, 512, JSON_THROW_ON_ERROR)];
        curl_multi_remove_handle($multi, $ch); curl_close($ch);
    }
    curl_multi_close($multi); return $results;
}

$database = 'swanstar_consent_test_' . bin2hex(random_bytes(6));
$fixture = sys_get_temp_dir() . '/' . $database;
$conn = new mysqli('localhost', 'root', '');
$conn->query('CREATE DATABASE `' . $database . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$conn->select_db($database); $conn->set_charset('utf8mb4');
mkdir($fixture, 0700); $server = null; $pid = 0;
try {
    foreach (['flutter_staff_hierarchy_api.php','staff_role_request_helper.php','flutter_staff_helper.php',
        'super_admin_center_helper.php','user_role_helper.php','unique_id_history_helpers.php',
        'role_api.php','get_user_messages.php','agency_approval_helper.php'] as $file) {
        copy(__DIR__ . '/../public/' . $file, $fixture . '/' . $file);
    }
    file_put_contents($fixture . '/config.php', '<?php mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT); '
        . '$API_TOKEN="fixture-token"; $db=getenv("STAFF_CONSENT_TEST_DB"); '
        . 'if (!preg_match("/^swanstar_consent_test_[a-f0-9]{12}$/D",$db)) { exit(9); } '
        . '$conn=new mysqli("localhost","root","",$db); $conn->set_charset("utf8mb4");');
    file_put_contents($fixture . '/realtime_events.php', '<?php function realtime_notify($event,$data,$channel) {'
        . 'file_put_contents(__DIR__."/dispatch.log",json_encode($data)."\\n",FILE_APPEND|LOCK_EX); }');
    foreach ([
        'CREATE TABLE users (id INT PRIMARY KEY,unique_user_id VARCHAR(32),name VARCHAR(255),username VARCHAR(100),profile_url TEXT,country VARCHAR(100))',
        'CREATE TABLE roles (id INT AUTO_INCREMENT PRIMARY KEY,name VARCHAR(100))',
        'CREATE TABLE role_assets (id INT AUTO_INCREMENT PRIMARY KEY,role_id INT,asset_type VARCHAR(32),asset_url VARCHAR(512))',
        'CREATE TABLE user_roles (id INT AUTO_INCREMENT PRIMARY KEY,user_id INT,role_id INT,assigned_by INT,assigned_by_role VARCHAR(64),assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)',
        'CREATE TABLE bd_developers (id INT AUTO_INCREMENT PRIMARY KEY,user_id INT,is_bd INT,invited_by_user_id INT)',
        'CREATE TABLE admin_messages (id INT AUTO_INCREMENT PRIMARY KEY,message_type VARCHAR(50),title VARCHAR(255),content TEXT,message TEXT,
            image_path TEXT,country VARCHAR(100),is_global TINYINT,target_type VARCHAR(50),target_user_id INT,metadata LONGTEXT,created_at DATETIME)',
        'CREATE TABLE user_messages (id INT AUTO_INCREMENT PRIMARY KEY,user_id INT,message_id INT,is_read INT,created_at DATETIME)',
    ] as $sql) { $conn->query($sql); }
    // Include vanity collisions for BOTH actor and target numeric IDs.
    $conn->query("INSERT INTO users VALUES (50,'100','Vanity actor','v1','','Pakistan'),(60,'202','Vanity target','v2','','Pakistan'),
        (100,'999','Manager','manager','','Pakistan'),(202,'2002','Target','target','','Pakistan'),
        (303,'3003','Other','other','','Pakistan'),(404,'4004','Foreign','foreign','','Bangladesh'),
        (500,'5005','Admin','admin','','Pakistan'),(600,'6006','AM','am','','Pakistan'),
        (700,'7007','SA','sa','','Pakistan'),(800,'8008','BD','bd','','Pakistan')");
    $conn->query("INSERT INTO roles (id,name) VALUES (1,'Manager'),(2,'Assistant Manager'),(3,'Super Admin'),(4,'Admin'),(5,'BD')");
    $conn->query("INSERT INTO user_roles (user_id,role_id) VALUES (100,1),(500,4),(600,2),(700,3),(800,5)");
    for ($i=0; $i<2; $i++) {
        $conn->multi_query((string) file_get_contents(__DIR__ . '/../sql/staff_role_requests_2026_11_24.sql'));
        do { if ($res=$conn->store_result()) { $res->free(); } } while ($conn->more_results() && $conn->next_result());
    }
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1); fclose($socket);
    $environment = array_merge(getenv(), ['STAFF_CONSENT_TEST_DB'=>$database,'PHP_CLI_SERVER_WORKERS'=>'4']);
    $server = proc_open(['setsid',PHP_BINARY,'-S','127.0.0.1:'.$port,'-t',$fixture],
        [0=>['file','/dev/null','r'],1=>['file',$fixture.'/http.log','a'],2=>['file',$fixture.'/http.log','a']], $pipes, $fixture, $environment);
    $pid = (int) proc_get_status($server)['pid'];
    for ($i=0; $i<50; $i++) { $ready=@fsockopen('127.0.0.1',$port); if ($ready) { fclose($ready); break; } usleep(100000); }

    // Immediate self grant: numeric ID wins over somebody else's vanity ID.
    $self = consent_http(consent_assignment('assign_role',100,100,'assistant_manager'));
    consent_assert($self['data']['user_id']===100 && consent_count('user_roles','user_id=100 AND role_id=2')===1, 'Self grant uses real ID');
    consent_assert(consent_count('staff_role_requests')===0 && consent_count('admin_messages')===0
        && consent_count('user_messages')===0 && !is_file($fixture.'/dispatch.log'), 'Self grant creates no requests/messages/dispatch');
    consent_http(consent_assignment('assign_role',100,100,'assistant_manager'));
    consent_assert(consent_count('user_roles','user_id=100 AND role_id=2')===1, 'Repeated self grant is idempotent');
    foreach (['super_admin','admin','bd'] as $role) {
        consent_http(consent_assignment('assign_role',100,100,$role));
    }
    consent_assert(consent_count('staff_role_requests')===0 && consent_count('admin_messages')===0
        && consent_count('user_messages')===0 && !is_file($fixture.'/dispatch.log'), 'All four self grants stay silent');
    consent_http(consent_assignment('request_role',100,100,'admin'),400);
    consent_http(consent_assignment('assign_role',100,202,'admin'),403);
    consent_http(consent_assignment('create_staff',100,202,'admin'),403);
    consent_assert(consent_count('user_roles','user_id=202')===0, 'Old clients cannot skip approval');
    consent_http(consent_assignment('request_role',100,404,'admin'),403);
    consent_http(consent_assignment('request_role',500,202,'assistant_manager','admin'),403);
    consent_http(consent_assignment('request_role',800,202,'admin','bd'),403);
    consent_http(consent_assignment('request_role',100,202,'manager'),400);
    consent_http(consent_assignment('request_role',999,202,'admin'),404);
    consent_http(consent_assignment('request_role',100,2002,'admin'),404);
    consent_http(consent_assignment('request_role',100,202,'admin'),401,false);

    $pending = consent_http(consent_assignment('request_role',100,202,'admin'));
    $rid = $pending['data']['request_id'];
    consent_assert($pending['message']==='Request sent' && $pending['data']['status']==='pending' && $pending['data']['target_name']==='Target', 'Request response contract');
    consent_assert(consent_count('user_roles','user_id IN(202,60)')===0 && consent_count('staff_role_requests')===1, 'Pending does not grant either numeric or vanity target');
    $cards=$conn->query('SELECT * FROM admin_messages ORDER BY id')->fetch_all(MYSQLI_ASSOC);
    consent_assert(count($cards)===2 && consent_count('user_messages')===2, 'Two private Assistant cards');
    foreach ($cards as $i=>$card) {
        $meta=json_decode($card['metadata'],true);
        consent_assert($meta['request_id']===$rid && $meta['type']===$card['message_type'], 'Request ID/type available in metadata');
        consent_assert($card['target_type']==='user' && (int)$card['is_global']===0, 'Personal message isolation');
        consent_assert($meta['can_approve']===($i===0) && $meta['can_reject']===($i===0), 'Only target gets buttons');
    }
    consent_assert($cards[0]['title']==='Role request' && (int)$cards[0]['target_user_id']===202
        && $cards[1]['title']==='Request sent' && (int)$cards[1]['target_user_id']===100, 'Correct card titles and recipients');
    $duplicate=consent_http(consent_assignment('request_role',100,202,'admin'));
    consent_assert($duplicate['data']['request_id']===$rid && consent_count('admin_messages')===2, 'Retry returns same request without duplicate cards');
    $inbox=consent_http(['user_id'=>202],200,true,'get_user_messages.php');
    consent_assert($inbox['data']['messages'][0]['metadata']['request_id']===$rid, 'Actual inbox exposes actionable request ID');
    consent_http(consent_reply(303,$rid,'approve'),403);
    consent_http(consent_reply(100,$rid,'approve'),403);
    consent_http(consent_reply(202,$rid,'yes'),400);
    consent_http(consent_reply(202,99999,'approve'),404);
    consent_http(consent_reply(202,$rid,'approve'));
    consent_assert(consent_count('user_roles','user_id=202 AND role_id=4 AND assigned_by=100')===1, 'Target with no staff role can approve');
    $collisionRoles=consent_http(['action'=>'user_roles','user_id'=>202],200,true,'role_api.php');
    consent_assert($collisionRoles['user_id']===202 && $collisionRoles['roles'][0]['name']==='Admin', 'Role API uses numeric target despite vanity collision');
    $cards=$conn->query('SELECT * FROM admin_messages ORDER BY id')->fetch_all(MYSQLI_ASSOC);
    foreach ($cards as $card) { $meta=json_decode($card['metadata'],true);
        consent_assert($meta['status']==='approved' && !$meta['can_approve'] && !$meta['can_reject'] && $card['title']==='Role accepted', 'Resolved cards disable buttons'); }
    consent_http(consent_reply(202,$rid,'approve'),409);
    consent_http(consent_reply(202,$rid,'reject'),409);

    $pending=consent_http(consent_assignment('request_role',100,303,'bd')); $rejectId=$pending['data']['request_id'];
    $rolesBefore=consent_http(['action'=>'user_roles','user_id'=>303],200,true,'role_api.php');
    consent_assert($rolesBefore['roles']===[], 'Pending role absent from actual role API');
    consent_assert(consent_count('bd_developers','user_id=303')===0, 'No pending BD provisioning');
    consent_http(consent_reply(303,$rejectId,'reject'));
    consent_assert(consent_count('user_roles','user_id=303')===0, 'Reject never grants role');
    $pending=consent_http(consent_assignment('request_role',100,303,'bd')); $approveId=$pending['data']['request_id'];
    consent_http(consent_reply(303,$approveId,'approve'));
    $rolesAfter=consent_http(['action'=>'user_roles','user_id'=>303],200,true,'role_api.php');
    consent_assert($rolesAfter['roles'][0]['name']==='BD' && consent_count('bd_developers','user_id=303 AND invited_by_user_id=100')===1, 'Approved role visible and BD provisioned');
    require_once __DIR__.'/../public/user_role_helper.php';
    $profile=['id'=>303]; user_role_attach_to_user($conn,$profile);
    consent_assert($profile['roles'][0]['name']==='BD', 'Actual profile role serializer reflects approval');

    // Every permitted role/hat pair, plus every forbidden pair.
    $matrix=['manager'=>[100,['assistant_manager','super_admin','admin','bd']],
        'assistant_manager'=>[600,['super_admin','admin','bd']], 'super_admin'=>[700,['admin','bd']], 'admin'=>[500,['bd']], 'bd'=>[800,[]]];
    foreach ($matrix as $hat=>[$actorId,$allowed]) {
        foreach (['assistant_manager','super_admin','admin','bd'] as $role) {
            $conn->query('DELETE FROM user_roles WHERE user_id=202');
            $ok=in_array($role,$allowed,true);
            $r=consent_http(consent_assignment('request_role',$actorId,202,$role,$hat),$ok?200:403);
            if ($ok) {
                consent_http(consent_reply(202,$r['data']['request_id'],'approve'));
                consent_assert(consent_count('user_roles','user_id=202')===1, 'Every permitted role/hat pair grants only after approval');
            }
        }
    }
    // Approval revalidates both grantor permissions and country, but rejection stays possible.
    $r=consent_http(consent_assignment('request_role',500,202,'bd','admin')); $id=$r['data']['request_id'];
    $conn->query('DELETE FROM user_roles WHERE user_id=500');
    consent_http(consent_reply(202,$id,'approve'),403);
    consent_http(consent_reply(202,$id,'reject'));
    $conn->query('INSERT INTO user_roles(user_id,role_id) VALUES(500,4)');
    $r=consent_http(consent_assignment('request_role',100,202,'admin')); $id=$r['data']['request_id'];
    $conn->query("UPDATE users SET country='Bangladesh' WHERE id=202");
    consent_http(consent_reply(202,$id,'approve'),403);
    consent_http(consent_reply(202,$id,'reject'));
    $conn->query("UPDATE users SET country='Pakistan' WHERE id=202");

    // Competing HTTP workers must create only one pending request and one role.
    $race=consent_race([consent_assignment('request_role',100,202,'super_admin'),consent_assignment('request_role',100,202,'super_admin')]);
    consent_assert($race[0]['http']===200 && $race[1]['http']===200 && $race[0]['body']['data']['request_id']===$race[1]['body']['data']['request_id'], 'Concurrent request deduplication');
    $id=$race[0]['body']['data']['request_id'];
    $race=consent_race([consent_reply(202,$id,'approve'),consent_reply(202,$id,'reject')]);
    $codes=array_column($race,'http'); sort($codes);
    consent_assert($codes===[200,409], 'Exactly one competing response succeeds');
    $status=$conn->query('SELECT status FROM staff_role_requests WHERE id='.$id)->fetch_assoc()['status'];
    consent_assert(consent_count('user_roles','user_id=202 AND role_id=3')===($status==='approved'?1:0), 'Race outcome and role agree');

    $conn->query('DELETE FROM user_roles WHERE user_id=202');
    $r1=consent_http(consent_assignment('request_role',100,202,'super_admin'));
    $r2=consent_http(consent_assignment('request_role',600,202,'super_admin','assistant_manager'));
    $race=consent_race([consent_reply(202,$r1['data']['request_id'],'approve'),consent_reply(202,$r2['data']['request_id'],'approve')]);
    consent_assert($race[0]['http']===200 && $race[1]['http']===200 && consent_count('user_roles','user_id=202 AND role_id=3')===1, 'Different grantors cannot create duplicate roles');

    // Force inbox failure: no orphan request, role, or first message may remain.
    $beforeRequests=consent_count('staff_role_requests'); $beforeMessages=consent_count('admin_messages');
    $beforeDispatch=file_get_contents($fixture.'/dispatch.log');
    $conn->query('RENAME TABLE user_messages TO user_messages_unavailable');
    consent_http(consent_assignment('request_role',100,202,'assistant_manager'),500);
    $conn->query('RENAME TABLE user_messages_unavailable TO user_messages');
    consent_assert(consent_count('staff_role_requests')===$beforeRequests && consent_count('admin_messages')===$beforeMessages
        && file_get_contents($fixture.'/dispatch.log')===$beforeDispatch, 'Request/message failure rolls back everything without dispatch');
    // Force card-update failure after role insert: role/status must also roll back.
    $r=consent_http(consent_assignment('request_role',100,202,'assistant_manager')); $id=$r['data']['request_id'];
    $mid=$conn->query('SELECT sent_message_id FROM staff_role_requests WHERE id='.$id)->fetch_assoc()['sent_message_id'];
    $conn->query('DELETE FROM admin_messages WHERE id='.(int)$mid);
    consent_http(consent_reply(202,$id,'approve'),409);
    consent_assert(consent_count('user_roles','user_id=202 AND role_id=2')===0
        && consent_count('staff_role_requests',"id=$id AND status='pending'")===1, 'Grant/message transaction rollback');
    echo "Staff role consent: $checks checks passed, including real HTTP JSON, matrix, races and rollback.\n";
} finally {
    if ($pid>1 && is_resource($server)) { posix_kill(-$pid,SIGTERM); proc_close($server); }
    if (preg_match('/^swanstar_consent_test_[a-f0-9]{12}$/D',$database)) { $conn->query('DROP DATABASE `'.$database.'`'); }
    foreach (new DirectoryIterator($fixture) as $file) { if ($file->isFile() && !$file->isLink()) { unlink($file->getPathname()); } }
    rmdir($fixture); $conn->close();
}
