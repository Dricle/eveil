<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The listing kit becomes a list of fields, one description per length a
 * form may ask for, instead of one block of text. The old text has none of
 * those lengths, so it is dropped and written anew on request; the copies
 * already handed to checklist rows stay there.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('launch_kit');
        });

        Schema::table('projects', function (Blueprint $table) {
            // [{name, text, max_characters}], max_characters 0 for no limit.
            $table->jsonb('launch_kit')->nullable();
            // The copywriter run in flight or last finished, for the spinner.
            $table->foreignId('launch_kit_run_id')->nullable()->constrained('agent_runs')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('launch_kit_run_id');
            $table->dropColumn('launch_kit');
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->text('launch_kit')->nullable();
        });
    }
};
