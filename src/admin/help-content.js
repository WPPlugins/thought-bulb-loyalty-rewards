/**
 * The Help guide. Each section has:
 *  - id:      anchor used by "Read the full guide" links (#/help/<id>)
 *  - title
 *  - summary: short plain-language text shown in the ⓘ modal on cards
 *  - blocks:  full guide content for the Help tab
 *
 * Block types: p, note, h3, ul, ol, table ({ head, rows }). Text may contain
 * <strong>, <em>, <code> and <a href>; it is rendered with a tiny whitelist.
 */
import { __ } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';

export function getHelpSections() {
	const sections = [
		{
			id: 'earning',
			title: __( 'Earning points', 'thought-bulb-loyalty-rewards' ),
			summary: __(
				'Customers earn points on what they spend, plus optional bonuses for creating an account, writing a review and on their birthday. Points are added when the order reaches the status you choose and taken back if it is refunded or cancelled.',
				'thought-bulb-loyalty-rewards'
			),
			blocks: [
				{
					type: 'p',
					text: __(
						'Set the rate under <strong>Settings → Earning points</strong>. Points are counted on the items after discounts, without tax, shipping, gift card products or the part paid with points, and rounded down. Example: at 1 point per $1, a $54.90 basket earns 54 points.',
						'thought-bulb-loyalty-rewards'
					),
				},
				{
					type: 'ul',
					items: [
						__(
							'<strong>When points are added.</strong> “Completed” is the safest choice: points arrive once you have shipped. “Processing” gives them as soon as the order is paid.',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'<strong>Refunds and cancellations.</strong> Points earned on an order are taken back if it is refunded or cancelled, and points or store credit spent on it are given back.',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'<strong>Guests.</strong> Guest orders earn too. The points wait under the order email and are linked to the customer when they create an account with that email.',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'<strong>Bonuses.</strong> Sign-up, review and birthday bonuses are each given once (the birthday bonus once a year). Set any of them to 0 to turn it off.',
							'thought-bulb-loyalty-rewards'
						),
					],
				},
				{
					type: 'note',
					text: __(
						'Every change is written to the customer’s history with the reason and the order, so you can always explain a balance. Customers get an email when they earn points.',
						'thought-bulb-loyalty-rewards'
					),
				},
			],
		},
		{
			id: 'redemption',
			title: __(
				'Spending rewards at checkout',
				'thought-bulb-loyalty-rewards'
			),
			summary: __(
				'In the cart and at checkout, customers can turn points into a discount, pay with store credit, and enter gift card codes. You choose the points value, a minimum, and how much of an order points may cover.',
				'thought-bulb-loyalty-rewards'
			),
			blocks: [
				{
					type: 'p',
					text: __(
						'A rewards box appears in the cart and at checkout (classic and block checkout) for logged-in customers with a balance, and for anyone with a gift card code. What they use is shown as a discount line on the order and recorded in their history.',
						'thought-bulb-loyalty-rewards'
					),
				},
				{
					type: 'table',
					head: [
						__( 'Setting', 'thought-bulb-loyalty-rewards' ),
						__( 'What it does', 'thought-bulb-loyalty-rewards' ),
					],
					rows: [
						[
							__(
								'Points needed for $1 off',
								'thought-bulb-loyalty-rewards'
							),
							__(
								'The value of points. 100 means 100 points = $1 off (in your store currency).',
								'thought-bulb-loyalty-rewards'
							),
						],
						[
							__(
								'Minimum points to redeem',
								'thought-bulb-loyalty-rewards'
							),
							__(
								'Customers need at least this many points before they can use them.',
								'thought-bulb-loyalty-rewards'
							),
						],
						[
							__(
								'Maximum share of the order',
								'thought-bulb-loyalty-rewards'
							),
							__(
								'The most points can pay for, as a percentage of the items total. Store credit and gift cards can pay for the rest.',
								'thought-bulb-loyalty-rewards'
							),
						],
					],
				},
				{
					type: 'note',
					text: __(
						'Your earning and spending rates together decide how generous the program is. 1 point per $1 and 100 points per $1 off gives about 1% back.',
						'thought-bulb-loyalty-rewards'
					),
				},
			],
		},
		{
			id: 'referrals',
			title: __( 'Referrals', 'thought-bulb-loyalty-rewards' ),
			summary: __(
				'Each customer gets a personal referral link in My Account. When a new customer arrives through it and their first order reaches the earning status (completed by default), the referrer and optionally the friend get points.',
				'thought-bulb-loyalty-rewards'
			),
			blocks: [
				{
					type: 'ul',
					items: [
						__(
							'Turn referrals on and set the points under <strong>Settings → Referrals</strong>.',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'Customers copy their link from the <strong>Rewards</strong> page in My Account and share it.',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'Points are given only for a new customer’s first order, never for someone referring themselves, and are taken back if that order is cancelled or refunded.',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'Customers who had a referral code in their old program keep the same code.',
							'thought-bulb-loyalty-rewards'
						),
					],
				},
			],
		},
		{
			id: 'social',
			title: __( 'Social actions', 'thought-bulb-loyalty-rewards' ),
			summary: __(
				'Give points for following your store on Instagram, X, Facebook, TikTok, YouTube, LinkedIn or Pinterest, and for sharing your store or a product on X, Facebook, LinkedIn or WhatsApp. Customers click the button in the rewards panel, the network opens in a new tab and the points are added.',
				'thought-bulb-loyalty-rewards'
			),
			blocks: [
				{
					type: 'p',
					text: __(
						'Add actions under <strong>Settings → Social actions</strong>. For a follow action, choose the network, paste the full link to your profile (starting with https://) and set the points. For a share action, choose the network, whether customers share your store or the product they are looking at, the points, and how often it pays.',
						'thought-bulb-loyalty-rewards'
					),
				},
				{
					type: 'ul',
					items: [
						__(
							'<strong>It works on trust.</strong> Social networks don’t tell stores who followed or shared, so no loyalty app can check it. Points are added when the customer clicks through, the same way Shopify loyalty apps do it. Keep the points modest.',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'<strong>Limits.</strong> Each follow action pays once per customer, ever. A share action pays up to the number of times you set per day, week, month or in total. Clicking again after that still opens the network, without points.',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'<strong>Members only.</strong> Guests see the actions and are asked to join or sign in first. Customers can also only claim a limited number of actions in a few minutes, to stop scripted abuse.',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'<strong>History.</strong> The points show in the customer’s history as “Followed us on Instagram” or “Shared our store on Facebook”. No email is sent for them.',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'<strong>Switching off.</strong> Set the points to 0, remove the row, or turn off earning.',
							'thought-bulb-loyalty-rewards'
						),
					],
				},
			],
		},
		{
			id: 'selling-gift-cards',
			title: __( 'Gift cards', 'thought-bulb-loyalty-rewards' ),
			summary: __(
				'Sell gift cards as products that buyers can email, share as a link or print, in a design they choose. Create cards by hand, and manage every card under Gift cards: search by code or email, see its history, change its balance, or disable it.',
				'thought-bulb-loyalty-rewards'
			),
			blocks: [
				{
					type: 'h3',
					text: __(
						'Selling gift cards',
						'thought-bulb-loyalty-rewards'
					),
				},
				{
					type: 'ol',
					items: [
						__(
							'Create a simple or variable product and tick <strong>Gift card</strong> next to Virtual. The price is the card’s value; use variations for several amounts.',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'On the product page, buyers choose how to deliver the card (<strong>Email it</strong>, <strong>Get a link to share</strong> or <strong>Print it</strong>), pick a card design, and add a recipient name and message. Email delivery also takes the recipient’s email and an optional delivery date.',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'When the order is paid, a card with a new code is created. Email cards are sent to the recipient (on the delivery date, if one was chosen). Link and print cards go to the buyer: the order confirmation and the order email show each code with a <strong>Gift link to share</strong> and a <strong>Print card</strong> link. If the order is refunded or cancelled, unused cards from it are disabled.',
							'thought-bulb-loyalty-rewards'
						),
					],
				},
				{
					type: 'h3',
					text: __(
						'Gift links and printed cards',
						'thought-bulb-loyalty-rewards'
					),
				},
				{
					type: 'ul',
					items: [
						__(
							'Every card has a private link to a page with the card design, the code, the message and the balance left. Buyers can paste it into a text, WhatsApp, Messenger or any other app. The page has <strong>Copy code</strong> and <strong>Print</strong> buttons.',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'The link is long and random, so it cannot be guessed. Anyone who has it can see the code, just like a printed card, so it should only be sent to the recipient. The page is never shown in search results or kept in page caches.',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'You can open any card’s link from <strong>Gift cards</strong> (open a card, then <strong>Open the gift link</strong>) or from the order screen, for example to print a card for a customer.',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'Switch the link and print options on or off under <strong>Settings → Gift cards → Sending gift cards</strong>. Email is always offered.',
							'thought-bulb-loyalty-rewards'
						),
					],
				},
				{
					type: 'h3',
					text: __( 'Card designs', 'thought-bulb-loyalty-rewards' ),
				},
				{
					type: 'ul',
					items: [
						__(
							'Six designs come ready to use: Gift card, Happy birthday, Thank you, Congratulations, With love and Happy anniversary. Buyers pick one on the product page; it is used in the gift card email, on the gift link and on the printed card.',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'Under <strong>Settings → Gift cards → Card designs</strong> you can change each design’s title and colour, add an image from your media library (a wide picture works best), switch designs off, put them in order, or add your own (up to 12).',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'With only one design switched on, buyers are not asked to choose.',
							'thought-bulb-loyalty-rewards'
						),
					],
				},
				{
					type: 'h3',
					text: __(
						'Managing cards',
						'thought-bulb-loyalty-rewards'
					),
				},
				{
					type: 'ul',
					items: [
						__(
							'<strong>Create gift card</strong> issues a card by hand, for example as a goodwill gesture.',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'<strong>Adjust balance</strong> adds or removes value with a note. The change is saved in the card’s history with your name.',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'<strong>Disable</strong> stops a card from being used at checkout without losing its balance. Enable it again at any time.',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'Code prefix, code length and an optional expiry are under <strong>Settings → Gift cards</strong>.',
							'thought-bulb-loyalty-rewards'
						),
					],
				},
				{
					type: 'note',
					text: __(
						'Gift card expiry is restricted or not allowed in some places (for example several US states, and some countries require cards to stay valid for years). Leave expiry at 0 unless you know it is allowed where you sell.',
						'thought-bulb-loyalty-rewards'
					),
				},
			],
		},
		{
			id: 'customers',
			title: __(
				'Customers and balances',
				'thought-bulb-loyalty-rewards'
			),
			summary: __(
				'Find any customer by email, name or tier, see their points, store credit and full history, and add or remove points or credit with a note. Export all balances as CSV.',
				'thought-bulb-loyalty-rewards'
			),
			blocks: [
				{
					type: 'ul',
					items: [
						__(
							'<strong>Waiting to sign up</strong> means the balance belongs to an email that has no account in your store yet (usually from an import or a guest order). It is linked automatically when they register or log in.',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'Click a customer to see every change with its reason, order and who made it. Order links open the order.',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'Use <strong>Adjust balance</strong> for goodwill points, corrections or store credit refunds. A note is required and the change is recorded with your name. Balances cannot go below zero.',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'<strong>Export balances (CSV)</strong> downloads every customer’s balances in a file you can import again with “CSV file (any app)”.',
							'thought-bulb-loyalty-rewards'
						),
					],
				},
			],
		},
		{
			id: 'my-account',
			title: __(
				'The Rewards page in My Account',
				'thought-bulb-loyalty-rewards'
			),
			summary: __(
				'Customers see their points and what they are worth, store credit, gift cards, history and referral link on a Rewards page in My Account. Turn it off under Settings if you prefer.',
				'thought-bulb-loyalty-rewards'
			),
			blocks: [
				{
					type: 'p',
					text: __(
						'The page uses your theme’s My Account styles. Customers can also add their birthday there to receive the birthday bonus.',
						'thought-bulb-loyalty-rewards'
					),
				},
				{
					type: 'p',
					text: __(
						'Shortcodes: <code>[tblr_rewards]</code> shows the logged-in customer’s rewards summary on any page, and <code>[tblr_gift_card_balance]</code> adds a form where anyone can check a gift card’s balance.',
						'thought-bulb-loyalty-rewards'
					),
				},
				{
					type: 'note',
					text: __(
						'If the Rewards page shows “Page not found”, go to <strong>Settings → Permalinks</strong> and click Save once to refresh your links.',
						'thought-bulb-loyalty-rewards'
					),
				},
			],
		},
		{
			id: 'widget',
			title: __( 'The rewards launcher', 'thought-bulb-loyalty-rewards' ),
			summary: __(
				'A floating Rewards button on your storefront opens a panel with the customer’s points, ways to earn and redeem, the referral link and, with Pro, VIP tiers. Guests are invited to join or sign in.',
				'thought-bulb-loyalty-rewards'
			),
			blocks: [
				{
					type: 'p',
					text: __(
						'Turn it on and style it under <strong>Settings → Rewards launcher</strong>. The live preview shows the button and the panel as you change them.',
						'thought-bulb-loyalty-rewards'
					),
				},
				{
					type: 'table',
					head: [
						__( 'Setting', 'thought-bulb-loyalty-rewards' ),
						__( 'What it does', 'thought-bulb-loyalty-rewards' ),
					],
					rows: [
						[
							__( 'Show on', 'thought-bulb-loyalty-rewards' ),
							__(
								'Every page, or every page except the cart and checkout so nothing distracts from paying.',
								'thought-bulb-loyalty-rewards'
							),
						],
						[
							__(
								'Button text, style and icon',
								'thought-bulb-loyalty-rewards'
							),
							__(
								'Icon and text, icon only or text only, with one of eight icons.',
								'thought-bulb-loyalty-rewards'
							),
						],
						[
							__( 'Colours', 'thought-bulb-loyalty-rewards' ),
							__(
								'The button background and text, and the panel accent used for buttons and tabs. You get a warning if the button text is hard to read (WCAG AA contrast below 4.5:1). Text on the accent colour is black or white automatically.',
								'thought-bulb-loyalty-rewards'
							),
						],
						[
							__(
								'Position and distances',
								'thought-bulb-loyalty-rewards'
							),
							__(
								'Bottom left or right, with separate distances for phones, for example to clear a chat button or a cookie bar.',
								'thought-bulb-loyalty-rewards'
							),
						],
					],
				},
				{
					type: 'ul',
					items: [
						__(
							'<strong>What customers see.</strong> Signed-in customers see their points and what they are worth, store credit, progress to their next reward, their referral link and the social actions with buttons. Ways to earn and redeem are built from your settings, so they are always up to date.',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'<strong>Works with page caching.</strong> The panel is the same for everyone; the customer’s own details are loaded after they open it.',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'<strong>Accessible.</strong> The panel opens as a dialog, keeps keyboard focus inside, closes with Esc and returns focus to the button. On phones it opens as a full-width sheet.',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'<strong>On a page.</strong> Add the <code>[tblr_rewards_panel]</code> shortcode to any page (for example a “Rewards” page) to show the same panel inline.',
							'thought-bulb-loyalty-rewards'
						),
					],
				},
			],
		},
		{
			id: 'migrate',
			title: __(
				'Moving your rewards from Shopify',
				'thought-bulb-loyalty-rewards'
			),
			summary: __(
				'Export from your Shopify app, upload the CSV here, check the columns, do a dry run, then import. Do it once to test, and again on the day you switch so balances are up to date. Re-running never double-counts.',
				'thought-bulb-loyalty-rewards'
			),
			blocks: [
				{
					type: 'p',
					text: __(
						'Your customers earned their points, store credit and gift cards on Shopify. Bringing them along keeps their trust when you switch platforms.',
						'thought-bulb-loyalty-rewards'
					),
				},
				{
					type: 'ol',
					items: [
						__(
							'<strong>Move customers first.</strong> Import your customers into WooCommerce with your store migration tool. Balances are matched by email, then by Shopify customer ID if your tool saved it.',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'<strong>Test import.</strong> Export from each app, upload it under <strong>Import & Migrate</strong> and run a dry run. Check the totals against the app’s own dashboard.',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'<strong>Switch day.</strong> Turn off earning in the Shopify app, export again and import the new files. Balances that changed are updated; nothing is added twice.',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'<strong>Gift cards.</strong> Import Shopify gift cards last. With Pro, tick “Email customers their new gift card code” so owners get their new codes automatically.',
							'thought-bulb-loyalty-rewards'
						),
					],
				},
				{
					type: 'note',
					text: __(
						'Customers who don’t have an account here yet keep their balance. It is linked to them automatically when they sign up or log in with the same email.',
						'thought-bulb-loyalty-rewards'
					),
				},
				{
					type: 'table',
					head: [
						__( 'App', 'thought-bulb-loyalty-rewards' ),
						__( 'Where to export', 'thought-bulb-loyalty-rewards' ),
						__(
							'What comes across',
							'thought-bulb-loyalty-rewards'
						),
					],
					rows: [
						[
							'Shopify gift cards',
							__(
								'Products → Gift cards → Export',
								'thought-bulb-loyalty-rewards'
							),
							__(
								'Balances, expiry, recipient. New codes (Shopify never exports full codes).',
								'thought-bulb-loyalty-rewards'
							),
						],
						[
							'Shopify store credit (Pro)',
							__(
								'Matrixify → Customers with Store Credits columns',
								'thought-bulb-loyalty-rewards'
							),
							__(
								'Store credit balances',
								'thought-bulb-loyalty-rewards'
							),
						],
						[
							'Smile.io (Pro)',
							__(
								'Customers → Filter and export → Download results',
								'thought-bulb-loyalty-rewards'
							),
							__(
								'Points, VIP tier, birthday, referral link',
								'thought-bulb-loyalty-rewards'
							),
						],
						[
							'Rise.ai (Pro)',
							__(
								'Gift cards → Activity → Export',
								'thought-bulb-loyalty-rewards'
							),
							__(
								'Gift cards with their full codes; store credit wallets',
								'thought-bulb-loyalty-rewards'
							),
						],
						[
							'LoyaltyLion (Pro)',
							__(
								'Analytics → Exports → Customers / Transactions',
								'thought-bulb-loyalty-rewards'
							),
							__(
								'Points, tier, birthday, referral link, full history',
								'thought-bulb-loyalty-rewards'
							),
						],
						[
							'Yotpo Loyalty (Pro)',
							__(
								'Customers → Export all',
								'thought-bulb-loyalty-rewards'
							),
							__(
								'Points, tier, birthday',
								'thought-bulb-loyalty-rewards'
							),
						],
						[
							'Rivo (Pro)',
							__(
								'Settings → CSV Imports → Export Customer Data',
								'thought-bulb-loyalty-rewards'
							),
							__(
								'Points, store credit, tier, birthday',
								'thought-bulb-loyalty-rewards'
							),
						],
						[
							'BON, Growave, Joy, Stamped',
							__(
								'Their customer / rewards export',
								'thought-bulb-loyalty-rewards'
							),
							__(
								'Use “CSV file (any app)” and match the columns',
								'thought-bulb-loyalty-rewards'
							),
						],
					],
				},
			],
		},
		{
			id: 'gift-cards',
			title: __(
				'Why imported Shopify gift cards get new codes',
				'thought-bulb-loyalty-rewards'
			),
			summary: __(
				'Shopify only ever shows the last 4 characters of a gift card code, in exports and in its API. We can move the balance but not the code, so each card gets a new code that you can email to its owner.',
				'thought-bulb-loyalty-rewards'
			),
			blocks: [
				{
					type: 'p',
					text: __(
						'Shopify protects gift card codes: after a card is created, nobody (not even the store owner) can see the full code again. The export file has only the <strong>Last Characters</strong> column.',
						'thought-bulb-loyalty-rewards'
					),
				},
				{
					type: 'ul',
					items: [
						__(
							'Each card is created here with the same balance, expiry date and owner, and a new code.',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'The old last 4 characters are saved, so support can find a card when a customer asks about “my card ending in 7KQ2”.',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'With Pro, tick <strong>Email customers their new gift card code</strong> to send each owner their new code in the background.',
							'thought-bulb-loyalty-rewards'
						),
						__(
							'If you have the full codes (for example from Rise.ai or your own records), use the CSV import or the Rise.ai import in Pro: those cards keep their codes.',
							'thought-bulb-loyalty-rewards'
						),
					],
				},
				{
					type: 'note',
					text: __(
						'Cards with the note “Rise.ai Store Credit” are store credit wallets, not gift cards. With Pro they are added to the customer’s store credit instead.',
						'thought-bulb-loyalty-rewards'
					),
				},
			],
		},
		{
			id: 'points-rate',
			title: __(
				'Points conversion rate',
				'thought-bulb-loyalty-rewards'
			),
			summary: __(
				'If your new program values points differently, multiply imported points so customers keep the same money value. Example: Smile gave $1 per 100 points and you now give $1 per 50 points → use 0.5.',
				'thought-bulb-loyalty-rewards'
			),
			blocks: [
				{
					type: 'p',
					text: __(
						'Customers care about what their points are worth, not the number. Keep the value the same and nobody feels short-changed.',
						'thought-bulb-loyalty-rewards'
					),
				},
			],
		},
	];
	return applyFilters( 'tblr.admin.help', sections );
}

export function getHelpSection( id ) {
	return getHelpSections().find( ( s ) => s.id === id );
}
