<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\MessageLog;
use App\Models\Tenant;
use App\Services\WhatsAppService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class InboxController extends Controller
{
    public function index(Request $request): Response
    {
        $tenant = $this->tenant($request);

        $conversations = Conversation::with('contact')
            ->where('tenant_id', $tenant->id)
            ->orderByDesc('last_message_at')
            ->orderByDesc('updated_at')
            ->get();

        $selectedConversationId = (int) $request->query('conversation');
        $selectedConversation = $conversations->firstWhere('id', $selectedConversationId) ?? $conversations->first();

        $messages = collect();
        if ($selectedConversation) {
            $messages = ConversationMessage::where('tenant_id', $tenant->id)
                ->where('conversation_id', $selectedConversation->id)
                ->orderBy('created_at')
                ->get();
        }

        return Inertia::render('Inbox/Index', [
            'conversations' => $conversations->map(fn (Conversation $conversation) => [
                'id' => $conversation->id,
                'phone' => $conversation->phone,
                'status' => $conversation->status,
                'channel' => $conversation->channel,
                'assigned_to' => $conversation->assigned_to,
                'last_message_preview' => $conversation->last_message_preview,
                'last_message_at' => optional($conversation->last_message_at)->toDateTimeString(),
                'unread_count' => $conversation->unread_count,
                'contact' => $conversation->contact ? [
                    'id' => $conversation->contact->id,
                    'name' => $conversation->contact->name,
                    'phone' => $conversation->contact->phone,
                ] : null,
            ])->values(),
            'selectedConversationId' => $selectedConversation?->id,
            'messages' => $messages->map(fn (ConversationMessage $message) => [
                'id' => $message->id,
                'direction' => $message->direction,
                'message_type' => $message->message_type,
                'delivery_status' => $message->delivery_status,
                'delivery_error' => $message->delivery_error,
                'body' => $message->body,
                'created_at' => optional($message->created_at)->toDateTimeString(),
            ])->values(),
        ]);
    }

    public function startConversation(Request $request): RedirectResponse
    {
        $tenant = $this->tenant($request);

        $data = $request->validate([
            'phone' => 'required|string|max:30',
            'name' => 'nullable|string|max:255',
        ]);

        $contact = Contact::firstOrCreate(
            [
                'tenant_id' => $tenant->id,
                'phone' => $data['phone'],
            ],
            [
                'name' => $data['name'] ?? null,
                'meta' => [],
            ]
        );

        $conversation = Conversation::firstOrCreate(
            [
                'tenant_id' => $tenant->id,
                'phone' => $contact->phone,
                'channel' => 'whatsapp',
            ],
            [
                'contact_id' => $contact->id,
                'status' => 'open',
                'last_message_preview' => null,
                'last_message_at' => null,
                'unread_count' => 0,
            ]
        );

        return redirect()->route('inbox.index', ['conversation' => $conversation->id]);
    }

    public function sendMessage(Request $request, Conversation $conversation): RedirectResponse
    {
        $tenant = $this->tenant($request);
        abort_if($conversation->tenant_id !== $tenant->id, 404);

        $data = $request->validate([
            'body' => 'required|string|max:5000',
        ]);

        $message = ConversationMessage::create([
            'tenant_id' => $tenant->id,
            'conversation_id' => $conversation->id,
            'contact_id' => $conversation->contact_id,
            'phone' => $conversation->phone,
            'direction' => 'outbound',
            'message_type' => 'text',
            'delivery_status' => 'queued',
            'body' => $data['body'],
            'meta' => [
                'source' => 'inbox',
            ],
            'sent_at' => Carbon::now(),
        ]);

        $conversation->update([
            'last_message_preview' => $message->body,
            'last_message_at' => $message->created_at,
        ]);

        MessageLog::create([
            'tenant_id' => $tenant->id,
            'phone' => $conversation->phone,
            'message' => $message->body,
            'direction' => 'outbound',
        ]);

        $result = app(WhatsAppService::class)->sendText($conversation->phone, $message->body, $tenant);

        $message->update([
            'provider_message_id' => $result['provider_message_id'] ?? null,
            'delivery_status' => ($result['ok'] ?? false) ? 'sent' : 'failed',
            'delivery_error' => ($result['ok'] ?? false) ? null : ($result['error'] ?? 'Unable to send WhatsApp message.'),
            'meta' => array_merge($message->meta ?? [], [
                'wa_status' => $result['status'] ?? null,
                'wa_response' => $result['body'] ?? null,
            ]),
        ]);

        if (!($result['ok'] ?? false)) {
            return back()->withErrors([
                'whatsapp' => $result['error'] ?? 'Unable to send WhatsApp message.',
            ]);
        }

        return back();
    }

    public function updateStatus(Request $request, Conversation $conversation): RedirectResponse
    {
        $tenant = $this->tenant($request);
        abort_if($conversation->tenant_id !== $tenant->id, 404);

        $data = $request->validate([
            'status' => 'required|in:open,closed,pending',
        ]);

        $conversation->update([
            'status' => $data['status'],
        ]);

        return back();
    }

    private function tenant(Request $request): Tenant
    {
        return $request->attributes->get('tenant');
    }
}
