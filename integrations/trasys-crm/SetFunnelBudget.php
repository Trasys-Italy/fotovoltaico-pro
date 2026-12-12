<?php

declare(strict_types=1);

namespace App\Console\Commands;

use DateTimeImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class SetFunnelBudget extends Command
{
    protected $signature = 'trasys:funnel-budget {campaign} {starts} {ends} {cents}';

    protected $description = 'Set the CRM planning budget for one EUR campaign, without changing any ad account';

    public function handle(): int
    {
        $code = (string) $this->argument('campaign');
        $start = (string) $this->argument('starts');
        $end = (string) $this->argument('ends');
        $cents = (string) $this->argument('cents');
        if (!isset(config('trasys-intake.campaigns', [])[$code])
            || !$this->isDate($start) || !$this->isDate($end) || $start > $end
            || !preg_match('/^\d{1,10}$/D', $cents)) {
            $this->error('Provide a known campaign, a valid inclusive date range and an integer EUR amount in cents.');
            return self::FAILURE;
        }
        DB::table('trasys_campaign_budgets')->upsert([[
            'campaign_code' => $code, 'starts_on' => $start, 'ends_on' => $end,
            'budget_cents' => (int) $cents, 'created_at' => now(), 'updated_at' => now(),
        ]], ['campaign_code'], ['starts_on', 'ends_on', 'budget_cents', 'updated_at']);
        $this->info('Planning budget saved in Trasys CRM.');
        return self::SUCCESS;
    }

    private function isDate(string $value): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) return false;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date && $date->format('Y-m-d') === $value;
    }
}
