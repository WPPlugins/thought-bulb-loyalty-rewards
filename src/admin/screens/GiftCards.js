/**
 * Gift cards: search, status filter, detail with history, create, adjust, disable.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useCallback, useEffect, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import {
	Button,
	CheckboxControl,
	Modal,
	Notice,
	SearchControl,
	Spinner,
	TabPanel,
	TextControl,
	TextareaControl,
} from '@wordpress/components';
import { plus } from '@wordpress/icons';
import {
	LedgerTable,
	Pagination,
	Section,
	Stat,
	config,
	errorMessage,
	go,
	money,
	num,
} from '../components';
import { useDebounced } from './Customers';

function statusLabel( status ) {
	const labels = {
		active: __( 'Active', 'thought-bulb-loyalty-rewards' ),
		disabled: __( 'Disabled', 'thought-bulb-loyalty-rewards' ),
		expired: __( 'Expired', 'thought-bulb-loyalty-rewards' ),
		redeemed: __( 'Used up', 'thought-bulb-loyalty-rewards' ),
	};
	return labels[ status ] || status;
}

function StatusPill( { status } ) {
	return (
		<span className={ 'tblr-pill is-' + status }>
			{ statusLabel( status ) }
		</span>
	);
}

/**
 * Create a gift card by hand.
 *
 * @param {Object}   props
 * @param {Function} props.onClose
 * @param {Function} props.onCreated
 */
function CreateModal( { onClose, onCreated } ) {
	const [ amount, setAmount ] = useState( '' );
	const [ email, setEmail ] = useState( '' );
	const [ message, setMessage ] = useState( '' );
	const [ expires, setExpires ] = useState( '' );
	const [ send, setSend ] = useState( !! config.canEmail );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );

	const submit = ( e ) => {
		e.preventDefault();
		if ( ! ( Number( amount ) > 0 ) ) {
			setError(
				__(
					'Enter a gift card amount greater than zero.',
					'thought-bulb-loyalty-rewards'
				)
			);
			return;
		}
		setBusy( true );
		setError( '' );
		apiFetch( {
			path: '/tblr/v1/admin/gift-cards',
			method: 'POST',
			data: {
				amount: Number( amount ),
				recipient_email: email.trim(),
				message,
				expires,
				send_email: send && !! email.trim(),
			},
		} )
			.then( onCreated )
			.catch( ( err ) => setError( errorMessage( err ) ) )
			.finally( () => setBusy( false ) );
	};

	return (
		<Modal
			title={ __( 'Create a gift card', 'thought-bulb-loyalty-rewards' ) }
			onRequestClose={ onClose }
			size="medium"
		>
			<form className="tblr-fields" onSubmit={ submit }>
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					type="number"
					min={ 0.01 }
					step={ 0.01 }
					label={ sprintf(
						/* translators: %s: currency code */
						__( 'Amount (%s)', 'thought-bulb-loyalty-rewards' ),
						config.currency
					) }
					value={ amount }
					required
					onChange={ setAmount }
				/>
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					type="email"
					label={ __(
						'Recipient email (optional)',
						'thought-bulb-loyalty-rewards'
					) }
					help={ __(
						'Links the card to this customer. Leave empty to hand the code out yourself.',
						'thought-bulb-loyalty-rewards'
					) }
					value={ email }
					onChange={ setEmail }
				/>
				<TextareaControl
					__nextHasNoMarginBottom
					label={ __(
						'Message (optional)',
						'thought-bulb-loyalty-rewards'
					) }
					value={ message }
					rows={ 3 }
					onChange={ setMessage }
				/>
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					type="date"
					label={ __(
						'Expiry date (optional)',
						'thought-bulb-loyalty-rewards'
					) }
					help={ __(
						'Leave empty to use the default from Settings. Expiry is restricted or not allowed in some places.',
						'thought-bulb-loyalty-rewards'
					) }
					value={ expires }
					onChange={ setExpires }
				/>
				{ config.canEmail && (
					<CheckboxControl
						__nextHasNoMarginBottom
						label={ __(
							'Email the code to the recipient now',
							'thought-bulb-loyalty-rewards'
						) }
						checked={ send }
						disabled={ ! email.trim() }
						onChange={ setSend }
					/>
				) }
				{ error && (
					<Notice status="error" onRemove={ () => setError( '' ) }>
						{ error }
					</Notice>
				) }
				<div className="tblr-actions">
					<Button
						variant="primary"
						type="submit"
						isBusy={ busy }
						disabled={ busy }
					>
						{ __(
							'Create gift card',
							'thought-bulb-loyalty-rewards'
						) }
					</Button>
					<Button variant="tertiary" onClick={ onClose }>
						{ __( 'Cancel', 'thought-bulb-loyalty-rewards' ) }
					</Button>
				</div>
			</form>
		</Modal>
	);
}

function GiftCardList() {
	const [ search, setSearch ] = useState( '' );
	const term = useDebounced( search );
	const [ status, setStatus ] = useState( '' );
	const [ page, setPage ] = useState( 1 );
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ creating, setCreating ] = useState( false );

	useEffect( () => setPage( 1 ), [ term, status ] );
	useEffect( () => {
		apiFetch( {
			path: addQueryArgs( '/tblr/v1/admin/gift-cards', {
				search: term,
				status,
				page,
				per_page: 20,
			} ),
		} )
			.then( ( res ) => {
				setData( res );
				setError( '' );
			} )
			.catch( ( e ) => setError( errorMessage( e ) ) );
	}, [ term, status, page ] );

	const counts = ( data && data.counts ) || {};
	const all = Object.values( counts ).reduce( ( a, b ) => a + b, 0 );
	const tabs = [
		{
			name: '',
			title:
				__( 'All', 'thought-bulb-loyalty-rewards' ) +
				' (' +
				num( all ) +
				')',
		},
		...[ 'active', 'disabled', 'expired', 'redeemed' ].map( ( s ) => ( {
			name: s,
			title: statusLabel( s ) + ' (' + num( counts[ s ] || 0 ) + ')',
		} ) ),
	];

	const table = () => (
		<>
			{ ! data && ! error && <Spinner /> }
			{ data && (
				<div className="tblr-table-wrap">
					<table className="widefat striped tblr-table">
						<caption className="screen-reader-text">
							{ __(
								'Gift cards',
								'thought-bulb-loyalty-rewards'
							) }
						</caption>
						<thead>
							<tr>
								<th scope="col">
									{ __(
										'Code',
										'thought-bulb-loyalty-rewards'
									) }
								</th>
								<th scope="col">
									{ __(
										'Recipient',
										'thought-bulb-loyalty-rewards'
									) }
								</th>
								<th scope="col" className="tblr-num">
									{ __(
										'Balance',
										'thought-bulb-loyalty-rewards'
									) }
								</th>
								<th scope="col" className="tblr-num">
									{ __(
										'Original value',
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
									{ __(
										'Expires',
										'thought-bulb-loyalty-rewards'
									) }
								</th>
								<th scope="col">
									{ __(
										'Created',
										'thought-bulb-loyalty-rewards'
									) }
								</th>
							</tr>
						</thead>
						<tbody>
							{ data.items.length === 0 && (
								<tr>
									<td colSpan="7">
										{ term || status
											? __(
													'No gift cards match.',
													'thought-bulb-loyalty-rewards'
											  )
											: __(
													'No gift cards yet. Sell them as products, create one here, or import them.',
													'thought-bulb-loyalty-rewards'
											  ) }
									</td>
								</tr>
							) }
							{ data.items.map( ( g ) => (
								<tr key={ g.id }>
									<td>
										<a
											href={ '#/gift-cards/' + g.id }
											className="tblr-row-link"
										>
											<code>{ g.code }</code>
										</a>
										{ g.legacy_ref && (
											<span className="tblr-sub">
												{ sprintf(
													/* translators: %s: last characters of the old code */
													__(
														'Old code ending %s',
														'thought-bulb-loyalty-rewards'
													),
													g.legacy_ref
												) }
											</span>
										) }
									</td>
									<td>{ g.recipient_email || '—' }</td>
									<td className="tblr-num">
										{ money( g.balance ) }
									</td>
									<td className="tblr-num">
										{ money( g.initial_value ) }
									</td>
									<td>
										<StatusPill status={ g.status } />
									</td>
									<td>
										{ g.expires
											? g.expires.display
											: __(
													'Never',
													'thought-bulb-loyalty-rewards'
											  ) }
									</td>
									<td>
										{ g.created ? g.created.display : '—' }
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
							'Gift card pages',
							'thought-bulb-loyalty-rewards'
						) }
					/>
				</div>
			) }
		</>
	);

	return (
		<Section
			title={ __( 'Gift cards', 'thought-bulb-loyalty-rewards' ) }
			description={ __(
				'Every gift card: sold in your store, created here, or imported. Search by code, the last characters of an old Shopify code, or email.',
				'thought-bulb-loyalty-rewards'
			) }
			help="selling-gift-cards"
		>
			<div className="tblr-toolbar">
				<SearchControl
					__nextHasNoMarginBottom
					label={ __(
						'Search gift cards',
						'thought-bulb-loyalty-rewards'
					) }
					placeholder={ __(
						'Code, last characters or email',
						'thought-bulb-loyalty-rewards'
					) }
					value={ search }
					onChange={ setSearch }
				/>
				<Button
					variant="primary"
					icon={ plus }
					onClick={ () => setCreating( true ) }
				>
					{ __( 'Create gift card', 'thought-bulb-loyalty-rewards' ) }
				</Button>
			</div>
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			<TabPanel
				className="tblr-tabs"
				tabs={ tabs }
				initialTabName={ status }
				onSelect={ setStatus }
			>
				{ table }
			</TabPanel>
			{ creating && (
				<CreateModal
					onClose={ () => setCreating( false ) }
					onCreated={ ( card ) => {
						setCreating( false );
						go(
							'gift-cards/' +
								card.id +
								( card.email_sent ? '/sent' : '/new' )
						);
					} }
				/>
			) }
		</Section>
	);
}

/**
 * One gift card.
 *
 * @param {Object} props
 * @param {string} props.id
 * @param {string} props.flash "new" or "sent" right after creating.
 */
function GiftCardDetail( { id, flash } ) {
	const [ card, setCard ] = useState( null );
	const [ ledger, setLedger ] = useState( null );
	const [ page, setPage ] = useState( 1 );
	const [ version, setVersion ] = useState( 0 );
	const [ error, setError ] = useState( '' );
	const [ notice, setNotice ] = useState( () => {
		if ( flash === 'sent' ) {
			return {
				status: 'success',
				text: __(
					'Gift card created and the code was sent to the recipient.',
					'thought-bulb-loyalty-rewards'
				),
			};
		}
		if ( flash === 'new' ) {
			return {
				status: 'success',
				text: __(
					'Gift card created.',
					'thought-bulb-loyalty-rewards'
				),
			};
		}
		return null;
	} );
	const [ amount, setAmount ] = useState( '' );
	const [ note, setNote ] = useState( '' );
	const [ busy, setBusy ] = useState( '' );

	useEffect( () => {
		if ( flash ) {
			// Drop the one-time flag so a reload doesn't repeat the message.
			window.history.replaceState( null, '', '#/gift-cards/' + id );
		}
	}, [ id, flash ] );

	useEffect( () => {
		apiFetch( { path: '/tblr/v1/admin/gift-cards/' + id } )
			.then( setCard )
			.catch( ( e ) => setError( errorMessage( e ) ) );
	}, [ id ] );

	const loadLedger = useCallback( () => {
		apiFetch( {
			path: addQueryArgs( '/tblr/v1/admin/gift-cards/' + id + '/ledger', {
				page,
				per_page: 20,
			} ),
		} )
			.then( setLedger )
			.catch( ( e ) => setError( errorMessage( e ) ) );
	}, [ id, page ] );
	useEffect( loadLedger, [ loadLedger, version ] );

	const call = ( key, path, data, success ) => {
		setBusy( key );
		setNotice( null );
		return apiFetch( { path, method: 'POST', data } )
			.then( ( res ) => {
				setCard( res );
				setVersion( ( v ) => v + 1 );
				setNotice( { status: 'success', text: success( res ) } );
				return res;
			} )
			.catch( ( e ) =>
				setNotice( { status: 'error', text: errorMessage( e ) } )
			)
			.finally( () => setBusy( '' ) );
	};

	if ( error ) {
		return (
			<>
				<Button variant="link" onClick={ () => go( 'gift-cards' ) }>
					← { __( 'All gift cards', 'thought-bulb-loyalty-rewards' ) }
				</Button>
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			</>
		);
	}
	if ( ! card ) {
		return <Spinner />;
	}

	const value = Number( amount ) || 0;
	const after = card.balance + value;
	const disabled = card.stored_status === 'disabled';

	const adjust = ( e ) => {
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
		call(
			'adjust',
			'/tblr/v1/admin/gift-cards/' + id + '/adjust',
			{ amount: value, note },
			( res ) => {
				setAmount( '' );
				setNote( '' );
				setPage( 1 );
				return sprintf(
					/* translators: %s: new balance */
					__(
						'Saved. New balance: %s.',
						'thought-bulb-loyalty-rewards'
					),
					money( res.balance )
				);
			}
		);
	};

	return (
		<>
			<Button
				variant="link"
				className="tblr-back"
				onClick={ () => go( 'gift-cards' ) }
			>
				← { __( 'All gift cards', 'thought-bulb-loyalty-rewards' ) }
			</Button>
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.text }
				</Notice>
			) }
			<Section
				title={
					<>
						<code className="tblr-code">{ card.code }</code>{ ' ' }
						<StatusPill status={ card.status } />
					</>
				}
			>
				<div className="tblr-stats">
					<Stat
						label={ __(
							'Balance',
							'thought-bulb-loyalty-rewards'
						) }
						value={ money( card.balance ) }
					/>
					<Stat
						label={ __(
							'Original value',
							'thought-bulb-loyalty-rewards'
						) }
						value={ money( card.initial_value ) }
					/>
					<Stat
						label={ __(
							'Expires',
							'thought-bulb-loyalty-rewards'
						) }
						value={
							card.expires
								? card.expires.display
								: __( 'Never', 'thought-bulb-loyalty-rewards' )
						}
					/>
				</div>
				<dl className="tblr-facts">
					<dt>
						{ __( 'Recipient', 'thought-bulb-loyalty-rewards' ) }
					</dt>
					<dd>{ card.recipient_email || '—' }</dd>
					{ card.purchaser_email && (
						<>
							<dt>
								{ __(
									'Bought by',
									'thought-bulb-loyalty-rewards'
								) }
							</dt>
							<dd>{ card.purchaser_email }</dd>
						</>
					) }
					{ card.legacy_ref && (
						<>
							<dt>
								{ __(
									'Old code ended in',
									'thought-bulb-loyalty-rewards'
								) }
							</dt>
							<dd>
								<code>{ card.legacy_ref }</code>
							</dd>
						</>
					) }
					{ card.message && (
						<>
							<dt>
								{ __(
									'Message',
									'thought-bulb-loyalty-rewards'
								) }
							</dt>
							<dd>{ card.message }</dd>
						</>
					) }
					{ card.design && (
						<>
							<dt>
								{ __(
									'Card design',
									'thought-bulb-loyalty-rewards'
								) }
							</dt>
							<dd>{ card.design }</dd>
						</>
					) }
					{ card.share_url && (
						<>
							<dt>
								{ __(
									'Gift link',
									'thought-bulb-loyalty-rewards'
								) }
							</dt>
							<dd>
								<a
									href={ card.share_url }
									target="_blank"
									rel="noopener noreferrer"
								>
									{ card.delivery === 'print'
										? __(
												'Open the printable card',
												'thought-bulb-loyalty-rewards'
										  )
										: __(
												'Open the gift link',
												'thought-bulb-loyalty-rewards'
										  ) }
									<span className="screen-reader-text">
										{ __(
											'(opens in a new tab)',
											'thought-bulb-loyalty-rewards'
										) }
									</span>
								</a>
							</dd>
						</>
					) }
					<dt>{ __( 'Created', 'thought-bulb-loyalty-rewards' ) }</dt>
					<dd>{ card.created ? card.created.display : '—' }</dd>
					{ card.notified && (
						<>
							<dt>
								{ __(
									'Code emailed',
									'thought-bulb-loyalty-rewards'
								) }
							</dt>
							<dd>{ card.notified.display }</dd>
						</>
					) }
				</dl>
				<div className="tblr-actions">
					<Button
						variant="secondary"
						isDestructive={ ! disabled }
						isBusy={ busy === 'status' }
						disabled={ !! busy }
						onClick={ () =>
							call(
								'status',
								'/tblr/v1/admin/gift-cards/' + id + '/status',
								{ status: disabled ? 'active' : 'disabled' },
								( res ) =>
									res.stored_status === 'disabled'
										? __(
												'Gift card disabled. It cannot be used at checkout until you enable it again.',
												'thought-bulb-loyalty-rewards'
										  )
										: __(
												'Gift card enabled.',
												'thought-bulb-loyalty-rewards'
										  )
							)
						}
					>
						{ disabled
							? __(
									'Enable gift card',
									'thought-bulb-loyalty-rewards'
							  )
							: __(
									'Disable gift card',
									'thought-bulb-loyalty-rewards'
							  ) }
					</Button>
					{ config.canEmail && card.recipient_email && (
						<Button
							variant="secondary"
							isBusy={ busy === 'email' }
							disabled={ !! busy }
							onClick={ () =>
								call(
									'email',
									'/tblr/v1/admin/gift-cards/' +
										id +
										'/email',
									{},
									() =>
										sprintf(
											/* translators: %s: email address */
											__(
												'The code was sent to %s.',
												'thought-bulb-loyalty-rewards'
											),
											card.recipient_email
										)
								)
							}
						>
							{ __(
								'Email code to recipient',
								'thought-bulb-loyalty-rewards'
							) }
						</Button>
					) }
				</div>
			</Section>

			<Section
				title={ __( 'Adjust balance', 'thought-bulb-loyalty-rewards' ) }
				description={ __(
					'Add or remove value. The change and your note are saved in the history with your name.',
					'thought-bulb-loyalty-rewards'
				) }
			>
				<form onSubmit={ adjust }>
					<div className="tblr-fields tblr-fields--3">
						<TextControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							type="number"
							step={ 0.01 }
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
							value={ note }
							maxLength={ 255 }
							required
							onChange={ setNote }
						/>
					</div>
					{ value !== 0 && (
						<p
							className={
								'tblr-preview' +
								( after < 0 ? ' is-error' : '' )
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
										money( card.balance ),
										money( after )
								  ) }
						</p>
					) }
					<Button
						variant="primary"
						type="submit"
						isBusy={ busy === 'adjust' }
						disabled={ !! busy || after < 0 }
						accessibleWhenDisabled
					>
						{ __(
							'Save adjustment',
							'thought-bulb-loyalty-rewards'
						) }
					</Button>
				</form>
			</Section>

			<Section title={ __( 'History', 'thought-bulb-loyalty-rewards' ) }>
				{ ! ledger && <Spinner /> }
				{ ledger && (
					<>
						<LedgerTable
							rows={ ledger.items }
							showKind={ false }
							caption={ __(
								'Gift card history',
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
 * @param {string} props.sub   Gift card id from the route.
 * @param {string} props.extra "new"/"sent" flash after creating.
 */
export default function GiftCards( { sub, extra } ) {
	return sub && /^\d+$/.test( sub ) ? (
		<GiftCardDetail key={ sub } id={ sub } flash={ extra } />
	) : (
		<GiftCardList />
	);
}
