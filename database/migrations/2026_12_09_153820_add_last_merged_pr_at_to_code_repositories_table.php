<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * For a repo that never publishes releases: the merge time of the newest pull
 * request already announced, so each merged change is talked about once. Null
 * until the first check, which only records it, same rule as releases.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('code_repositories', function (Blueprint $table) {
            $table->timestamp('last_merged_pr_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('code_repositories', function (Blueprint $table) {
            $table->dropColumn('last_merged_pr_at');
        });
    }
};
