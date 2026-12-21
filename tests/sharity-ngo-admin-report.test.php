<?php
declare(strict_types=1);

$dir = dirname(__DIR__) . '/wp-content/mu-plugins/sharity-ngo-admin/';
require_once $dir . 'report-evidence.php';
require_once $dir . 'report-indicators.php';

$count = 0;
function check_report(bool $ok, string $test): void
{
    global $count;
    if (!$ok) throw new RuntimeException($test);
    $count++;
}
function rejects_report(callable $run, string $reason): void
{
    try { $run(); }
    catch (InvalidArgumentException|OverflowException $e) {
        check_report($e->getMessage() === $reason, 'wrong rejection: ' . $reason);
        return;
    }
    throw new RuntimeException('missed rejection: ' . $reason);
}

$group = ['ngo'=>'ngo-a', 'program'=>'food', 'period'=>'2026-10', 'observation'=>'lot-a'];
$fact = ['unit'=>'kg', 'confirmed'=>true, 'period'=>'2026-10', 'observation'=>'lot-a'];
$r = $group + ['id'=>'rep', 'revision'=>1, 'facts'=>[
    'rescued'=>['value'=>1200]+$fact, 'delivered'=>['value'=>1080]+$fact,
    'people'=>['value'=>5, 'unit'=>'person']+$fact,
], 'note'=>'PRIVATE-NOTE'];
$scope = $group + ['currency'=>'HUF','fx'=>'same-currency','policy'=>'demo-v1','scope'=>'common'];
$b = $scope + ['revision'=>1,'total'=>1200000,'verified'=>true,'events'=>[]];
foreach (['company'=>300000,'individual'=>180000,'second'=>420000,'own'=>300000] as $id=>$amount) {
    $b['events'][] = $scope + ['id'=>'evt-'.$id, 'revision'=>1,'amount'=>$amount,
        'funder'=>$id,'verified'=>true,'kind'=>'cash'];
}
$calc = static fn(array $r, array $b) => sharity_report_calculate($r, $b, 'demo.delivery', 1);
$approve = static fn(array $r, string $a) => ['active'=>true,'ngo'=>$r['ngo'],'review'=>'clear',
    'audience'=>$a,'digest'=>sharity_report_fingerprint($r,$a)];

$permit = $approve($r, 'public');
$view = sharity_report_release($r,'public',$permit);
check_report($view === ['period'=>'2026-10','delivered_kg'=>1080,'label'=>'Az NGO közlése'], 'private field leak');
check_report(sharity_report_release($r,'company:a',$permit) === null, 'audience');
check_report(sharity_report_release($r,'company:b',$approve($r,'company:a')) === null, 'company cross-read');
foreach ([['active'=>false],['review'=>'pending'],['review'=>'risk'],['ngo'=>'ngo-b'],['digest'=>'old']] as $delta) {
    check_report(sharity_report_release($r,'public',$delta+$permit) === null,'approval binding');
}
check_report($calc($r,$b)['reason']==='missing_receipt','unsupported outcome');
$r['sources'][]=['type'=>'invoice','checked'=>true,'locator'=>'PRIVATE-FILE'];
check_report($calc($r,$b)['allocation']===null,'invoice is not outcome');
$r['sources'][]=$group+['type'=>'recipient_receipt','field'=>'delivered','checked'=>true,'id'=>'receipt',
    'locator'=>'PRIVATE-PAGE','report'=>'rep','report_revision'=>1,'revision'=>1,'value'=>1080,'unit'=>'kg'];
check_report(sharity_report_release($r,'public',$permit)===null,'different excerpt');
$permit=$approve($r,'public');
$view=sharity_report_release($r,'public',$permit);
check_report($view['label']==='Átvétellel egyeztetett adat' && !str_contains(json_encode($view),'PRIVATE'), 'safe extract');
$base=$calc($r,$b);
check_report($base['transfer_rate']===[1080,1200] && $base['checked_receipt']['revision']===1,'rate and source');
check_report($base['allocation']===['shares'=>['company'=>270,'individual'=>162,'own'=>270,'second'=>378],'unassigned'=>0], 'all sources');
check_report($base['finance']['parts']['company']===300000 && $base['finance']['total']===1200000,'finance');
$people=sharity_report_calculate($r,$b,'demo.people',1);
check_report($people['value']===5 && $people['allocation']===null && $people['finance']===$base['finance']
    && $people['reason']==='not_divisible','do not divide people');
$one=$r; unset($one['facts']['delivered'],$one['facts']['rescued']);
check_report(!str_contains(json_encode(sharity_report_excerpt($one,'public')), 'people'),'small group excluded');
rejects_report(fn()=>sharity_report_calculate($r,$b,'demo.delivery',2),'unknown_definition');
$corrected=$r;
$corrected['revision']=2;
$corrected['facts']['delivered']['value']=1020;
check_report($calc($corrected,$b)['reason']==='missing_receipt','stale receipt');
$corrected['sources'][1]=['value'=>1020,'revision'=>2,'report_revision'=>2]+$corrected['sources'][1];
$new=$calc($corrected,$b);
check_report($new['allocation']['shares']['company']===255 && $new['transfer_rate']===[1020,1200],'corrected');
check_report(sharity_report_release($corrected,'public',$permit)===null,'old approval');
$bad=$r; $bad['sources'][1]['value']=1020;
rejects_report(fn()=>$calc($bad,$b),'receipt_conflict');
check_report(sharity_report_release($bad,'public',$permit)===null,'disputed');
foreach (['unit'=>'g','period'=>'2025-11','value'=>-1,'confirmed'=>false,'observation'=>'other'] as $k=>$v) {
    $bad=$r; $bad['facts']['delivered'][$k]=$v;
    rejects_report(fn()=>$calc($bad,$b),'invalid_fact');
}
foreach ([['total'=>null],['total'=>0],['verified'=>false],['total'=>1050000],['currency'=>'EUR'],['period'=>'2026-11']] as $change) {
    $x=$calc($r,$change+$b);
    check_report($x['value']===1080 && $x['finance']===null && $x['allocation']===null && $x['reason']!==null,'invalid basis');
}
$in=$b; $in['events'][0]['kind']='in_kind';
check_report($calc($r,$in)['reason']==='unverified_event','unvalued goods');
$in['events'][0]['valued']=true;
check_report($calc($r,$in)['allocation']===$base['allocation'],'valued goods');
$twice=$b; $twice['events'][]=$b['events'][0];
check_report($calc($r,$twice)===$base,'idempotent event');
$twice['events'][4]['amount']=0;
check_report($calc($r,$twice)['reason']==='event_revision_conflict','event conflict');
$twice['events'][4]['revision']=2;
$reversed=$calc($r,$twice);
check_report($reversed['allocation']['shares']['company']===0 && $reversed['allocation']['unassigned']===270,'reversal');
$twice['events']=array_reverse($twice['events']);
check_report($calc($r,$twice)===$reversed,'late revision');
$twice['events'][0]['funder']='different';
check_report($calc($r,$twice)['reason']==='changed_attribution','immutable attribution');
$job=['report'=>$r,'basis'=>$b,'definition'=>'demo.delivery','version'=>1];
check_report(count(sharity_report_snapshot([$job,$job]))===1,'two campaigns same event');
$other=$job; $other['basis']['scope']='other';
foreach ($other['basis']['events'] as &$ev) $ev['scope']='other';
unset($ev);
rejects_report(fn()=>sharity_report_snapshot([$job,$other]),'duplicate_observation');
$other=json_decode(str_replace('lot-a','lot-b',json_encode($job)),true);
rejects_report(fn()=>sharity_report_snapshot([$job,$other]),'reused_economic_event');
check_report(sharity_report_split(7,3,['b'=>1,'a'=>1])===['shares'=>['a'=>3,'b'=>2],'unassigned'=>2],'tie');
check_report(sharity_report_split(8,4,['a'=>0,'b'=>1])===['shares'=>['a'=>0,'b'=>2],'unassigned'=>6],'zero');
rejects_report(fn()=>sharity_report_split(PHP_INT_MAX,2,['a'=>2]),'quantity_cost_product');
rejects_report(fn()=>sharity_report_split(1,PHP_INT_MAX,['a'=>PHP_INT_MAX,'b'=>1]),'invalid_cost_or_overfunding');
rejects_report(fn()=>sharity_report_split(1.0,2,['a'=>1]),'invalid_basis');
check_report(sharity_report_split(PHP_INT_MAX,1,['a'=>1])['shares']['a']===PHP_INT_MAX,'int boundary');
$vectors=0;
for ($total=1;$total<=12;$total++) for ($a=0;$a<=$total;$a++) for ($b1=0;$b1<=$total-$a;$b1++) {
    for ($m=0;$m<=24;$m++) {
        $split=sharity_report_split($m,$total,['a'=>$a,'b'=>$b1]);
        $amounts=[...array_values($split['shares']),$split['unassigned']];
        if (array_sum($amounts)!==$m || $split!==sharity_report_split($m,$total,['b'=>$b1,'a'=>$a])) {
            throw new RuntimeException('conservation/order');
        }
        foreach ([$a,$b1,$total-$a-$b1] as $i=>$cost) {
            if (abs($amounts[$i]*$total-$m*$cost)>=$total) throw new RuntimeException('rounding bound');
        }
        $vectors++;
    }
}
echo "Report: $count checks, $vectors allocation vectors OK\n";
