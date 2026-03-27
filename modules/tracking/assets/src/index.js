import {render} from '@wordpress/element';
import StatisticsApp from './StatisticsApp';

const rootElement = document.getElementById( 'adpresso-analytics-app-root' );

if ( rootElement ) {
	render( <StatisticsApp/>, rootElement );
} else {
	console.error( 'AdPresso Analytics: Could not find root element to mount app...' );
}
