# FAQ

**Does it work with Matomo Cloud?**
CampaignCosts is tested on Matomo On-Premise 5.x and 6.x only. According to Matomo, most plugins are preinstalled in Matomo Cloud, and in a few cases Matomo support can add more. Matomo describes uploading plugin ZIP files for On-Premise only.

**What happens when I import the same day again?**
A record with the same website, day, platform, campaign ID and campaign name replaces the previous record, including its currency and source. A record with a campaign ID also replaces the records of that ID and day stored under other names, so a renamed campaign is not counted twice. **Do not split one campaign ID across files or requests:** a later import with only some of its names for a day removes the other names of that day. Two names for the same ID and day are kept only if one import contains both. Platform `other`, records without a usable campaign ID (empty, a placeholder such as `--`, `0`, `n.a.` or `unknown`, a spreadsheet error such as `#REF!`, or shortened by a spreadsheet as in `1.23457E+10`) and imports with rejected rows keep every name (one more exception, for databases without `utf8mb4`, is described under "Renamed campaigns" in the documentation). A placeholder counts as an empty ID: a later record with the same name, day and platform replaces it, no matter which placeholder either of them has (except for platform `other`). If you send real IDs for days that are stored without them, delete these days first, otherwise their costs count twice. A campaign or day that is missing from the import keeps its previous values. To correct any other changed key, delete the affected platform and date range and reimport its complete data.

**I used an older version and renamed a campaign. What now?**
Versions before 6.0.6 counted the days sent again after a rename twice. After the update, the next run of the account script that ends without an error corrects every campaign and day it sends (it reads the previous 30 days). Older days stay doubled until you import them again. The documentation describes how to find and correct them under "Renamed campaigns".

**How does matching work?**
Tag visits with `utm_campaign` or `mtm_campaign`; the value must equal the campaign name in the ad account. The core report matches trimmed names case-insensitively. With Marketing Campaigns Reporting, also send the campaign ID in `utm_id` or `mtm_cid` (`mtm_cid={campaignid}` in Google Ads, `mtm_cid={CampaignId}` in Microsoft Advertising (Bing Ads)) and check with a test click that it reaches the landing page. Costs are then matched by campaign ID. Do not put `{campaignid}` into `mtm_campaign` as Matomo's own Google Ads example does: Matomo then shows the ID as the campaign name, and without Marketing Campaigns Reporting no costs match. Keep campaign IDs as strings. Ambiguous and unmatched entries remain visible.

**Which conversions count?**
For an ecommerce website the report uses orders and order revenue, otherwise goal conversions and goal revenue, both from Matomo's campaign archives.

**Why are some cells empty?**
Missing counterparts, unknown clicks and zero denominators leave the metric empty. Costs stay in the imported currency and revenue in the website currency. ROAS and cost / revenue need matching currencies.

**Is personal data transferred?**
No. The scripts send daily campaign totals only (date, campaign ID and name, cost, currency, clicks, impressions). The plugin sets no cookies and makes no outbound requests.

**Who can see the token?**
Everyone with access to scripts in the ad account. Therefore use a dedicated Matomo user with Write access to one website only.

**What happens when the token expires?**
Matomo rejects it, the script stops and the log shows Matomo's error message: "Unable to authenticate with the provided token. It is either invalid or expired." By default Matomo sets new tokens to expire after 180 days and sends a reminder 30 days before. Create a new token for the import user and replace `TOKEN_AUTH` in the script.

**Is this an official Google, Microsoft or Matomo product?**
No. It is an independent open-source plugin (GPL v3+).
