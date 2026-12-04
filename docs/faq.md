# FAQ

**Does it work with Matomo Cloud?**
CampaignCosts is tested on Matomo On-Premise 5.x and 6.x only. According to Matomo, most plugins are preinstalled in Matomo Cloud, and in a few cases Matomo support can add more. Matomo describes uploading plugin ZIP files for On-Premise only.

**What happens when I import the same day again?**
A record with the same website, day, platform, campaign ID and campaign name replaces the previous record, including its currency and source. An omitted record keeps its previous value. To correct a changed key, delete the affected platform and date range and reimport its complete data.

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
