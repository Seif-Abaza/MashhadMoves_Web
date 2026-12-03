<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tbl_conversation')) {
            Schema::create('tbl_conversation', function (Blueprint $table): void {
                $table->increments('id');
                $table->string('subject')->nullable();
                $table->unsignedInteger('admin_id');
                $table->unsignedInteger('producer_id');
                $table->timestamp('last_message_at')->nullable()->index();
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamps();
                $table->unique(['admin_id', 'producer_id'], 'tbl_conversation_pair_unique');
                $table->index('producer_id', 'tbl_conversation_producer_index');
            });
        }

        if (! Schema::hasTable('tbl_message')) {
            Schema::create('tbl_message', function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('conversation_id');
                $table->string('sender_type', 16);
                $table->unsignedInteger('sender_id');
                $table->text('body')->nullable();
                $table->unsignedTinyInteger('is_read')->default(0);
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
                $table->index(['conversation_id', 'id'], 'tbl_message_conversation_index');
            });
        }

        if (! Schema::hasTable('tbl_message_attachment')) {
            Schema::create('tbl_message_attachment', function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('message_id');
                $table->string('uuid')->unique();
                $table->string('disk', 32)->default('local');
                $table->string('path');
                $table->string('original_name');
                $table->string('mime', 128);
                $table->unsignedBigInteger('size')->default(0);
                $table->timestamps();
                $table->index('message_id', 'tbl_message_attachment_message_index');
            });
        }

        // Messages are available to every active admin role out of the box;
        // system and legacy admins already bypass CheckPermission.
        if (Schema::hasTable('tbl_admin_role_permission') && Schema::hasTable('tbl_admin_role')) {
            $activeRoles = DB::table('tbl_admin_role')->where('status', 1)->pluck('id');

            foreach ($activeRoles as $roleId) {
                DB::table('tbl_admin_role_permission')->updateOrInsert(
                    ['role_id' => $roleId, 'module_key' => 'messages'],
                    [
                        'can_view' => 1,
                        'can_create' => 1,
                        'can_edit' => 1,
                        'can_delete' => 0,
                        'can_status' => 0,
                        'can_sort' => 0,
                        'can_approve' => 0,
                        'can_export' => 0,
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_message_attachment');
        Schema::dropIfExists('tbl_message');
        Schema::dropIfExists('tbl_conversation');

        if (Schema::hasTable('tbl_admin_role_permission')) {
            DB::table('tbl_admin_role_permission')->where('module_key', 'messages')->delete();
        }
    }
};
