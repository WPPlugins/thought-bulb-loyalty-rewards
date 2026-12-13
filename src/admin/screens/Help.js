/**
 * Help guide (renders help-content.js).
 */
import { __ } from '@wordpress/i18n';
import { useEffect, useState } from '@wordpress/element';
import { Section, Rich } from '../components';
import { getHelpSections } from '../help-content';

function Block( { block } ) {
	switch ( block.type ) {
		case 'h3':
			return <Rich as="h3" text={ block.text } />;
		case 'note':
			return (
				<div className="tblr-note">
					<Rich text={ block.text } />
				</div>
			);
		case 'ul':
		case 'ol': {
			const List = block.type;
			return (
				<List>
					{ block.items.map( ( item, i ) => (
						<Rich key={ i } as="li" text={ item } />
					) ) }
				</List>
			);
		}
		case 'table':
			return (
				<table className="widefat striped">
					<thead>
						<tr>
							{ block.head.map( ( h ) => (
								<th key={ h }>{ h }</th>
							) ) }
						</tr>
					</thead>
					<tbody>
						{ block.rows.map( ( row, i ) => (
							<tr key={ i }>
								{ row.map( ( cell, j ) => (
									<Rich key={ j } as="td" text={ cell } />
								) ) }
							</tr>
						) ) }
					</tbody>
				</table>
			);
		default:
			return <Rich as="p" text={ block.text } />;
	}
}

/**
 * Id of the section nearest the top of the screen, tracked with an
 * IntersectionObserver.
 *
 * @param {string[]} ids     Element ids.
 * @param {string}   initial Initially active id.
 */
function useActiveSection( ids, initial ) {
	const [ active, setActive ] = useState( initial || ids[ 0 ] );
	const key = ids.join( ',' );
	useEffect( () => {
		if ( ! window.IntersectionObserver ) {
			return;
		}
		const visible = new Map();
		const observer = new window.IntersectionObserver(
			( entries ) => {
				entries.forEach( ( e ) =>
					visible.set( e.target.id, e.isIntersecting )
				);
				const first = ids.find( ( id ) => visible.get( id ) );
				if ( first ) {
					setActive( first );
				}
			},
			// A band near the top of the screen, below the admin bar.
			{ rootMargin: '-80px 0px -60% 0px' }
		);
		ids.forEach( ( id ) => {
			const el = document.getElementById( id );
			if ( el ) {
				observer.observe( el );
			}
		} );
		return () => observer.disconnect();
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ key ] );
	return [ active, setActive ];
}

export default function Help( { section } ) {
	const sections = getHelpSections();
	const ids = sections.map( ( s ) => 'help-' + s.id );
	const [ active, setActive ] = useActiveSection(
		ids,
		section ? 'help-' + section : null
	);
	useEffect( () => {
		if ( section ) {
			document.getElementById( 'help-' + section )?.scrollIntoView();
		}
	}, [ section ] );
	const jump = ( event, id ) => {
		event.preventDefault();
		const el = document.getElementById( 'help-' + id );
		if ( ! el ) {
			return;
		}
		const reduce = window.matchMedia?.(
			'(prefers-reduced-motion: reduce)'
		).matches;
		el.scrollIntoView( { behavior: reduce ? 'auto' : 'smooth' } );
		const heading = el.querySelector( 'h2' );
		if ( heading ) {
			heading.setAttribute( 'tabindex', '-1' );
			heading.focus( { preventScroll: true } );
		}
		setActive( 'help-' + id );
		window.history.replaceState( null, '', '#/help/' + id );
	};
	return (
		<div className="tblr-help">
			<nav
				className="tblr-toc"
				aria-label={ __(
					'On this page',
					'thought-bulb-loyalty-rewards'
				) }
			>
				<p className="tblr-toc__title">
					{ __( 'On this page', 'thought-bulb-loyalty-rewards' ) }
				</p>
				<ul>
					{ sections.map( ( s ) => (
						<li key={ s.id }>
							<a
								href={ '#/help/' + s.id }
								className={
									active === 'help-' + s.id
										? 'is-active'
										: undefined
								}
								aria-current={
									active === 'help-' + s.id
										? 'location'
										: undefined
								}
								onClick={ ( e ) => jump( e, s.id ) }
							>
								{ s.title }
							</a>
						</li>
					) ) }
				</ul>
			</nav>
			<div className="tblr-help__sections">
				{ sections.map( ( s ) => (
					<Section
						key={ s.id }
						id={ 'help-' + s.id }
						title={ s.title }
					>
						{ s.blocks.map( ( b, i ) => (
							<Block key={ i } block={ b } />
						) ) }
					</Section>
				) ) }
			</div>
		</div>
	);
}
