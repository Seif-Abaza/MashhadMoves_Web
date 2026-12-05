<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The legacy messaging tables are removed after their data has been migrated
 * into the internal mail schema. This is intentionally destructive: rolling
 * back only recreates empty tables, not the original conversations.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('tbl_message_attachment');
        Schema::dropIfExists('tbl_message');
        Schema::dropIfExists('tbl_conversation');
    }

    public function down(): void
    {
        if (! Schema::hasTable('tbl_conversation')) {
            Schema::create('tbl_conversation', function (Blueprint $table): void {
                $table->increments('id');
                $table->string('subject')->nullable();
                $table->unsignedInteger('admin_id')->default(0);
                $table->unsignedInteger('producer_id')->default(0);
                $table->timestamp('last_message_at')->nullable();
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamps();
                $table->unique(['admin_id', 'producer_id']);
            });
        }

        if (! Schema::hasTable('tbl_message')) {
            Schema::create('tbl_message', function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('conversation_id')->default(0);
                $table->string('sender_type', 16)->nullable();
                $table->unsignedInteger('sender_id')->default(0);
                $table->text('body')->nullable();
                $table->unsignedTinyInteger('is_read')->default(0);
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
                $table->index(['conversation_id', 'id']);
            });
        }

        if (! Schema::hasTable('tbl_message_attachment')) {
            Schema::create('tbl_message_attachment', function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('message_id')->default(0);
                $table->string('uuid')->nullable();
                $table->string('disk', 32)->default('local');
                $table->string('path')->nullable();
                $table->string('original_name')->nullable();
                $table->string('mime', 128)->nullable();
                $table->unsignedBigInteger('size')->default(0);
                $table->timestamps();
                $table->index('message_id');
            });
        }
    }
};
