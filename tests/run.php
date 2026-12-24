<?php
// Kleine Symcon-Simulation. Keine Kommunikation mit Geräten.
const VM_UPDATE = 1, IPS_KERNELMESSAGE = 2, KR_READY = 10103;
$values = [10 => 21.5, 11 => 1, 12 => false];
$commands = [];
$fail = false;
function IPS_VariableExists($id) { return isset($GLOBALS['values'][$id]); }
function IPS_GetParent($id) { return 200; }
function IPS_GetVariable($id) {
    return ['VariableType'=>[10=>2,11=>1,12=>0][$id], 'VariableAction'=>200, 'VariableCustomAction'=>0];
}
function GetValue($id) { return $GLOBALS['values'][$id]; }
function RequestAction($id, $value) {
    if ($GLOBALS['fail']) return false;
    $GLOBALS['commands'][] = [$id, $value];
    $GLOBALS['values'][$id] = $value;
    return true;
}
function IPS_SemaphoreEnter($name, $timeout) { return true; }
function IPS_SemaphoreLeave($name) {}
class IPSModule {
    public $InstanceID = 100;
    public $props = ['Kind'=>2, 'Target'=>10, 'Calendar'=>12, 'UseNormal'=>false, 'UseHoliday'=>false, 'Enabled'=>false, 'AwayTemp'=>16.0, 'AwayMode'=>3];
    public $vars = ['Manual'=>false];
    public $state = '{}';
    function ReadPropertyInteger($k) { return $this->props[$k]; }
    function ReadPropertyBoolean($k) { return $this->props[$k]; }
    function ReadPropertyFloat($k) { return $this->props[$k]; }
    function ReadAttributeString($k) { return $this->state; }
    function WriteAttributeString($k, $v) { $this->state = $v; }
    function SetValue($k, $v) { $this->vars[$k] = $v; }
    function GetValue($k) { return $this->vars[$k]; }
    function SetStatus($code) {}
}
require __DIR__.'/../Heizkoerper/module.php';
function check($ok, $what) {
    if (!$ok) throw new Exception($what);
    echo "OK $what\n";
}
$m = new Heizkoerper();
check($m->Plan(19) && !$commands, 'Testbetrieb');
$m->props['Enabled'] = true;
$values[12] = true;
$m->MessageSink(0,12,VM_UPDATE,[]);
check($commands === [[10,16.0]], 'Kalenderstart');
$values[12] = false;
check($m->Sync() && end($commands) === [10,21.5], 'Kein Testwert als Rückkehrwert');
check($m->Plan(22) && end($commands) === [10,22.0], 'Normalbetrieb');
$m->RequestAction('Manual', true);
$values[12] = true;
$m->RequestAction('Manual', false);
check($m->Plan(18) && $m->Plan(20.5) && count($commands) === 4, 'Kalender und manuell, Plan gesperrt');
$n = new Heizkoerper();
$n->props = $m->props;
$n->state = $m->state;
$n->MessageSink(0,0,IPS_KERNELMESSAGE,[KR_READY]);
check(count($commands) === 4, 'Neustart ohne Doppelversand');
$values[12] = false;
$fail = true;
check(!$n->Sync(), 'Gerätefehler');
$fail = false;
check($n->Sync() && end($commands) === [10,20.5], 'Wiederholung mit letztem Plan');
check(!$n->Plan(45) && !$n->Plan(NAN), 'Wertebereich');
$n->props['Target'] = 11;
check(!$n->Sync(), 'Falscher Variablentyp');
$n->props['Kind'] = 1;
check(!$n->Plan(1.5) && $n->Plan(1) && end($commands) === [11,1], 'KNX Integer');
$n->RequestAction('Manual',true);
check($n->Plan(2) && end($commands) === [11,3], 'KNX Nacht');
$n->props['Target'] = 10;
check(!$n->Sync(), 'Zielwechsel gesperrt');
$n->props['Target'] = 11;
$n->RequestAction('Manual',false);
check(end($commands) === [11,2], 'KNX Rückkehr');

$events = [];
$ids = [];
function IPS_GetObjectIDByIdent($ident, $parent) { return $GLOBALS['ids'][$ident] ?? false; }
function IPS_CreateEvent($type) {
    $id = 500 + count($GLOBALS['events']);
    $GLOBALS['events'][$id] = ['EventType'=>$type];
    return $id;
}
function IPS_SetParent($id,$parent) { return $parent === 100; }
function IPS_SetName($id,$name) { return true; }
function IPS_SetIdent($id,$ident) { $GLOBALS['ids'][$ident] = $id; return true; }
function IPS_SetEventScheduleAction($id,$action,$name,$color,$script) {
    return $script === 'HKST_Sync($_IPS["TARGET"]);';
}
function IPS_SetEventScheduleGroup($id,$day,$mask) {
    $GLOBALS['events'][$id]['ScheduleGroups'][$day] = ['Days'=>$mask,'Points'=>[]];
    return true;
}
function IPS_SetEventScheduleGroupPoint($id,$day,$point,$h,$m,$s,$action) {
    $GLOBALS['events'][$id]['ScheduleGroups'][$day]['Points'][$point] =
        ['ActionID'=>$action,'Start'=>['Hour'=>$h,'Minute'=>$m,'Second'=>$s]];
    return true;
}
function IPS_SetEventActive($id,$active) { $GLOBALS['events'][$id]['EventActive']=$active; return true; }
function IPS_EventExists($id) { return isset($GLOBALS['events'][$id]); }
function IPS_GetEvent($id) { return $GLOBALS['events'][$id]; }
$t = new Heizkoerper();
$t->props += ['NormalDayTemp'=>22.5,'NormalNightTemp'=>18.0,'HolidayDayTemp'=>17.5,'HolidayNightTemp'=>15.5,
    'NormalDayMode'=>1,'NormalNightMode'=>3,'HolidayDayMode'=>2,'HolidayNightMode'=>3];
$t->props['UseNormal'] = $t->props['UseHoliday'] = true;
$commands = [];
check(!$t->Sync() && !$commands, 'Fehlender Plan');
$t->CreatePlans();
$t->CreatePlans();
check(count($events) === 2 && count($events[500]['ScheduleGroups']) === 7, 'Einmalige Anlage beider Pläne');
$phase = new ReflectionMethod(Heizkoerper::class, 'phase');
$phase->setAccessible(true);
$week = $events[500]['ScheduleGroups'];
check($phase->invoke(null,$week,0,21599) === 'Night' && $phase->invoke(null,$week,0,21600) === 'Day', 'Schaltgrenze');
check($phase->invoke(null,$week,6,21600) === 'Night', 'Wochenende');
check($phase->invoke(null,[$week[6]],0,60) === 'Night', 'Wochenwechsel');
check($phase->invoke(null,[$week[0]],0,0) === 'Night', 'Mitternacht');
function constantPlan($id,$action) {
    IPS_SetEventScheduleGroup($id,0,127);
    $GLOBALS['events'][$id]['ScheduleGroups'] = [$GLOBALS['events'][$id]['ScheduleGroups'][0]];
    IPS_SetEventScheduleGroupPoint($id,0,0,0,0,0,$action);
}
constantPlan(500,1);
constantPlan(501,2);
$custom = $events;
$t->CreatePlans();
check($events === $custom, 'Bestehende Planänderungen bleiben erhalten');
check($t->Sync() && !$commands && str_contains($t->vars['Info'],'22.5'), 'Vorschau Normalplan');
$t->props['Enabled'] = true;
check($t->Sync() && $t->Sync() && $commands === [[10,22.5]], 'Normalplan ohne Doppelversand');
check(!$t->Plan(27) && count($commands) === 1, 'Keine konkurrierenden Planquellen');
$values[12] = true;
check($t->Sync() && end($commands) === [10,15.5], 'Laufenden Urlaubsplan direkt übernehmen');
constantPlan(500,2);
constantPlan(501,1);
check($t->Sync() && end($commands) === [10,17.5], 'Urlaubsplan wechselt auf Tag');
$values[12] = false;
check($t->Sync() && end($commands) === [10,18.0], 'Rückkehr zur aktuellen Normalphase');
$events[500]['EventActive'] = false;
check(!$t->Sync() && count($commands) === 4, 'Deaktivierter Plan versendet nichts');
$t->props['UseNormal'] = false;
$t->props['Target'] = 11;
$t->props['Kind'] = 1;
$t->Plan(1);
$t->RequestAction('Manual', true);
check($t->Plan(3) && end($commands) === [11,2], 'Externer KNX-Plan und interner Urlaub');
$t->RequestAction('Manual', false);
check(end($commands) === [11,3], 'Rückkehr zur externen KNX-Anforderung');
