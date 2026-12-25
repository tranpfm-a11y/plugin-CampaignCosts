// CampaignCosts for Matomo: daily campaign costs from one Google Ads account.
// Paste into the account's script editor (Tools > Bulk actions > Scripts) and schedule it daily.
// Sends only campaign totals per day (date, campaign ID and name, cost, currency, clicks, impressions).
var MATOMO_URL = 'https://analytics.example.org/'; // Matomo installation directory, HTTPS
var ID_SITE = 1;
var TOKEN_AUTH = 'REPLACE_WITH_WRITE_TOKEN'; // token of a Matomo user with Write access to ID_SITE only

function main() {
    checkSettings();
    // LAST_30_DAYS ends yesterday in the account time zone. Google omits rows whose metrics are all zero.
    var query = 'SELECT segments.date, campaign.id, campaign.name, customer.currency_code, ' +
        'metrics.cost_micros, metrics.clicks, metrics.impressions FROM campaign ' +
        'WHERE segments.date DURING LAST_30_DAYS';
    // Read and check all rows before the first request: an error while reading sends nothing to Matomo.
    var report = AdsApp.search(query);
    var rows = [];
    while (report.hasNext()) {
        var row = report.next();
        var metrics = row.metrics || {};
        rows.push({
            date: row.segments.date, platform: 'google_ads',
            campaignId: exactId(row.campaign.id), campaignName: row.campaign.name,
            cost: costFromMicros(metrics.costMicros), currency: row.customer.currencyCode,
            clicks: count(metrics.clicks), impressions: count(metrics.impressions)
        });
    }
    sendRows(rows);
}

function count(value) {
    // A metric with value zero can be missing from a search row.
    var text = value === undefined || value === null ? '0' : String(value);
    if (!/^\d+$/.test(text)) throw new Error('Invalid count: ' + text);
    return text;
}

function costFromMicros(value) {
    // One million micros are one unit of the account currency. Round once to DECIMAL(14,4).
    var micros = value === undefined || value === null ? '0' : String(value);
    if (!/^\d{1,16}$/.test(micros)) throw new Error('Invalid cost_micros: ' + micros);
    var units = Number(micros.slice(0, -2) || '0');
    if (Number(micros.slice(-2)) >= 50) units += 1;
    return Math.floor(units / 10000) + '.' + ('0000' + (units % 10000)).slice(-4);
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
        method: 'post', contentType: 'application/x-www-form-urlencoded',
        payload: 'idSite=' + encodeURIComponent(ID_SITE) + '&token_auth=' + encodeURIComponent(TOKEN_AUTH) +
            '&rows=' + encodeURIComponent(JSON.stringify(rows)),
        followRedirects: false, muteHttpExceptions: true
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
