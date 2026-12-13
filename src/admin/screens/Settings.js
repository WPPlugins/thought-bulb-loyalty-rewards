/**
 * Settings: earning, referrals, redemption, gift cards, labels, account page, data.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useMemo, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	Notice,
	SelectControl,
	Spinner,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { NumberField, Preview } from '../settings/fields';
import SocialSettings, { invalidSocialUrls } from '../settings/SocialSettings';
import WidgetSettings from '../settings/WidgetSettings';
import GiftCardSettings from '../settings/GiftCardSettings';
import {
	Section,
	Upsell,
	config,
	navGuard,
	errorMessage,
	money,
	num,
	points as pointsText,
} from '../components';

const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

/**
 * Whether two setting values are equal (numbers, strings and lists of rows).
 *
 * @param {*} a
 * @param {*} b
 */
const same = ( a, b ) =>
	typeof a === 'object' || typeof b === 'object'
		? JSON.stringify( a ) === JSON.stringify( b )
		: String( a ) === String( b );

/**
 * Example code with the current prefix and length (same alphabet as the server).
 *
 * @param {string} prefix
 * @param {number} length
 */
function sampleCode( prefix, length ) {
	const n = Math.max( 8, Math.min( 32, Number( length ) || 16 ) );
	let code = '';
	for ( let i = 0; i < n; i++ ) {
		code += ALPHABET[ ( i * 7 + 3 ) % ALPHABET.length ];
	}
	return (
		String( prefix || '' )
			.replace( /[^A-Za-z0-9]/g, '' )
			.toUpperCase() + code
	);
}

/**
 * Core settings pages, in menu order. `group` places them in the Settings
 * side menu; add-ons slot their own pages in between (see App.js).
 * Pages with their own `render` are not part of the shared settings form.
 */
export const CORE_PAGES = () => [
	{
		name: 'earning',
		group: 'program',
		title: __( 'Earning points', 'thought-bulb-loyalty-rewards' ),
	},
	{
		name: 'referrals',
		group: 'program',
		title: __( 'Referrals & social', 'thought-bulb-loyalty-rewards' ),
	},
	{
		name: 'redeeming',
		group: 'program',
		title: __( 'Spending at checkout', 'thought-bulb-loyalty-rewards' ),
	},
	...( config.isPro
		? []
		: [
				{
					name: 'rewards',
					group: 'program',
					pro: true,
					title: __(
						'Cashback & VIP tiers',
						'thought-bulb-loyalty-rewards'
					),
					render: () => <ProPage />,
				},
		  ] ),
	{
		name: 'gift-cards',
		group: 'program',
		title: __( 'Gift cards', 'thought-bulb-loyalty-rewards' ),
	},
	{
		name: 'launcher',
		group: 'storefront',
		title: __( 'Rewards launcher', 'thought-bulb-loyalty-rewards' ),
	},
	{
		name: 'account',
		group: 'storefront',
		title: __( 'My Account & wording', 'thought-bulb-loyalty-rewards' ),
	},
	{
		name: 'emails',
		group: 'store',
		title: __( 'Emails', 'thought-bulb-loyalty-rewards' ),
		render: () => <EmailsPage />,
	},
	{
		name: 'advanced',
		group: 'store',
		title: __( 'Advanced', 'thought-bulb-loyalty-rewards' ),
	},
];

/**
 * What Pro adds to the program, for stores without it.
 */
function ProPage() {
	const items = [
		[
			__( 'Cashback tiers', 'thought-bulb-loyalty-rewards' ),
			__(
				'Orders over an amount you choose earn a fixed store credit or points reward, for example $5 on orders over $40, with an optional expiry and email.',
				'thought-bulb-loyalty-rewards'
			),
		],
		[
			__( 'VIP tiers', 'thought-bulb-loyalty-rewards' ),
			__(
				'Move customers into tiers automatically by spend, orders or points, with discounts, free shipping and points multipliers.',
				'thought-bulb-loyalty-rewards'
			),
		],
		[
			__( 'Points expiry', 'thought-bulb-loyalty-rewards' ),
			__(
				'Expire points after a period without activity, with a reminder email first, to bring lapsed customers back.',
				'thought-bulb-loyalty-rewards'
			),
		],
	];
	return (
		<Section
			title={ __(
				'Cashback & VIP tiers',
				'thought-bulb-loyalty-rewards'
			) }
			pro
			description={ __(
				'Reward your best customers more. These come with the Pro add-on.',
				'thought-bulb-loyalty-rewards'
			) }
		>
			<ul className="tblr-feature-list">
				{ items.map( ( [ title, text ] ) => (
					<li key={ title }>
						<strong>{ title }</strong>
						<span>{ text }</span>
					</li>
				) ) }
			</ul>
			<Button
				variant="primary"
				href={ config.upgradeUrl }
				target="_blank"
			>
				{ __( 'See Pro plans', 'thought-bulb-loyalty-rewards' ) }
				<span className="screen-reader-text">
					{ __(
						'(opens in a new tab)',
						'thought-bulb-loyalty-rewards'
					) }
				</span>
			</Button>
		</Section>
	);
}

/**
 * Customer emails the program sends. They are WooCommerce emails, so their
 * wording, design and on/off switch live in WooCommerce → Settings → Emails.
 */
function EmailsPage() {
	const emails = config.programEmails || [];
	return (
		<Section
			title={ __( 'Customer emails', 'thought-bulb-loyalty-rewards' ) }
			description={ __(
				'Emails the rewards program sends to customers. They use your WooCommerce email design; open one to change its subject, wording or switch it on or off.',
				'thought-bulb-loyalty-rewards'
			) }
		>
			{ emails.length === 0 ? (
				<p className="tblr-muted">
					{ __(
						'No rewards emails are registered.',
						'thought-bulb-loyalty-rewards'
					) }
				</p>
			) : (
				<div className="tblr-table-wrap">
					<table className="widefat striped tblr-table">
						<caption className="screen-reader-text">
							{ __(
								'Rewards emails',
								'thought-bulb-loyalty-rewards'
							) }
						</caption>
						<thead>
							<tr>
								<th scope="col">
									{ __(
										'Email',
										'thought-bulb-loyalty-rewards'
									) }
								</th>
								<th scope="col">
									{ __(
										'Status',
										'thought-bulb-loyalty-rewards'
									) }
								</th>
								<th scope="col">
									<span className="screen-reader-text">
										{ __(
											'Actions',
											'thought-bulb-loyalty-rewards'
										) }
									</span>
								</th>
							</tr>
						</thead>
						<tbody>
							{ emails.map( ( e ) => (
								<tr key={ e.id }>
									<td>
										<strong>{ e.title }</strong>
										{ e.description && (
											<span className="tblr-sub">
												{ e.description }
											</span>
										) }
									</td>
									<td>
										<span
											className={
												'tblr-pill ' +
												( e.enabled
													? 'is-active'
													: 'is-disabled' )
											}
										>
											{ e.enabled
												? __(
														'On',
														'thought-bulb-loyalty-rewards'
												  )
												: __(
														'Off',
														'thought-bulb-loyalty-rewards'
												  ) }
										</span>
									</td>
									<td className="tblr-num">
										<Button
											variant="secondary"
											size="compact"
											href={ e.url }
										>
											{ __(
												'Manage',
												'thought-bulb-loyalty-rewards'
											) }
										</Button>
									</td>
								</tr>
							) ) }
						</tbody>
					</table>
				</div>
			) }
		</Section>
	);
}

/**
 * The shared settings form; `page` picks which sections show. Values and
 * unsaved edits are kept while moving between pages.
 *
 * @param {Object} props
 * @param {string} props.page Page name from CORE_PAGES.
 */
export default function Settings( { page = 'earning' } ) {
	const show = ( p ) => page === p;
	const [ saved, setSaved ] = useState( null );
	const [ values, setValues ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ notice, setNotice ] = useState( null );
	const [ defaults, setDefaults ] = useState( {} );

	useEffect( () => {
		apiFetch( { path: '/tblr/v1/admin/settings' } )
			.then( ( res ) => {
				setDefaults( res.defaults || {} );
				setSaved( res.settings );
				setValues( res.settings );
			} )
			.catch( ( e ) =>
				setNotice( { status: 'error', text: errorMessage( e ) } )
			);
	}, [] );

	const dirty = useMemo(
		() =>
			!! values &&
			!! saved &&
			Object.keys( values ).some(
				( k ) => ! same( values[ k ], saved[ k ] )
			),
		[ values, saved ]
	);

	// Warn before leaving with unsaved changes.
	useEffect( () => {
		if ( ! dirty ) {
			return;
		}
		const onLeave = ( e ) => {
			e.preventDefault();
			e.returnValue = '';
		};
		window.addEventListener( 'beforeunload', onLeave );
		// Moving between settings pages keeps the edits; anywhere else asks.
		const formPages = CORE_PAGES()
			.filter( ( p ) => ! p.render )
			.map( ( p ) => p.name );
		navGuard.check = ( next ) => {
			const [ tab, sub ] = String( next ).split( '/' );
			if (
				tab === 'settings' &&
				( ! sub || formPages.includes( sub ) )
			) {
				return true;
			}
			// eslint-disable-next-line no-alert
			return window.confirm(
				__(
					'You have unsaved changes. Leave without saving them?',
					'thought-bulb-loyalty-rewards'
				)
			);
		};
		return () => {
			window.removeEventListener( 'beforeunload', onLeave );
			navGuard.check = null;
		};
	}, [ dirty ] );

	if ( ! values ) {
		return notice ? (
			<Notice status={ notice.status } isDismissible={ false }>
				{ notice.text }
			</Notice>
		) : (
			<Spinner />
		);
	}

	const set = ( key, value ) => setValues( { ...values, [ key ]: value } );
	const on = ( key ) => values[ key ] === 'yes';
	const toggle = ( key ) => ( checked ) => set( key, checked ? 'yes' : 'no' );
	// Same rule as the server: default labels use the language's plural forms.
	const isDefaultLabel = ( l ) =>
		[
			'',
			'point',
			'points',
			defaults.points_label_singular,
			defaults.points_label_plural,
		].includes( String( l || '' ).trim() );
	const labels = {
		singular: values.points_label_singular,
		plural: values.points_label_plural,
		custom:
			! isDefaultLabel( values.points_label_singular ) ||
			! isDefaultLabel( values.points_label_plural ),
	};
	const pts = ( n ) => pointsText( n, labels );

	const save = () => {
		if ( invalidSocialUrls( values.social_follow ) ) {
			setNotice( {
				status: 'error',
				text: __(
					'Please fix the profile links under Social actions. Each one must be a full web address starting with https://.',
					'thought-bulb-loyalty-rewards'
				),
			} );
			return;
		}
		setBusy( true );
		setNotice( null );
		const changed = {};
		Object.keys( values ).forEach( ( k ) => {
			if ( ! same( values[ k ], saved[ k ] ) ) {
				changed[ k ] = values[ k ];
			}
		} );
		apiFetch( {
			path: '/tblr/v1/admin/settings',
			method: 'POST',
			data: changed,
		} )
			.then( ( res ) => {
				setSaved( res.settings );
				setValues( res.settings );
				config.labels = {
					singular: res.settings.points_label_singular,
					plural: res.settings.points_label_plural,
					custom: labels.custom,
				};
				const adjusted = Object.keys( changed ).some(
					( k ) => ! same( res.settings[ k ], changed[ k ] )
				);
				setNotice( {
					status: adjusted ? 'warning' : 'success',
					text: adjusted
						? __(
								'Settings saved. Some values were outside the allowed range and were changed to the nearest allowed value.',
								'thought-bulb-loyalty-rewards'
						  )
						: __(
								'Settings saved.',
								'thought-bulb-loyalty-rewards'
						  ),
				} );
			} )
			.catch( ( e ) =>
				setNotice( { status: 'error', text: errorMessage( e ) } )
			)
			.finally( () => setBusy( false ) );
	};

	const earnRate = Number( values.earn_points_per_unit ) || 0;
	const redeemRate = Math.max(
		1,
		Number( values.redeem_points_per_unit ) || 1
	);
	const backPercent = earnRate > 0 ? ( earnRate / redeemRate ) * 100 : 0;
	const expiryDays = Number( values.gift_card_expiry_days ) || 0;

	return (
		<form
			className="tblr-settings"
			onSubmit={ ( e ) => {
				e.preventDefault();
				save();
			} }
		>
			{ show( 'earning' ) && (
				<>
					<Section
						id="settings-earning"
						title={ __(
							'Earning points',
							'thought-bulb-loyalty-rewards'
						) }
						description={ __(
							'How customers collect points. Points are added once an order reaches the status you choose, and taken back if it is refunded or cancelled.',
							'thought-bulb-loyalty-rewards'
						) }
						help="earning"
					>
						<div className="tblr-fields">
							<ToggleControl
								__nextHasNoMarginBottom
								label={ __(
									'Customers earn points on orders',
									'thought-bulb-loyalty-rewards'
								) }
								checked={ on( 'earn_enabled' ) }
								onChange={ toggle( 'earn_enabled' ) }
							/>
							<NumberField
								label={ sprintf(
									/* translators: %s: one unit of money, e.g. $1.00 */
									__(
										'Points per %s spent',
										'thought-bulb-loyalty-rewards'
									),
									money( 1 )
								) }
								help={ __(
									'Counted on the items after discounts, without tax, shipping, gift cards or the part paid with points. Decimals are allowed (for example 0.5).',
									'thought-bulb-loyalty-rewards'
								) }
								value={ values.earn_points_per_unit }
								min={ 0 }
								max={ 100000 }
								step={ 0.01 }
								disabled={ ! on( 'earn_enabled' ) }
								onChange={ ( v ) =>
									set( 'earn_points_per_unit', v )
								}
							/>
							<SelectControl
								__nextHasNoMarginBottom
								__next40pxDefaultSize
								label={ __(
									'Give rewards when the order is',
									'thought-bulb-loyalty-rewards'
								) }
								help={ __(
									'Used for points on orders and referrals, and for cashback tiers with Pro.',
									'thought-bulb-loyalty-rewards'
								) }
								value={ values.earn_on_status }
								options={ [
									{
										value: 'completed',
										label: __(
											'Completed (safest)',
											'thought-bulb-loyalty-rewards'
										),
									},
									{
										value: 'processing',
										label: __(
											'Processing (paid)',
											'thought-bulb-loyalty-rewards'
										),
									},
								] }
								onChange={ ( v ) => set( 'earn_on_status', v ) }
							/>
							{ on( 'earn_enabled' ) && (
								<Preview>
									{ earnRate > 0
										? sprintf(
												/* translators: 1: points, e.g. "1 point", 2: money, e.g. $1.00, 3: points earned on the example order, 4: example order total */
												__(
													'Customers earn %1$s per %2$s spent. A %4$s order earns %3$s.',
													'thought-bulb-loyalty-rewards'
												),
												pts( earnRate ),
												money( 1 ),
												pts(
													Math.floor( earnRate * 50 )
												),
												money( 50 )
										  )
										: __(
												'Customers do not earn points on orders while the rate is 0.',
												'thought-bulb-loyalty-rewards'
										  ) }
								</Preview>
							) }
						</div>
						<h3 className="tblr-subhead">
							{ __(
								'Bonus points',
								'thought-bulb-loyalty-rewards'
							) }
						</h3>
						<div className="tblr-fields tblr-fields--3">
							<NumberField
								label={ __(
									'For creating an account',
									'thought-bulb-loyalty-rewards'
								) }
								help={ __(
									'0 turns this off.',
									'thought-bulb-loyalty-rewards'
								) }
								value={ values.earn_signup_points }
								min={ 0 }
								max={ 1000000 }
								onChange={ ( v ) =>
									set( 'earn_signup_points', v )
								}
							/>
							<NumberField
								label={ __(
									'For an approved product review',
									'thought-bulb-loyalty-rewards'
								) }
								help={ __(
									'Once per product, for verified buyers. 0 turns this off.',
									'thought-bulb-loyalty-rewards'
								) }
								value={ values.earn_review_points }
								min={ 0 }
								max={ 1000000 }
								onChange={ ( v ) =>
									set( 'earn_review_points', v )
								}
							/>
							<NumberField
								label={ __(
									'On their birthday',
									'thought-bulb-loyalty-rewards'
								) }
								help={ __(
									'Customers add their birthday in My Account. Once a year. 0 turns this off.',
									'thought-bulb-loyalty-rewards'
								) }
								value={ values.earn_birthday_points }
								min={ 0 }
								max={ 1000000 }
								onChange={ ( v ) =>
									set( 'earn_birthday_points', v )
								}
							/>
						</div>
					</Section>

					<Upsell
						dismissKey="settings-cashback-pro"
						title={ __(
							'Cashback tiers',
							'thought-bulb-loyalty-rewards'
						) }
						text={ __(
							'With the Pro add-on, orders over an amount you choose earn a fixed store credit or points reward, for example $5 on orders over $40.',
							'thought-bulb-loyalty-rewards'
						) }
					/>
				</>
			) }

			{ show( 'referrals' ) && (
				<>
					<Section
						id="settings-referrals"
						title={ __(
							'Referrals',
							'thought-bulb-loyalty-rewards'
						) }
						description={ __(
							'Customers share a personal link. When a new customer’s first order through it reaches the earning status set under Earning points, both can get points.',
							'thought-bulb-loyalty-rewards'
						) }
						help="referrals"
					>
						<div className="tblr-fields">
							<ToggleControl
								__nextHasNoMarginBottom
								label={ __(
									'Turn on referrals',
									'thought-bulb-loyalty-rewards'
								) }
								checked={ on( 'referral_enabled' ) }
								onChange={ toggle( 'referral_enabled' ) }
							/>
						</div>
						<div className="tblr-fields tblr-fields--3">
							<NumberField
								label={ __(
									'Points for the customer who referred',
									'thought-bulb-loyalty-rewards'
								) }
								value={ values.referral_referrer_points }
								min={ 0 }
								max={ 1000000 }
								disabled={ ! on( 'referral_enabled' ) }
								onChange={ ( v ) =>
									set( 'referral_referrer_points', v )
								}
							/>
							<NumberField
								label={ __(
									'Points for the friend',
									'thought-bulb-loyalty-rewards'
								) }
								value={ values.referral_friend_points }
								min={ 0 }
								max={ 1000000 }
								disabled={ ! on( 'referral_enabled' ) }
								onChange={ ( v ) =>
									set( 'referral_friend_points', v )
								}
							/>
						</div>
						{ on( 'referral_enabled' ) && (
							<Preview>
								{ sprintf(
									/* translators: 1: points for the referrer, 2: points for the friend */
									__(
										'When a referred friend’s first order qualifies, the referrer gets %1$s and the friend gets %2$s.',
										'thought-bulb-loyalty-rewards'
									),
									pts( values.referral_referrer_points ),
									pts( values.referral_friend_points )
								) }
							</Preview>
						) }
					</Section>

					<SocialSettings values={ values } set={ set } pts={ pts } />
				</>
			) }

			{ show( 'redeeming' ) && (
				<>
					<Section
						id="settings-redemption"
						title={ __(
							'Spending rewards at checkout',
							'thought-bulb-loyalty-rewards'
						) }
						description={ __(
							'What customers can use to pay in the cart and at checkout.',
							'thought-bulb-loyalty-rewards'
						) }
						help="redemption"
					>
						<div className="tblr-fields">
							<ToggleControl
								__nextHasNoMarginBottom
								label={ __(
									'Customers can spend points for a discount',
									'thought-bulb-loyalty-rewards'
								) }
								checked={ on( 'redeem_points_enabled' ) }
								onChange={ toggle( 'redeem_points_enabled' ) }
							/>
						</div>
						<div className="tblr-fields tblr-fields--3">
							<NumberField
								label={ sprintf(
									/* translators: %s: one unit of money, e.g. $1.00 */
									__(
										'Points needed for %s off',
										'thought-bulb-loyalty-rewards'
									),
									money( 1 )
								) }
								value={ values.redeem_points_per_unit }
								min={ 1 }
								max={ 1000000 }
								disabled={ ! on( 'redeem_points_enabled' ) }
								onChange={ ( v ) =>
									set( 'redeem_points_per_unit', v )
								}
							/>
							<NumberField
								label={ __(
									'Minimum points to redeem',
									'thought-bulb-loyalty-rewards'
								) }
								help={ __(
									'0 means no minimum.',
									'thought-bulb-loyalty-rewards'
								) }
								value={ values.redeem_min_points }
								min={ 0 }
								max={ 100000000 }
								disabled={ ! on( 'redeem_points_enabled' ) }
								onChange={ ( v ) =>
									set( 'redeem_min_points', v )
								}
							/>
							<NumberField
								label={ __(
									'Maximum share of the order paid with points (%)',
									'thought-bulb-loyalty-rewards'
								) }
								help={ __(
									'Of the items total. 100 lets points cover the whole basket.',
									'thought-bulb-loyalty-rewards'
								) }
								value={ values.redeem_max_percent }
								min={ 1 }
								max={ 100 }
								disabled={ ! on( 'redeem_points_enabled' ) }
								onChange={ ( v ) =>
									set( 'redeem_max_percent', v )
								}
							/>
						</div>
						{ on( 'redeem_points_enabled' ) && (
							<Preview>
								{ sprintf(
									/* translators: 1: points, e.g. "100 points", 2: money, e.g. $1.00 */
									__(
										'%1$s = %2$s off.',
										'thought-bulb-loyalty-rewards'
									),
									pts( redeemRate ),
									money( 1 )
								) }{ ' ' }
								{ Number( values.redeem_min_points ) > 0 &&
									sprintf(
										/* translators: %s: points, e.g. "500 points" */
										__(
											'Customers need at least %s to start redeeming.',
											'thought-bulb-loyalty-rewards'
										),
										pts( values.redeem_min_points )
									) }{ ' ' }
								{ Number( values.redeem_max_percent ) < 100 &&
									sprintf(
										/* translators: %s: percentage */
										__(
											'Points can pay for up to %s%% of the items.',
											'thought-bulb-loyalty-rewards'
										),
										num( values.redeem_max_percent )
									) }{ ' ' }
								{ on( 'earn_enabled' ) &&
									backPercent > 0 &&
									sprintf(
										/* translators: %s: percentage, e.g. 1 */
										__(
											'With your earning rate, customers get about %s%% of what they spend back in rewards.',
											'thought-bulb-loyalty-rewards'
										),
										backPercent
											.toFixed( backPercent < 1 ? 2 : 1 )
											.replace( /\.0+$/, '' )
									) }
							</Preview>
						) }
						<div className="tblr-fields">
							<ToggleControl
								__nextHasNoMarginBottom
								label={ __(
									'Customers can pay with store credit',
									'thought-bulb-loyalty-rewards'
								) }
								checked={ on( 'redeem_credit_enabled' ) }
								onChange={ toggle( 'redeem_credit_enabled' ) }
							/>
							<ToggleControl
								__nextHasNoMarginBottom
								label={ __(
									'Customers can pay with gift cards',
									'thought-bulb-loyalty-rewards'
								) }
								help={ __(
									'Adds a gift card field to the cart and checkout.',
									'thought-bulb-loyalty-rewards'
								) }
								checked={ on( 'redeem_gift_cards_enabled' ) }
								onChange={ toggle(
									'redeem_gift_cards_enabled'
								) }
							/>
						</div>
					</Section>
				</>
			) }

			{ show( 'gift-cards' ) && (
				<>
					<Section
						id="settings-gift-cards"
						title={ __(
							'Gift cards',
							'thought-bulb-loyalty-rewards'
						) }
						description={ __(
							'How new gift card codes look, and whether they expire. Applies to cards sold in your store and cards you create by hand.',
							'thought-bulb-loyalty-rewards'
						) }
						help="selling-gift-cards"
					>
						<div className="tblr-fields tblr-fields--3">
							<TextControl
								__nextHasNoMarginBottom
								__next40pxDefaultSize
								label={ __(
									'Code prefix',
									'thought-bulb-loyalty-rewards'
								) }
								help={ __(
									'Optional. Letters and numbers, up to 10.',
									'thought-bulb-loyalty-rewards'
								) }
								value={ values.gift_card_prefix }
								maxLength={ 10 }
								onChange={ ( v ) =>
									set(
										'gift_card_prefix',
										v
											.replace( /[^A-Za-z0-9]/g, '' )
											.toUpperCase()
											.slice( 0, 10 )
									)
								}
							/>
							<NumberField
								label={ __(
									'Code length (without prefix)',
									'thought-bulb-loyalty-rewards'
								) }
								help={ __(
									'8 to 32 characters.',
									'thought-bulb-loyalty-rewards'
								) }
								value={ values.gift_card_length }
								min={ 8 }
								max={ 32 }
								onChange={ ( v ) =>
									set( 'gift_card_length', v )
								}
							/>
							<NumberField
								label={ __(
									'Expire after (days)',
									'thought-bulb-loyalty-rewards'
								) }
								help={ __(
									'0 means cards never expire.',
									'thought-bulb-loyalty-rewards'
								) }
								value={ values.gift_card_expiry_days }
								min={ 0 }
								max={ 3650 }
								onChange={ ( v ) =>
									set( 'gift_card_expiry_days', v )
								}
							/>
						</div>
						<Preview>
							{ sprintf(
								/* translators: %s: example gift card code */
								__(
									'New codes look like %s.',
									'thought-bulb-loyalty-rewards'
								),
								sampleCode(
									values.gift_card_prefix,
									values.gift_card_length
								)
							) }{ ' ' }
							{ expiryDays > 0
								? sprintf(
										/* translators: %s: number of days */
										__(
											'Cards expire %s days after they are issued.',
											'thought-bulb-loyalty-rewards'
										),
										num( expiryDays )
								  )
								: __(
										'Cards never expire.',
										'thought-bulb-loyalty-rewards'
								  ) }
						</Preview>
						{ expiryDays > 0 && (
							<Notice status="warning" isDismissible={ false }>
								{ __(
									'Gift card expiry dates are restricted or not allowed in some places (for example in several US states, and in some countries cards must stay valid for years). Check the rules where you sell before setting one.',
									'thought-bulb-loyalty-rewards'
								) }
							</Notice>
						) }
					</Section>
					<GiftCardSettings values={ values } set={ set } />
				</>
			) }

			{ show( 'account' ) && (
				<>
					<Section
						id="settings-labels"
						title={ __(
							'Program name for points',
							'thought-bulb-loyalty-rewards'
						) }
						description={ __(
							'What customers see, for example “star” and “stars”, or “coin” and “coins”.',
							'thought-bulb-loyalty-rewards'
						) }
					>
						<div className="tblr-fields tblr-fields--3">
							<TextControl
								__nextHasNoMarginBottom
								__next40pxDefaultSize
								label={ __(
									'Singular',
									'thought-bulb-loyalty-rewards'
								) }
								value={ values.points_label_singular }
								maxLength={ 30 }
								onChange={ ( v ) =>
									set( 'points_label_singular', v )
								}
							/>
							<TextControl
								__nextHasNoMarginBottom
								__next40pxDefaultSize
								label={ __(
									'Plural',
									'thought-bulb-loyalty-rewards'
								) }
								value={ values.points_label_plural }
								maxLength={ 30 }
								onChange={ ( v ) =>
									set( 'points_label_plural', v )
								}
							/>
						</div>
						<Preview>
							{ sprintf(
								/* translators: 1: e.g. "1 point", 2: e.g. "250 points" */
								__(
									'Customers see “%1$s” and “%2$s”.',
									'thought-bulb-loyalty-rewards'
								),
								pts( 1 ),
								pts( 250 )
							) }
						</Preview>
					</Section>

					<Section
						id="settings-account"
						title={ __(
							'Customer account page',
							'thought-bulb-loyalty-rewards'
						) }
						help="my-account"
					>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Show a Rewards page in My Account',
								'thought-bulb-loyalty-rewards'
							) }
							help={ __(
								'Customers see their points, store credit, gift cards, history and referral link.',
								'thought-bulb-loyalty-rewards'
							) }
							checked={ on( 'my_account_enabled' ) }
							onChange={ toggle( 'my_account_enabled' ) }
						/>
					</Section>
				</>
			) }

			{ show( 'launcher' ) && (
				<>
					<WidgetSettings values={ values } set={ set } pts={ pts } />
				</>
			) }

			{ show( 'advanced' ) && (
				<>
					<Section
						id="settings-data"
						title={ __( 'Data', 'thought-bulb-loyalty-rewards' ) }
					>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Delete all rewards data when the plugin is deleted',
								'thought-bulb-loyalty-rewards'
							) }
							help={ __(
								'Removes every balance, the history and all gift cards. Balances are value you owe customers, so leave this off unless you are sure.',
								'thought-bulb-loyalty-rewards'
							) }
							checked={ on( 'delete_on_uninstall' ) }
							onChange={ toggle( 'delete_on_uninstall' ) }
						/>
					</Section>
				</>
			) }

			<div className="tblr-savebar">
				{ notice && (
					<Notice
						status={ notice.status }
						onRemove={ () => setNotice( null ) }
					>
						{ notice.text }
					</Notice>
				) }
				<Button
					variant="primary"
					type="submit"
					isBusy={ busy }
					disabled={ busy || ! dirty }
					accessibleWhenDisabled
				>
					{ __( 'Save changes', 'thought-bulb-loyalty-rewards' ) }
				</Button>
				{ dirty && (
					<>
						<Button
							variant="tertiary"
							onClick={ () => setValues( saved ) }
						>
							{ __(
								'Discard changes',
								'thought-bulb-loyalty-rewards'
							) }
						</Button>
						<span className="tblr-muted">
							{ __(
								'You have unsaved changes.',
								'thought-bulb-loyalty-rewards'
							) }
						</span>
					</>
				) }
			</div>
		</form>
	);
}
