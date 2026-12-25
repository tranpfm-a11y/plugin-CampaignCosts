<?php

namespace Piwik\Plugins\CampaignCosts;

use InvalidArgumentException;
use Piwik\Piwik;
use Piwik\Plugins\CampaignCosts\Model\Analytics;
use Piwik\Plugins\CampaignCosts\Model\CostStore;
use Piwik\Plugins\CampaignCosts\Model\Input;
use Piwik\Plugins\CampaignCosts\Model\Report;
use Piwik\Site;

/**
 * Imports advertising costs and compares them with Matomo campaign data.
 *
 * @method static API getInstance()
 */
class API extends \Piwik\Plugin\API
{
    public const MAX_ROWS = 10000;

    /**
     * Imports daily campaign costs. Send idSite, token_auth and rows as form fields in a POST body.
     * rows is a JSON array of at most 10,000 objects with date, platform, campaignId, campaignName,
     * cost, currency, clicks and impressions. A row with the same website, day, platform, campaign ID
     * and campaign name replaces the stored values. The row stored under an old name is only replaced after an
     * unmistakable rename: numeric campaign ID of a named platform, exactly one other stored name and one new
     * name for this ID and day. Everything else stays stored. Requires Write access.
     *
     * The JSON is read without Matomo's HTML sanitising (annotation below) and validated per row.
     * @unsanitized
     *
     * @param int $idSite
     * @param string $rows
     * @return array inserted, replaced, rejectedCount and rejected (one-based row and reason),
     *               warningCount and warnings (stored rows whose campaign ID identifies no campaign), notices
     *               (renamed: old names that were replaced; sameId, sameName, withoutId: stored rows that stay and
     *               may count twice; repeated: rows with the key of an earlier row; each with count and examples)
     */
    public function importCosts($idSite, $rows)
    {
        $site = Input::site($idSite);
        Piwik::checkUserHasWriteAccess($site);
        self::requirePost(['token_auth', 'rows']);
        if (!is_string($rows)) {
            throw new InvalidArgumentException('rows: expected a JSON array.');
        }
        try {
            $items = json_decode($rows, false, 32, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException $e) {
            throw new InvalidArgumentException('rows: invalid JSON (' . $e->getMessage() . ').');
        }
        if (!is_array($items) || count($items) > self::MAX_ROWS) {
            throw new InvalidArgumentException('rows: expected a JSON array with at most ' . self::MAX_ROWS . ' rows.');
        }
        return (new CostStore())->import($site, $this->validateRows($items), 'api');
    }

    private function validateRows(array $items): iterable
    {
        foreach ($items as $index => $item) {
            try {
                if (!$item instanceof \stdClass) {
                    throw new InvalidArgumentException('Expected a JSON object.');
                }
                yield ['row' => $index + 1, 'data' => Input::row(get_object_vars($item))];
            } catch (InvalidArgumentException $e) {
                yield ['row' => $index + 1, 'reason' => $e->getMessage(), 'date' => $item->date ?? null,
                    'platform' => $item->platform ?? null, 'campaignId' => $item->campaignId ?? null];
            }
        }
    }

    /**
     * Deletes the costs of all accounts and campaigns of one platform in an inclusive date range, no matter how
     * they were imported. Have the complete data of these days ready first. POST with token_auth in the body.
     * Requires Write access.
     *
     * @param int $idSite
     * @param string $platform
     * @param string $dateFrom YYYY-MM-DD
     * @param string $dateTo YYYY-MM-DD
     * @return array deleted
     */
    public function deleteCosts($idSite, $platform, $dateFrom, $dateTo)
    {
        $site = Input::site($idSite);
        Piwik::checkUserHasWriteAccess($site);
        self::requirePost();
        [$from, $to] = Input::range($dateFrom, $dateTo);
        return ['deleted' => (new CostStore())->delete($site, Input::platform($platform), $from, $to)];
    }

    private static function requirePost(array $bodyOnly = ['token_auth']): void
    {
        // The token must not travel in a URL, where proxies and access logs would record it.
        // During an API call Matomo copies every request parameter into $_GET and $_POST, so only
        // the raw query string shows whether a parameter was sent in the URL.
        parse_str((string) ($_SERVER['QUERY_STRING'] ?? ''), $query);
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || empty($_POST['token_auth'])
            || array_intersect_key($query, array_flip($bodyOnly))) {
            throw new InvalidArgumentException('Use POST and send ' . implode(' and ', $bodyOnly) . ' in the request body.');
        }
    }

    /**
     * Returns the imported costs per campaign for a period. Requires View access.
     *
     * @param int $idSite
     * @param string $period day, week, month, year or range
     * @param string $date
     * @param string $platform optional platform filter
     * @return array
     */
    public function getCosts($idSite, $period, $date, $platform = '')
    {
        $site = Input::site($idSite);
        Piwik::checkUserHasViewAccess($site);
        return (new CostStore())->totals($site, Analytics::period($site, $period, $date), (string) $platform);
    }

    /**
     * Joins the imported costs with Matomo campaign visits, conversions and revenue and returns
     * CPC, ROAS, cost/revenue in percent and CPA per campaign. Requires View access.
     *
     * @param int $idSite
     * @param string $period day, week, month, year or range
     * @param string $date
     * @return array siteCurrency, foreignCurrencies and rows
     */
    public function getCampaignReport($idSite, $period, $date)
    {
        $site = Input::site($idSite);
        Piwik::checkUserHasViewAccess($site);
        $range = Analytics::period($site, $period, $date);
        $costs = (new CostStore())->totals($site, $range, '');
        $anchor = $period === 'range' ? implode(',', $range) : $range[0];
        return Report::build($costs, Analytics::buckets($site, $period, $anchor, $costs), Site::getCurrencyFor($site));
    }
}
