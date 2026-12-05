<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mail_threads')) {
            Schema::create('mail_threads', function (Blueprint $table): void {
                $table->increments('id');
                $table->string('subject')->nullable();
                $table->string('created_by_type', 16);
                $table->unsignedInteger('created_by_id');
                $table->timestamp('last_message_at')->nullable();
                $table->unsignedInteger('message_count')->default(0);
                $table->timestamps();
                $table->index('last_message_at', 'mail_threads_last_message_index');
            });
        }

        if (! Schema::hasTable('mails')) {
            Schema::create('mails', function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('thread_id');
                $table->string('sender_type', 16);
                $table->unsignedInteger('sender_id');
                $table->string('subject')->nullable();
                $table->mediumText('body_html')->nullable();
                $table->mediumText('body_text')->nullable();
                $table->string('priority', 8)->default('normal');
                $table->string('status', 16)->default('sent');
                $table->unsignedTinyInteger('read_receipt_requested')->default(0);
                $table->timestamps();
                $table->index(['thread_id', 'id'], 'mails_thread_index');
                $table->index(['sender_type', 'sender_id'], 'mails_sender_index');
            });
        }

        if (! Schema::hasTable('mail_recipients')) {
            Schema::create('mail_recipients', function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('mail_id');
                $table->string('kind', 8);
                $table->string('recipient_type', 16);
                $table->unsignedInteger('recipient_id');
                $table->string('recipient_name')->nullable();
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
                $table->unique(['mail_id', 'kind', 'recipient_type', 'recipient_id'], 'mail_recipients_unique');
                $table->index(['recipient_type', 'recipient_id'], 'mail_recipients_owner_index');
            });
        }

        if (! Schema::hasTable('mail_user_states')) {
            Schema::create('mail_user_states', function (Blueprint $table): void {
                $table->increments('id');
                $table->string('user_type', 16);
                $table->unsignedInteger('user_id');
                $table->unsignedInteger('mail_id');
                $table->string('folder', 16)->default('inbox');
                $table->unsignedTinyInteger('unread')->default(0);
                $table->unsignedTinyInteger('starred')->default(0);
                $table->unsignedTinyInteger('important')->default(0);
                $table->timestamp('snoozed_until')->nullable();
                $table->timestamp('trashed_at')->nullable();
                $table->timestamps();
                $table->unique(['user_type', 'user_id', 'mail_id'], 'mail_user_states_unique');
                $table->index(['user_type', 'user_id', 'folder'], 'mail_user_states_folder_index');
                $table->index('mail_id', 'mail_user_states_mail_index');
            });
        }

        if (! Schema::hasTable('mail_labels')) {
            Schema::create('mail_labels', function (Blueprint $table): void {
                $table->increments('id');
                $table->string('user_type', 16);
                $table->unsignedInteger('user_id');
                $table->string('name', 60);
                $table->string('color', 20)->default('#c8a95b');
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
                $table->unique(['user_type', 'user_id', 'name'], 'mail_labels_unique');
            });
        }

        if (! Schema::hasTable('mail_label_assignments')) {
            Schema::create('mail_label_assignments', function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('label_id');
                $table->unsignedInteger('mail_id');
                $table->timestamps();
                $table->unique(['label_id', 'mail_id'], 'mail_label_assignments_unique');
                $table->index('mail_id', 'mail_label_assignments_mail_index');
            });
        }

        if (! Schema::hasTable('mail_attachments')) {
            Schema::create('mail_attachments', function (Blueprint $table): void {
                $table->increments('id');
                $table->unsignedInteger('mail_id')->nullable();
                $table->string('uuid', 64)->unique();
                $table->string('original_name');
                $table->string('mime', 128)->nullable();
                $table->unsignedBigInteger('size')->default(0);
                $table->string('disk', 32)->default('local');
                $table->string('path');
                $table->string('owner_type', 16)->nullable();
                $table->unsignedInteger('owner_id')->nullable();
                $table->timestamps();
                $table->index('mail_id', 'mail_attachments_mail_index');
                $table->index(['owner_type', 'owner_id'], 'mail_attachments_owner_index');
            });
        }

        if (! Schema::hasTable('mail_user_settings')) {
            Schema::create('mail_user_settings', function (Blueprint $table): void {
                $table->increments('id');
                $table->string('user_type', 16);
                $table->unsignedInteger('user_id');
                $table->text('signature')->nullable();
                $table->unsignedTinyInteger('muted')->default(0);
                $table->timestamps();
                $table->unique(['user_type', 'user_id'], 'mail_user_settings_unique');
            });
        }

        // Internal Mail is available to every active custom admin role out of
        // the box; system/legacy admins already bypass CheckPermission.
        if (Schema::hasTable('tbl_admin_role_permission') && Schema::hasTable('tbl_admin_role')) {
            $activeRoles = DB::table('tbl_admin_role')->where('status', 1)->pluck('id');

            foreach ($activeRoles as $roleId) {
                DB::table('tbl_admin_role_permission')->updateOrInsert(
                    ['role_id' => $roleId, 'module_key' => 'mails'],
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
        Schema::dropIfExists('mail_user_settings');
        Schema::dropIfExists('mail_attachments');
        Schema::dropIfExists('mail_label_assignments');
        Schema::dropIfExists('mail_labels');
        Schema::dropIfExists('mail_user_states');
        Schema::dropIfExists('mail_recipients');
        Schema::dropIfExists('mails');
        Schema::dropIfExists('mail_threads');

        if (Schema::hasTable('tbl_admin_role_permission')) {
            DB::table('tbl_admin_role_permission')->where('module_key', 'mails')->delete();
        }
    }
};
