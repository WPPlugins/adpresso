import { createRoot } from '@wordpress/element';
import AppHeader from './AppHeader';

document.addEventListener('DOMContentLoaded', () => {
	const rootElement = document.getElementsByClassName('adpresso-app-container')[0];

	if (rootElement) {
		// Defaults.
		const {
			logoUrl,
			dashboardUrl = 'admin.php?page=adpresso',
			settingsUrl = 'admin.php?page=adpresso-settings',
			manualUrl = 'https://wpadpresso.com/docs/?utm_source=plugin-backend&utm_medium=manual-link&utm_campaign=docs&utm_content=header',
		} = rootElement.dataset;

		const root = createRoot(rootElement);
		root.render(
			<AppHeader
				logoUrl={logoUrl}
				dashboardUrl={dashboardUrl}
				settingsUrl={settingsUrl}
				manualUrl={manualUrl}
				allColumns={{}}
				visibleColumns={{}}
				setVisibleColumns={() => {}}
			/>
		);
	}
});
