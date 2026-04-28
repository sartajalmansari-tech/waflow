# WaFlow Universal System Test Runbook

This runbook is for end-to-end testing of:

- Any API event intake (`/api/events`)
- Event to Flow routing (tenant-specific)
- Message/Template/API nodes
- No-match inbound fallback (`free_chat`)
- Service desk actions (ticket, slot, OTP)

## 1) Quick Setup

1. Login with a tenant owner/admin account.
2. Open `Settings -> Test Data`.
3. Click `Install Demo Flow and Data`.
4. In `Settings -> API Security`, click `Rotate` and copy the new API key.
5. In `Events`, keep `Inbound Fallback` as `Free Chat (no auto flow)`.

## 2) Create Event Trigger Rules

Open `Events` page and create these rules:

1. `lead_created` -> `Demo Qualification Flow`
2. `powermax_support_event` -> `Powermax Support Journey`
3. `whatsapp_inbound` -> (choose the flow you want to auto-start on inbound WhatsApp)

Optional condition examples:

- Field: `source`, Operator: `=`, Value: `crm`
- Field: `priority`, Operator: `in`, Value: `high,critical`

## 3) Any API Test Calls (cURL)

Replace:

- `{{BASE_URL}}` example: `https://your-domain.com`
- `{{API_KEY}}` tenant API key

### 3.1 Trigger by event name (rule-based flow selection)

```bash
curl -X POST "{{BASE_URL}}/api/events" \
  -H "Authorization: Bearer {{API_KEY}}" \
  -H "Content-Type: application/json" \
  -d '{
    "event": "lead_created",
    "data": {
      "phone": "919900000111",
      "source": "crm",
      "customer_name": "Amit"
    }
  }'
```

Expected response:

- `status: "ok"`
- `matched_flows >= 1`

### 3.2 Trigger Powermax support journey

```bash
curl -X POST "{{BASE_URL}}/api/events" \
  -H "Authorization: Bearer {{API_KEY}}" \
  -H "Content-Type: application/json" \
  -d '{
    "event": "powermax_support_event",
    "data": {
      "phone": "919900000222",
      "crm_update_url": "https://webhook.site/your-test-id"
    }
  }'
```

Expected response:

- `status: "ok"`
- Flow starts and executes initial nodes

### 3.3 Directly start a specific flow (without trigger rule)

```bash
curl -X POST "{{BASE_URL}}/api/events" \
  -H "Authorization: Bearer {{API_KEY}}" \
  -H "Content-Type: application/json" \
  -d '{
    "flow_name": "Demo Qualification Flow",
    "data": {
      "phone": "919900000333",
      "name": "Riya"
    }
  }'
```

Expected response:

- `status: "ok"`
- Event stored as `direct_flow`

### 3.4 No matching trigger (should not break)

```bash
curl -X POST "{{BASE_URL}}/api/events" \
  -H "Authorization: Bearer {{API_KEY}}" \
  -H "Content-Type: application/json" \
  -d '{
    "event": "no_match_event",
    "data": {
      "phone": "919900000444"
    }
  }'
```

Expected response:

- `status: "no_flow_matched"`
- `free_chat: true`

## 4) WhatsApp Inbound Test Payload (Webhook Simulation)

```bash
curl -X POST "{{BASE_URL}}/api/webhook/whatsapp" \
  -H "Content-Type: application/json" \
  -d '{
    "entry": [{
      "changes": [{
        "value": {
          "metadata": { "phone_number_id": "YOUR_META_PHONE_ID" },
          "messages": [{
            "from": "919900000555",
            "type": "text",
            "text": { "body": "1" }
          }]
        }
      }]
    }]
  }'
```

Behavior:

- If `whatsapp_inbound` trigger matches: flow starts.
- If no trigger matches and fallback is `free_chat`: API returns `{"status":"free_chat"}`.

## 5) Multi-Flow Batch Test (PowerShell)

```powershell
$base = "{{BASE_URL}}"
$key = "{{API_KEY}}"
$cases = @(
  @{ event = "lead_created"; phone = "919900001001"; source = "crm" },
  @{ event = "powermax_support_event"; phone = "919900001002"; crm_update_url = "https://webhook.site/your-test-id" },
  @{ event = "no_match_event"; phone = "919900001003" }
)

foreach ($c in $cases) {
  $payload = @{ event = $c.event; data = $c } | ConvertTo-Json -Depth 10
  Invoke-RestMethod -Method Post -Uri "$base/api/events" -Headers @{ Authorization = "Bearer $key" } -ContentType "application/json" -Body $payload
}
```

## 6) DB Verification Queries

Use your DB client or artisan tinker.

```sql
SELECT id, event_name, created_at
FROM events
ORDER BY id DESC
LIMIT 20;

SELECT id, flow_id, contact_phone, status, created_at
FROM flow_executions
ORDER BY id DESC
LIMIT 20;

SELECT id, phone, direction, message, created_at
FROM message_logs
ORDER BY id DESC
LIMIT 20;
```

For service desk flow:

```sql
SELECT id, ticket_number, status, created_at
FROM service_tickets
ORDER BY id DESC
LIMIT 20;

SELECT id, service_ticket_id, booking_type, slot_at, status, visit_id
FROM service_bookings
ORDER BY id DESC
LIMIT 20;
```

## 7) Live Server Deploy + Test Order

1. Push code to git.
2. On server:
   - `git pull`
   - `composer install --no-dev --optimize-autoloader`
   - `php artisan migrate --force`
   - `npm ci && npm run build`
   - `php artisan optimize:clear`
   - `php artisan config:cache`
   - `php artisan route:cache`
   - `php artisan view:cache`
3. Open app, rotate tenant API key, run section 3 calls.
4. Run section 4 webhook simulation.
5. Verify DB with section 6.

## 8) Production Login Note

Default local auto-users are not auto-created in production. If needed, create one manually:

```bash
php artisan tinker --execute="\
$tenant = App\Models\Tenant::first(); \
App\Models\User::updateOrCreate( \
['email' => 'owner@example.com'], \
['tenant_id' => $tenant?->id, 'name' => 'Owner', 'password' => 'ChangeMe123!', 'role' => 'owner'] \
);"
```

