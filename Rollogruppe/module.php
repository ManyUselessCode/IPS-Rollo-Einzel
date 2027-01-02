<?php

declare(strict_types=1);

/**
 * Eine Instanz fährt mehrere Rollos (Rollocontroller) mit gemeinsamen Wippen und zeigt
 * ihre Fahrt auf den LEDs dieser Wippen. Sperre und Lüftungsposition kennt jedes Rollo selbst.
 */
class Rollogruppe extends IPSModule
{
    private const ROLLO_MODUL = '{538C45A0-C09E-4F99-9973-D83E1C99C26B}'; // Rollocontroller

    // Werte der Variable "Fahrt" des Rollocontrollers
    private const FAHRT_AUF = 0;
    private const FAHRT_AB = 2;

    // Farben der MDT-LEDs (DPT 5)
    private const LED_GRUEN = 3;
    private const LED_BLAU = 4;

    private const BEFEHL_NAME = ['auf' => 'Auf', 'ab' => 'Ab', 'stopp' => 'Stopp', 'lueften' => 'Lüften'];

    private const STATUS_FEHLER = 201;
    private const START_WARTEN_MS = 375000; // nach dem Start: Anstoß von außen abwarten, sonst nach den Instanzen der Gruppe

    private const TASTER_LISTEN = ['MdtWippenKurz', 'MdtWippenLang', 'JungWippenKurz', 'JungWippenLang'];
    private const LED_LISTEN = ['MdtLedsAuf', 'MdtLedsAb', 'JungLedsBlau', 'JungLedsAufGruen', 'JungLedsAbGruen'];

    public function Create()
    {
        parent::Create();

        foreach (array_merge(['Rollos'], self::TASTER_LISTEN, self::LED_LISTEN) as $liste) {
            $this->RegisterPropertyString($liste, '[]');
        }
        $this->RegisterTimer('Start', 0, 'IPS_RequestAction($_IPS[\'TARGET\'], \'StartSchritt\', 0);');
        $this->RegisterVariableString('Grund', 'Grund', '', 1);
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();

        foreach ($this->GetMessageList() as $sender => $nachrichten) {
            foreach ($nachrichten as $nachricht) {
                $this->UnregisterMessage($sender, $nachricht);
            }
        }
        foreach ($this->GetReferenceList() as $referenz) {
            $this->UnregisterReference($referenz);
        }
        $this->RegisterMessage(0, IPS_KERNELMESSAGE);

        if (IPS_GetKernelRunlevel() == KR_READY) {
            $this->Einrichten();
            $this->LedsSetzen(true);
        }
    }

    public function MessageSink($TimeStamp, $SenderID, $Message, $Data)
    {
        if ($Message == IPS_KERNELMESSAGE) {
            if ($Data[0] == KR_READY) {
                $this->Einrichten();
                $this->SetBuffer('StartOffen', '1');
                $this->SetTimerInterval('Start', self::START_WARTEN_MS);
            }
            return;
        }
        if ($Message != VM_UPDATE || $this->GetStatus() != IS_ACTIVE) {
            return;
        }
        // Wippen: jedes Telegramm zählt als Druck
        if ($this->WippeGedrueckt($SenderID, (bool) $Data[0])) {
            return;
        }
        // sonst die Fahrt eines Rollos
        if ($Data[1]) {
            $this->LedsSetzen();
        }
    }

    public function RequestAction($Ident, $Value)
    {
        if ($Ident != 'StartSchritt' && $Ident != 'Startzustand') {
            throw new Exception('Unbekannter Ident: ' . $Ident);
        }
        if ($Ident == 'Startzustand' && $this->GetBuffer('StartOffen') != '1') {
            return; // der Anstoß von außen wirkt einmal je Start
        }
        $this->SetTimerInterval('Start', 0);
        $this->SetBuffer('StartOffen', '');
        $this->LedsSetzen(true);
    }

    private function Einrichten(): void
    {
        IPS_SetHidden($this->GetIDForIdent('Grund'), true);
        if (count($this->Liste('Rollos', 'InstanceID')) == 0) {
            $this->SetStatus(IS_INACTIVE);
            return;
        }
        $fehler = $this->Pruefen();
        if ($fehler != '') {
            $this->LogMessage($fehler, KL_ERROR);
            $this->SetStatus(self::STATUS_FEHLER);
            return;
        }
        foreach ($this->Liste('Rollos', 'InstanceID') as $rollo) {
            $this->RegisterMessage(IPS_GetObjectIDByIdent('Fahrt', $rollo['InstanceID']), VM_UPDATE);
            $this->RegisterReference($rollo['InstanceID']);
        }
        foreach (self::TASTER_LISTEN as $liste) {
            foreach ($this->Liste($liste, 'VariableID') as $wippe) {
                $this->RegisterMessage($wippe['VariableID'], VM_UPDATE);
                $this->RegisterReference($wippe['VariableID']);
            }
        }
        foreach (self::LED_LISTEN as $liste) {
            foreach ($this->Liste($liste, 'InstanceID') as $led) {
                $this->RegisterReference($led['InstanceID']);
            }
        }
        $this->SetStatus(IS_ACTIVE);
    }

    private function Pruefen(): string
    {
        $falsch = [];
        $rollos = IPS_GetInstanceListByModuleID(self::ROLLO_MODUL);
        foreach ($this->Liste('Rollos', 'InstanceID') as $rollo) {
            if (!in_array($rollo['InstanceID'], $rollos, true)) {
                $falsch[] = 'Rollo ' . $rollo['InstanceID'];
            }
        }
        foreach (self::TASTER_LISTEN as $liste) {
            foreach ($this->Liste($liste, 'VariableID') as $wippe) {
                if (!IPS_VariableExists($wippe['VariableID'])) {
                    $falsch[] = 'Wippe ' . $wippe['VariableID'];
                }
            }
        }
        foreach (self::LED_LISTEN as $liste) {
            foreach ($this->Liste($liste, 'InstanceID') as $led) {
                if (!IPS_InstanceExists($led['InstanceID'])) {
                    $falsch[] = 'LED ' . $led['InstanceID'];
                }
            }
        }
        return count($falsch) ? 'Ungültige Einstellungen: ' . implode(', ', $falsch) : '';
    }

    /**
     * MDT oben = aus = auf und unten = an = ab, Jung an = auf und aus = ab.
     * Lang fährt nur nach unten in die Lüftungsposition.
     */
    private function WippeGedrueckt(int $sender, bool $an): bool
    {
        foreach (self::TASTER_LISTEN as $liste) {
            foreach ($this->Liste($liste, 'VariableID') as $wippe) {
                if ($wippe['VariableID'] != $sender) {
                    continue;
                }
                $name = trim((string) ($wippe['Name'] ?? ''));
                if ($name == '') {
                    $name = 'Wippe ' . $sender;
                }
                if (!empty($wippe['Invertiert'])) {
                    $an = !$an;
                }
                $ab = str_starts_with($liste, 'Jung') ? !$an : $an;
                if (str_ends_with($liste, 'Kurz')) {
                    if ($this->Faehrt($ab ? self::FAHRT_AB : self::FAHRT_AUF)) {
                        $this->Ausfuehren('stopp', $name);
                    } else {
                        $this->Ausfuehren($ab ? 'ab' : 'auf', $name);
                    }
                } elseif ($ab) {
                    $this->Ausfuehren('lueften', $name);
                }
                return true;
            }
        }
        return false;
    }

    private function Ausfuehren(string $befehl, string $quelle): void
    {
        $this->SetValue('Grund', self::BEFEHL_NAME[$befehl] . ': ' . $quelle);
        foreach ($this->Liste('Rollos', 'InstanceID') as $rollo) {
            try {
                ROLLOCONTROLLER_Befehl($rollo['InstanceID'], $befehl, $quelle);
            } catch (Throwable $e) {
                // ein Rollo mit Fehler hält die anderen nicht auf
                $this->LogMessage('Rollo ' . $rollo['InstanceID'] . ': ' . $e->getMessage(), KL_ERROR);
            }
            $this->LedsSetzen(); // nach jedem Rollo: Grün, sobald das erste fährt, nicht erst nach dem letzten
        }
    }

    /**
     * Fährt mindestens ein Rollo der Gruppe in diese Richtung?
     */
    private function Faehrt(int $richtung): bool
    {
        foreach ($this->Liste('Rollos', 'InstanceID') as $rollo) {
            $fahrt = @IPS_GetObjectIDByIdent('Fahrt', $rollo['InstanceID']);
            if ($fahrt !== false && GetValue($fahrt) == $richtung) {
                return true;
            }
        }
        return false;
    }

    private function LedsSetzen(bool $alle = false): void
    {
        if ($this->GetStatus() != IS_ACTIVE) {
            return;
        }
        $auf = $this->Faehrt(self::FAHRT_AUF);
        $ab = $this->Faehrt(self::FAHRT_AB);
        $stand = ($auf ? 'auf' : '') . ($ab ? 'ab' : '');
        $vorher = $this->GetBuffer('Leds');
        if (!$alle && $stand === $vorher) {
            return;
        }
        $this->SetBuffer('Leds', $stand);
        $aufVorher = str_starts_with($vorher, 'auf');
        $abVorher = str_ends_with($vorher, 'ab');

        if ($alle || $auf != $aufVorher) {
            foreach ($this->Liste('MdtLedsAuf', 'InstanceID') as $led) {
                @KNX_WriteDPT5($led['InstanceID'], $auf ? self::LED_GRUEN : self::LED_BLAU);
            }
        }
        if ($alle || $ab != $abVorher) {
            foreach ($this->Liste('MdtLedsAb', 'InstanceID') as $led) {
                @KNX_WriteDPT5($led['InstanceID'], $ab ? self::LED_GRUEN : self::LED_BLAU);
            }
        }
        $jung = [
            'JungLedsBlau'     => [!$auf && !$ab, !$aufVorher && !$abVorher],
            'JungLedsAufGruen' => [$auf, $aufVorher],
            'JungLedsAbGruen'  => [$ab, $abVorher]
        ];
        foreach ($jung as $liste => [$soll, $bisher]) {
            if ($alle || $soll != $bisher) {
                foreach ($this->Liste($liste, 'InstanceID') as $led) {
                    @KNX_WriteDPT1($led['InstanceID'], $soll);
                }
            }
        }
    }

    /**
     * Zeilen einer Liste, in denen $feld gewählt ist.
     */
    private function Liste(string $name, string $feld): array
    {
        $zeilen = json_decode($this->ReadPropertyString($name), true) ?: [];
        return array_values(array_filter($zeilen, fn (array $zeile): bool => ($zeile[$feld] ?? 0) > 0));
    }
}
