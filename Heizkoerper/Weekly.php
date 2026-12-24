<?php

trait HeatingWeekly
{
    private function registerSchedules(): void
    {
        $this->RegisterPropertyBoolean('UseNormal', false);
        $this->RegisterPropertyBoolean('UseHoliday', false);
        foreach (['NormalDay'=>21.0, 'NormalNight'=>18.0, 'HolidayDay'=>17.0, 'HolidayNight'=>16.0] as $name=>$temp) {
            $this->RegisterPropertyFloat($name.'Temp', $temp);
            $this->RegisterPropertyInteger($name.'Mode', $name === 'NormalDay' ? 1 : ($name === 'HolidayDay' ? 2 : 3));
        }
    }

    public function CreatePlans(): void
    {
        $lock = 'HKST_Plans_' . $this->InstanceID;
        if (!IPS_SemaphoreEnter($lock, 5000)) {
            throw new RuntimeException('Wochenpläne werden bereits angelegt');
        }
        try {
            foreach (['Normal'=>'Normalbetrieb', 'Holiday'=>'Urlaub'] as $name=>$caption) {
                $ident = $name.'Schedule';
                if (@IPS_GetObjectIDByIdent($ident, $this->InstanceID)) {
                    continue;
                }
                $id = IPS_CreateEvent(2);
                if (!$id) {
                    throw new RuntimeException('Wochenplan konnte nicht angelegt werden');
                }
                try {
                    $this->requireSuccess(IPS_SetParent($id, $this->InstanceID));
                    $this->requireSuccess(IPS_SetName($id, 'Wochenplan ' . $caption));
                    $script = 'HKST_Sync($_IPS["TARGET"]);';
                    $this->requireSuccess(IPS_SetEventScheduleAction($id, 1, 'Tag', 0xFFA333, $script));
                    $this->requireSuccess(IPS_SetEventScheduleAction($id, 2, 'Nacht', 0x497EC5, $script));
                    for ($day = 0; $day < 7; $day++) {
                        $this->requireSuccess(IPS_SetEventScheduleGroup($id, $day, 1 << $day));
                        $start = $name === 'Holiday' ? 9 : ($day < 5 ? 6 : 8);
                        $end = $name === 'Holiday' ? 18 : 22;
                        foreach ([0, $start, $end] as $point=>$hour) {
                            $this->requireSuccess(IPS_SetEventScheduleGroupPoint($id, $day, $point, $hour, 0, 0, $point === 1 ? 1 : 2));
                        }
                    }
                    $this->requireSuccess(IPS_SetIdent($id, $ident));
                    $this->requireSuccess(IPS_SetEventActive($id, true));
                } catch (Throwable $e) {
                    IPS_DeleteEvent($id);
                    throw $e;
                }
            }
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }

    private function requireSuccess(bool $success): void
    {
        if (!$success) {
            throw new RuntimeException('Fehler beim Einrichten des Wochenplans');
        }
    }

    // Die letzte Schaltung kann am Vortag oder in der Vorwoche liegen.
    private static function phase(array $groups, int $weekday, int $seconds): string
    {
        for ($offset = 0; $offset <= 7; $offset++) {
            $mask = 1 << (($weekday + 7 - $offset) % 7);
            $latest = -1;
            foreach ($groups as $group) {
                if (!($group['Days'] & $mask)) {
                    continue;
                }
                foreach ($group['Points'] as $point) {
                    $start = $point['Start'];
                    $time = $start['Hour'] * 3600 + $start['Minute'] * 60 + $start['Second'];
                    if (($offset || $time <= $seconds) && $time > $latest) {
                        $latest = $time;
                        $action = $point['ActionID'];
                    }
                }
            }
            if ($latest >= 0) {
                return match ($action) {
                    1 => 'Day',
                    2 => 'Night',
                    default => throw new RuntimeException('Nur Wochenplanaktionen 1 und 2 verwenden')
                };
            }
        }
        throw new RuntimeException('Wochenplan enthält keine Schaltpunkte');
    }

    private function scheduleValue(string $name, int $kind, DateTimeImmutable $now)
    {
        $id = @IPS_GetObjectIDByIdent($name.'Schedule', $this->InstanceID);
        if (!$id || !IPS_EventExists($id)) {
            throw new RuntimeException('Bitte zuerst Wochenpläne anlegen');
        }
        $event = IPS_GetEvent($id);
        if ($event['EventType'] !== 2 || !$event['EventActive'] || !empty($event['EventConditions'])) {
            throw new RuntimeException('Wochenplan aktivieren und ohne Zusatzbedingungen betreiben');
        }
        $phase = self::phase($event['ScheduleGroups'], (int)$now->format('N') - 1,
            (int)$now->format('H') * 3600 + (int)$now->format('i') * 60 + (int)$now->format('s'));
        $key = $name.$phase;
        return $this->checked($kind === 1 ? $this->ReadPropertyInteger($key.'Mode') : $this->ReadPropertyFloat($key.'Temp'), $kind);
    }
}
