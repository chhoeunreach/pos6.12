<?php

namespace Modules\NotificationCenter\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Http\Request;
use Modules\NotificationCenter\Entities\NotificationTemplate;

class NotificationTemplateController extends Controller
{
    use \Modules\NotificationCenter\Http\Controllers\Concerns\RespondsToModal;

    public function index()
    {
        $this->authorizeView();
        $templates = NotificationTemplate::latest()->paginate(25);

        // ?new=1 or ?edit=ID opens the Add/Edit modal on load (the old create/edit URLs land here).
        $open_form = null;
        if (request()->boolean('new')) {
            $open_form = 'new';
        } elseif (is_string($edit = request()->query('edit')) && ctype_digit($edit)
            && \Modules\NotificationCenter\Services\PlatformAdmin::check()
            && ($template = NotificationTemplate::find((int) $edit))) {
            // Sent whole, because the template may be on another page of the list.
            $open_form = [
                'id' => $template->id,
                'title' => $template->title,
                'module_type' => $template->module_type,
                'message_template' => $template->message_template,
                'pdf_template_view' => (string) $template->pdf_template_view,
                'active' => (bool) $template->active,
            ];
        }

        return view('notificationcenter::templates.index', compact('templates', 'open_form'));
    }

    /** The form is a modal on the Templates page now; keep this URL working. */
    public function create()
    {
        $this->authorizeWrite();

        return redirect()->route('notificationcenter.templates.index', ['new' => 1]);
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

        return $this->respondStatus(['success' => true, 'msg' => __('lang_v1.success')], redirect()->route('notificationcenter.templates.index'));
    }

    public function edit($id)
    {
        $this->authorizeWrite();
        $template = NotificationTemplate::findOrFail($id);

        return redirect()->route('notificationcenter.templates.index', ['edit' => $template->id]);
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

        return $this->respondStatus(['success' => true, 'msg' => __('lang_v1.success')], redirect()->route('notificationcenter.templates.index'));
    }

    public function destroy($id)
    {
        $this->authorizeWrite();
        NotificationTemplate::findOrFail($id)->delete();

        return $this->respondStatus(['success' => true, 'msg' => __('lang_v1.deleted_success')], redirect()->route('notificationcenter.templates.index'));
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
