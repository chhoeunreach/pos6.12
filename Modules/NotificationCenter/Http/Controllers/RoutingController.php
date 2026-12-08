<?php

namespace Modules\NotificationCenter\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\NotificationCenter\Services\RoutingService;

/**
 * Phase 4: switch who sends an event for this business — old Groups or Rules — and back.
 */
class RoutingController extends Controller
{
    public function __construct(protected RoutingService $routing)
    {
    }

    public function index(Request $request)
    {
        $this->authorizeView();

        return response()->json(['success' => true, 'events' => $this->routing->overview($this->businessId($request))]);
    }

    public function update(Request $request)
    {
        $this->authorizeManage();
        $businessId = $this->businessId($request);

        $data = $request->validate([
            'event_key' => ['required', 'string', Rule::in(RoutingService::SWITCHABLE)],
            'mode' => ['required', Rule::in([RoutingService::LEGACY, RoutingService::RULES])],
            'force' => ['nullable', 'boolean'],
        ]);
        $eventKey = $data['event_key'];

        if ($data['mode'] === RoutingService::RULES) {
            $row = collect($this->routing->overview($businessId))->firstWhere('event_key', $eventKey);

            if (! $row || $row['sending_rules'] === 0) {
                return response()->json(['success' => false,
                    'msg' => 'No active rule with an active destination for this event: nobody would receive it. Create or import rules first.'], 422);
            }
            if (empty($data['force']) && ($row['compared_7d'] === 0 || $row['mismatched_7d'] > 0)) {
                return response()->json([
                    'success' => false,
                    'needs_confirm' => true,
                    'msg' => $row['compared_7d'] === 0
                        ? 'Nothing was compared for this event in the last 7 days, so the rules are not checked yet. Switch anyway?'
                        : $row['mismatched_7d'].' of '.$row['compared_7d'].' sends in the last 7 days went to different chats than the rules would. Switch anyway?',
                ], 409);
            }
        }

        $this->routing->setMode($businessId, $eventKey, $data['mode'], optional($request->user())->id);

        return response()->json([
            'success' => true,
            'msg' => $data['mode'] === RoutingService::RULES ? 'Now sending with Rules' : 'Back to sending with Groups',
            'events' => $this->routing->overview($businessId),
        ]);
    }

    // ------------------------------------------------------------------

    protected function businessId(Request $request): int
    {
        $id = (int) $request->session()->get('user.business_id');
        if ($id <= 0) {
            abort(403, 'No business selected.');
        }

        return $id;
    }

    protected function canManage(): bool
    {
        $user = auth()->user();

        return $user && ($user->can('notification_center.groups') || $user->can('business_settings.access'));
    }

    protected function authorizeManage(): void
    {
        if (! $this->canManage()) {
            abort(403, 'Unauthorized action.');
        }
    }

    protected function authorizeView(): void
    {
        $user = auth()->user();
        if (! $user || ! ($this->canManage() || $user->can('notification_center.access'))) {
            abort(403, 'Unauthorized action.');
        }
    }
}
