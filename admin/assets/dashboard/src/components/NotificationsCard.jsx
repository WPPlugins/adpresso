import {useState} from '@wordpress/element';
import {__, sprintf} from '@wordpress/i18n';
import {speak} from '@wordpress/a11y';
import {Box, CloseButton, TileActions} from './Card';
import {dismissNotice, focusContent} from '../utils';

const BOX = {error: 'error', warning: 'warning', success: 'success', info: 'info'};
const LABELS = {
	error:   __( 'Error', 'adpresso' ),
	warning: __( 'Warning', 'adpresso' ),
	info:    __( 'Info', 'adpresso' ),
	success: __( 'Success', 'adpresso' )
};

const plain = ( html ) => {
	const div = document.createElement( 'div' );
	div.innerHTML = html;
	return div.textContent || '';
};

/**
 * W4: dashboard notices of the notification center, as the plugin's notification boxes.
 */
export const NotificationsCard = ( {notifications, url} ) => {
	const [items, setItems] = useState( notifications.items );
	const [failed, setFailed] = useState( false );
	const hidden = Math.max( 0, notifications.total - notifications.items.length );

	const remove = ( item ) => {
		setFailed( false );
		dismissNotice( item.slug )
			.then( () => {
				setItems( ( current ) => current.filter( ( entry ) => entry.slug !== item.slug ) );
				focusContent();
				speak( __( 'Notice dismissed.', 'adpresso' ), 'polite' );
			} )
			.catch( () => {
				setFailed( true );
				speak( __( 'The notification could not be dismissed. Please try again.', 'adpresso' ), 'assertive' );
			} );
	};

	const link = url && (
		<TileActions>
			<a className="adpresso-btn adpresso-btn-link" href={url}>
				{hidden > 0
					/* translators: %d: number of further notifications */
					? sprintf( __( 'All notifications (%d more)', 'adpresso' ), hidden )
					: __( 'All notifications', 'adpresso' )}
			</a>
		</TileActions>
	);

	if ( items.length === 0 ) {
		return <>{link}<p className="adpresso-dash-text adpresso-dash-muted">{__( 'No open notifications.', 'adpresso' )}</p></>;
	}

	return (
		<div className="adpresso-dash-notices">
			{link}
			<ul>
				{items.map( ( item ) => (
					<li key={item.slug}>
						<Box type={BOX[item.type] || 'info'}>
							<div className="adpresso-dash-notice__text">
								<div dangerouslySetInnerHTML={{__html: item.message}}/>
								<span className="adpresso-dash-muted">
									{LABELS[item.type] || LABELS.info} · {item.date}
									{item.link && (
										<> · <a
											href={item.link}
											target="_blank"
											rel="noopener noreferrer"
											/* translators: %s: notification text */
											aria-label={sprintf( __( 'Learn more: %s (opens in a new tab)', 'adpresso' ), plain( item.message ).slice( 0, 80 ) )}
										>
											{__( 'Learn more', 'adpresso' )}
											<span className="dashicons dashicons-external" aria-hidden="true"/>
										</a></>
									)}
								</span>
							</div>
							{item.dismissible && (
								/* translators: %s: notification text */
								<CloseButton label={sprintf( __( 'Dismiss notification: %s', 'adpresso' ), plain( item.message ).slice( 0, 80 ) )} onClick={() => remove( item )}/>
							)}
						</Box>
					</li>
				) )}
			</ul>
			{failed && <p className="adpresso-dash-error">{__( 'The notification could not be dismissed. Please try again.', 'adpresso' )}</p>}
		</div>
	);
};
