<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A mailbox connected with Google instead of a password: SMTP and IMAP still
 * carry the mail, authenticated with a short-lived access token that the
 * refresh token renews. Both tokens are encrypted like the passwords.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_accounts', function (Blueprint $table) {
            $table->string('oauth_provider')->nullable()->after('imap_encryption'); // google
            $table->text('oauth_refresh_token')->nullable()->after('oauth_provider');
            $table->text('oauth_access_token')->nullable()->after('oauth_refresh_token');
            $table->timestamp('oauth_expires_at')->nullable()->after('oauth_access_token');

            // A mailbox connected with Google has no password at all.
            $table->text('smtp_password')->nullable()->change();
            $table->text('imap_password')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('email_accounts', function (Blueprint $table) {
            $table->dropColumn(['oauth_provider', 'oauth_refresh_token', 'oauth_access_token', 'oauth_expires_at']);
            // Left nullable: a Google mailbox would have no password to restore.
        });
    }
};
