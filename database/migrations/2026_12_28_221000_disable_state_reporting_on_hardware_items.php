<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Data-only: hardware is not tobacco.
 *  - Turn off items.state_reporting for rolling machines, cigarette machines,
 *    injectors, a vape charger and hookahs, so they leave the Michigan state report.
 *  - Also turn off items.msa_reporting on the two machines that still had it on
 *    (2047D BUGLER CIGARETTE MAKER, 00009 TOP O MATICH), so they never reach the MSA file.
 * Only rows whose name is hardware (machine, maker, roller, injector, charger, hookah …)
 * are changed, so a different item sharing one of these codes is left alone.
 * Does not change item active status.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const STATE_OFF = [
        '0808',   // ZIG ZAG ROLLER MACHINE 70MM WHITE 12/12CT
        '0808A',  // ZIG ZAG ROLLER MACHINE 78MM 12/12CT
        '0808B',  // ZIG ZAG ROLLER MACH 100 MM 12CT
        '0814',   // TOP ROLLER MECHINE 70MM 12 CT
        '0814A',  // JOB ROLLER MACHINE 79MM
        '0814B',  // JOB ROLLER MACHINE 12 PK
        '00009',  // TOP O MATICH POWER A LL 1 CT
        '2047D',  // BUGLER CIGARETTE MAKER 5 CT
        '2135',   // BUGLER ROLLING MACHINE 12CT
        '2352A',  // ZIG ZAG CIG MACHINE KING SIZE 4/6CT
        '2352B',  // ZIG ZAG CIG MACHINE 100'S 4/6CT
        '2357',   // GAMBLER INJECTOR MACHINE 100MM 4/6CT
        '2357A',  // GAMBLER CIGARETTE MACHINE king size 6/1CT
        '2357D',  // GAMBLER CIG MACHINE TUBE CUT
        '2886',   // JUUL USB CHARGER (NO RETURN ALLOWED) 8CT
        '2926',   // RAW ROLLING MACHINE 110MM 12/12CT
        '2926A',  // RAW ROLLING MACHINE 79MM 12/12CT
        '2926B',  // RAW ROLLING MACHINE 79MM (2-WAY) 12CT
        '2926D',  // RAW ROLLING MACHINE PHATTY 125MM 6CT
        '8782',   // HOOKAH PEAR 10 ASST 2 HOSE
        '8782C',  // HOOKAH CRYSTAL SKULL 10" RED
        '8785',   // HOOKAH PUMPKIN 13" ASS
    ];

    /** @var list<string> */
    private const MSA_OFF = [
        '2047D',  // BUGLER CIGARETTE MAKER 5 CT
        '00009',  // TOP O MATICH POWER A LL 1 CT
    ];

    private const HARDWARE_WORDS = ['MACHINE', 'MACH ', 'MECHINE', 'MAKER', 'MATIC', 'ROLLER', 'ROLLING', 'INJECTOR', 'CHARGER', 'HOOKAH'];

    public function up(): void
    {
        $this->set('state_reporting', self::STATE_OFF, false);
        $this->set('msa_reporting', self::MSA_OFF, false);
    }

    public function down(): void
    {
        $this->set('state_reporting', self::STATE_OFF, true);
        $this->set('msa_reporting', self::MSA_OFF, true);
    }

    /** @param list<string> $codes */
    private function set(string $column, array $codes, bool $value): void
    {
        if (! Schema::hasTable('items') || ! Schema::hasColumn('items', $column)) {
            return;
        }

        DB::table('items')
            ->whereIn('item_code', $codes)
            ->where(function ($q) {
                foreach (self::HARDWARE_WORDS as $word) {
                    $q->orWhereRaw('UPPER(description) LIKE ?', ['%'.$word.'%']);
                }
            })
            ->update([$column => $value]);
    }
};
