# FAQ

**Does it work with Matomo Cloud?**
No. Matomo Cloud does not allow uploading your own plugins. CampaignCosts needs Matomo On-Premise 5.x or 6.x.

**What happens when I import the same day again?**
A record with the same website, day, platform, campaign ID and campaign name replaces the previous record, including its currency and source. An omitted record keeps its previous value. To correct a changed key, delete the affected platform and date range and reimport its complete data.

**How does matching work?**
Tag visits with `utm_campaign` or `mtm_campaign`. The core report matches trimmed names case-insensitively. With Marketing Campaigns Reporting, use `utm_id` or `mtm_cid` to match by campaign ID. Keep campaign IDs as strings. Ambiguous and unmatched entries remain visible.

**Which conversions count?**
For an ecommerce website the report uses orders and order revenue, otherwise goal conversions and goal revenue, both from Matomo's campaign archives.

**Why are some cells empty?**
Missing counterparts, unknown clicks and zero denominators leave the metric empty. Costs stay in the imported currency and revenue in the website currency. ROAS and cost / revenue need matching currencies.

**Is personal data transferred?**
No. The scripts send daily campaign totals only (date, campaign ID and name, cost, currency, clicks, impressions). The plugin sets no cookies and makes no outbound requests.

**Who can see the token?**
Everyone with access to scripts in the ad account. Therefore use a dedicated Matomo user with Write access to one website only.

**Is this an official Google, Microsoft or Matomo product?**
No. It is an independent open-source plugin (GPL v3+).
