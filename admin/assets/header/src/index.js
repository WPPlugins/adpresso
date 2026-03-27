import { createRoot } from '@wordpress/element';
import AppHeader from './AppHeader';

document.addEventListener('DOMContentLoaded', () => {
	const rootElement = document.getElementsByClassName('adpresso-app-container')[0];

	if (rootElement) {
		// Lies die Daten, die wir im PHP-Div gespeichert haben
		const { logoUrl } = rootElement.dataset;

		const root = createRoot(rootElement);
		root.render(
			<AppHeader
				logoUrl={logoUrl}
				// Für die PHP-Seite brauchen wir die Spalten-Optionen nicht
				allColumns={{}}
				visibleColumns={{}}
				setVisibleColumns={() => {}}
			/>
		);
	}
});
