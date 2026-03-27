import {createRoot} from '@wordpress/element';
import ModalApp from './ModalApp';

import './scss/main.scss';

document.addEventListener( 'DOMContentLoaded', () => {
	const rootElement = document.getElementById( 'adpresso-modal-root' );
	if ( rootElement ) {
		const root = createRoot( rootElement );
		root.render( <ModalApp/> );
	}
} );
