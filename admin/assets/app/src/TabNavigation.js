/**
 * AdPresso - TabNavigation Component
 * ==================================
 *
 * Renders the main tab navigation for switching between Ads, Groups, and Placements.
 * It receives the current tab and the function to set the new tab as props.
 */
import {Button} from '@wordpress/components';
import {__} from '@wordpress/i18n';

const TabNavigation = ( {currentTab, setCurrentTab, counts} ) => {
	// The tabs configuration. This could be passed as a prop in the future.
	const tabs = [
		{id: 'ads', label: __( 'Ads', 'adpresso' )},
		{id: 'groups', label: __( 'Groups', 'adpresso' )},
		{id: 'placements', label: __( 'Placements', 'adpresso' )}
	];

	return (
		<nav className="adpresso-tab-navigation">
			{tabs.map( tab => (
				<div key={tab.id} className={`adpresso-tab-item ${currentTab === tab.id ? 'is-active' : ''}`} onClick={() => setCurrentTab( tab.id )}>
					<span className="adpresso-tab-count">{counts[tab.id] || 0}</span>
					<span className="adpresso-tab-label">{tab.label}</span>
					{/* Separater "Neu erstellen"-Button */}
					<Button
						className="adpresso-add-new-button"
						isPrimary
						icon="plus"
						// href={addNewLinks[tab.id]} // Annahme: addNewLinks wird übergeben
						title={__( `Add New ${tab.label}`, 'adpresso' )}
					/>
				</div>
			) )}
		</nav>
	);
};

export default TabNavigation;
