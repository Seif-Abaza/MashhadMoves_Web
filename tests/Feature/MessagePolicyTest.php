<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Producer;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\CreatesApplication;
use Tests\Support\CreatesMinimalContentSchema;

final class MessagePolicyTest extends TestCase
{
    use CreatesApplication, CreatesMinimalContentSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalContentSchema();

        DB::table('tbl_admin')->insert([
            'id' => 1, 'user_name' => 'admin', 'email' => 'admin@admin.com', 'status' => 1,
        ]);
        Producer::insert([
            ['id' => 1, 'user_name' => 'owner', 'status' => 1],
            ['id' => 2, 'user_name' => 'foreign', 'status' => 1],
        ]);
        Conversation::create(['id' => 1, 'admin_id' => 1, 'producer_id' => 1, 'status' => 1]);
    }

    public function test_admin_can_view_and_reply_to_any_conversation(): void
    {
        $admin = Admin::findOrFail(1);
        $conversation = Conversation::findOrFail(1);

        $this->assertTrue(Gate::forUser($admin)->allows('view', $conversation));
        $this->assertTrue(Gate::forUser($admin)->allows('reply', $conversation));
    }

    public function test_owner_producer_can_view_and_reply_to_own_conversation(): void
    {
        $producer = Producer::findOrFail(1);
        $conversation = Conversation::findOrFail(1);

        $this->assertTrue(Gate::forUser($producer)->allows('view', $conversation));
        $this->assertTrue(Gate::forUser($producer)->allows('reply', $conversation));
    }

    public function test_other_producers_cannot_view_or_reply_to_the_conversation(): void
    {
        $foreign = Producer::findOrFail(2);
        $conversation = Conversation::findOrFail(1);

        $this->assertFalse(Gate::forUser($foreign)->allows('view', $conversation));
        $this->assertTrue(Gate::forUser($foreign)->denies('view', $conversation));
        $this->assertTrue(Gate::forUser($foreign)->denies('reply', $conversation));
    }

    public function test_message_view_policy_uses_the_parent_conversation(): void
    {
        $message = new Message(['id' => 1]);
        $message->conversation()->associate(Conversation::findOrFail(1));

        $this->assertTrue(Gate::forUser(Producer::findOrFail(1))->allows('view', $message));
        $this->assertTrue(Gate::forUser(Producer::findOrFail(2))->denies('view', $message));
    }
}
