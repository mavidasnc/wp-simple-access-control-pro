/**
 * Entry point dell'app di configurazione dell'area riservata.
 *
 * Monta l'app nel contenitore stampato da ReservedAreaMenu::render().
 */
import { createRoot } from '@wordpress/element';
import domReady from '@wordpress/dom-ready';

import App from './App';
import '../../../scss/admin/reserved-area-config.scss';

domReady( () => {
	const container = document.getElementById( 'wpsac-reserved-area-app' );

	if ( container ) {
		createRoot( container ).render( <App /> );
	}
} );
