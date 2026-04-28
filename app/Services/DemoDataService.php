<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\Flow;
use App\Models\FlowEdge;
use App\Models\FlowNode;
use App\Models\FlowTrigger;
use App\Models\Technician;
use App\Models\Tag;
use App\Models\Tenant;
use App\Models\WhatsAppTemplate;
use Illuminate\Support\Facades\DB;

class DemoDataService
{
    public function install(Tenant $tenant): array
    {
        return DB::transaction(function () use ($tenant) {
            $contact = Contact::updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'phone' => '919999000111',
                ],
                [
                    'name' => 'Demo Customer',
                    'meta' => [
                        'source' => 'demo',
                        'city' => 'Mumbai',
                    ],
                ]
            );

            $tag = Tag::updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'name' => 'Demo Lead',
                ],
                [
                    'color' => '#0ea5e9',
                ]
            );

            $contact->tags()->syncWithoutDetaching([
                $tag->id => ['tenant_id' => $tenant->id],
            ]);

            WhatsAppTemplate::updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'name' => 'demo_followup',
                    'language' => 'en',
                ],
                [
                    'category' => 'utility',
                    'status' => 'draft',
                    'components' => [
                        'body' => 'Hi {{name}}, thanks for testing WaFlow.',
                    ],
                ]
            );

            $flow = Flow::updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'name' => 'Demo Qualification Flow',
                ],
                [
                    'is_active' => true,
                ]
            );

            FlowEdge::where('flow_id', $flow->id)->delete();
            FlowNode::where('flow_id', $flow->id)->delete();

            $start = FlowNode::create([
                'flow_id' => $flow->id,
                'type' => 'start',
                'config' => [
                    'label' => 'Start',
                    'position' => ['x' => 120, 'y' => 160],
                ],
            ]);

            $welcome = FlowNode::create([
                'flow_id' => $flow->id,
                'type' => 'message',
                'config' => [
                    'label' => 'Welcome',
                    'text' => 'Hi! Welcome to WaFlow demo. Reply yes if you want a callback.',
                    'position' => ['x' => 360, 'y' => 160],
                ],
            ]);

            $input = FlowNode::create([
                'flow_id' => $flow->id,
                'type' => 'input',
                'config' => [
                    'label' => 'Collect Reply',
                    'key' => 'reply',
                    'position' => ['x' => 620, 'y' => 160],
                ],
            ]);

            $condition = FlowNode::create([
                'flow_id' => $flow->id,
                'type' => 'condition',
                'config' => [
                    'label' => 'Interested?',
                    'key' => 'reply',
                    'position' => ['x' => 880, 'y' => 160],
                ],
            ]);

            $yes = FlowNode::create([
                'flow_id' => $flow->id,
                'type' => 'message',
                'config' => [
                    'label' => 'Callback Confirmed',
                    'text' => 'Great, our team will call you shortly.',
                    'position' => ['x' => 1140, 'y' => 80],
                ],
            ]);

            $no = FlowNode::create([
                'flow_id' => $flow->id,
                'type' => 'message',
                'config' => [
                    'label' => 'Not Interested',
                    'text' => 'No problem. Reply anytime when you need help.',
                    'position' => ['x' => 1140, 'y' => 250],
                ],
            ]);

            $start->update(['next_node_id' => $welcome->id]);
            $welcome->update(['next_node_id' => $input->id]);
            $input->update(['next_node_id' => $condition->id]);

            FlowEdge::create([
                'flow_id' => $flow->id,
                'from_node_id' => $condition->id,
                'to_node_id' => $yes->id,
                'field' => 'reply',
                'operator' => 'contains',
                'value' => 'yes',
            ]);

            FlowEdge::create([
                'flow_id' => $flow->id,
                'from_node_id' => $condition->id,
                'to_node_id' => $no->id,
                'field' => 'reply',
                'operator' => 'contains',
                'value' => 'no',
            ]);

            $conversation = Conversation::updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'phone' => $contact->phone,
                    'channel' => 'whatsapp',
                ],
                [
                    'contact_id' => $contact->id,
                    'status' => 'open',
                    'assigned_to' => null,
                    'last_message_preview' => 'Demo conversation ready',
                    'last_message_at' => now(),
                    'unread_count' => 1,
                ]
            );

            ConversationMessage::firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'conversation_id' => $conversation->id,
                    'phone' => $contact->phone,
                    'direction' => 'inbound',
                    'body' => 'yes',
                ],
                [
                    'contact_id' => $contact->id,
                    'message_type' => 'text',
                    'delivery_status' => 'received',
                    'meta' => ['source' => 'demo'],
                ]
            );

            Technician::updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'phone' => '919900000001',
                ],
                [
                    'name' => 'Tech Mumbai 1',
                    'email' => 'tech1@waflow.test',
                    'city' => 'Mumbai',
                    'state' => 'Maharashtra',
                    'status' => 'active',
                    'skills' => ['installation', 'service'],
                ]
            );

            Technician::updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'phone' => '919900000002',
                ],
                [
                    'name' => 'Tech Mumbai 2',
                    'email' => 'tech2@waflow.test',
                    'city' => 'Mumbai',
                    'state' => 'Maharashtra',
                    'status' => 'active',
                    'skills' => ['installation'],
                ]
            );

            $powermaxFlow = app(PowermaxFlowBlueprintService::class)->install($tenant);
            FlowTrigger::updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'event_name' => 'powermax_support_event',
                    'flow_id' => $powermaxFlow->id,
                ],
                [
                    'conditions' => [],
                ]
            );

            return [
                'contact_id' => $contact->id,
                'flow_id' => $flow->id,
                'conversation_id' => $conversation->id,
                'powermax_flow_id' => $powermaxFlow->id,
            ];
        });
    }
}
