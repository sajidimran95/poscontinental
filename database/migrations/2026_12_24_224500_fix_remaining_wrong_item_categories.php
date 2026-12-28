<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Data-only: put misfiled items on the category their product actually is.
 *
 * MY BLU pods and the vape kits sitting on Tube move to Electronic Cigarette,
 * so the MSA file uses 003292. One tube filed as electronic moves back to Tube.
 * McClintock pipe tobacco moves to Pipe Tobacco. Wraps filed under Cigars move
 * to Tube, matching the other wraps.
 *
 * Two wrap items keep tobacco type otp, which would still send 003211 after the
 * category move. Clearing that type lets the Tube category decide.
 *
 * Does not change msa_reporting or state_reporting.
 * Does not change the MSA category code for papers, tubes, and wraps. That
 * still needs the file builder to send 003261.
 */
return new class extends Migration
{
    private const TOBACCO = 35;

    private const PIPE_TOBACCO = 104;

    private const CIGARS = 107;

    private const PAPER_TUBE = 36;

    private const TUBE = 114;

    private const ELECTRONIC_CIGARETTE = 118;

    /** @var list<string> */
    private const MY_BLU = [
        '2462A',
        '2462B',
        '2462D',
        '2463A',
        '2463F',
        '2463G',
    ];

    /** @var list<string> */
    private const VAPE_ON_TUBE = [
        '2876B',
        '2876C',
        '2895',
        '2898',
        '2898A',
        '2898B',
        '2899',
    ];

    /** @var list<string> */
    private const WRAPS_ON_CIGARS = [
        '200176',
        '2066A',
        '2066Aold',
        '2066B',
        '2066BOLD',
        '2066C',
        '210352',
        '210364',
        '210376',
        '210388',
        '210402',
        '2112A',
        '2113A',
        '2113C',
        '2113E',
        '2114',
        '212189',
        '212192',
        '212288',
        '212291',
        '212302',
        '212314',
        '213954',
        '219012',
        '219127',
        '219139',
        '219142',
        '219154',
        '219166',
        '219241',
        '219253',
        '2285A',
        '2285B',
        '2285C',
        '2285D',
        '2285E',
        '2285F',
        '230014',
        '230026',
        '230041',
        '230053',
        '230065',
        '230077',
        '231021',
        '231033',
        '231045',
        '231069',
        '231072',
        '2603M',
        '2603N',
        '2603P',
        '2603R',
        '2615F',
        '2618A',
        '2618B',
        '2634',
        '2634A',
        '2634B',
        '2634C',
        '2634D',
        '2634E',
        '2634F',
        '2635',
        '2635A',
        '2635B',
        '2635c',
        '2635D',
        '2635E',
        '2635F',
        '2635G',
        '2635H',
        '2635I',
        '2672A',
        '2672B',
        '2672C',
        '2673',
        '2674',
        '2675',
        '2676',
        '2677',
        '2678',
        '2679',
        '2680',
        '2681',
        '2682',
        '2683',
        '268301',
        '268313',
        '268325',
        '268337',
        '268349',
        '268352',
        '268364',
        '268388',
        '2684',
        '2684A',
        '2684B',
        '2684C',
        '2685A',
        '2685B',
        '2685C',
        '2685D',
        '2685E',
        '2685F',
        '2685G',
        '2685H',
        '2685J',
        '2685K',
        '2685L',
        '2685M',
        '2685N',
        '2686D',
        '2687B',
        '2687C',
        '2690',
        '2690A',
        '2690b',
        '2691',
        '2691A',
        '2691B',
        '2691C',
        '2691D',
        '2691E',
        '2691F',
        '2691G',
        '2691H',
        '2697A',
        '2697C',
        '2697D',
        '2697E',
        '2697F',
    ];

    /** @var list<string> */
    private const CLEAR_OTP_TYPE = [
        '2113A',
        '2113E',
        '219012',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('items')) {
            return;
        }

        DB::table('items')
            ->whereIn('item_code', self::MY_BLU)
            ->update([
                'category_id' => self::PAPER_TUBE,
                'subcategory_id' => self::ELECTRONIC_CIGARETTE,
            ]);

        DB::table('items')
            ->whereIn('item_code', self::VAPE_ON_TUBE)
            ->where('category_id', self::PAPER_TUBE)
            ->where('subcategory_id', self::TUBE)
            ->update([
                'subcategory_id' => self::ELECTRONIC_CIGARETTE,
            ]);

        DB::table('items')
            ->where('item_code', '2473b')
            ->where('category_id', self::PAPER_TUBE)
            ->where('subcategory_id', self::ELECTRONIC_CIGARETTE)
            ->update([
                'subcategory_id' => self::TUBE,
            ]);

        DB::table('items')
            ->where('item_code', '2404A')
            ->where('category_id', self::PAPER_TUBE)
            ->update([
                'category_id' => self::TOBACCO,
                'subcategory_id' => self::PIPE_TOBACCO,
            ]);

        DB::table('items')
            ->whereIn('item_code', self::WRAPS_ON_CIGARS)
            ->where('category_id', self::TOBACCO)
            ->where('subcategory_id', self::CIGARS)
            ->update([
                'category_id' => self::PAPER_TUBE,
                'subcategory_id' => self::TUBE,
            ]);

        DB::table('items')
            ->whereIn('item_code', self::CLEAR_OTP_TYPE)
            ->where('tobacco_product_type', 'otp')
            ->update([
                'tobacco_product_type' => null,
            ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('items')) {
            return;
        }

        DB::table('items')
            ->whereIn('item_code', self::MY_BLU)
            ->update([
                'category_id' => self::TOBACCO,
                'subcategory_id' => self::CIGARS,
            ]);

        DB::table('items')
            ->whereIn('item_code', self::VAPE_ON_TUBE)
            ->where('category_id', self::PAPER_TUBE)
            ->where('subcategory_id', self::ELECTRONIC_CIGARETTE)
            ->update([
                'subcategory_id' => self::TUBE,
            ]);

        DB::table('items')
            ->where('item_code', '2473b')
            ->where('category_id', self::PAPER_TUBE)
            ->where('subcategory_id', self::TUBE)
            ->update([
                'subcategory_id' => self::ELECTRONIC_CIGARETTE,
            ]);

        DB::table('items')
            ->where('item_code', '2404A')
            ->where('category_id', self::TOBACCO)
            ->where('subcategory_id', self::PIPE_TOBACCO)
            ->update([
                'category_id' => self::PAPER_TUBE,
                'subcategory_id' => self::TUBE,
            ]);

        DB::table('items')
            ->whereIn('item_code', self::WRAPS_ON_CIGARS)
            ->where('category_id', self::PAPER_TUBE)
            ->where('subcategory_id', self::TUBE)
            ->update([
                'category_id' => self::TOBACCO,
                'subcategory_id' => self::CIGARS,
            ]);

        DB::table('items')
            ->whereIn('item_code', self::CLEAR_OTP_TYPE)
            ->update([
                'tobacco_product_type' => 'otp',
            ]);
    }
};
