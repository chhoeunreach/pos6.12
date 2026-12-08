<?php

namespace Modules\NotificationCenter\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Modules\NotificationCenter\Services\GroupDirectionService;

/**
 * Add / rename / delete the "Group" options used by Notification Center groups.
 */
class GroupDirectionController extends Controller
{
    public function index()
    {
        $directions = GroupDirectionService::all();
        $usage = GroupDirectionService::usage();

        return view('notificationcenter::directions.index', compact('directions', 'usage'));
    }

    /**
     * JSON list used to populate the "Manage Group" modal.
     */
    public function list()
    {
        return response()->json([
            'success' => true,
            'msg' => '',
            'directions' => $this->directionsPayload(),
        ]);
    }

    public function store(Request $request)
    {
        try {
            $data = $request->validate(['name' => 'required|string|max:100']);
        } catch (ValidationException $e) {
            return $this->validationFailure($request, $e);
        }

        if ($this->nameTaken($data['name'])) {
            if ($this->wantsJson($request)) {
                return $this->jsonResponse(false, 'Group name already exists', 422);
            }

            return back()->withInput()->with('status', ['success' => false, 'msg' => 'Group name already exists']);
        }

        GroupDirectionService::add($data['name']);

        if ($this->wantsJson($request)) {
            return $this->jsonResponse(true, __('lang_v1.success'));
        }

        return redirect()->route('notificationcenter.directions.index')
            ->with('status', ['success' => true, 'msg' => __('lang_v1.success')]);
    }

    public function update(Request $request, string $code)
    {
        try {
            $data = $request->validate(['name' => 'required|string|max:100']);
        } catch (ValidationException $e) {
            return $this->validationFailure($request, $e);
        }

        if ($this->nameTaken($data['name'], $code)) {
            if ($this->wantsJson($request)) {
                return $this->jsonResponse(false, 'Group name already exists', 422);
            }

            return back()->with('status', ['success' => false, 'msg' => 'Group name already exists']);
        }

        $ok = GroupDirectionService::rename($code, $data['name']);

        if ($this->wantsJson($request)) {
            return $this->jsonResponse($ok, $ok ? __('lang_v1.updated_success') : 'Group not found', $ok ? 200 : 422);
        }

        return redirect()->route('notificationcenter.directions.index')
            ->with('status', ['success' => $ok, 'msg' => $ok ? __('lang_v1.updated_success') : 'Group not found']);
    }

    public function destroy(Request $request, string $code)
    {
        $moved = GroupDirectionService::delete($code);

        if ($moved === false) {
            if ($this->wantsJson($request)) {
                return $this->jsonResponse(false, 'This group is built-in and cannot be deleted', 422);
            }

            return redirect()->route('notificationcenter.directions.index')
                ->with('status', ['success' => false, 'msg' => 'This group is built-in and cannot be deleted']);
        }

        $msg = __('lang_v1.deleted_success').($moved ? " ($moved → Both / All)" : '');

        if ($this->wantsJson($request)) {
            return $this->jsonResponse(true, $msg);
        }

        return redirect()->route('notificationcenter.directions.index')
            ->with('status', ['success' => true, 'msg' => $msg]);
    }

    protected function wantsJson(Request $request): bool
    {
        return $request->ajax() || $request->wantsJson();
    }

    protected function validationFailure(Request $request, ValidationException $e)
    {
        if ($this->wantsJson($request)) {
            return $this->jsonResponse(false, $e->validator->errors()->first(), 422);
        }

        throw $e;
    }

    protected function jsonResponse(bool $success, string $msg, int $status = 200)
    {
        return response()->json([
            'success' => $success,
            'msg' => $msg,
            'directions' => $this->directionsPayload(),
        ], $status);
    }

    /**
     * @return array<int, array{code:string, name:string, system:bool, used:int}>
     */
    protected function directionsPayload(): array
    {
        $usage = GroupDirectionService::usage();

        $directions = [];
        foreach (GroupDirectionService::all() as $code => $row) {
            $directions[] = [
                'code' => $code,
                'name' => $row['name'],
                'system' => (bool) $row['system'],
                'used' => (int) ($usage[$code] ?? 0),
            ];
        }

        return $directions;
    }

    protected function nameTaken(string $name, ?string $exceptCode = null): bool
    {
        $name = mb_strtolower(trim($name));
        foreach (GroupDirectionService::all() as $code => $row) {
            if ($code !== $exceptCode && mb_strtolower($row['name']) === $name) {
                return true;
            }
        }

        return false;
    }
}
