import {useEffect, useRef, useState} from '@wordpress/element';
import {__, _n, sprintf} from '@wordpress/i18n';
import {Box, ButtonLink, CloseButton} from './Card';
import {dismiss} from '../utils';

const pitchText = ( pitch ) => {
	switch ( pitch.id ) {
		case 'active-view':
			return {
				title:  __( 'See which ads are really seen', 'adpresso' ),
				text:   __( 'Active View counts an impression only when the ad was visible on screen. Pro shows it next to your impressions and clicks.', 'adpresso' ),
				reason: __( 'Shown because you track your ads.', 'adpresso' )
			};
		case 'scheduling':
			return {
				/* translators: %d: number of scheduled ads */
				title:  sprintf( _n( 'Run your scheduled ad at the right hours', 'Run your %d scheduled ads at the right hours', pitch.count, 'adpresso' ), pitch.count ),
				text:   __( 'With Pro, ads can run on chosen weekdays and hours, for example only during business hours.', 'adpresso' ),
				reason: __( 'Shown because you schedule ads.', 'adpresso' )
			};
		case 'group-limit':
			return {
				/* translators: %d: number of groups */
				title:  sprintf( _n( 'Don\'t overplay your group', 'Don\'t overplay your %d groups', pitch.count, 'adpresso' ), pitch.count ),
				text:   __( 'With Pro, an impression limit decides how often a visitor sees a group, for example three times a day.', 'adpresso' ),
				reason: __( 'Shown because you use groups.', 'adpresso' )
			};
		default:
			return {
				title:  __( 'Show something when consent is missing', 'adpresso' ),
				text:   __( 'With Pro, a privacy fallback fills the slot for visitors who haven\'t agreed, for example with a house ad that needs no consent.', 'adpresso' ),
				reason: __( 'Shown because you use the privacy module.', 'adpresso' )
			};
	}
};

const tipText = ( id ) => ( {
	'lazy-loading': [__( 'Lazy loading is off', 'adpresso' ), __( 'Load ads only when they scroll into view, so pages load faster.', 'adpresso' )],
	'privacy-fallback': [__( 'No privacy fallback set', 'adpresso' ), __( 'Fill slots for visitors without consent, for example with a house ad.', 'adpresso' )]
}[id] || [id, ''] );

/**
 * Line with Undo after hiding something.
 */
const UndoToast = ( {message, onUndo} ) => {
	const ref = useRef();
	// Stays until the page is left, so there is no time limit for Undo.
	useEffect( () => {
		ref.current?.focus();
	}, [] );

	return (
		<Box type="info" role="status">
			<span>{message}</span>
			<button ref={ref} type="button" className="adpresso-btn adpresso-btn-link adpresso-dash-link" onClick={onUndo}>{__( 'Undo', 'adpresso' )}</button>
		</Box>
	);
};

/**
 * W7 for Free: one Pro suggestion as an upsell intro box (Sky Blue, frame and text in one colour).
 * "No thanks" hides every suggestion for 30 days, not just this one.
 */
export const PitchCard = ( {pitch, upgradeUrl} ) => {
	const [hidden, setHidden] = useState( false );
	const [toast, setToast] = useState( false );
	const copy = pitchText( pitch );

	const hide = () => {
		setHidden( true );
		setToast( true );
		dismiss( 'pitch' ).catch( () => {} );
	};
	const undo = () => {
		setHidden( false );
		setToast( false );
		dismiss( 'pitch', true ).catch( () => {} );
	};

	if ( hidden ) {
		return toast ? <UndoToast message={__( 'Suggestions hidden. You won\'t see any for at least 30 days.', 'adpresso' )} onUndo={undo}/> : null;
	}

	return (
		<Box type="premium" className="adpresso-dash-pitch">
			<div className="adpresso-dash-pitch__text">
				<strong role="heading" aria-level={3}>{copy.title}</strong>
				<span>{copy.text}</span>
				<span className="adpresso-dash-pitch__reason">{copy.reason}</span>
				<span className="adpresso-dash-actions">
					<ButtonLink href={upgradeUrl} variant="premium">{__( 'See Pro features', 'adpresso' )}</ButtonLink>
					<button type="button" className="adpresso-btn adpresso-btn-link adpresso-color-premium-invert" onClick={hide}>{__( 'No thanks', 'adpresso' )}</button>
				</span>
			</div>
			<CloseButton label={__( 'Hide suggestions', 'adpresso' )} onClick={hide}/>
		</Box>
	);
};

/**
 * W7 for a lapsed Pro: why the Pro features are off, and where to renew. No pitch.
 */
export const LicenseExpiredCard = ( {accountUrl} ) => (
	<Box type="premium" className="adpresso-dash-pitch">
		<div className="adpresso-dash-pitch__text">
			<strong role="heading" aria-level={3}>{__( 'Your Pro license has expired', 'adpresso' )}</strong>
			<span>{__( 'The Pro features stay off until the license is renewed. Your ads keep running with the Free features.', 'adpresso' )}</span>
			<span className="adpresso-dash-actions">
				<ButtonLink href={accountUrl} variant="premium">{__( 'Open account', 'adpresso' )}</ButtonLink>
			</span>
		</div>
	</Box>
);

/**
 * W7 for Pro: unused features the plan already includes. No offers.
 */
export const ProTipsCard = ( {tips} ) => {
	const [visible, setVisible] = useState( tips );
	const [toast, setToast] = useState( null );

	const hide = ( tip ) => {
		setVisible( ( list ) => list.filter( ( entry ) => entry.id !== tip.id ) );
		setToast( tip );
		dismiss( `tip:${tip.id}` ).catch( () => {} );
	};
	const undo = () => {
		const tip = toast;
		setToast( null );
		setVisible( ( list ) => [...list, tip] );
		dismiss( `tip:${tip.id}`, true ).catch( () => {} );
	};

	return (
		<div className="adpresso-dash-tips">
			{visible.length > 0 && (
				<>
					<p className="adpresso-dash-text adpresso-dash-muted">{__( 'Included in your plan', 'adpresso' )}</p>
					<table className="adpresso-data-table adpresso-dash-table">
						<tbody>
							{visible.map( ( tip ) => {
								const [title, text] = tipText( tip.id );

								return (
									<tr key={tip.id}>
										<td>
											<strong>{title}</strong>
											<span className="adpresso-dash-muted">{text}</span>
										</td>
										<td className="adpresso-dash-finding__action">
											<ButtonLink href={tip.url}>{__( 'Set up', 'adpresso' )}</ButtonLink>
											{/* translators: %s: tip title */}
											<CloseButton label={sprintf( __( 'Hide tip: %s', 'adpresso' ), title )} onClick={() => hide( tip )}/>
										</td>
									</tr>
								);
							} )}
						</tbody>
					</table>
				</>
			)}
			{toast && <UndoToast message={__( 'Tip hidden. You won\'t see it for at least 30 days.', 'adpresso' )} onUndo={undo}/>}
		</div>
	);
};
