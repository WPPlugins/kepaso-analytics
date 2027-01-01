=== Kepaso Analytics ===
Contributors: gobezdev
Tags: analytics, ad verification, banner tracking, telegram analytics, cookieless
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Cookieless, AdBlock-safe banner viewability verification, interactive World Map reach, and Telegram click tracking for WordPress.

== Description ==

**Kepaso Analytics** is a lightweight, self-hosted banner viewability and campaign analytics plugin for WordPress. Host your sponsorship banners centrally inside WordPress, drop a tiny 2-line embed snippet onto any website (WordPress, Shopify, Wix, Squarespace, HTML, PHP, Laravel, React, Vue, or Next.js), and measure real human viewability (MRC 1-second viewport standard) without setting cookies or writing to `localStorage`.

Built for publishers, digital magazines, media networks, and independent site owners who sell direct sponsorships and want transparent, verifiable campaign proof without relying on third-party ad networks.

= Why Publishers Choose Kepaso Analytics =

* **True Human Viewability (MRC Standard):** Know the exact difference between a banner that merely loaded on a page and a banner that stayed at least 50% visible on a real human's screen for 1 continuous second, plus average dwell time in view.
* **100% Cookieless & Privacy-First:** Unique visitors are counted with a daily-rotating SHA-256 hash derived from ephemeral request data. Zero cookies, zero `localStorage`, and zero raw visitor IP addresses are stored in your database.
* **Zero External Network Calls:** Kepaso Analytics runs completely on your own WordPress server with zero third-party API calls and zero external CDNs. Country reporting reads local server headers already provided by your host or CDN (such as `HTTP_CF_IPCOUNTRY` on Cloudflare or `GEOIP_COUNTRY_CODE`).
* **Google-Safe Publisher SEO Protection:** Rendered banner links automatically include `rel="sponsored noopener noreferrer"`, helping protect publisher sites from link-spam penalties out of the box with zero manual HTML tagging.
* **Built-In Bot & Preview Filtering:** Automated crawlers, headless browsers, WordPress/Elementor preview URLs, and Telegram link-preview bots are automatically excluded from human metrics, with aggregate filtered-bot totals surfaced separately on your dashboard.

= Complete Feature List =

* **Unlimited Web Banner Placements:** Create and manage unlimited placements with separate Desktop and Mobile banner images, destination URLs, and instant live creative swaps from WordPress without ever asking the publisher to re-paste embed code.
* **Universal 2-Line Embed Snippet:** Copy a clean, asynchronous (`async`) 2-line embed snippet that works on any CMS or frontend stack using native `IntersectionObserver` and `navigator.sendBeacon()`.
* **Unlimited Telegram Tracked Click Links:** Generate clean tracked redirect URLs for Telegram channel posts and sponsored messages with automatic Telegram link-preview bot filtering so your click counts stay accurate.
* **Full-History Performance Trend Charts:** Switch between Daily Timeline and 24-Hour Peak views using Bar, Line, or Area styles across `7D`, `14D`, `30D`, `90D`, `365D`, `All Time`, or custom `Start` and `End` dates across both live events and rolled-up historical archives.
* **Interactive 176-Country World Map:** Explore country-level reach on a bundled public-domain Natural Earth SVG World Map stored locally inside the plugin (loaded only on the wp-admin Dashboard).
* **Device & OS Group Breakdown:** See aggregate traffic across device classes (Desktop, Mobile, Tablet) and OS groups (Android, iOS, Windows, macOS, Linux, Other).
* **Top Referral URLs & Campaign Insights:** Review canonicalized referral URLs (with noisy tracking query parameters stripped automatically) alongside auto-generated campaign insights.
* **One-Click RFC-4180 CSV Export:** Export campaign summary and daily timeline reports for any preset range, All Time, or custom date window straight into Excel, Google Sheets, or client reports.
* **Flexible Data Retention & Clean Uninstall:** Choose how long to keep raw event logs (or set `0` to keep raw events indefinitely while daily archives preserve long-term summaries). Your database tables are safely preserved on uninstall unless you explicitly opt in to permanent removal in Settings.

== Installation ==

= Automatic Installation (Recommended) =

1. Log in to your WordPress dashboard and go to **Plugins > Add New**.
2. Search for **Kepaso Analytics** and click **Install Now**.
3. Click **Activate** once installation finishes.
4. Kepaso Analytics automatically creates its dedicated custom tables (`kepaso_placements`, `kepaso_events`, `kepaso_daily_archive`, and `kepaso_rate_limits`) and registers its REST endpoints on activation.

= Manual Installation via ZIP =

1. Download `kepaso-analytics.zip` from WordPress.org.
2. Go to **Plugins > Add New > Upload Plugin**, select the ZIP file, and click **Install Now**.
3. Click **Activate Plugin**.

= Step-by-Step Usage Guide =

**Step 1: Create Your First Web Banner Placement**
1. Open **Kepaso Analytics > Placements** in your WordPress admin menu.
2. Click **Add New Placement**, enter a campaign/placement title, paste the sponsor's destination URL, and upload or select a Desktop banner image (and an optional Mobile banner image).
3. Save the placement. Kepaso immediately generates a universal 2-line embed snippet for that placement.

**Step 2: Embed the Banner on Any Website**
1. Click **Copy Embed Code** next to your placement.
2. Paste the 2-line snippet into any WordPress Custom HTML block, widget, theme slot, or external site (Shopify, Wix, Squarespace, plain HTML, PHP, Laravel, React, Vue, or Next.js).
3. Need to update the sponsor's artwork mid-campaign? Use **Replace Creative** inside **Kepaso Analytics > Placements** and the live banner updates automatically everywhere it is embedded.

**Step 3: Create Tracked Telegram Campaign Links**
1. Open **Kepaso Analytics > Telegram**.
2. Enter a campaign label and destination URL, then click **Create Tracked Link**.
3. Copy the generated redirect URL into your Telegram channel post or button. Telegram's link-preview fetcher is automatically filtered out so only real human clicks are counted.

**Step 4: Monitor Performance & Export Client CSV Reports**
1. Open **Kepaso Analytics > Dashboard** to inspect Verified Views, True Viewability %, Verified Clicks, CTR, Average Dwell Time, Filtered Bots, Performance Trends (Timeline or 24-Hour Peak), the 176-Country World Map, Device/OS breakdown, and Top Referrers.
2. Filter by placement or channel, and switch across `7D`, `14D`, `30D`, `90D`, `365D`, `All Time`, or any `Custom` date range.
3. Open **Kepaso Analytics > Reports** to download an RFC-4180 CSV file for any date range or placement.

**Step 5: Configure Privacy & Retention Settings**
1. Open **Kepaso Analytics > Settings**.
2. Adjust raw event retention days (`0` keeps raw events indefinitely; daily roll-up summaries are always retained), duplicate-click debounce seconds, and bot filtering options.

== Frequently Asked Questions ==

= Does Kepaso Analytics use cookies or external services? =
No. Kepaso Analytics sets zero cookies, writes nothing to `localStorage`, and makes zero outbound network requests to external servers. Unique visitors are counted with a daily-rotating SHA-256 hash that cannot track individuals across days. Because privacy regulations vary by jurisdiction, site owners remain responsible for their own privacy policy and compliance disclosures.

= How does Country reporting work without external GeoIP APIs? =
Kepaso Analytics reads standard local server headers already supplied by your CDN or hosting environment (`HTTP_CF_IPCOUNTRY` on Cloudflare, `GEOIP_COUNTRY_CODE`, or `HTTP_X_COUNTRY_CODE`). No visitor IP address ever leaves your server.

= Does it work on websites outside WordPress? =
Yes. Host the banner in WordPress and paste the universal 2-line embed snippet into Shopify, Wix, Squarespace, plain HTML, PHP, Laravel, React, Vue, or Next.js sites.

= Are banner links safe for Google SEO? =
Yes. Every banner link rendered by Kepaso Analytics automatically includes `rel="sponsored noopener noreferrer"` in accordance with Google's qualifying outbound links guidelines.

= Does Kepaso Analytics slow down my website? =
No. The embed script loads asynchronously (`async`), relies on native browser `IntersectionObserver` and `navigator.sendBeacon()`, and loads the local SVG World Map exclusively on the Kepaso Analytics Dashboard inside wp-admin.

= Does uninstalling the plugin delete my analytics data? =
No, not by default. Your custom tables are preserved so you never lose historical campaign data accidentally. To remove all Kepaso tables on uninstall, explicitly enable "Delete all Kepaso database tables permanently on plugin uninstall" in **Kepaso Analytics > Settings** before deleting the plugin.

== Screenshots ==

1. Kepaso Analytics Dashboard with MRC Viewability KPIs, Performance Trend chart, Campaign Insights, and Interactive 176-Country World Map.
2. Web Banner Placements Manager with Desktop/Mobile creatives, universal 2-line embed snippet, and one-click live banner swap.
3. Telegram Tracked Click Links with automatic Telegram link-preview bot filtering.
4. One-Click RFC-4180 CSV Report Export supporting 7D, 14D, 30D, 90D, 365D, All Time, and custom date ranges.
5. Privacy, Data Retention, Bot Filtering, and Safe Uninstall Settings.

== Changelog ==

= 1.0.0 =
* Initial public release of Kepaso Analytics on WordPress.org.
* Unlimited web banner placements with separate Desktop/Mobile creatives, live creative swap, Google-safe `rel="sponsored noopener noreferrer"` links, and universal 2-line async embed snippet.
* Unlimited Telegram tracked click links with automatic Telegram link-preview bot filtering.
* Cookieless MRC 1-second viewability verification, average dwell time, and daily-rotating SHA-256 unique visitor hashing.
* Full-history and custom date-range reporting (`7D`, `14D`, `30D`, `90D`, `365D`, `All Time`, `Custom`) across live events and daily archives on both Dashboard and RFC-4180 CSV exports.
* Interactive 176-country local Natural Earth SVG World Map, Device and OS group breakdown, and canonicalized top referral URLs.
* Zero external network calls and full WordPress 7.2 compatibility.

== Upgrade Notice ==

= 1.0.0 =
Initial public release of Kepaso Analytics.
