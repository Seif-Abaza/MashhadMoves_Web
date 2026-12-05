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

final class MailViewTest extends TestCase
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

    public function test_admin_mail_page_renders_the_vue_app(): void
    {
        $html = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.mail.index'))
            ->assertOk()
            ->getContent();

        foreach ([
            'id="mail-app"',
            'data-portal="admin"',
            'id="tpl-mail-sidebar"',
            'id="tpl-mail-thread-list"',
            'id="tpl-mail-thread-view"',
            'id="tpl-mail-compose"',
            'id="tpl-mail-attachment-previewer"',
            'vue@3',
            'quill@2',
            'assets/js/mail-app.js',
            'window.MailConfig',
        ] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
    }

    public function test_producer_mail_page_renders_under_the_producer_layout(): void
    {
        $html = $this->actingAs($this->producer, 'producer')
            ->get(route('producer.mail.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-portal="producer"', $html);
        $this->assertStringContainsString('id="mail-app"', $html);
        $this->assertStringContainsString(route('producer.mail.folders'), $html);
        $this->assertStringContainsString(route('producer.mail.index'), $html);
    }

    public function test_partial_contains_components_and_bootstrap(): void
    {
        $partial = (string) file_get_contents(resource_path('views/partials/mail/app.blade.php'));

        foreach ([
            'id="mail-app"',
            'tpl-mail-sidebar',
            'tpl-mail-thread-list',
            'tpl-mail-thread-view',
            'tpl-mail-compose',
            'tpl-mail-attachment-previewer',
            'MailConfig',
            'MailConfig.dir',
            'vue@3',
            'quill@2',
            'mail-app.js',
            'role="tree"',
            'role="list"',
            'role="dialog"',
            'mail-skeleton',
            'assets/css/mail.css',
        ] as $needle) {
            $this->assertStringContainsString($needle, $partial, "partial must contain {$needle}");
        }
    }

    public function test_mail_js_contains_client_behaviour_hooks(): void
    {
        $path = public_path('assets/js/mail-app.js');
        $this->assertFileExists($path);

        $js = (string) file_get_contents($path);

        foreach ([
            'window.MailApp',
            'mail-sidebar',
            'mail-thread-list',
            'mail-thread-view',
            'mail-compose',
            'mail-attachment-previewer',
            'onMounted',
            'compose-file-input',
            'ql-attachment',
            'triggerAttachment',
            'uploadFiles',
            'message.mp3',
            'mail/settings',
            'Notification',
            'echoConnected',
            'KeyC',
            'KeyR',
            'Slash',
            'Escape',
            'mail-skeleton',
            'MailConfig.dir',
        ] as $needle) {
            $this->assertStringContainsString($needle, $js, "mail-app.js must contain {$needle}");
        }
    }

    public function test_global_mail_notifications_are_wired_into_layouts_and_headers(): void
    {
        foreach (['admin', 'producer'] as $portal) {
            $layout = (string) file_get_contents(resource_path("views/{$portal}/layout/page-app.blade.php"));
            $this->assertStringContainsString('assets/js/mail-notifications.js', $layout, "{$portal} layout must load the global mail notifier");

            $header = (string) file_get_contents(resource_path("views/{$portal}/layout/header.blade.php"));
            $this->assertStringContainsString('partials.mail.notify-bell', $header, "{$portal} header must render the mail bell");
        }

        $js = (string) file_get_contents(public_path('assets/js/mail-notifications.js'));
        foreach (['data-mail-unread', 'message.mp3', 'MailReceived'] as $needle) {
            $this->assertStringContainsString($needle, $js, "mail-notifications.js must contain {$needle}");
        }

        $partial = (string) file_get_contents(resource_path('views/partials/mail/notify-bell.blade.php'));
        $this->assertStringContainsString('data-mail-unread', $partial);
        $this->assertStringContainsString('MailNotifyConfig', $partial);
    }

    public function test_mail_css_uses_logical_properties_and_theme_tokens(): void
    {
        $path = public_path('assets/css/mail.css');
        $this->assertFileExists($path);

        $css = (string) file_get_contents($path);

        foreach ([
            'margin-inline',
            'padding-inline',
            '--mm-',
            'mail-skeleton',
            'mail-compose-window',
            '@media',
            'min-height: 44px',
        ] as $needle) {
            $this->assertStringContainsString($needle, $css, "mail.css must contain {$needle}");
        }
    }
}
