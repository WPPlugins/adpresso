import { __ } from '@wordpress/i18n';

/**
 * Detects code that waits for a page-lifecycle event (DOMContentLoaded / window.onload / a 'load' listener on window) inside a custom-code field.
 * (Ad Content, Custom Ad Code, Placement Custom Code). All three can be inserted into the page by JavaScript after that event already fired.
 *
 * @param {string} content
 * @param {string} [docsUrl] window.adpressoAdminData.docsUrlScriptLifecycle
 * @returns {{type: string, text: string, link: string|undefined}|null}
 */
export function detectScriptLifecycleWarning( content, docsUrl ) {
	if ( typeof content !== 'string' || content.trim() === '' ) {
		return null;
	}

	const hasLifecycleWait = /DOMContentLoaded|window\.onload|addEventListener\(\s*['"]load['"]/.test( content );
	if ( !hasLifecycleWait ) {
		return null;
	}

	return {
		type: 'warning',
		text: __( 'This code waits for the page to finish loading (DOMContentLoaded/onload). If this ad or code is inserted by JavaScript instead of being part of the initial page, that event may already have happened and your code may never run.', 'adpresso' ),
		link: docsUrl
	};
}
