<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

return new class extends Migration
{
    // Same seasons as the WorkAdventure cosmetics. Easter moves every year, so its season covers every possible Easter Sunday.
    private const SEASONS = [
        'easter' => ['03-15', '04-30'],
        'summer' => ['06-01', '08-31'],
        'halloween' => ['10-01', '11-07'],
        'christmas' => ['12-01', '01-06'],
    ];

    private const ITEMS = [
        ['Snowy Night', 'background', 'snowy-night.gif', 3500, 'christmas'],
        ['Winter Forest', 'background', 'winter-forest.jpg', 1000, 'christmas'],
        ['Christmas Sweater', 'background', 'christmas-sweater.jpg', 1000, 'christmas'],
        ['Wreath Ring', 'frame', 'frame-wreath.png', 1250, 'christmas'],
        ['Candy Cane Ring', 'frame', 'frame-candy-cane.png', 1250, 'christmas'],
        ['Fairy Lights Ring', 'frame', 'frame-fairy-lights.gif', 3500, 'christmas'],
        ['Candy Cane Bar', 'bar', 'bar-candy-cane.png', 500, 'christmas'],
        ['Snowflake Bar', 'bar', 'bar-snow.png', 500, 'christmas'],
        ['Fairy Lights Bar', 'bar', 'bar-fairy-lights.gif', 2500, 'christmas'],

        ['Spring Meadow', 'background', 'spring-meadow.jpg', 1000, 'easter'],
        ['Easter Eggs', 'background', 'easter-eggs.jpg', 1000, 'easter'],
        ['Easter Egg Ring', 'frame', 'frame-easter-eggs.png', 1250, 'easter'],
        ['Blossom Ring', 'frame', 'frame-blossom.png', 1250, 'easter'],
        ['Pastel Egg Bar', 'bar', 'bar-pastel-egg.png', 500, 'easter'],
        ['Meadow Bar', 'bar', 'bar-meadow.png', 500, 'easter'],

        ['Beach Day', 'background', 'beach-day.jpg', 1000, 'summer'],
        ['Palm Sunset', 'background', 'palm-sunset.jpg', 1000, 'summer'],
        ['Sunflower Ring', 'frame', 'frame-sunflower.png', 1250, 'summer'],
        ['Citrus Ring', 'frame', 'frame-citrus.png', 1250, 'summer'],
        ['Watermelon Bar', 'bar', 'bar-watermelon.png', 500, 'summer'],
        ['Ocean Bar', 'bar', 'bar-ocean.png', 500, 'summer'],

        ['Haunted Night', 'background', 'haunted-night.gif', 3500, 'halloween'],
        ['Pumpkin Patch', 'background', 'pumpkin-patch.jpg', 1000, 'halloween'],
        ['Pumpkin Ring', 'frame', 'frame-pumpkin.png', 1250, 'halloween'],
        ['Spider Web Ring', 'frame', 'frame-spider-web.png', 1250, 'halloween'],
        ['Candy Corn Bar', 'bar', 'bar-candy-corn.png', 500, 'halloween'],
        ['Slime Bar', 'bar', 'bar-slime.png', 500, 'halloween'],
    ];

    public function up(): void
    {
        Schema::table('backgrounds', function (Blueprint $table) {
            if (! Schema::hasColumn('backgrounds', 'season_from')) {
                $table->string('season_from', 5)->nullable();
            }
            if (! Schema::hasColumn('backgrounds', 'season_to')) {
                $table->string('season_to', 5)->nullable();
            }
        });

        if (app()->runningUnitTests()) {
            return;
        }

        $disk = Storage::disk('local');

        foreach (self::ITEMS as [$name, $type, $source, $price, $season]) {
            $path = resource_path("shop/{$source}");
            if (! is_file($path) || DB::table('backgrounds')->where('name', $name)->where('type', $type)->exists()) {
                continue;
            }

            $extension = pathinfo($source, PATHINFO_EXTENSION);
            $file = Str::random(24).'.'.$extension;
            $disk->put("backgrounds/{$file}", file_get_contents($path));

            [$from, $to] = self::SEASONS[$season];
            DB::table('backgrounds')->insert([
                'name' => $name,
                'type' => $type,
                'file' => $file,
                'animated' => $extension === 'gif',
                'price' => $price,
                'active' => true,
                'season_from' => $from,
                'season_to' => $to,
                'sort' => (int) DB::table('backgrounds')->where('type', $type)->max('sort') + 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('backgrounds', function (Blueprint $table) {
            foreach (['season_from', 'season_to'] as $column) {
                if (Schema::hasColumn('backgrounds', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
