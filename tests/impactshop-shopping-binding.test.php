<?php
/** Synthetic SQL boundary fixtures, using real capture/transaction and migration entrypoints. No MySQL. */
define('ABSPATH', __DIR__ . '/'); define('ARRAY_A', 'ARRAY_A');
$options = ['sharity_points_impactshop_schema'=>'2026-10-29-simple1', 'sharity_points_impactshop_producer_enabled'=>'1',
    'sharity_points_legacy_consumer_enabled'=>'0','sharity_points_impactshop_cutover_utc'=>'2026-10-29 00:00:00'];
function get_option($k,$d=false) { return $GLOBALS['options'][$k] ?? $d; }
function update_option($k,$v,...$args) { $GLOBALS['options'][$k]=$v; return true; }
function add_option($k,$v,...$args) { if(isset($GLOBALS['options'][$k])) return false; $GLOBALS['options'][$k]=$v; return true; }
function delete_option($k) { unset($GLOBALS['options'][$k]); }
function wp_json_encode($v) { return json_encode($v); }
function add_action(...$a) {} function add_filter(...$a) {}
$checks=0;
function check($ok,$message) { $GLOBALS['checks']++; if(!$ok) throw new RuntimeException($message); }
require __DIR__.'/../wp-content/mu-plugins/sharity-points-money.php';
require __DIR__.'/../wp-content/mu-plugins/sharity-points-impactshop-attribution.php';
require __DIR__.'/../wp-content/mu-plugins/sharity-points-ledger-sync.php';
require __DIR__.'/../wp-content/mu-plugins/sharity-points-impactshop-manager.php';
require __DIR__.'/../wp-content/mu-plugins/impactshop-sharity-affiliate-runtime.php';
$source=file_get_contents(__DIR__.'/../wp-content/mu-plugins/sharity-points.php');
eval(substr($source,strpos($source,'function sharity_points_migrate_impactshop(')));
class BindingFixtureDb {
    public $prefix='fixture_', $last_error='', $reconnect_retries=5, $roots=[], $events=[], $intents=[], $alters=[], $failAlter=false;
    public $columns=['impactshop_point_settlements'=>['root_id','subject_digest','awarded_points','reversed_points','forgiven_points','version','needs_reconciliation'],
        'impactshop_point_changes'=>['root_id','logical_id','payload_digest','event_json','actual_delta','run_id','resolution_digest','outcome_json']];
    public $types=['impactshop_subject_digest'=>['Type'=>'binary(32)','Null'=>'YES'], 'type'=>['Type'=>"enum('purchase','purchase_reversal')",'Null'=>'NO']];
    public function prepare($q,...$a) { return ['q'=>$q,'a'=>$a]; }
    public function get_charset_collate() { return ''; }
    public function get_var($s) {
        $q=is_array($s)?$s['q']:$s; $a=is_array($s)?$s['a']:[];
        if($q==='SELECT CONNECTION_ID()') return '42';
        if(str_contains($q,'SELECT ENGINE')) return 'InnoDB';
        if(str_contains($q,'SELECT pseudo_id')) return 'abcdefgh1234';
        if(str_contains($q,'SHOW INDEX')) return 'uniq_impactshop_subject';
        if(str_contains($q,'SHOW COLUMNS')) return 'impactshop_subject_digest';
        if(str_contains($q,'SELECT root_id')) return $this->events[$a[0]]['root_id'] ?? null;
        throw new RuntimeException('Unhandled scalar fixture query: '.$q);
    }
    public function get_row($s,...$rest) {
        $q=is_array($s)?$s['q']:$s; $a=is_array($s)?$s['a']:[];
        if(str_contains($q,'SHOW COLUMNS')) {
            $name=$a[0]??''; if($name==='' && preg_match("/LIKE '([^']+)'/",$q,$m)) $name=$m[1];
            return isset($this->types[$name])?['Field'=>$name]+$this->types[$name]:null;
        }
        if(str_contains($q,'FROM fixture_impactshop_affiliate_intents')) return $this->intents[$a[0]] ?? null;
        if(str_contains($q,'FROM fixture_impactshop_point_settlements')) return $this->roots[$a[0]] ?? null;
        if(str_contains($q,'WHERE id=')) return $this->events[$a[0]] ?? null;
        if(str_contains($q,'FROM fixture_impactshop_point_changes')) {
            foreach($this->events as $id=>$e) if($e['logical_id']===$a[0] && $e['payload_digest']===$a[1]) return ['id'=>$id,'status'=>$e['status']];
            return null;
        }
        throw new RuntimeException('Unhandled row fixture query: '.$q);
    }
    public function get_col($q) {
        foreach($this->columns as $table=>$columns) if(str_contains($q,$table)) return $columns;
        return [];
    }
    public function get_results($q,...$rest) { return [['Column_name'=>'logical_id','Non_unique'=>0],['Column_name'=>'payload_digest','Non_unique'=>0]]; }
    public function query($s) {
        $q=is_array($s)?$s['q']:$s; $a=is_array($s)?$s['a']:[];
        if(str_starts_with($q,'ALTER TABLE')) {
            $this->alters[]=$q;
            if($this->failAlter) return false;
            foreach(['attribution_binding_json'=> 'text','provider_scope_ref'=>'varchar(96)','request_payload_hash'=>'char(64)'] as $name=>$type) {
                if(str_contains($q,'ADD COLUMN '.$name.' ')) $this->types[$name]=['Type'=>$type,'Null'=>'YES'];
            }
            return 1;
        }
        if(str_contains($q,'INSERT INTO fixture_impactshop_point_settlements')) {
            if(!isset($this->roots[$a[0]])) $this->roots[$a[0]]=['root_id'=>$a[0],'provider'=>$a[1],'namespace'=>$a[2],
                'subject_hex'=>$a[3]?:null,'subject_digest'=>$a[3]?:null,'original_purchase_at'=>$a[4]?:null,'merchant'=>$a[5],
                'attribution_binding_json'=>($a[7]??'')===''?null:$a[7],'state'=>'pending','version'=>0,'awarded_points'=>0];
            return 1;
        }
        if(str_contains($q,"SET state='manual'")) { $this->roots[$a[0]]['state']='manual'; return 1; }
        if(str_contains($q,'INSERT INTO fixture_impactshop_point_changes')) {
            foreach($this->events as $e) if($e['logical_id']===$a[1] && $e['payload_digest']===$a[2]) return 1;
            $id=count($this->events)+1; $this->events[$id]=['id'=>$id,'root_id'=>$a[0],'logical_id'=>$a[1],'payload_digest'=>$a[2],'event_json'=>$a[3],'status'=>'queued']; return 1;
        }
        return 1; // CREATE/transaction/session statements have no fixture side effects.
    }
}
$wpdb=new BindingFixtureDb();
check(sharity_points_migrate_impactshop()['success'],'old existing points schema migrates');
check(count($wpdb->alters)===1 && str_contains($wpdb->alters[0],'ADD COLUMN attribution_binding_json TEXT NULL'),'real ALTER required for existing table');
check(get_option('sharity_points_impactshop_binding_schema')==='1','verified points binding readiness');
check(get_option('sharity_points_impactshop_schema')==='2026-10-29-simple1','old schema marker retained');
check(sharity_points_migrate_impactshop()['success'] && count($wpdb->alters)===1,'second points migration idempotent');
check(impactshop_shopping_purchase_migrate(),'old affiliate schema migrates both columns');
check(count($wpdb->alters)===3,'affiliate migration alters missing columns');
check(impactshop_shopping_purchase_migrate() && count($wpdb->alters)===3,'affiliate rerun idempotent');
unset($wpdb->types['provider_scope_ref']);
check(impactshop_shopping_purchase_migrate() && count($wpdb->alters)===4,'partial affiliate migration completes only missing column');
$wpdb->types['provider_scope_ref']['Type']='varchar(32)';
check(!impactshop_shopping_purchase_migrate() && get_option('impactshop_sharity_affiliate_binding_schema')==='0','wrong affiliate type fails readiness');
$wpdb->types['provider_scope_ref']=['Type'=>'varchar(96)','Null'=>'YES'];
check(impactshop_shopping_purchase_migrate(),'affiliate recovers after actual type corrected');
$wpdb->types['attribution_binding_json']['Null']='NO';
check(!sharity_points_migrate_impactshop()['success'] && !sharity_points_impactshop_binding_ready(),'nonnullable points binding rejected');
unset($wpdb->types['attribution_binding_json']); $wpdb->failAlter=true;
check(!sharity_points_migrate_impactshop()['success'] && !sharity_points_impactshop_binding_ready(),'failed ALTER cannot assert readiness');
$wpdb->failAlter=false;
check(sharity_points_migrate_impactshop()['success'],'incomplete points migration recovers');
$token='sat1_'.str_repeat('A',43); $digest=hash('sha256','hmac-sha256:'.str_repeat('b',64));
$intent=['subject_ref'=>'hmac-sha256:'.str_repeat('b',64),'provider_key'=>'dognet','partner_key'=>'shop',
    'status'=>'redirected','delete_after'=>gmdate('Y-m-d H:i:s',time()+3600),'provider_scope_ref'=>'channel',
    'provider_program_ref'=>'dognet:shop','ngo_ref'=>'ngo-one','authority_snapshot_ref'=>'snapshot-one'];
$wpdb->intents[hash('sha256',$token)]=$intent;
$input=['authority'=>true,'provider'=>'dognet','namespace'=>'impactshop:dognet:channel','purchase_id'=>'order',
    'event_id'=>'sale','revision'=>'A','merchant'=>'shop','original_purchase_at'=>'2026-10-29T10:00:00Z',
    'kind'=>'award','donation_amount_huf'=>'100','authority_ref'=>'fixture-authority','provider_token'=>$token];
$prepared=sharity_points_impactshop_prepare($input); $rootId=$prepared['event']['root_id'];
$r=sharity_points_impactshop_capture($input); check($r['success'],'real capture stores first root'); $eventId=$r['event_id'];
$original=$wpdb->roots[$rootId]['attribution_binding_json']; $bound=json_decode($original,true);
check($bound===['v'=>1,'provider'=>'dognet','scopeRef'=>'channel','programRef'=>'dognet:shop','merchant'=>'shop',
    'ngoRef'=>'ngo-one','subjectDigest'=>$digest,'tokenDigest'=>hash('sha256',$token),'snapshotRef'=>'snapshot-one'],'canonical full first receipt');
check(strlen($original)<=2048 && !str_contains($original,$token),'bounded metadata contains no raw bearer');
check(!str_contains($wpdb->events[$eventId]['event_json'],'ngoRef'),'binding is root metadata only');
check(sharity_points_impactshop_decide($wpdb->roots[$rootId],$prepared['event'],0)['delta']===100,'unchanged economics');
// Simulate the already-applied event; real manager duplicate path must have no award.
$wpdb->events[$eventId]['status']='applied'; $wpdb->roots[$rootId]['state']='awarded'; $wpdb->roots[$rootId]['awarded_points']=100;
$wpdb->intents=[];
$after=sharity_points_impactshop_prepare($input);
check($after['event']['subject_digest']===null && $after['binding']===null,'cleanup removes transient evidence');
check($after['event']['payload_digest']===$prepared['event']['payload_digest'],'cleanup never changes economic digest');
check(sharity_points_impactshop_capture($input)['event_id']===$eventId && count($wpdb->events)===1,'cleanup reimport remains same event');
check((new Sharity_Impactshop_Points_Manager())->apply_impactshop_event($eventId,str_repeat('a',32))['duplicate'],'real consumer duplicate has no new point movement');
check($wpdb->roots[$rootId]['attribution_binding_json']===$original && $wpdb->roots[$rootId]['state']==='awarded','cleanup preserves original receipt and state');
$refund=$input; $refund['kind']='refund'; $refund['event_id']='refund'; $refund['donation_amount_huf']='';
check(sharity_points_impactshop_capture($refund)['success'],'refund captured after correlation cleanup');
$refundDecision=sharity_points_impactshop_decide($wpdb->roots[$rootId],sharity_points_impactshop_prepare($refund)['event'],20);
check($refundDecision['delta']===-20 && $refundDecision['forgiven']===80,'cleanup refund uses original bound root and unchanged capped reversal');
foreach(['ngo_ref'=>'ngo-two','provider_program_ref'=>'program-two','authority_snapshot_ref'=>'snapshot-two',
    'provider_scope_ref'=>'other-channel','subject_ref'=>'hmac-sha256:'.str_repeat('c',64)] as $field=>$value) {
    $wpdb->roots[$rootId]['state']='awarded'; $wpdb->intents[hash('sha256',$token)]=array_replace($intent,[$field=>$value]);
    check(sharity_points_impactshop_capture($input)['success'] && $wpdb->roots[$rootId]['state']==='manual','conflicting '.$field.' manual');
    check($wpdb->roots[$rootId]['attribution_binding_json']===$original,'conflict cannot overwrite '.$field);
}
$wpdb->intents=[]; $wpdb->roots[$rootId]['state']='awarded'; $changed=$input; $changed['provider_token']='sat1_'.str_repeat('B',43);
check(sharity_points_impactshop_capture($changed)['success'] && $wpdb->roots[$rootId]['state']==='manual','different bearer after cleanup manual');
check(sharity_points_impactshop_capture($input)['event_id']===$eventId && $wpdb->roots[$rootId]['state']==='manual','cleanup reimport cannot clear existing manual conflict');
$badScope=$input; $badScope['namespace']='impactshop:dognet:wrong-channel'; $badScope['event_id']='scope-mismatch';
$wpdb->intents[hash('sha256',$token)]=$intent;
check(sharity_points_impactshop_capture($badScope)['success'],'scope-mismatch evidence retained');
$badRoot=sharity_points_impactshop_prepare($badScope)['event']['root_id'];
check($wpdb->roots[$badRoot]['state']==='manual','first capture cross-channel binding manual');
$options['sharity_points_impactshop_binding_schema']='0';
check(sharity_points_impactshop_capture($input)['error']==='binding_schema_unavailable','scoped capture cannot discard binding during incomplete migration');
$options['sharity_points_impactshop_binding_schema']='1';
$wpdb->intents[hash('sha256',$token)]['provider_program_ref']=str_repeat('x',161);
check(sharity_points_impactshop_prepare($input)['event']['subject_digest']===null,'malformed scoped receipt cannot award identity-only');
$wpdb->roots[$rootId]['attribution_binding_json']=null; $wpdb->roots[$rootId]['state']='awarded'; $wpdb->intents[hash('sha256',$token)]=$intent;
check(sharity_points_impactshop_capture($input)['success'] && $wpdb->roots[$rootId]['attribution_binding_json']===null,'historical null root never backfilled');
$options['sharity_points_impactshop_binding_schema']='0'; $options['impactshop_sharity_affiliate_binding_schema']='0';
$legacy=$input; $legacy['purchase_id']='legacy-order'; $legacy['event_id']='legacy-sale';
$wpdb->intents[hash('sha256',$token)]['provider_scope_ref']=null;
check(sharity_points_impactshop_capture($legacy)['success'],'old markers preserve legacy capture');
$firstScoped=$input; $firstScoped['purchase_id']='first-scoped'; $firstScoped['event_id']='first-scoped-sale';
$wpdb->intents[hash('sha256',$token)]=$intent;
$beforeRoots=count($wpdb->roots); $beforeEvents=count($wpdb->events);
check(sharity_points_impactshop_capture($firstScoped)['error']==='binding_schema_unavailable','both markers off cannot hide existing scoped intent');
$options['sharity_points_impactshop_binding_schema']='1';
check(sharity_points_impactshop_capture($firstScoped)['error']==='binding_schema_unavailable','affiliate migration reset cannot create subject-only first root');
check(count($wpdb->roots)===$beforeRoots && count($wpdb->events)===$beforeEvents,'partial rollout writes no root or economic event');
$wpdb->intents[hash('sha256',$token)]['provider_scope_ref']=null;
$legacy['purchase_id']='partial-legacy'; $legacy['event_id']='partial-legacy-sale';
check(sharity_points_impactshop_capture($legacy)['success'],'affiliate marker off still permits actual null-scope legacy intent');
$legacyRoot=sharity_points_impactshop_prepare($legacy)['event']['root_id'];
check($wpdb->roots[$legacyRoot]['attribution_binding_json']===null,'fixture mirrors SQL NULLIF for missing binding');
check($wpdb->reconnect_retries===5,'real transaction manager restores connection guard');
function wp_salt($scheme) { return str_repeat('fixture', 8); }
function is_ssl() { return true; }
function wp_validate_redirect($url, $fallback) { return $url; }
function remove_query_arg($keys, $url) { return explode('?', $url, 2)[0]; }
function nocache_headers() {}
function wp_die($message, $title, $args) { throw new RuntimeException(strip_tags($message), $args['response']); }
require __DIR__.'/../wp-content/mu-plugins/impactshop-ngo-selector.php';
$wpdb = new class {
    public $last_error = '', $prefix = 'fixture_';
    public function prepare($format, $id) { return [$format, $id]; }
    public function get_results($query) {
        return ($query[1] ?? '') === '101' ? [['sharity_ngo_id'=>'101','slug'=>'confirmed-ngo']] : [];
    }
};
$_SERVER['REQUEST_URI'] = '/go/fixture-shop?d1=999';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET['d1'] = '999';
check(!impactshop_dognet_verified_choice_enabled('fixture-shop'), 'Dognet choice default off');
$options['impactshop_dognet_verified_ngo_shops'] = ['fixture-shop'];
check(impactshop_dognet_verified_choice_enabled('fixture-shop') && !impactshop_dognet_verified_choice_enabled('other-shop'), 'reviewed shop switch only');
$body = '101.'.(time()+60).'.'.str_repeat('c',32);
$signature = hash_hmac('sha256', "dognet-ngo-choice-v1\0".$body, wp_salt('auth'));
$_COOKIE['__Host-sharity-shop-ngo'] = $body.'.'.$signature;
check(impactshop_ngo_selector_dognet_choice()['id'] === '101', 'active signed choice wins over raw d1');
$_COOKIE['__Host-sharity-shop-ngo'] = '102'.substr($_COOKIE['__Host-sharity-shop-ngo'], 3);
try {
    impactshop_ngo_selector_dognet_choice();
    check(false, 'tampered choice rejected');
} catch (RuntimeException $e) {
    check($e->getCode() === 503, 'tampered cookie or raw d1 cannot bypass selector');
}
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['sharity_chosen_ngo'=>'101','sharity_choice_token'=>str_repeat('b',64)];
try {
    impactshop_ngo_selector_dognet_choice();
    check(false, 'unauthorized POST rejected');
} catch (RuntimeException $e) {
    check($e->getCode() === 400, 'POST must match the chooser CSRF cookie');
}
// Guest click fixtures exercise both callbacks without a network or an affiliate request.
function wp_parse_url($url) { return parse_url($url); }
function remove_action(...$args) {}
function get_rest_url($site, $route, $scheme) { return $GLOBALS['guest_fixture_base'] . $route; }
class WP_REST_Request {
    public function __construct(private string $choice, private array $headers, private array $query = []) {}
    public string $route;
    public function get_method() { return 'GET'; }
    public function get_route() { return $this->route; }
    public function get_url_params() { return ['choice' => $this->choice, 'ngoId' => $this->choice]; }
    public function get_query_params() { return $this->query; }
    public function get_body() { return ''; }
    public function get_header($key) { return $this->headers[$key] ?? null; }
}
class WP_REST_Response {
    public function __construct(public $data, public $status, public $headers) {}
}
class GuestFixtureDb extends BindingFixtureDb {
    public $types = ['request_payload_hash' => ['Type'=>'char(64)', 'Null'=>'YES'],
        'provider_scope_ref' => ['Type'=>'varchar(96)', 'Null'=>'YES']];
    public $dbReads = 0, $attempts = 0, $validIndex = true;
    public $ngos = [
        '101' => [['sharity_ngo_id' => '101', 'name' => 'Szintetikus Híd Alapítvány']],
        '102' => [['sharity_ngo_id' => '102', 'name' => 'Szintetikus Híd Egyesület']],
    ];
    public $dbh = null;
    public function get_results($q, ...$rest) {
        if (is_array($q) && str_contains($q['q'], 'SELECT sharity_ngo_id, name FROM fixture_sharity_ngo_catalog')
            && str_contains($q['q'], 'sharity_ngo_id=%s AND is_active=1 LIMIT 2')) {
            $this->dbReads++;
            $this->last_error = '';
            return $this->ngos[$q['a'][0]] ?? [];
        }
        if (!str_contains($q, "SHOW INDEX FROM fixture_impactshop_affiliate_intents WHERE Key_name='request_key_hash'")) {
            throw new RuntimeException('Unexpected fixture index query');
        }
        return [['Column_name'=>'request_key_hash', 'Non_unique'=>$this->validIndex ? '0' : '1', 'Sub_part'=>null]];
    }
    public function get_row($s, ...$rest) {
        $this->last_error = '';
        return parent::get_row($s, ...$rest);
    }

}
require __DIR__.'/../wp-content/mu-plugins/impactshop-sharity-guest-link.php';
$wpdb = new GuestFixtureDb();
$guest_fixture_base = 'https://app.sharity.hu/wp-json/';
$guestOption = 'impactshop_sharity_guest_visionexpress_v1';
$options['impactshop_sharity_affiliate_runtime_enabled'] = '1';
$options['impactshop_sharity_affiliate_binding_schema'] = '1';
$_SERVER['REQUEST_METHOD'] = 'GET';
$pilotStartedAt = time() - 10;
$fixtureReview = [
    'dognetBase' => 'https://go.dognet.com/?cid=223&chid=26081&refid=origin_fixture',
    'revision' => 'synthetic-review-1',
    'pilotId' => sprintf('%08x', $pilotStartedAt) . str_repeat('a', 24),
    'startedAt' => $pilotStartedAt,
    'expiresAt' => time() + 3600,
];
$_SERVER['HTTP_HOST'] = 'app.sharity.hu';
$_COOKIE = [];
$guestRoute = '/sharity/v1/shopping/guest-visionexpress/';
$dispatchGuest = static function (string $callback, WP_REST_Request $request, ?string $raw = null) use ($guestRoute) {
    $urlParam = $request->get_url_params()['choice'];
    $phase = $callback === 'complete' ? 'continue' : $callback;
    $request->route = $guestRoute . $phase . '/' . $urlParam;
    $_SERVER['REQUEST_URI'] = $raw ?? '/wp-json' . $request->route;
    ImpactShop_Sharity_Guest_Link::restrictGuestRequest();
    return ImpactShop_Sharity_Guest_Link::$callback($request);
};
$readOffer = static fn($id, array $query = []) => $dispatchGuest('offer', new WP_REST_Request($id, [], $query));
check($readOffer('101')->status === 204 && $wpdb->dbReads === 0, 'guest offer and issuer default OFF');
$options[$guestOption] = $fixtureReview['dognetBase'];
check($readOffer('101')->status === 204 && $wpdb->dbReads === 0, 'raw unreviewed config remains OFF');
$options[$guestOption] = $fixtureReview;
check($readOffer('101')->status === 204 && $wpdb->dbReads === 0, 'issuer does not generate a missing WordPress auth key');
define('AUTH_KEY', str_repeat('synthetic-key-', 4));
define('AUTH_SALT', str_repeat('synthetic-salt-', 4));
$issued = $readOffer('101');
$link = $issued->data['issuedUrl'] ?? null;
check(is_string($link) && str_starts_with($link, $guest_fixture_base.'sharity/v1/shopping/guest-visionexpress/start/')
    && strpos($link, '?') === false, 'issuer returns opaque canonical pretty HTTPS path');
check($issued->status === 200 && $issued->headers === ['Cache-Control'=>'private, no-store','Referrer-Policy'=>'no-referrer']
    && array_keys($issued->data) === ['ngoId','ngoName','merchantDomain','issuedUrl','expiresAt']
    && $issued->data['ngoId'] === '101' && $issued->data['ngoName'] === 'Szintetikus Híd Alapítvány'
    && $issued->data['merchantDomain'] === 'www.visionexpress.hu'
    && strtotime($issued->data['expiresAt']) <= time() + 900, 'only the exact offer schema is available without a click');
foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $name) {
    $_SERVER[$name] = '';
    check($readOffer('101')->status === 200, 'an empty Apache auth wrapper preserves anonymous offer: ' . $name);
    $_SERVER[$name] = 'Bearer synthetic-only';
    check($readOffer('101')->status === 204, 'nonempty raw authorization is rejected: ' . $name);
    unset($_SERVER[$name]);
}
check($dispatchGuest('offer', new WP_REST_Request('101', ['authorization' => '']))->status === 200,
    'an empty normalized authorization header remains anonymous');
check($dispatchGuest('offer', new WP_REST_Request('101', ['authorization' => 'Bearer synthetic-only']))->status === 204,
    'actual normalized authorization is rejected');
check($dispatchGuest('offer', new WP_REST_Request('101', ['x-wp-nonce' => 'synthetic-only']))->status === 204,
    'a WordPress nonce never qualifies as a guest request');
$expectedRoute = $guestRoute . 'offer/101';
$_SERVER['QUERY_STRING'] = 'rest_route=' . rawurlencode($expectedRoute);
check($readOffer('101', ['rest_route' => $expectedRoute])->status === 200,
    'the same-route internal Apache rewrite is accepted with a queryless browser URI');
check($dispatchGuest('offer', new WP_REST_Request('101', [], ['rest_route' => $expectedRoute]),
    '/wp-json' . $expectedRoute . '?rest_route=' . $expectedRoute)->status === 204,
    'an explicit browser query may not impersonate an internal rewrite');
$_SERVER['QUERY_STRING'] .= '&from=other';
check($readOffer('101', ['rest_route' => $expectedRoute])->status === 204, 'additional raw query data are rejected');
unset($_SERVER['QUERY_STRING']);
$_SERVER['HTTP_HOST'] = 'stage.example.test';
check($readOffer('101')->status === 204, 'foreign host is rejected');
$_SERVER['HTTP_HOST'] = 'app.sharity.hu';
foreach (['impactshop_pseudo_id', 'impact_pseudo_id', 'impact_pseudo', '__Host-impactshop_owner'] as $cookie) {
    $_COOKIE = [$cookie => 'fictitious'];
    check($readOffer('101')->status === 204, 'presence of a pseudo or owner cookie closes the guest route');
}
$_COOKIE = [];
check(ImpactShop_Sharity_Guest_Link::readOnlyQuery('SELECT option_value FROM test_options') !== ''
    && ImpactShop_Sharity_Guest_Link::readOnlyQuery("UPDATE test_options SET option_value='new'") === ''
    && ImpactShop_Sharity_Guest_Link::readOnlyQuery('CREATE TABLE other_table(id INT)') === '',
    'the request-local WP query filter admits reads and blocks boot writes');
$other = $readOffer('102');
check($other->status === 200 && $other->data['ngoId'] === '102' && $other->data['ngoName'] === 'Szintetikus Híd Egyesület'
    && $other->data['issuedUrl'] !== $link && $wpdb->attempts === 0, 'similar names resolve by exact ID and changing selection mints no intent');
$options[$guestOption]['expiresAt'] = time() + 45;
$short = $readOffer('101');
check($short->status === 200 && strtotime($short->data['expiresAt']) === $options[$guestOption]['expiresAt'],
    'link lifetime does not exceed partner review');
$options[$guestOption] = $fixtureReview;
$token = basename($link);
$activated = ['sec-fetch-mode'=>'navigate','sec-fetch-dest'=>'document','sec-fetch-user'=>'?1'];
$make = static fn($token, $headers = null, $query = []) => new WP_REST_Request($token, $headers ?? $activated, $query);
$checkSilent = static function ($response, string $message) {
    check($response->status === 204 && $response->data === null && !isset($response->headers['Location'])
        && $response->headers['Cache-Control'] === 'private, no-store', $message);
};
$_SERVER['REQUEST_METHOD'] = 'HEAD';
$reads = $wpdb->dbReads;
$checkSilent($readOffer('101'), 'offer HEAD is read-only and discloses no href');
$_SERVER['REQUEST_METHOD'] = 'GET';
$checkSilent($readOffer('101', ['ngoId'=>'102']), 'offer rejects even a conflicting duplicate NGO parameter');
check($wpdb->dbReads === $reads && $wpdb->attempts === 0, 'invalid offer requests do not reach the catalog');
$checkSilent($readOffer('0101'), 'noncanonical NGO ID rejected');
$checkSilent($readOffer('999'), 'unavailable NGO has no href');
foreach ([
    ['expiresAt' => time() - 1],
    ['startedAt' => $pilotStartedAt + 1],
    ['expiresAt' => $pilotStartedAt + 172801],
    ['revision' => ''],
    ['dognetBase' => str_replace('26081', '999', $fixtureReview['dognetBase'])],
    ['merchant' => 'https://other.invalid'],
] as $changedReview) {
    $options[$guestOption] = $changedReview + $fixtureReview;
    $checkSilent($readOffer('101'), 'rejected review does not release an href');
    $checkSilent($dispatchGuest('start', $make($token)), 'rejected review also closes a minted link');
}
$options[$guestOption] = $fixtureReview;
$reads = $wpdb->dbReads;
foreach (['start', 'complete'] as $callback) {
    $checkSilent($dispatchGuest($callback, $make($token, [])), 'passive GET is silent on '.$callback);
    foreach (['purpose', 'sec-purpose', 'x-purpose', 'x-http-method-override'] as $header) {
        $checkSilent($dispatchGuest($callback, $make($token, $activated + [$header=>'present'])), 'hinted request is silent on '.$callback);
    }
    $_SERVER['REQUEST_METHOD'] = 'HEAD';
    $checkSilent($dispatchGuest($callback, $make($token)), 'raw HEAD is silent despite effective GET');
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['QUERY_STRING'] = 'd1=injected';
    $checkSilent($dispatchGuest($callback, $make($token)), 'raw query override is silent');
    unset($_SERVER['QUERY_STRING']);
    $checkSilent($dispatchGuest($callback, $make($token, null, ['refid'=>'injected'])), 'REST query override is silent');
}
check($wpdb->dbReads === $reads && $wpdb->attempts === 0, 'passive requests do not touch the guest database path');
$changed = ($token[10] === 'A' ? 'B' : 'A');
$checkSilent($dispatchGuest('start', $make(substr_replace($token, $changed, 10, 1))), 'tampered source token');
$checkSilent($dispatchGuest('complete', $make($token)), 'direct continuation with a source token');
$guest_fixture_base = 'https://other-fixture.test/wp-json/';
$checkSilent($dispatchGuest('start', $make($token)), 'cross-instance source token');
$guest_fixture_base = 'https://app.sharity.hu/wp-json/';
$options[$guestOption]['dognetBase'] = str_replace('origin_fixture', 'other_fixture', $fixtureReview['dognetBase']);
$checkSilent($dispatchGuest('start', $make($token)), 'configured refid drift invalidates issued link');
$options[$guestOption] = $fixtureReview;
$options[$guestOption]['revision'] = 'synthetic-review-2';
$checkSilent($dispatchGuest('start', $make($token)), 'review revision change invalidates already issued links');
$options[$guestOption] = $fixtureReview;
$start = $dispatchGuest('start', $make($token));
check($start->status === 303 && str_starts_with($start->headers['Location'], dirname($link, 2).'/continue/')
    && $start->headers['Referrer-Policy'] === 'no-referrer' && $wpdb->attempts === 0, 'first click only redirects internally');
$handoff = basename($start->headers['Location']);
$checkSilent($dispatchGuest('start', $make($handoff)), 'handoff cannot be reissued as a source link');
$checkSilent($dispatchGuest('complete', $make($handoff, [])), 'handoff preview is silent');
unset($options[$guestOption]);
$checkSilent($dispatchGuest('complete', $make($handoff)), 'switch OFF cancels an outstanding handoff');
$options[$guestOption] = $fixtureReview;
$options[$guestOption]['revision'] = 'synthetic-review-2';
$checkSilent($dispatchGuest('complete', $make($handoff)), 'revision rotation also revokes outstanding handoff');
$options[$guestOption] = $fixtureReview;
$options[$guestOption]['expiresAt'] = time() - 1;
$checkSilent($dispatchGuest('complete', $make($handoff)), 'stale review cannot redeem a prior handoff');
$options[$guestOption] = $fixtureReview;
$wpdb->validIndex = false;
check($dispatchGuest('complete', $make($handoff))->status === 503 && $wpdb->attempts === 0, 'missing unique key prevents a write');
$wpdb->validIndex = true;
$failed = $dispatchGuest('complete', $make($handoff));
check($failed->status === 503 && !isset($failed->headers['Location']) && count($wpdb->intents) === 0,
    'no redirect without a native primary connection');
// No clock waiting: mint an already expired synthetic choice using the fixture's real seal.
$guestReflection = new ReflectionClass(ImpactShop_Sharity_Guest_Link::class);
$key = $guestReflection->getMethod('key')->invoke(null, $guestReflection->getMethod('baseUrl')->invoke(null));
$review = $guestReflection->getMethod('review')->invoke(null);
$expired = $guestReflection->getMethod('seal')->invoke(null, [
    'ngo'=>'101','binding'=>$guestReflection->getMethod('fingerprint')->invoke(null,$review),'until'=>time()-1,
    'nonce'=>str_repeat('a',32),'pilot'=>$fixtureReview['pilotId'],
], 'continue', $key);
$checkSilent($dispatchGuest('complete', $make($expired)), 'expired handoff is silent');

// Buy uses the same navigation gate and issues a continue token only after a click.
$readBuy = static fn($id, $headers = null, $query = []) => $dispatchGuest('buy', $make($id, $headers, $query));
$reads = $wpdb->dbReads;
$checkSilent($readBuy('101', []), 'buy passive GET is silent');
foreach (['purpose', 'sec-purpose', 'x-purpose', 'x-http-method-override', 'x-wp-nonce'] as $header) {
    $checkSilent($readBuy('101', $activated + [$header => 'present']), 'buy rejects ' . $header);
}
$checkSilent($readBuy('101', array_replace($activated, ['sec-fetch-dest' => 'empty'])), 'buy rejects a non-document destination');
$checkSilent($readBuy('101', $activated + ['authorization' => 'Bearer synthetic-only']), 'buy excludes authenticated headers');
$_SERVER['REQUEST_METHOD'] = 'HEAD';
$checkSilent($readBuy('101'), 'buy HEAD is silent despite effective GET');
$_SERVER['REQUEST_METHOD'] = 'GET';
$checkSilent($readBuy('101', null, ['ngoId' => '102']), 'buy rejects a query-selected NGO');
$checkSilent($dispatchGuest('buy', $make('101'), '/wp-json' . $guestRoute . 'buy/101?rest_route=test'),
    'buy rejects client query on the raw URI');
$checkSilent($readBuy('0101'), 'buy rejects a noncanonical numeric ID');
$_COOKIE['impactshop_pseudo_id'] = 'synthetic-only';
$checkSilent($readBuy('101'), 'buy keeps the guest cookie boundary');
$_COOKIE = [];
unset($options[$guestOption]);
$checkSilent($readBuy('101'), 'buy without a review is silent');
$options[$guestOption] = ['expiresAt' => time() - 1] + $fixtureReview;
$checkSilent($readBuy('101'), 'buy with an expired review is silent');
check($wpdb->dbReads === $reads && count($wpdb->intents) === 0, 'buy closed gates do not reach the catalog or create an intent');

$options[$guestOption] = $fixtureReview;
$checkSilent($readBuy('999'), 'buy rejects an unavailable organization');
$guest_fixture_base = 'https://other-fixture.test/wp-json/';
$checkSilent($readBuy('101'), 'buy closes on a different canonical base');
$guest_fixture_base = 'https://app.sharity.hu/wp-json/';
$buyRoute = $guestRoute . 'buy/102';
$_SERVER['QUERY_STRING'] = 'rest_route=' . rawurlencode($buyRoute);
$buy = $readBuy('102', null, ['rest_route' => $buyRoute]);
unset($_SERVER['QUERY_STRING']);
check($buy->status === 303 && str_starts_with($buy->headers['Location'], 'https://app.sharity.hu/wp-json' . $guestRoute . 'continue/')
    && $buy->headers['Cache-Control'] === 'private, no-store' && $buy->headers['Referrer-Policy'] === 'no-referrer'
    && count($wpdb->intents) === 0, 'buy prepares only a first-party continue URL through the supported internal rewrite');
$buyToken = basename($buy->headers['Location']);
$open = $guestReflection->getMethod('open');
$buyChoice = $open->invoke(null, $buyToken, 'continue', $key);
check(($buyChoice['ngo'] ?? null) === '102' && $buyChoice['pilot'] === $fixtureReview['pilotId']
    && $buyChoice['binding'] === $guestReflection->getMethod('fingerprint')->invoke(null, $review)
    && $buyChoice['until'] <= time() + 60 && $open->invoke(null, $buyToken, 'start', $key) === null,
    'buy binds the exact choice and current pilot to one short continue-phase capability');
$options[$guestOption]['expiresAt'] = time() + 30;
$shortBuy = $readBuy('102');
$shortChoice = $open->invoke(null, basename($shortBuy->headers['Location']), 'continue', $key);
check($shortBuy->status === 303 && $shortChoice['until'] === $options[$guestOption]['expiresAt']
    && $shortChoice['nonce'] !== $buyChoice['nonce'], 'buy deadline respects the review and each new click gets its own nonce');
$options[$guestOption] = $fixtureReview;
$checkSilent($dispatchGuest('complete', $make($buyToken, [])), 'buy continuation preview is silent');
$options[$guestOption]['revision'] = 'synthetic-review-2';
$checkSilent($dispatchGuest('complete', $make($buyToken)), 'review revision still revokes a buy continuation');
$options[$guestOption] = $fixtureReview;
$failedBuy = $dispatchGuest('complete', $make($buyToken));
check($failedBuy->status === 503 && !isset($failedBuy->headers['Location']) && count($wpdb->intents) === 0,
    'buy continuation cannot redirect without native commit');

// Read-only compatibility fixture for the unchanged finance resolver. The native
// integration probe checks the actual ledger row and the SAT1 generated by WordPress.
$params = ['d1' => 'sat1_fixture_only'];
$row = ['ngo_ref'=>'101','provider_scope_ref'=>'26081','provider_token_hash'=>hash('sha256', $params['d1']),
    'partner_key'=>'visionexpress','status'=>'redirected','redirected_at'=>gmdate('Y-m-d H:i:s')];
require __DIR__.'/../wp-content/mu-plugins/impactshop-partner-finance.php';
class GuestFinanceResult extends mysqli_result {
    public function __construct(private ?array $row) {}
    public function fetch_assoc(): ?array { return $this->row; }
}
class GuestFinanceStatement extends mysqli_stmt {
    private array $params = [];
    public function __construct(private array $row) {}
    public function bind_param(string $types, mixed &...$vars): bool {
        $this->params = $vars;
        return $types === 'ss';
    }
    public function execute(?array $params = null): bool { return $params === null; }
    public function get_result(): mysqli_result {
        return new GuestFinanceResult($this->params === [$this->row['provider_token_hash'], $this->row['partner_key']] ? $this->row : null);
    }
}
class GuestFinanceRead extends mysqli {
    public function __construct(private array $row) {}
    public function prepare(string $query): mysqli_stmt {
        if ($query !== "SELECT ngo_ref,provider_scope_ref,status,redirected_at FROM fixture_impactshop_affiliate_intents WHERE provider_token_hash=? AND provider_key='dognet' AND partner_key=? FOR UPDATE") {
            throw new RuntimeException('Unexpected finance fixture query');
        }
        return new GuestFinanceStatement($this->row);
    }
}
$resolve = new ReflectionMethod(ImpactShop_Partner_Finance::class, 'resolve_attribution');
$rule = ['source_kind'=>'dognet_intent','provider_scope_ref'=>'26081'];
$line = ['attribution'=>['provider_token_hash'=>hash('sha256', $params['d1']),'provider_scope_ref'=>'26081']];
$statement = ['partner_id'=>'visionexpress'];
$attribution = $resolve->invoke(null, new GuestFinanceRead($row), 'fixture_', $rule, $statement, $line, null);
check($attribution['ngo_id'] === '101' && $attribution['binding']['provider_scope_ref'] === '26081', 'finance resolver reads original NGO from SAT1 hash');
$wrongScope = $row;
$wrongScope['provider_scope_ref'] = 'another_scope';
$attribution = $resolve->invoke(null, new GuestFinanceRead($wrongScope), 'fixture_', $rule, $statement, $line, null);
check($attribution['ngo_id'] === null, 'finance resolver fails closed on a different persisted channel');
$raw = ['attribution'=>['provider_token_hash'=>hash('sha256', 'foreign-synthetic-token'),'provider_scope_ref'=>'26081']];
$attribution = $resolve->invoke(null, new GuestFinanceRead($row), 'fixture_', $rule, $statement, $raw, null);
check($attribution['ngo_id'] === null, 'finance resolver cannot use a different token');

echo "Shopping binding fixtures: {$checks} passed (synthetic SQL boundary, no MySQL)\n";
