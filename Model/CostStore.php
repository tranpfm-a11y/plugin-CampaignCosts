<?php

namespace Piwik\Plugins\CampaignCosts\Model;

use Piwik\Common;
use Piwik\Db;
use Piwik\Db\Settings;
use Throwable;

final class CostStore
{
    private string $table;

    public function __construct()
    {
        $this->table = Common::prefixTable('campaign_costs');
    }

    // Serialise plugin mutations per website so that even identical retries have exact counts.
    private function mutate(int $site, callable $work)
    {
        $db = Db::get();
        $db->beginTransaction();
        try {
            $sites = Common::prefixTable('site');
            if (!Db::fetchOne("SELECT idsite FROM `$sites` WHERE idsite = ? FOR UPDATE", [$site])) {
                throw new \InvalidArgumentException('Unknown website.');
            }
            $result = $work();
            $db->commit();
            return $result;
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    public function import(int $site, iterable $entries, string $source, bool $listErrors = true): array
    {
        // Installations still on the 3-byte "utf8" connection charset cannot store emoji and
        // other characters outside the Basic Multilingual Plane. Replace them instead of failing.
        $bmpOnly = stripos((string) (new Settings())->getUsedCharset(), 'utf8mb4') !== 0;
        return $this->mutate($site, function () use ($site, $entries, $source, $listErrors, $bmpOnly) {
            $result = ['inserted' => 0, 'replaced' => 0, 'rejectedCount' => 0, 'rejected' => []];
            $batch = [];
            foreach ($entries as $entry) {
                if (isset($entry['reason'])) {
                    ++$result['rejectedCount'];
                    if ($listErrors) {
                        $result['rejected'][] = ['row' => $entry['row'], 'reason' => $entry['reason']];
                    }
                    continue;
                }
                $data = $entry['data'];
                if ($bmpOnly) {
                    $data['campaignId'] = Input::bmpOnly($data['campaignId']);
                    $data['campaignName'] = Input::bmpOnly($data['campaignName']);
                }
                $batch[] = $data;
                if (count($batch) === 200) {
                    $this->writeBatch($site, $source, $batch, $result);
                    $batch = [];
                }
            }
            if ($batch) {
                $this->writeBatch($site, $source, $batch, $result);
            }
            return $result;
        });
    }

    private function writeBatch(int $site, string $source, array $rows, array &$result): void
    {
        $lookup = [$site];
        $values = [];
        foreach ($rows as $r) {
            $hash = sha1($r['campaignName']);
            array_push($lookup, $r['date'], $r['platform'], $r['campaignId'], $hash);
            array_push($values, $site, $r['date'], $r['platform'], $r['campaignId'], $hash, $r['campaignName'],
                $r['currency'], $r['cost'], $r['clicks'], $r['impressions'], $source);
        }
        $keys = implode(',', array_fill(0, count($rows), '(?,?,?,?)'));
        $existing = Db::fetchAll("SELECT `date`, platform, campaign_id, name_hash FROM `$this->table`
            WHERE idsite = ? AND (`date`,platform,campaign_id,name_hash) IN ($keys)", $lookup);
        $seen = [];
        foreach ($existing as $r) {
            $seen[serialize([$r['date'], $r['platform'], $r['campaign_id'], $r['name_hash']])] = true;
        }
        foreach ($rows as $r) {
            $key = serialize([$r['date'], $r['platform'], $r['campaignId'], sha1($r['campaignName'])]);
            ++$result[isset($seen[$key]) ? 'replaced' : 'inserted'];
            $seen[$key] = true;
        }
        $slots = implode(',', array_fill(0, count($rows), '(?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP())'));
        Db::query("INSERT INTO `$this->table`
            (idsite,`date`,platform,campaign_id,name_hash,campaign_name,currency,cost,clicks,impressions,source,imported_at)
            VALUES $slots ON DUPLICATE KEY UPDATE currency=VALUES(currency), cost=VALUES(cost),
            clicks=VALUES(clicks), impressions=VALUES(impressions), source=VALUES(source), imported_at=VALUES(imported_at)", $values);
    }

    public function delete(int $site, string $platform, string $from, string $to): int
    {
        return $this->mutate($site, function () use ($site, $platform, $from, $to) {
            return Db::query("DELETE FROM `$this->table` WHERE idsite=? AND platform=? AND `date` BETWEEN ? AND ?",
                [$site, $platform, $from, $to])->rowCount();
        });
    }

    public function totals(int $site, array $range, string $platform): array
    {
        $params = [$site, ...$range];
        $filter = '';
        if ($platform !== '') {
            $params[] = Input::platform($platform);
            $filter = ' AND platform = ?';
        }
        // A missing daily click count makes the period total and CPC unknown.
        return Db::fetchAll("SELECT platform, campaign_id AS campaignId, campaign_name AS campaignName, currency,
            SUM(cost) AS cost, CASE WHEN COUNT(clicks)=COUNT(*) THEN SUM(clicks) END AS clicks,
            CASE WHEN COUNT(impressions)=COUNT(*) THEN SUM(impressions) END AS impressions
            FROM `$this->table` WHERE idsite=? AND `date` BETWEEN ? AND ? $filter
            GROUP BY platform, campaign_id, name_hash, campaign_name, currency
            ORDER BY campaign_name, platform, campaign_id, currency", $params);
    }

    public function intervals(int $site): array
    {
        $days = Db::fetchAll("SELECT DISTINCT platform, `date` FROM `$this->table`
            WHERE idsite=? ORDER BY platform, `date`", [$site]);
        $ranges = [];
        foreach ($days as $day) {
            $last = array_key_last($ranges);
            $date = $day['date'];
            if ($last !== null && $ranges[$last]['platform'] === $day['platform']
                && (new \DateTimeImmutable($ranges[$last]['to']))->modify('+1 day')->format('Y-m-d') === $date) {
                $ranges[$last]['to'] = $date;
            } else {
                $ranges[] = ['platform' => $day['platform'], 'from' => $date, 'to' => $date];
            }
        }
        return $ranges;
    }
}
