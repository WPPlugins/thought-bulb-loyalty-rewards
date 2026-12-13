/**
 * Dashboard: setup checklist, the period's results (with a daily trend),
 * what the program owes customers, top customers and the latest activity.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { Button, Notice, Spinner } from '@wordpress/components';
import { check } from '@wordpress/icons';
import {
	Section,
	Stat,
	Upsell,
	Pagination,
	errorMessage,
	isDismissed,
	money,
	num,
	go,
	reasonLabel,
	ledgerAmount,
	config,
} from '../components';
import TrendChart from './TrendChart';
import EmailOptIn from '../EmailOptIn';

const RANGES = () => [
	{ value: '7', label: __( '7 days', 'thought-bulb-loyalty-rewards' ) },
	{ value: '30', label: __( '30 days', 'thought-bulb-loyalty-rewards' ) },
	{ value: '90', label: __( '90 days', 'thought-bulb-loyalty-rewards' ) },
	{
		value: '365',
		label: __( '12 months', 'thought-bulb-loyalty-rewards' ),
	},
];

/**
 * Getting-started steps, each with where to do it.
 *
 * @param {Object} props
 * @param {Object} props.setup Step id => done.
 */
function SetupChecklist( { setup } ) {
	const [ hidden, setHidden ] = useState( () => isDismissed( 'setup' ) );
	const steps = [
		{
			id: 'earning',
			title: __(
				'Choose how customers earn and spend points',
				'thought-bulb-loyalty-rewards'
			),
			to: 'settings/earning',
		},
		{
			id: 'bonus',
			title: __(
				'Add bonus ways to earn: sign-up, reviews, birthdays, referrals or social',
				'thought-bulb-loyalty-rewards'
			),
			to: 'settings/referrals',
		},
		{
			id: 'launcher',
			title: __(
				'Show rewards on your store with the launcher or My Account page',
				'thought-bulb-loyalty-rewards'
			),
			to: 'settings/launcher',
		},
		{
			id: 'import',
			title: __(
				'Bring over balances from your old rewards app (optional)',
				'thought-bulb-loyalty-rewards'
			),
			to: 'import',
		},
		{
			id: 'email',
			title: __(
				'Turn on the “points earned” email',
				'thought-bulb-loyalty-rewards'
			),
			to: 'settings/emails',
		},
	];
	const done = steps.filter( ( s ) => setup && setup[ s.id ] ).length;
	if ( hidden || ! setup || done === steps.length ) {
		return null;
	}
	const dismiss = () => {
		setHidden( true );
		config.dismissed = [ ...( config.dismissed || [] ), 'setup' ];
		apiFetch( {
			path: '/tblr/v1/admin/dismiss',
			method: 'POST',
			data: { key: 'setup' },
		} ).catch( () => {} );
	};
	return (
		<Section
			title={ __( 'Get started', 'thought-bulb-loyalty-rewards' ) }
			description={ sprintf(
				/* translators: 1: steps done, 2: total steps */
				__( '%1$d of %2$d done', 'thought-bulb-loyalty-rewards' ),
				done,
				steps.length
			) }
		>
			<div
				className="tblr-progress tblr-setup__bar"
				role="progressbar"
				aria-valuemin={ 0 }
				aria-valuemax={ steps.length }
				aria-valuenow={ done }
				aria-label={ __(
					'Setup progress',
					'thought-bulb-loyalty-rewards'
				) }
			>
				<span
					style={ { width: ( done / steps.length ) * 100 + '%' } }
				/>
			</div>
			<ol className="tblr-setup">
				{ steps.map( ( s ) => {
					const ok = !! setup[ s.id ];
					return (
						<li
							key={ s.id }
							className={
								'tblr-setup__step' + ( ok ? ' is-done' : '' )
							}
						>
							<span
								className="tblr-setup__mark"
								aria-hidden="true"
							>
								{ ok && check }
							</span>
							<span className="tblr-setup__title">
								{ s.title }
								{ ok && (
									<span className="screen-reader-text">
										{ __(
											'(done)',
											'thought-bulb-loyalty-rewards'
										) }
									</span>
								) }
							</span>
							{ ! ok && (
								<Button
									variant="secondary"
									size="compact"
									onClick={ () => go( s.to ) }
								>
									{ __(
										'Set up',
										'thought-bulb-loyalty-rewards'
									) }
								</Button>
							) }
						</li>
					);
				} ) }
			</ol>
			<Button variant="link" onClick={ dismiss }>
				{ __( 'Hide this checklist', 'thought-bulb-loyalty-rewards' ) }
			</Button>
		</Section>
	);
}

/**
 * One-time question (free plugin only): show the small "Powered by" line in
 * the rewards panel? Either answer is kept; the Settings switch changes it
 * later. Nothing is shown on the store unless the owner says yes
 * (wordpress.org guideline 10).
 */
function CreditAsk() {
	const [ state, setState ] = useState( () =>
		config.isPro || config.credit || isDismissed( 'credit-ask' )
			? 'hidden'
			: 'ask'
	);
	if ( 'hidden' === state ) {
		return null;
	}
	const answer = ( yes ) => {
		setState( yes ? 'yes' : 'hidden' );
		config.dismissed = [ ...( config.dismissed || [] ), 'credit-ask' ];
		apiFetch( {
			path: '/tblr/v1/admin/dismiss',
			method: 'POST',
			data: { key: 'credit-ask' },
		} ).catch( () => {} );
		if ( yes ) {
			config.credit = true;
			apiFetch( {
				path: '/tblr/v1/admin/settings',
				method: 'POST',
				data: { widget_credit: 'yes' },
			} ).catch( () => setState( 'ask' ) );
		}
	};
	return (
		<div className="tblr-upsell tblr-credit-ask">
			<div>
				{ 'yes' === state ? (
					<strong>
						{ __(
							'Thank you! The line now shows at the bottom of your rewards panel. You can turn it off under Settings → Rewards launcher.',
							'thought-bulb-loyalty-rewards'
						) }
					</strong>
				) : (
					<>
						<strong>
							{ __(
								'Support this free plugin?',
								'thought-bulb-loyalty-rewards'
							) }
						</strong>
						<p>
							{ __(
								'Show a small “Powered by Thought Bulb” line at the bottom of the rewards panel on your store. It is muted and easy to miss, and you can turn it off at any time.',
								'thought-bulb-loyalty-rewards'
							) }
						</p>
					</>
				) }
			</div>
			{ 'ask' === state && (
				<div className="tblr-credit-ask__actions">
					<Button
						variant="primary"
						size="compact"
						onClick={ () => answer( true ) }
					>
						{ __( 'Yes, show it', 'thought-bulb-loyalty-rewards' ) }
					</Button>
					<Button
						variant="tertiary"
						size="compact"
						onClick={ () => answer( false ) }
					>
						{ __( 'No thanks', 'thought-bulb-loyalty-rewards' ) }
					</Button>
				</div>
			) }
		</div>
	);
}

/**
 * Top customers by points earned in the period.
 *
 * @param {Object} props
 * @param {Array}  props.rows
 */
function TopCustomers( { rows } ) {
	if ( ! rows.length ) {
		return (
			<p className="tblr-muted">
				{ __(
					'No points earned in this period yet.',
					'thought-bulb-loyalty-rewards'
				) }
			</p>
		);
	}
	return (
		<ol className="tblr-rank">
			{ rows.map( ( c, i ) => (
				<li key={ c.id }>
					<span className="tblr-rank__n" aria-hidden="true">
						{ i + 1 }
					</span>
					<span className="tblr-rank__who">
						<a href={ '#/customers/' + c.id }>
							{ c.name || c.email }
						</a>
						<span className="tblr-sub">
							{ sprintf(
								/* translators: %s: points balance */
								__(
									'Balance %s',
									'thought-bulb-loyalty-rewards'
								),
								num( c.points )
							) }
						</span>
					</span>
					<span className="tblr-rank__value">
						{ '+' + num( c.earned ) }
					</span>
				</li>
			) ) }
		</ol>
	);
}

/**
 * Latest history across all customers.
 */
function RecentActivity() {
	const [ page, setPage ] = useState( 1 );
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( '' );
	useEffect( () => {
		apiFetch( {
			path: '/tblr/v1/admin/activity?per_page=8&page=' + page,
		} )
			.then( setData )
			.catch( ( e ) => setError( errorMessage( e ) ) );
	}, [ page ] );
	if ( error ) {
		return <p className="tblr-muted">{ error }</p>;
	}
	if ( ! data ) {
		return <Spinner />;
	}
	if ( ! data.items.length ) {
		return (
			<p className="tblr-muted">
				{ __(
					'Nothing has happened yet. Points earned, rewards spent and manual changes show up here.',
					'thought-bulb-loyalty-rewards'
				) }
			</p>
		);
	}
	return (
		<>
			<ul className="tblr-feed">
				{ data.items.map( ( row ) => (
					<li key={ row.id } className="tblr-feed__item">
						<span
							className={
								'tblr-feed__amount ' +
								( row.amount < 0
									? 'is-negative'
									: 'is-positive' )
							}
						>
							{ ledgerAmount( row ) }
							{ row.kind === 'points' && (
								<span className="tblr-feed__unit">
									{ __(
										'pts',
										'thought-bulb-loyalty-rewards'
									) }
								</span>
							) }
						</span>
						<span className="tblr-feed__body">
							<a href={ '#/customers/' + row.customer.id }>
								{ row.customer.name || row.customer.email }
							</a>
							<span className="tblr-sub">
								{ reasonLabel(
									row.reason,
									row.kind,
									row.amount
								) }
								{ row.order &&
									' · ' +
										sprintf(
											/* translators: %s: order number */
											__(
												'Order #%s',
												'thought-bulb-loyalty-rewards'
											),
											row.order.number
										) }
								{ row.note && ' · ' + row.note }
							</span>
						</span>
						{ row.date && (
							<time
								className="tblr-feed__time"
								dateTime={ row.date.iso }
							>
								{ row.date.display }
							</time>
						) }
					</li>
				) ) }
			</ul>
			<Pagination
				page={ page }
				pages={ data.pages }
				total={ data.total }
				onChange={ setPage }
				label={ __(
					'Recent activity pages',
					'thought-bulb-loyalty-rewards'
				) }
			/>
		</>
	);
}

export default function Dashboard() {
	const [ days, setDays ] = useState( '30' );
	const [ stats, setStats ] = useState( null );
	const [ loading, setLoading ] = useState( true );
	const [ error, setError ] = useState( '' );

	// The period shown with the numbers: it only changes once they arrive.
	const [ shown, setShown ] = useState( '30' );

	useEffect( () => {
		// Ignore answers for a period that is no longer selected.
		let current = true;
		setLoading( true );
		setError( '' );
		apiFetch( { path: '/tblr/v1/admin/stats?days=' + days } )
			.then( ( res ) => {
				if ( current ) {
					setStats( res );
					setShown( days );
				}
			} )
			.catch( ( e ) => current && setError( errorMessage( e ) ) )
			.finally( () => current && setLoading( false ) );
		return () => {
			current = false;
		};
	}, [ days ] );

	if ( error && ! stats ) {
		return (
			<Notice status="error" isDismissible={ false }>
				{ error }
			</Notice>
		);
	}
	if ( ! stats ) {
		return <Spinner />;
	}
	const totals = stats.totals;
	const activity = stats.activity || {};
	const revenue = activity.revenue || {};
	const reasons = Object.keys( activity.by_reason || {} );
	const used =
		( activity.credit_redeemed || 0 ) +
		( activity.gift_card_redeemed || 0 );
	const rangeLabel = (
		RANGES().find( ( r ) => r.value === shown ) || RANGES()[ 1 ]
	).label;

	return (
		<div className="tblr-dashboard">
			<div className="tblr-page-head">
				<div>
					<h1>
						{ __( 'Dashboard', 'thought-bulb-loyalty-rewards' ) }
					</h1>
					<p className="tblr-muted">
						{ __(
							'How your rewards program is doing, and what it owes customers.',
							'thought-bulb-loyalty-rewards'
						) }
					</p>
				</div>
				<div
					className="tblr-segmented"
					role="group"
					aria-label={ __(
						'Period',
						'thought-bulb-loyalty-rewards'
					) }
				>
					{ RANGES().map( ( r ) => (
						<Button
							key={ r.value }
							size="compact"
							variant={
								r.value === days ? 'primary' : 'tertiary'
							}
							aria-pressed={ r.value === days }
							onClick={ () => setDays( r.value ) }
						>
							{ r.label }
						</Button>
					) ) }
				</div>
			</div>

			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ sprintf(
						/* translators: 1: error message, 2: period shown, e.g. "30 days" */
						__(
							'%1$s Still showing the last %2$s.',
							'thought-bulb-loyalty-rewards'
						),
						error,
						rangeLabel
					) }
				</Notice>
			) }

			<SetupChecklist setup={ stats.setup } />
			<CreditAsk />

			<div
				className={ 'tblr-kpis' + ( loading ? ' is-loading' : '' ) }
				aria-busy={ loading }
			>
				<Stat
					label={ __(
						'Revenue from rewards orders',
						'thought-bulb-loyalty-rewards'
					) }
					value={ money( revenue.total || 0 ) }
					note={ sprintf(
						/* translators: %s: number of orders */
						_n(
							'%s order earned or used rewards',
							'%s orders earned or used rewards',
							revenue.orders || 0,
							'thought-bulb-loyalty-rewards'
						),
						num( revenue.orders || 0 )
					) }
				/>
				<Stat
					label={ __(
						'Revenue from orders using rewards',
						'thought-bulb-loyalty-rewards'
					) }
					value={ money( revenue.redeem_total || 0 ) }
					note={ sprintf(
						/* translators: %s: number of orders */
						_n(
							'%s order',
							'%s orders',
							revenue.redeem_orders || 0,
							'thought-bulb-loyalty-rewards'
						),
						num( revenue.redeem_orders || 0 )
					) }
				/>
				<Stat
					label={ __(
						'Points earned',
						'thought-bulb-loyalty-rewards'
					) }
					value={ num( activity.points_earned || 0 ) }
					note={ sprintf(
						/* translators: %s: number of points */
						__( '%s redeemed', 'thought-bulb-loyalty-rewards' ),
						num( activity.points_redeemed || 0 )
					) }
				/>
				<Stat
					label={ __(
						'Store credit & gift cards used',
						'thought-bulb-loyalty-rewards'
					) }
					value={ money( used ) }
					note={ sprintf(
						/* translators: %s: money value */
						__(
							'%s gift card value issued',
							'thought-bulb-loyalty-rewards'
						),
						money( activity.gift_cards_issued || 0 )
					) }
				/>
			</div>

			<Section
				title={ __(
					'Points earned and redeemed',
					'thought-bulb-loyalty-rewards'
				) }
				description={ sprintf(
					/* translators: %s: period, e.g. "30 days" */
					__(
						'Per day, last %s. Imports and manual changes are not counted as earned.',
						'thought-bulb-loyalty-rewards'
					),
					rangeLabel
				) }
			>
				<TrendChart series={ activity.series || [] } />
				{ reasons.length > 0 && (
					<p className="tblr-muted">
						{ __(
							'Points earned by type:',
							'thought-bulb-loyalty-rewards'
						) }{ ' ' }
						{ reasons
							.map( ( r ) =>
								sprintf(
									/* translators: 1: reason, e.g. "Birthday bonus", 2: number of points */
									__(
										'%1$s: %2$s',
										'thought-bulb-loyalty-rewards'
									),
									reasonLabel( r, 'points', 1 ),
									num( activity.by_reason[ r ] )
								)
							)
							.join( ' · ' ) }
					</p>
				) }
			</Section>

			<div className="tblr-grid-2">
				<Section
					title={ __(
						'What you owe customers',
						'thought-bulb-loyalty-rewards'
					) }
					description={ __(
						'Outstanding balances today. Store credit and gift cards are money your customers can spend.',
						'thought-bulb-loyalty-rewards'
					) }
				>
					<dl className="tblr-owe">
						<div>
							<dt>
								{ __(
									'Points outstanding',
									'thought-bulb-loyalty-rewards'
								) }
							</dt>
							<dd>{ num( totals.points_out ) }</dd>
						</div>
						<div>
							<dt>
								{ __(
									'Store credit',
									'thought-bulb-loyalty-rewards'
								) }
							</dt>
							<dd>{ money( totals.credit_out ) }</dd>
						</div>
						<div>
							<dt>
								{ sprintf(
									/* translators: %s: number of active gift cards */
									_n(
										'Gift card balance (%s card)',
										'Gift card balance (%s cards)',
										totals.gift_cards_active,
										'thought-bulb-loyalty-rewards'
									),
									num( totals.gift_cards_active )
								) }
							</dt>
							<dd>{ money( totals.gift_card_balance ) }</dd>
						</div>
						<div>
							<dt>
								{ __(
									'Members',
									'thought-bulb-loyalty-rewards'
								) }
							</dt>
							<dd>
								{ num( totals.accounts ) }
								{ totals.pending_accounts > 0 && (
									<span className="tblr-sub">
										{ sprintf(
											/* translators: %s: number of customers */
											__(
												'%s waiting to sign up',
												'thought-bulb-loyalty-rewards'
											),
											num( totals.pending_accounts )
										) }
									</span>
								) }
							</dd>
						</div>
					</dl>
				</Section>
				<Section
					title={ __(
						'Top customers',
						'thought-bulb-loyalty-rewards'
					) }
					description={ sprintf(
						/* translators: %s: period, e.g. "30 days" */
						__(
							'Most points earned, last %s.',
							'thought-bulb-loyalty-rewards'
						),
						rangeLabel
					) }
				>
					<TopCustomers rows={ activity.top_customers || [] } />
				</Section>
			</div>

			<Section
				title={ __(
					'Recent activity',
					'thought-bulb-loyalty-rewards'
				) }
			>
				<RecentActivity />
			</Section>

			<Upsell
				dismissKey="dashboard-pro"
				title={ __(
					'VIP tiers and points expiry',
					'thought-bulb-loyalty-rewards'
				) }
				text={ __(
					'The Pro add-on can reward your best customers with automatic VIP tiers (discounts, free shipping, points multipliers) and bring lapsed customers back with points-expiry reminders.',
					'thought-bulb-loyalty-rewards'
				) }
			/>
			<EmailOptIn />
		</div>
	);
}
