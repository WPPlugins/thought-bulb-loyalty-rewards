/**
 * Daily (or weekly, for long periods) points earned vs redeemed.
 * Plain SVG: two 2px lines on one axis, a legend, a crosshair tooltip that
 * follows the pointer or the arrow keys, and a table for screen readers.
 */
import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useRef, useState } from '@wordpress/element';
import { num } from '../components';

const SERIES = () => [
	{
		key: 'earned',
		color: '#2a78d6',
		label: __( 'Earned', 'thought-bulb-loyalty-rewards' ),
	},
	{
		key: 'redeemed',
		color: '#eb6834',
		label: __( 'Redeemed', 'thought-bulb-loyalty-rewards' ),
	},
];
const HEIGHT = 240;
const PAD = { top: 12, right: 16, bottom: 28, left: 56 };

/**
 * Sum days into weeks when there are too many points to read.
 *
 * @param {Array} rows
 */
function bucket( rows ) {
	if ( rows.length <= 92 ) {
		return rows.map( ( r ) => ( { ...r, end: r.date } ) );
	}
	const out = [];
	for ( let i = 0; i < rows.length; i += 7 ) {
		const week = rows.slice( i, i + 7 );
		out.push( {
			date: week[ 0 ].date,
			end: week[ week.length - 1 ].date,
			earned: week.reduce( ( s, r ) => s + r.earned, 0 ),
			redeemed: week.reduce( ( s, r ) => s + r.redeemed, 0 ),
		} );
	}
	return out;
}

/**
 * A "nice" axis maximum and step (1, 2, 5 × 10^n).
 *
 * @param {number} max
 */
function niceScale( max ) {
	if ( max <= 0 ) {
		return { top: 10, step: 5 };
	}
	const rough = max / 4;
	// Points are whole numbers: never a step below 1.
	const pow = Math.max(
		1,
		Math.pow( 10, Math.floor( Math.log10( rough ) ) )
	);
	const step = [ 1, 2, 5, 10 ]
		.map( ( m ) => m * pow )
		.find( ( s ) => s >= rough );
	return { top: Math.ceil( max / step ) * step, step };
}

function fmtDate( ymd, long ) {
	const d = new Date( ymd + 'T00:00:00' );
	return d.toLocaleDateString( undefined, {
		day: 'numeric',
		month: 'short',
		...( long ? { year: 'numeric' } : {} ),
	} );
}

export default function TrendChart( { series } ) {
	const wrap = useRef();
	const [ width, setWidth ] = useState( 800 );
	const [ hover, setHover ] = useState( null );

	useEffect( () => {
		if ( ! wrap.current || ! window.ResizeObserver ) {
			return;
		}
		const ro = new window.ResizeObserver( ( [ entry ] ) =>
			setWidth( Math.max( 280, Math.floor( entry.contentRect.width ) ) )
		);
		ro.observe( wrap.current );
		return () => ro.disconnect();
	}, [] );

	const rows = bucket( series );
	if ( ! rows.length ) {
		return null;
	}
	const lines = SERIES();
	const weekly = rows.length !== series.length;
	const max = Math.max(
		0,
		...rows.map( ( r ) => Math.max( r.earned, r.redeemed ) )
	);
	const { top, step } = niceScale( max );
	const w = width - PAD.left - PAD.right;
	const h = HEIGHT - PAD.top - PAD.bottom;
	const x = ( i ) =>
		PAD.left +
		( rows.length === 1 ? w / 2 : ( i / ( rows.length - 1 ) ) * w );
	const y = ( v ) => PAD.top + h - ( v / top ) * h;
	const ticks = [];
	for ( let i = 0; i * step <= top; i++ ) {
		ticks.push( i * step );
	}
	// About six date labels, whatever the width.
	const every = Math.max(
		1,
		Math.ceil( rows.length / Math.max( 2, Math.floor( w / 110 ) ) )
	);
	const path = ( key ) =>
		rows
			.map(
				( r, i ) =>
					( i ? 'L' : 'M' ) +
					x( i ).toFixed( 1 ) +
					' ' +
					y( r[ key ] ).toFixed( 1 )
			)
			.join( ' ' );

	const pick = ( clientX ) => {
		const box = wrap.current.getBoundingClientRect();
		const px = clientX - box.left - PAD.left;
		const i = Math.round( ( px / w ) * ( rows.length - 1 ) );
		setHover( Math.max( 0, Math.min( rows.length - 1, i ) ) );
	};
	const onKey = ( e ) => {
		if ( e.key === 'ArrowLeft' || e.key === 'ArrowRight' ) {
			e.preventDefault();
			const d = e.key === 'ArrowLeft' ? -1 : 1;
			setHover( ( hv ) =>
				Math.max(
					0,
					Math.min(
						rows.length - 1,
						hv === null ? rows.length - 1 : hv + d
					)
				)
			);
		} else if ( e.key === 'Escape' ) {
			setHover( null );
		}
	};
	const label = ( r ) =>
		weekly && r.end !== r.date
			? sprintf(
					/* translators: 1: start date, 2: end date */
					__( '%1$s – %2$s', 'thought-bulb-loyalty-rewards' ),
					fmtDate( r.date ),
					fmtDate( r.end, true )
			  )
			: fmtDate( r.date, true );
	const hv = hover !== null ? rows[ hover ] : null;
	const valueText = ( r ) =>
		sprintf(
			/* translators: 1: date, 2: points earned, 3: points redeemed */
			__(
				'%1$s: %2$s earned, %3$s redeemed',
				'thought-bulb-loyalty-rewards'
			),
			label( r ),
			num( r.earned ),
			num( r.redeemed )
		);
	const tipLeft = hv ? Math.min( Math.max( x( hover ), 90 ), width - 90 ) : 0;

	return (
		<div className="tblr-chart">
			<ul className="tblr-chart__legend">
				{ lines.map( ( s ) => (
					<li key={ s.key }>
						<span
							className="tblr-chart__swatch"
							style={ { background: s.color } }
						/>
						{ s.label }
					</li>
				) ) }
				{ weekly && (
					<li className="tblr-muted">
						{ __(
							'Weekly totals',
							'thought-bulb-loyalty-rewards'
						) }
					</li>
				) }
			</ul>
			<div
				className="tblr-chart__plot"
				ref={ wrap }
				onPointerMove={ ( e ) => pick( e.clientX ) }
				onPointerLeave={ () => setHover( null ) }
				onKeyDown={ onKey }
				onBlur={ () => setHover( null ) }
				tabIndex={ 0 }
				role="slider"
				aria-valuemin={ 0 }
				aria-valuemax={ rows.length - 1 }
				aria-valuenow={ hover === null ? rows.length - 1 : hover }
				aria-valuetext={ valueText(
					rows[ hover === null ? rows.length - 1 : hover ]
				) }
				aria-label={ sprintf(
					/* translators: 1: points earned, 2: points redeemed */
					__(
						'Chart of points earned (%1$s in total) and redeemed (%2$s in total). Use the left and right arrow keys to read each day.',
						'thought-bulb-loyalty-rewards'
					),
					num( rows.reduce( ( s, r ) => s + r.earned, 0 ) ),
					num( rows.reduce( ( s, r ) => s + r.redeemed, 0 ) )
				) }
			>
				<svg width={ width } height={ HEIGHT } aria-hidden="true">
					{ ticks.map( ( t ) => (
						<g key={ t }>
							<line
								x1={ PAD.left }
								x2={ width - PAD.right }
								y1={ y( t ) }
								y2={ y( t ) }
								className={
									t === 0
										? 'tblr-chart__base'
										: 'tblr-chart__grid'
								}
							/>
							<text
								x={ PAD.left - 8 }
								y={ y( t ) }
								dy="0.32em"
								textAnchor="end"
								className="tblr-chart__tick"
							>
								{ num( t ) }
							</text>
						</g>
					) ) }
					{ rows.map(
						( r, i ) =>
							i % every === 0 && (
								<text
									key={ r.date }
									x={ x( i ) }
									y={ HEIGHT - 8 }
									textAnchor={ i === 0 ? 'start' : 'middle' }
									className="tblr-chart__tick"
								>
									{ fmtDate( r.date ) }
								</text>
							)
					) }
					{ hv && (
						<line
							x1={ x( hover ) }
							x2={ x( hover ) }
							y1={ PAD.top }
							y2={ PAD.top + h }
							className="tblr-chart__cross"
						/>
					) }
					{ lines.map( ( s ) => (
						<path
							key={ s.key }
							d={ path( s.key ) }
							fill="none"
							stroke={ s.color }
							strokeWidth="2"
							strokeLinejoin="round"
							strokeLinecap="round"
						/>
					) ) }
					{ hv &&
						lines.map( ( s ) => (
							<circle
								key={ s.key }
								cx={ x( hover ) }
								cy={ y( hv[ s.key ] ) }
								r="4.5"
								fill={ s.color }
								stroke="#fff"
								strokeWidth="2"
							/>
						) ) }
				</svg>
				{ hv && (
					<div
						className="tblr-chart__tip"
						style={ { left: tipLeft } }
						aria-live="polite"
					>
						<strong>{ label( hv ) }</strong>
						{ lines.map( ( s ) => (
							<span key={ s.key } className="tblr-chart__tiprow">
								<span
									className="tblr-chart__swatch"
									style={ { background: s.color } }
								/>
								{ s.label }
								<b>{ num( hv[ s.key ] ) }</b>
							</span>
						) ) }
					</div>
				) }
			</div>
			<table className="screen-reader-text">
				<caption>
					{ __(
						'Points earned and redeemed',
						'thought-bulb-loyalty-rewards'
					) }
				</caption>
				<thead>
					<tr>
						<th scope="col">
							{ __( 'Date', 'thought-bulb-loyalty-rewards' ) }
						</th>
						{ lines.map( ( s ) => (
							<th scope="col" key={ s.key }>
								{ s.label }
							</th>
						) ) }
					</tr>
				</thead>
				<tbody>
					{ rows.map( ( r ) => (
						<tr key={ r.date }>
							<th scope="row">{ label( r ) }</th>
							<td>{ num( r.earned ) }</td>
							<td>{ num( r.redeemed ) }</td>
						</tr>
					) ) }
				</tbody>
			</table>
		</div>
	);
}
