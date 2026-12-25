// CampaignCosts for Matomo: daily campaign costs from one Microsoft Advertising (Bing Ads) account.
// Paste into the account's scripts page (Tools > Scripts) and schedule it daily.
// Sends only campaign totals per day (date, campaign ID and name, cost, currency, clicks, impressions).
var MATOMO_URL = 'https://analytics.example.org/'; // Matomo installation directory, HTTPS
var ID_SITE = 1;
var TOKEN_AUTH = 'REPLACE_WITH_WRITE_TOKEN'; // token of a Matomo user with Write access to ID_SITE only

function main() {
    checkSettings();
    var account = AdsApp.currentAccount();
    var currency = account.getCurrencyCode();
    var days = reportingDays(account.getTimeZone(), new Date());
    // Read all days before the first request: if an iterator stops at a script limit, nothing reaches Matomo.
    var rows = [];
    for (var i = 0; i < days.length; i++) {
        var day = days[i];
        var compact = day.replace(/-/g, '');
        var seen = {};
        var selectors = campaignSelectors();
        for (var s = 0; s < selectors.length; s++) {
            // One selector per day: getStats() then returns the totals of exactly this day.
            var campaigns = selectors[s].forDateRange(compact, compact).withCondition('Impressions > 0').get();
            var total = campaigns.totalNumEntities();
            var read = 0;
            while (campaigns.hasNext()) {
                var campaign = campaigns.next();
                read++;
                var id = exactId(campaign.getId());
                if (seen[id]) continue; // selectors may overlap
                seen[id] = true;
                var stats = campaign.getStats();
                var cost = Number(stats.getCost());
                if (!isFinite(cost) || cost < 0) {
                    throw new Error('Invalid cost for ' + day + ', campaign ' + id + '. Nothing was sent to Matomo.');
                }
                rows.push({
                    date: day, platform: 'microsoft_ads', campaignId: id,
                    campaignName: campaign.getName(), cost: cost.toFixed(4), currency: currency,
                    clicks: String(stats.getClicks()), impressions: String(stats.getImpressions())
                });
            }
            if (read !== total) {
                // Iterators stop silently at the script entity limits. Do not import incomplete days.
                throw new Error('Read ' + read + ' of ' + total + ' campaigns for ' + day +
                    '. Stopped at a script limit. Nothing was sent to Matomo.');
            }
        }
    }
    sendRows(rows);
}

// PRÜFEN: Checked against the Microsoft Advertising scripts reference, not yet run in an account.
// In a preview run confirm: Intl time zones, Audience and removed campaigns in campaigns().
function campaignSelectors() {
    // Shopping and Performance Max campaigns have their own selectors. Overlaps are removed by ID in main().
    var selectors = [AdsApp.campaigns()];
    if (typeof AdsApp.shoppingCampaigns === 'function') selectors.push(AdsApp.shoppingCampaigns());
    if (typeof AdsApp.performanceMaxCampaigns === 'function') selectors.push(AdsApp.performanceMaxCampaigns());
    return selectors;
}

function reportingDays(zone, now) {
    // The 30 completed calendar days before today in the account time zone.
    var today;
    try {
        // Microsoft maps "International Date Line West" to GMT-12, which is not an IANA name.
        var timeZone = zone === 'GMT-12' ? 'Etc/GMT+12' : zone;
        var parts = new Intl.DateTimeFormat('en-US', {
            timeZone: timeZone, year: 'numeric', month: '2-digit', day: '2-digit'
        }).formatToParts(now);
        var date = {};
        parts.forEach(function (part) { date[part.type] = part.value; });
        today = Date.UTC(Number(date.year), Number(date.month) - 1, Number(date.day));
        if (!isFinite(today)) throw new Error('no date');
    } catch (e) {
        // The newest day may then still be incomplete. The next daily run replaces it.
        Logger.log('CampaignCosts: time zone ' + zone + ' not available, using UTC dates.');
        today = Date.UTC(now.getUTCFullYear(), now.getUTCMonth(), now.getUTCDate());
    }
    var days = [];
    for (var offset = 30; offset >= 1; offset--) {
        days.push(new Date(today - offset * 86400000).toISOString().slice(0, 10));
    }
    return days;
}

// JavaScript rounds numbers above 9007199254740991. A rounded ID would be the ID of another campaign.
function exactId(value) {
    if (typeof value === 'number' && !(value <= 9007199254740991)) {
        throw new Error('Campaign ID ' + value + ' is not exact. Nothing was sent to Matomo.');
    }
    return String(value);
}

// Kept in each file so it can be pasted directly into the account editor.
function checkSettings() {
    // A copied token often contains a space, a line break or an invisible character. Matomo would refuse it.
    if (typeof TOKEN_AUTH === 'string') TOKEN_AUTH = TOKEN_AUTH.replace(/[\s\u200B-\u200D\u2060\uFEFF]+/g, '');
    if (!/^https:\/\/[^/?#@\s]+(?:\/[^?#\s]*)?$/.test(MATOMO_URL) ||
        !/^[1-9]\d*$/.test(String(ID_SITE)) || !TOKEN_AUTH || TOKEN_AUTH === 'REPLACE_WITH_WRITE_TOKEN') {
        throw new Error('Set MATOMO_URL (HTTPS installation directory), ID_SITE and TOKEN_AUTH.');
    }
}

function sendRows(rows) {
    // Batches of 250 rows. If a later batch fails, the batches before it stay in Matomo and single days can be
    // incomplete until the next run, which sends the last 30 completed days again and replaces the stored rows.
    for (var start = 0; start < rows.length; start += 250) {
        sendBatch(rows.slice(start, start + 250));
    }
    Logger.log('CampaignCosts: ' + rows.length + ' daily campaign rows sent to Matomo.');
}

function sendBatch(rows) {
    // The token travels in the POST body, never in the URL.
    var url = MATOMO_URL.replace(/\/+$/, '') + '/index.php?module=API&method=CampaignCosts.importCosts&format=json';
    var response = UrlFetchApp.fetch(url, {
        method: 'POST', contentType: 'application/x-www-form-urlencoded',
        payload: 'idSite=' + encodeURIComponent(ID_SITE) + '&token_auth=' + encodeURIComponent(TOKEN_AUTH) +
            '&rows=' + encodeURIComponent(JSON.stringify(rows)),
        muteHttpExceptions: true
    });
    var status = response.getResponseCode();
    var result = null;
    try {
        result = JSON.parse(response.getContentText());
    } catch (e) {
        result = null;
    }
    if (status < 200 || status >= 300 || !result || result.result === 'error' || !Array.isArray(result.rejected) ||
        result.rejected.length || Number(result.inserted) + Number(result.replaced) !== rows.length) {
        // The plugin stores the valid rows of a batch even if it rejects others.
        var stored = result && Array.isArray(result.rejected) ? Number(result.inserted) + Number(result.replaced) : 0;
        Logger.log('CampaignCosts HTTP ' + status + ': ' + failureReason(result, rows.length) + (stored > 0 ? ' ' + storedSummary(result) : ''));
        throw new Error('CampaignCosts did not accept the complete batch (HTTP ' + status + '). ' +
            (stored > 0 ? stored + ' of ' + rows.length + ' rows are already stored in Matomo. ' : '') + 'See the log.');
    }
    Logger.log('CampaignCosts HTTP ' + status + ': ' + storedSummary(result));
}

function storedSummary(result) {
    return Number(result.inserted) + ' inserted, ' + Number(result.replaced) + ' replaced.' + noticeSummary(result);
}

// Never log the raw response: an error page of a server, proxy or firewall can repeat the request with the token.
function failureReason(result, expected) {
    if (result && result.result === 'error') return safeText(result.message);
    if (!result || !Array.isArray(result.rejected)) {
        return 'the response is no answer of the plugin. Check MATOMO_URL, redirects, the firewall and the Matomo server log.';
    }
    if (!result.rejected.length) {
        return (Number(result.inserted) + Number(result.replaced) || 0) + ' of ' + expected + ' rows stored.';
    }
    return result.rejected.length + ' rows rejected.' + result.rejected.slice(0, 3).map(function (row) {
        return ' Row ' + Number(row.row) + ': ' + safeText(row.reason).replace(/\.$/, '') + '.';
    }).join('');
}

function safeText(text) {
    // A line break in an answer must not look like a further line of this log.
    return String(text).replace(/[\x00-\x1f\x7f-\x9f\u2028\u2029]+/g, ' ').split(TOKEN_AUTH).join('[redacted]')
        .replace(/[0-9a-f]{32,}/gi, '[redacted]').slice(0, 300);
}

function noticeSummary(result) {
    // Plugin versions before 5.0.7 and 6.0.7 send no notices.
    var notices = result.notices || {};
    var count = function (kinds) {
        var sum = 0;
        var example = null;
        kinds.forEach(function (kind) {
            if (!notices[kind] || !notices[kind].count) return;
            sum += Number(notices[kind].count);
            example = example || (notices[kind].examples || [])[0];
        });
        return {sum: sum, example: example ? ', for example ' + safeText(example.date + ', campaign ID ' + (example.campaignId || '-')) : ''};
    };
    var renamed = count(['renamed']);
    var kept = count(['sameId', 'sameName', 'withoutId']);
    var repeated = count(['repeated']);
    return (result.warningCount ? ' ' + Number(result.warningCount) + ' rows have no campaign ID that identifies a campaign.' : '') +
        (renamed.sum ? ' ' + renamed.sum + ' rows stored under an old name were replaced' + renamed.example + '.' : '') +
        (kept.sum ? ' ' + kept.sum + ' stored rows stay and may count twice' + kept.example +
            '. See "Costs that may count twice" in the documentation of the plugin.' : '') +
        (repeated.sum ? ' ' + repeated.sum + ' rows repeat another row of this batch.' : '');
}
