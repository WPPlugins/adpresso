import { createRoot } from '@wordpress/element';
import AppHeader from './AppHeader';

document.addEventListener('DOMContentLoaded', () => {
	const rootElement = document.getElementsByClassName('adpresso-app-container')[0];

	if (rootElement) {
		const { logoUrl } = rootElement.dataset;

		const root = createRoot(rootElement);
		root.render(
			<AppHeader
				logoUrl={logoUrl}
				allColumns={{}}
				visibleColumns={{}}
				setVisibleColumns={() => {}}
			/>
		);
	}
});
