<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\MessageLog;
use App\Models\Tenant;
use App\Models\WhatsAppChannel;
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

        $conversations = Conversation::with('contact', 'whatsAppChannel')
            ->where('tenant_id', $tenant->id)
            ->orderByDesc('last_message_at')
            ->orderByDesc('updated_at')
            ->get();

        $selectedConversationId = (int) $request->query('conversation');
        $selectedConversation = $conversations->firstWhere('id', $selectedConversationId) ?? $conversations->first();

        if ($selectedConversation && (int) $selectedConversation->unread_count > 0) {
            $selectedConversation->update(['unread_count' => 0]);
            $selectedConversation->refresh();
        }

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
                'whatsapp_channel_id' => $conversation->whatsapp_channel_id,
                'whatsapp_channel' => $conversation->whatsAppChannel ? [
                    'id' => $conversation->whatsAppChannel->id,
                    'name' => $conversation->whatsAppChannel->name,
                    'channel_key' => $conversation->whatsAppChannel->channel_key,
                ] : null,
                'assigned_to' => $conversation->assigned_to,
                'last_message_preview' => $conversation->last_message_preview,
                'last_message_at' => optional($conversation->last_message_at)->toDateTimeString(),
                'unread_count' => $selectedConversation && $selectedConversation->id === $conversation->id
                    ? 0
                    : $conversation->unread_count,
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
                'provider_message_id' => $message->provider_message_id,
                'read_at' => optional($message->read_at)->toDateTimeString(),
                'sent_at' => optional($message->sent_at)->toDateTimeString(),
                'source' => data_get($message->meta, 'source'),
                'node_type' => data_get($message->meta, 'node_type'),
                'template_name' => data_get($message->meta, 'template_name'),
                'created_at' => optional($message->created_at)->toDateTimeString(),
            ])->values(),
            'channels' => WhatsAppChannel::where('tenant_id', $tenant->id)
                ->where('is_active', true)
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get(['id', 'name', 'channel_key', 'is_default'])
                ->map(fn (WhatsAppChannel $channel) => [
                    'id' => $channel->id,
                    'name' => $channel->name,
                    'channel_key' => $channel->channel_key,
                    'is_default' => (bool) $channel->is_default,
                ])
                ->values(),
        ]);
    }

    public function startConversation(Request $request): RedirectResponse
    {
        $tenant = $this->tenant($request);

        $data = $request->validate([
            'phone' => 'required|string|max:30',
            'name' => 'nullable|string|max:255',
            'whatsapp_channel_id' => 'nullable|integer',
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

        $channelId = $this->resolveChannelId($tenant, $data['whatsapp_channel_id'] ?? null);

        $conversation = Conversation::firstOrCreate(
            [
                'tenant_id' => $tenant->id,
                'phone' => $contact->phone,
                'channel' => 'whatsapp',
                'whatsapp_channel_id' => $channelId,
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
            'whatsapp_channel_id' => $conversation->whatsapp_channel_id,
            'delivery_status' => 'queued',
            'body' => $data['body'],
            'meta' => [
                'source' => 'inbox',
                'channel_id' => $conversation->whatsapp_channel_id,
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

        $channel = $conversation->whatsAppChannel;
        $result = app(WhatsAppService::class)->sendText(
            $conversation->phone,
            $message->body,
            $tenant,
            $channel
        );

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

    private function resolveChannelId(Tenant $tenant, mixed $channelId): ?int
    {
        $id = (int) $channelId;
        if ($id > 0) {
            $exists = WhatsAppChannel::where('tenant_id', $tenant->id)
                ->where('id', $id)
                ->exists();
            if ($exists) {
                return $id;
            }
        }

        $default = WhatsAppChannel::where('tenant_id', $tenant->id)
            ->where('is_default', true)
            ->value('id');

        return $default ? (int) $default : null;
    }
}
