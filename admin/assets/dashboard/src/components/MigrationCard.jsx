import {__, _n, sprintf} from '@wordpress/i18n';
import {humanTimeDiff} from '@wordpress/date';
import {ActionButton, Box, ButtonLink} from './Card';
import {dismiss, formatNumber, focusContent} from '../utils';

const Counts = ( {values} ) => (
	<ul className="adpresso-dash-counts">
		{[
			['ads', __( 'Ads', 'adpresso' )],
			['groups', __( 'Groups', 'adpresso' )],
			['placements', __( 'Placements', 'adpresso' )]
		].map( ( [key, label] ) => (
			<li key={key}>
				<span className="adpresso-pill adpresso-dash-count">{formatNumber( values[key] || 0 )}</span>
				{label}
			</li>
		) )}
	</ul>
);

/**
 * W6: Advanced Ads migration, only shown when Advanced Ads was on this site.
 */
export const MigrationCard = ( {migration, urls, canUseTools, onHide, onSkip} ) => {
	if ( migration.state === 'found' ) {
		const notNow = () => {
			onSkip();
			focusContent();
		};

		return (
			<div className="adpresso-dash-migration">
				<p className="adpresso-dash-text">{__( 'AdPresso found content from Advanced Ads on this site:', 'adpresso' )}</p>
				<Counts values={migration.found}/>
				<Box type="warning">
					{__( 'The import is in beta. Create a backup first and review the imported ads, groups and placements afterwards.', 'adpresso' )}
				</Box>
				<div className="adpresso-dash-actions">
					{canUseTools && <ButtonLink href={urls.import} variant="active">{__( 'Start import', 'adpresso' )}</ButtonLink>}
					<button type="button" className="adpresso-btn adpresso-btn-link adpresso-dash-link" onClick={notNow}>{__( 'Not now', 'adpresso' )}</button>
				</div>
			</div>
		);
	}

	if ( migration.state === 'done' ) {
		const hide = () => {
			onHide();
			focusContent();
			dismiss( 'migration' ).catch( () => {} );
		};

		return (
			<div className="adpresso-dash-migration">
				<Box type="success">
					<span><strong>{__( 'Migration complete.', 'adpresso' )}</strong> {__( 'All Advanced Ads blocks are converted and Advanced Ads is no longer active.', 'adpresso' )}</span>
				</Box>
				<div className="adpresso-dash-actions"><ActionButton onClick={hide}>{__( 'Hide this message', 'adpresso' )}</ActionButton></div>
			</div>
		);
	}

	const steps = [
		{
			done:  migration.takeover === 'active' || !migration.a2Active,
			label: migration.takeover === 'taken'
				? __( 'Deactivate Advanced Ads so AdPresso takes over its shortcodes and blocks.', 'adpresso' )
				: __( 'AdPresso shows your old Advanced Ads shortcodes and blocks.', 'adpresso' )
		},
		{
			done:  migration.blocks === 0,
			label: migration.blocks === 0
				? __( 'No Advanced Ads blocks left in your content.', 'adpresso' )
				/* translators: %d: number of posts and widgets */
				: sprintf( _n( 'Convert the Advanced Ads blocks in %d post or widget.', 'Convert the Advanced Ads blocks in %d posts and widgets.', migration.blocks, 'adpresso' ), migration.blocks )
		},
		{
			info:  true,
			label: __( 'Statistics from Advanced Ads are not imported. AdPresso counts from now on.', 'adpresso' )
		}
	];

	return (
		<div className="adpresso-dash-migration">
			{migration.lastImport && (
				<p className="adpresso-dash-text">
					{/* translators: 1: date, 2: import status */}
					{sprintf( __( 'Last import: %1$s (%2$s)', 'adpresso' ), migration.lastImport.date, migration.lastImport.status )}
					{canUseTools && <> · <a href={urls.history}>{__( 'Import history', 'adpresso' )}</a></>}
				</p>
			)}
			<Counts values={migration.mapped}/>
			<ul className="adpresso-dash-checklist">
				{steps.map( ( step ) => (
					<li key={step.label} className={step.done ? 'is-done' : step.info ? 'is-info' : ''}>
						<span className={`dashicons dashicons-${step.done ? 'yes' : step.info ? 'info-outline' : 'marker'}`} aria-hidden="true"/>
						{step.label}
						{!step.info && <span className="screen-reader-text">{step.done ? __( '(done)', 'adpresso' ) : __( '(open)', 'adpresso' )}</span>}
					</li>
				) )}
			</ul>
			{migration.countedAt > 0 && (
				<p className="adpresso-dash-muted adpresso-dash-text">
					{/* translators: %s: time since the count, e.g. "2 hours ago" */}
					{sprintf( __( 'Blocks counted %s.', 'adpresso' ), humanTimeDiff( new Date( migration.countedAt * 1000 ) ) )}
				</p>
			)}
			{canUseTools && (
				<div className="adpresso-dash-actions">
					{migration.blocks > 0 && <ButtonLink href={urls.migration} variant="active">{__( 'Convert blocks', 'adpresso' )}</ButtonLink>}
					<ButtonLink href={urls.migration}>{__( 'Open migration tools', 'adpresso' )}</ButtonLink>
				</div>
			)}
		</div>
	);
};
