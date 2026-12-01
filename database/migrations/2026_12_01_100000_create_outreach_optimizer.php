<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What lets outreach improve on its own: a ledger of what the strategist
 * wants changed, the two columns a first-mail test needs, and the knobs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outreach_decisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('target_profile_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('step_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('agent_run_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type'); // pause_segment | retire_variant | add_challenger | update_criteria | create_profile
            $table->jsonb('payload');
            $table->text('reasoning');
            $table->string('status'); // proposed | approved | applied | rejected | blocked | failed
            $table->text('outcome')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'status']);
        });

        Schema::table('step_variants', function (Blueprint $table) {
            // What this version is testing, in one sentence.
            $table->text('hypothesis')->nullable();
            // A retired version keeps its record and is never sent again.
            $table->timestamp('retired_at')->nullable();
        });

        // How often each review runs. Each one is billed, so the user picks;
        // projects already running ads move from daily to weekly.
        Schema::table('projects', function (Blueprint $table) {
            $table->string('ads_review_frequency')->default('weekly'); // off | daily | weekly | biweekly | monthly
            $table->timestamp('ads_review_next_at')->nullable();
            $table->string('outreach_review_frequency')->default('weekly'); // off | weekly | biweekly | monthly
            $table->timestamp('outreach_review_next_at')->nullable();
        });

        $settings = [
            'outreach.optimizer' => [
                // Share of first mails handed to a campaign at random, so an
                // unlucky segment still gets a chance to prove itself.
                'exploration_share' => 0.15,
                // What a campaign or a mail with no history is assumed to do:
                // 1 positive reply for 49 silences.
                'prior_positive' => 1,
                'prior_silent' => 49,
                // Days before silence counts against a person written to.
                'maturity_days' => 7,
                // Matured people before a segment may be paused.
                'min_segment_sample' => 150,
                // Matured people before a version may be retired.
                'min_variant_sample' => 100,
            ],
            // Decides who gets written to and what is said: the top tier.
            'agents.outreach-strategist' => ['provider' => 'anthropic', 'model' => 'claude-opus-5', 'timeout' => 300],
        ];

        foreach ($settings as $key => $value) {
            DB::table('settings')->updateOrInsert(
                ['key' => $key],
                ['value' => json_encode($value), 'is_encrypted' => false, 'updated_at' => now(), 'created_at' => now()],
            );
        }

        // The price `ad-strategist` is billed at: same shape and tier.
        DB::table('credit_prices')->insert([
            'agent' => 'outreach-strategist',
            'credits' => 1000,
            'effective_from' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('credit_prices')->where('agent', 'outreach-strategist')->delete();
        DB::table('settings')->whereIn('key', ['outreach.optimizer', 'agents.outreach-strategist'])->delete();
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn(['ads_review_frequency', 'ads_review_next_at', 'outreach_review_frequency', 'outreach_review_next_at']));
        Schema::table('step_variants', fn (Blueprint $table) => $table->dropColumn(['hypothesis', 'retired_at']));
        Schema::dropIfExists('outreach_decisions');
    }
};
