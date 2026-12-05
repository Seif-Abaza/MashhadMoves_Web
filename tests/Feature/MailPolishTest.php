<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Producer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\CreatesApplication;
use Tests\Support\CreatesMinimalContentSchema;

final class MailPolishTest extends TestCase
{
    use CreatesApplication, CreatesMinimalContentSchema;

    private Admin $admin;
    private Producer $producer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalContentSchema();

        Schema::table('tbl_admin', function (Blueprint $table): void {
            $table->string('full_name')->nullable();
        });
        Schema::table('tbl_producer', function (Blueprint $table): void {
            $table->string('full_name')->nullable();
            $table->string('email')->nullable();
            $table->string('telegram_id')->nullable();
        });
        Schema::table('tbl_notification', function (Blueprint $table): void {
            $table->unsignedInteger('producer_id')->default(0);
            $table->unsignedTinyInteger('is_read')->default(0);
        });

        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'app_logo'], ['value' => '']);
        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'app_logo_storage_type'], ['value' => '1']);

        $this->admin = Admin::create(['user_name' => 'admin', 'full_name' => 'Admin', 'email' => 'admin@admin.com', 'role_id' => 0, 'status' => 1]);
        $this->producer = Producer::create(['user_name' => 'owner', 'full_name' => 'Owner', 'email' => 'owner@example.com', 'status' => 1]);
    }

    public function test_admin_sidebar_lists_internal_mail_under_engagement(): void
    {
        $sidebar = (string) file_get_contents(resource_path('views/admin/layout/sidebar.blade.php'));

        $this->assertStringContainsString("route('admin.mail.index')", $sidebar);
        $this->assertStringContainsString('label.internal_mail', $sidebar);
        $this->assertStringNotContainsString("route('admin.message.index')", $sidebar);

        $engagement = strpos($sidebar, "label.engagement");
        $mail = strpos($sidebar, "route('admin.mail.index')");

        $this->assertNotFalse($engagement);
        $this->assertNotFalse($mail);
        $this->assertGreaterThan($engagement, $mail, 'Internal Mail must sit inside the Engagement partition');
    }

    public function test_producer_sidebar_links_to_the_mailbox_with_an_unread_badge(): void
    {
        $sidebar = (string) file_get_contents(resource_path('views/producer/layout/sidebar.blade.php'));

        $this->assertStringContainsString("route('producer.mail.index')", $sidebar);
        $this->assertStringContainsString('data-message-unread', $sidebar);
        $this->assertStringNotContainsString("route('producer.message.index')", $sidebar);
    }

    public function test_mail_app_direction_follows_the_locale(): void
    {
        app()->setLocale('ar');

        $rtl = $this->actingAs($this->producer, 'producer')
            ->get(route('producer.mail.index'))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('/id="mail-app"[^>]*dir="rtl"/s', $rtl);

        app()->setLocale('en');

        $ltr = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.mail.index'))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('/id="mail-app"[^>]*dir="ltr"/s', $ltr);
    }

    public function test_every_mail_label_exists_in_both_locales(): void
    {
        $english = require resource_path('lang/en/label.php');
        $arabic = require resource_path('lang/ar/label.php');

        $keys = [
            'internal_mail', 'mail', 'compose', 'inbox', 'sent', 'drafts', 'archive',
            'spam', 'trash', 'starred', 'important', 'snoozed', 'empty_inbox',
            'empty_search', 'download_all', 'reply', 'reply_all', 'forward', 'to',
            'cc', 'bcc', 'subject', 'priority_high', 'priority_normal', 'priority_low',
            'read_receipt', 'mute', 'unmute', 'search_mail_placeholder', 'seen_at',
            'labels', 'threads', 'conversation', 'conversations', 'refresh', 'selected',
            'mark_read', 'read', 'load_more', 'messages', 'typing', 'minimize', 'close',
            'remove', 'send', 'download', 'unknown', 'no_subject', 'unread',
            'name_or_email', 'priority', 'remove_attachment', 'saved',
            'attachment_preview', 'pdf_preview', 'no_preview', 'select_conversation',
            'select_conversation_hint', 'mail_folders', 'mailbox_folders', 'search_mail',
            'upload_failed', 'someone', 'request_failed',
            'reply_placeholder', 'compose_placeholder',
            'attachment', 'new_mail', 'you_have_new_mail', 'recipients',
        ];

        foreach ($keys as $key) {
            $this->assertArrayHasKey($key, $english, "Missing EN label.{$key}");
            $this->assertArrayHasKey($key, $arabic, "Missing AR label.{$key}");
        }
    }

    public function test_mail_css_keeps_logical_properties_for_rtl(): void
    {
        $css = (string) file_get_contents(public_path('assets/css/mail.css'));

        $this->assertStringContainsString('margin-inline', $css);
        $this->assertStringContainsString('padding-inline', $css);
        $this->assertStringContainsString('--mm-', $css);
    }

    public function test_mail_partial_uses_labels_instead_of_hardcoded_english(): void
    {
        $partial = (string) file_get_contents(resource_path('views/partials/mail/app.blade.php'));

        foreach (['>Send<', '>Read<', '>Download<', 'Load more', 'No inline preview', 'name or email', "aria-label=\"Select", "aria-label=\"Refresh"] as $literal) {
            $this->assertStringNotContainsString($literal, $partial, "partial must not hardcode {$literal}");
        }
    }
}
