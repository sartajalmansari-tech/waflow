<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\WhatsAppTemplate;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TemplateController extends Controller
{
    public function index(Request $request): Response
    {
        $tenant = $this->tenant($request);

        $templates = WhatsAppTemplate::where('tenant_id', $tenant->id)
            ->latest('updated_at')
            ->get()
            ->map(fn (WhatsAppTemplate $template) => [
                'id' => $template->id,
                'name' => $template->name,
                'language' => $template->language,
                'category' => $template->category,
                'status' => $template->status,
                'components' => $template->components,
                'approved_at' => optional($template->approved_at)->toDateTimeString(),
                'synced_at' => optional($template->synced_at)->toDateTimeString(),
                'updated_at' => optional($template->updated_at)->toDateTimeString(),
            ])
            ->values();

        return Inertia::render('Templates/Index', [
            'templates' => $templates,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = $this->tenant($request);

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'language' => 'nullable|string|max:10',
            'category' => 'nullable|string|max:50',
            'body' => 'nullable|string|max:5000',
        ]);

        WhatsAppTemplate::updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'name' => $data['name'],
                'language' => $data['language'] ?? 'en',
            ],
            [
                'category' => $data['category'] ?? 'utility',
                'status' => 'draft',
                'components' => [
                    'body' => $data['body'] ?? '',
                ],
            ]
        );

        return back();
    }

    public function update(Request $request, WhatsAppTemplate $template): RedirectResponse
    {
        $tenant = $this->tenant($request);
        abort_if($template->tenant_id !== $tenant->id, 404);

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'language' => 'nullable|string|max:10',
            'category' => 'nullable|string|max:50',
            'status' => 'nullable|string|max:50',
            'body' => 'nullable|string|max:5000',
        ]);

        $template->update([
            'name' => $data['name'],
            'language' => $data['language'] ?? $template->language,
            'category' => $data['category'] ?? $template->category,
            'status' => $data['status'] ?? $template->status,
            'components' => [
                'body' => $data['body'] ?? data_get($template->components, 'body', ''),
            ],
        ]);

        return back();
    }

    public function destroy(Request $request, WhatsAppTemplate $template): RedirectResponse
    {
        $tenant = $this->tenant($request);
        abort_if($template->tenant_id !== $tenant->id, 404);

        $template->delete();

        return back();
    }

    public function sync(Request $request, WhatsAppTemplate $template): RedirectResponse
    {
        $tenant = $this->tenant($request);
        abort_if($template->tenant_id !== $tenant->id, 404);

        // Placeholder sync action for Meta API integration.
        $template->update([
            'status' => 'approved',
            'approved_at' => $template->approved_at ?: Carbon::now(),
            'synced_at' => Carbon::now(),
            'last_error' => null,
        ]);

        return back();
    }

    private function tenant(Request $request): Tenant
    {
        return $request->attributes->get('tenant');
    }
}
