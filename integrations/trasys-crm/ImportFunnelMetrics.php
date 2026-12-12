<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ImportFunnelMetrics extends Command
{
    protected $signature = 'trasys:funnel-import {file}';

    protected $description = 'Import daily Fotovoltaico Pro campaign totals from a normalized EUR CSV';

    public function handle(): int
    {
        $path = (string) $this->argument('file');
        if (!is_file($path) || filesize($path) > 2_000_000) {
            $this->error('Provide a local CSV of at most 2 MB.');
            return self::FAILURE;
        }
        $file = fopen($path, 'rb');
        if ($file === false) return self::FAILURE;
        try {
            if (fgetcsv($file, 0, ',', '"', '') !== ['campaign_code', 'day', 'impressions', 'clicks', 'spend_cents']) {
                $this->error('Unexpected CSV columns.');
                return self::FAILURE;
            }
            $rows = [];
            $line = 1;
            $time = now('UTC');
            $campaigns = config('trasys-intake.campaigns', []);
            while (($fields = fgetcsv($file, 0, ',', '"', '')) !== false) {
                ++$line;
                if ($fields === [null]) continue;
                $row = $this->row($fields, $time, $campaigns);
                if ($row === null || isset($rows[$row['campaign_code'] . ':' . $row['day']])) {
                    $this->error("Invalid or repeated campaign/day on line $line. Import cancelled.");
                    return self::FAILURE;
                }
                $rows[$row['campaign_code'] . ':' . $row['day']] = $row;
            }
        } finally {
            fclose($file);
        }
        if ($rows === []) {
            $this->error('No metrics supplied.');
            return self::FAILURE;
        }
        DB::transaction(static function () use ($rows): void {
            foreach (array_chunk($rows, 250) as $chunk) {
                DB::table('trasys_campaign_daily')->upsert($chunk, ['campaign_code', 'day'], ['impressions', 'clicks', 'spend_cents', 'imported_at']);
            }
        });
        $this->info(count($rows) . ' campaign/day totals imported.');
        return self::SUCCESS;
    }

    private function row(array $values, \DateTimeInterface $time, array $campaigns): ?array
    {
        if (count($values) !== 5) return null;
        [$code, $day, $impressions, $clicks, $spend] = $values;
        if (!isset($campaigns[$code]) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $day)) return null;
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $day, new \DateTimeZone('UTC'));
        if (!$date || $date->format('Y-m-d') !== $day || $day > $time->format('Y-m-d')) return null;
        foreach ([$impressions, $clicks, $spend] as $metric) {
            if (!preg_match('/^\d{1,12}$/D', $metric)) return null;
        }
        return [
            'campaign_code' => $code, 'day' => $day, 'impressions' => (int) $impressions,
            'clicks' => (int) $clicks, 'spend_cents' => (int) $spend, 'imported_at' => $time,
        ];
    }
}
