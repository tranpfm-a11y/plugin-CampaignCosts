<?php

namespace Piwik\Plugins\CampaignCosts\Model;

use Piwik\Common;
use Piwik\Db;
use Piwik\Db\Settings;
use Throwable;

final class CostStore
{
    private const WARNINGS = [
        'placeholder' => 'campaignId: this is a placeholder, not an ID. The row was stored, but it replaced nothing '
            . 'stored under other names. Send the real ID or leave it empty. Before you send real IDs for days that '
            . 'are stored without them, delete these days, otherwise their costs count twice.',
        'shortened' => 'campaignId: a spreadsheet shortened this ID (scientific notation) and digits are lost. The row '
            . 'was stored, but it replaced nothing stored under other names. Format the ID column as text before the '
            . 'IDs are entered or loaded, or use the original export of the ad platform.',
    ];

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
            $result = ['inserted' => 0, 'replaced' => 0, 'rejectedCount' => 0, 'keptNames' => 0, 'rejected' => [],
                'warningCount' => 0, 'warnings' => []];
            $batch = [];
            $renames = ['written' => [], 'candidates' => [], 'inserted' => [], 'unclear' => []];
            foreach ($entries as $entry) {
                if (isset($entry['reason'])) {
                    ++$result['rejectedCount'];
                    if ($listErrors) {
                        $result['rejected'][] = ['row' => $entry['row'], 'reason' => $entry['reason']];
                    }
                    continue;
                }
                $data = $entry['data'];
                $problem = Input::idProblem($data['campaignId']);
                if ($problem !== null) {
                    ++$result['warningCount'];
                    if ($listErrors) {
                        $result['warnings'][] = ['row' => $entry['row'], 'reason' => self::WARNINGS[$problem]];
                    }
                }
                if ($bmpOnly) {
                    $data['campaignId'] = Input::bmpOnly($data['campaignId']);
                    $data['campaignName'] = Input::bmpOnly($data['campaignName']);
                }
                $batch[] = $data;
                if (count($batch) === 200) {
                    $this->writeBatch($site, $source, $batch, $result, $renames);
                    $batch = [];
                }
            }
            if ($batch) {
                $this->writeBatch($site, $source, $batch, $result, $renames);
            }
            // A rejected row may be another name of the same campaign. Then nothing proves a name is outdated.
            // Report how many stayed: if they are outdated, their costs count twice.
            if ($result['rejectedCount']) {
                $result['keptNames'] = array_sum(array_map('count', self::oldNames($renames)));
            } else {
                $this->removeOldNames($site, $renames, $result);
            }
            return $result;
        });
    }

    private function writeBatch(int $site, string $source, array $rows, array &$result, array &$renames): void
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
        $this->findOldNames($site, $rows, $renames);
        foreach ($rows as $r) {
            $hash = sha1($r['campaignName']);
            $key = serialize([$r['date'], $r['platform'], $r['campaignId'], $hash]);
            $group = self::campaignDay($r);
            if (!isset($seen[$key])) {
                ++$result['inserted'];
                if (isset($renames['candidates'][$group])) {
                    $renames['inserted'][$group] = ($renames['inserted'][$group] ?? 0) + 1;
                }
            } else {
                ++$result['replaced'];
            }
            $seen[$key] = true;
        }
        $slots = implode(',', array_fill(0, count($rows), '(?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP())'));
        Db::query("INSERT INTO `$this->table`
            (idsite,`date`,platform,campaign_id,name_hash,campaign_name,currency,cost,clicks,impressions,source,imported_at)
            VALUES $slots ON DUPLICATE KEY UPDATE currency=VALUES(currency), cost=VALUES(cost),
            clicks=VALUES(clicks), impressions=VALUES(impressions), source=VALUES(source), imported_at=VALUES(imported_at)", $values);
    }

    /**
     * Key of all records that mean the same campaign on one day. A usable ID identifies it under every name.
     * A placeholder says as little as an empty ID, so without an ID the name identifies it under every
     * placeholder. Empty if only the exact record is certain: "other" can hold several ad networks whose IDs
     * may collide, and shortened IDs or replaced characters (see Input) can stand for different campaigns.
     */
    private static function campaignDay(array $row): string
    {
        // None of the parts can contain a tab, see Input.
        $day = $row['date'] . "\t" . $row['platform'] . "\t";
        if ($row['platform'] === 'other') {
            return '';
        }
        if (Input::usableId($row['campaignId'])) {
            return $day . $row['campaignId'];
        }
        return self::withoutId($row['campaignId']) && !str_contains($row['campaignName'], "\u{FFFD}")
            ? $day . "\t" . sha1($row['campaignName']) : '';
    }

    private static function withoutId(string $id): bool
    {
        return $id === '' || Input::idProblem($id) === 'placeholder';
    }

    /**
     * Ad platforms can report past days under a campaign's current name, and a corrected file can have an empty
     * ID instead of a placeholder. Collects the records stored before this import for the campaigns and days in
     * the batch: other names of an ID, other placeholders of a name. A record that this import sends itself, in
     * this or another batch, is not an old one. Each ID and day is read once, before its first row is written.
     */
    private function findOldNames(int $site, array $rows, array &$renames): void
    {
        $days = [];
        $sameName = [];
        foreach ($rows as $r) {
            $day = self::campaignDay($r);
            if ($day === '') {
                continue;
            }
            $hash = sha1($r['campaignName']);
            if (self::withoutId($r['campaignId'])) {
                $renames['written'][$day][$r['campaignId']] = true;
                foreach ($renames['withoutId'] ??= $this->storedPlaceholders($site) as $id) {
                    if ($id !== $r['campaignId']) {
                        $sameName[] = [$r['date'], $r['platform'], $id, $hash];
                    }
                }
                continue;
            }
            if (!isset($renames['written'][$day])) {
                $days[$day] = [$r['date'], $r['platform'], $r['campaignId']];
            }
            // Two names that differ only in replaced characters end up as one record. Keep the old names then.
            if (isset($renames['written'][$day][$hash]) && str_contains($r['campaignName'], "\u{FFFD}")) {
                $renames['unclear'][$day] = true;
            }
            $renames['written'][$day][$hash] = true;
        }
        if ($days) {
            $keys = implode(',', array_fill(0, count($days), '(?,?,?)'));
            $stored = Db::fetchAll("SELECT `date`, platform, campaign_id, name_hash FROM `$this->table`
                WHERE idsite = ? AND (`date`,platform,campaign_id) IN ($keys)", array_merge([$site], ...array_values($days)));
            foreach ($stored as $r) {
                $record = [$r['date'], $r['platform'], $r['campaign_id'], $r['name_hash']];
                $renames['candidates'][implode("\t", array_slice($record, 0, 3))][$r['name_hash']] = $record;
            }
        }
        foreach (array_chunk($sameName, 200) as $chunk) {
            $keys = implode(',', array_fill(0, count($chunk), '(?,?,?,?)'));
            $stored = Db::fetchAll("SELECT `date`, platform, campaign_id, name_hash FROM `$this->table`
                WHERE idsite = ? AND (`date`,platform,campaign_id,name_hash) IN ($keys)", array_merge([$site], ...$chunk));
            foreach ($stored as $r) {
                $record = [$r['date'], $r['platform'], $r['campaign_id'], $r['name_hash']];
                $renames['candidates']["$record[0]\t$record[1]\t\t$record[3]"][$r['campaign_id']] = $record;
            }
        }
    }

    /** All values of this website that say "no ID", usually only the empty one. */
    private function storedPlaceholders(int $site): array
    {
        $ids = Db::fetchAll("SELECT DISTINCT campaign_id FROM `$this->table` WHERE idsite = ?", [$site]);
        return array_values(array_filter(array_column($ids, 'campaign_id'), [self::class, 'withoutId']));
    }

    /** The stored records per campaign and day that no batch of this import contains. */
    private static function oldNames(array $renames): array
    {
        $old = [];
        foreach (array_diff_key($renames['candidates'], $renames['unclear']) as $day => $hashes) {
            $old[$day] = array_diff_key($hashes, $renames['written'][$day]);
        }
        return $old;
    }

    /** Removes the old names after all batches are written, in the same transaction. */
    private function removeOldNames(int $site, array $renames, array &$result): void
    {
        $old = [];
        foreach (self::oldNames($renames) as $day => $records) {
            array_push($old, ...array_values($records));
            // A new name that takes the place of an old one is a replacement, not an additional record.
            $moved = min(count($records), $renames['inserted'][$day] ?? 0);
            $result['inserted'] -= $moved;
            $result['replaced'] += $moved;
        }
        foreach (array_chunk($old, 200) as $chunk) {
            $keys = implode(',', array_fill(0, count($chunk), '(?,?,?,?)'));
            Db::query("DELETE FROM `$this->table` WHERE idsite = ? AND (`date`,platform,campaign_id,name_hash) IN ($keys)",
                array_merge([$site], ...$chunk));
        }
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
