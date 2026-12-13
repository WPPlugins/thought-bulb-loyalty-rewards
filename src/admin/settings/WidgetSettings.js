/**
 * Settings → Rewards launcher: the floating button and panel on the
 * storefront, with a live preview.
 */
import { __, sprintf } from '@wordpress/i18n';
import { RawHTML, createInterpolateElement } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import {
	Button,
	ColorIndicator,
	ColorPicker,
	Dropdown,
	Notice,
	RangeControl,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { Section, config, money } from '../components';

const ICONS = [
	'gift',
	'star',
	'trophy',
	'crown',
	'heart',
	'coin',
	'tag',
	'sparkle',
];

function iconLabel( name ) {
	return (
		{
			gift: __( 'Gift', 'thought-bulb-loyalty-rewards' ),
			star: __( 'Star', 'thought-bulb-loyalty-rewards' ),
			trophy: __( 'Trophy', 'thought-bulb-loyalty-rewards' ),
			crown: __( 'Crown', 'thought-bulb-loyalty-rewards' ),
			heart: __( 'Heart', 'thought-bulb-loyalty-rewards' ),
			coin: __( 'Coin', 'thought-bulb-loyalty-rewards' ),
			tag: __( 'Tag', 'thought-bulb-loyalty-rewards' ),
			sparkle: __( 'Sparkle', 'thought-bulb-loyalty-rewards' ),
		}[ name ] || name
	);
}

/**
 * Relative luminance of a #rgb / #rrggbb colour (WCAG 2).
 *
 * @param {string} hex
 */
function luminance( hex ) {
	let h = String( hex || '' ).replace( '#', '' );
	if ( h.length === 3 ) {
		h = h
			.split( '' )
			.map( ( c ) => c + c )
			.join( '' );
	}
	if ( ! /^[0-9a-f]{6}$/i.test( h ) ) {
		return null;
	}
	const [ r, g, b ] = [ 0, 2, 4 ].map( ( i ) => {
		const c = parseInt( h.slice( i, i + 2 ), 16 ) / 255;
		return c <= 0.03928
			? c / 12.92
			: Math.pow( ( c + 0.055 ) / 1.055, 2.4 );
	} );
	return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

/**
 * Contrast ratio of two colours, or null if one is invalid.
 *
 * @param {string} a
 * @param {string} b
 */
export function contrast( a, b ) {
	const la = luminance( a );
	const lb = luminance( b );
	if ( la === null || lb === null ) {
		return null;
	}
	return ( Math.max( la, lb ) + 0.05 ) / ( Math.min( la, lb ) + 0.05 );
}

/**
 * Black or white text, whichever reads better (same rule as the storefront).
 *
 * @param {string} hex
 */
function readableOn( hex ) {
	const l = luminance( hex );
	if ( l === null ) {
		return '#ffffff';
	}
	return 1.05 / ( l + 0.05 ) >= ( l + 0.05 ) / 0.05 ? '#ffffff' : '#111111';
}

/**
 * Colour setting: swatch button with a picker, plus a hex field.
 *
 * @param {Object}   props
 * @param {string}   props.label
 * @param {string}   props.value
 * @param {Function} props.onChange
 */
export function ColorField( { label, value, onChange } ) {
	return (
		<div className="tblr-color">
			<Dropdown
				popoverProps={ { placement: 'bottom-start' } }
				renderToggle={ ( { isOpen, onToggle } ) => (
					<Button
						className="tblr-color__toggle"
						onClick={ onToggle }
						aria-expanded={ isOpen }
						label={ sprintf(
							/* translators: %s: setting name, e.g. "Launcher background" */
							__(
								'Pick a colour: %s',
								'thought-bulb-loyalty-rewards'
							),
							label
						) }
					>
						<ColorIndicator colorValue={ value } />
					</Button>
				) }
				renderContent={ () => (
					<ColorPicker
						color={ value }
						enableAlpha={ false }
						onChange={ ( c ) => onChange( c ) }
					/>
				) }
			/>
			<TextControl
				__nextHasNoMarginBottom
				__next40pxDefaultSize
				label={ label }
				value={ value || '' }
				maxLength={ 7 }
				onChange={ ( v ) =>
					onChange( v.startsWith( '#' ) || v === '' ? v : '#' + v )
				}
			/>
		</div>
	);
}

/**
 * Root style for the preview (same custom properties as the storefront).
 *
 * @param {Object}  v      Settings.
 * @param {boolean} mobile Use the phone offsets.
 */
function rootStyle( v, mobile ) {
	const px = ( n ) => Math.max( 0, Math.min( 200, Number( n ) || 0 ) ) + 'px';
	const radius = Math.max(
		0,
		Math.min( 32, Number( v.widget_radius ) || 0 )
	);
	return {
		'--tblr-w-bg': v.widget_bg,
		'--tblr-w-fg': v.widget_fg,
		'--tblr-w-accent': v.widget_accent,
		'--tblr-w-accent-fg': readableOn( v.widget_accent ),
		...( /^#[0-9a-f]{3}([0-9a-f]{3})?$/i.test( v.widget_join_bg || '' )
			? {
					'--tblr-w-join-bg': v.widget_join_bg,
					'--tblr-w-join-fg': readableOn( v.widget_join_bg ),
			  }
			: {} ),
		'--tblr-w-radius': radius >= 32 ? '999px' : radius + 'px',
		'--tblr-w-bottom': px(
			mobile ? v.widget_offset_bottom_m : v.widget_offset_bottom
		),
		'--tblr-w-side': px(
			mobile ? v.widget_offset_side_m : v.widget_offset_side
		),
	};
}

function rootClass( v ) {
	return [
		'tblr-w',
		'tblr-w--float',
		v.widget_position === 'left' ? 'tblr-w--left' : 'tblr-w--right',
		'tblr-w--' + ( v.widget_size || 'medium' ),
		'tblr-w--' +
			String( v.widget_style || 'icon_text' ).replace( '_', '-' ),
		v.widget_shadow === 'yes' ? 'tblr-w--shadow' : '',
	].join( ' ' );
}

function Launcher( { v } ) {
	const icons = config.widgetIcons || {};
	const style = v.widget_style || 'icon_text';
	return (
		<span className="tblr-w__launcher" aria-hidden="true">
			{ style !== 'text' && (
				<span className="tblr-w__launcher-icon">
					<RawHTML>{ icons[ v.widget_icon ] || icons.gift }</RawHTML>
				</span>
			) }
			{ style !== 'icon' && (
				<span className="tblr-w__launcher-text">
					{ v.widget_label }
				</span>
			) }
		</span>
	);
}

/**
 * Live preview: a page with the open panel and launcher, and a phone with the
 * closed launcher.
 *
 * @param {Object}   props
 * @param {Object}   props.v
 * @param {Function} props.pts
 */
function WidgetPreview( { v, pts } ) {
	const title = v.widget_title || config.siteName || '';
	/**
	 * Whether the preview uses points wording. Add-ons that give points
	 * another way (Pro cashback tiers) turn it on.
	 *
	 * @param {boolean} on     Points earning or spending is on.
	 * @param {Object}  values Settings being edited.
	 */
	const pointsOn = !! applyFilters(
		'tblr.admin.previewPointsEnabled',
		v.earn_enabled === 'yes' || v.redeem_points_enabled === 'yes',
		v
	);
	/**
	 * Rows an add-on adds to "Ways to earn" in the preview (Pro: cashback
	 * tiers), like the storefront `tblr_panel_earn_actions` filter.
	 *
	 * @param {Array}    rows   Rows: { title, desc }.
	 * @param {Object}   values Settings being edited.
	 * @param {Function} pts    Formats a number of points ("50 points").
	 */
	const extra = applyFilters( 'tblr.admin.previewEarnActions', [], v, pts );
	const earnRows = ( Array.isArray( extra ) ? extra : [] ).filter(
		( r ) => r && r.title
	);
	const layout = v.widget_layout || 'tabs';
	let heading = '';
	if ( layout !== 'tabs' ) {
		heading =
			v.widget_list_heading ||
			( layout === 'earn_list'
				? __( 'Ways to earn', 'thought-bulb-loyalty-rewards' )
				: __( 'Your rewards', 'thought-bulb-loyalty-rewards' ) );
	}
	const items = earnRows.length
		? earnRows
				.slice( 0, 3 )
				.map( ( r ) => ( { title: r.title, desc: r.desc || '' } ) )
		: [
				{
					title: sprintf(
						/* translators: %s: social network name, e.g. Instagram */
						__( 'Follow us on %s', 'thought-bulb-loyalty-rewards' ),
						'Instagram'
					),
					action: __( 'Follow', 'thought-bulb-loyalty-rewards' ),
				},
		  ];
	return (
		<div className="tblr-wprev" aria-hidden="true">
			<div className="tblr-wprev__page">
				<span className="tblr-wprev__caption">
					{ __( 'Desktop', 'thought-bulb-loyalty-rewards' ) }
				</span>
				<div
					className={ rootClass( v ) }
					style={ rootStyle( v, false ) }
				>
					<Launcher v={ v } />
					<div className="tblr-w__panel">
						<div className="tblr-w__body">
							<div className="tblr-w__head">
								<p className="tblr-w__eyebrow">
									{ v.widget_eyebrow || v.widget_label }
								</p>
								<p className="tblr-w__title">{ title }</p>
								<p className="tblr-w__balance-label">
									{ pointsOn
										? __(
												'Your points',
												'thought-bulb-loyalty-rewards'
										  )
										: __(
												'Your store credit',
												'thought-bulb-loyalty-rewards'
										  ) }
								</p>
								<p className="tblr-w__balance">
									{ pointsOn ? pts( 1250 ) : money( 15 ) }
								</p>
								<span className="tblr-w__btn tblr-w__btn--primary">
									{ __(
										'Join now',
										'thought-bulb-loyalty-rewards'
									) }
								</span>
							</div>
							<div className="tblr-w__content">
								<div className="tblr-w__card">
									{ layout !== 'tabs' && (
										<p className="tblr-w__card-title">
											{ heading }
										</p>
									) }
									{ layout === 'tabs' && (
										<div className="tblr-w__tabs">
											<span
												className="tblr-w__tab"
												aria-selected="true"
											>
												{ __(
													'Ways to earn',
													'thought-bulb-loyalty-rewards'
												) }
											</span>
											<span className="tblr-w__tab">
												{ __(
													'Ways to redeem',
													'thought-bulb-loyalty-rewards'
												) }
											</span>
										</div>
									) }
									{ items.map( ( item, i ) => (
										<div className="tblr-w__item" key={ i }>
											<span className="tblr-w__item-text">
												<span className="tblr-w__item-title">
													{ item.title }
												</span>
												{ item.desc && (
													<span className="tblr-w__item-desc">
														{ item.desc }
													</span>
												) }
											</span>
											{ item.action && (
												<span className="tblr-w__action">
													{ item.action }
												</span>
											) }
										</div>
									) ) }
								</div>
							</div>
							{ v.widget_credit === 'yes' && (
								<p className="tblr-w__powered">
									<span>
										{ createInterpolateElement(
											sprintf(
												/* translators: %s: "Thought Bulb", the plugin maker's name. */
												__(
													'Powered by %s',
													'thought-bulb-loyalty-rewards'
												),
												'<b>Thought Bulb</b>'
											),
											{
												b: (
													<span className="tblr-w__powered-name" />
												),
											}
										) }
									</span>
								</p>
							) }
						</div>
					</div>
				</div>
			</div>
			<div className="tblr-wprev__phone">
				<span className="tblr-wprev__caption">
					{ __( 'Phone', 'thought-bulb-loyalty-rewards' ) }
				</span>
				<div
					className={ rootClass( v ) }
					style={ rootStyle( v, true ) }
				>
					<Launcher v={ v } />
				</div>
			</div>
		</div>
	);
}

export default function WidgetSettings( { values: v, set, pts } ) {
	const on = v.widget_enabled === 'yes';
	const ratio = contrast( v.widget_bg, v.widget_fg );
	const offset = ( key, label ) => (
		<RangeControl
			__nextHasNoMarginBottom
			__next40pxDefaultSize
			label={ label }
			value={ Number( v[ key ] ) || 0 }
			min={ 0 }
			max={ 200 }
			onChange={ ( n ) => set( key, n === undefined ? 0 : n ) }
		/>
	);
	return (
		<Section
			id="settings-widget"
			title={ __( 'Rewards launcher', 'thought-bulb-loyalty-rewards' ) }
			description={ __(
				'A floating Rewards button on your store. It opens a panel with the customer’s points, ways to earn and redeem, their referral link and, with Pro, VIP tiers. Put the same panel on any page with the [tblr_rewards_panel] shortcode.',
				'thought-bulb-loyalty-rewards'
			) }
			help="widget"
		>
			<div className="tblr-fields">
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __(
						'Show the rewards launcher on the storefront',
						'thought-bulb-loyalty-rewards'
					) }
					checked={ on }
					onChange={ ( c ) =>
						set( 'widget_enabled', c ? 'yes' : 'no' )
					}
				/>
			</div>
			<div className="tblr-fields tblr-fields--3">
				<SelectControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __( 'Show on', 'thought-bulb-loyalty-rewards' ) }
					value={ v.widget_pages }
					disabled={ ! on }
					options={ [
						{
							value: 'all',
							label: __(
								'All pages',
								'thought-bulb-loyalty-rewards'
							),
						},
						{
							value: 'no_cart_checkout',
							label: __(
								'All pages except cart and checkout',
								'thought-bulb-loyalty-rewards'
							),
						},
					] }
					onChange={ ( x ) => set( 'widget_pages', x ) }
				/>
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __(
						'Button text',
						'thought-bulb-loyalty-rewards'
					) }
					value={ v.widget_label || '' }
					maxLength={ 30 }
					onChange={ ( x ) => set( 'widget_label', x ) }
				/>
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __(
						'Program name',
						'thought-bulb-loyalty-rewards'
					) }
					help={ __(
						'Shown at the top of the panel. Empty uses your site name.',
						'thought-bulb-loyalty-rewards'
					) }
					placeholder={ config.siteName }
					value={ v.widget_title || '' }
					maxLength={ 60 }
					onChange={ ( x ) => set( 'widget_title', x ) }
				/>
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __(
						'Text above the program name',
						'thought-bulb-loyalty-rewards'
					) }
					help={ __(
						'For example “Welcome to”. Empty uses the button text.',
						'thought-bulb-loyalty-rewards'
					) }
					placeholder={ v.widget_label }
					value={ v.widget_eyebrow || '' }
					maxLength={ 40 }
					onChange={ ( x ) => set( 'widget_eyebrow', x ) }
				/>
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __(
						'Text for visitors who are not signed in',
						'thought-bulb-loyalty-rewards'
					) }
					help={ __(
						'Shown above the Join now button. Empty uses the default for your program (points, cashback or store credit).',
						'thought-bulb-loyalty-rewards'
					) }
					value={ v.widget_guest_text || '' }
					maxLength={ 160 }
					onChange={ ( x ) => set( 'widget_guest_text', x ) }
				/>
				<SelectControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __(
						'Ways to earn and redeem',
						'thought-bulb-loyalty-rewards'
					) }
					value={ v.widget_layout || 'tabs' }
					options={ [
						{
							value: 'tabs',
							label: __(
								'Two tabs: earn and redeem',
								'thought-bulb-loyalty-rewards'
							),
						},
						{
							value: 'list',
							label: __(
								'One list with a heading',
								'thought-bulb-loyalty-rewards'
							),
						},
						{
							value: 'earn_list',
							label: __(
								'One list, ways to earn only',
								'thought-bulb-loyalty-rewards'
							),
						},
					] }
					onChange={ ( x ) => set( 'widget_layout', x ) }
				/>
				{ ( v.widget_layout || 'tabs' ) !== 'tabs' && (
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __(
							'List heading',
							'thought-bulb-loyalty-rewards'
						) }
						placeholder={
							v.widget_layout === 'earn_list'
								? __(
										'Ways to earn',
										'thought-bulb-loyalty-rewards'
								  )
								: __(
										'Your rewards',
										'thought-bulb-loyalty-rewards'
								  )
						}
						value={ v.widget_list_heading || '' }
						maxLength={ 60 }
						onChange={ ( x ) => set( 'widget_list_heading', x ) }
					/>
				) }
			</div>

			<h3 className="tblr-subhead">
				{ __( 'Appearance', 'thought-bulb-loyalty-rewards' ) }
			</h3>
			<div className="tblr-widget-design">
				<div className="tblr-widget-design__controls">
					<div className="tblr-fields tblr-fields--3">
						<SelectControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __(
								'Position',
								'thought-bulb-loyalty-rewards'
							) }
							value={ v.widget_position }
							options={ [
								{
									value: 'right',
									label: __(
										'Bottom right',
										'thought-bulb-loyalty-rewards'
									),
								},
								{
									value: 'left',
									label: __(
										'Bottom left',
										'thought-bulb-loyalty-rewards'
									),
								},
							] }
							onChange={ ( x ) => set( 'widget_position', x ) }
						/>
						<SelectControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __(
								'Button style',
								'thought-bulb-loyalty-rewards'
							) }
							value={ v.widget_style }
							options={ [
								{
									value: 'icon_text',
									label: __(
										'Icon and text',
										'thought-bulb-loyalty-rewards'
									),
								},
								{
									value: 'icon',
									label: __(
										'Icon only',
										'thought-bulb-loyalty-rewards'
									),
								},
								{
									value: 'text',
									label: __(
										'Text only',
										'thought-bulb-loyalty-rewards'
									),
								},
							] }
							onChange={ ( x ) => set( 'widget_style', x ) }
						/>
						<SelectControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __(
								'Size',
								'thought-bulb-loyalty-rewards'
							) }
							value={ v.widget_size }
							options={ [
								{
									value: 'small',
									label: __(
										'Small',
										'thought-bulb-loyalty-rewards'
									),
								},
								{
									value: 'medium',
									label: __(
										'Medium',
										'thought-bulb-loyalty-rewards'
									),
								},
								{
									value: 'large',
									label: __(
										'Large',
										'thought-bulb-loyalty-rewards'
									),
								},
							] }
							onChange={ ( x ) => set( 'widget_size', x ) }
						/>
					</div>

					<fieldset className="tblr-icon-picker">
						<legend>
							{ __( 'Icon', 'thought-bulb-loyalty-rewards' ) }
						</legend>
						{ ICONS.map( ( name ) => (
							<Button
								key={ name }
								className="tblr-icon-picker__option"
								isPressed={ v.widget_icon === name }
								label={ iconLabel( name ) }
								showTooltip
								disabled={ v.widget_style === 'text' }
								accessibleWhenDisabled
								onClick={ () => set( 'widget_icon', name ) }
							>
								<RawHTML>
									{ ( config.widgetIcons || {} )[ name ] }
								</RawHTML>
							</Button>
						) ) }
					</fieldset>

					<div className="tblr-fields tblr-fields--3">
						<ColorField
							label={ __(
								'Button background',
								'thought-bulb-loyalty-rewards'
							) }
							value={ v.widget_bg }
							onChange={ ( c ) => set( 'widget_bg', c ) }
						/>
						<ColorField
							label={ __(
								'Button text and icon',
								'thought-bulb-loyalty-rewards'
							) }
							value={ v.widget_fg }
							onChange={ ( c ) => set( 'widget_fg', c ) }
						/>
						<ColorField
							label={ __(
								'Panel accent (buttons, tabs)',
								'thought-bulb-loyalty-rewards'
							) }
							value={ v.widget_accent }
							onChange={ ( c ) => set( 'widget_accent', c ) }
						/>
						<ColorField
							label={ __(
								'“Join now” button (empty: default)',
								'thought-bulb-loyalty-rewards'
							) }
							value={ v.widget_join_bg || '' }
							onChange={ ( c ) => set( 'widget_join_bg', c ) }
						/>
					</div>
					{ ratio !== null && ratio < 4.5 && (
						<Notice status="warning" isDismissible={ false }>
							{ sprintf(
								/* translators: %s: contrast ratio, e.g. 2.8 */
								__(
									'The button text and background have a contrast of %s:1, below the 4.5:1 that WCAG AA asks for. Some customers may not be able to read the button.',
									'thought-bulb-loyalty-rewards'
								),
								ratio.toFixed( 1 )
							) }
						</Notice>
					) }

					<div className="tblr-fields">
						<RangeControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __(
								'Corner rounding',
								'thought-bulb-loyalty-rewards'
							) }
							help={ __(
								'0 is square, the highest value makes a pill (or a circle for an icon-only button).',
								'thought-bulb-loyalty-rewards'
							) }
							value={ Number( v.widget_radius ) || 0 }
							min={ 0 }
							max={ 32 }
							onChange={ ( n ) =>
								set( 'widget_radius', n === undefined ? 32 : n )
							}
						/>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Shadow',
								'thought-bulb-loyalty-rewards'
							) }
							checked={ v.widget_shadow === 'yes' }
							onChange={ ( c ) =>
								set( 'widget_shadow', c ? 'yes' : 'no' )
							}
						/>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Show “Powered by Thought Bulb”',
								'thought-bulb-loyalty-rewards'
							) }
							help={ __(
								'A small, muted line at the bottom of the panel linking to the plugin. It helps other stores find it. You can turn it off at any time.',
								'thought-bulb-loyalty-rewards'
							) }
							checked={ v.widget_credit === 'yes' }
							onChange={ ( c ) =>
								set( 'widget_credit', c ? 'yes' : 'no' )
							}
						/>
					</div>

					<div className="tblr-fields tblr-fields--2">
						{ offset(
							'widget_offset_bottom',
							__(
								'Distance from the bottom (px)',
								'thought-bulb-loyalty-rewards'
							)
						) }
						{ offset(
							'widget_offset_side',
							__(
								'Distance from the side (px)',
								'thought-bulb-loyalty-rewards'
							)
						) }
						{ offset(
							'widget_offset_bottom_m',
							__(
								'Phones: distance from the bottom (px)',
								'thought-bulb-loyalty-rewards'
							)
						) }
						{ offset(
							'widget_offset_side_m',
							__(
								'Phones: distance from the side (px)',
								'thought-bulb-loyalty-rewards'
							)
						) }
					</div>
				</div>
				<div className="tblr-widget-design__preview">
					<p className="tblr-muted">
						{ __( 'Live preview', 'thought-bulb-loyalty-rewards' ) }
					</p>
					<WidgetPreview v={ v } pts={ pts } />
				</div>
			</div>
		</Section>
	);
}
