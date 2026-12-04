# CampaignCosts documentation

> **Beta.** The plugin was tested in Docker on Matomo 5.14 and 6.0 (26 end-to-end checks, PHPUnit). The Google Ads and Microsoft Advertising (Bing Ads) scripts have so far only been tested against simulated platform APIs. Please report problems as a [GitHub issue](https://github.com/tranpfm-a11y/plugin-CampaignCosts/issues).

CampaignCosts brings advertising spend into Matomo. You get spend, clicks, CPC, CPA, ROAS and cost as a share of revenue next to the visits, conversions and revenue Matomo already measures for each campaign.

## Requirements

- Matomo On-Premise 5.x or 6.x with PHP 8.1 or later. Matomo Cloud: according to Matomo, most plugins are preinstalled there, and in a few cases Matomo support can add more. Matomo describes uploading plugin ZIP files for On-Premise only. CampaignCosts is tested on Matomo On-Premise only and not with Matomo for WordPress.
- Installing requires Super User access.
- For the account scripts: your Matomo must be reachable over HTTPS from the internet, because Google and Microsoft send the data from their servers. `index.php` must be reachable without a login page, HTTP password or IP allowlist in front of it.
- Campaign tracking in Matomo: your ad URLs carry `utm_campaign` or `mtm_campaign` (and optionally `utm_id` or `mtm_cid`, see "Matching" below).
- ROAS and cost / revenue need the same currency in the ad account and the Matomo website. Matching daily values need the same time zone.

## Step 1: Install the plugin

1. Download the version for your Matomo from GitHub: Matomo 6 needs a tag that starts with `6.` (for example `6.0.2`), Matomo 5 a tag that starts with `5.` (for example `5.0.2`). Take the ZIP of the newest matching tag under [Tags](https://github.com/tranpfm-a11y/plugin-CampaignCosts/tags), or use **Code → Download ZIP** on branch `6.x-dev` or `5.x-dev`. Once Matomo has approved CampaignCosts for the Marketplace, you can also install it under **Administration → Platform → Marketplace**.
2. As a Super User, open **Administration → Plugins → Manage Plugins** and click **upload a plugin in .zip format** in the introduction. Choose the ZIP, confirm your password and click **Upload ZIP file**. Uploading works only if `enable_plugin_upload = 1` is set in the `[General]` section of `config/config.ini.php`. Matomo warns that anyone who gains Super User access can then run PHP code through a plugin, so set the value back to `0` after the installation. For a manual installation, unpack the ZIP and copy its folder to `plugins/CampaignCosts` (the folder must be named `CampaignCosts`).
3. Activate **CampaignCosts**. The plugin creates one database table and makes no outbound requests.

## Step 2: Create a user and a token for the import

1. Invite a dedicated Matomo user (for example `costs-import`) under **Administration → System → Users** with **Invite a new user**. Matomo sends the invitation by email and it expires after 7 days by default, so use a mailbox you can read. Give the user the **Write** role for the one website that should receive the costs, and no other access.
2. Accept the invitation, set a password and log in as that user. Open **Administration → Personal → Security**, click **Create new token** and confirm your password.
3. Keep **Only allow secure requests** enabled: the scripts send the token in the POST body. In Matomo 6, set **Token access level** to **Write**.
4. By default Matomo sets the token to expire after 180 days and emails a reminder 30 days before. After that date Matomo rejects the token and the import stops. Note the date and replace the token in the script in time.
5. Copy the token right away, Matomo shows it only once. Use it only in the account script. Anyone who can view scripts in the ad account can read it, and with the Write role it could also create or delete goals on this website. That is why the user gets access to this one website only.

## Step 3a: Send costs from Google Ads

1. In Google Ads open the account's **Scripts** page (Tools → Bulk actions → Scripts, or type "Scripts" into the Google Ads search; menu names may differ slightly between interface versions) and create a new script.
2. Paste the content of [`scripts/google-ads-script.js`](https://github.com/tranpfm-a11y/plugin-CampaignCosts/blob/6.x-dev/scripts/google-ads-script.js).
3. Set the three values at the top:
   ```js
   var MATOMO_URL = 'https://analytics.example.org/'; // your Matomo installation directory, HTTPS
   var ID_SITE = 1;                                  // numeric website ID in Matomo
   var TOKEN_AUTH = 'REPLACE_WITH_WRITE_TOKEN';      // token from step 2
   ```
4. Click **Authorize** and select all checkboxes on Google's consent screen; according to Google, scripts fail otherwise. Then click **Preview**. The preview already sends the costs to Matomo: Google only holds back changes to the ad account, and the script does not check for preview mode. A later run replaces the same days. The log shows how many records Matomo inserted or replaced. If Matomo rejects records, the script stops and the log shows the reason.
5. If the preview looks right, schedule the script **daily**. Each run sends daily totals for the previous 30 completed days, so changes within these 30 days are picked up by the next run.

The script reads all campaign types and sends only campaign totals per day: date, campaign ID and name, cost, currency, clicks and impressions. No personal data. The token travels in the POST body, never in the URL, and is masked in the log.

The script first reads all rows and only then sends them to Matomo, in batches of 250 rows. If reading fails, nothing is sent. If a later batch fails, the batches sent before it stay in Matomo, so single days can be incomplete until the next complete run. Each run sends the previous 30 completed days again and replaces the records already stored. Fix the cause shown in the log and run the script again.

## Step 3b: Send costs from Microsoft Advertising (Bing Ads)

Same as Google Ads, with [`scripts/microsoft-advertising-script.js`](https://github.com/tranpfm-a11y/plugin-CampaignCosts/blob/6.x-dev/scripts/microsoft-advertising-script.js) in **Tools → Scripts** of the Microsoft Advertising account. It reads search, Shopping and Performance Max campaigns. Here too, the preview already sends the costs to Matomo.

The script first reads all 30 days of all campaigns and checks for each day that it read as many campaigns as Microsoft reports. Only then does it send. If a run hits a script limit of the platform while reading, the script stops with an error and sends nothing. If a later batch fails while sending, the batches sent before it stay in Matomo, and the next run replaces them as described for Google Ads.

## Step 3c: Upload a CSV (Meta, LinkedIn, TikTok or any other platform)

1. Open **Administration → Websites → Campaign costs** for the website. Users without an Admin role see the section as **Measurables**.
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

- Without further plugins, costs are matched by campaign name (trimmed, case-insensitive). The value in `utm_campaign` or `mtm_campaign` must equal the campaign name in the ad account. Microsoft Advertising (Bing Ads) fills it with `{Campaign}` or UTM auto-tagging. For Google Ads, Google lists no placeholder for the campaign name, so set the name per campaign. Give campaigns distinct names.
- With Matomo's **Marketing Campaigns Reporting** plugin, also send the campaign ID in `mtm_cid` or `utm_id`: `mtm_cid={campaignid}` in Google Ads, `mtm_cid={CampaignId}` in Microsoft Advertising (Bing Ads), once at account level. Check with a test click that the ID reaches the landing page. Costs are then matched by ID, which also survives renamed campaigns.
- Note: Matomo's own Google Ads example puts `{campaignid}` into `mtm_campaign`. Matomo then shows the ID as the campaign name, and without Marketing Campaigns Reporting CampaignCosts finds no matching campaign.

## Troubleshooting

| Symptom | Cause and fix |
| --- | --- |
| Script stops: "Set MATOMO_URL (HTTPS installation directory), ID_SITE and TOKEN_AUTH." | One of the three values is missing or `MATOMO_URL` is not an HTTPS address. |
| Script stops: "CampaignCosts did not accept the complete batch (HTTP ...)" | Read the response in the log: usually a wrong token, a user without Write access to `ID_SITE`, or a URL that does not point to the Matomo installation directory. Batches accepted before stay in Matomo; the next run replaces them. |
| Script stops although it ran before, the log shows "Unable to authenticate with the provided token. It is either invalid or expired." | The token has expired (by default after 180 days) or was deleted. Create a new token for the import user and replace `TOKEN_AUTH`. |
| Script stops and the log shows an HTML page instead of a response from Matomo | A login page, HTTP password or IP allowlist sits in front of Matomo. Allow POST requests to `index.php` from the internet. |
| Microsoft script stops: "Stopped at a script limit" | The account has more campaigns than one run can read. This run sent nothing to Matomo. Split the account or use the CSV upload. |
| ROAS and cost / revenue are empty | Cost currency differs from the website currency (the report shows a note), or there is no revenue. |
| Campaign appears twice (with and without costs) | Names differ between the ad platform and `utm_campaign`. Align the names or use campaign IDs (see Matching). |
| Campaign appears as a number without costs | The ad URL puts the campaign ID into the name (`mtm_campaign={campaignid}`). Put the campaign name there, or use Marketing Campaigns Reporting with `mtm_cid` (see Matching). |
| Campaign "(UTM parameter discarded)" without costs | Your Matomo discards campaign parameters of visits without consent (hybrid tracking with the CNIL exemption). These visits count without a campaign name. ROAS and CPA per campaign then only cover visits with consent. |
| Row "Others" without costs | By default Matomo stores at most 1,000 campaigns per period, the rest goes into this summary row. It cannot be matched. |
| Costs are shifted by one day | The ad account and the Matomo website use different time zones. Use the same time zone in both. |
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
