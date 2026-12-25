# CampaignCosts

## Description

> **Beta.** Tested in Docker on Matomo 5.14 and 6.0 (43 end-to-end checks, PHPUnit). The Google Ads and Microsoft Advertising (Bing Ads) scripts have so far only been tested against simulated platform APIs, not in live ad accounts. Please report problems as a GitHub issue.

CampaignCosts adds advertising spend to Matomo’s Acquisition reports. Import daily campaign totals from Google Ads or Microsoft Advertising with an account script, or upload a CSV from another platform. The report shows spend, clicks, visits, conversions, revenue, CPC, CPA, ROAS and cost as a percentage of revenue. The plugin makes no outbound requests and collects no visitor identifiers.

## Setup

1. Install the ZIP in Matomo and activate **CampaignCosts**. Use a tag that starts with `6.` for Matomo 6 and a tag that starts with `5.` for Matomo 5. Uploading a ZIP requires Super User access and `enable_plugin_upload = 1` in `config/config.ini.php`; set it back to `0` afterwards. The plugin requires PHP 8.1 or later and was tested with Matomo 5.14 and 6.0.
2. Create a dedicated Matomo user with **Write** access only to the destination website. Generate a personal authentication token for that user. By default Matomo lets new tokens expire after 180 days, so replace the token in the script before that date.
3. Copy the appropriate file from `scripts/` into the advertising account’s script editor. Set `MATOMO_URL` to the HTTPS installation directory, `ID_SITE` to the numeric website ID and `TOKEN_AUTH` to the token. Users who can view scripts in the advertising account can read this token. Schedule one run per day. Each run sends daily totals for the preceding 30 completed days. The preview already sends costs to Matomo. Both scripts read all rows before they send anything, so a run that fails while reading sends nothing. The Google Ads script reads all campaign types. The Microsoft Advertising script reads the campaign, Shopping and Performance Max selectors.
4. For CSV imports, open **Administration → Websites → Campaign costs** on the destination website (users without an Admin role see the section as **Measurables**). Choose a UTF-8 file of up to 5 MiB, review the accepted and rejected records, then import the valid records. The same page lists imported date ranges and lets you delete them.
5. Open **Acquisition → Campaign costs**, select a period or add the widget to a dashboard. Users need View access to read the report.

CSV accepts comma, semicolon and tab delimiters, ISO dates and German dates such as `30.11.2026` or `1.12.2026`. Include all eight headers in German or English. Quote delimiters in names and double embedded quotation marks. Leave unknown clicks and impressions empty. Keep all names of one campaign ID and day in one file: a second file with only some of them removes the others. Load or enter campaign IDs in Excel as text, otherwise Excel can shorten them to a form such as `1.23457E+10`. A German `Datum` header makes `1.234` mean one thousand two hundred and thirty-four. With an English `date` header it means 1.234. A decimal comma is accepted in either format.

```csv
Datum;Plattform;Kampagnen-ID;Kampagnenname;Kosten;Währung;Klicks;Impressionen
30.11.2026;meta;;Winter;1.234,50;EUR;100;12.345
```

Allowed platforms are `google_ads`, `microsoft_ads`, `meta`, `linkedin`, `tiktok` and `other`.

### HTTP API

Use the Matomo API at `index.php?module=API&method=CampaignCosts.importCosts&format=json`. POST form fields `idSite`, `token_auth` and `rows`. The latter contains a JSON array with up to 10,000 objects. Requests with `token_auth` or `rows` in the URL are refused, so the token does not end up in access logs.

```json
[{"date":"2026-11-30","platform":"google_ads","campaignId":"007","campaignName":"Winter","cost":40.50,"currency":"EUR","clicks":25,"impressions":1000}]
```

Dates use the website calendar. Send non-negative amounts with up to four decimal places, an uppercase three-letter currency and integer counts. Send all names of one campaign ID and day in the same request. Strings preserve large integer values and leading zeros in IDs. The response includes `inserted`, `replaced`, `rejectedCount`, `rejected`, `warningCount` and `warnings` (stored rows with an unusable campaign ID). If rows were rejected, `keptNames` counts the older records of the same campaigns and days that are still stored under another name or placeholder: if they are outdated, for example after a rename, their costs count twice until you import the complete data again. Each rejection identifies the one-based input row and gives a reason. A malformed array or an oversized batch fails before any write.

| API method | Parameters | Access |
| --- | --- | --- |
| `CampaignCosts.getCosts` | `idSite, period, date`, optional `platform` | View |
| `CampaignCosts.getCampaignReport` | `idSite, period, date` | View |
| `CampaignCosts.deleteCosts` | `idSite, platform, dateFrom, dateTo` and token in POST body | Write |

Use `day`, `week`, `month` or `year` with an ISO date, `today` or `yesterday`. Use `period=range` with two comma-separated ISO dates, `lastN` or `previousN` for an inclusive range.

## FAQ

**What happens when I import the same day again?** A record with the same website, day, platform, campaign ID and campaign name replaces the previous record, including its currency and source. A record with a campaign ID also replaces the records of that ID and day stored under other names, so a renamed campaign is not counted twice. **Do not split one campaign ID across files or requests:** a later import with only some of its names for a day removes the other names of that day. Two names for the same ID and day are kept only if one import contains both. Platform `other`, records without a usable campaign ID (empty, a placeholder such as `--`, `0`, `n.a.` or `unknown`, a spreadsheet error such as `#REF!`, or shortened by a spreadsheet as in `1.23457E+10`) and imports with rejected rows keep every name (one more exception, for databases without `utf8mb4`, is described under "Renamed campaigns" in the documentation). A placeholder counts as an empty ID: a later record with the same name, day and platform replaces it, no matter which placeholder either of them has (except for platform `other`). If you send real IDs for days that are stored without them, delete these days first, otherwise their costs count twice. A campaign or day that is missing from the import keeps its previous values. To correct any other changed key, remove the affected platform/date range and reimport its complete data.

**I used an older version and renamed a campaign. What now?** Versions before 6.0.6 counted the days sent again after a rename twice. After the update, the next run of the account script that ends without an error corrects every campaign and day it sends (it reads the previous 30 days). Older days stay doubled until you import them again: see [Renamed campaigns](docs/index.md#renamed-campaigns).

**How does matching work?** Tag visits with `utm_campaign` or `mtm_campaign`; the value must equal the campaign name in the ad account. The core report matches trimmed names case-insensitively. With Marketing Campaigns Reporting, also send the campaign ID in `utm_id` or `mtm_cid` (`mtm_cid={campaignid}` in Google Ads, `mtm_cid={CampaignId}` in Microsoft Advertising (Bing Ads)) to match by campaign ID, and check with a test click that it reaches the landing page. Do not put `{campaignid}` into `mtm_campaign`: Matomo then shows the ID as the campaign name, and without Marketing Campaigns Reporting no costs match. Keep campaign IDs as strings. Give campaigns distinct names when matching by name. Ambiguous and unmatched entries remain visible.

**Which conversions count?** For an ecommerce website the report uses orders and order revenue. For other websites it uses goal conversions and goal revenue. These figures come from Matomo’s campaign archives. ROAS is revenue divided by spend. A ROAS of 2 means two units of revenue per unit spent.

**Why are some cells empty?** Missing counterparts, unknown clicks and zero denominators leave the corresponding metrics empty. Costs stay in the imported currency and revenue stays in the website currency. ROAS and the cost-to-revenue percentage require matching currencies.

Full documentation: [docs/index.md](docs/index.md). FAQ: [docs/faq.md](docs/faq.md). German guide: [docs/anleitung-de.md](docs/anleitung-de.md).

## Author

Nam Tran, freelance Google Ads and tracking consultant in Munich, Germany.

- Website: [nam-tran.de](https://nam-tran.de/)
- LinkedIn: [Nam Tran](https://www.linkedin.com/in/namtranmuenchen/)
- Matomo setup, campaign tracking and audits (in German): [Matomo consulting](https://nam-tran.de/matomo-experte/)
- Questions about the plugin: [GitHub issues](https://github.com/tranpfm-a11y/plugin-CampaignCosts/issues)

## Changelog

See [CHANGELOG.md](CHANGELOG.md).
