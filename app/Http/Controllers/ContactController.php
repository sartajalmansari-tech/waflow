<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\ConversationMessage;
use App\Models\MessageLog;
use App\Models\Tag;
use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ContactController extends Controller
{
    public function index(Request $request): Response
    {
        $tenant = $this->tenant($request);

        $contacts = Contact::with('tags')
            ->where('tenant_id', $tenant->id)
            ->orderBy('name')
            ->orderBy('phone')
            ->get();

        $selectedContactId = (int) $request->query('contact');
        $selectedContact = $contacts->firstWhere('id', $selectedContactId) ?? $contacts->first();

        $history = collect();
        if ($selectedContact) {
            $history = ConversationMessage::where('tenant_id', $tenant->id)
                ->where('phone', $selectedContact->phone)
                ->orderByDesc('created_at')
                ->limit(100)
                ->get([
                    'id',
                    'direction',
                    'message_type',
                    'body',
                    'created_at',
                ]);

            if ($history->isEmpty()) {
                $history = MessageLog::where('tenant_id', $tenant->id)
                    ->where('phone', $selectedContact->phone)
                    ->orderByDesc('created_at')
                    ->limit(100)
                    ->get([
                        'id',
                        'direction',
                        'message as body',
                        'created_at',
                    ]);
            }
        }

        return Inertia::render('Contacts/Index', [
            'contacts' => $contacts->map(fn (Contact $contact) => [
                'id' => $contact->id,
                'name' => $contact->name,
                'phone' => $contact->phone,
                'meta' => $contact->meta,
                'tags' => $contact->tags->map(fn (Tag $tag) => [
                    'id' => $tag->id,
                    'name' => $tag->name,
                    'color' => $tag->color,
                ])->values(),
                'updated_at' => optional($contact->updated_at)->toDateTimeString(),
            ])->values(),
            'tags' => Tag::where('tenant_id', $tenant->id)
                ->orderBy('name')
                ->get(['id', 'name', 'color']),
            'selectedContactId' => $selectedContact?->id,
            'history' => $history->map(fn ($message) => [
                'id' => $message->id,
                'direction' => $message->direction,
                'body' => $message->body,
                'message_type' => $message->message_type ?? 'text',
                'created_at' => optional($message->created_at)->toDateTimeString(),
            ])->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = $this->tenant($request);

        $data = $request->validate([
            'name' => 'nullable|string|max:255',
            'phone' => 'required|string|max:30',
            'meta' => 'nullable|array',
        ]);

        Contact::updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'phone' => $data['phone'],
            ],
            [
                'name' => $data['name'] ?? null,
                'meta' => $data['meta'] ?? [],
            ]
        );

        return back();
    }

    public function update(Request $request, Contact $contact): RedirectResponse
    {
        $tenant = $this->tenant($request);
        abort_if($contact->tenant_id !== $tenant->id, 404);

        $data = $request->validate([
            'name' => 'nullable|string|max:255',
            'phone' => 'required|string|max:30',
            'meta' => 'nullable|array',
            'tag_ids' => 'nullable|array',
            'tag_ids.*' => 'integer',
        ]);

        $contact->update([
            'name' => $data['name'] ?? null,
            'phone' => $data['phone'],
            'meta' => $data['meta'] ?? [],
        ]);

        if (array_key_exists('tag_ids', $data)) {
            $allowedTagIds = Tag::where('tenant_id', $tenant->id)
                ->whereIn('id', $data['tag_ids'] ?? [])
                ->pluck('id')
                ->all();

            $contact->tags()->sync($this->tagSyncPayload($allowedTagIds, $tenant->id));
        }

        return back();
    }

    public function destroy(Request $request, Contact $contact): RedirectResponse
    {
        $tenant = $this->tenant($request);
        abort_if($contact->tenant_id !== $tenant->id, 404);

        $contact->tags()->detach();
        $contact->delete();

        return back();
    }

    public function syncTags(Request $request, Contact $contact): RedirectResponse
    {
        $tenant = $this->tenant($request);
        abort_if($contact->tenant_id !== $tenant->id, 404);

        $data = $request->validate([
            'tag_ids' => 'nullable|array',
            'tag_ids.*' => 'integer',
        ]);

        $allowedTagIds = Tag::where('tenant_id', $tenant->id)
            ->whereIn('id', $data['tag_ids'] ?? [])
            ->pluck('id')
            ->all();

        $contact->tags()->sync($this->tagSyncPayload($allowedTagIds, $tenant->id));

        return back();
    }

    public function storeTag(Request $request): RedirectResponse
    {
        $tenant = $this->tenant($request);

        $data = $request->validate([
            'name' => 'required|string|max:100',
            'color' => 'nullable|string|max:20',
        ]);

        Tag::updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'name' => $data['name'],
            ],
            [
                'color' => $data['color'] ?: '#0ea5e9',
            ]
        );

        return back();
    }

    private function tenant(Request $request): Tenant
    {
        return $request->attributes->get('tenant');
    }

    /**
     * @param array<int> $tagIds
     * @return array<int, array{tenant_id: int}>
     */
    private function tagSyncPayload(array $tagIds, int $tenantId): array
    {
        return collect($tagIds)
            ->mapWithKeys(fn (int $tagId) => [$tagId => ['tenant_id' => $tenantId]])
            ->all();
    }
}
