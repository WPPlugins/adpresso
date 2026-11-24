import {createRoot} from '@wordpress/element';
import {DashboardApp} from './DashboardApp';
import {getData} from './utils';
import './dashboard.scss';

const mount = () => {
	const root = document.getElementById( 'adpresso-dashboard-root' );
	if ( root && window.adpressoDashboard ) {
		createRoot( root ).render( <DashboardApp data={getData()}/> );
	}
};

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', mount );
} else {
	mount();
}
