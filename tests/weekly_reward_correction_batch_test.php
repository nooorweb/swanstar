<?php
/** Real local transaction checks; MariaDB 10.4 fixture replaces only MySQL 8 JSON_TABLE loading. */
declare(strict_types=1);
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$c=new mysqli('127.0.0.1','root','','',33316);
$db='swanstar_reward_batch_test_'.date('Ymd_His').'_'.getmypid();
$c->query("CREATE DATABASE `$db` CHARACTER SET utf8mb4"); $c->select_db($db);
$schema=[
 'users'=>'id INT PRIMARY KEY,unique_user_id VARCHAR(32),country VARCHAR(100),timezone VARCHAR(100),is_banned INT DEFAULT 0,gold_coins DECIMAL(20,2)',
 'user_coins'=>'user_id INT PRIMARY KEY,gold_coins DECIMAL(20,2),diamond_coins DECIMAL(20,2),updated_at DATETIME',
 'rooms'=>'id INT PRIMARY KEY,creator_id INT,host_user_id INT',
 'room_weekly_reward_log'=>'id INT AUTO_INCREMENT PRIMARY KEY,room_id INT,user_id INT,week_start DATE,level_reached INT DEFAULT 1,reward_type VARCHAR(50),reward_amount DECIMAL(20,2),created_at DATETIME,UNIQUE KEY(room_id,week_start,reward_type)',
 'room_weekly_reward_cancels'=>'room_id INT,week_start DATE,is_active INT',
 'play_iap_orders'=>'user_id INT,status VARCHAR(30)',
 'incident_reconciliation_adjustments'=>'target_user_id INT,entry_type VARCHAR(40)',
 'gift_transactions'=>'room_id INT,gift_price DECIMAL(20,2),quantity INT,created_at DATETIME',
 'lucky_gift_share_ledger'=>'room_id INT,hit_value DECIMAL(20,2),created_at DATETIME',
 'coin_transactions'=>'id INT AUTO_INCREMENT PRIMARY KEY,sender_id INT,receiver_id INT,gold_coins_sent DECIMAL(20,2),diamond_coins_received DECIMAL(20,2),transaction_type VARCHAR(50),room_id INT,description TEXT,created_at DATETIME',
 'admin_messages'=>'id INT AUTO_INCREMENT PRIMARY KEY,message_type VARCHAR(50),title VARCHAR(255),content TEXT,message TEXT,image_path TEXT,country VARCHAR(100),is_global INT,target_type VARCHAR(50),target_user_id INT,metadata LONGTEXT,created_at DATETIME',
 'user_messages'=>'id INT AUTO_INCREMENT PRIMARY KEY,user_id INT,message_id INT,is_read INT,created_at DATETIME',
];
foreach($schema as $t=>$cols) $c->query("CREATE TABLE `$t` ($cols) ENGINE=InnoDB");
$c->query("INSERT INTO users VALUES (111,'001','Pakistan','',0,1000),(222,'B2','Bangladesh','',0,1000),(333,'Q3','India','Asia/Kolkata',0,1000)");
$c->query('INSERT INTO user_coins VALUES (111,1000,123.45,NOW()),(222,1000,123.45,NOW()),(333,1000,123.45,NOW())');
$c->query('INSERT INTO rooms VALUES (1,111,NULL),(2,222,NULL),(3,333,NULL)');
$c->query("INSERT INTO room_weekly_reward_log (room_id,user_id,week_start,reward_type,reward_amount) VALUES (1,111,'2026-11-30','owner_10pct',30),(2,222,'2026-11-30','owner_10pct',40),(2,222,'2026-11-23','owner_10pct',15),(3,333,'2026-11-30','owner_10pct',95)");
$c->query("INSERT INTO gift_transactions VALUES (1,500,1,'2026-11-30 10:00:00'),(2,500,1,'2026-11-30 10:00:00'),(2,100,1,'2026-11-23 10:00:00'),(3,800,1,'2026-11-30 10:00:00')");
$c->query("INSERT INTO lucky_gift_share_ledger VALUES (3,200,'2026-11-30 10:00:00')");
$sql=file_get_contents(__DIR__.'/../sql/weekly_room_reward_correction_batch.sql');
$users="CREATE TEMPORARY TABLE rr_users(user_id INT,display_id VARCHAR(32),country VARCHAR(100),timezone VARCHAR(100),room_id INT,gross DECIMAL(20,2),offsets DECIMAL(20,2),amount DECIMAL(20,2)); INSERT INTO rr_users VALUES (111,'001','Pakistan','',1,20,0,20),(222,'B2','Bangladesh','',2,10,5,5),(333,'Q3','India','Asia/Kolkata',3,5,0,5);\n";
$weeks="CREATE TEMPORARY TABLE rr_weeks(settlement_id INT,user_id INT,room_id INT,week_start DATE,original DECIMAL(20,2),expected DECIMAL(20,2),delta DECIMAL(20,2),normal DECIMAL(20,2),lucky DECIMAL(20,2),start_utc DATETIME,end_utc DATETIME); INSERT INTO rr_weeks VALUES (1,111,1,'2026-11-30',30,50,20,500,0,'2026-11-29 19:00:00','2026-12-06 19:00:00'),(2,222,2,'2026-11-30',40,50,10,500,0,'2026-11-29 18:00:00','2026-12-06 18:00:00'),(3,222,2,'2026-11-23',15,10,-5,100,0,'2026-11-22 18:00:00','2026-11-29 18:00:00'),(4,333,3,'2026-11-30',95,100,5,800,200,'2026-11-29 18:30:00','2026-12-06 18:30:00');\n";
$sql=preg_replace('/CREATE TEMPORARY TABLE rr_users AS.*?\) p;/s',$users,$sql,1);
$sql=preg_replace('/CREATE TEMPORARY TABLE rr_weeks AS.*?\) p;/s',$weeks,$sql,1);
$sql=str_replace(['__USER_COUNT__','__WEEK_COUNT__','__TOTAL__'],['3','4','30'],$sql);
$checks=0;
function check_batch(bool $ok,string $why):void {global $checks;if(!$ok)throw new RuntimeException($why);$checks++;}
function scalar_batch(string $q):string {return (string)$GLOBALS['c']->query($q)->fetch_row()[0];}
function run_batch(string $sql):array {
 global $db;$t=new mysqli('127.0.0.1','root','',$db,33316);$out=[];
 try {$t->multi_query($sql);do{if($r=$t->store_result()){$out[]=$r->fetch_all(MYSQLI_ASSOC);$r->free();}}while($t->more_results()&&$t->next_result());}
 finally{$t->close();}return $out;
}
// If the inbox write fails, no recipient must retain a credit or a correction ledger.
$broken=str_replace('INSERT INTO admin_messages',"SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='simulated inbox failure'; INSERT INTO admin_messages",$sql);
try{run_batch($broken);throw new RuntimeException('Expected failure');}catch(mysqli_sql_exception $e){check_batch(str_contains($e->getMessage(),'simulated inbox failure'),'Inbox failure reached');}
check_batch(scalar_batch('SELECT SUM(gold_coins) FROM user_coins')==='3000.00','All wallet credits rolled back');
check_batch(scalar_batch("SELECT COUNT(*) FROM room_weekly_reward_log WHERE reward_type='owner_10pct_correction_20261207'")==='0','Correction history rolled back');
$c->query("UPDATE users SET unique_user_id='changed' WHERE id=111");
try{run_batch($sql);throw new RuntimeException('Identity change accepted');}catch(mysqli_sql_exception $e){check_batch(str_contains($e->getMessage(),'rr_guard'),'Changed identity blocked');}
$c->query("UPDATE users SET unique_user_id='001' WHERE id=111");
run_batch($sql);
foreach([111=>1020,222=>1005,333=>1005] as $id=>$gold){
 check_batch(scalar_batch("SELECT gold_coins FROM user_coins WHERE user_id=$id")==="$gold.00",'Exact net credited');
 check_batch(scalar_batch("SELECT gold_coins FROM users WHERE id=$id")==="$gold.00",'Mirror synchronized');
 check_batch(scalar_batch("SELECT diamond_coins FROM user_coins WHERE user_id=$id")==='123.45','Diamonds preserved');
 check_batch(scalar_batch("SELECT COUNT(*) FROM user_messages WHERE user_id=$id")==='1','One inbox recipient');
}
check_batch(scalar_batch("SELECT SUM(reward_amount) FROM room_weekly_reward_log WHERE reward_type='owner_10pct_correction_20261207'")==='30.00','Positive and negative weekly deltas reconcile');
check_batch(scalar_batch('SELECT SUM(gold_coins_sent) FROM coin_transactions')==='30.00','Wallet audit equals net credits');
check_batch(scalar_batch("SELECT COUNT(*) FROM admin_messages WHERE is_global=0 AND target_type='user' AND content LIKE '%6 December 2026 are now cleared%'")==='3','Private cleared-period notices recorded');
run_batch($sql);
check_batch(scalar_batch('SELECT SUM(gold_coins) FROM user_coins')==='3030.00','Retry adds zero coins');
check_batch(scalar_batch('SELECT COUNT(*) FROM admin_messages')==='3','Retry adds no notices');
check_batch(scalar_batch('SELECT COUNT(*) FROM coin_transactions')==='3','Retry adds no audits');
echo "Passed $checks correction batch transaction checks; fixture $db\n";
