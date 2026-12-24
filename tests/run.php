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
    public $props = ['Kind'=>2, 'Target'=>10, 'Calendar'=>12, 'Enabled'=>false, 'AwayTemp'=>16.0, 'AwayMode'=>3];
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
