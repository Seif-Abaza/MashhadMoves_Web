<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Conversation;
use App\Models\Producer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\CreatesApplication;
use Tests\Support\CreatesMinimalContentSchema;

final class MessagingSecurityTest extends TestCase
{
    use CreatesApplication, CreatesMinimalContentSchema;

    private string $payloadPath = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalContentSchema();

        Schema::table('tbl_producer', function (Blueprint $table): void {
            $table->string('full_name')->nullable();
            $table->string('email')->nullable();
            $table->string('telegram_id')->nullable();
        });
        Schema::table('tbl_notification', function (Blueprint $table): void {
            $table->unsignedInteger('producer_id')->default(0);
            $table->unsignedTinyInteger('is_read')->default(0);
        });

        DB::table('tbl_admin')->insert([
            'id' => 1, 'user_name' => 'admin', 'email' => 'admin@admin.com', 'status' => 1,
        ]);
        Producer::insert([
            ['id' => 1, 'user_name' => 'owner', 'full_name' => 'Owner', 'email' => 'owner@example.com', 'status' => 1],
        ]);
        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'app_logo'], ['value' => '']);
        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'app_logo_storage_type'], ['value' => '1']);
        DB::table('tbl_general_setting')->updateOrInsert(['key' => 'telegram_user_id'], ['value' => '']);

        $this->payloadPath = tempnam(sys_get_temp_dir(), 'messaging_evil_');
        file_put_contents($this->payloadPath, '<?php echo "hacked";');

        Bus::fake();
        Mail::fake();
    }

    protected function tearDown(): void
    {
        if ($this->payloadPath !== '' && is_file($this->payloadPath)) {
            @unlink($this->payloadPath);
        }

        parent::tearDown();
    }

    private function disguisedPng(): UploadedFile
    {
        return new class ($this->payloadPath, 'evil.png', null, null, true) extends UploadedFile
        {
            public function guessExtension(): ?string
            {
                return 'png';
            }

            public function getClientOriginalExtension(): string
            {
                return 'png';
            }
        };
    }

    public function test_upload_with_mismatched_signature_is_rejected_on_both_portals(): void
    {
        $conversation = Conversation::create(['admin_id' => 1, 'producer_id' => 1, 'status' => 1]);

        $this->actingAs(Admin::findOrFail(1), 'admin');
        $this->post(route('admin.message.reply', $conversation), [
            'body' => 'see file',
            'files' => [$this->disguisedPng()],
        ])->assertSessionHasErrors('files.0');

        Auth::guard('admin')->logout();
        Auth::guard('producer')->login(Producer::findOrFail(1));

        $this->post(route('producer.message.store'), [
            'body' => 'see file',
            'files' => [$this->disguisedPng()],
        ])->assertSessionHasErrors('files.0');
    }
}
