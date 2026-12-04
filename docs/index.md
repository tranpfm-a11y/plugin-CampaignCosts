# CampaignCosts documentation

> **Beta.** The plugin was tested in Docker on Matomo 5.14 and 6.0 (26 end-to-end checks, PHPUnit). The Google Ads and Microsoft Advertising (Bing Ads) scripts have so far only been tested against simulated platform APIs. Please report problems as a [GitHub issue](https://github.com/tranpfm-a11y/plugin-CampaignCosts/issues).

CampaignCosts brings advertising spend into Matomo. You get spend, clicks, CPC, CPA, ROAS and cost as a share of revenue next to the visits, conversions and revenue Matomo already measures for each campaign.

## Requirements

- Matomo On-Premise 5.x or 6.x with PHP 8.1 or later. Matomo Cloud does not allow uploading your own plugins.
- For the account scripts: your Matomo must be reachable over HTTPS from the internet, because Google and Microsoft send the data from their servers.
- Campaign tracking in Matomo: your ad URLs carry `utm_campaign` or `mtm_campaign` (and optionally `utm_id` or `mtm_cid`, see "Matching" below).

## Step 1: Install the plugin

1. In Matomo open **Administration → Platform → Marketplace** and install **CampaignCosts**, or upload the ZIP under **Administration → Plugins** (uploads require `enable_plugin_upload = 1` in the `[General]` section of `config/config.ini.php`).
2. Activate **CampaignCosts**. The plugin creates one database table and makes no outbound requests.

## Step 2: Create a user and a token for the import

1. Create a dedicated Matomo user (for example `costs-import`) with **Write** access to the one website that should receive the costs, and no other access.
2. Log in as that user, open **Administration → Personal → Security** and create an authentication token.
3. Use this token only in the account script. Anyone who can view scripts in the ad account can read it, which is why the user should have access to this single website only.

## Step 3a: Send costs from Google Ads

1. In Google Ads open the account's **Scripts** page (Tools → Bulk actions → Scripts; menu names may differ slightly between interface versions) and create a new script.
2. Paste the content of [`scripts/google-ads-script.js`](https://github.com/tranpfm-a11y/plugin-CampaignCosts/blob/6.x-dev/scripts/google-ads-script.js).
3. Set the three values at the top:
   ```js
   var MATOMO_URL = 'https://analytics.example.org/'; // your Matomo installation directory, HTTPS
   var ID_SITE = 1;                                  // numeric website ID in Matomo
   var TOKEN_AUTH = 'REPLACE_WITH_WRITE_TOKEN';      // token from step 2
   ```
4. Authorize the script and click **Preview** first. The log shows how many records were sent and how many Matomo inserted, replaced or rejected.
5. If the preview looks right, schedule the script **daily**. Each run sends daily totals for the previous 30 completed days, so later corrections by Google are picked up automatically.

The script reads all campaign types and sends only campaign totals per day: date, campaign ID and name, cost, currency, clicks and impressions. No personal data. The token travels in the POST body, never in the URL, and is masked in the log.

## Step 3b: Send costs from Microsoft Advertising (Bing Ads)

Same as Google Ads, with [`scripts/microsoft-advertising-script.js`](https://github.com/tranpfm-a11y/plugin-CampaignCosts/blob/6.x-dev/scripts/microsoft-advertising-script.js) in **Tools → Scripts** of the Microsoft Advertising account. It reads search, Shopping and Performance Max campaigns. If a run hits the platform's script limits, the script stops instead of sending a partial import.

## Step 3c: Upload a CSV (Meta, LinkedIn, TikTok or any other platform)

1. Open **Administration → Measurables → Campaign costs** for the website.
2. Choose a UTF-8 CSV file of up to 5 MiB. You first see a preview with every accepted and rejected row and the reason. Then import the valid rows.
3. The same page lists imported date ranges and lets you delete them.

All eight columns are required (German or English headers; spaces, `_` and `-` in headers are ignored), comma, semicolon or tab as delimiter:

| English | German | Example |
| --- | --- | --- |
| date | Datum | `2026-11-30` or `30.11.2026` |
| platform | Plattform | `google_ads`, `microsoft_ads`, `meta`, `linkedin`, `tiktok`, `other` |
| campaign_id | Kampagnen-ID | `007` (may be empty) |
| campaign_name | Kampagnenname | `Winter` |
| cost | Kosten | `1.234,50` or `1234.50` |
| currency | Währung | `EUR` |
| clicks | Klicks | `100` (empty if unknown) |
| impressions | Impressionen | `12345` (empty if unknown) |

```csv
Datum;Plattform;Kampagnen-ID;Kampagnenname;Kosten;Währung;Klicks;Impressionen
30.11.2026;meta;;Winter;1.234,50;EUR;100;12.345
```

With a German `Datum` header, `1.234` means one thousand two hundred thirty-four. With an English `date` header it means 1.234. A decimal comma is accepted in both.

## Step 4: Read the report

Open **Acquisition → Campaign costs** or add the widget to a dashboard. Users with View access can read the report.

| Column | Meaning |
| --- | --- |
| Cost | imported cost in the imported currency |
| Clicks | imported clicks (empty if unknown) |
| Visits, Conversions, Revenue | from Matomo's campaign reports (orders and order revenue for ecommerce websites, goals otherwise) |
| CPC | cost / clicks |
| CPA | cost / conversions |
| ROAS | revenue / cost (2 means two units of revenue per unit spent) |
| Cost / revenue (%) | cost as a percentage of revenue |

Rows without a counterpart stay visible as "Costs without a matching Matomo campaign" and "Matomo campaign without costs".

## Matching

- Without further plugins, costs are matched to Matomo campaigns by name (trimmed, case-insensitive). Give campaigns distinct names.
- With Matomo's **Marketing Campaigns Reporting** plugin, add `utm_id` or `mtm_cid` with the platform campaign ID to your ad URLs. Then costs are matched by ID, which also survives renamed campaigns.

## Troubleshooting

| Symptom | Cause and fix |
| --- | --- |
| Script stops: "Set MATOMO_URL (HTTPS installation directory), ID_SITE and TOKEN_AUTH." | One of the three values is missing or `MATOMO_URL` is not an HTTPS address. |
| Script stops: "CampaignCosts did not accept the complete batch (HTTP ...)" | Read the response in the log: usually a wrong token, a user without Write access to `ID_SITE`, or a URL that does not point to the Matomo installation directory. |
| Microsoft script stops: "Stopped at a script limit" | The account has more campaigns than one run can read. Nothing partial is imported; split the account or use the CSV upload. |
| ROAS and cost / revenue are empty | Cost currency differs from the website currency (the report shows a note), or there is no revenue. |
| Campaign appears twice (with and without costs) | Names differ between the ad platform and `utm_campaign`. Align the names or use campaign IDs (see Matching). |
| Numbers for today are missing | The scripts only send completed days. |

## HTTP API

POST to `index.php?module=API&method=CampaignCosts.importCosts&format=json` with the form fields `idSite`, `token_auth` and `rows` (JSON array, up to 10,000 objects). Requests with `token_auth` or `rows` in the URL are refused, so the token does not end up in access logs.

```json
[{"date":"2026-11-30","platform":"google_ads","campaignId":"007","campaignName":"Winter","cost":40.50,"currency":"EUR","clicks":25,"impressions":1000}]
```

| API method | Parameters | Access |
| --- | --- | --- |
| `CampaignCosts.importCosts` | `idSite`, `rows`, token in POST body | Write |
| `CampaignCosts.getCosts` | `idSite, period, date`, optional `platform` | View |
| `CampaignCosts.getCampaignReport` | `idSite, period, date` | View |
| `CampaignCosts.deleteCosts` | `idSite, platform, dateFrom, dateTo`, token in POST body | Write |

## Privacy

The plugin stores only campaign totals per day. It sets no cookies, collects no visitor identifiers and makes no outbound connections.

A German guide is available in [`docs/anleitung-de.md`](https://github.com/tranpfm-a11y/plugin-CampaignCosts/blob/6.x-dev/docs/anleitung-de.md).
