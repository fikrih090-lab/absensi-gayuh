<?php

namespace Tests\Unit;

use App\Models\Shift;
use App\Models\User;
use PHPUnit\Framework\TestCase;

class MidnightCheckpointEligibilityTest extends TestCase
{
    public function test_noc_division_variations_are_normalized_and_mapped_to_0300_and_0600(): void
    {
        $nocVariations = [
            'NOC',
            'noc',
            '  NOC  ',
            'NOC 1',
            'NOC1',
            'NOC_2',
            'NOC-Operasional',
            'Tim NOC',
            'NOC & Operasional',
        ];

        foreach ($nocVariations as $division) {
            $user = new User(['division' => $division]);

            $this->assertTrue($user->isNocDivision(), "Expected NOC match for [{$division}]");
            $this->assertTrue($user->hasDynamicShiftRotation(), "Expected dynamic shift for [{$division}]");
            $this->assertTrue($user->hasMidnightCheckpoints(), "Expected midnight checkpoints for [{$division}]");
            $this->assertSame([1 => '03:00', 2 => '06:00'], $user->midnightCheckpointTargets());
        }
    }

    public function test_helpdesk_division_variations_are_normalized_and_mapped_to_0400_and_0700(): void
    {
        $helpdeskVariations = [
            'Helpdesk',
            'HelpDesk',
            'helpdesk',
            '  HelpDesk  ',
            'Help Desk',
            'Help-Desk',
            'Help_Desk_2',
            'IT Helpdesk',
            'Tim Helpdesk',
        ];

        foreach ($helpdeskVariations as $division) {
            $user = new User(['division' => $division]);

            $this->assertTrue($user->isHelpdeskDivision(), "Expected Helpdesk match for [{$division}]");
            $this->assertTrue($user->hasDynamicShiftRotation(), "Expected dynamic shift for [{$division}]");
            $this->assertTrue($user->hasMidnightCheckpoints(), "Expected midnight checkpoints for [{$division}]");
            $this->assertSame([1 => '04:00', 2 => '07:00'], $user->midnightCheckpointTargets());
        }
    }

    public function test_other_divisions_do_not_get_midnight_checkpoints(): void
    {
        $otherDivisions = [
            '',
            '   ',
            'Admin',
            'Administrasi',
            'Engineering',
            'Finance',
            'Sales',
            'Human Resources',
            'Innocence',
        ];

        foreach ($otherDivisions as $division) {
            $user = new User(['division' => $division]);

            $this->assertFalse($user->hasMidnightCheckpoints(), "Did not expect midnight checkpoints for [{$division}]");
            $this->assertNull($user->midnightCheckpointTargets());
        }
    }

    public function test_night_shift_detection_handles_malam_night_and_overnight_shifts(): void
    {
        $nightShifts = [
            new Shift(['name' => 'Malam', 'start_time' => '22:00:00', 'end_time' => '06:00:00', 'is_overnight' => true]),
            new Shift(['name' => '  Shift Malam 2 ', 'start_time' => '21:00:00', 'end_time' => '05:00:00', 'is_overnight' => false]),
            new Shift(['name' => 'Night Shift', 'start_time' => '22:00:00', 'end_time' => '06:00:00', 'is_overnight' => false]),
            new Shift(['name' => 'Shift Khusus', 'start_time' => '23:00:00', 'end_time' => '07:00:00', 'is_overnight' => false]),
        ];

        foreach ($nightShifts as $shift) {
            $this->assertTrue($shift->isNightShift(), "Expected night shift for [{$shift->name}]");
        }

        $dayShifts = [
            new Shift(['name' => 'Pagi', 'start_time' => '07:00:00', 'end_time' => '15:00:00', 'is_overnight' => false]),
            new Shift(['name' => 'Siang', 'start_time' => '14:00:00', 'end_time' => '22:00:00', 'is_overnight' => false]),
            new Shift(['name' => 'Reguler', 'start_time' => '08:00:00', 'end_time' => '17:00:00', 'is_overnight' => false]),
        ];

        foreach ($dayShifts as $shift) {
            $this->assertFalse($shift->isNightShift(), "Did not expect night shift for [{$shift->name}]");
        }
    }
}
