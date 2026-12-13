/**
 * Import & Migrate: pick a source → options → upload → map columns → dry run → import.
 *
 * Every import runs as a dry run first so the merchant sees the liability they
 * are about to take on (points, store credit, gift card value) before anything
 * is written.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	CheckboxControl,
	FormFileUpload,
	Notice,
	RadioControl,
	SelectControl,
	Spinner,
	TextControl,
} from '@wordpress/components';
import { upload, download } from '@wordpress/icons';
import {
	config,
	Section,
	Rich,
	Upsell,
	Progress,
	Stat,
	money,
	num,
	go,
} from '../components';

const ENTITY_LABELS = {
	balances: __( 'Customer balances', 'thought-bulb-loyalty-rewards' ),
	transactions: __(
		'Points / credit history',
		'thought-bulb-loyalty-rewards'
	),
	gift_cards: __( 'Gift cards', 'thought-bulb-loyalty-rewards' ),
	config: __(
		'Balances, history or gift cards',
		'thought-bulb-loyalty-rewards'
	),
};

function SourceCard( { source, onPick } ) {
	return (
		<button
			type="button"
			className="tblr-source"
			onClick={ () => onPick( source ) }
		>
			<span className="tblr-source__title">{ source.label }</span>
			<span className="tblr-source__meta">
				{ 'api' === source.type
					? __(
							'API connection: set up under Integrations',
							'thought-bulb-loyalty-rewards'
					  )
					: ENTITY_LABELS[ source.entity ] }
			</span>
		</button>
	);
}

function OptionField( { name, field, value, onChange } ) {
	switch ( field.type ) {
		case 'select':
			return (
				<SelectControl
					__nextHasNoMarginBottom
					label={ field.label }
					help={ field.help }
					value={ value }
					options={ Object.entries( field.options ).map(
						( [ v, l ] ) => ( { value: v, label: l } )
					) }
					onChange={ ( v ) => onChange( name, v ) }
				/>
			);
		case 'checkbox':
			return (
				<CheckboxControl
					__nextHasNoMarginBottom
					label={ field.label }
					help={ field.help }
					checked={ !! value }
					onChange={ ( v ) => onChange( name, v ) }
				/>
			);
		default:
			return (
				<TextControl
					__nextHasNoMarginBottom
					label={ field.label }
					help={ field.help }
					type={ 'number' === field.type ? 'number' : 'text' }
					step="any"
					value={ value ?? '' }
					onChange={ ( v ) => onChange( name, v ) }
				/>
			);
	}
}

function Results( { job, entity } ) {
	const s = job.stats;
	const tiles = [];
	if ( 'gift_cards' === entity ) {
		tiles.push( [
			__( 'Gift cards', 'thought-bulb-loyalty-rewards' ),
			num( s.gift_cards ),
		] );
		tiles.push( [
			__( 'Need a new code', 'thought-bulb-loyalty-rewards' ),
			num( s.gift_cards_new_code ),
		] );
		tiles.push( [
			__( 'Gift card value', 'thought-bulb-loyalty-rewards' ),
			money( s.gift_card_value ),
		] );
		if ( s.gift_cards_updated ) {
			tiles.push( [
				__( 'Balances re-synced', 'thought-bulb-loyalty-rewards' ),
				num( s.gift_cards_updated ),
			] );
		}
		if ( s.credit_imported ) {
			tiles.push( [
				__(
					'Store credit (Rise wallets)',
					'thought-bulb-loyalty-rewards'
				),
				money( s.credit_imported ),
			] );
		}
	} else {
		tiles.push( [
			__( 'Customers matched', 'thought-bulb-loyalty-rewards' ),
			num( s.accounts_matched ),
		] );
		tiles.push( [
			__( 'New members', 'thought-bulb-loyalty-rewards' ),
			num( s.accounts_created ),
		] );
		tiles.push( [
			__( 'Waiting to sign up', 'thought-bulb-loyalty-rewards' ),
			num( s.pending_customers ),
		] );
		tiles.push( [
			__( 'Points', 'thought-bulb-loyalty-rewards' ),
			num( s.points_imported ),
		] );
		tiles.push( [
			__( 'Store credit', 'thought-bulb-loyalty-rewards' ),
			money( s.credit_imported ),
		] );
		if ( 'transactions' === entity ) {
			tiles.push( [
				__( 'Transactions', 'thought-bulb-loyalty-rewards' ),
				num( s.transactions ),
			] );
		}
	}
	return (
		<>
			<div className="tblr-stats">
				{ tiles.map( ( [ label, value ] ) => (
					<Stat key={ label } label={ label } value={ value } />
				) ) }
			</div>
			<p className="tblr-muted">
				{ sprintf(
					/* translators: 1: rows, 2: unchanged, 3: duplicates, 4: skipped, 5: unmatched, 6: problems */
					__(
						'%1$s rows read · %2$s unchanged · %3$s already imported · %4$s skipped · %5$s without a usable customer · %6$s problems',
						'thought-bulb-loyalty-rewards'
					),
					num( s.rows ),
					num( s.unchanged ),
					num( s.duplicates ),
					num( s.skipped ),
					num( s.unmatched ),
					num( s.errors )
				) }
				{ s.history_only > 0 &&
					' · ' +
						sprintf(
							/* translators: %s: number of used-up cards or zero balances */
							__(
								'%s used up (history only, nothing to import)',
								'thought-bulb-loyalty-rewards'
							),
							num( s.history_only )
						) }
			</p>
			{ job.groups && Object.keys( job.groups ).length > 0 && (
				<table className="widefat striped tblr-groups">
					<thead>
						<tr>
							<th>
								{ __(
									'Group',
									'thought-bulb-loyalty-rewards'
								) }
							</th>
							<th>
								{ __( 'Rows', 'thought-bulb-loyalty-rewards' ) }
							</th>
							<th>
								{ __(
									'Balance in file',
									'thought-bulb-loyalty-rewards'
								) }
							</th>
							<th>
								{ job.dry_run
									? __(
											'Would import',
											'thought-bulb-loyalty-rewards'
									  )
									: __(
											'Imported',
											'thought-bulb-loyalty-rewards'
									  ) }
							</th>
							<th>
								{ __(
									'Skipped',
									'thought-bulb-loyalty-rewards'
								) }
							</th>
							<th>
								{ __(
									'Used up (history only)',
									'thought-bulb-loyalty-rewards'
								) }
							</th>
						</tr>
					</thead>
					<tbody>
						{ Object.entries( job.groups ).map(
							( [ label, g ] ) => (
								<tr key={ label }>
									<td>{ label }</td>
									<td>{ num( g.rows ) }</td>
									<td>{ money( g.balance ) }</td>
									<td>{ money( g.imported ) }</td>
									<td>{ num( g.skipped ) }</td>
									<td>{ num( g.history ) }</td>
								</tr>
							)
						) }
					</tbody>
					<tfoot>
						<tr>
							<th colSpan="3">
								{ __(
									'Liability taken on (store credit + gift cards)',
									'thought-bulb-loyalty-rewards'
								) }
							</th>
							<th colSpan="3">{ money( job.liability ) }</th>
						</tr>
					</tfoot>
				</table>
			) }
			{ job.tiers?.length > 0 && (
				<p>
					{ __( 'VIP tiers found:', 'thought-bulb-loyalty-rewards' ) }{ ' ' }
					<strong>{ job.tiers.join( ', ' ) }</strong>
				</p>
			) }
			{ job.messages.map( ( m, i ) => (
				<Notice key={ i } status="info" isDismissible={ false }>
					{ m }
				</Notice>
			) ) }
			{ job.problems.length > 0 && (
				<details className="tblr-details">
					<summary>
						{ __(
							'Rows with problems',
							'thought-bulb-loyalty-rewards'
						) }
					</summary>
					<table className="widefat striped">
						<tbody>
							{ job.problems.map( ( p, i ) => (
								<tr key={ i }>
									<td>{ p.row }</td>
									<td>{ p.ref }</td>
									<td>{ p.message }</td>
								</tr>
							) ) }
						</tbody>
					</table>
				</details>
			) }
		</>
	);
}

export default function Import() {
	const [ sources, setSources ] = useState( null );
	const [ fields, setFields ] = useState( {} );
	const [ source, setSource ] = useState( null );
	const [ options, setOptions ] = useState( {} );
	const [ file, setFile ] = useState( null );
	const [ mapping, setMapping ] = useState( {} );
	const [ guests, setGuests ] = useState( 'keep' );
	const [ job, setJob ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const timer = useRef( null );

	useEffect( () => {
		apiFetch( { path: '/tblr/v1/admin/import/sources' } )
			.then( ( res ) => {
				setSources( res.sources );
				setFields( res.fields );
			} )
			.catch( ( e ) => setError( e.message ) );
		return () => clearTimeout( timer.current );
	}, [] );

	const entity = ( () => {
		if ( ! source ) {
			return '';
		}
		if ( 'config' !== source.entity ) {
			return source.entity;
		}
		return options.entity || file?.entity || 'balances';
	} )();

	const pick = ( s ) => {
		if ( 'api' === s.type ) {
			// API sources (e.g. Shopify Admin API in Pro) are set up on their own screen.
			go( s.screen || 'integrations' );
			return;
		}
		setSource( s );
		setFile( null );
		setJob( null );
		setError( '' );
		const defaults = {};
		Object.entries( s.fields || {} ).forEach( ( [ k, f ] ) => {
			defaults[ k ] = f.default;
		} );
		setOptions( defaults );
	};

	const onUpload = ( event ) => {
		const f = event.target.files[ 0 ];
		if ( ! f ) {
			return;
		}
		const body = new window.FormData();
		body.append( 'file', f );
		body.append( 'source', source.id );
		if ( options.entity ) {
			body.append( 'entity', options.entity );
		}
		setBusy( true );
		setError( '' );
		setJob( null );
		apiFetch( {
			path: '/tblr/v1/admin/import/upload',
			method: 'POST',
			body,
		} )
			.then( ( res ) => {
				setFile( { ...res, name: f.name } );
				setMapping( res.mapping || {} );
				if ( 'config' === source.entity && ! options.entity ) {
					setOptions( ( o ) => ( { ...o, entity: res.entity } ) );
				}
			} )
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setBusy( false ) );
	};

	const poll = ( id ) => {
		timer.current = setTimeout( () => {
			apiFetch( {
				path: '/tblr/v1/admin/import/jobs/' + id + '/run',
				method: 'POST',
			} )
				.then( ( res ) => {
					setJob( res );
					if ( [ 'queued', 'running' ].includes( res.status ) ) {
						poll( id );
					}
				} )
				.catch( ( e ) => setError( e.message ) );
		}, 800 );
	};

	const start = ( dryRun ) => {
		setBusy( true );
		setError( '' );
		apiFetch( {
			path: '/tblr/v1/admin/import/jobs',
			method: 'POST',
			data: {
				source: source.id,
				file: file?.file,
				delimiter: file?.delimiter,
				rowsEstimate: file?.rows_estimate,
				mapping,
				config: { ...options, entity },
				dryRun,
				guests,
			},
		} )
			.then( ( res ) => {
				setJob( res );
				if ( [ 'queued', 'running' ].includes( res.status ) ) {
					poll( res.id );
				}
			} )
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setBusy( false ) );
	};

	if ( ! sources ) {
		return error ? (
			<Notice status="error" isDismissible={ false }>
				{ error }
			</Notice>
		) : (
			<Spinner />
		);
	}

	const usable = sources.filter( ( s ) => ! s.addon );
	const addon = sources.filter( ( s ) => s.addon );
	const targetFields = fields[ entity ] || {};
	// Labels for extra columns a preset maps (e.g. Shopify's "Deactivated At").
	const helpers = fields._helpers || {};
	const extraKeys = Object.keys( mapping ).filter(
		( k ) => ! targetFields[ k ]
	);
	const running = job && [ 'queued', 'running' ].includes( job.status );
	const progress =
		job && job.total ? ( 100 * job.stats.rows ) / job.total : null;

	return (
		<>
			<Section
				title={ __(
					'1. Where are you moving from?',
					'thought-bulb-loyalty-rewards'
				) }
				description={ __(
					'Customers keep their points, store credit, VIP tier and gift cards. Nothing is written until you have seen a dry run.',
					'thought-bulb-loyalty-rewards'
				) }
				help="migrate"
			>
				<div className="tblr-sources">
					{ usable.map( ( s ) => (
						<SourceCard key={ s.id } source={ s } onPick={ pick } />
					) ) }
				</div>
			</Section>

			{ addon.length > 0 && (
				<Upsell
					dismissKey="import-pro-sources"
					title={ __(
						'Ready-made imports',
						'thought-bulb-loyalty-rewards'
					) }
					text={ sprintf(
						/* translators: %s: list of app names */
						__(
							'The Pro add-on reads these exports without column matching: %s. Any of them can also be imported here with “CSV file (any app)”.',
							'thought-bulb-loyalty-rewards'
						),
						addon.map( ( s ) => s.label ).join( ', ' )
					) }
				/>
			) }

			{ source && ! source.addon && (
				<Section
					title={ sprintf(
						/* translators: %s app name */ __(
							'2. Import from %s',
							'thought-bulb-loyalty-rewards'
						),
						source.label
					) }
				>
					<Rich as="p" text={ source.description } />
					<div className="tblr-options">
						{ Object.entries( source.fields || {} )
							.filter( ( [ k ] ) => {
								// Only show options that matter for this kind of file.
								if ( 'gift_cards' === entity ) {
									return ! [
										'balance_mode',
										'multiplier',
										'tx_kind',
										'tx_apply',
									].includes( k );
								}
								if ( 'balances' === entity ) {
									return ! [
										'tx_kind',
										'tx_apply',
										'notify',
										'skip_inactive',
									].includes( k );
								}
								return ! [
									'balance_mode',
									'notify',
									'skip_inactive',
								].includes( k );
							} )
							.map( ( [ k, f ] ) => (
								<OptionField
									key={ k }
									name={ k }
									field={ f }
									value={ options[ k ] }
									onChange={ ( key, v ) =>
										setOptions( { ...options, [ key ]: v } )
									}
								/>
							) ) }
					</div>
					<FormFileUpload
						accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
						onChange={ onUpload }
						render={ ( { openFileDialog } ) => (
							<Button
								variant="secondary"
								icon={ upload }
								onClick={ openFileDialog }
								isBusy={ busy && ! job }
								disabled={ busy }
							>
								{ file
									? sprintf(
											/* translators: %s file name */ __(
												'Replace %s',
												'thought-bulb-loyalty-rewards'
											),
											file.name
									  )
									: __(
											'Upload export (CSV or Excel)',
											'thought-bulb-loyalty-rewards'
									  ) }
							</Button>
						) }
					/>
				</Section>
			) }

			{ error && (
				<Notice status="error" onRemove={ () => setError( '' ) }>
					{ error }
				</Notice>
			) }

			{ source && file && (
				<Section
					title={ __(
						'3. Check the columns',
						'thought-bulb-loyalty-rewards'
					) }
					description={ sprintf(
						/* translators: 1: approx rows, 2: what the file holds */
						__(
							'About %1$s rows of %2$s. We matched the columns we recognised; fix any that are wrong.',
							'thought-bulb-loyalty-rewards'
						),
						num( file.rows_estimate ),
						ENTITY_LABELS[ entity ].toLowerCase()
					) }
				>
					{ file.sheet && (
						<p className="tblr-muted">
							{ sprintf(
								/* translators: 1: sheet name, 2: all sheet names */
								__(
									'Excel workbook: reading the “%1$s” sheet (sheets: %2$s).',
									'thought-bulb-loyalty-rewards'
								),
								file.sheet,
								( file.sheets || [] ).join( ', ' )
							) }
						</p>
					) }
					<table className="widefat striped tblr-mapping">
						<thead>
							<tr>
								<th>
									{ __(
										'Field',
										'thought-bulb-loyalty-rewards'
									) }
								</th>
								<th>
									{ __(
										'Column in your file',
										'thought-bulb-loyalty-rewards'
									) }
								</th>
								<th>
									{ __(
										'Example',
										'thought-bulb-loyalty-rewards'
									) }
								</th>
							</tr>
						</thead>
						<tbody>
							{ [
								...Object.keys( targetFields ),
								...extraKeys,
							].map( ( key ) => (
								<tr key={ key }>
									<td>
										{ targetFields[ key ] ||
											helpers[ key ] || (
												<code>{ key }</code>
											) }
									</td>
									<td>
										<SelectControl
											__nextHasNoMarginBottom
											hideLabelFromVision
											label={
												targetFields[ key ] ||
												helpers[ key ] ||
												key
											}
											value={
												undefined === mapping[ key ]
													? ''
													: String( mapping[ key ] )
											}
											options={ [
												{ value: '', label: '—' },
												...file.headers.map(
													( h, i ) => ( {
														value: String( i ),
														label: h,
													} )
												),
											] }
											onChange={ ( v ) => {
												const next = { ...mapping };
												if ( '' === v ) {
													delete next[ key ];
												} else {
													next[ key ] = parseInt(
														v,
														10
													);
												}
												setMapping( next );
											} }
										/>
									</td>
									<td className="tblr-muted">
										{ undefined !== mapping[ key ] &&
										file.preview[ 0 ]
											? file.preview[ 0 ][
													mapping[ key ]
											  ]
											: '' }
									</td>
								</tr>
							) ) }
						</tbody>
					</table>
					{ 'gift_cards' !== entity && (
						<RadioControl
							label={ __(
								'Customers who don’t have an account on this site yet',
								'thought-bulb-loyalty-rewards'
							) }
							selected={ guests }
							options={ [
								{
									value: 'keep',
									label: __(
										'Keep their balance; it is waiting for them when they sign up with the same email (recommended)',
										'thought-bulb-loyalty-rewards'
									),
								},
								{
									value: 'skip',
									label: __(
										'Skip them',
										'thought-bulb-loyalty-rewards'
									),
								},
							] }
							onChange={ setGuests }
						/>
					) }
					<div className="tblr-actions">
						<Button
							variant="secondary"
							onClick={ () => start( true ) }
							disabled={ busy || running }
							isBusy={ busy && ! job }
						>
							{ __(
								'Dry run (nothing is saved)',
								'thought-bulb-loyalty-rewards'
							) }
						</Button>
						{ job && job.dry_run && 'done' === job.status && (
							<Button
								variant="primary"
								onClick={ () => start( false ) }
								disabled={ busy || running }
							>
								{ __(
									'Looks right, import now',
									'thought-bulb-loyalty-rewards'
								) }
							</Button>
						) }
					</div>
				</Section>
			) }

			{ job && (
				<Section
					title={
						running
							? __( 'Importing…', 'thought-bulb-loyalty-rewards' )
							: ( job.dry_run
									? __(
											'Dry run result',
											'thought-bulb-loyalty-rewards'
									  )
									: __(
											'Import finished',
											'thought-bulb-loyalty-rewards'
									  ) ) +
							  ( 'failed' === job.status
									? ' – ' +
									  __(
											'failed',
											'thought-bulb-loyalty-rewards'
									  )
									: '' )
					}
					description={
						job.dry_run
							? __(
									'This is what will be imported. Nothing has been saved yet.',
									'thought-bulb-loyalty-rewards'
							  )
							: __(
									'Safe to run again with a newer export at cutover: changed balances are updated and nothing is counted twice.',
									'thought-bulb-loyalty-rewards'
							  )
					}
				>
					{ running && <Progress value={ progress } /> }
					<Results job={ job } entity={ job.entity } />
				</Section>
			) }

			<Section
				title={ __( 'Export', 'thought-bulb-loyalty-rewards' ) }
				description={ __(
					'Download every member’s balances as a CSV. The file can be imported again with “CSV file (any app)”.',
					'thought-bulb-loyalty-rewards'
				) }
			>
				<Button
					variant="secondary"
					icon={ download }
					href={ config.exportUrl }
				>
					{ __(
						'Download balances CSV',
						'thought-bulb-loyalty-rewards'
					) }
				</Button>
			</Section>
		</>
	);
}
