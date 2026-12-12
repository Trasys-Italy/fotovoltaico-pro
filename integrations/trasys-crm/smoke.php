<?php

declare(strict_types=1);

use App\Http\Controllers\FunnelDashboardController;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

require __DIR__ . '/vendor/autoload.php';
$app = require __DIR__ . '/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
if (config('database.connections.mysql.database') !== 'trasys_test') {
    throw new RuntimeException('An isolated test database is required.');
}

config([
    'trasys-intake.token' => str_repeat('T', 40),
    'trasys-intake.owner' => DB::table('users')->min('id'),
    'trasys-intake.source' => DB::table('lead_sources')->min('id'),
    'trasys-intake.type' => DB::table('lead_types')->min('id'),
    'trasys-intake.pipeline' => DB::table('lead_pipelines')->min('id'),
    'trasys-intake.stage' => DB::table('lead_pipeline_stages')->min('id'),
]);
$payload = [
    'schema_version' => '1.0',
    'external_id' => '9c44c7dc-708b-4430-9f4b-86610e904608',
    'source' => 'fotovoltaicopro.it',
    'source_page' => 'direct',
    'created_at' => now()->toAtomString(),
    'company' => ['name' => 'Azienda sintetica', 'municipality' => 'Bergamo', 'province' => 'BG'],
    'contact' => ['full_name' => 'Contatto di prova', 'email' => 'test@example.invalid', 'phone' => '+39 000 0000000'],
    'energy' => ['monthly_bill_range' => null, 'roof_availability' => null],
    'privacy' => ['notice_version' => 'lead-1.0', 'acknowledged_at' => now()->toAtomString()],
    'campaign' => ['code' => 'li-bolletta', 'channel' => 'linkedin', 'medium' => 'organic'],
];
$send = static function (array $body, string $token, int $expect) use ($kernel): array {
    $request = Request::create('https://crm.example.invalid/api/v1/leads', 'POST', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
        'HTTP_IDEMPOTENCY_KEY' => $body['external_id'],
    ], json_encode($body, JSON_THROW_ON_ERROR));
    $result = $kernel->handle($request);
    if ($result->getStatusCode() !== $expect) {
        throw new RuntimeException('Expected ' . $expect . ', got ' . $result->getStatusCode() . ': ' . $result->getContent());
    }
    return json_decode($result->getContent(), true, 4, JSON_THROW_ON_ERROR);
};
$token = str_repeat('T', 40);
$send($payload, 'wrong-token', 401);
$first = $send($payload, $token, 201);
$again = $send($payload, $token, 200);
$send(array_replace($payload, ['notes' => 'Prova di conflitto']), $token, 409);
if ($first !== $again || DB::table('trasys_funnel_intake')->count() !== 1) {
    throw new RuntimeException('Duplicate acquisition.');
}
$intake = DB::table('trasys_funnel_intake')->first();
if (str_contains($intake->payload, 'test@example.invalid') || $intake->campaign_code !== 'li-bolletta') {
    throw new RuntimeException('Payload storage mismatch.');
}

$path = tempnam(sys_get_temp_dir(), 'trasys-test-');
try {
    file_put_contents($path, "campaign_code,day,impressions,clicks,spend_cents\nli-bolletta," . now('UTC')->toDateString() . ",100,5,1200\n");
    for ($i = 0; $i < 2; ++$i) {
        if (Illuminate\Support\Facades\Artisan::call('trasys:funnel-import', ['file' => $path]) !== 0) {
            throw new RuntimeException('Metrics import failed.');
        }
    }
} finally {
    unlink($path);
}
if (DB::table('trasys_campaign_daily')->count() !== 1) throw new RuntimeException('Duplicate metrics.');
try {
    (new FunnelDashboardController())();
    throw new RuntimeException('Unauthenticated dashboard was accessible.');
} catch (Symfony\Component\HttpKernel\Exception\HttpException $error) {
    if ($error->getStatusCode() !== 403) throw $error;
}
auth()->guard('user')->loginUsingId((int) config('trasys-intake.owner'));
if (Illuminate\Support\Facades\Artisan::call('trasys:funnel-budget', [
    'campaign' => 'li-bolletta', 'starts' => now('UTC')->toDateString(),
    'ends' => now('UTC')->addDays(29)->toDateString(), 'cents' => '30000',
]) !== 0) throw new RuntimeException('Budget configuration failed.');
foreach (['Prima visita', 'Seconda visita'] as $title) {
    $activity = DB::table('activities')->insertGetId([
        'title' => $title, 'type' => 'meeting', 'user_id' => config('trasys-intake.owner'),
        'schedule_from' => now('UTC')->addDay(),
    ]);
    DB::table('lead_activities')->insert(['activity_id' => $activity, 'lead_id' => $first['lead_id']]);
}
$dashboard = (new FunnelDashboardController())();
$linkedin = $dashboard->getData()['rows'][0];
if ($linkedin['appointments'] !== 1 || $linkedin['cost_per_appointment'] !== 1200) {
    throw new RuntimeException('Appointment attribution counted a lead more than once.');
}
$view = $dashboard->render();
if (!str_contains($view, 'LinkedIn · Bolletta') || !str_contains($view, '12,00 €') || !str_contains($view, '300,00 €')) {
    throw new RuntimeException('Expected dashboard totals missing.');
}
echo "Authenticated acquisition, replay, campaign import and dashboard checks passed.\n";

config([
    'trasys-intake.providers.meta' => ['token' => 'fake-meta-test', 'version' => 'v27.0', 'campaigns' => ['fb-autoconsumo-ads' => '123']],
    'trasys-intake.providers.linkedin' => ['token' => 'fake-linkedin-test', 'version' => '202610', 'currency' => 'EUR', 'campaigns' => ['li-bolletta-ads' => '456']],
]);
$reportDay = now('UTC')->subDay()->toDateString();
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\Http::fake([
    'https://graph.facebook.com/*' => Illuminate\Support\Facades\Http::response(['data' => [
        ['publisher_platform' => 'facebook', 'account_currency' => 'EUR', 'date_start' => $reportDay, 'date_stop' => $reportDay, 'impressions' => '200', 'clicks' => '10', 'spend' => '24.01'],
        ['publisher_platform' => 'instagram', 'account_currency' => 'EUR', 'date_start' => $reportDay, 'date_stop' => $reportDay, 'impressions' => '400', 'clicks' => '20', 'spend' => '48.00'],
    ]]),
    'https://api.linkedin.com/*' => Illuminate\Support\Facades\Http::response(['elements' => [
        ['impressions' => 100, 'clicks' => 2, 'costInLocalCurrency' => '19.999'],
    ]]),
]);
foreach (['meta', 'linkedin', 'meta'] as $provider) {
    if (Illuminate\Support\Facades\Artisan::call('trasys:funnel-sync', ['provider' => $provider, 'day' => $reportDay]) !== 0) {
        throw new RuntimeException('Mock campaign sync failed.');
    }
}
$rows = DB::table('trasys_campaign_daily')->where('day', $reportDay)->pluck('spend_cents', 'campaign_code');
if ($rows->count() !== 2 || (int) $rows['fb-autoconsumo-ads'] !== 2401 || (int) $rows['li-bolletta-ads'] !== 2000) {
    throw new RuntimeException('Campaign API normalization mismatch.');
}
echo "Meta and LinkedIn read-only synchronization checked with mock responses.\n";
