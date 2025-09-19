/**
 * AdPresso - Main React Application Entry Point
 * ============================================
 *
 * This file is the root of the React application. It finds the host element
 * in the DOM (rendered by PHP) and mounts the main <App /> component into it.
 */

// Import React and ReactDOM, which are provided by WordPress as dependencies.
import './scss/main.scss';

// Import React and ReactDOM, which are provided by WordPress as dependencies.
import {render} from '@wordpress/element';
import App from './App';

// Find the root DOM element that our PHP screen class renders.
const rootElement = document.getElementById( 'adpresso-react-app-root' );

// Ensure the root element exists before trying to render the app.
if ( rootElement ) {
	// Use the `render` function from @wordpress/element.
	render( <App/>, rootElement );
} else {
	console.error( 'AdPresso React App: Could not find the root element #adpresso-react-app-root. App cannot be mounted.' );
}

