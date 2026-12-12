<?php

declare(strict_types=1);

namespace App\Console\Commands;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class SyncFunnelMetrics extends Command
{
    protected $signature = 'trasys:funnel-sync {provider : meta or linkedin} {day : YYYY-MM-DD, completed reporting day}';

    protected $description = 'Read paid campaign metrics from an authorized advertising account';

    public function handle(): int
    {
        $provider = (string) $this->argument('provider');
        $day = (string) $this->argument('day');
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $day, new DateTimeZone('UTC'));
        $settings = config('trasys-intake.providers.' . $provider);
        if (!in_array($provider, ['meta', 'linkedin'], true) || !$date || $date->format('Y-m-d') !== $day
            || $day >= now('UTC')->toDateString() || !is_array($settings)
            || empty($settings['token']) || empty(array_filter($settings['campaigns'] ?? []))) {
            $this->error('Configure the provider and request a completed reporting day.');
            return self::FAILURE;
        }
        try {
            $rows = [];
            foreach (array_filter($settings['campaigns']) as $code => $id) {
                if (!preg_match('/^\d{1,20}$/D', (string) $id)) throw new RuntimeException('Invalid campaign ID.');
                $metrics = $provider === 'meta'
                    ? $this->meta($settings, $code, (string) $id, $day)
                    : $this->linkedin($settings, (string) $id, $date);
                if ($metrics !== null) {
                    $rows[] = [...$metrics, 'campaign_code' => $code, 'day' => $day, 'imported_at' => now('UTC')];
                }
            }
            if ($rows === []) {
                $this->warn('The provider returned no matching report.');
                return self::SUCCESS;
            }
            DB::table('trasys_campaign_daily')->upsert($rows, ['campaign_code', 'day'], ['impressions', 'clicks', 'spend_cents', 'imported_at']);
            $this->info(count($rows) . ' campaign/day totals synchronized.');
            return self::SUCCESS;
        } catch (\Throwable $error) {
            // HTTP exceptions can include provider data or headers. Keep them out of terminal logs.
            $this->error('Synchronization failed. Verify the configured report scope, credentials and response.');
            return self::FAILURE;
        }
    }

    private function meta(array $settings, string $code, string $id, string $day): ?array
    {
        $version = $settings['version'] ?? '';
        if (!preg_match('/^v\d{1,2}\.\d$/D', $version)) throw new RuntimeException('Invalid Meta API version.');
        $data = $this->request($settings)->get("https://graph.facebook.com/$version/$id/insights", [
            'fields' => 'impressions,clicks,spend,account_currency,date_start,date_stop',
            'time_range' => json_encode(['since' => $day, 'until' => $day], JSON_THROW_ON_ERROR),
            'breakdowns' => 'publisher_platform',
            'limit' => 100,
        ])->throw()->json();
        if (!is_array($data['data'] ?? null) || isset($data['paging']['next'])) throw new RuntimeException('Incomplete Meta response.');
        $platform = $code === 'fb-autoconsumo-ads' ? 'facebook' : 'instagram';
        $rows = array_values(array_filter($data['data'], static fn($row): bool => ($row['publisher_platform'] ?? '') === $platform));
        if ($rows === []) return null;
        if (count($rows) !== 1 || ($rows[0]['account_currency'] ?? '') !== 'EUR'
            || ($rows[0]['date_start'] ?? '') !== $day || ($rows[0]['date_stop'] ?? '') !== $day) {
            throw new RuntimeException('Unexpected Meta currency or grouping.');
        }
        return $this->metrics($rows[0], 'spend');
    }

    private function linkedin(array $settings, string $id, DateTimeImmutable $day): ?array
    {
        $version = $settings['version'] ?? '';
        if (!preg_match('/^20\d{2}(0[1-9]|1[0-2])$/D', $version) || ($settings['currency'] ?? '') !== 'EUR') {
            throw new RuntimeException('LinkedIn API version and known EUR account currency required.');
        }
        $stamp = sprintf('(year:%d,month:%d,day:%d)', $day->format('Y'), $day->format('n'), $day->format('j'));
        $range = '(start:' . $stamp . ',end:' . $stamp . ')';
        $uri = 'https://api.linkedin.com/rest/adAnalytics?q=analytics&pivot=CAMPAIGN&timeGranularity=DAILY'
             . '&dateRange=' . $range . '&campaigns=List(' . rawurlencode('urn:li:sponsoredCampaign:' . $id) . ')'
             . '&fields=impressions,clicks,costInLocalCurrency,dateRange';
        $data = $this->request($settings)->withHeaders([
            'LinkedIn-Version' => $version, 'X-Restli-Protocol-Version' => '2.0.0',
        ])->get($uri)->throw()->json();
        if (!is_array($data['elements'] ?? null)) throw new RuntimeException('Invalid LinkedIn response.');
        if ($data['elements'] === []) return null;
        if (count($data['elements']) !== 1) throw new RuntimeException('Unexpected LinkedIn grouping.');
        return $this->metrics($data['elements'][0], 'costInLocalCurrency');
    }

    private function request(array $settings): \Illuminate\Http\Client\PendingRequest
    {
        return Http::acceptJson()->withToken($settings['token'])->connectTimeout(5)->timeout(20)
            ->withOptions(['allow_redirects' => false]);
    }

    private function metrics(array $row, string $cost): array
    {
        $impressions = (string) ($row['impressions'] ?? '');
        $clicks = (string) ($row['clicks'] ?? '');
        $amount = (string) ($row[$cost] ?? '');
        if (!preg_match('/^\d{1,12}$/D', $impressions) || !preg_match('/^\d{1,12}$/D', $clicks)
            || !preg_match('/^\d{1,9}(?:\.\d{1,8})?$/D', $amount)) {
            throw new RuntimeException('Invalid metrics.');
        }
        return ['impressions' => (int) $impressions, 'clicks' => (int) $clicks, 'spend_cents' => (int) round((float) $amount * 100)];
    }
}
