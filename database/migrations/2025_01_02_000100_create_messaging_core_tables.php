<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'telegram_chat_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('telegram_chat_id')->nullable()->after('password')->index();
            });
        }

        Schema::create('channel_integrations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->default(1);
            $table->string('channel'); // telegram, whatsapp, messenger, viber, etc.
            $table->text('credentials'); // encrypted JSON (token/app_secret/etc.)
            $table->json('settings_json')->nullable(); // webhook secret, base URL, etc.
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'channel']);
        });

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->default(1);
            $table->string('channel');
            $table->string('external_id');
            $table->string('display_name')->nullable();
            $table->string('avatar_url')->nullable();
            $table->json('profile_json')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'channel', 'external_id']);
        });

        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->default(1);
            $table->unsignedBigInteger('contact_id')->nullable();
            $table->string('status')->default('open'); // open/closed
            $table->unsignedBigInteger('assignee_id')->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->json('extra_json')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'status']);
            $table->index('contact_id');
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->default(1);
            $table->unsignedBigInteger('conversation_id')->nullable();
            $table->string('channel'); // e.g., telegram, whatsapp, messenger, viber
            $table->string('direction')->default('in'); // in|out
            $table->unsignedBigInteger('update_id')->nullable();
            $table->string('message_id')->nullable();
            $table->string('provider_message_id')->nullable();
            $table->string('chat_id')->index();
            $table->string('chat_type')->nullable();
            $table->string('chat_title')->nullable();
            $table->string('from_id')->nullable()->index();
            $table->string('from_username')->nullable();
            $table->string('from_first_name')->nullable();
            $table->string('from_last_name')->nullable();
            $table->string('kind')->nullable(); // text|photo|document|video|animation|audio|voice|sticker|poll|contact|location
            $table->text('body')->nullable();
            $table->string('media_url')->nullable();
            $table->json('media')->nullable(); // normalized media info (local_path, remote_url, file_id, caption, filename, kind)
            $table->string('status')->default('received'); // received|sent|failed
            $table->json('payload')->nullable(); // raw provider payload
            $table->timestamps();

            $table->index(['tenant_id', 'channel', 'chat_id']);
            $table->index(['channel', 'chat_id']);
            $table->index(['channel', 'provider_message_id']);
            $table->index('message_id');
            $table->index('update_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');
        Schema::dropIfExists('contacts');
        Schema::dropIfExists('channel_integrations');

        if (Schema::hasColumn('users', 'telegram_chat_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropIndex(['telegram_chat_id']);
                $table->dropColumn('telegram_chat_id');
            });
        }
    }
};
