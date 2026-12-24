<?php

require_once __DIR__ . '/Weekly.php';

class Heizkoerper extends IPSModule
{
    use HeatingWeekly;

    public function Create()
    {
        parent::Create();
        $this->registerSchedules();
        $this->RegisterPropertyInteger('Target', 0);
        $this->RegisterPropertyInteger('Kind', 2);
        $this->RegisterPropertyInteger('Calendar', 0);
        $this->RegisterPropertyInteger('AwayMode', 3);
        $this->RegisterPropertyFloat('AwayTemp', 16.0);
        $this->RegisterPropertyBoolean('Enabled', false);
        $this->RegisterAttributeString('State', '{}');
        $this->RegisterVariableBoolean('Manual', 'Urlaub manuell', '~Switch', 1);
        $this->EnableAction('Manual');
        $this->RegisterVariableBoolean('Away', 'Urlaub angefordert', '', 2);
        $this->RegisterVariableString('Info', 'Meldung', '', 3);
        $this->RegisterTimer('Check', 0, 'HKST_Sync($_IPS["TARGET"]);');
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();
        $this->RegisterMessage(0, IPS_KERNELMESSAGE);
        foreach ($this->GetReferenceList() as $id) {
            $this->UnregisterMessage($id, VM_UPDATE);
            $this->UnregisterReference($id);
        }
        foreach (['Target', 'Calendar'] as $key) {
            $id = $this->ReadPropertyInteger($key);
            if ($id > 0 && IPS_VariableExists($id)) {
                $this->RegisterReference($id);
                if ($key === 'Calendar') {
                    $this->RegisterMessage($id, VM_UPDATE);
                }
            }
        }
        $this->SetTimerInterval('Check', 60000);
        if (IPS_GetKernelRunlevel() === KR_READY) {
            $this->Sync();
        }
    }

    public function MessageSink($TimeStamp, $SenderID, $Message, $Data)
    {
        if (($Message === IPS_KERNELMESSAGE && $Data[0] === KR_READY)
            || ($Message === VM_UPDATE && $SenderID === $this->ReadPropertyInteger('Calendar'))) {
            $this->Sync();
        }
    }

    public function RequestAction($Ident, $Value)
    {
        if ($Ident !== 'Manual' || !is_bool($Value)) {
            throw new InvalidArgumentException('Ungültige Aktion');
        }
        $this->SetValue('Manual', $Value);
        $this->Sync();
    }

    public function Sync(): bool
    {
        return $this->process(null);
    }

    public function Plan(float $Value): bool
    {
        return $this->process($Value);
    }

    private function process(?float $input): bool
    {
        $lock = 'HKST_' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($lock, 5000)) {
            $this->LogMessage('Zeitüberschreitung bei Heizungsanforderung', KL_ERROR);
            return false;
        }
        try {
            $this->control($input);
            $this->SetStatus(102);
            return true;
        } catch (Throwable $e) {
            $this->SetValue('Info', $e->getMessage());
            $this->SetStatus(201);
            return false;
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }

    private function checked(float $value, int $kind)
    {
        if ($kind === 1 && in_array($value, [0.0, 1.0, 2.0, 3.0, 4.0], true)) {
            return (int) $value;
        }
        if ($kind === 2 && is_finite($value) && $value >= 5 && $value <= 35) {
            return $value;
        }
        throw new InvalidArgumentException('Ungültiger Wert für Betriebsart oder Temperatur');
    }

    private function control(?float $input): void
    {
        $target = $this->ReadPropertyInteger('Target');
        $kind = $this->ReadPropertyInteger('Kind');
        $calendar = $this->ReadPropertyInteger('Calendar');
        $enabled = $this->ReadPropertyBoolean('Enabled');
        $state = json_decode($this->ReadAttributeString('State'), true, 512, JSON_THROW_ON_ERROR);
        $key = "$target/$kind";
        if (($state['key'] ?? '') !== $key) {
            if ($state['active'] ?? false) {
                throw new RuntimeException('Zuerst bisheriges Ziel ' . $state['key'] . ' einstellen und Urlaub beenden');
            }
            $state = ['key' => $key, 'active' => false];
        }
        if (!IPS_VariableExists($target) || IPS_GetParent($target) === $this->InstanceID) {
            throw new RuntimeException('Bitte externe Gerätevariable auswählen');
        }
        $v = IPS_GetVariable($target);
        if ($v['VariableType'] !== $kind || ($v['VariableCustomAction'] ?: $v['VariableAction']) <= 1) {
            throw new RuntimeException('Variablentyp oder Geräteaktion passt nicht');
        }
        $scheduled = $this->ReadPropertyBoolean('UseNormal');
        if ($scheduled && $input !== null) {
            throw new RuntimeException('Interner Normalplan aktiv, externe Planaktion entfernen');
        }
        if ($input !== null) {
            $input = $this->checked($input, $kind);
            if ($enabled) {
                $state['normal'] = $input;
                $state['pending'] = true;
            } else {
                $state['preview'] = $input;
            }
        }
        if ($calendar !== 0 && (!IPS_VariableExists($calendar) || IPS_GetParent($calendar) === $this->InstanceID
            || IPS_GetVariable($calendar)['VariableType'] !== 0)) {
            $this->save($state);
            throw new RuntimeException('Ungültige Abwesenheitsvariable');
        }
        $away = $this->GetValue('Manual') || ($calendar !== 0 && GetValue($calendar));
        $this->SetValue('Away', $away);
        $now = new DateTimeImmutable();
        $holiday = $away && $this->ReadPropertyBoolean('UseHoliday');
        $override = $holiday ? $this->scheduleValue('Holiday', $kind, $now)
            : $this->checked($kind === 1 ? $this->ReadPropertyInteger('AwayMode') : $this->ReadPropertyFloat('AwayTemp'), $kind);
        // Beim Verlassen des Urlaubs den Normalplan für genau diesen Zeitpunkt auswerten.
        $normal = $scheduled && !$away ? $this->scheduleValue('Normal', $kind, $now) : null;
        $label = $away ? ($holiday ? 'Urlaubsplan' : 'Urlaub') : ($scheduled ? 'Normalplan' : 'Externer Plan');
        if (!$enabled) {
            unset($state['pending'], $state['scheduled']);
            $this->save($state);
            $preview = $away ? $override : ($normal ?? $state['preview'] ?? '–');
            $this->SetValue('Info', "Testbetrieb, kein Versand. $label $preview" . ($state['active'] ? ' (Rückkehr offen)' : ''));
            return;
        }
        unset($state['preview']);
        if (!$scheduled) {
            unset($state['scheduled']);
        } elseif ($normal !== null) {
            $state['normal'] = $normal;
            $state['pending'] = empty($state['scheduled']) || ($state['sent'] ?? null) != $normal;
            $state['scheduled'] = true;
        }
        if ($away && !$scheduled && !$state['active'] && !isset($state['normal'])) {
            $state['normal'] = $this->checked(GetValue($target), $kind);
        }
        $send = $away ? (!$state['active'] || $state['sent'] != $override)
                      : ($state['active'] || ($state['pending'] ?? false));
        if ($send) {
            $value = $away ? $override : $this->checked($state['normal'], $kind);
            $this->save($state);
            if (!RequestAction($target, $value)) {
                throw new RuntimeException('Geräteaktion fehlgeschlagen, erneuter Versuch folgt');
            }
            $state['active'] = $away;
            $state['sent'] = $value;
        }
        unset($state['pending']);
        $this->save($state);
        $this->SetValue('Info', $label . ' ' . ($away ? $override : ($state['normal'] ?? '–')));
    }

    private function save(array $state): void
    {
        $this->WriteAttributeString('State', json_encode($state, JSON_THROW_ON_ERROR));
    }
}
