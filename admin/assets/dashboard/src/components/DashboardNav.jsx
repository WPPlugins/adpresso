import {__} from '@wordpress/i18n';

/**
 * Page head like the settings and statistics pages: only the heading tab, no links (so no nav landmark).
 */
export const DashboardNav = () => (
	<div className="adpresso-tab-navigation adpresso-settings-nav adpresso-dash-nav">
		<div className="adpresso-tab-item adpresso-settings-heading">
			<span className="adpresso-tab-label">{__( 'Dashboard', 'adpresso' )}</span>
		</div>
	</div>
);
