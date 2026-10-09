/**
 * AdPresso - TabNavigation Component
 * ==================================
 *
 * Renders the main tab navigation for switching between Ads, Groups, and Placements.
 * It receives the current tab and the function to set the new tab as props.
 */
import {__, sprintf} from '@wordpress/i18n';
import PlusIcon from '../../design/icons/PlusIcon';
import Button from '../../design/components/Button';

const TabNavigation = ( {currentTab, setCurrentTab, counts, handleSwitchToTrash} ) => {
	const tabs = [
		{id: 'ads', label: __( 'Ads', 'adpresso' )},
		{id: 'groups', label: __( 'Groups', 'adpresso' )},
		{id: 'placements', label: __( 'Placements', 'adpresso' )}
	];

	const handleAddNew = ( tabId ) => {
		const event = new CustomEvent( 'adpresso:openEditModal', {
			bubbles: true,
			mode: 'edit-entity',
			detail:  {
				mode: 'edit-entity',
				entityType: tabId,
				entityId:   0
			}
		} );
		document.body.dispatchEvent( event );
	};

	return (
		<nav className="adpresso-tab-navigation">
			{tabs.map( ( tab ) => {
				const totalCount = counts[tab.id]?.total || 0;
				const trashedCount = counts[tab.id]?.trash || 0;

				return (
					<div
						key={tab.id}
						className={`adpresso-tab-item ${currentTab === tab.id ? 'is-active' : ''}`}
						onClick={() => setCurrentTab( tab.id )}
					>
						{trashedCount > 0 ? (
							<span className="adpresso-tab-count adpresso-pill adpresso-pill--split adpresso-btn adpresso-color-button-secondary">
							  <span className="adpresso-pill__count">{totalCount}</span>

								<Button
									icon="trash"
									className="adpresso-pill__action"
									variant="destructive"
									aria-label={__( 'View trash', 'adpresso' )}
									title={__( 'View trash', 'adpresso' )}
									onClick={( e ) => {
										e.stopPropagation();
										handleSwitchToTrash( tab.id );
									}}
								/>
							</span>
						) : (
							<span className="adpresso-tab-count adpresso-pill adpresso-btn adpresso-color-button-secondary">
							  {totalCount}
							</span>
						)}

						{/* Clicks bubble to the item's onClick, so the button needs no handler of its own. */}
						<button
							type="button"
							className="adpresso-tab-label adpresso-tab-label--button"
							aria-current={currentTab === tab.id ? 'true' : undefined}
						>
							{tab.label}
						</button>
						<Button
							onClick={( e ) => {
								e.stopPropagation();
								handleAddNew( tab.id );
							}}
							className="adpresso-square-btn"
							variant="primary"
							icon={<PlusIcon/>}
							/* translators: %s: entity type, e.g. Ads */
							title={sprintf( __( 'Add New %s', 'adpresso' ), tab.label )}
						/>
					</div>
				);
			} )}
		</nav>
	);
};

export default TabNavigation;
