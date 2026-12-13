/**
 * App shell: brand bar, tab navigation (hash routed so tabs are linkable), screens.
 *
 * Top level is the day-to-day work (Dashboard, Customers, Gift cards) plus
 * Settings and Import. Everything that configures the program lives under
 * Settings, in a side menu grouped by Program, Storefront and Store, so
 * add-on screens (Pro) sit next to the settings they belong with instead of
 * at the end of a long tab row.
 */
import { __ } from '@wordpress/i18n';
import { useEffect, useRef, useState } from '@wordpress/element';
import { addAction, applyFilters, removeAction } from '@wordpress/hooks';
import { Button } from '@wordpress/components';
import { external, help as helpIcon } from '@wordpress/icons';
import { config, brandIcon, ProBadge, navGuard } from './components';
import Dashboard from './screens/Dashboard';
import Customers from './screens/Customers';
import GiftCards from './screens/GiftCards';
import Settings, { CORE_PAGES } from './screens/Settings';
import Import from './screens/Import';
import Help from './screens/Help';

const read = () => window.location.hash.replace( /^#\/?/, '' ) || 'dashboard';

function useRoute() {
	const [ route, setRoute ] = useState( read );
	useEffect( () => {
		let current = read();
		const onHash = () => {
			const next = read();
			// A screen with unsaved changes can keep the user where they are:
			// core settings through navGuard, add-on pages through the
			// `tblr.admin.canLeave` filter (return false to stay).
			if (
				( navGuard.check && ! navGuard.check( next, current ) ) ||
				! applyFilters( 'tblr.admin.canLeave', true, next, current )
			) {
				window.history.replaceState( null, '', '#/' + current );
				return;
			}
			current = next;
			setRoute( next );
		};
		window.addEventListener( 'hashchange', onHash );
		return () => window.removeEventListener( 'hashchange', onHash );
	}, [] );
	return route;
}

/**
 * Re-render when an add-on adds or removes a `tblr.admin.*` filter after the
 * app mounted (e.g. a script that loaded late), so its tabs never go missing.
 */
function useAdminHooks() {
	const [ , setVersion ] = useState( 0 );
	useEffect( () => {
		const onChange = ( hookName ) => {
			if ( String( hookName ).startsWith( 'tblr.admin.' ) ) {
				setVersion( ( v ) => v + 1 );
			}
		};
		addAction( 'hookAdded', 'tblr/admin-app', onChange );
		addAction( 'hookRemoved', 'tblr/admin-app', onChange );
		return () => {
			removeAction( 'hookAdded', 'tblr/admin-app' );
			removeAction( 'hookRemoved', 'tblr/admin-app' );
		};
	}, [] );
}

/**
 * Where add-on tabs that predate the Settings menu belong. Tabs can also say
 * so themselves with `group: 'program' | 'storefront' | 'store'` (and an
 * optional `after`, the page they follow).
 */
const LEGACY_PLACEMENT = {
	rewards: { group: 'program', after: 'redeeming' },
	integrations: { group: 'store', after: 'emails' },
	api: { group: 'store', after: 'integrations' },
	license: { group: 'store', after: 'api' },
};

const SETTINGS_GROUPS = () => [
	{
		name: 'program',
		title: __( 'Program', 'thought-bulb-loyalty-rewards' ),
	},
	{
		name: 'storefront',
		title: __( 'Storefront', 'thought-bulb-loyalty-rewards' ),
	},
	{
		name: 'store',
		title: __( 'Store', 'thought-bulb-loyalty-rewards' ),
	},
];

/**
 * Build the top tabs and the Settings pages from core + add-ons.
 *
 * @param {string} sub   Route segment after the tab.
 * @param {string} extra Route segment after sub.
 */
function useNavigation( sub, extra ) {
	const help = {
		name: 'help',
		title: __( 'Help', 'thought-bulb-loyalty-rewards' ),
		render: () => <Help section={ sub } />,
	};
	const all = applyFilters( 'tblr.admin.tabs', [
		{
			name: 'dashboard',
			title: __( 'Dashboard', 'thought-bulb-loyalty-rewards' ),
			render: () => <Dashboard />,
		},
		{
			name: 'customers',
			title: __( 'Customers', 'thought-bulb-loyalty-rewards' ),
			render: () => <Customers sub={ sub } />,
		},
		{
			name: 'gift-cards',
			title: __( 'Gift cards', 'thought-bulb-loyalty-rewards' ),
			render: () => <GiftCards sub={ sub } extra={ extra } />,
		},
		{
			name: 'settings',
			title: __( 'Settings', 'thought-bulb-loyalty-rewards' ),
			render: null, // Rendered with the side menu below.
		},
		{
			name: 'import',
			title: __( 'Import & Migrate', 'thought-bulb-loyalty-rewards' ),
			render: () => <Import />,
		},
		help,
	] );

	// Core settings pages, then add-on tabs that belong under Settings.
	let pages = CORE_PAGES().map( ( p ) => ( { ...p, core: ! p.render } ) );
	const tabs = [];
	all.forEach( ( t ) => {
		if ( ! t || ! t.name ) {
			return;
		}
		const place = ( t.group && t ) || LEGACY_PLACEMENT[ t.name ] || null;
		if ( place && t.name !== 'settings' ) {
			const page = {
				...t,
				group: place.group,
				after: t.after || place.after,
			};
			const at = pages.findIndex( ( p ) => p.name === page.after );
			// After its anchor, or else at the end of its group.
			let index = at;
			if ( index < 0 ) {
				pages.forEach( ( p, i ) => {
					if ( p.group === page.group ) {
						index = i;
					}
				} );
			}
			pages = [
				...pages.slice( 0, index + 1 ),
				page,
				...pages.slice( index + 1 ),
			];
			return;
		}
		if ( t.name !== 'help' ) {
			tabs.push( t );
		}
	} );
	pages = applyFilters( 'tblr.admin.settingsPages', pages );
	return { tabs, pages, help };
}

/**
 * Settings: side menu grouped by area, and the chosen page.
 *
 * @param {Object} props
 * @param {Array}  props.pages
 * @param {string} props.sub
 */
function SettingsLayout( { pages, sub } ) {
	const page = pages.find( ( p ) => p.name === sub ) || pages[ 0 ];
	const groups = SETTINGS_GROUPS();
	return (
		<div className="tblr-settings-layout">
			<nav
				className="tblr-sidenav"
				aria-label={ __( 'Settings', 'thought-bulb-loyalty-rewards' ) }
			>
				{ groups.map( ( g ) => {
					const items = pages.filter( ( p ) => p.group === g.name );
					if ( ! items.length ) {
						return null;
					}
					return (
						<div className="tblr-sidenav__group" key={ g.name }>
							<h2 className="tblr-sidenav__title">{ g.title }</h2>
							<ul>
								{ items.map( ( p ) => (
									<li key={ p.name }>
										<a
											href={ '#/settings/' + p.name }
											className={
												'tblr-sidenav__link' +
												( p.name === page.name
													? ' is-active'
													: '' )
											}
											aria-current={
												p.name === page.name
													? 'page'
													: undefined
											}
										>
											{ p.title }
											{ p.pro && ! config.isPro && (
												<ProBadge />
											) }
										</a>
									</li>
								) ) }
							</ul>
						</div>
					);
				} ) }
			</nav>
			<div className="tblr-settings-content">
				{ page.core ? (
					// One instance for every core page, so unsaved edits
					// survive moving between them.
					<Settings page={ page.name } />
				) : (
					page.render()
				) }
			</div>
		</div>
	);
}

export default function App() {
	useAdminHooks();
	const route = useRoute();
	const [ tab, sub, extra ] = route.split( '/' );
	const { tabs, pages, help } = useNavigation( sub, extra );

	// Old links (#/rewards, #/license…) open the page in its new place.
	const moved =
		! tabs.some( ( t ) => t.name === tab ) &&
		pages.find( ( p ) => p.name === tab );
	useEffect( () => {
		if ( moved ) {
			window.history.replaceState( null, '', '#/settings/' + tab );
			window.dispatchEvent( new window.HashChangeEvent( 'hashchange' ) );
		}
	}, [ moved, tab ] );

	let active = tabs.find( ( t ) => t.name === tab );
	if ( tab === 'help' ) {
		active = help;
	} else if ( ! active || moved ) {
		active = tabs[ 0 ];
	}
	const settingsPage =
		active.name === 'settings'
			? pages.find( ( p ) => p.name === sub ) || pages[ 0 ]
			: null;

	const pageTitle = settingsPage ? settingsPage.title : '';
	useEffect( () => {
		document.title =
			( pageTitle ? pageTitle + ' ‹ ' : '' ) +
			active.title +
			' ‹ Thought Bulb Loyalty & Rewards';
	}, [ active.title, pageTitle ] );

	// Move keyboard and screen reader focus to the new screen on navigation.
	const main = useRef();
	const first = useRef( true );
	useEffect( () => {
		if ( first.current ) {
			first.current = false;
			return;
		}
		if ( tab !== 'help' && main.current ) {
			main.current.focus( { preventScroll: true } );
			window.scrollTo( 0, 0 );
		}
	}, [ route, tab ] );

	return (
		<div className="tblr-app">
			<header className="tblr-topbar">
				<a className="tblr-brand" href="#/dashboard">
					<span className="tblr-brand__mark">{ brandIcon }</span>
					<span className="tblr-brand__name">
						Thought Bulb Loyalty &amp; Rewards
					</span>
					{ config.isPro && <ProBadge /> }
					<span className="tblr-version">v{ config.version }</span>
				</a>
				<nav
					className="tblr-nav"
					aria-label={ __(
						'Thought Bulb Loyalty & Rewards',
						'thought-bulb-loyalty-rewards'
					) }
				>
					{ tabs.map( ( t ) => (
						<a
							key={ t.name }
							href={ '#/' + t.name }
							className={
								'tblr-nav__link' +
								( t.name === active.name ? ' is-active' : '' )
							}
							aria-current={
								t.name === active.name ? 'page' : undefined
							}
						>
							{ t.title }
							{ t.pro && ! config.isPro && <ProBadge /> }
						</a>
					) ) }
				</nav>
				<div className="tblr-topbar__end">
					<a
						href="#/help"
						className={
							'tblr-topbar__link' +
							( active.name === 'help' ? ' is-active' : '' )
						}
						aria-current={
							active.name === 'help' ? 'page' : undefined
						}
					>
						{ helpIcon }
						{ __( 'Help', 'thought-bulb-loyalty-rewards' ) }
					</a>
					<a
						href={ config.docsUrl }
						target="_blank"
						rel="noopener noreferrer"
						className="tblr-topbar__link"
					>
						{ __( 'Docs', 'thought-bulb-loyalty-rewards' ) }
						{ external }
						<span className="screen-reader-text">
							{ __(
								'(opens in a new tab)',
								'thought-bulb-loyalty-rewards'
							) }
						</span>
					</a>
					{ ! config.isPro && (
						<Button
							variant="secondary"
							size="compact"
							className="tblr-go-pro"
							href={ config.upgradeUrl }
							target="_blank"
						>
							{ __(
								'Pro add-on',
								'thought-bulb-loyalty-rewards'
							) }
							<span className="screen-reader-text">
								{ __(
									'(opens in a new tab)',
									'thought-bulb-loyalty-rewards'
								) }
							</span>
						</Button>
					) }
				</div>
			</header>
			<main className="tblr-main" ref={ main } tabIndex="-1">
				{ settingsPage ? (
					<SettingsLayout pages={ pages } sub={ settingsPage.name } />
				) : (
					active.render()
				) }
			</main>
			<footer className="tblr-footer">
				{ __(
					'Thought Bulb Loyalty & Rewards by',
					'thought-bulb-loyalty-rewards'
				) }{ ' ' }
				<a
					href="https://thoughtbulb.dev"
					target="_blank"
					rel="noopener noreferrer"
				>
					Thought Bulb
				</a>
				{ ' · ' }
				<Button
					variant="link"
					href={ config.supportUrl }
					target="_blank"
					icon={ external }
					iconSize={ 16 }
					iconPosition="right"
				>
					{ __( 'Support', 'thought-bulb-loyalty-rewards' ) }
				</Button>
			</footer>
		</div>
	);
}
