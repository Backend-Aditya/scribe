<?php

namespace App\Console\Commands;

use App\Enums\WebhookEvent;
use App\Models\Tenant;
use App\Models\UsageReport;
use App\Services\Usage\UsageReporter;
use App\Services\Webhooks\WebhookDispatcher;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('scribe:usage-reports {month? : Month as YYYY-MM, by default the previous month}')]
#[Description('Store each tenant\'s usage and cost for a month, and announce the report by webhook')]
class CreateUsageReports extends Command
{
    public function handle(UsageReporter $reporter, WebhookDispatcher $webhooks): int
    {
        $argument = $this->argument('month');

        if ($argument !== null && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $argument) !== 1) {
            $this->error('Give the month as YYYY-MM.');

            return self::INVALID;
        }

        $month = $argument === null ? CarbonImmutable::now()->subMonthNoOverflow() : CarbonImmutable::parse($argument.'-01');

        Tenant::query()->eachById(fn (Tenant $tenant) => CurrentTenant::run($tenant, function () use ($reporter, $webhooks, $month): void {
            $report = UsageReport::query()->updateOrCreate(['month' => $month->format('Y-m')], ['totals' => $reporter->forMonth($month)]);

            $webhooks->dispatch(WebhookEvent::UsageReportReady, ['usage_report_id' => $report->id, ...$report->totals]);
        }));

        $this->info('Reports stored for '.$month->format('Y-m').'.');

        return self::SUCCESS;
    }
}
