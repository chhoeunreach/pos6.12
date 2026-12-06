<?php

namespace Modules\LoanManagement\Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\LoanManagement\Entities\LoanCustomer;
use Modules\LoanManagement\Entities\LoanDeviceSession;
use Modules\LoanManagement\Services\BusinessSettingsService;
use Modules\LoanManagement\Services\LoanNotificationService;
use Modules\LoanManagement\Services\MobileDeviceSessionService;
use Tests\TestCase;

class MobileControlServiceTest extends TestCase
{
    protected array $settingsBackup = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->settingsBackup = BusinessSettingsService::get();

        Config::set('database.connections.mysql_loan', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]);
        DB::purge('mysql_loan');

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
        $schema->create('loan_device_sessions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('business_id')->nullable();
            $table->string('user_type', 24);
            $table->unsignedBigInteger('user_id');
            $table->string('user_name')->nullable();
            $table->string('user_phone')->nullable();
            $table->string('device_id', 128);
            $table->string('device_name')->nullable();
            $table->string('platform', 32)->nullable();
            $table->string('app_version', 32)->nullable();
            $table->string('ip_address', 64)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('token_id', 128)->nullable();
            $table->string('approval_code', 80)->nullable();
            $table->string('approval_status', 24)->default('approved');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('terminated_by')->nullable();
            $table->timestamp('terminated_at')->nullable();
            $table->string('termination_reason', 255)->nullable();
            $table->timestamp('last_active_at')->nullable();
            $table->timestamps();
        });
        $schema->create('loan_notifications', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('business_id')->nullable();
            $table->unsignedBigInteger('location_id')->nullable();
            $table->string('recipient_type', 24);
            $table->unsignedBigInteger('recipient_id');
            $table->string('category', 64);
            $table->string('title');
            $table->text('body')->nullable();
            $table->text('data')->nullable();
            $table->boolean('is_read')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
        $schema->create('loan_device_tokens', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('business_id')->nullable();
            $table->string('owner_type', 24);
            $table->unsignedBigInteger('owner_id');
            $table->string('fcm_token', 512);
            $table->string('device_id', 128)->nullable();
            $table->string('platform', 32)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        if (! empty($this->settingsBackup)) {
            BusinessSettingsService::save($this->settingsBackup);
        }

        parent::tearDown();
    }

    public function test_evaluate_app_access_enforces_maintenance_force_and_optional_updates(): void
    {
        $service = new MobileDeviceSessionService(new LoanNotificationService());

        BusinessSettingsService::save([
            'mobile_latest_version' => '1.3.0',
            'mobile_min_version' => '1.1.0',
            'mobile_force_update' => false,
            'mobile_maintenance_mode' => false,
            'mobile_update_message' => 'Upgrade ready',
            'mobile_update_url' => 'https://example.com/app',
        ]);

        $belowMin = $service->evaluateAppAccess('1.0.5');
        $this->assertTrue($belowMin['update_required']);
        $this->assertFalse($belowMin['optional_update_available']);

        $optional = $service->evaluateAppAccess('1.2.0');
        $this->assertFalse($optional['update_required']);
        $this->assertTrue($optional['optional_update_available']);

        $latest = $service->evaluateAppAccess('1.3.0');
        $this->assertFalse($latest['update_required']);
        $this->assertFalse($latest['optional_update_available']);

        BusinessSettingsService::save(['mobile_maintenance_mode' => true]);
        $maintenance = $service->evaluateAppAccess('1.0.0');
        $this->assertTrue($maintenance['maintenance_mode']);
        $this->assertFalse($maintenance['update_required']);
    }

    public function test_device_login_approval_and_termination_lifecycle(): void
    {
        $service = new class(new LoanNotificationService()) extends MobileDeviceSessionService {
            protected function issueActorToken($actor, string $deviceName): array
            {
                return [
                    'token' => 'test-token-' . ($actor->id ?? 0),
                    'token_id' => 'tok-' . ($actor->id ?? 0),
                ];
            }
        };

        BusinessSettingsService::save([
            'mobile_require_login_approval' => true,
        ]);

        $customer = LoanCustomer::create([
            'business_id' => 1,
            'name' => 'Test Customer',
            'phone' => '012345678',
            'status' => 'active',
            'can_login' => true,
        ]);

        $req = Request::create('/api/loan-management/customer/login', 'POST', [
            'device_id' => 'android-device-xyz',
            'device_name' => 'Pixel 8',
            'platform' => 'android',
            'app_version' => '1.2.0',
        ]);

        $loginResult = $service->handleLogin($customer, 'customer', $req, ['id' => $customer->id]);
        $this->assertTrue($loginResult['requires_approval']);
        $this->assertSame('pending', $loginResult['approval_status']);

        $sessionId = (int) $loginResult['session_id'];
        $code = (string) $loginResult['approval_code'];

        $pendingCheck = $service->checkPendingLogin($sessionId, $code);
        $this->assertSame('pending', $pendingCheck['approval_status']);

        $approved = $service->approveSession($sessionId, 99);
        $this->assertNotNull($approved);
        $this->assertSame('approved', $approved->approval_status);

        $approvedCheck = $service->checkPendingLogin($sessionId, $code);
        $this->assertSame('approved', $approvedCheck['approval_status']);
        $this->assertSame('test-token-' . $customer->id, $approvedCheck['token']);

        $terminated = $service->terminateSession($sessionId, 99, 'Lost phone');
        $this->assertSame('terminated', $terminated->approval_status);
        $this->assertNull($terminated->token_id);

        $pingReq = Request::create('/api/loan-management/customer/device-sessions/ping', 'POST', [
            'device_id' => 'android-device-xyz',
        ]);
        $pingStatus = $service->pingSession($pingReq, 'customer', (int) $customer->id);
        $this->assertFalse($pingStatus['active']);
        $this->assertSame('terminated', $pingStatus['approval_status']);

        $this->assertDatabaseHas('loan_device_sessions', [
            'id' => $sessionId,
            'approval_status' => 'terminated',
        ], 'mysql_loan');

        $notifications = new LoanNotificationService();
        $saved = $notifications->notifyUser(
            'customer',
            (int) $customer->id,
            'chat',
            'Support Admin',
            'Please check your installment receipt.',
            ['thread_id' => 77, 'is_alert' => true],
            1
        );

        $this->assertSame('chat', $saved->category);
        $this->assertSame('Support Admin', $saved->title);
        $this->assertSame('Please check your installment receipt.', $saved->body);
        $this->assertSame(77, $saved->data['thread_id'] ?? null);
        $this->assertTrue((bool) ($saved->data['is_alert'] ?? false));

        $pushStatus = LoanNotificationService::pushConfigurationStatus();
        $this->assertArrayHasKey('mode', $pushStatus);
        $this->assertArrayHasKey('registered_devices', $pushStatus);
    }
}
