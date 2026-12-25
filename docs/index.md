# CampaignCosts documentation

> **Beta.** The plugin was tested in Docker on Matomo 5.14 and 6.0 (43 end-to-end checks, PHPUnit). The Google Ads and Microsoft Advertising (Bing Ads) scripts have so far only been tested against simulated platform APIs. Please report problems as a [GitHub issue](https://github.com/tranpfm-a11y/plugin-CampaignCosts/issues).

CampaignCosts brings advertising spend into Matomo. You get spend, clicks, CPC, CPA, ROAS and cost as a share of revenue next to the visits, conversions and revenue Matomo already measures for each campaign.

## Requirements

- Matomo On-Premise 5.x or 6.x with PHP 8.1 or later. Matomo Cloud: according to Matomo, most plugins are preinstalled there, and in a few cases Matomo support can add more. Matomo describes uploading plugin ZIP files for On-Premise only. CampaignCosts is tested on Matomo On-Premise only and not with Matomo for WordPress.
- Installing requires Super User access.
- For the account scripts: your Matomo must be reachable over HTTPS from the internet, because Google and Microsoft send the data from their servers. `index.php` must be reachable without a login page, HTTP password or IP allowlist in front of it.
- Campaign tracking in Matomo: your ad URLs carry `utm_campaign` or `mtm_campaign` (and optionally `utm_id` or `mtm_cid`, see "Matching" below).
- ROAS and cost / revenue need the same currency in the ad account and the Matomo website. Matching daily values need the same time zone.

## Step 1: Install the plugin

1. Install **Campaign Costs** in Matomo under **Administration → Platform → Marketplace** ([Marketplace page](https://plugins.matomo.org/CampaignCosts)) and continue with item 3. Or download the version for your Matomo from GitHub: Matomo 6 needs a tag that starts with `6.` (for example `6.0.2`), Matomo 5 a tag that starts with `5.` (for example `5.0.2`). Take the ZIP of the newest matching tag under [Tags](https://github.com/tranpfm-a11y/plugin-CampaignCosts/tags), or use **Code → Download ZIP** on branch `6.x-dev` or `5.x-dev`.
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
5. If the preview looks right, schedule the script **daily**. Each run sends daily totals for the previous 30 completed days, so changes within these 30 days, including a new campaign name, are picked up by the next run that ends without an error.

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
| campaign_id | Kampagnen-ID | `007` (may be empty, no placeholder such as `--`, `0` or `n.a.`) |
| campaign_name | Kampagnenname | `Winter` |
| cost | Kosten | `1.234,50` or `1234.50` |
| currency | Währung | `EUR` |
| clicks | Klicks | `100` (empty if unknown) |
| impressions | Impressionen | `12345` (empty if unknown) |

```csv
Datum;Plattform;Kampagnen-ID;Kampagnenname;Kosten;Währung;Klicks;Impressionen
30.11.2026;meta;;Winter;1.234,50;EUR;100;12.345
```

**Excel and campaign IDs:** Excel can show a long ID as `1.23457E+10` and save it like that in a CSV. The digits are then lost, and different campaigns can get the same shortened ID. Upload the original export of the ad platform, or load it in Excel with **Data → From Text/CSV** and set the ID column to **Text**. If you enter IDs yourself, format the column as text first. Do not switch the column to a number format instead: Excel keeps only 15 digits of a number, longer IDs are changed. The preview warns about IDs in the form `1.23457E+10` and about placeholders, but it cannot recognise an ID that was rounded to 15 digits.

**One ID and day, one file:** a later file with only some of the names of a campaign ID and day removes the other names of that day (see "Renamed campaigns").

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
- With Matomo's **Marketing Campaigns Reporting** plugin, also send the campaign ID in `mtm_cid` or `utm_id`: `mtm_cid={campaignid}` in Google Ads, `mtm_cid={CampaignId}` in Microsoft Advertising (Bing Ads), once at account level. Check with a test click that the ID reaches the landing page. Costs are then matched by ID, also for renamed campaigns.
- Note: Matomo's own Google Ads example puts `{campaignid}` into `mtm_campaign`. Matomo then shows the ID as the campaign name, and without Marketing Campaigns Reporting CampaignCosts finds no matching campaign.
- Tagging Google Ads campaigns for Matomo is explained step by step in [this guide (in German)](https://nam-tran.de/artikel/matomo-google-ads/#wie-machst-du-google-ads-kampagnen-in-matomo-sichtbar).

## Renamed campaigns

An import with a campaign ID replaces everything stored for the same website, day, platform and ID, also under an older campaign name. After a rename, the next run of the account script therefore stores the campaigns and days it sends under the name the ad platform reports then.

- Without Marketing Campaigns Reporting, costs are matched by name only. If all costs in the selected period have moved to the new name, visits recorded under the old `utm_campaign` value no longer match and appear as a campaign without costs (a change of upper and lower case only does not matter). Matching by ID avoids this for visits that carry the ID, as long as the ID belongs to one platform and one currency.
- If one import contains several names for the same ID and day, all of them are kept and added up in the campaign report, separately per currency. **Send them in one file or one API request: a later import with only some of these names removes the others.**
- If an import contains rejected rows, it removes no old names, because a rejected row could be one of several names. A renamed campaign then counts twice. The result on the CSV page and `keptNames` in the API response tell you how many records are affected. Correct the rejected rows and import the complete file again, not only the corrected rows.
- Placeholders such as `--`, `0`, `-1`, `n.a.` or `unknown`, spreadsheet errors such as `#REF!` or `#N/A`, and IDs shortened by a spreadsheet (`1.23457E+10`) are not treated as campaign IDs here, because several campaigns can share them. Such records replace only the same name and keep all others, and the report matches them by campaign name. Only the whole cell counts, so `NA-Winter` is a real ID. The CSV preview and the API response point them out.
- A placeholder counts as an empty ID. If you replace `n.a.` with an empty cell and import the file again, the new records replace the old ones with the same name, day and platform (except for platform `other`).
- Platform `other` and records without a campaign ID keep every name, because no reliable ID identifies the campaign there. After a rename, both names stay until you delete the old one (see below). The same applies to IDs with the character `�`, which Matomo databases without `utf8mb4` store instead of an emoji. If one import contains the same name with `�` twice for one ID and day, two names were probably shortened to one, and the old names of that day stay. Rename the campaigns or correct the file and import again.

### Correct days counted twice by versions before 5.0.6

Up to 5.0.5 the campaign name was part of the record's identity. After a rename, the days sent again were stored under both names and the report added both. You are affected if you renamed a campaign while an import kept sending its past days: with the account scripts, or with CSV files or API requests that contain the campaign ID.

After the update, the next run of the account script that ends without an error corrects every campaign and day it sends. It reads the previous 30 days; a day for which the platform no longer returns the campaign stays as it is. The update itself deletes nothing. Correct the remaining days yourself.

**Without database access:** start with step 2 and send the whole period since the rename again. You do not have to know the affected days, because every campaign and day sent again is corrected. The plugin has no page that lists doubled days, and the campaign report shows only their sum in one row. To check a single day, call `CampaignCosts.getCosts` with `period=day`: a campaign ID that appears twice for the same platform is stored under two names. Afterwards compare the costs in the report with the ad platform.

**With database access** (for example phpMyAdmin): start with step 1.

1. Find candidates. This query only reads. Replace `matomo_` if your Matomo uses another table prefix.

   ```sql
   SELECT idsite, `date`, platform, campaign_id,
          COUNT(*) AS names,
          IF(COUNT(DISTINCT currency) = 1, SUM(cost), NULL) AS total,
          IF(COUNT(DISTINCT currency) = 1, MIN(cost), NULL) AS lowest,
          IF(COUNT(DISTINCT currency) = 1, MAX(cost), NULL) AS highest,
          GROUP_CONCAT(DISTINCT currency) AS currencies,
          GROUP_CONCAT(campaign_name ORDER BY imported_at SEPARATOR ' | ') AS campaign_names
   FROM matomo_campaign_costs
   WHERE campaign_id <> ''
   GROUP BY idsite, `date`, platform, campaign_id
   HAVING COUNT(*) > 1
   ORDER BY idsite, `date`, platform, campaign_id;
   ```

   Similar values in `lowest` and `highest` point to a rename. Two names can also be correct, for example if you imported two parts of one campaign on purpose. Compare the total with the ad platform. If `currencies` lists more than one, the amounts are empty: compare the single records. Rows with platform `other`, with a placeholder or shortened ID or with `�` in the ID cannot be corrected with step 2, see below.
2. Import these days again with the same campaign IDs and platform. The new records replace all old names, nothing has to be deleted first. For Google Ads, replace the line with `WHERE` in a copy of the script by the following one with your dates, run the copy once and then delete it, because it contains the token:

   ```js
        "WHERE segments.date BETWEEN '2026-10-01' AND '2026-10-31'";
   ```

   For Microsoft Advertising (Bing Ads) and other named platforms, upload a CSV of these days with the campaign ID column filled in.
3. Run the query again, or check single days with `CampaignCosts.getCosts`.

Step 2 does not work for platform `other`, for IDs with `�`, for placeholders and shortened IDs, and for records without a campaign ID. If you now send the real IDs for days you once imported without a usable ID, the old records stay and the costs count twice. The query does not list records without an ID. In all these cases, delete the old records first and import the days again:

- Deleting removes **all** campaigns of the platform in the chosen range, with `other` those of all networks. First make sure you have the complete data of this range for every account and network.
- The delete button on the management page removes the whole date range shown there. For single days use the API method `CampaignCosts.deleteCosts` with `dateFrom` and `dateTo`.

## Troubleshooting

| Symptom | Cause and fix |
| --- | --- |
| Script stops: "Set MATOMO_URL (HTTPS installation directory), ID_SITE and TOKEN_AUTH." | One of the three values is missing or `MATOMO_URL` is not an HTTPS address. |
| Script stops: "CampaignCosts did not accept the complete batch (HTTP ...)" | Read the response in the log: usually a wrong token, a user without Write access to `ID_SITE`, or a URL that does not point to the Matomo installation directory. Batches accepted before stay in Matomo; the next run replaces them. |
| Script stops although it ran before, the log shows "Unable to authenticate with the provided token. It is either invalid or expired." | The token has expired (by default after 180 days) or was deleted. Create a new token for the import user and replace `TOKEN_AUTH`. |
| Script stops and the log shows an HTML page instead of a response from Matomo | A login page, HTTP password or IP allowlist sits in front of Matomo. Allow POST requests to `index.php` from the internet. |
| Microsoft script stops: "Stopped at a script limit" | The account has more campaigns than one run can read. This run sent nothing to Matomo. Split the account or use the CSV upload. |
| ROAS and cost / revenue are empty | Cost currency differs from the website currency (the report shows a note), or no Matomo campaign matches the costs. If a matching campaign has no revenue, ROAS is 0 and only cost / revenue stays empty. |
| Campaign appears twice (with and without costs) | Names differ between the ad platform and `utm_campaign`. Align the names or use campaign IDs (see Matching). |
| Campaign appears as a number without costs | The ad URL puts the campaign ID into the name (`mtm_campaign={campaignid}`). Put the campaign name there, or use Marketing Campaigns Reporting with `mtm_cid` (see Matching). |
| Campaign "(UTM parameter discarded)" without costs | Your Matomo discards campaign parameters of visits without consent (hybrid tracking with the CNIL exemption). These visits count without a campaign name. ROAS and CPA per campaign then only cover visits with consent. |
| Row "Others" without costs | By default Matomo stores at most 1,000 campaigns per period, the rest goes into this summary row. It cannot be matched. |
| Costs of a campaign are too high after renaming it | Versions before 5.0.6 counted the days sent again twice. Update, let the script run once and correct remaining days as described under "Renamed campaigns". |
| Costs are shifted by one day | The ad account and the Matomo website use different time zones. Use the same time zone in both. |
| Numbers for today are missing | The scripts only send completed days. |

## HTTP API

POST to `index.php?module=API&method=CampaignCosts.importCosts&format=json` with the form fields `idSite`, `token_auth` and `rows` (JSON array, up to 10,000 objects). Requests with `token_auth` or `rows` in the URL are refused, so the token does not end up in access logs. Send all names of one campaign ID and day in the same request, because a request replaces what is stored for that ID and day (exceptions: see "Renamed campaigns"). `warningCount` and `warnings` in the response list stored rows whose campaign ID is a placeholder or was shortened by a spreadsheet. `keptNames` is only above 0 if rows were rejected (see "Renamed campaigns").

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
