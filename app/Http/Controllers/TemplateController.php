<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\WhatsAppTemplate;
use App\Models\WhatsAppChannel;
use App\Services\WhatsAppService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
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
                'meta_template_id' => $template->meta_template_id,
                'components' => $template->components,
                'approved_at' => optional($template->approved_at)->toDateTimeString(),
                'synced_at' => optional($template->synced_at)->toDateTimeString(),
                'last_synced_from_meta_at' => optional($template->last_synced_from_meta_at)->toDateTimeString(),
                'last_error' => $template->last_error,
                'external_status_reason' => $template->external_status_reason,
                'updated_at' => optional($template->updated_at)->toDateTimeString(),
            ])
            ->values();

        $defaultChannel = WhatsAppChannel::where('tenant_id', $tenant->id)
            ->where('is_default', true)
            ->first();

        return Inertia::render('Templates/Index', [
            'templates' => $templates,
            'metaConnected' => (
                filled($defaultChannel?->whatsapp_access_token) && filled($defaultChannel?->whatsapp_business_account_id)
            ) || (filled($tenant->whatsapp_access_token) && filled($tenant->whatsapp_business_account_id)),
            'metaBusinessAccountId' => $defaultChannel?->whatsapp_business_account_id ?: $tenant->whatsapp_business_account_id,
            'metaChannel' => $defaultChannel ? [
                'id' => $defaultChannel->id,
                'name' => $defaultChannel->name,
                'channel_key' => $defaultChannel->channel_key,
            ] : null,
        ]);
    }

    public function store(Request $request, WhatsAppService $whatsApp): RedirectResponse
    {
        $tenant = $this->tenant($request);

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'language' => 'nullable|string|max:10',
            'category' => 'nullable|string|max:50',
            'body' => 'required|string|max:5000',
            'submit_to_meta' => 'nullable|boolean',
        ]);

        $template = WhatsAppTemplate::updateOrCreate(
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
                'last_error' => null,
                'external_status_reason' => null,
            ]
        );

        $shouldSubmit = (bool) ($data['submit_to_meta'] ?? false);
        if (!$shouldSubmit) {
            return back()->with('success', 'Template saved in local workspace.');
        }

        return $this->submitToMeta($tenant, $template, $whatsApp);
    }

    public function update(Request $request, WhatsAppTemplate $template): RedirectResponse
    {
        $tenant = $this->tenant($request);
        abort_if($template->tenant_id !== $tenant->id, 404);

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'language' => 'nullable|string|max:10',
            'category' => 'nullable|string|max:50',
            'body' => 'nullable|string|max:5000',
        ]);

        $template->update([
            'name' => $data['name'],
            'language' => $data['language'] ?? $template->language,
            'category' => $data['category'] ?? $template->category,
            'status' => $template->status ?: 'draft',
            'components' => [
                'body' => $data['body'] ?? data_get($template->components, 'body', ''),
            ],
        ]);

        return back()->with('success', 'Template updated.');
    }

    public function destroy(Request $request, WhatsAppTemplate $template): RedirectResponse
    {
        $tenant = $this->tenant($request);
        abort_if($template->tenant_id !== $tenant->id, 404);

        $template->delete();

        return back()->with('success', 'Template deleted.');
    }

    public function sync(Request $request, WhatsAppTemplate $template, WhatsAppService $whatsApp): RedirectResponse
    {
        $tenant = $this->tenant($request);
        abort_if($template->tenant_id !== $tenant->id, 404);

        return $this->submitToMeta($tenant, $template, $whatsApp);
    }

    public function syncFromMeta(Request $request, WhatsAppService $whatsApp): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $result = $whatsApp->fetchTemplates($tenant);

        if (!($result['ok'] ?? false)) {
            return back()->withErrors([
                'templates' => $result['message'] ?? 'Unable to fetch templates from Meta.',
            ]);
        }

        $syncedCount = 0;
        foreach ((array) ($result['templates'] ?? []) as $metaTemplate) {
            if (!is_array($metaTemplate)) {
                continue;
            }

            $name = trim((string) data_get($metaTemplate, 'name', ''));
            $language = trim((string) data_get($metaTemplate, 'language', ''));
            if ($name === '' || $language === '') {
                continue;
            }

            $status = $whatsApp->normalizeTemplateStatus((string) data_get($metaTemplate, 'status', ''));

            $record = WhatsAppTemplate::where('tenant_id', $tenant->id)
                ->where(function ($query) use ($metaTemplate, $name, $language) {
                    $metaId = trim((string) data_get($metaTemplate, 'id', ''));
                    if ($metaId !== '') {
                        $query->where('meta_template_id', $metaId)
                            ->orWhere(function ($fallback) use ($name, $language) {
                                $fallback->where('name', $name)->where('language', $language);
                            });

                        return;
                    }

                    $query->where('name', $name)->where('language', $language);
                })
                ->first();

            $payload = [
                'tenant_id' => $tenant->id,
                'name' => $name,
                'language' => $language,
                'category' => strtolower(trim((string) data_get($metaTemplate, 'category', 'utility'))) ?: 'utility',
                'status' => $status,
                'meta_template_id' => data_get($metaTemplate, 'id'),
                'components' => [
                    'body' => $this->extractMetaTemplateBody($metaTemplate),
                    'raw_components' => data_get($metaTemplate, 'components', []),
                ],
                'synced_at' => Carbon::now(),
                'last_synced_from_meta_at' => Carbon::now(),
                'last_error' => null,
                'external_status_reason' => data_get($metaTemplate, 'rejected_reason'),
                'approved_at' => $status === 'approved' ? Carbon::now() : null,
            ];

            if ($record) {
                $record->update($payload);
            } else {
                WhatsAppTemplate::create($payload);
            }

            $syncedCount++;
        }

        return back()->with('success', "Fetched and synced {$syncedCount} template(s) from Meta.");
    }

    private function tenant(Request $request): Tenant
    {
        return $request->attributes->get('tenant');
    }

    private function submitToMeta(Tenant $tenant, WhatsAppTemplate $template, WhatsAppService $whatsApp): RedirectResponse
    {
        $result = $whatsApp->submitTemplateForApproval($template, $tenant);
        $status = $whatsApp->normalizeTemplateStatus((string) ($result['template_status'] ?? 'pending'));

        $template->update([
            'meta_template_id' => $result['meta_template_id'] ?: $template->meta_template_id,
            'status' => $result['ok'] ? $status : 'sync_failed',
            'approved_at' => $status === 'approved' ? ($template->approved_at ?: Carbon::now()) : null,
            'synced_at' => Carbon::now(),
            'last_synced_from_meta_at' => Carbon::now(),
            'last_error' => $result['ok'] ? null : ($result['message'] ?? 'Meta submission failed.'),
            'external_status_reason' => (string) data_get($result, 'body.error.error_data.details', ''),
        ]);

        if (!($result['ok'] ?? false)) {
            return back()->withErrors([
                'templates' => $result['message'] ?? 'Unable to submit template to Meta.',
            ]);
        }

        return back()->with('success', 'Template submitted to Meta for approval.');
    }

    private function extractMetaTemplateBody(array $metaTemplate): string
    {
        $components = data_get($metaTemplate, 'components', []);
        if (!is_array($components)) {
            return '';
        }

        foreach ($components as $component) {
            if (!is_array($component)) {
                continue;
            }

            if (strtoupper((string) ($component['type'] ?? '')) === 'BODY') {
                return (string) ($component['text'] ?? '');
            }
        }

        return '';
    }
}
