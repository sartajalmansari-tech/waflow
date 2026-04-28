<?php

declare(strict_types=1);

use App\Models\Flow;
use App\Models\FlowTrigger;
use App\Models\Tenant;
use App\Services\DemoDataService;
use App\Support\TenantApiKeys;
use Illuminate\Contracts\Console\Kernel;

require __DIR__ . '/../vendor/autoload.php';

$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$baseUrl = rtrim((string) ($argv[1] ?? 'http://127.0.0.1:8000'), '/');

/** @var Tenant|null $tenant */
$tenant = Tenant::query()->orderBy('id')->first();
if (!$tenant) {
    fwrite(STDERR, "No tenant found.\n");
    exit(1);
}

$demo = app(DemoDataService::class)->install($tenant);
$apiKey = TenantApiKeys::fill($tenant)['plain'];

$demoFlowId = (int) ($demo['flow_id'] ?? 0);
$powermaxFlowId = (int) ($demo['powermax_flow_id'] ?? 0);

if ($demoFlowId <= 0 || $powermaxFlowId <= 0) {
    fwrite(STDERR, "Demo flow IDs are missing.\n");
    exit(1);
}

$demoFlow = Flow::where('tenant_id', $tenant->id)->find($demoFlowId);
$powermaxFlow = Flow::where('tenant_id', $tenant->id)->find($powermaxFlowId);

if (!$demoFlow || !$powermaxFlow) {
    fwrite(STDERR, "Flows not found for trigger setup.\n");
    exit(1);
}

FlowTrigger::updateOrCreate(
    [
        'tenant_id' => $tenant->id,
        'event_name' => 'lead_created',
        'flow_id' => $demoFlow->id,
    ],
    ['conditions' => []]
);

FlowTrigger::updateOrCreate(
    [
        'tenant_id' => $tenant->id,
        'event_name' => 'powermax_support_event',
        'flow_id' => $powermaxFlow->id,
    ],
    ['conditions' => []]
);

echo "Base URL: {$baseUrl}\n";
echo "Tenant: {$tenant->name} (ID {$tenant->id})\n";
echo "API Key: {$apiKey}\n\n";

$cases = [
    'case_1_event_rule_lead_created' => [
        'event' => 'lead_created',
        'data' => [
            'phone' => '919900100001',
            'source' => 'crm',
            'customer_name' => 'Amit',
        ],
    ],
    'case_2_event_rule_powermax' => [
        'event' => 'powermax_support_event',
        'data' => [
            'phone' => '919900100002',
            'crm_update_url' => 'https://webhook.site/placeholder',
        ],
    ],
    'case_3_direct_flow_by_name' => [
        'flow_name' => $demoFlow->name,
        'data' => [
            'phone' => '919900100003',
            'name' => 'Riya',
        ],
    ],
    'case_4_no_match_event' => [
        'event' => 'no_match_event',
        'data' => [
            'phone' => '919900100004',
        ],
    ],
];

$results = [];
foreach ($cases as $label => $payload) {
    $results[$label] = postJson(
        "{$baseUrl}/api/events",
        $payload,
        [
            'Authorization: Bearer ' . $apiKey,
            'Content-Type: application/json',
        ]
    );
}

foreach ($results as $label => $result) {
    echo "=== {$label} ===\n";
    echo "HTTP: {$result['http_code']}\n";
    echo "Body: " . json_encode($result['body'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n\n";
}

echo "Summary:\n";
foreach ($results as $label => $result) {
    $status = (string) ($result['body']['status'] ?? 'n/a');
    $matched = (string) ($result['body']['matched_flows'] ?? 'n/a');
    echo "- {$label}: status={$status}, matched_flows={$matched}\n";
}

exit(0);

function postJson(string $url, array $payload, array $headers): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_SLASHES),
        CURLOPT_TIMEOUT => 30,
    ]);

    $response = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($response === false) {
        return [
            'http_code' => $httpCode,
            'body' => ['error' => $error !== '' ? $error : 'Unknown cURL error'],
        ];
    }

    $decoded = json_decode($response, true);
    if (!is_array($decoded)) {
        $decoded = ['raw' => $response];
    }

    return [
        'http_code' => $httpCode,
        'body' => $decoded,
    ];
}

