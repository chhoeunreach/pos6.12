<?php

namespace Modules\NotificationCenter\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Http\Request;
use Modules\NotificationCenter\Entities\NotificationTemplate;

class NotificationTemplateController extends Controller
{
    public function index()
    {
        $this->authorizeView();
        $templates = NotificationTemplate::latest()->paginate(25);

        return view('notificationcenter::templates.index', compact('templates'));
    }

    public function create()
    {
        $this->authorizeWrite();
        return view('notificationcenter::templates.create');
    }

    public function store(Request $request)
    {
        $this->authorizeWrite();
        $data = $request->validate([
            'module_type' => 'required|string|max:100',
            'title' => 'required|string|max:255',
            'message_template' => 'required|string',
            'pdf_template_view' => 'nullable|string|max:255',
            'active' => 'boolean',
        ]);

        $data['active'] = $request->boolean('active', true);

        NotificationTemplate::create($data);

        return redirect()->route('notificationcenter.templates.index')
            ->with('status', ['success' => true, 'msg' => __('lang_v1.success')]);
    }

    public function edit($id)
    {
        $this->authorizeWrite();
        $template = NotificationTemplate::findOrFail($id);

        return view('notificationcenter::templates.edit', compact('template'));
    }

    public function update(Request $request, $id)
    {
        $this->authorizeWrite();
        $template = NotificationTemplate::findOrFail($id);

        $data = $request->validate([
            'module_type' => 'required|string|max:100',
            'title' => 'required|string|max:255',
            'message_template' => 'required|string',
            'pdf_template_view' => 'nullable|string|max:255',
            'active' => 'boolean',
        ]);

        $data['active'] = $request->boolean('active', true);

        $template->update($data);

        return redirect()->route('notificationcenter.templates.index')
            ->with('status', ['success' => true, 'msg' => __('lang_v1.success')]);
    }

    public function destroy($id)
    {
        $this->authorizeWrite();
        NotificationTemplate::findOrFail($id)->delete();

        return redirect()->route('notificationcenter.templates.index')
            ->with('status', ['success' => true, 'msg' => __('lang_v1.deleted_success')]);
    }

    /**
     * Templates are shared by every business (no business_id) and choose a server view for the PDF,
     * so only the platform admin may create, change or delete them.
     */
    protected function authorizeWrite(): void
    {
        if (! \Modules\NotificationCenter\Services\PlatformAdmin::check()) {
            abort(403, 'Only the platform administrator can change shared templates.');
        }
    }

    protected function authorizeView(): void
    {
        $user = auth()->user();
        if (! $user || ! ($user->can('notification_center.templates') || $user->can('notification_center.access')
            || $user->can('business_settings.access'))) {
            abort(403, 'Unauthorized action.');
        }
    }
}
