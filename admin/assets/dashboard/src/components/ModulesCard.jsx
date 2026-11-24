import {__, sprintf} from '@wordpress/i18n';
import PremiumBadge from '../../../design/partials/premium-badge';
import {TileActions} from './Card';

/**
 * W9: one row per module with its state as a read-only choice pill (the active ButtonGroup choice).
 * No toggles here: each module has its own settings and side effects.
 */
export const ModulesCard = ( {modules, canManage, settingsUrl, upgradeUrl} ) => (
	<div className="adpresso-dash-modules">
		{canManage && (
			<TileActions>
				<a className="adpresso-btn adpresso-btn-link" href={settingsUrl}>{__( 'Manage in Settings', 'adpresso' )}</a>
			</TileActions>
		)}
		<ul className="adpresso-dash-modrows">
			{modules.map( ( module ) => (
				<li key={module.id} className={module.locked ? 'is-locked' : ''}>
					<div className="adpresso-dash-modrows__name">
						{module.locked || !canManage ? <span>{module.label}</span> : <a href={module.url}>{module.label}</a>}
						{module.stat !== null && (
							<span className="adpresso-dash-muted">
								{/* translators: %d: share of visitors with an ad blocker in percent */}
								{sprintf( __( '%d %% of visitors use an ad blocker', 'adpresso' ), module.stat )}
							</span>
						)}
					</div>
					{module.locked ? (
						<PremiumBadge href={upgradeUrl}/>
					) : (
						<span className={`adpresso-dash-state-pill ${module.active ? 'is-on' : 'is-off'}`}>
							{module.active && <span className="dashicons dashicons-yes" aria-hidden="true"/>}
							{module.active ? __( 'On', 'adpresso' ) : __( 'Off', 'adpresso' )}
						</span>
					)}
				</li>
			) )}
		</ul>
	</div>
);
