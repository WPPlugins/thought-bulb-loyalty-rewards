/**
 * Settings → Social actions: follow and share actions customers earn points for.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	Button,
	Notice,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import { plus, trash } from '@wordpress/icons';
import { Section } from '../components';
import { NumberField, Preview } from './fields';

export const FOLLOW_NETWORKS = {
	instagram: 'Instagram',
	x: 'X',
	facebook: 'Facebook',
	tiktok: 'TikTok',
	youtube: 'YouTube',
	linkedin: 'LinkedIn',
	pinterest: 'Pinterest',
};

export const SHARE_NETWORKS = {
	x: 'X',
	facebook: 'Facebook',
	linkedin: 'LinkedIn',
	whatsapp: 'WhatsApp',
};

const PLACEHOLDERS = {
	instagram: 'https://www.instagram.com/yourstore',
	x: 'https://x.com/yourstore',
	facebook: 'https://www.facebook.com/yourstore',
	tiktok: 'https://www.tiktok.com/@yourstore',
	youtube: 'https://www.youtube.com/@yourstore',
	linkedin: 'https://www.linkedin.com/company/yourstore',
	pinterest: 'https://www.pinterest.com/yourstore',
};

/**
 * Whether a profile link is a full http(s) address (same rule as the server).
 *
 * @param {string} url
 */
export function validUrl( url ) {
	try {
		const u = new window.URL( String( url || '' ).trim() );
		return (
			( u.protocol === 'https:' || u.protocol === 'http:' ) &&
			u.hostname.includes( '.' )
		);
	} catch ( e ) {
		return false;
	}
}

/**
 * Whether any follow row has a link that is filled in but not valid.
 *
 * @param {Array} rows
 */
export function invalidSocialUrls( rows ) {
	return ( Array.isArray( rows ) ? rows : [] ).some(
		( r ) => String( r.url || '' ).trim() !== '' && ! validUrl( r.url )
	);
}

/**
 * Options for a network select, without networks other rows already use.
 *
 * @param {Object} networks
 * @param {Array}  rows
 * @param {string} own
 */
function networkOptions( networks, rows, own ) {
	const used = rows.map( ( r ) => r.network );
	return Object.keys( networks )
		.filter( ( k ) => k === own || ! used.includes( k ) )
		.map( ( k ) => ( { value: k, label: networks[ k ] } ) );
}

function periodLabel( period ) {
	return (
		{
			day: __( 'per day', 'thought-bulb-loyalty-rewards' ),
			week: __( 'per week', 'thought-bulb-loyalty-rewards' ),
			month: __( 'per month', 'thought-bulb-loyalty-rewards' ),
			ever: __( 'in total', 'thought-bulb-loyalty-rewards' ),
		}[ period ] || ''
	);
}

export default function SocialSettings( { values, set, pts } ) {
	const follow = Array.isArray( values.social_follow )
		? values.social_follow
		: [];
	const share = Array.isArray( values.social_share )
		? values.social_share
		: [];
	const earnOff = values.earn_enabled !== 'yes';

	const update = ( key, rows, i, patch ) =>
		set(
			key,
			rows.map( ( r, j ) => ( j === i ? { ...r, ...patch } : r ) )
		);
	const remove = ( key, rows, i ) =>
		set(
			key,
			rows.filter( ( r, j ) => j !== i )
		);
	const nextNetwork = ( networks, rows ) =>
		Object.keys( networks ).find(
			( k ) => ! rows.some( ( r ) => r.network === k )
		);

	const active = [
		...follow
			.filter( ( r ) => Number( r.points ) > 0 && validUrl( r.url ) )
			.map( ( r ) =>
				sprintf(
					/* translators: 1: social network, 2: points */
					__(
						'Follow us on %1$s (%2$s)',
						'thought-bulb-loyalty-rewards'
					),
					FOLLOW_NETWORKS[ r.network ],
					pts( r.points )
				)
			),
		...share
			.filter( ( r ) => Number( r.points ) > 0 )
			.map( ( r ) =>
				sprintf(
					/* translators: 1: social network, 2: points, 3: how often, e.g. "up to 3 times per day" */
					__(
						'Share on %1$s (%2$s, %3$s)',
						'thought-bulb-loyalty-rewards'
					),
					SHARE_NETWORKS[ r.network ],
					pts( r.points ),
					sprintf(
						/* translators: 1: number of times, 2: "per day", "per week", "per month" or "in total" */
						_n(
							'up to %1$s time %2$s',
							'up to %1$s times %2$s',
							Number( r.limit ) || 1,
							'thought-bulb-loyalty-rewards'
						),
						Number( r.limit ) || 1,
						periodLabel( r.period )
					)
				)
			),
	];

	return (
		<Section
			id="settings-social"
			title={ __( 'Social actions', 'thought-bulb-loyalty-rewards' ) }
			description={ __(
				'Give points for following your store or sharing it. Customers click the button in the rewards panel, the network opens in a new tab and the points are added.',
				'thought-bulb-loyalty-rewards'
			) }
			help="social"
		>
			{ earnOff && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'Earning is switched off under Earning points, so social actions are hidden from customers.',
						'thought-bulb-loyalty-rewards'
					) }
				</Notice>
			) }
			<p className="tblr-muted">
				{ __(
					'Networks don’t let stores check whether someone really followed or shared, so this works on trust, like other loyalty apps. Each follow pays once per customer, and each share as often as the limit you set. Set points to 0 to switch an action off.',
					'thought-bulb-loyalty-rewards'
				) }
			</p>

			<h3 className="tblr-subhead">
				{ __( 'Follow us', 'thought-bulb-loyalty-rewards' ) }
			</h3>
			{ follow.length === 0 && (
				<p className="tblr-muted">
					{ __(
						'No follow actions yet.',
						'thought-bulb-loyalty-rewards'
					) }
				</p>
			) }
			{ follow.map( ( row, i ) => {
				const bad =
					String( row.url || '' ).trim() !== '' &&
					! validUrl( row.url );
				return (
					<div className="tblr-rowset tblr-rowset--follow" key={ i }>
						<SelectControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __(
								'Network',
								'thought-bulb-loyalty-rewards'
							) }
							value={ row.network }
							options={ networkOptions(
								FOLLOW_NETWORKS,
								follow,
								row.network
							) }
							onChange={ ( v ) =>
								update( 'social_follow', follow, i, {
									network: v,
								} )
							}
						/>
						<TextControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							type="url"
							label={ __(
								'Profile link',
								'thought-bulb-loyalty-rewards'
							) }
							placeholder={ PLACEHOLDERS[ row.network ] }
							value={ row.url || '' }
							className={ bad ? 'has-error' : undefined }
							aria-invalid={ bad ? 'true' : undefined }
							help={
								bad
									? __(
											'Enter the full address, starting with https://',
											'thought-bulb-loyalty-rewards'
									  )
									: undefined
							}
							onChange={ ( v ) =>
								update( 'social_follow', follow, i, { url: v } )
							}
						/>
						<NumberField
							label={ __(
								'Points',
								'thought-bulb-loyalty-rewards'
							) }
							value={ row.points }
							min={ 0 }
							max={ 1000000 }
							onChange={ ( v ) =>
								update( 'social_follow', follow, i, {
									points: v,
								} )
							}
						/>
						<Button
							className="tblr-rowset__remove"
							icon={ trash }
							label={ sprintf(
								/* translators: %s: social network */
								__(
									'Remove %s',
									'thought-bulb-loyalty-rewards'
								),
								FOLLOW_NETWORKS[ row.network ]
							) }
							onClick={ () =>
								remove( 'social_follow', follow, i )
							}
						/>
					</div>
				);
			} ) }
			<Button
				variant="secondary"
				icon={ plus }
				disabled={ ! nextNetwork( FOLLOW_NETWORKS, follow ) }
				accessibleWhenDisabled
				onClick={ () =>
					set( 'social_follow', [
						...follow,
						{
							network: nextNetwork( FOLLOW_NETWORKS, follow ),
							url: '',
							points: 10,
						},
					] )
				}
			>
				{ __( 'Add a follow action', 'thought-bulb-loyalty-rewards' ) }
			</Button>

			<h3 className="tblr-subhead">
				{ __( 'Share', 'thought-bulb-loyalty-rewards' ) }
			</h3>
			{ share.length === 0 && (
				<p className="tblr-muted">
					{ __(
						'No share actions yet.',
						'thought-bulb-loyalty-rewards'
					) }
				</p>
			) }
			{ share.map( ( row, i ) => (
				<div className="tblr-rowset tblr-rowset--share" key={ i }>
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __(
							'Network',
							'thought-bulb-loyalty-rewards'
						) }
						value={ row.network }
						options={ networkOptions(
							SHARE_NETWORKS,
							share,
							row.network
						) }
						onChange={ ( v ) =>
							update( 'social_share', share, i, { network: v } )
						}
					/>
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __(
							'What is shared',
							'thought-bulb-loyalty-rewards'
						) }
						value={ row.target }
						options={ [
							{
								value: 'store',
								label: __(
									'Your store',
									'thought-bulb-loyalty-rewards'
								),
							},
							{
								value: 'product',
								label: __(
									'The product being viewed',
									'thought-bulb-loyalty-rewards'
								),
							},
						] }
						onChange={ ( v ) =>
							update( 'social_share', share, i, { target: v } )
						}
					/>
					<NumberField
						label={ __( 'Points', 'thought-bulb-loyalty-rewards' ) }
						value={ row.points }
						min={ 0 }
						max={ 1000000 }
						onChange={ ( v ) =>
							update( 'social_share', share, i, { points: v } )
						}
					/>
					<NumberField
						label={ __(
							'Up to (times)',
							'thought-bulb-loyalty-rewards'
						) }
						value={ row.limit }
						min={ 1 }
						max={ 100 }
						onChange={ ( v ) =>
							update( 'social_share', share, i, { limit: v } )
						}
					/>
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __(
							'Limit period',
							'thought-bulb-loyalty-rewards'
						) }
						value={ row.period }
						options={ [ 'day', 'week', 'month', 'ever' ].map(
							( p ) => ( { value: p, label: periodLabel( p ) } )
						) }
						onChange={ ( v ) =>
							update( 'social_share', share, i, { period: v } )
						}
					/>
					<Button
						className="tblr-rowset__remove"
						icon={ trash }
						label={ sprintf(
							/* translators: %s: social network */
							__( 'Remove %s', 'thought-bulb-loyalty-rewards' ),
							SHARE_NETWORKS[ row.network ]
						) }
						onClick={ () => remove( 'social_share', share, i ) }
					/>
				</div>
			) ) }
			<Button
				variant="secondary"
				icon={ plus }
				disabled={ ! nextNetwork( SHARE_NETWORKS, share ) }
				accessibleWhenDisabled
				onClick={ () =>
					set( 'social_share', [
						...share,
						{
							network: nextNetwork( SHARE_NETWORKS, share ),
							target: 'store',
							points: 25,
							limit: 1,
							period: 'day',
						},
					] )
				}
			>
				{ __( 'Add a share action', 'thought-bulb-loyalty-rewards' ) }
			</Button>

			{ active.length > 0 && (
				<Preview>
					{ sprintf(
						/* translators: %s: list of actions */
						__(
							'Customers see: %s.',
							'thought-bulb-loyalty-rewards'
						),
						active.join( '; ' )
					) }
				</Preview>
			) }
		</Section>
	);
}
