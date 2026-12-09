<?php

namespace Modules\LoanManagement\Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Modules\LoanManagement\Entities\LoanChatThread;
use Modules\LoanManagement\Entities\LoanCustomer;
use Modules\LoanManagement\Entities\LoanDeviceToken;
use Modules\LoanManagement\Entities\LoanNotification;
use Modules\LoanManagement\Services\LoanChatService;
use Modules\LoanManagement\Services\LoanSidebarBadgeService;
use Tests\TestCase;

/**
 * Customer app ⇄ staff live chat, end to end, on an in-memory database.
 * FCM and Google OAuth are faked: no real push is ever sent.
 */
class CustomerAppLiveChatTest extends TestCase
{
    protected string $credentialsPath = '';

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.connections.mysql_loan', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]);
        DB::purge('mysql_loan');
        Cache::flush();

        $this->createSchema();
        $this->fakeFirebase();
    }

    protected function tearDown(): void
    {
        if ($this->credentialsPath !== '' && is_file($this->credentialsPath)) {
            @unlink($this->credentialsPath);
        }
        parent::tearDown();
    }

    public function test_customer_and_staff_chat_with_push_and_read_receipts(): void
    {
        $customer = LoanCustomer::query()->create([
            'business_id' => 1, 'name' => 'Test Customer', 'phone' => '010000000', 'status' => 'active',
        ]);
        $this->actingAs($customer, 'customer_loan_api');
        $api = '/api/loan-management/customer';

        // 1. The app registers its phone for push.
        $this->postJson($api.'/device-tokens', ['fcm_token' => 'phone-token-1', 'platform' => 'android'])
            ->assertOk()->assertJsonPath('success', true);
        $this->assertSame(1, LoanDeviceToken::query()->where('user_type', 'customer')->where('is_active', true)->count());

        // 2. The customer opens a conversation and writes.
        $threadId = (int) $this->postJson($api.'/chats', ['subject' => 'Question about my loan'])
            ->assertOk()->json('data.id');
        $this->assertGreaterThan(0, $threadId);

        $this->postJson($api.'/chats/'.$threadId.'/messages', ['message_type' => 'text', 'message' => 'Hello, when is my next payment?'])
            ->assertOk()->assertJsonPath('success', true);

        // 3. The staff inbox sees one unread conversation (menu badge).
        $thread = LoanChatThread::query()->findOrFail($threadId);
        $this->assertSame(1, (int) $thread->unread_staff_count);
        $this->assertSame(1, app(LoanSidebarBadgeService::class)->unreadChatCount());

        // 4. Staff reads it, the badge clears.
        $chat = app(LoanChatService::class);
        $chat->markRead($thread, 'staff');
        $this->assertSame(0, (int) $thread->fresh()->unread_staff_count);
        $this->assertSame(0, app(LoanSidebarBadgeService::class)->unreadChatCount());

        // 5. Staff replies: the customer gets an in-app notification and a push on the phone.
        $reply = $chat->sendTextMessage($thread->fresh(), 'staff', 7, 'Your next payment is on the 15th.');
        $this->assertNotNull($reply->id);

        $notification = LoanNotification::query()->where('recipient_type', 'customer')->where('recipient_id', $customer->id)->first();
        $this->assertNotNull($notification, 'customer notification row');
        $this->assertSame('chat', $notification->category);
        $this->assertSame($threadId, (int) ($notification->data['thread_id'] ?? 0));
        $this->assertNotNull($notification->fresh()->pushed_at, 'push marked as sent');

        Http::assertSent(function (HttpRequest $request) {
            return str_contains($request->url(), 'fcm.googleapis.com/v1/projects/test-project/messages:send')
                && ($request['message']['token'] ?? null) === 'phone-token-1'
                && ($request['message']['notification']['body'] ?? null) === 'Your next payment is on the 15th.';
        });

        // 6. The app lists the notification and loads the conversation with both messages.
        $this->getJson($api.'/notifications')->assertOk()->assertJsonPath('data.unread_count', 1);
        $messages = $this->getJson($api.'/chats/'.$threadId)->assertOk()->json('data.messages');
        $this->assertCount(2, $messages);

        // 7. The customer reads the reply: staff sees it as read.
        $this->postJson($api.'/chats/'.$threadId.'/read')->assertOk();
        $this->assertSame(0, (int) $thread->fresh()->unread_customer_count);
        $this->assertNotNull($reply->fresh()->read_by_customer_at);

        // 8. Logging out with the token stops pushes to that phone.
        $this->postJson($api.'/logout', ['fcm_token' => 'phone-token-1'])->assertOk();
        $this->assertSame(0, LoanDeviceToken::query()->where('is_active', true)->count());
    }

    public function test_token_moves_to_new_owner_when_another_customer_logs_in_on_same_phone(): void
    {
        $first = LoanCustomer::query()->create(['business_id' => 1, 'name' => 'First', 'status' => 'active']);
        $second = LoanCustomer::query()->create(['business_id' => 1, 'name' => 'Second', 'status' => 'active']);

        $this->actingAs($first, 'customer_loan_api')
            ->postJson('/api/loan-management/customer/device-tokens', ['fcm_token' => 'shared-phone'])->assertOk();
        $this->actingAs($second, 'customer_loan_api')
            ->postJson('/api/loan-management/customer/device-tokens', ['fcm_token' => 'shared-phone'])->assertOk();

        $active = LoanDeviceToken::query()->where('fcm_token', 'shared-phone')->where('is_active', true)->get();
        $this->assertCount(1, $active);
        $this->assertSame((int) $second->id, (int) $active->first()->user_id);
    }

    protected function fakeFirebase(): void
    {
        $email = 'push@test-project.iam.gserviceaccount.com';
        // The Google OAuth token is cached by the service; seed it so no key signing is needed.
        Cache::put('fcm_v1_oauth_token_'.md5($email), 'fake-access', now()->addMinutes(50));
        $this->credentialsPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'loan-fcm-test-'.uniqid('', true).'.json';
        file_put_contents($this->credentialsPath, json_encode([
            'project_id' => 'test-project',
            'client_email' => $email,
            'private_key' => 'not-used-in-tests',
        ]));
        Config::set('services.fcm.credentials', $this->credentialsPath);

        Http::fake([
            'fcm.googleapis.com/*' => Http::response(['name' => 'projects/test-project/messages/1']),
            '*' => Http::response([], 404),
        ]);
    }

    protected function createSchema(): void
    {
        $schema = Schema::connection('mysql_loan');

        $schema->create('loan_customers', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('business_id')->nullable();
            $table->string('name')->nullable();
            $table->string('phone')->nullable();
            $table->string('status')->default('active');
            $table->boolean('can_login')->default(true);
            $table->softDeletes();
            $table->timestamps();
        });

        $schema->create('loans', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('loan_number')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        // The module's own migrations, so the test follows the real schema.
        $dir = is_dir(module_path('LoanManagement', 'Database/Migrations')) ? 'Database/Migrations' : 'Database/migrations';
        foreach ([
            '2026_05_12_001500_create_loan_chat_tables.php',
            '2026_05_15_000100_expand_loan_chat_tables_for_realtime_system.php',
            '2026_05_15_000200_complete_loan_chat_system_columns.php',
            '2026_05_15_000300_add_messenger_chat_columns.php',
            '2026_05_15_000400_add_messenger_fields_to_loan_chat_tables.php',
            '2026_05_15_000500_ensure_chat_voice_message_support.php',
            '2026_05_19_150000_complete_messenger_live_chat_workflow.php',
            '2026_07_20_000002_add_channel_to_loan_chat_messages.php',
            '2026_11_27_000001_add_branch_scoping_to_loan_chat_threads_table.php',
            '2026_11_27_000003_create_loan_notifications_and_device_tokens_tables.php',
            '2026_12_03_000001_create_loan_device_sessions_table.php',
        ] as $file) {
            $migration = require module_path('LoanManagement', $dir.'/'.$file);
            $migration->up();
        }
    }
}
