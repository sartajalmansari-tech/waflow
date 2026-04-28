<?php

namespace App\Services;

use App\Models\Flow;
use App\Models\FlowEdge;
use App\Models\FlowNode;
use App\Models\Tenant;
use App\Models\WhatsAppTemplate;
use Illuminate\Support\Facades\DB;

class PowermaxFlowBlueprintService
{
    public function install(Tenant $tenant): Flow
    {
        return DB::transaction(function () use ($tenant) {
            $this->ensureTemplates($tenant);

            $flow = Flow::updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'name' => 'Powermax Support Journey',
                ],
                [
                    'is_active' => true,
                ]
            );

            FlowEdge::where('flow_id', $flow->id)->delete();
            FlowNode::where('flow_id', $flow->id)->delete();

            $nodes = [];
            $make = function (string $key, string $type, array $config = []) use ($flow, &$nodes) {
                $node = FlowNode::create([
                    'flow_id' => $flow->id,
                    'type' => $type,
                    'config' => $config + ['label' => ucfirst(str_replace('_', ' ', $key))],
                    'next_node_id' => null,
                ]);
                $nodes[$key] = $node;

                return $node;
            };

            $make('start', 'start');
            $make('welcome_template', 'template', ['template_name' => 'powermax_welcome']);
            $make('welcome_reply', 'input', ['key' => 'welcome_choice']);
            $make('sales_redirect', 'message', ['text' => 'Sales team WhatsApp: +91-9000000002. Type sales to start sales journey.']);

            $make('support_template', 'template', ['template_name' => 'powermax_support_type']);
            $make('support_reply', 'input', ['key' => 'support_choice']);

            $make('existing_ticket_template', 'template', ['template_name' => 'powermax_existing_ticket']);
            $make('existing_ticket_reply', 'input', ['key' => 'has_existing_ticket']);

            $make('new_ticket_form_prompt', 'message', ['text' => 'Share details in JSON or key:value format. Required: name,email,contact,product,qty,purchase_date,delivery_date,invoice_url,purchase_from,address,city,state,pincode']);
            $make('new_ticket_form', 'form', ['key' => 'form', 'fields' => ['name', 'email', 'contact', 'product', 'qty', 'purchase_date', 'delivery_date', 'invoice_url', 'purchase_from', 'address', 'city', 'state', 'pincode']]);
            $make('create_ticket_action', 'action', ['action' => 'create_ticket', 'source_key' => 'form', 'store_key' => 'ticket']);
            $make('sync_ticket_condition', 'condition');
            $make('sync_ticket_api', 'api_request', [
                'method' => 'POST',
                'url' => '{{crm_update_url}}',
                'headers' => ['Content-Type' => 'application/json'],
                'body' => [
                    'ticket_number' => '{{ticket.ticket_number}}',
                    'status' => '{{ticket.status}}',
                    'source' => 'waflow',
                ],
                'store_as' => 'crm_sync_response',
            ]);

            $make('ticket_number_prompt', 'message', ['text' => 'Enter your ticket number.']);
            $make('ticket_number_input', 'input', ['key' => 'ticket_number']);
            $make('lookup_ticket_action', 'action', ['action' => 'lookup_ticket', 'ticket_number_key' => 'ticket_number', 'store_key' => 'ticket']);
            $make('lookup_result_condition', 'condition');
            $make('ticket_not_found_message', 'message', ['text' => 'Ticket not found. Please re-check and send valid ticket number.']);

            $make('installation_video', 'message', ['text' => 'Watch the installation video here: https://youtu.be/tr6TWQmawMk?si=QsNWLPL6YNALswso']);
            $make('install_mode_template', 'template', ['template_name' => 'powermax_install_mode']);
            $make('install_mode_reply', 'input', ['key' => 'install_mode']);

            $make('payment_check_template', 'template', ['template_name' => 'powermax_payment_check']);
            $make('payment_check_reply', 'input', ['key' => 'payment_done']);
            $make('payment_reference_prompt', 'message', ['text' => 'Enter payment reference number and snapshot URL in format ref:xxxx image:https://...']);
            $make('payment_reference_form', 'form', ['key' => 'payment', 'fields' => ['ref', 'image']]);
            $make('payment_status_message', 'message', ['text' => 'Your payment verification is under process.']);

            $make('charges_message', 'message', ['text' => 'Installation charges are based on your product and location. Proceed payment from this link: {{payment_link}}']);

            $make('available_slots_free_action', 'action', ['action' => 'available_slots', 'store_key' => 'available_slots_free', 'days' => 10]);
            $make('slot_prompt_free', 'message', ['text' => 'Choose slot and send datetime (YYYY-MM-DD HH:MM). Available slots: {{available_slots_free}}']);
            $make('slot_input_free', 'input', ['key' => 'preferred_slot']);
            $make('book_slot_free_action', 'action', ['action' => 'book_slot', 'ticket_key' => 'ticket', 'slot_key' => 'preferred_slot', 'booking_type' => 'free_video', 'store_key' => 'booking']);

            $make('available_slots_paid_action', 'action', ['action' => 'available_slots', 'store_key' => 'available_slots_paid', 'days' => 10]);
            $make('slot_prompt_paid', 'message', ['text' => 'Choose slot and send datetime (YYYY-MM-DD HH:MM). Available slots: {{available_slots_paid}}']);
            $make('slot_input_paid', 'input', ['key' => 'preferred_slot']);
            $make('book_slot_paid_action', 'action', ['action' => 'book_slot', 'ticket_key' => 'ticket', 'slot_key' => 'preferred_slot', 'booking_type' => 'paid_on_site', 'store_key' => 'booking']);

            $make('reschedule_template', 'template', ['template_name' => 'powermax_reschedule']);
            $make('reschedule_reply', 'input', ['key' => 'reschedule_choice']);
            $make('reschedule_mode_condition', 'condition');
            $make('slot_prompt_reschedule_free', 'message', ['text' => 'Share new slot datetime (YYYY-MM-DD HH:MM) for free installation support.']);
            $make('slot_input_reschedule_free', 'input', ['key' => 'preferred_slot']);
            $make('reschedule_slot_free_action', 'action', ['action' => 'reschedule_slot', 'ticket_key' => 'ticket', 'slot_key' => 'preferred_slot', 'booking_type' => 'free_video', 'store_key' => 'booking']);
            $make('slot_prompt_reschedule_paid', 'message', ['text' => 'Share new slot datetime (YYYY-MM-DD HH:MM) for paid onsite installation.']);
            $make('slot_input_reschedule_paid', 'input', ['key' => 'preferred_slot']);
            $make('reschedule_slot_paid_action', 'action', ['action' => 'reschedule_slot', 'ticket_key' => 'ticket', 'slot_key' => 'preferred_slot', 'booking_type' => 'paid_on_site', 'store_key' => 'booking']);

            $make('issue_otp_action', 'action', ['action' => 'issue_service_otp', 'booking_key' => 'booking', 'store_key' => 'booking']);
            $make('otp_sent_message', 'message', ['text' => 'Service OTP generated. Share this OTP only after installation is complete: {{service_otp}}']);
            $make('completion_prompt', 'message', ['text' => 'Technician should submit OTP and customer confirmation via API.']);

            $make('service_support_template', 'template', ['template_name' => 'powermax_service_support']);
            $make('service_support_reply', 'input', ['key' => 'service_support_choice']);
            $make('service_ticket_update_prompt', 'message', ['text' => 'Enter ticket number for latest update.']);
            $make('service_ticket_update_input', 'input', ['key' => 'ticket_number']);
            $make('service_lookup_action', 'action', ['action' => 'lookup_ticket', 'ticket_number_key' => 'ticket_number', 'store_key' => 'ticket']);
            $make('service_status_message', 'message', ['text' => 'Latest ticket status: {{ticket.status}}']);
            $make('agent_connect_message', 'message', ['text' => 'Tap to connect with support agent: https://wa.me/919000000003']);

            $make('other_queries_template', 'template', ['template_name' => 'powermax_other_query']);
            $make('other_query_form', 'form', ['key' => 'form', 'fields' => ['topic', 'name', 'phone', 'message']]);
            $make('other_query_ticket_action', 'action', ['action' => 'create_ticket', 'source_key' => 'form', 'store_key' => 'ticket']);
            $make('ticket_created_message', 'message', ['text' => 'Your ticket is created. Ticket number: {{ticket.ticket_number}}']);

            $this->connect($nodes['start'], $nodes['welcome_template']);
            $this->connect($nodes['welcome_template'], $nodes['welcome_reply']);

            $this->connect($nodes['support_template'], $nodes['support_reply']);
            $this->connect($nodes['existing_ticket_template'], $nodes['existing_ticket_reply']);
            $this->connect($nodes['new_ticket_form_prompt'], $nodes['new_ticket_form']);
            $this->connect($nodes['new_ticket_form'], $nodes['create_ticket_action']);
            $this->connect($nodes['create_ticket_action'], $nodes['sync_ticket_condition']);
            $this->connect($nodes['sync_ticket_api'], $nodes['installation_video']);
            $this->connect($nodes['ticket_number_prompt'], $nodes['ticket_number_input']);
            $this->connect($nodes['ticket_number_input'], $nodes['lookup_ticket_action']);
            $this->connect($nodes['lookup_ticket_action'], $nodes['lookup_result_condition']);
            $this->connect($nodes['ticket_not_found_message'], $nodes['ticket_number_prompt']);
            $this->connect($nodes['installation_video'], $nodes['install_mode_template']);
            $this->connect($nodes['install_mode_template'], $nodes['install_mode_reply']);
            $this->connect($nodes['payment_check_template'], $nodes['payment_check_reply']);
            $this->connect($nodes['payment_reference_prompt'], $nodes['payment_reference_form']);
            $this->connect($nodes['payment_reference_form'], $nodes['payment_status_message']);
            $this->connect($nodes['payment_status_message'], $nodes['available_slots_paid_action']);
            $this->connect($nodes['charges_message'], $nodes['available_slots_paid_action']);

            $this->connect($nodes['available_slots_free_action'], $nodes['slot_prompt_free']);
            $this->connect($nodes['slot_prompt_free'], $nodes['slot_input_free']);
            $this->connect($nodes['slot_input_free'], $nodes['book_slot_free_action']);
            $this->connect($nodes['book_slot_free_action'], $nodes['reschedule_template']);

            $this->connect($nodes['available_slots_paid_action'], $nodes['slot_prompt_paid']);
            $this->connect($nodes['slot_prompt_paid'], $nodes['slot_input_paid']);
            $this->connect($nodes['slot_input_paid'], $nodes['book_slot_paid_action']);
            $this->connect($nodes['book_slot_paid_action'], $nodes['reschedule_template']);

            $this->connect($nodes['reschedule_template'], $nodes['reschedule_reply']);
            $this->connect($nodes['slot_prompt_reschedule_free'], $nodes['slot_input_reschedule_free']);
            $this->connect($nodes['slot_input_reschedule_free'], $nodes['reschedule_slot_free_action']);
            $this->connect($nodes['reschedule_slot_free_action'], $nodes['issue_otp_action']);
            $this->connect($nodes['slot_prompt_reschedule_paid'], $nodes['slot_input_reschedule_paid']);
            $this->connect($nodes['slot_input_reschedule_paid'], $nodes['reschedule_slot_paid_action']);
            $this->connect($nodes['reschedule_slot_paid_action'], $nodes['issue_otp_action']);
            $this->connect($nodes['issue_otp_action'], $nodes['otp_sent_message']);
            $this->connect($nodes['otp_sent_message'], $nodes['completion_prompt']);

            $this->connect($nodes['service_support_template'], $nodes['service_support_reply']);
            $this->connect($nodes['service_ticket_update_prompt'], $nodes['service_ticket_update_input']);
            $this->connect($nodes['service_ticket_update_input'], $nodes['service_lookup_action']);
            $this->connect($nodes['service_lookup_action'], $nodes['service_status_message']);

            $this->connect($nodes['other_queries_template'], $nodes['other_query_form']);
            $this->connect($nodes['other_query_form'], $nodes['other_query_ticket_action']);
            $this->connect($nodes['other_query_ticket_action'], $nodes['ticket_created_message']);

            $this->edge($flow, $nodes['welcome_reply'], $nodes['support_template'], 'welcome_choice', 'contains', 'service support');
            $this->edge($flow, $nodes['welcome_reply'], $nodes['sales_redirect'], 'welcome_choice', 'contains', 'sales');
            $this->edge($flow, $nodes['welcome_reply'], $nodes['support_template'], 'welcome_choice', 'contains', '1');
            $this->edge($flow, $nodes['welcome_reply'], $nodes['sales_redirect'], 'welcome_choice', 'contains', '2');

            $this->edge($flow, $nodes['support_reply'], $nodes['existing_ticket_template'], 'support_choice', 'contains', 'need installation assistance');
            $this->edge($flow, $nodes['support_reply'], $nodes['service_support_template'], 'support_choice', 'contains', 'service support');
            $this->edge($flow, $nodes['support_reply'], $nodes['other_queries_template'], 'support_choice', 'contains', 'other');
            $this->edge($flow, $nodes['support_reply'], $nodes['existing_ticket_template'], 'support_choice', 'contains', '1');
            $this->edge($flow, $nodes['support_reply'], $nodes['service_support_template'], 'support_choice', 'contains', '2');
            $this->edge($flow, $nodes['support_reply'], $nodes['other_queries_template'], 'support_choice', 'contains', '3');

            $this->edge($flow, $nodes['existing_ticket_reply'], $nodes['ticket_number_prompt'], 'has_existing_ticket', 'contains', 'yes');
            $this->edge($flow, $nodes['existing_ticket_reply'], $nodes['new_ticket_form_prompt'], 'has_existing_ticket', 'contains', 'no');
            $this->edge($flow, $nodes['existing_ticket_reply'], $nodes['ticket_number_prompt'], 'has_existing_ticket', 'contains', '1');
            $this->edge($flow, $nodes['existing_ticket_reply'], $nodes['new_ticket_form_prompt'], 'has_existing_ticket', 'contains', '2');

            $this->edge($flow, $nodes['sync_ticket_condition'], $nodes['sync_ticket_api'], 'crm_update_url', 'exists', '');
            $this->edge($flow, $nodes['sync_ticket_condition'], $nodes['installation_video'], 'crm_update_url', 'not_exists', '');

            $this->edge($flow, $nodes['lookup_result_condition'], $nodes['installation_video'], 'ticket_found', 'contains', 'yes');
            $this->edge($flow, $nodes['lookup_result_condition'], $nodes['ticket_not_found_message'], 'ticket_found', 'contains', 'no');

            $this->edge($flow, $nodes['install_mode_reply'], $nodes['available_slots_free_action'], 'install_mode', 'contains', 'guide me');
            $this->edge($flow, $nodes['install_mode_reply'], $nodes['payment_check_template'], 'install_mode', 'contains', 'send engineer');
            $this->edge($flow, $nodes['install_mode_reply'], $nodes['available_slots_free_action'], 'install_mode', 'contains', '1');
            $this->edge($flow, $nodes['install_mode_reply'], $nodes['payment_check_template'], 'install_mode', 'contains', '2');

            $this->edge($flow, $nodes['payment_check_reply'], $nodes['payment_reference_prompt'], 'payment_done', 'contains', 'yes');
            $this->edge($flow, $nodes['payment_check_reply'], $nodes['charges_message'], 'payment_done', 'contains', 'no');
            $this->edge($flow, $nodes['payment_check_reply'], $nodes['payment_reference_prompt'], 'payment_done', 'contains', '1');
            $this->edge($flow, $nodes['payment_check_reply'], $nodes['charges_message'], 'payment_done', 'contains', '2');

            $this->edge($flow, $nodes['reschedule_reply'], $nodes['reschedule_mode_condition'], 'reschedule_choice', 'contains', 'reschedule');
            $this->edge($flow, $nodes['reschedule_reply'], $nodes['issue_otp_action'], 'reschedule_choice', 'contains', 'confirm');
            $this->edge($flow, $nodes['reschedule_reply'], $nodes['reschedule_mode_condition'], 'reschedule_choice', 'contains', '1');
            $this->edge($flow, $nodes['reschedule_reply'], $nodes['issue_otp_action'], 'reschedule_choice', 'contains', '2');

            $this->edge($flow, $nodes['reschedule_mode_condition'], $nodes['slot_prompt_reschedule_free'], 'booking.booking_type', 'contains', 'free_video');
            $this->edge($flow, $nodes['reschedule_mode_condition'], $nodes['slot_prompt_reschedule_paid'], 'booking.booking_type', 'contains', 'paid_on_site');

            $this->edge($flow, $nodes['service_support_reply'], $nodes['service_ticket_update_prompt'], 'service_support_choice', 'contains', 'existing open ticket');
            $this->edge($flow, $nodes['service_support_reply'], $nodes['agent_connect_message'], 'service_support_choice', 'contains', 'connect me');
            $this->edge($flow, $nodes['service_support_reply'], $nodes['service_ticket_update_prompt'], 'service_support_choice', 'contains', '1');
            $this->edge($flow, $nodes['service_support_reply'], $nodes['agent_connect_message'], 'service_support_choice', 'contains', '2');

            return $flow->refresh();
        });
    }

    private function ensureTemplates(Tenant $tenant): void
    {
        $templates = [
            'powermax_welcome' => 'Welcome to Powermax Customer Care. Option 1 Service Support. Option 2 Sales.',
            'powermax_support_type' => 'What support do you need? Option 1 Need Installation Assistance. Option 2 Service Support. Option 3 Other Queries.',
            'powermax_existing_ticket' => 'Do you already have open ticket for Installation Support? Reply Yes or No.',
            'powermax_install_mode' => 'If you still need support choose option: 1 Guide me on video call, 2 Send Engineer paid installation.',
            'powermax_payment_check' => 'Do you already paid the installation charges? Yes / No',
            'powermax_reschedule' => 'Booking created. Reply Reschedule to change slot or Confirm to keep slot.',
            'powermax_service_support' => 'Service support: Option 1 Update on existing open ticket. Option 2 Connect me with agent.',
            'powermax_other_query' => 'Share your query topic and details to create ticket.',
        ];

        foreach ($templates as $name => $body) {
            WhatsAppTemplate::updateOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'name' => $name,
                    'language' => 'en',
                ],
                [
                    'category' => 'utility',
                    'status' => 'draft',
                    'components' => ['body' => $body],
                ]
            );
        }
    }

    private function connect(FlowNode $from, FlowNode $to): void
    {
        $from->update(['next_node_id' => $to->id]);
    }

    private function edge(Flow $flow, FlowNode $from, FlowNode $to, string $field, string $operator, string $value): void
    {
        FlowEdge::create([
            'flow_id' => $flow->id,
            'from_node_id' => $from->id,
            'to_node_id' => $to->id,
            'field' => $field,
            'operator' => $operator,
            'value' => $value,
        ]);
    }
}
