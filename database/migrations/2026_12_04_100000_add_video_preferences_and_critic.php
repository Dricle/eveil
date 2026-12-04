<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adds optional per-project video preferences (`projects.video_preferences`)
 * and seeds the `video-critic` vision reviewer agent (small/fast tier) used to
 * catch visual defects on generated videos before delivery.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            // {styles?: string[], voice_mode?: 'auto'|'voiced'|'music_only', voice_id?: string|null, captions?: bool}
            $table->jsonb('video_preferences')->nullable()->after('brand_style');
        });

        DB::table('settings')->updateOrInsert(
            ['key' => 'agents.video-critic'],
            [
                'value' => json_encode(['provider' => 'anthropic', 'model' => 'claude-haiku-4-5', 'timeout' => 120]),
                'is_encrypted' => false,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        DB::table('credit_prices')->insert([
            'agent' => 'video-critic',
            'credits' => 30,
            'effective_from' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('credit_prices')->where('agent', 'video-critic')->delete();
        DB::table('settings')->where('key', 'agents.video-critic')->delete();

        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('video_preferences');
        });
    }
};
