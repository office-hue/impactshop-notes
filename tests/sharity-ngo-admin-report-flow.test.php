<?php
declare(strict_types=1);

require __DIR__.'/sharity-ngo-admin-package.test.php';
$count=0;
function check_flow(bool $ok, string $test): void
{
    global $count;
    if (!$ok) throw new RuntimeException($test);
    $count++;
}
function deny_flow(callable $run, string $expected): void
{
    try { $run(); }
    catch (InvalidArgumentException $e) {
        check_flow($e->getMessage()===$expected, 'wrong rejection: '.$expected);
        return;
    }
    throw new RuntimeException('missed rejection: '.$expected);
}

$group=['ngo'=>'sample','program'=>'food','period'=>'2026-10','observation'=>'lot'];
$r=$group+['id'=>'demo','revision'=>1,'note'=>'PRIVATE','facts'=>[
    'delivered'=>['value'=>1080,'period'=>'2026-10','unit'=>'kg','observation'=>'lot','confirmed'=>true],
    'rescued'=>['value'=>1200,'period'=>'2026-10','unit'=>'kg','observation'=>'lot','confirmed'=>true],
]];
$r['sources'][]=$group+['type'=>'recipient_receipt','checked'=>true,'id'=>'receipt','revision'=>1,'field'=>'delivered',
    'report'=>'demo','report_revision'=>1,'unit'=>'kg','value'=>1080,'locator'=>'PRIVATE-PAGE'];
$base=$group+['currency'=>'HUF','scope'=>'common','policy'=>'demo-v1','fx'=>'same-currency'];
$basis=$base+['verified'=>true,'revision'=>1,'total'=>1200000,'events'=>[
    $base+['id'=>'cost','revision'=>1,'amount'=>300000,'funder'=>'alpha','kind'=>'cash','verified'=>true],
]];
$role=static fn(string $role)=>['id'=>'user-'.$role,'active'=>true,'role'=>$role,'ngo'=>'sample'];
$ngo=$role('ngo');
$review=$role('reviewer');
$company=$role('company')+['company'=>'alpha','period'=>'2026-10','program'=>'food','designated'=>true,
    'grant'=>1,'verified_address_revision'=>'first'];
$case=sharity_report_start($r,$ngo,['alpha']);
$step=static function(array $actor,string $action,array $input=[]) use (&$case) {
    $case=sharity_report_step($case,$actor,$case['version'],$action,$input);
};
$publication=static fn(string $audience)=>['audience'=>$audience,
    'reviewed_digest'=>sharity_report_fingerprint($r,$audience)];
$step($ngo,'submit');
check_flow($case['state']==='submitted' && sharity_report_view($case,[])===null,'private submit');
deny_flow(fn()=>sharity_report_step($case,$ngo,1,'withdraw'),'stale_case');
deny_flow(fn()=>$step(['active'=>false]+$ngo,'approve'),'forbidden');
deny_flow(fn()=>$step(['ngo'=>'other']+$ngo,'approve'),'forbidden');
deny_flow(fn()=>$step($role('check'),'screen',['decision'=>'timeout']),'incomplete_check');
$step($role('check'),'screen',['decision'=>'privacy']);
deny_flow(fn()=>$step($ngo,'approve',$publication('public')),'not_ready');
deny_flow(fn()=>$step($ngo,'resolve',['decision'=>'false_alarm']),'forbidden');
check_flow(sharity_report_view($case,$company)===null,'held');
$step($review,'resolve',['decision'=>'false_alarm']);
$step($role('calculator'),'calculate',['basis'=>$basis]);
$calc=sharity_report_view($case,$review)['calculation'];
check_flow($calc['allocation']['shares']['alpha']===270 && $calc['transfer_rate']===[1080,1200],'review calculation');
check_flow($case['history'][3]['calculation_id']===$calc['calculation_id'],'audit');
check_flow(!isset(sharity_report_view($case,$ngo)['history']),'NGO privacy');
deny_flow(fn()=>$step($ngo,'approve',['audience'=>'public','reviewed_digest'=>'old']),'preview_changed');
deny_flow(fn()=>$step($ngo,'approve',$publication('company:other')),'audience');
$step($ngo,'approve',$publication('public'));
check_flow(sharity_report_view($case,[])['delivered_kg']===1080 && sharity_report_view($case,$company)===null,'separate release');
$step($ngo,'approve',$publication('company:alpha'));
$companyView=sharity_report_view($case,$company);
check_flow($companyView['delivered_kg']===1080 && !str_contains(json_encode($companyView),'PRIVATE'),'company view');
$noRole=$company;
unset($noRole['designated']);
check_flow(sharity_report_view($case,$noRole)===null,'missing designation');
foreach ([['active'=>false],['designated'=>false],['company'=>'other'],['period'=>'2025-01'],['program'=>'different']] as $delta) {
    check_flow(sharity_report_view($case,$delta+$company)===null,'authority loss');
}
$step($ngo,'withdraw',['audience'=>'company:alpha']);
$revoked=$case['approvals']['company:alpha'];
check_flow(sharity_report_view($case,$company)===null && sharity_report_view($case,[])!==null,'one withdrawal');
$v2=['revision'=>2]+$r;
$v2['facts']['delivered']['value']=1020;
$step($ngo,'correct',['report'=>$v2]);
check_flow(sharity_report_view($case,[])===null && $case['calculation']===null,'superseded');
$step($ngo,'submit');
$step($role('check'),'screen',['decision'=>'clear']);
$step($role('calculator'),'calculate',['basis'=>$basis]);
check_flow($case['calculation']['reason']==='missing_receipt','old evidence cannot carry over');
deny_flow(fn()=>$step($ngo,'approve',$publication('public')),'preview_changed');
$step($ngo,'approve',['audience'=>'public','reviewed_digest'=>sharity_report_fingerprint($v2,'public')]);
check_flow(sharity_report_view($case,[])===['period'=>'2026-10','delivered_kg'=>1020,'label'=>'Az NGO közlése'],'new public label');
echo "Packaged private case flow: $count checks OK\n";
