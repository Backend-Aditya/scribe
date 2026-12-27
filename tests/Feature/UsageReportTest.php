<?php

use App\Enums\AiOperation;
use App\Models\AiUsage;
use App\Models\Tenant;
use App\Models\UsageReport;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Str;

test('each tenant gets one report for the previous month', function () {
    $tenants = Tenant::factory()->count(2)->create();
    $this->travelTo('2026-05-20');
    CurrentTenant::run($tenants[0], fn () => AiUsage::create([
        'request_id' => (string) Str::uuid7(), 'operation' => AiOperation::Text, 'source' => 'Test', 'provider' => 'anthropic',
        'model' => 'claude-opus-5-6', 'input_tokens' => 100, 'output_tokens' => 20, 'cost_micros' => 1_500_000, 'latency_ms' => 10,
    ]));
    $this->travelTo('2026-06-01 02:00');

    $this->artisan('scribe:usage-reports')->assertSuccessful();
    $this->artisan('scribe:usage-reports')->assertSuccessful();

    $report = CurrentTenant::run($tenants[0], fn () => UsageReport::query()->sole());
    expect($report->month)->toBe('2026-05')
        ->and($report->totals)->toMatchArray(['tokens' => 120, 'cost_usd' => 1.5])
        ->and(CurrentTenant::run($tenants[1], fn () => UsageReport::query()->sole())->totals['tokens'])->toBe(0);
});

test('a malformed month is refused', function () {
    $this->artisan('scribe:usage-reports', ['month' => '2026-13'])->assertExitCode(2);
});
