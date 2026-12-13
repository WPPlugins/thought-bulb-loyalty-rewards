/**
 * Settings → Gift cards: how buyers can hand over a card (email, a link to
 * share, a printed card) and the card designs they choose from.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import {
	Button,
	TextControl,
	ToggleControl,
	Notice,
} from '@wordpress/components';
import { arrowDown, arrowUp, trash } from '@wordpress/icons';
import { Section, config, money } from '../components';
import { ColorField } from './WidgetSettings';

const MAX_DESIGNS = 12;

/**
 * Black or white text, whichever reads better (same rule as the server).
 *
 * @param {string} hex
 */
function textOn( hex ) {
	let h = String( hex || '' ).replace( '#', '' );
	if ( h.length === 3 ) {
		h = h
			.split( '' )
			.map( ( c ) => c + c )
			.join( '' );
	}
	if ( h.length !== 6 ) {
		return '#ffffff';
	}
	const lin = [ 0, 2, 4 ].map( ( i ) => {
		const v = parseInt( h.slice( i, i + 2 ), 16 ) / 255;
		return v <= 0.03928
			? v / 12.92
			: Math.pow( ( v + 0.055 ) / 1.055, 2.4 );
	} );
	const l = 0.2126 * lin[ 0 ] + 0.7152 * lin[ 1 ] + 0.0722 * lin[ 2 ];
	return l > 0.4 ? '#111111' : '#ffffff';
}

/**
 * Small version of the card, as customers see it.
 *
 * @param {Object} props
 * @param {Object} props.design
 * @param {string} props.image  Image URL.
 */
function CardPreview( { design, image } ) {
	const bg = /^#[0-9a-f]{3}([0-9a-f]{3})?$/i.test( design.color || '' )
		? design.color
		: '#1f2937';
	const fg = textOn( bg );
	return (
		<div
			className="tblr-gc-preview"
			style={ { background: bg, color: fg } }
			aria-hidden="true"
		>
			{ image && <img src={ image } alt="" /> }
			<div className="tblr-gc-preview__body">
				<span className="tblr-gc-preview__store">
					{ config.siteName }
				</span>
				<span className="tblr-gc-preview__title">
					{ design.title ||
						__( 'Gift card', 'thought-bulb-loyalty-rewards' ) }
				</span>
				<span className="tblr-gc-preview__amount">{ money( 50 ) }</span>
			</div>
		</div>
	);
}

/**
 * Pick an image from the media library.
 *
 * @param {Function} onPick Called with ( id, url ).
 */
function pickImage( onPick ) {
	if ( ! window.wp || ! window.wp.media ) {
		return;
	}
	const frame = window.wp.media( {
		title: __( 'Card image', 'thought-bulb-loyalty-rewards' ),
		library: { type: 'image' },
		multiple: false,
		button: {
			text: __( 'Use this image', 'thought-bulb-loyalty-rewards' ),
		},
	} );
	frame.on( 'select', () => {
		const a = frame.state().get( 'selection' ).first().toJSON();
		const size = a.sizes && ( a.sizes.medium || a.sizes.large );
		const url = ( size && size.url ) || a.url;
		onPick( a.id, url );
	} );
	frame.open();
}

/**
 * Delivery options and designs.
 *
 * @param {Object}   props
 * @param {Object}   props.values Settings.
 * @param {Function} props.set    set( key, value ).
 */
export default function GiftCardSettings( { values, set } ) {
	const [ images, setImages ] = useState( () => ( {
		...( config.designImages || {} ),
	} ) );
	const designs = Array.isArray( values.gift_card_designs )
		? values.gift_card_designs
		: [];
	const on = ( key ) => values[ key ] === 'yes';
	const update = ( i, patch ) =>
		set(
			'gift_card_designs',
			designs.map( ( d, n ) => ( n === i ? { ...d, ...patch } : d ) )
		);
	const move = ( i, by ) => {
		const next = [ ...designs ];
		const [ row ] = next.splice( i, 1 );
		next.splice( i + by, 0, row );
		set( 'gift_card_designs', next );
	};
	const enabledCount = designs.filter( ( d ) => d.enabled !== 'no' ).length;

	return (
		<>
			<Section
				id="settings-gift-delivery"
				title={ __(
					'Sending gift cards',
					'thought-bulb-loyalty-rewards'
				) }
				description={ __(
					'How buyers can hand over a gift card. Email is always offered.',
					'thought-bulb-loyalty-rewards'
				) }
			>
				<div className="tblr-fields">
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Link to share',
							'thought-bulb-loyalty-rewards'
						) }
						help={ __(
							'The buyer gets a private link to the card (with its code and message) to send by text, WhatsApp, Messenger or any other app.',
							'thought-bulb-loyalty-rewards'
						) }
						checked={ on( 'gift_card_delivery_link' ) }
						onChange={ ( c ) =>
							set( 'gift_card_delivery_link', c ? 'yes' : 'no' )
						}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Printable card',
							'thought-bulb-loyalty-rewards'
						) }
						help={ __(
							'The buyer can print the card to hand over in person.',
							'thought-bulb-loyalty-rewards'
						) }
						checked={ on( 'gift_card_delivery_print' ) }
						onChange={ ( c ) =>
							set( 'gift_card_delivery_print', c ? 'yes' : 'no' )
						}
					/>
				</div>
				<p className="tblr-muted">
					{ __(
						'Every card also has its link on the order confirmation, in the buyer’s order email and in the gift card email, so a card sent by email can be printed too.',
						'thought-bulb-loyalty-rewards'
					) }
				</p>
			</Section>

			<Section
				id="settings-gift-designs"
				title={ __( 'Card designs', 'thought-bulb-loyalty-rewards' ) }
				description={ __(
					'Buyers pick one on the product page. It is used in the gift card email, on the gift link and on the printed card. Add your own image (a wide picture works best) or just a colour and a title.',
					'thought-bulb-loyalty-rewards'
				) }
			>
				{ enabledCount === 0 && (
					<Notice status="warning" isDismissible={ false }>
						{ __(
							'All designs are switched off, so cards use the first one.',
							'thought-bulb-loyalty-rewards'
						) }
					</Notice>
				) }
				<ul className="tblr-designs">
					{ designs.map( ( d, i ) => (
						<li
							key={ d.id || i }
							className={
								'tblr-design' +
								( d.enabled === 'no' ? ' is-off' : '' )
							}
						>
							<CardPreview
								design={ d }
								image={ d.image ? images[ d.image ] : '' }
							/>
							<div className="tblr-design__fields">
								<TextControl
									__nextHasNoMarginBottom
									__next40pxDefaultSize
									label={ __(
										'Title on the card',
										'thought-bulb-loyalty-rewards'
									) }
									value={ d.title || '' }
									maxLength={ 60 }
									onChange={ ( v ) =>
										update( i, { title: v } )
									}
								/>
								<ColorField
									label={ __(
										'Colour',
										'thought-bulb-loyalty-rewards'
									) }
									value={ d.color || '' }
									onChange={ ( v ) =>
										update( i, { color: v } )
									}
								/>
								<div className="tblr-design__image">
									<Button
										variant="secondary"
										size="compact"
										onClick={ () =>
											pickImage( ( id, url ) => {
												setImages( {
													...images,
													[ id ]: url,
												} );
												update( i, { image: id } );
											} )
										}
									>
										{ d.image
											? __(
													'Change image',
													'thought-bulb-loyalty-rewards'
											  )
											: __(
													'Add image',
													'thought-bulb-loyalty-rewards'
											  ) }
									</Button>
									{ !! d.image && (
										<Button
											variant="tertiary"
											size="compact"
											onClick={ () =>
												update( i, { image: 0 } )
											}
										>
											{ __(
												'Remove image',
												'thought-bulb-loyalty-rewards'
											) }
										</Button>
									) }
								</div>
								<ToggleControl
									__nextHasNoMarginBottom
									label={ __(
										'Offer this design',
										'thought-bulb-loyalty-rewards'
									) }
									checked={ d.enabled !== 'no' }
									onChange={ ( c ) =>
										update( i, {
											enabled: c ? 'yes' : 'no',
										} )
									}
								/>
							</div>
							<div className="tblr-design__order">
								<Button
									icon={ arrowUp }
									size="small"
									label={ sprintf(
										/* translators: %s: design title */
										__(
											'Move %s up',
											'thought-bulb-loyalty-rewards'
										),
										d.title || d.id
									) }
									disabled={ i === 0 }
									accessibleWhenDisabled
									onClick={ () => move( i, -1 ) }
								/>
								<Button
									icon={ arrowDown }
									size="small"
									label={ sprintf(
										/* translators: %s: design title */
										__(
											'Move %s down',
											'thought-bulb-loyalty-rewards'
										),
										d.title || d.id
									) }
									disabled={ i === designs.length - 1 }
									accessibleWhenDisabled
									onClick={ () => move( i, 1 ) }
								/>
								<Button
									icon={ trash }
									size="small"
									isDestructive
									label={ sprintf(
										/* translators: %s: design title */
										__(
											'Remove %s',
											'thought-bulb-loyalty-rewards'
										),
										d.title || d.id
									) }
									onClick={ () =>
										set(
											'gift_card_designs',
											designs.filter(
												( x, n ) => n !== i
											)
										)
									}
								/>
							</div>
						</li>
					) ) }
				</ul>
				{ designs.length < MAX_DESIGNS && (
					<Button
						variant="secondary"
						onClick={ () =>
							set( 'gift_card_designs', [
								...designs,
								{
									id: 'custom-' + Date.now().toString( 36 ),
									title: '',
									color: '#1f2937',
									image: 0,
									enabled: 'yes',
								},
							] )
						}
					>
						{ __( 'Add a design', 'thought-bulb-loyalty-rewards' ) }
					</Button>
				) }
			</Section>
		</>
	);
}
