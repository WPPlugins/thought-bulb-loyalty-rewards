/**
 * Shared admin UI pieces built on @wordpress/components.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { useState, RawHTML } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	Modal,
} from '@wordpress/components';
import { info, external, close } from '@wordpress/icons';
import { applyFilters } from '@wordpress/hooks';
import { getHelpSection } from './help-content';

export const config = window.tblrAdmin || {};

/** Brand logo (the same badge as the wordpress.org plugin icon). */
export const brandIcon = (
	<img src={ config.logoUrl } width="28" height="28" alt="" />
);

/**
 * Navigate inside the app (hash router).
 *
 * @param {string} path Route, e.g. "help/migrate".
 */
export function go( path ) {
	window.location.hash = '#/' + path.replace( /^#?\/?/, '' );
}

/**
 * Navigation guard. A screen with unsaved changes sets `check( next, current )`
 * and returns false to stay put; the app shell asks it on every route change.
 */
export const navGuard = { check: null };

/**
 * Render guide text with a small tag whitelist.
 *
 * @param {Object} props
 * @param {string} props.text
 * @param {string} props.as
 */
export function Rich( { text, as = 'span' } ) {
	const safe = String( text )
		.replace(
			/<(?!\/?(strong|em|code|a)(\s+href="[^"<>]*")?\s*>)/g,
			'&lt;'
		)
		.replace( /<a href="(?!https?:|#|\/)[^"]*"/g, '<a href="#"' );
	const Tag = as;
	return (
		<Tag>
			<RawHTML>{ safe }</RawHTML>
		</Tag>
	);
}

/**
 * ⓘ button that opens a modal with a plain-language explanation and a link to the full guide.
 *
 * @param {Object} props
 * @param {string} props.section Help section id.
 * @param {string} props.label   Accessible label.
 */
export function InfoButton( { section, label } ) {
	const [ open, setOpen ] = useState( false );
	const data = getHelpSection( section );
	if ( ! data ) {
		return null;
	}
	return (
		<>
			<Button
				className="tblr-info-btn"
				icon={ info }
				label={
					label ||
					__( 'What does this do?', 'thought-bulb-loyalty-rewards' )
				}
				showTooltip
				size="small"
				onClick={ () => setOpen( true ) }
			/>
			{ open && (
				<Modal
					title={ data.title }
					onRequestClose={ () => setOpen( false ) }
					className="tblr-info-modal"
					size="medium"
				>
					<Rich as="p" text={ data.summary } />
					<div className="tblr-info-modal__foot">
						<Button
							variant="link"
							onClick={ () => {
								setOpen( false );
								go( 'help/' + section );
							} }
						>
							{ __(
								'Read the full guide',
								'thought-bulb-loyalty-rewards'
							) }{ ' ' }
							→
						</Button>
						<Button
							variant="primary"
							onClick={ () => setOpen( false ) }
						>
							{ __( 'Got it', 'thought-bulb-loyalty-rewards' ) }
						</Button>
					</div>
				</Modal>
			) }
		</>
	);
}

/**
 * Settings section card with title, ⓘ info and description.
 *
 * @param {Object}  props
 * @param {string}  props.title
 * @param {string}  props.description
 * @param {string}  props.help        Help section id.
 * @param {string}  props.id          Anchor id.
 * @param {boolean} props.pro         Show Pro badge.
 * @param {*}       props.children
 */
export function Section( { title, description, help, id, pro, children } ) {
	return (
		<Card className="tblr-section" id={ id } size="large">
			<CardHeader className="tblr-section__head">
				<div>
					<h2 className="tblr-section__title">
						{ title } { pro && <ProBadge /> }{ ' ' }
						{ help && (
							<InfoButton section={ help } label={ title } />
						) }
					</h2>
					{ description && (
						<p className="tblr-section__desc">{ description }</p>
					) }
				</div>
			</CardHeader>
			<CardBody className="tblr-section__body">{ children }</CardBody>
		</Card>
	);
}

export function ProBadge() {
	return <span className="tblr-pro-badge">PRO</span>;
}

/**
 * Whether the current user dismissed a notice or tip.
 *
 * @param {string} key
 */
export function isDismissed( key ) {
	return ( config.dismissed || [] ).includes( key );
}

/**
 * Subtle, dismissible note about a Pro add-on feature. Nothing in the free
 * plugin is locked; this only mentions what the add-on adds.
 *
 * @param {Object} props
 * @param {string} props.title
 * @param {string} props.text
 * @param {string} props.dismissKey Remembered per user once dismissed.
 */
export function Upsell( { title, text, dismissKey } ) {
	const [ hidden, setHidden ] = useState(
		() => !! dismissKey && isDismissed( dismissKey )
	);
	if ( hidden || config.isPro ) {
		return null;
	}
	const dismiss = () => {
		setHidden( true );
		config.dismissed = [ ...( config.dismissed || [] ), dismissKey ];
		apiFetch( {
			path: '/tblr/v1/admin/dismiss',
			method: 'POST',
			data: { key: dismissKey },
		} ).catch( () => {} );
	};
	return (
		<aside className="tblr-upsell" aria-label={ title }>
			<div>
				<strong>{ title }</strong> <ProBadge />
				<p>{ text }</p>
			</div>
			<Button
				variant="link"
				href={ config.upgradeUrl }
				target="_blank"
				icon={ external }
				iconSize={ 16 }
				iconPosition="right"
			>
				{ __( 'Learn more', 'thought-bulb-loyalty-rewards' ) }
				<span className="screen-reader-text">
					{ __(
						'(opens in a new tab)',
						'thought-bulb-loyalty-rewards'
					) }
				</span>
			</Button>
			{ dismissKey && (
				<Button
					icon={ close }
					size="small"
					label={ __( 'Dismiss', 'thought-bulb-loyalty-rewards' ) }
					onClick={ dismiss }
				/>
			) }
		</aside>
	);
}

/**
 * Big number tile.
 *
 * @param {Object} props
 * @param {string} props.label
 * @param {*}      props.value
 * @param {*}      props.icon
 * @param {string} props.note  Small line under the label.
 */
export function Stat( { label, value, icon, note } ) {
	return (
		<div className="tblr-stat">
			{ icon && <span className="tblr-stat__icon">{ icon }</span> }
			<span className="tblr-stat__value">{ value }</span>
			<span className="tblr-stat__label">{ label }</span>
			{ note && <span className="tblr-stat__note">{ note }</span> }
		</div>
	);
}

/**
 * Simple progress bar.
 *
 * @param {Object} props
 * @param {number} props.value 0..100, or null for indeterminate.
 */
export function Progress( { value } ) {
	const indeterminate = value === null || value === undefined;
	return (
		<div
			className={
				'tblr-progress' + ( indeterminate ? ' is-indeterminate' : '' )
			}
			role="progressbar"
			aria-valuemin="0"
			aria-valuemax="100"
			aria-valuenow={ indeterminate ? undefined : Math.round( value ) }
		>
			<span
				style={ {
					width: indeterminate ? '30%' : Math.min( 100, value ) + '%',
				} }
			/>
		</div>
	);
}

/**
 * Format a number with the store's separators.
 *
 * @param {number} value
 * @param {number} decimals
 */
function formatNumber( value, decimals ) {
	const price = config.price || {};
	const fixed = Math.abs( Number( value ) || 0 ).toFixed( decimals );
	const [ int, frac ] = fixed.split( '.' );
	const grouped = int.replace(
		/\B(?=(\d{3})+(?!\d))/g,
		price.thousandSep ?? ','
	);
	return frac ? grouped + ( price.decimalSep || '.' ) + frac : grouped;
}

/**
 * Format money like WooCommerce does (store currency, decimals, separators
 * and symbol position).
 *
 * @param {number} value
 */
export function money( value ) {
	const price = config.price || {};
	const decimals = Number.isInteger( price.decimals ) ? price.decimals : 2;
	const n = Number( value ) || 0;
	const amount = formatNumber( n, decimals );
	const symbol = config.symbol || '';
	let out;
	switch ( price.position ) {
		case 'right':
			out = amount + symbol;
			break;
		case 'left_space':
			out = symbol + '\u00a0' + amount;
			break;
		case 'right_space':
			out = amount + '\u00a0' + symbol;
			break;
		default:
			out = symbol + amount;
	}
	return ( n < 0 ? '−' : '' ) + out;
}

/**
 * "1 point" / "250 points" using the program's labels. Default labels use the
 * admin language's plural rules; custom labels use singular for exactly 1.
 *
 * @param {number} n
 * @param {Object} labels Optional {singular, plural, custom} (defaults to the saved labels).
 */
export function points( n, labels ) {
	const l = labels || config.labels || {};
	const value = Math.round( Number( n ) || 0 );
	if ( ! l.custom ) {
		return sprintf(
			/* translators: %s: number of points */
			_n(
				'%s point',
				'%s points',
				Math.abs( value ),
				'thought-bulb-loyalty-rewards'
			),
			num( value )
		);
	}
	return (
		num( value ) + ' ' + ( Math.abs( value ) === 1 ? l.singular : l.plural )
	);
}

/**
 * Format a whole number.
 *
 * @param {number} value
 */
export function num( value ) {
	const n = Math.round( Number( value ) || 0 );
	return ( n < 0 ? '−' : '' ) + formatNumber( n, 0 );
}

/**
 * Human-readable ledger reason.
 *
 * @param {string} reason
 * @param {string} kind   points|credit|gift_card
 * @param {number} amount Signed amount.
 */
export function reasonLabel( reason, kind, amount ) {
	const labels = {
		earn: __( 'Earned on an order', 'thought-bulb-loyalty-rewards' ),
		cashback: __( 'Cashback on an order', 'thought-bulb-loyalty-rewards' ),
		redeem:
			kind === 'gift_card'
				? __( 'Used at checkout', 'thought-bulb-loyalty-rewards' )
				: __( 'Spent at checkout', 'thought-bulb-loyalty-rewards' ),
		refund:
			amount > 0
				? __(
						'Given back (order refunded or cancelled)',
						'thought-bulb-loyalty-rewards'
				  )
				: __(
						'Removed (order refunded or cancelled)',
						'thought-bulb-loyalty-rewards'
				  ),
		restore: __(
			'Given back (order refunded or cancelled)',
			'thought-bulb-loyalty-rewards'
		),
		signup: __( 'Account sign-up bonus', 'thought-bulb-loyalty-rewards' ),
		review: __( 'Product review bonus', 'thought-bulb-loyalty-rewards' ),
		birthday: __( 'Birthday bonus', 'thought-bulb-loyalty-rewards' ),
		referral: __( 'Referral reward', 'thought-bulb-loyalty-rewards' ),
		social: __( 'Social media bonus', 'thought-bulb-loyalty-rewards' ),
		adjust: __( 'Manual adjustment', 'thought-bulb-loyalty-rewards' ),
		import: __( 'Imported balance', 'thought-bulb-loyalty-rewards' ),
		expire: __( 'Points expired', 'thought-bulb-loyalty-rewards' ),
		issue: __( 'Gift card issued', 'thought-bulb-loyalty-rewards' ),
		purchase: __( 'Gift card purchased', 'thought-bulb-loyalty-rewards' ),
	};
	return applyFilters(
		'tblr.admin.reasonLabel',
		labels[ reason ] || reason,
		reason,
		kind
	);
}

/**
 * Shown amount for a ledger row.
 *
 * @param {Object} row
 */
export function ledgerAmount( row ) {
	const sign = row.amount > 0 ? '+' : '';
	if ( row.kind === 'points' ) {
		return sign + num( row.amount );
	}
	return ( row.amount > 0 ? '+' : '' ) + money( row.amount );
}

/**
 * Previous / next pagination with a status line.
 *
 * @param {Object}   props
 * @param {number}   props.page
 * @param {number}   props.pages
 * @param {number}   props.total
 * @param {Function} props.onChange
 * @param {string}   props.label    Accessible name of the navigation.
 */
export function Pagination( { page, pages, total, onChange, label } ) {
	if ( ! total ) {
		return null;
	}
	return (
		<nav className="tblr-pagination" aria-label={ label }>
			<span className="tblr-muted">
				{ sprintf(
					/* translators: 1: current page, 2: number of pages, 3: number of items */
					_n(
						'Page %1$d of %2$d (%3$s item)',
						'Page %1$d of %2$d (%3$s items)',
						total,
						'thought-bulb-loyalty-rewards'
					),
					page,
					pages,
					num( total )
				) }
			</span>
			<Button
				variant="secondary"
				size="compact"
				disabled={ page <= 1 }
				accessibleWhenDisabled
				onClick={ () => onChange( page - 1 ) }
			>
				{ __( 'Previous', 'thought-bulb-loyalty-rewards' ) }
			</Button>
			<Button
				variant="secondary"
				size="compact"
				disabled={ page >= pages }
				accessibleWhenDisabled
				onClick={ () => onChange( page + 1 ) }
			>
				{ __( 'Next', 'thought-bulb-loyalty-rewards' ) }
			</Button>
		</nav>
	);
}

/**
 * Sortable column header (a real button inside the th, with aria-sort).
 *
 * @param {Object}   props
 * @param {string}   props.label
 * @param {string}   props.field
 * @param {Object}   props.sort      {orderby, order}
 * @param {Function} props.onSort
 * @param {string}   props.className
 */
export function SortHeader( { label, field, sort, onSort, className } ) {
	const active = sort.orderby === field;
	let ariaSort = 'none';
	if ( active ) {
		ariaSort = sort.order === 'asc' ? 'ascending' : 'descending';
	}
	let arrow = '';
	if ( active ) {
		arrow = sort.order === 'asc' ? ' ↑' : ' ↓';
	}
	return (
		<th scope="col" aria-sort={ ariaSort } className={ className }>
			<button
				type="button"
				className="tblr-sort"
				onClick={ () =>
					onSort( {
						orderby: field,
						order: active && sort.order === 'desc' ? 'asc' : 'desc',
					} )
				}
			>
				{ label }
				<span aria-hidden="true">{ arrow }</span>
			</button>
		</th>
	);
}

/**
 * Ledger history table.
 *
 * @param {Object}  props
 * @param {Array}   props.rows
 * @param {boolean} props.showKind Show the Points/Credit column.
 * @param {string}  props.caption  Visually hidden table caption.
 */
export function LedgerTable( { rows, showKind = true, caption } ) {
	if ( ! rows.length ) {
		return (
			<p className="tblr-muted">
				{ __( 'No history yet.', 'thought-bulb-loyalty-rewards' ) }
			</p>
		);
	}
	const kindLabel = {
		points: __( 'Points', 'thought-bulb-loyalty-rewards' ),
		credit: __( 'Store credit', 'thought-bulb-loyalty-rewards' ),
		gift_card: __( 'Gift card', 'thought-bulb-loyalty-rewards' ),
	};
	return (
		<div className="tblr-table-wrap">
			<table className="widefat striped tblr-table">
				{ caption && (
					<caption className="screen-reader-text">
						{ caption }
					</caption>
				) }
				<thead>
					<tr>
						<th scope="col">
							{ __( 'Date', 'thought-bulb-loyalty-rewards' ) }
						</th>
						{ showKind && (
							<th scope="col">
								{ __(
									'Balance',
									'thought-bulb-loyalty-rewards'
								) }
							</th>
						) }
						<th scope="col">
							{ __(
								'What happened',
								'thought-bulb-loyalty-rewards'
							) }
						</th>
						<th scope="col" className="tblr-num">
							{ __( 'Change', 'thought-bulb-loyalty-rewards' ) }
						</th>
						<th scope="col" className="tblr-num">
							{ __(
								'Balance after',
								'thought-bulb-loyalty-rewards'
							) }
						</th>
						<th scope="col">
							{ __( 'Order', 'thought-bulb-loyalty-rewards' ) }
						</th>
						<th scope="col">
							{ __( 'By', 'thought-bulb-loyalty-rewards' ) }
						</th>
					</tr>
				</thead>
				<tbody>
					{ rows.map( ( row ) => (
						<tr key={ row.id }>
							<td>
								{ row.date ? (
									<time dateTime={ row.date.iso }>
										{ row.date.display }
									</time>
								) : (
									'—'
								) }
							</td>
							{ showKind && (
								<td>{ kindLabel[ row.kind ] || row.kind }</td>
							) }
							<td>
								{ reasonLabel(
									row.reason,
									row.kind,
									row.amount
								) }
								{ row.note && (
									<span className="tblr-note-text">
										{ row.note }
									</span>
								) }
								{ row.expires && (
									<span className="tblr-note-text">
										{ sprintf(
											/* translators: %s: date */
											__(
												'Expires %s',
												'thought-bulb-loyalty-rewards'
											),
											row.expires.display
										) }
									</span>
								) }
							</td>
							<td
								className={
									'tblr-num ' +
									( row.amount < 0
										? 'is-negative'
										: 'is-positive' )
								}
							>
								{ ledgerAmount( row ) }
							</td>
							<td className="tblr-num">
								{ row.kind === 'points'
									? num( row.balance_after )
									: money( row.balance_after ) }
							</td>
							<td>
								{ row.order && row.order.url && (
									<a href={ row.order.url }>
										{ sprintf(
											/* translators: %s: order number */
											__(
												'Order #%s',
												'thought-bulb-loyalty-rewards'
											),
											row.order.number
										) }
									</a>
								) }
								{ row.order && ! row.order.url && (
									<span>
										{ sprintf(
											/* translators: %s: order number */
											__(
												'#%s (deleted)',
												'thought-bulb-loyalty-rewards'
											),
											row.order.number
										) }
									</span>
								) }
								{ ! row.order && '—' }
							</td>
							<td>
								{ row.by && row.by.url && (
									<a href={ row.by.url }>{ row.by.name }</a>
								) }
								{ row.by && ! row.by.url && row.by.name }
								{ ! row.by && (
									<span className="tblr-muted">
										{ __(
											'System',
											'thought-bulb-loyalty-rewards'
										) }
									</span>
								) }
							</td>
						</tr>
					) ) }
				</tbody>
			</table>
		</div>
	);
}

/**
 * Error message from an apiFetch rejection.
 *
 * @param {Object} e
 */
export function errorMessage( e ) {
	return (
		( e && e.message ) ||
		__(
			'Something went wrong. Please try again.',
			'thought-bulb-loyalty-rewards'
		)
	);
}
