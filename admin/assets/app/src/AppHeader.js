/**
 * AdPresso - AppHeader Component
 * ==============================
 *
 * Renders the main header for the AdPresso admin application.
 * UPDATED: Now imports and renders the ScreenOptions component.
 */
import { Button } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import ScreenOptions from './ScreenOptions'; // Import the new component
import GlobalSearch from './GlobalSearch';

const AppHeader = ({ allColumns, visibleColumns, setVisibleColumns, logoUrl }) => {
	// This component now receives props for the screen options.
	const dashboardUrl = '';
	const settingsUrl  = '';
	const manualUrl  = '';

	return (
		<header className="adpresso-app-header">
			<div className="adpresso-header-left">
				{logoUrl && <img src={logoUrl} alt="AdPresso Logo" className="adpresso-logo" />}
			</div>
			<div className="adpresso-header-center">
				<GlobalSearch />
			</div>
			<div className="adpresso-header-right">
				<div className="adpresso-quick-links adpresso-tooltip-wrapper">
					<Button
						isSecondary
						href={dashboardUrl}
						icon="admin-home"
						label={__('Dashboard', 'adpresso')}
						className="adpresso-tooltip"
					/>
					<span className="adpresso-tooltip-text">{__('Dashboard', 'adpresso')}</span>
					<Button
						isSecondary
						href={settingsUrl}
						icon="admin-settings"
						label={__('Settings', 'adpresso')}
						className="adpresso-tooltip"
					/>
					<span className="adpresso-tooltip-text">{__('Settings', 'adpresso')}</span>
					<Button
						isSecondary
						href={manualUrl}
						icon="welcome-learn-more"
						label={__('Manual', 'adpresso')}
						className="adpresso-tooltip"
					/>
					<span className="adpresso-tooltip-text">{__('Manual', 'adpresso')}</span>
				</div>
				<div className="adpresso-screen-options">
					<ScreenOptions
						allColumns={allColumns}
						visibleColumns={visibleColumns}
						setVisibleColumns={setVisibleColumns}
					/>
				</div>
			</div>
		</header>
	);
};

export default AppHeader;
