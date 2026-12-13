/**
 * Admin app entry.
 *
 * Add-ons (Pro) load after this script and register `tblr.admin.*` filters.
 * Rendering once the document has loaded means every footer script has
 * already run, so the first render includes their tabs.
 */
import { createRoot } from '@wordpress/element';
import App from './admin/App';
import './admin/admin.scss';

function start() {
	const el = document.getElementById( 'tblr-admin-app' );
	if ( el ) {
		createRoot( el ).render( <App /> );
	}
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', start );
} else {
	start();
}
