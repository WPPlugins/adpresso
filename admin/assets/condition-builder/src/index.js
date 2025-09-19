/**
 * AdPresso - Condition Builder Entry Point
 * ========================================
 *
 * This file is the entry point for the Condition Builder React application.
 * It finds the root DOM element rendered by PHP and mounts the main
 * <ConditionBuilder /> component into it.
 */

import './scss/main.scss';

import { render } from '@wordpress/element';
import ConditionBuilder from './ConditionBuilder';

const rootElement = document.getElementById('adpresso-condition-builder-root');

if (rootElement) {
	// Use the `render` function from @wordpress/element to mount the app.
	render(<ConditionBuilder />, rootElement);
} else {
	// Log an error if the mount point is not found in the DOM.
	console.error('AdPresso Condition Builder: Could not find the root element #adpresso-condition-builder-root. App cannot be mounted.');
}
