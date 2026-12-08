<?php

namespace Modules\NotificationCenter\Http\Controllers\Concerns;

use Illuminate\Http\RedirectResponse;

/**
 * Modal forms submit in the background (Accept: application/json) and stay on the tab page;
 * a plain form post (no JavaScript) still gets the redirect with a flash status.
 */
trait RespondsToModal
{
    /**
     * @param  array{success: bool, msg: string}  $status
     */
    protected function respondStatus(array $status, RedirectResponse $redirect)
    {
        if (request()->expectsJson()) {
            return response()->json([
                'success' => (bool) ($status['success'] ?? false),
                'msg' => (string) ($status['msg'] ?? ''),
            ]);
        }

        return $redirect->with('status', $status);
    }
}
