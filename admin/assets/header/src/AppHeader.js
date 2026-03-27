/**
 * AdPresso - AppHeader Component
 * ==============================
 *
 * Renders the main header for the AdPresso admin application.
 * UPDATED: Now imports and renders the ScreenOptions component.
 */
import {Button} from '@wordpress/components';
import {__} from '@wordpress/i18n';
import ScreenOptions from '../../app/src/ScreenOptions';
import GlobalSearch from '../../global-search/src/GlobalSearch';
import './scss/main.scss';

const AppHeader = ( {allColumns, visibleColumns, setVisibleColumns, logoUrl, screenOptionsLabel, dashboardUrl = '', settingsUrl = '', manualUrl = ''} ) => {
	const hasAnyColumns =
		Array.isArray( allColumns )
			? allColumns.length > 0
			: allColumns && typeof allColumns === 'object'
				? Object.keys( allColumns ).length > 0
				: Boolean( allColumns );


	return (
		<header className="adpresso-app-header">
			<div className="adpresso-header-left">
				{logoUrl && <img src={logoUrl} alt="AdPresso Logo" className="adpresso-logo"/>}
			</div>
			<div className="adpresso-header-center">
				<GlobalSearch/>
			</div>
			<div className="adpresso-header-right">
				<div className="adpresso-quick-links adpresso-tooltip-wrapper adpresso-pill adpresso-color-button-secondary">
					<Button
						isSecondary
						href={dashboardUrl}
						icon="admin-home"
						label={__( 'Dashboard', 'adpresso' )}
						showTooltip={false}
						className="adpresso-tooltip"
					/>
					<span className="adpresso-tooltip-text">{__( 'Dashboard', 'adpresso' )}</span>
					<Button
						isSecondary
						href={settingsUrl}
						icon="admin-settings"
						label={__( 'Settings', 'adpresso' )}
						showTooltip={false}
						className="adpresso-tooltip"
					/>
					<span className="adpresso-tooltip-text">{__( 'Settings', 'adpresso' )}</span>
					<Button
						isSecondary
						href={manualUrl}
						icon="welcome-learn-more"
						label={__( 'Manual', 'adpresso' )}
						showTooltip={false}
						className="adpresso-tooltip"
						target="_blank"
					/>
					<span className="adpresso-tooltip-text">{__( 'Manual', 'adpresso' )}</span>
				</div>
				{hasAnyColumns && (
					<div className="adpresso-screen-options adpresso-pill adpresso-color-button-secondary">
						<ScreenOptions
							allColumns={allColumns}
							visibleColumns={visibleColumns}
							setVisibleColumns={setVisibleColumns}
							label={screenOptionsLabel}
						/>
					</div>
				)}
			</div>
		</header>
	);
};

export default AppHeader;
