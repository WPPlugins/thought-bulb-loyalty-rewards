=== Thought Bulb Loyalty & Rewards for WooCommerce ===
Contributors: cinghaman
Tags: loyalty, rewards, points, gift cards, store credit
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 1.4.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A complete loyalty program for any WooCommerce store: points, referrals, store credit and gift cards. Import an existing program too.

== Description ==

**Thought Bulb Loyalty & Rewards** is a complete rewards program for WooCommerce: customers earn points, refer friends, spend points, store credit and gift cards at checkout, and see everything on a Rewards page in their account. It works on its own for any store, new or established: turn it on and customers start earning on their next order.

Already running a rewards program, on WooCommerce or on Shopify? You can also bring over the points, store credit, VIP tiers and gift cards your customers already earned, so nobody loses anything when you switch.

Every feature in this plugin is free and unlimited: no caps on customers, orders, points or gift cards.

= Earn points =

* **Points on purchases**: set how many points customers earn per unit of your currency (for example 1 point per $1), counted on the items after discounts, without tax or shipping.
* **You choose when**: add points when an order is completed or as soon as it is paid (processing). Points are taken back automatically if the order is refunded or cancelled.
* **Bonus points**: for creating an account, for an approved product review and on the customer's birthday (customers add their birthday on the Rewards page in My Account).
* **Social actions**: points for following your store on Instagram, X, Facebook, TikTok, YouTube, LinkedIn or Pinterest, and for sharing your store or a product on X, Facebook, LinkedIn or WhatsApp. Each follow pays once; shares pay up to the limit you set per day, week, month or in total.
* **Guests too**: guest orders earn points that wait under their email and are linked to them when they create an account.
* **Your own name for points**: call them stars, coins or anything you like.

= Referrals =

* Every customer gets a personal referral link in My Account.
* When a new customer's first order through that link is completed (or processing, if you earn points on processing orders), the referrer gets points, and the friend can get a welcome bonus too. Customers cannot refer themselves, and points are taken back if the order is cancelled or refunded.

= Rewards launcher on your storefront =

* A floating **Rewards** button opens a panel with the customer's points and what they are worth, store credit, progress to the next reward, ways to earn and ways to redeem (built from your settings), Follow and Share buttons, and their referral link with a copy button. Guests are invited to join or sign in.
* **Make it yours**: button text, icon (eight built in), icon and text or either alone, three sizes, colours with a contrast check, corner rounding, shadow, bottom left or right with separate distances for phones, the option to hide it on the cart and checkout, and a live preview while you edit.
* **Fast and cache-friendly**: a small script with no dependencies, loaded deferred; the page stays the same for everyone and the customer's details load after they open the panel.
* **Accessible**: a proper dialog with keyboard focus kept inside, Esc to close, keyboard tabs, a full-width sheet on phones and reduced motion when the visitor asks for it.
* Put the same panel on any page with the `[tblr_rewards_panel]` shortcode. With the Pro add-on, it also shows your VIP tiers, their perks and the customer's progress.

= Spend rewards at checkout =

* **Points for a discount**: set the value (for example 100 points = $1 off), a minimum, and the most points can pay for.
* **Store credit** and **gift cards** can pay for orders as well.
* Works with the classic cart and checkout and the cart and checkout blocks.

= Sell gift cards =

* Tick **Gift card** on any simple or variable product. The card is created when the order is paid. Unused cards are disabled if the order is refunded or cancelled.
* Buyers choose how to hand it over: **email** it to the recipient (now or on a chosen date), get a private **link to share** in any messaging app, or **print** it. Every card has a page with its design, code, message and balance, with Copy code and Print buttons; it is never cached or shown in search results.
* **Card designs**: six ready-made designs (Gift card, Happy birthday, Thank you, Congratulations, With love, Happy anniversary). Change their titles and colours, add your own images, switch designs off or add new ones. The chosen design is used in the email, on the link and on the printed card.
* Choose a code prefix, code length and an optional expiry.
* Search every card by code, email or the last characters of an old Shopify code, see its full history, change its balance, disable it, or create a card by hand.

= My Account =

A **Rewards** page in My Account shows the customer's points and what they are worth, store credit, gift cards, history and referral link. Shortcodes put the rewards summary (`[tblr_rewards]`) or a gift card balance checker (`[tblr_gift_card_balance]`) on any page.

A "Points earned" email is available under WooCommerce → Settings → Emails (off by default). To change how the Rewards page, checkout box, panel or emails look, copy a file from the plugin's `templates/` folder to `yourtheme/thought-bulb-loyalty-rewards/`.

= Admin tools =

* **Dashboard**: what you owe customers (points, store credit, gift card balances) and the last 30 days: points earned and redeemed, store credit and gift card value used, orders that used rewards, top customers.
* **Customers**: search every rewards account, sort by balance, open the full history with order links, and add or remove points or store credit with a required note that is saved with your name.
* **CSV export** of all balances, ready to import again.
* **WP-CLI**: `wp tblr import`, `wp tblr sources` and `wp tblr stats`.

= Already have a rewards program? Import it =

Optional: skip this section if you are starting fresh.


* **Shopify gift cards**: import your gift card export (Products → Gift cards → Export). Shopify never exports full gift card codes, only the last 4 characters, so each card gets a new code with the same balance, expiry date and owner. The old last 4 characters are kept so you can still look a card up.
* **Any loyalty app**: upload any CSV or Excel (.xlsx) file of customer points balances, store credit balances, VIP tier names, points / store credit history or gift cards and match the columns yourself. History can be shown to customers only, or used to rebuild their balances. Works with exports from Smile.io, LoyaltyLion, Yotpo, Rivo, BON, Growave, Joy, Stamped and others.
* **Dry run first.** See how many customers match, how many points, how much store credit and how much gift card value you are taking on before anything is saved.
* **Safe to re-run.** Import once to test, then again with a fresh export on switch day. Changed balances are updated; nothing is ever counted twice.
* **Customers without an account keep their balance.** It waits for them and is attached automatically when they sign up or log in with the same email.
* **Big stores welcome.** Imports run in the background in small batches, so 100,000-row files never time out.
* **Points conversion.** If your new program values points differently, multiply imported points so customers keep the same money value.

= A rewards ledger you can trust =

Every change to a points, store credit or gift card balance is written to an append-only ledger with the reason, the order, who made it and the balance after the change, so you can always explain a balance.

= Privacy =

Thought Bulb Loyalty & Rewards stores rewards data in your own database and never sends customer data anywhere. The only outside connection is the optional setup emails described under External services, which are off until a store manager subscribes. It hooks into the WordPress personal data exporter and eraser. Erasing a customer removes their rewards account and history; gift cards are kept (their value belongs to whoever holds the code) but personal details are removed from them.

= Pro add-on =

[TB Loyalty & Rewards Pro](https://thoughtbulb.dev/plugins/tb-loyalty-rewards/) is a separate, paid add-on. It adds:

* **VIP tier rules**: customers move up automatically by spend, orders or points, with member discounts, free shipping and points multipliers. If you import tiers, they are protected so nobody is downgraded when you switch.
* **Points expiry**: points expire after a period without activity, with a reminder email first.
* **Cashback tiers**: spend over a set amount on one order and get a fixed amount of store credit or points (highest tier only), taken back on cancel or refund. Works with points switched off for a store credit only program.
* **Klaviyo**: members' points, store credit and tier on their Klaviyo profiles, plus events (points earned, points redeemed, tier changed, gift card received, points expiring) for your own flows. It also adds itself to the WordPress personal data eraser.
* **REST API and webhooks**: read and adjust balances and gift cards from other systems, with signed webhooks for every change.
* **One-click imports** (if you are switching): ready-made imports for Smile.io, Rise.ai (keeping full gift card codes), LoyaltyLion, Yotpo Loyalty and Rivo; Shopify store credit; Rise.ai store credit wallets turned into store credit; emails that tell gift card owners their new codes; and a sync from the Shopify Admin API that is safe to re-run at cutover.

Everything in this plugin works fully without it.

= Source code =

The admin screen is a React app. Its human-readable source is included in the plugin's `src/` folder, and the compiled files are in `build/`. To rebuild them, run `npm install` and then `npm run build` in the plugin folder (uses [@wordpress/scripts](https://www.npmjs.com/package/@wordpress/scripts)).

== External services ==

This plugin connects to one external service, and only if a store manager opts in.

**Thought Bulb setup emails (relayed to Loops).** The Dashboard offers "Get setup tips by email". The box is unticked and nothing is sent until a store manager ticks it and clicks Subscribe. After that, the plugin sends a request to `https://thoughtbulb.dev/api/tblr/v1/lifecycle` (run by Thought Bulb, the plugin author), which passes it to [Loops](https://loops.so) to send the emails.

* **What is sent:** the email address entered in the opt-in, the first name of the WordPress user who subscribed (if set), the site name, site URL and the address of this plugin's admin screen, store country, site language, plugin version, whether Pro is active, a random site ID, whether you are starting a new program or moving from another app, and which setup steps have happened and when (opted in, settings first saved, first points earned on an order, first order paid with rewards, first dry run, first import, re-sync, gift card import with the number of new codes, plugin activated, deactivated or updated, with the old and new version number). Customer names, emails, balances and gift card codes are never sent.
* **When:** when you subscribe, when one of those steps first happens, when the plugin is activated or deactivated, and once when you unsubscribe (so the address is removed from the list).
* **Site check:** each request carries a one-time code. Before accepting it, Thought Bulb's server calls back this site's REST API (`/wp-json/tblr/v1/lifecycle/verify`) once to confirm the request really came from this site. That endpoint only answers with the random site ID and event name for a code this site sent in the last 15 minutes.
* **How to stop:** click "Stop these emails" on the Dashboard or the unsubscribe link in any email. Define `TBLR_DISABLE_LIFECYCLE_EMAILS` as `true` in `wp-config.php` to hide the opt-in entirely.
* Thought Bulb: [Terms](https://thoughtbulb.dev/terms/), [Privacy policy](https://thoughtbulb.dev/privacy/).
* Loops: [Terms](https://loops.so/terms), [Privacy policy](https://loops.so/privacy).

== Installation ==

1. Install and activate WooCommerce (8.0 or later).
2. In WordPress go to **Plugins → Add New**, search for "Thought Bulb Loyalty & Rewards", then click **Install Now** and **Activate**.
3. Go to **WooCommerce → Loyalty & Rewards → Settings** and set how customers earn and spend rewards. The plain-language previews show what customers will see (for example "Customers earn 1 point per $1.00 spent. 100 points = $1.00 off.").
4. Moving from Shopify or another loyalty app? Go to **Import & Migrate**, choose where you are moving from, upload your export and run a dry run first.

== Frequently Asked Questions ==

= Is everything really free? =

Yes. Earning, referrals, redemption at checkout, gift card sales, the My Account page, the admin tools and the Shopify gift card and CSV imports have no limits. The optional Pro add-on adds VIP tiers, cashback tiers, points expiry, ready-made imports for specific apps and integrations.

= How many points do customers earn, and what are they worth? =

You decide. By default customers earn 1 point per 1 unit of your currency and 100 points are worth 1 unit off, which is about 1% back. Change both under Settings; the screen shows a preview as you type.

= What happens to points when an order is refunded or cancelled? =

Points earned on the order are taken back, and points, store credit or gift card value spent on it are given back. Every step is recorded in the customer's history.

= Can the plugin check that a customer really followed or shared? =

No. Social networks don't tell stores who followed or shared, so no loyalty app can check it. Like the Shopify loyalty apps, points are given when the customer clicks through: once per network for a follow, and up to the limit you set for shares. Keep the points modest.

= Will the rewards launcher work with my caching plugin? =

Yes. The launcher and panel are the same for every visitor, and the customer's balance is loaded after they open it, so cached pages never show one customer's details to another.

= Do guests earn points? =

Yes. Points from guest orders are kept under the order email and attached to the customer's account when they register or log in with that email.

= Can I give or remove points by hand? =

Yes. Open the customer under **Customers**, enter the amount (negative to remove) and a note. The change is saved in their history with your name. Balances cannot go below zero.

= How do I sell gift cards? =

Create a simple or variable product and tick **Gift card**. The price is the card's value. The card is created when the order is paid and the code is emailed to the recipient.

= Can gift cards expire? =

Only if you set an expiry under **Settings → Gift cards**; by default they never expire. Gift card expiry is restricted or not allowed in some places, so check the rules where you sell before setting one.

= Why do imported Shopify gift cards get new codes? =

Shopify only ever shows the last 4 characters of a gift card code, in its exports and in its API. The balance can be moved but the code cannot. Each card is created here with the same balance, expiry and owner and a new code, and the old last 4 characters are saved so you can find a card when a customer asks about it. With Pro, the new codes can be emailed to their owners automatically.

= Will customers be credited twice if I import the same file again? =

No. Every imported record is keyed to its original ID. Re-importing updates balances that changed and leaves everything else alone.

= What happens to customers who don't have an account on my new store yet? =

Their balance is kept against their email address. When they register or log in with that email, it is attached to their account automatically.

= Does it work with the block checkout and HPOS? =

Yes. The plugin supports the cart and checkout blocks as well as the classic shortcodes, and declares compatibility with High-Performance Order Storage (HPOS).

= What happens to the data if I delete the plugin? =

Nothing, unless you turn on **Settings → Data → Delete all rewards data when the plugin is deleted**. Balances are value you owe customers, so they are kept by default.

== Screenshots ==

1. Dashboard: what you owe customers, and points earned and redeemed, rewards used and top customers over the last 30 days.
2. Customers: search every rewards account and sort by balance.
3. A customer's balances, full history with order links, and a manual adjustment with a required note.
4. Gift cards: search by code, email or old Shopify code, filter by status, or create a card.
5. A gift card's balance, history, adjustment and enable/disable.
6. Settings: earning, referrals and redemption, with plain-language previews.
7. Import & Migrate: bring over an existing program from another app (optional).
8. Column matching and dry run results before anything is saved.
9. The storefront rewards panel: a member's points and progress, and ways to earn with Follow and Share buttons (a share at its limit shows "Done today").
10. A member's points, what they are worth, store credit and progress to the next reward, and the ways to redeem.
11. Refer a friend with "You get / They get" and a copy link button, and VIP tiers with the member's progress (VIP tiers need Pro).
12. On phones the panel opens as a full-width sheet; guests are invited to join or sign in.
13. Settings: the rewards launcher's position, style, icon, colours with a contrast check, and a live preview.
14. Settings: social actions for following and sharing, with points and share limits.

== Changelog ==

= 1.4.2 =
* Security: the limit on wrong gift card codes now uses only the connection's own IP address (REMOTE_ADDR), never forwarding headers a visitor could fake. A site-wide limit on wrong codes also applies, so changing IP address or session doesn't get around it. Sites behind a proxy or CDN can supply the visitor's IP with the tblr_gift_card_client_ip filter.
* Setup emails (only if you subscribed): each notice to Thought Bulb now carries a one-time code, and Thought Bulb's server confirms it with this site before accepting it. This stops anyone from sending fake notices in your site's name. No new data is sent.

= 1.4.1 =
* Code standards: prefixed variables in the gift card product page template (single-product/gift-card-fields.php). No change in behaviour.

= 1.4.0 =
* Gift cards: buyers choose how to hand the card over: email it (as before), get a private link to share in WhatsApp, Messenger or any app, or print it. Each code on the order confirmation and in the order email has a "Gift link to share" and a "Print card" link.
* Gift cards: card designs. Six ready-made designs, editable under Settings → Gift cards (title, colour, your own image, on/off, order), plus your own. Buyers pick one on the product page; it appears in the gift card email, on the link and on the printed card.
* Gift card email: shows the chosen design and a "View or print your gift card" link.
* Admin: a card's gift link opens from its details under Gift cards and from the order screen.
* Fix: the list of gift cards saved on an order item no longer starts with an empty entry.
* Setup emails (only if you subscribed): the plugin also reports when it is updated, with the old and new version number.
* Templates updated: single-product/gift-card-fields.php, emails/gift-card-received.php (and plain), and the new gift-card/share.php. If your theme overrides the first two, copy the new versions to get the new options.

= 1.3.2 =
* Rewards launcher: the "Powered by Thought Bulb" line is offered once on the Dashboard (Yes / No thanks); either answer is kept and can be changed under Settings → Rewards launcher. Nothing is shown on the store unless you say yes.
* Customers: accounts linked to a WordPress user get the user's first and last name (profile name, else billing name), so search by name finds them. Existing accounts are filled in once on update.
* Gift cards: product pages also send CDN-Cache-Control and Cloudflare-CDN-Cache-Control no-store, for hosts whose CDN ignores Cache-Control.
* Admin: the save bar, cards and side menu share the same rounded, bordered style; add-on settings pages can warn about unsaved changes (filter tblr.admin.canLeave).

= 1.3.1 =
* Rewards launcher: optional small "Powered by Thought Bulb" line at the bottom of the panel. Off by default; switch it on under Settings → Rewards launcher.

= 1.3.0 =
* Dashboard: choose the period (7, 30 or 90 days, or 12 months), see a daily chart of points earned and redeemed, revenue from orders that earned or used rewards, a getting-started checklist and a feed of the latest activity.
* Settings: grouped in a side menu (Program, Storefront, Store), with a new Emails page listing the rewards emails. Unsaved changes are kept when moving between settings pages, with a warning before leaving.
* Gift cards: the recipient form on the product page is protected with a nonce, and gift card product pages are no longer served from page caches.
* Security: every database query uses prepared statements, with table and column names as identifiers.
* Redeemed totals on the dashboard now subtract points, store credit and gift card value given back when an order is cancelled or refunded.

= 1.2.3 =
* Admin: tabs added by other plugins through the tabs filter no longer go missing when the page loads.

= 1.2.2 =
* Admin: the screen uses the full width of the page, and the tabs sit on one row under the plugin name.
* Admin: lists of checkboxes are spaced out instead of touching.

= 1.2.1 =
* Import: "CSV file (any app)" imports points and store credit history (one row per transaction), as history only or to rebuild balances.
* The admin screen moved to WooCommerce → Loyalty & Rewards at `admin.php?page=thought-bulb-loyalty-rewards`.
* My Account: the rewards endpoint key is now `tblr-rewards`; the page URL is still `/my-account/rewards/` (filter `tblr_my_account_endpoint`).
* Import sources no longer have a Pro flag; add-on sources are added with the `tblr_import_sources` filter and are always usable once added.

= 1.2.0 =
* Cashback tiers moved to the Pro add-on (1.4.0). The free plugin covers holding and spending rewards (points, store credit, gift cards, checkout redemption, manual adjustments, imports); automatic earning rules such as cashback tiers are in the separate Pro add-on. Cashback already given stays in customers' balances and history.
* Store-credit-only mode stays free: when points can be neither earned nor spent, the rewards panel and My Account show store credit instead of points.
* Developers: new filters `tblr_panel_earn_actions` (rows at the top of "Ways to earn" in the rewards panel), `tblr_account_earn_lines` (lines in My Account → Rewards) and `tblr_has_cashback` (cashback wording in the panel), plus the admin JS filters `tblr.admin.previewEarnActions` and `tblr.admin.previewPointsEnabled` for the launcher preview.
* The "Give rewards when the order is" setting is always editable (it is also used by referrals).

= 1.1.1 =
* Imports are quiet while they run: no emails, no balance or gift card events (so webhooks, Klaviyo and other listeners stay silent), and no points, cashback or sign-up bonus are earned during an import batch. Developers can turn this off per job with the `tblr_import_quiet` filter.
* Import engine: "reconcile" jobs for API sources set every account's store credit to the customer's balance at the source with one ledger entry per account and run (safe to re-run at cutover), set accounts that are no longer there to zero, and write a per-account CSV report with a dry run first. Used by the Shopify reconcile in Pro 1.3.0.

= 1.1.0 =
* Cashback tiers: spend over a set amount on one order and get a fixed amount of store credit or points (highest tier only). Given at the earning status, taken back on cancel or refund (never below zero), and a partial refund drops the order to the lower tier.
* Store-credit-only mode: when points can be neither earned nor spent, the rewards panel and My Account show store credit instead of points.
* Rewards panel options: eyebrow text, guest text, "Join now" button colour, and a single list layout with a heading.

= 1.0.0 =
* Earning: points on purchases (on completed or processing orders), sign-up, review and birthday bonuses, automatic reversal on refunds and cancellations.
* Social actions: points for following the store (Instagram, X, Facebook, TikTok, YouTube, LinkedIn, Pinterest) and for sharing it (X, Facebook, LinkedIn, WhatsApp), with share limits per day, week, month or in total.
* Rewards launcher: a floating, accessible, cache-friendly rewards panel on the storefront with ways to earn and redeem, referral link and (with Pro) VIP tiers; appearance settings with a live preview; `[tblr_rewards_panel]` shortcode.
* Referrals with personal links and points for both customers.
* Checkout: spend points, store credit and gift cards in the classic and block cart and checkout.
* Gift card products with recipient details and emailed codes; manual gift cards; code prefix, length and optional expiry.
* Rewards page in My Account with balances, history and referral link.
* Admin: settings with previews, customers and gift cards screens with full history and manual adjustments, program dashboard, CSV export, help guide with a contents list that stays in view.
* Migration: Shopify gift cards and any CSV or Excel (.xlsx) file, dry runs, safe re-sync, background batches, WP-CLI.
* Privacy: personal data exporter and eraser.

== Upgrade Notice ==

= 1.4.1 =
Code standards fix in the gift card product page template.

= 1.4.0 =
Gift cards can be shared as a link or printed, in a design the buyer picks. Theme overrides of the gift card templates need updating.

= 1.3.2 =
Names for customer search, CDN cache headers on gift card pages, and admin polish.

= 1.3.1 =
Adds an optional, off-by-default "Powered by" line to the rewards panel.

= 1.3.0 =
New dashboard and Settings menu; nonce on the gift card recipient form; all database queries prepared.

= 1.2.3 =
Fixes add-on tabs sometimes missing from the admin menu.

= 1.2.2 =
Admin layout clean-up: full-width screens, one row of tabs and spaced checkbox lists.

= 1.2.1 =
Points and store credit history import is now part of the CSV import. The admin page address changed to admin.php?page=thought-bulb-loyalty-rewards.

= 1.2.0 =
Cashback tiers moved to the separate Pro add-on. Update TB Loyalty & Rewards Pro to 1.4.0 at the same time.

= 1.1.1 =
Imports no longer send emails or events while they run. Needed for the Shopify store credit reconcile in Pro 1.3.0.

= 1.1.0 =
Adds cashback tiers, a store-credit-only mode and more rewards panel options.

= 1.0.0 =
First release.
