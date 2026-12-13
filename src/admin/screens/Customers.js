/**
 * Customers: rewards accounts list, detail with history, manual adjustments.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useCallback, useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import {
	Button,
	Notice,
	SearchControl,
	SelectControl,
	Spinner,
	TextControl,
} from '@wordpress/components';
import { download } from '@wordpress/icons';
import {
	LedgerTable,
	Pagination,
	Section,
	SortHeader,
	Stat,
	config,
	errorMessage,
	go,
	money,
	num,
	points as pointsText,
} from '../components';

/**
 * Debounced value.
 *
 * @param {*}      value
 * @param {number} delay
 */
export function useDebounced( value, delay = 300 ) {
	const [ out, setOut ] = useState( value );
	useEffect( () => {
		const t = setTimeout( () => setOut( value ), delay );
		return () => clearTimeout( t );
	}, [ value, delay ] );
	return out;
}

function CustomerList() {
	const [ search, setSearch ] = useState( '' );
	const term = useDebounced( search );
	const [ sort, setSort ] = useState( {
		orderby: 'activity',
		order: 'desc',
	} );
	const [ page, setPage ] = useState( 1 );
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ loading, setLoading ] = useState( true );

	useEffect( () => setPage( 1 ), [ term, sort ] );

	useEffect( () => {
		setLoading( true );
		apiFetch( {
			path: addQueryArgs( '/tblr/v1/admin/customers', {
				search: term,
				orderby: sort.orderby,
				order: sort.order,
				page,
				per_page: 20,
			} ),
		} )
			.then( ( res ) => {
				setData( res );
				setError( '' );
			} )
			.catch( ( e ) => setError( errorMessage( e ) ) )
			.finally( () => setLoading( false ) );
	}, [ term, sort, page ] );

	return (
		<Section
			title={ __( 'Customers', 'thought-bulb-loyalty-rewards' ) }
			description={ __(
				'Everyone with a rewards balance, including imported customers who have not created an account yet (“Waiting to sign up”).',
				'thought-bulb-loyalty-rewards'
			) }
			help="customers"
		>
			<div className="tblr-toolbar">
				<SearchControl
					__nextHasNoMarginBottom
					label={ __(
						'Search customers',
						'thought-bulb-loyalty-rewards'
					) }
					placeholder={ __(
						'Search by email, name or tier',
						'thought-bulb-loyalty-rewards'
					) }
					value={ search }
					onChange={ setSearch }
				/>
				<Button
					variant="secondary"
					icon={ download }
					href={ config.exportUrl }
				>
					{ __(
						'Export balances (CSV)',
						'thought-bulb-loyalty-rewards'
					) }
				</Button>
			</div>
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			{ ! data && ! error && <Spinner /> }
			{ data && (
				<div className="tblr-table-wrap" aria-busy={ loading }>
					<table className="widefat striped tblr-table">
						<caption className="screen-reader-text">
							{ __(
								'Rewards customers',
								'thought-bulb-loyalty-rewards'
							) }
						</caption>
						<thead>
							<tr>
								<SortHeader
									label={ __(
										'Customer',
										'thought-bulb-loyalty-rewards'
									) }
									field="email"
									sort={ sort }
									onSort={ setSort }
								/>
								<th scope="col">
									{ __(
										'Account',
										'thought-bulb-loyalty-rewards'
									) }
								</th>
								<SortHeader
									label={ __(
										'Points',
										'thought-bulb-loyalty-rewards'
									) }
									field="points"
									sort={ sort }
									onSort={ setSort }
									className="tblr-num"
								/>
								<SortHeader
									label={ __(
										'Store credit',
										'thought-bulb-loyalty-rewards'
									) }
									field="credit"
									sort={ sort }
									onSort={ setSort }
									className="tblr-num"
								/>
								<th scope="col">
									{ __(
										'Tier',
										'thought-bulb-loyalty-rewards'
									) }
								</th>
								<SortHeader
									label={ __(
										'Last activity',
										'thought-bulb-loyalty-rewards'
									) }
									field="activity"
									sort={ sort }
									onSort={ setSort }
								/>
							</tr>
						</thead>
						<tbody>
							{ data.items.length === 0 && (
								<tr>
									<td colSpan="6">
										{ term
											? __(
													'No customers match your search.',
													'thought-bulb-loyalty-rewards'
											  )
											: __(
													'No rewards customers yet. They appear here when they earn points or when you import balances.',
													'thought-bulb-loyalty-rewards'
											  ) }
									</td>
								</tr>
							) }
							{ data.items.map( ( c ) => (
								<tr key={ c.id }>
									<td>
										<a
											href={ '#/customers/' + c.id }
											className="tblr-row-link"
										>
											{ c.name || c.email }
										</a>
										{ c.name && (
											<span className="tblr-sub">
												{ c.email }
											</span>
										) }
									</td>
									<td>
										{ c.user ? (
											<span>{ c.user.name }</span>
										) : (
											<span className="tblr-pill is-pending">
												{ __(
													'Waiting to sign up',
													'thought-bulb-loyalty-rewards'
												) }
											</span>
										) }
									</td>
									<td className="tblr-num">
										{ num( c.points ) }
									</td>
									<td className="tblr-num">
										{ money( c.credit ) }
									</td>
									<td>{ c.tier || '—' }</td>
									<td>
										{ c.last_activity ? (
											<time
												dateTime={ c.last_activity.iso }
											>
												{ c.last_activity.display }
											</time>
										) : (
											'—'
										) }
									</td>
								</tr>
							) ) }
						</tbody>
					</table>
					<Pagination
						page={ page }
						pages={ data.pages }
						total={ data.total }
						onChange={ setPage }
						label={ __(
							'Customers pages',
							'thought-bulb-loyalty-rewards'
						) }
					/>
				</div>
			) }
		</Section>
	);
}

/**
 * Manual adjustment form.
 *
 * @param {Object}   props
 * @param {Object}   props.account
 * @param {Function} props.onDone
 */
function AdjustForm( { account, onDone } ) {
	const [ kind, setKind ] = useState( 'points' );
	const [ amount, setAmount ] = useState( '' );
	const [ note, setNote ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ notice, setNotice ] = useState( null );

	const value = Number( amount ) || 0;
	const current = kind === 'points' ? account.points : account.credit;
	const after = current + value;
	const fmt = ( n ) => ( kind === 'points' ? pointsText( n ) : money( n ) );

	const submit = ( e ) => {
		e.preventDefault();
		if ( ! value ) {
			setNotice( {
				status: 'error',
				text: __(
					'Enter an amount to add, or a negative amount to remove.',
					'thought-bulb-loyalty-rewards'
				),
			} );
			return;
		}
		if ( ! note.trim() ) {
			setNotice( {
				status: 'error',
				text: __(
					'Add a note explaining the change. It is saved in the history.',
					'thought-bulb-loyalty-rewards'
				),
			} );
			return;
		}
		setBusy( true );
		setNotice( null );
		apiFetch( {
			path: '/tblr/v1/admin/customers/' + account.id + '/adjust',
			method: 'POST',
			data: { kind, amount: value, note },
		} )
			.then( ( res ) => {
				setAmount( '' );
				setNote( '' );
				setNotice( {
					status: 'success',
					text: sprintf(
						/* translators: %s: new balance */
						__(
							'Saved. New balance: %s.',
							'thought-bulb-loyalty-rewards'
						),
						kind === 'points'
							? pointsText( res.points )
							: money( res.credit )
					),
				} );
				onDone( res );
			} )
			.catch( ( err ) =>
				setNotice( { status: 'error', text: errorMessage( err ) } )
			)
			.finally( () => setBusy( false ) );
	};

	return (
		<form className="tblr-adjust" onSubmit={ submit }>
			<div className="tblr-fields tblr-fields--3">
				<SelectControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __( 'Balance', 'thought-bulb-loyalty-rewards' ) }
					value={ kind }
					options={ [
						{
							value: 'points',
							label: __(
								'Points',
								'thought-bulb-loyalty-rewards'
							),
						},
						{
							value: 'credit',
							label: __(
								'Store credit',
								'thought-bulb-loyalty-rewards'
							),
						},
					] }
					onChange={ setKind }
				/>
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					type="number"
					step={ kind === 'points' ? 1 : 0.01 }
					label={ __(
						'Amount to add (negative to remove)',
						'thought-bulb-loyalty-rewards'
					) }
					value={ amount }
					onChange={ setAmount }
				/>
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __(
						'Note (required)',
						'thought-bulb-loyalty-rewards'
					) }
					help={ __(
						'For example: “Goodwill for late delivery”.',
						'thought-bulb-loyalty-rewards'
					) }
					value={ note }
					maxLength={ 255 }
					required
					onChange={ setNote }
				/>
			</div>
			{ value !== 0 && (
				<p
					className={
						'tblr-preview' + ( after < 0 ? ' is-error' : '' )
					}
				>
					{ after < 0
						? __(
								'A balance cannot go below zero.',
								'thought-bulb-loyalty-rewards'
						  )
						: sprintf(
								/* translators: 1: current balance, 2: balance after the change */
								__(
									'Balance goes from %1$s to %2$s.',
									'thought-bulb-loyalty-rewards'
								),
								fmt( current ),
								fmt( after )
						  ) }
				</p>
			) }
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
				disabled={ busy || after < 0 }
				accessibleWhenDisabled
			>
				{ __( 'Save adjustment', 'thought-bulb-loyalty-rewards' ) }
			</Button>
		</form>
	);
}

/**
 * One customer.
 *
 * @param {Object} props
 * @param {string} props.id
 */
function CustomerDetail( { id } ) {
	const [ account, setAccount ] = useState( null );
	const [ ledger, setLedger ] = useState( null );
	const [ kind, setKind ] = useState( '' );
	const [ page, setPage ] = useState( 1 );
	const [ error, setError ] = useState( '' );
	const [ version, setVersion ] = useState( 0 );

	useEffect( () => {
		apiFetch( { path: '/tblr/v1/admin/customers/' + id } )
			.then( setAccount )
			.catch( ( e ) => setError( errorMessage( e ) ) );
	}, [ id ] );

	const loadLedger = useCallback( () => {
		apiFetch( {
			path: addQueryArgs( '/tblr/v1/admin/customers/' + id + '/ledger', {
				page,
				kind,
				per_page: 20,
			} ),
		} )
			.then( setLedger )
			.catch( ( e ) => setError( errorMessage( e ) ) );
	}, [ id, page, kind ] );

	useEffect( loadLedger, [ loadLedger, version ] );
	useEffect( () => setPage( 1 ), [ kind ] );

	if ( error ) {
		return (
			<>
				<Button variant="link" onClick={ () => go( 'customers' ) }>
					← { __( 'All customers', 'thought-bulb-loyalty-rewards' ) }
				</Button>
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			</>
		);
	}
	if ( ! account ) {
		return <Spinner />;
	}

	return (
		<>
			<Button
				variant="link"
				className="tblr-back"
				onClick={ () => go( 'customers' ) }
			>
				← { __( 'All customers', 'thought-bulb-loyalty-rewards' ) }
			</Button>
			<Section
				title={ account.name || account.email }
				description={ account.name ? account.email : undefined }
			>
				<div className="tblr-stats">
					<Stat
						label={ __( 'Points', 'thought-bulb-loyalty-rewards' ) }
						value={ num( account.points ) }
					/>
					<Stat
						label={ __(
							'Store credit',
							'thought-bulb-loyalty-rewards'
						) }
						value={ money( account.credit ) }
					/>
					<Stat
						label={ __(
							'Points earned all time',
							'thought-bulb-loyalty-rewards'
						) }
						value={ num( account.points_lifetime ) }
					/>
					<Stat
						label={ __( 'Tier', 'thought-bulb-loyalty-rewards' ) }
						value={ account.tier || '—' }
					/>
				</div>
				<dl className="tblr-facts">
					<dt>
						{ __(
							'WordPress account',
							'thought-bulb-loyalty-rewards'
						) }
					</dt>
					<dd>
						{ account.user && account.user.url && (
							<a href={ account.user.url }>
								{ account.user.name }
							</a>
						) }
						{ account.user &&
							! account.user.url &&
							account.user.name }
						{ ! account.user &&
							__(
								'Waiting to sign up. The balance is linked automatically when they register or log in with this email.',
								'thought-bulb-loyalty-rewards'
							) }
					</dd>
					{ account.birthday && (
						<>
							<dt>
								{ __(
									'Birthday',
									'thought-bulb-loyalty-rewards'
								) }
							</dt>
							<dd>{ account.birthday }</dd>
						</>
					) }
					{ account.referral_code && (
						<>
							<dt>
								{ __(
									'Referral code',
									'thought-bulb-loyalty-rewards'
								) }
							</dt>
							<dd>
								<code>{ account.referral_code }</code>
							</dd>
						</>
					) }
					{ account.referred_by_email && (
						<>
							<dt>
								{ __(
									'Referred by',
									'thought-bulb-loyalty-rewards'
								) }
							</dt>
							<dd>{ account.referred_by_email }</dd>
						</>
					) }
					<dt>
						{ __( 'Member since', 'thought-bulb-loyalty-rewards' ) }
					</dt>
					<dd>{ account.created ? account.created.display : '—' }</dd>
					{ account.gift_cards.length > 0 && (
						<>
							<dt>
								{ __(
									'Gift cards',
									'thought-bulb-loyalty-rewards'
								) }
							</dt>
							<dd>
								<ul className="tblr-inline-list">
									{ account.gift_cards.map( ( g ) => (
										<li key={ g.id }>
											<a href={ '#/gift-cards/' + g.id }>
												<code>{ g.code }</code>
											</a>{ ' ' }
											{ money( g.balance ) }
										</li>
									) ) }
								</ul>
							</dd>
						</>
					) }
				</dl>
			</Section>

			<Section
				title={ __( 'Adjust balance', 'thought-bulb-loyalty-rewards' ) }
				description={ __(
					'Add or remove points or store credit. The change and your note are saved in the history with your name.',
					'thought-bulb-loyalty-rewards'
				) }
			>
				<AdjustForm
					account={ account }
					onDone={ ( res ) => {
						setAccount( res );
						setPage( 1 );
						setVersion( ( v ) => v + 1 );
					} }
				/>
			</Section>

			<Section title={ __( 'History', 'thought-bulb-loyalty-rewards' ) }>
				<div className="tblr-toolbar">
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Show', 'thought-bulb-loyalty-rewards' ) }
						value={ kind }
						options={ [
							{
								value: '',
								label: __(
									'Points and store credit',
									'thought-bulb-loyalty-rewards'
								),
							},
							{
								value: 'points',
								label: __(
									'Points only',
									'thought-bulb-loyalty-rewards'
								),
							},
							{
								value: 'credit',
								label: __(
									'Store credit only',
									'thought-bulb-loyalty-rewards'
								),
							},
						] }
						onChange={ setKind }
					/>
				</div>
				{ ! ledger && <Spinner /> }
				{ ledger && (
					<>
						<LedgerTable
							rows={ ledger.items }
							caption={ __(
								'Balance history',
								'thought-bulb-loyalty-rewards'
							) }
						/>
						<Pagination
							page={ page }
							pages={ ledger.pages }
							total={ ledger.total }
							onChange={ setPage }
							label={ __(
								'History pages',
								'thought-bulb-loyalty-rewards'
							) }
						/>
					</>
				) }
			</Section>
		</>
	);
}

/**
 * Screen.
 *
 * @param {Object} props
 * @param {string} props.sub Account id from the route.
 */
export default function Customers( { sub } ) {
	return sub && /^\d+$/.test( sub ) ? (
		<CustomerDetail key={ sub } id={ sub } />
	) : (
		<CustomerList />
	);
}
