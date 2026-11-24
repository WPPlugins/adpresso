import {useState} from '@wordpress/element';
import {__, sprintf} from '@wordpress/i18n';
import {Box, ButtonLink, CloseButton} from './Card';
import {dismiss, focusContent, markSiteChecked} from '../utils';

const stepText = ( id ) => ( {
	import:    [__( 'Bring over your Advanced Ads content', 'adpresso' ), __( 'Import ads, groups and placements from Advanced Ads.', 'adpresso' ), __( 'Start import', 'adpresso' )],
	ad:        [__( 'Create your first ad', 'adpresso' ), __( 'Paste ad code, upload an image or an HTML5 banner.', 'adpresso' ), __( 'Create ad', 'adpresso' )],
	placement: [__( 'Create a placement', 'adpresso' ), __( 'A placement decides where ads appear, for example after the second paragraph.', 'adpresso' ), __( 'Create placement', 'adpresso' )],
	assign:    [__( 'Assign the ad to the placement', 'adpresso' ), __( 'Open the placement and pick your ad or a group.', 'adpresso' ), __( 'Open placements', 'adpresso' )],
	site:      [__( 'Check it on your site', 'adpresso' ), __( 'Open your site and look for the ad. The AdPresso menu in the admin bar explains why an ad shows or not.', 'adpresso' ), __( 'View site', 'adpresso' )],
	tracking:  [__( 'Turn on tracking', 'adpresso' ), __( 'Count impressions and clicks of your ads.', 'adpresso' ), __( 'Open tracking settings', 'adpresso' )],
	privacy:   [__( 'Check privacy and consent', 'adpresso' ), __( 'Show ads only after visitors agreed, if your site asks for consent.', 'adpresso' ), __( 'Open privacy settings', 'adpresso' )]
}[id] );

const stepUrl = ( id, data ) => ( {
	import:    data.caps.tools ? data.urls.import : null,
	ad:        data.caps.create?.ads ? data.urls.new.ads : null,
	placement: data.caps.create?.placements ? data.urls.new.placements : null,
	assign:    data.urls.lists.placements,
	site:      data.urls.site,
	tracking:  data.caps.settings ? data.urls.settings + '&tab=tracking' : null,
	privacy:   data.caps.settings ? data.urls.settings + '&tab=privacy' : null
}[id] );

/**
 * W2: first steps from an empty plugin to the first visible, counted ad.
 */
export const OnboardingCard = ( {data, onHide, onSkipImport} ) => {
	const [steps, setSteps] = useState( data.onboarding.steps );
	const required = steps.filter( ( step ) => !step.optional );
	const doneCount = required.filter( ( step ) => step.done ).length;
	const current = steps.find( ( step ) => !step.done && !step.optional ) || steps.find( ( step ) => !step.done );

	const hide = () => {
		onHide();
		focusContent();
		dismiss( 'onboarding' ).catch( () => {} );
	};

	const siteChecked = () => {
		setSteps( steps.map( ( step ) => ( step.id === 'site' ? {...step, done: true} : step ) ) );
		markSiteChecked().catch( () => {} );
	};

	if ( data.onboarding.complete ) {
		return (
			<Box type="success" className="adpresso-dash-setup-done">
				<span><strong>{__( 'Setup complete.', 'adpresso' )}</strong> {__( 'Your first ad is live.', 'adpresso' )}</span>
				<CloseButton label={__( 'Hide the first steps', 'adpresso' )} onClick={hide}/>
			</Box>
		);
	}

	return (
		<div className="adpresso-dash-onboarding">
			<div className="adpresso-dash-onboarding__head">
				<p className="adpresso-dash-lead">
					<strong role="heading" aria-level={3}>{__( 'Get your first ad live', 'adpresso' )}</strong>
					<span className="adpresso-dash-muted">{__( 'A few steps, about five minutes.', 'adpresso' )}</span>
				</p>
				{/* translators: 1: finished steps, 2: all steps */}
				<span className="adpresso-pill adpresso-dash-progress" role="status">{sprintf( __( '%1$d of %2$d done', 'adpresso' ), doneCount, required.length )}</span>
				<CloseButton label={__( 'Hide the first steps', 'adpresso' )} onClick={hide}/>
			</div>
			<ol className="adpresso-dash-steps">
				{steps.map( ( step ) => {
					const [title, text, action] = stepText( step.id );
					const url = stepUrl( step.id, data );
					const isCurrent = current && current.id === step.id;

					return (
						<li key={step.id} className={`adpresso-dash-step${step.done ? ' is-done' : ''}${isCurrent ? ' is-current' : ''}${step.optional ? ' is-optional' : ''}`} aria-current={isCurrent ? 'step' : undefined}>
							<span className="adpresso-dash-step__check" aria-hidden="true">
								{step.done && <span className="dashicons dashicons-yes"/>}
							</span>
							<div className="adpresso-dash-step__text">
								<strong>
									{title}
									{step.optional && <span className="adpresso-badge adpresso-dash-tag">{__( 'optional', 'adpresso' )}</span>}
									<span className="screen-reader-text">{step.done ? __( '(done)', 'adpresso' ) : __( '(open)', 'adpresso' )}</span>
								</strong>
								{step.done && step.imported
									? <span className="adpresso-dash-muted">{__( 'Done by the import', 'adpresso' )}</span>
									: !step.done && <span className="adpresso-dash-muted">{text}</span>}
							</div>
							{!step.done && url && (
								<div className="adpresso-dash-step__actions">
									<ButtonLink href={url} variant={isCurrent ? 'active' : 'inactive'} external={step.id === 'site'}>{action}</ButtonLink>
									{step.id === 'site' && (
										<button type="button" className="adpresso-btn adpresso-btn-link adpresso-dash-link" onClick={siteChecked}>{__( 'Mark as done', 'adpresso' )}</button>
									)}
									{step.id === 'import' && onSkipImport && (
										<button type="button" className="adpresso-btn adpresso-btn-link adpresso-dash-link" onClick={onSkipImport}>{__( 'Skip', 'adpresso' )}</button>
									)}
								</div>
							)}
						</li>
					);
				} )}
			</ol>
		</div>
	);
};
