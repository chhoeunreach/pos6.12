<?php

namespace Modules\LoanManagement\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\LoanManagement\Entities\LoanCustomer;
use Modules\LoanManagement\Http\Controllers\Concerns\FormatsApiResponse;
use Modules\LoanManagement\Services\MobileDeviceSessionService;

class DeviceSessionController extends Controller
{
    use FormatsApiResponse;

    public function __construct(
        protected MobileDeviceSessionService $sessions,
    ) {
    }

    public function loginStatus(Request $request)
    {
        $data = $request->validate([
            'session_id' => ['required', 'integer', 'min:1'],
            'approval_code' => ['required', 'string', 'max:120'],
        ]);

        $result = $this->sessions->checkPendingLogin(
            (int) $data['session_id'],
            (string) $data['approval_code']
        );

        if (! ($result['found'] ?? false)) {
            return $this->fail('Pending device session not found', 404, $result);
        }

        return $this->ok('Device login status checked', $result);
    }

    public function ping(Request $request)
    {
        $user = $request->user();
        $userType = $user instanceof LoanCustomer
            || str_contains((string) $request->route()?->getPrefix(), 'customer')
            ? 'customer'
            : 'staff';

        $status = $this->sessions->pingSession($request, $userType, (int) ($user->id ?? 0));
        if (! ($status['active'] ?? true)) {
            return $this->fail($status['reason'] ?? 'Device session terminated', 401, $status);
        }

        return $this->ok('Device session active', $status);
    }
}
