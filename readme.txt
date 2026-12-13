=== Smarto Analytics ===
Contributors: sshahadatgsm
Tags: analytics, statistics, stats, ai traffic, privacy
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Cookieless website stats in your own database: visitors, pages, sources, AI assistant traffic, AI crawlers, events, forms and WooCommerce sales.

== Description ==

Smarto Analytics counts your visitors inside WordPress. No cookies, no account, no outside service. Your stats stay in your own database.

It is completely free. There is no paid version and nothing is locked.

= Counts people, not bots =

A visit is counted only when a real person is on the page: they tapped, clicked, scrolled with the wheel, typed, or the page stayed in view for a moment. Bots, crawlers, link previews, uptime monitors and headless browsers are left out, and you can see them by name on the Bots screen.

= Traffic from AI assistants =

Visits from ChatGPT, Perplexity, Claude, Gemini, Copilot, Grok, DeepSeek, Meta AI, Le Chat and other assistants get their own channel. See which assistants send people, which pages they land on, and how that changes over time.

You also see which AI crawlers (GPTBot, ClaudeBot, PerplexityBot and others) read your site, which pages they read, and who fetches your llms.txt. Crawlers are never counted as visitors.

= Every report you need =

* Overview: visitors, visits, pageviews, views per visit, bounce rate and visit length, compared with the period before, with cards you choose and order
* Realtime: who is on the site in the last 30 minutes
* Pages: all pages, landing pages and exit pages, with entrances, exits, exit rate, time on page and scroll depth
* Sources: channels, referrers, search engines, social networks and UTM campaigns (source, medium, campaign, term and content)
* Content: views, time on page and scroll depth by author, content type, category, tag and how long ago it was published
* Audience: new and returning visitors, signed-in visitors, countries, devices, browsers, operating systems, screen sizes and languages
* Engagement: scroll depth, time on page, busiest days and hours, and Core Web Vitals from real visitors
* Events: outbound links, affiliate links, downloads, email, phone, WhatsApp and messaging links, form submissions, video and audio plays (your own players and YouTube, Vimeo and similar embeds), missing pages (404) and site searches, including searches that found nothing
* Forms: views, starts, submissions, conversion rate and abandoned forms for each form, with submissions by channel and landing page. Works with Contact Form 7, WPForms, Gravity Forms, Fluent Forms, Formidable Forms, Ninja Forms, Elementor Pro, Forminator, JetFormBuilder, Kadence Blocks, SureForms, WS Form, Everest Forms, MailPoet and MC4WP; other forms can report with do_action( 'smarto_analytics_track_form', $form_id, $form_name ).
* Goals: visits that reached a page or did something, with conversion rates
* Revenue: sales by channel, referrer, AI assistant, UTM campaign and source, landing page, country and device; products (views, carts, units, revenue, refunds); shop funnel from product view to purchase; abandoned carts and the value left in them; coupons; refunds by product and country; orders by country, weekday and hour; time from arriving to buying; new and returning customers
* Works with WooCommerce, Easy Digital Downloads, GiveWP, LifterLMS, MemberPress and Restrict Content, with the customer's journey on each WooCommerce, Easy Digital Downloads and GiveWP order screen
* Bots: every bot left out, by kind and name
* Year in Review: any year at a glance, with the busiest month, day and weekday, monthly visitors, top pages and your best new posts
* Google (optional): your Search Console searches, pages and devices, and the age, gender and interests from your GA4 property, read with your own Google key

Filter reports by page, landing or exit page, channel, referrer, AI assistant, UTM fields, country, device, browser, operating system, language, new or returning visitors, signed-in visitors, the author, content type, category or tag of the posts they read, or what visitors did. Each filter can match a value, leave it out, or match text it contains. Sort any table by any column, choose its columns, see the change against the period before, and download every table as CSV or Excel. Date ranges from today to all time, charts by day, week or month, every chart also as a table. Light and dark mode.

= Tools =

* Saved reports: keep a screen with its dates and filters, and star your favorites to show them in the menu
* Export any screen to Excel (a summary sheet and one sheet per table) or PDF
* Alerts when visits drop or jump, form submissions, goal conversions or revenue drop, counting stops, or missing pages pile up, in your stats and by email if you want
* Notes on the chart: write your own, and get one when you publish, change a plugin or theme, or update WordPress
* Campaign link builder with presets and QR codes (PNG and SVG), and your saved links with the visits each one brings
* Summary email, weekly or monthly
* Settings backup: copy your settings and goals to another site
* A setup checklist for new sites
* Health checks that tell you if something stops counting, also in Site Health

= Inside WordPress =

* Views column in your post and page lists
* Views panel in the block editor
* A headline check in the block editor, scored in your browser
* Admin bar stats: today's visitors and the views of the page you are on (today, yesterday, 30 days and all time)
* A dashboard widget
* Leave a single page out of the stats from its edit screen

= On your site =

* Popular Posts block, shortcode and widget, as a numbered list, compact list or cards with images (and prices for products)
* Popular posts under each post, if you want
* A view counter on your posts, added by shortcode or automatically before or after the content

= Google Analytics 4, if you want it =

Smarto Analytics counts everything on its own. If you also use Google Analytics 4, it can send your visits there too, with Google Consent Mode, cross-domain measurement, and purchases, refunds and form submissions sent from your server. Off until you turn it on.

= Works with =

* WooCommerce, including the block checkout and High-Performance Order Storage. Refunds are subtracted.
* Contact Form 7, WPForms, Gravity Forms, Fluent Forms, Formidable Forms, Ninja Forms, Elementor Pro, Forminator, JetFormBuilder, Kadence Blocks, SureForms, WS Form, Everest Forms, MailPoet and MC4WP forms. Only the form name is recorded, never what people type.
* Cache and speed plugins: the tracker asks WP Rocket, LiteSpeed Cache, SiteGround Optimizer, Autoptimize, W3 Total Cache, Perfmatters and Cloudflare Rocket Loader not to delay it.
* Cookie banners that support the WP Consent API, for the optional returning visitor setting.

= Privacy =

* No cookies by default.
* IP addresses are never stored. Visitors are told apart with a code made from the IP address, the browser's user agent and a random value that is replaced every day and then deleted, so a visitor cannot be followed from one day to the next.
* Country comes from your CDN or server country header when there is one, otherwise from the browser's time zone. No IP lookup service is used.
* Optional: visitors who allow statistics in a cookie banner (WP Consent API) can be recognized when they return.
* Optional: respect Do Not Track and Global Privacy Control.
* Detailed visit data is deleted after the number of days you choose. Daily totals are kept.
* Suggested text for your privacy policy is added to the WordPress privacy policy guide.

Smarto Analytics makes no requests to outside services unless you turn on Google Analytics 4 or Google data in the settings (see External services).

== External services ==

Smarto Analytics counts visits in your own WordPress database and sends nothing to anyone by default. Only when you turn them on in Settings, it uses these services:

= Google Analytics 4 (Google LLC) =

Used to also send your visits to your own Google Analytics 4 property.

* When: on every counted page view, for visitors who are not excluded, after cookie consent if you turned on "Wait for cookie consent".
* What the visitor's browser sends to Google: it loads gtag.js from www.googletagmanager.com and sends page views and events (page address, referrer, browser and device details, IP address, a Google Analytics cookie id, and the events listed in the plugin settings) to www.google-analytics.com.
* What your server sends to Google, only with an API secret saved: purchases and refunds (order number, amounts, currency, coupon, product names, ids, prices and quantities) and form submissions (form name), together with the visitor's Google Analytics cookie id, to www.google-analytics.com/mp/collect.
* Terms of service: https://marketingplatform.google.com/about/analytics/terms/us/
* Privacy policy: https://policies.google.com/privacy

= Google Search Console API and Google Analytics Data API (Google LLC) =

Used to show your own Search Console searches and the age, gender and interests from your own GA4 property on the Google screen, after you paste a service account key under Settings, Google data.

* When: when someone who sees all stats opens the Google screen (answers are kept for 6 hours), and when you test the connection in Settings. Never on the front end of your site.
* What your server sends to Google: a request signed with your service account key to oauth2.googleapis.com for an access token, then the Search Console property or GA4 property id and the date range to www.googleapis.com, analyticsdata.googleapis.com and analyticsadmin.googleapis.com. No data about your visitors is sent.
* Google APIs terms of service: https://developers.google.com/terms
* Privacy policy: https://policies.google.com/privacy

== Installation ==

1. Go to Plugins, Add New, and search for Smarto Analytics.
2. Install and activate it.
3. Open Analytics in the admin menu.

Counting starts right away. Your own visits are not counted while you are logged in as an administrator or editor, so open your site in a private window to see your first visit.

== Frequently Asked Questions ==

= Is it really free? =

Yes. Every feature is in this plugin. There is no paid version, no license key and no account.

= Do I need a cookie banner for it? =

Smarto Analytics sets no cookies and stores nothing in the browser by default. Many sites use cookieless analytics like this without a banner, but rules differ by country, so check with your own legal advisor. If you turn on the returning visitor setting, a browser id is only stored after the visitor gives statistics consent in a banner that supports the WP Consent API.

= Why are my numbers lower than in other tools? =

Bots, crawlers and scripts are left out, a visit needs a sign of a real person, and logged-in administrators and editors are not counted. Visitors are counted per day: the same person on two days counts as two daily visitors.

= Does it slow down my site? =

The tracker is a small script loaded in the footer. It sends one small request when a page is viewed and one when it is left. Reports read from daily summaries, so the dashboard stays fast on busy sites.

= Does it work with page caching? =

Yes. The tracker runs in the visitor's browser, so cached pages are counted. Bots that never run JavaScript are counted by WordPress itself, which only sees pages that are not served from the cache, so bot numbers are a minimum.

= Can I use it together with Google Analytics? =

Yes. Smarto Analytics never needs Google, but it can send your visits to your own GA4 property, and show your Search Console searches and GA4 audience details inside WordPress with your own Google key. Both are off until you turn them on.

= Where is my data stored? =

In your own WordPress database, in tables that start with smarto_analytics_. Deleting the plugin keeps your data unless you turn on "Delete all analytics data when the plugin is deleted" in the settings.

= Who can see the stats? =

Administrators by default. In Settings you choose for each role: no access, all stats, or only the stats of the posts that person wrote. Only administrators can change settings and goals.

= Can I export my data? =

Yes. Download visits, pageviews, events or daily totals as CSV in Settings, Data. Every report table downloads as CSV or Excel, and every screen exports to Excel or PDF. Your settings and goals can be saved to a file and imported on another site.

= Can I show view counts on my site? =

Use the Popular Posts block or widget, the [smarto_analytics_popular] shortcode, or [smarto_analytics_views] for one post. Settings, On your site, can also add the view count and a popular posts list to every post. Theme developers can use smarto_analytics_get_views() and smarto_analytics_get_total_views().

== Screenshots ==

1. Overview with visitors, sources, countries and devices
2. AI traffic: assistants, landing pages and AI crawlers
3. Engagement: scroll depth, time on page, busiest hours and page speed
4. Goals and conversions
5. WooCommerce revenue by source
6. Dark mode

== Development ==

The plugin's JavaScript and CSS are shipped unminified and need no build step. Country and language names in the dashboard come from the browser; no country data files are bundled.

Third-party code: QR codes on the Campaign links screen are made with qrcode-generator 1.4.4 by Kazuhiko Arase (MIT license, https://github.com/kazuhikoarase/qrcode-generator), bundled unminified in assets/js/vendor/qrcode-generator.js.
