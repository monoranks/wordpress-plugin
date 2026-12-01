# Changelog

All notable changes to the MonoRanks WordPress plugin. The format follows [Keep a Changelog](https://keepachangelog.com/); versions follow [Semantic Versioning](https://semver.org/).

## v1.0.0 - 2026-12-01
- **New:** IndexNow pings search engines when a page is published or changed.
- **New:** Broken addresses (404s) are logged and MonoRanks suggests a redirect.
- **New:** Old addresses redirect to the new one when a post's address changes.
- **New:** llms.txt and llms-full.txt for AI assistants.
- **New:** AI crawler log: which AI bots read which page.
- **New:** AI assistants can read page issues and apply fixes through WordPress abilities.
- **New:** Site tools switches in Settings.

## v0.2.1 - 2026-11-03
- **New:** A Video button in the top bar opens a short how-to video.
- **New:** German and Spanish translations.
- **Enhancement:** Other plugins' notices no longer show on MonoRanks screens.
- **Enhancement:** The Connect card and old data now say the same thing when a key stops working.
- **Fix:** Large backlink numbers no longer get cut off on small screens.

## v0.2.0 - 2026-11-01

- **New:** The plugin's screens take the new MonoRanks look: a light top bar, soft cards, big numbers and score rings, and blue buttons.
- **New:** The Overview opens with one score card: site health in words, AI answers, search clicks and fixes applied.
- **New:** Pages to fix show how urgent each one is. Click a row to see the biggest problem.
- **Enhancement:** Fixes and recent changes take one line each. Click a row to see the old and new value.
- **Enhancement:** Shorter, plainer words everywhere, such as "Send content", "Next check" and "+3 since Oct 23". Details moved into (i) tips.
- **Enhancement:** The Posts list card uses the new look. The post editor box is simpler: two scores, one line, the Google numbers and one button.
- **Enhancement:** The WordPress approve screen keeps WordPress's own buttons, and the MonoRanks box lines up with the name field.
- **Update:** Persian translation updated.

## v0.1.25 - 2026-10-25

- **New:** After activation, the plugin opens its MonoRanks screen, and the Plugins list shows a Connect link.
- **Fix:** Settings shows "Fixes: Not set up" with an Allow link when no MonoRanks app password exists, instead of saying fixes are written with one.
- **Fix:** The "What to do next" cards show "Checking…" after one slow answer and try again within minutes, not an hour.
- **Fix:** No "Could not connect" message on a site that is already connected.
- **Fix:** Content is sent right after connecting, on every way of connecting.
- **Fix:** After Disconnect, Connect works again for the same website.
- **Enhancement:** Connect opens MonoRanks in the same tab and comes back there.
- **Enhancement:** The connector key button now reads "Save key".

## v0.1.24 - 2026-10-23

- **New:** Category, tag and product category pages are sent to MonoRanks with their SEO title and meta description.
- **New:** MonoRanks can write and undo the SEO title and meta description of these pages in Rank Math and Yoast SEO. Without an SEO plugin, it writes the category description.
- **Enhancement:** Edited or deleted categories and tags are rechecked in MonoRanks within minutes.

## v0.1.23 - 2026-10-17

- **Enhancement:** Sites MonoRanks cannot reach, such as local or firewalled sites, now connect with one button too: the key comes back by itself, nothing to copy.
- **Enhancement:** Simpler Settings and Overview screens: short rows, with details in (i) tips.
- **Enhancement:** "What is sent" opens on a click.

## v0.1.22 - 2026-10-16

- **New:** Connect to MonoRanks with one button: sign in or sign up, approve in WordPress, done. The settings page shows "Connected" by itself.
- **Enhancement:** The WordPress approve screen shows the MonoRanks logo and what it can do.
- **Enhancement:** Shorter connect steps on the Overview and Settings screens.

## v0.1.21 - 2026-10-09

- **Enhancement:** The content sync also sends each image in a post with the alt written in the post body, next to the alt stored on the image.
- **Fix:** Image alt text is checked and written where it shows: the alt in the post body when the image sits there, and the stored alt. Fixes are no longer refused as changed when the page and the stored alt differ.

## v0.1.20 - 2026-10-07

- **Enhancement:** Each fix on the Overview reads "Image alt on <page>" and shows the old value, an arrow and the new one, with the image name.
- **Enhancement:** The Reports panel lists the website's weekly emails (name, next send, recipients, on or off) next to its reports.
- **Fix:** A fix whose value was changed in WordPress after it was reviewed is no longer listed as ready to apply. It shows under "Needs review in MonoRanks" with a link, and MonoRanks moves it back to review.
- **Fix:** The apply error no longer says the whole page changed; it names what happened.

## v0.1.19 - 2026-10-04

- **New:** "What to do next" on the Overview: outreach, backlinks, competitors and keyword movers.
- **New:** A MonoRanks box in the post editor with search, visits, revenue and lost links for the page.
- **Enhancement:** The Posts list card shows clicks, revenue and lost links.
- **Fix:** Persian translation file header.

## v0.1.18 - 2026-10-01

- After every write and undo, the plugin asks the active page caches to drop the page that changed, so the new title, description, canonical, noindex, alt text, opening paragraph or redirect shows right away instead of when the cache expires (#11). SEO fields and the opening paragraph purge the post's URL, plus the home page when the post is the static front page; alt text purges the post the image belongs to; a redirect purges its source URL; llms.txt and the AI crawler rules purge `/llms.txt` or `/robots.txt` as before.
- New caches, each through its public API and only when active: WP-Optimize (`WPO_Page_Cache::delete_cache_by_url()`, only when its page cache is on), Nginx Helper (the `$nginx_purger->purge_url()` it exposes as a global, only when purging is on), Breeze (`do_action( 'purge_post_cache', $post_id )`, posts only), Kinsta (`$kinsta_cache->kinsta_cache_purge->initiate_purge( $post_id, 'post' )`), WP Engine (`WpeCommon::purge_varnish_cache( $post_id )`) and Pantheon Advanced Page Cache (`pantheon_wp_clear_edge_paths()`). Kinsta and WP Engine have no one-URL purge, so for `/llms.txt` and `/robots.txt` they purge everything (`purge_complete_caches()`, `purge_varnish_cache()`); a redirect source that is not a post is left alone there. WP Rocket purges the home page with `rocket_clean_home()`.
- The official Cloudflare plugin still has no public function or action to purge one URL, so it is not called. Its own hook already purges a post when the opening paragraph is written (that write saves the post).
- Each successful write result has a new `cache` field: `{ "purged": ["wp-optimize"], "failed": [], "none": false }`. `none` is true when no supported cache was active. A cache that reports a failure or throws is listed in `failed`; the write itself still succeeds. Older fields are unchanged.
- New filter `monoranks_purge_urls` and action `monoranks_purged_cache` for page purges, next to the existing `monoranks_purge_file_urls` and `monoranks_purged_file_cache`.

## v0.1.17 - 2026-09-30

- After MonoRanks writes llms.txt or the AI crawler rules, the plugin asks the active page cache to drop `/llms.txt` or `/robots.txt`, so a copy cached before the change (often a 404 from before the file existed) does not hide it from AI crawlers or from MonoRanks' own check (monoranks/monoranks#87). Supported through each plugin's public API: WP Rocket (`rocket_clean_files`), LiteSpeed Cache (`litespeed_purge_url`), W3 Total Cache (`w3tc_flush_url`), WP Super Cache (`wpsc_delete_url_cache`) and SiteGround Optimizer (`sg_cachepress_purge_cache`). The official Cloudflare plugin has no public way to purge one URL and is left alone; a CDN cache rule outside WordPress still clears only when it expires or is purged there.
- New filter `monoranks_purge_file_urls` to add URLs to that purge, and action `monoranks_purged_file_cache` for other caches.
- `/llms.txt` served by the plugin is marked as not cacheable: `Cache-Control: no-cache, must-revalidate, max-age=0, no-store, private`, `DONOTCACHEPAGE`, and LiteSpeed's no-cache control.

## v0.1.16 - 2026-09-30

- The Overview's "Ready to apply" card splits the count: "3 ready to apply · 101 need a value in MonoRanks". It reads `to_review.needs_value` (MonoRanks 1.0.68+, or `needs_draft` from 1.0.42) and keeps the older "N fixes are ready for your approval" when MonoRanks sends neither (monoranks/monoranks#73).
- The card also shows when nothing is ready yet but some fixes need a value, and its text says to type or draft the value in MonoRanks.
- `docs/api.md` documents `needs_value` and `needs_value_by_field`.

## v0.1.15 - 2026-09-30

- The SEO Framework is detected (`THE_SEO_FRAMEWORK_VERSION` or `The_SEO_Framework\Load`). Approved titles, descriptions, canonicals and noindex are written into its post meta: `_genesis_title`, `_genesis_description`, `_genesis_canonical_uri` and `_genesis_noindex` (`1` for noindex; turning it off goes back to its "Default", a forced index `-1` stays). Before, it was treated as "no SEO plugin", so an applied title never reached the page and a description or canonical would have been printed twice (#2).
- A title MonoRanks wrote is the whole title: The SEO Framework's site name (or homepage tagline) addition is left off it through `the_seo_framework_use_title_branding`, for as long as the field still holds that title.
- On a static front page, The SEO Framework's Homepage Settings (Meta Title, Meta Description, Canonical URL) win over the page's own fields. When one is set, that write is refused with `error: "seo_plugin_homepage_setting"` and a `reason`; reads return the Homepage Settings value.
- SEOPress, Slim SEO, Squirrly SEO, SmartCrawl, WP Meta SEO and SEO SIMPLE PACK are detected as `seo_plugin: "other"`. Title, description, canonical and noindex writes are refused with `error: "seo_plugin_unsupported"` and a `reason` that names the plugin, and the connector prints none of its own tags next to theirs.
- The status sent to MonoRanks has `seo_plugin` `tsf` or `other` where it applies, and a new `seo_plugin_name`. A MonoRanks that does not accept the new values yet answers 400; the plugin then sends the status again with `seo_plugin: "none"` so connecting keeps working.
- Settings shows a warning when an SEO plugin MonoRanks cannot write into is active.
- Integration tests run with The SEO Framework loaded (`MONORANKS_WP_PLUGINS=autodescription/autodescription.php`, group `tsf`).

## v0.1.14 - 2026-09-30

- In block editor posts the approved opening paragraph is written as its own `core/paragraph` block (with `<!-- wp:paragraph -->` delimiters, named "MonoRanks opening" in the List View) in front of the first block, instead of a marker-wrapped paragraph that the editor showed as a Classic block. Classic posts keep the marker-wrapped paragraph. An opening written by an earlier version is still found, replaced and removed (monoranks/monoranks#48).
- Blocks from other plugins (Rank Math, Yoast and others) are never rewritten: only our own paragraph is added or removed, and kses is skipped for this one save so it cannot re-filter markup that is already stored.
- After every body edit and every undo the post is read back: the stored content must be exactly what was meant, the new block must be a registered `core/paragraph` whose `serialize_block()` round trip equals its stored markup, and every other block must still be there in order. Otherwise the previous content is put back byte for byte and the change fails with `error: "block_check_failed"` and a plain-language `reason`.
- Integration tests run against a local WordPress (`MONORANKS_WP_PATH=… composer test:integration`).

## v0.1.13 - 2026-09-26

- The plugin description lists only the fixes it can write: titles, meta descriptions, image alt text, canonical URLs, noindex, redirects, one opening paragraph, AI crawler rules and llms.txt.
- With All in One SEO active, approved titles, descriptions, canonicals and noindex are passed to it through its filters (`aioseo_title`, `aioseo_description`, `aioseo_canonical_url`, `aioseo_robots_meta`) instead of printing a second set of tags.
- Without an SEO plugin, an approved noindex is added to WordPress's own robots tag through `wp_robots` instead of a second robots tag.
- The readme links to the admin app's source code and build steps.

## v0.1.11 - 2026-09-25

- "Ready to apply" no longer ends at "No fixes waiting" when MonoRanks has fixes it could write. It says how many are ready for approval, split by type (page titles, image alt text, llms.txt and so on), with a Review in MonoRanks button; the Fixes card links to the same place. Needs MonoRanks 1.0.41 or later; with an older MonoRanks the screen looks as before.

## v0.1.10 - 2026-09-24

- The change beside search clicks on the MonoRanks screen reads "+8% vs previous 28 days" instead of "+8% this week". The figure has always compared the last 28 days with the 28 days before; only the label was wrong.
- Persian: three messages added in recent versions were still in English and are now translated.
- A site that was never connected no longer shows the "Danger zone" erase card in Settings. Since 0.1.8 the update step saved an empty record on a fresh install, so the plugin thought it had data to erase.

## v0.1.9 - 2026-09-23

- An empty ring in the Posts list says what it means. MonoRanks reads AEO on a sample of pages, so a post without an AEO score has not been checked rather than scored badly, and the ring now says so.

## v0.1.8 - 2026-09-23

- Reads every score again after this update. Earlier versions could mark an audit as stored while MonoRanks had only sent its first batch of pages, which left most posts without a score in the Posts list; the update clears that mark once and the scores come back in full.
- Deleting the plugin also clears the lock it uses while reading from MonoRanks.

## v0.1.7 - 2026-09-23

- Scores for every post, not just the first few hundred. A pull that ran out of time started again from the beginning each time, so on a site with many posts everything after the first batch stayed without a score; it now carries on where it stopped and finishes in the background.

## v0.1.6 - 2026-09-23

- Scores now appear as soon as you open the MonoRanks screen. They used to arrive only through WP-Cron, so on a site where WP-Cron is switched off, or where the host blocks the request that starts it, the screen said "Waiting for the first audit" even though MonoRanks had already audited the site.
- "Sync content now" brings the scores back with it instead of leaving them for a later background run.
- The rest of the pages still come down in the background, so a site with thousands of posts does not hold up the screen.

## v0.1.5 - 2026-09-23

- Disconnecting in WordPress now tells MonoRanks, so it revokes this website's key and stops showing the site as connected.
- "Open MonoRanks" and "Open the audit" go to this website in MonoRanks, not to its home page, even before the first audit results arrive.
- A MonoRanks that could not answer for audit results yet is asked again the next hour instead of the next day, and "Sync content now" asks straight away.

## v0.1.4 - 2026-09-23

- The Plugin URI and Author URI headers point at plain addresses, without tracking parameters.
- The contributor list uses the right WordPress.org username.
- The public ping route says in the code why it is public: MonoRanks calls it before the site is paired, it reads nothing, and every other route needs an administrator.

## v0.1.3 - 2026-09-23

- On a site with many plugins the admin menu is taller than the page; the plugin's screens now stretch to the bottom of it, so the footer is the last thing on the page with nothing left over under it.

## v0.1.2 - 2026-09-22

- On a site with a long admin menu the plugin's screens now reach the bottom of the page, so the footer is the last thing on it: no strip and no empty space under it.

## v0.1.1 - 2026-09-22

- On a site whose admin menu is taller than the page, the plugin's screens ended in a grey strip under the footer. The dark band now runs to the bottom of the page.

## v0.1.0 - 2026-09-22

Beta, submitted to WordPress.org for review. The version stays below 1.0.0 until the plugin is published there.

- Connects a WordPress site to MonoRanks with a connector key or by approving MonoRanks in WordPress (Application Password).
- Sends published content metadata (never drafts, comments or credentials) on connect, on every publish, update or unpublish, and once a day.
- Applies the fixes approved in MonoRanks: SEO title, meta description, canonical, noindex, image alt text, redirects, an answer-first opening paragraph, AI crawler rules in robots.txt and an llms.txt file, each with Undo.
- Works next to Yoast SEO, Rank Math and All in One SEO; prints the approved tags itself when no SEO plugin is active.
- A MonoRanks menu in the WordPress admin. Overview: the site's health and AEO scores with their weekly change, search clicks over 28 days, pages needing attention, the fixes approved in MonoRanks with Apply and Apply all, and the recent changes with Undo. Settings: connection state, connector key, last sync, what is sent and read back, recent changes, disconnect.
- A "MonoRanks" column at the end of Posts, Pages and every public post type: each page's health and AEO score rings; hovering shows fixes waiting, open issues and when it was audited. Sortable by health; a "Needs attention" view lists published pages under 60.
- Reads this website's audit results from MonoRanks with the connector key (`docs/api.md`), cached and refreshed in the background so admin screens never wait on MonoRanks. Until MonoRanks answers these routes the screens say so and show nothing invented.
- Overview and Settings are one app: switching between them (top band, footer, "All changes", "Open settings") changes the URL and the admin menu's highlight without a page load; back and forward work. Every link that leaves the admin carries UTM tags (utm_source=wordpress-plugin).
- The Overview and Settings screens are a React app (Vite, Tailwind 4, shadcn-style components, the stack shared with WConvert): actions such as Apply, Undo, Sync and Connect happen in place through `monoranks/v1/admin/*` REST routes, with no page reload.
- The plugin's screens sit in their own frame: a dark brand band with the MonoRanks logo, the section links and a way into MonoRanks, a light title area, and a service footer with a link to what is sent, help, and the VeronaLabs credit. The menu icon is the MonoRanks mark.
- Admin screens use the MonoRanks design tokens (colours, radii, spacing; light and dark palettes; right-to-left admins mirror, with that script's digits). PHP templates live under `resources/views/`, the app's sources under `resources/admin/`, and `npm run build` writes `build/`.
- The MonoRanks address is fixed (`MONORANKS_API_BASE`, overridable in `wp-config.php`); the address field only shows on local and development sites. The old Settings → MonoRanks link redirects to the new screen.
- A danger zone in Settings, shown when the site is not connected: erases everything the plugin stored (connection, cached audit results, every page's scores, redirects, AI access files, change log). Pages keep what was written.
- Translations: `languages/monoranks.pot` and a Persian translation, loaded through WordPress's textdomain registry so a language pack always wins.
