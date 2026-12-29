<?php
require_once __DIR__ . '/../public/incident_earnings_helper.php';
function same($actual, $expected): void {
    if ($actual !== $expected) { throw new RuntimeException(var_export([$actual, $expected], true)); }
}
same(incident_amount_subtract('1000000000000000000000.01', '0.02'), '999999999999999999999.99');
same(incident_amount_subtract('1', '2.50'), '0.00');
same(incident_amount_subtract('010.50', '10.50'), '0.00');
$source = ['type'=>'gift','id'=>10,'aid'=>9,'uid'=>2,'sender'=>1,'at'=>'2026-11-25 12:00:00','amount'=>'100'];
$proof = ['amount'=>'80.25','sources'=>[$source]];
$data = ['joins'=>[9=>[2=>'2026-11-24 00:00:00']], 'gift'=>[10=>[
    'sender_id'=>1,'receiver_id'=>2,'amount'=>'100.00','created_at'=>$source['at']]]];
same(incident_earnings_remaining($proof,$data,[9]), '80.25');
same(incident_earnings_remaining($proof,$data,[8]), '0.00');
same(incident_earnings_remaining($proof,$data,[9],'2026-11-26 00:00:00'), '0.00');
$data['joins'][9][3] = '2026-11-01 00:00:00';
same(incident_earnings_remaining($proof,$data,[9]), '80.25');
$proof['sources'][] = array_merge($source,['id'=>11,'amount'=>'20']);
same(incident_earnings_remaining($proof,$data,[9]), '60.25');
$data['gift'][10]['amount'] = '99.00';
same(incident_earnings_remaining($proof,$data,[9]), '0.00');
$proof = ['amount'=>'15.75','sources'=>[['type'=>'settlement','id'=>280,'aid'=>9,'uid'=>2,'at'=>$source['at'],'amount'=>'100']]];
$data['settlement'][280] = ['agency_id'=>9,'receiver_id'=>2,'amount'=>'100','created_at'=>$source['at']];
same(incident_earnings_remaining($proof,$data,[9]),'15.75');
unset($data['settlement'][280]);
same(incident_earnings_remaining($proof,$data,[9]),'0.00');
echo "11 incident earnings checks passed\n";
