(function ( AdPresso, initialNotices ) {
	'use strict';

	if ( !AdPresso ) {
		return;
	}

	let wrapper, innerWrapper;
	const template = '<div class="item-inner"><div class="content"><p>__MSG__</p></div><div class="dismiss" aria-hidden="true"><span class="dashicons dashicons-no-alt"></span></div></div>';
	const queue = [];
	const REDUCED_MOTION = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	const SLIDE_DURATION = REDUCED_MOTION ? 1 : 500;

	/**
	 * Animation class
	 *
	 * @type {{addItem: notification.addItem, unlockPositions: notification.unlockPositions, endOfDismiss: notification.endOfDismiss, busy: boolean, dismiss: notification.dismiss, moveOtherItems: notification.moveOtherItems, lockPositions: notification.lockPositions, checkQueue: notification.checkQueue}}
	 */
	const notification = {
		/**
		 * Animate one element at a time
		 */
		busy: false,

		/**
		 * Add a notification
		 *
		 * @param {string} htmlContent the content.
		 * @param {string} type        the type of notification.
		 */
		addItem: ( htmlContent, type ) => {
			if ( notification.busy ) {
				queue.push( {
					fn:   notification.addItem,
					args: [htmlContent, type]
				} );
				return;
			}

			notification.busy = true;

			const types = ['error', 'info', 'success'];

			if ( !types.includes( type ) ) {
				type = 'info';
			}

			const item = document.createElement( 'div' );
			item.className = `flyout item item-${type}`;
			item.innerHTML = template.replace( '__MSG__', htmlContent );
			innerWrapper.append( item );
			item.style.left = 'auto';

			const anim = new Animation(
				new KeyframeEffect(
					item,
					[{right: `${- item.clientWidth - 30}px`}, {right: 0}],
					{
						duration:   SLIDE_DURATION,
						easing:     'ease-in-out',
						iterations: 1
					}
				)
			);

			anim.onfinish = () => {
				notification.unlockPositions();
				if ( 'error' !== type ) {
					// Non-error types last only 5 seconds.
					setTimeout( () => notification.dismiss( item ), 5000 );
				}
				notification.busy = false;
				notification.checkQueue();
			};

			anim.play();
		},

		/**
		 * Go back to relative positioning
		 */
		unlockPositions: () => {
			innerWrapper.querySelectorAll( '.item' ).forEach( ( item ) => {
				item.style = 'position:relative;left:0;top:0;margin:0;right:auto;';
			} );
		},

		/**
		 * Capture offsets then switch to absolute positioning with these offsets
		 */
		lockPositions: () => {
			const itemsOffsets = [],
				items = innerWrapper.querySelectorAll( '.item' );
			items.forEach( ( item ) => {
				itemsOffsets.push( item.offsetTop );
			} );
			items.forEach( ( el, index ) => {
				el.style = `position:absolute;top:${itemsOffsets[index]}px;right:0;`;
			} );
		},

		/**
		 * If there's something queued, run the function one at a time
		 */
		checkQueue: () => {
			if ( !queue.length ) {
				return;
			}
			const fn = queue.shift();
			fn.fn.apply( null, fn.args );
		},

		/**
		 * Dismiss notification
		 *
		 * @param {Node} item the notification.
		 */
		dismiss: ( item ) => {
			if ( notification.busy ) {
				queue.push( {
					fn:   notification.dismiss,
					args: [item]
				} );
				return;
			}

			notification.busy = true;

			if ( !document.contains( item ) ) {
				// The notification isn't in the DOM anymore (multiple clicks on the same icon).
				notification.busy = false;
				notification.checkQueue();
				return;
			}

			// Collect all items that are below the one that is being removed, then move them upward later.
			const otherItems = [...innerWrapper.querySelectorAll( '.item' )].filter(
				( elem ) => {
					return (
						elem !== item && elem.offsetTop > item.offsetTop
					);
				}
			);

			notification.lockPositions();

			const anim = new Animation(
				new KeyframeEffect(
					item,
					[
						{
							right: `-${item.querySelector( '.item-inner' ).clientWidth + 60}px`
						}
					],
					{
						duration:   SLIDE_DURATION,
						easing:     'ease-in-out',
						iterations: 1,
						fill:       'forwards'
					}
				)
			);
			anim.onfinish = () => {
				if ( otherItems.length ) {
					notification.moveOtherItems(
						item.clientHeight,
						otherItems,
						notification.endOfDismiss,
						item
					);
				} else {
					notification.endOfDismiss( item );
				}
			};
			anim.play();
		},

		/**
		 * Remove the item, switch to relative positioning, check queued functions.
		 *
		 * @param {Node} item the dismissed item
		 */
		endOfDismiss: ( item ) => {
			item.remove();
			notification.unlockPositions();
			notification.busy = false;
			notification.checkQueue();
		},

		/**
		 * Move items up after dismissal of the one above them
		 *
		 * @param {number}   height       height of the removed item.
		 * @param {Array}    items        items that need to be moved.
		 * @param {Function} complete     on complete callback.
		 * @param {Array}    completeArgs arguments of the callback.
		 */
		moveOtherItems: ( height, items, complete, completeArgs ) => {
			let completed = 0;
			const animate = ( items, index ) => {
				const anim = new Animation(
					new KeyframeEffect(
						items[index],
						[{marginTop: `-${height}px`}],
						{
							duration:   REDUCED_MOTION ? 1 : 200,
							easing:     'ease-in-out',
							iterations: 1
						}
					)
				);
				// Releases the queue lock once every moved item has finished.
				anim.onfinish = () => {
					completed++;
					if ( completed === items.length ) {
						complete( completeArgs );
					}
				};
				anim.play();
			};

			items.forEach( ( elem, index ) => {
				animate( items, index );
			} );
		}
	};

	/**
	 * Public API.
	 */
	const publicApi = {
		addError:   ( htmlContent ) => notification.addItem( htmlContent, 'error' ),
		addInfo:    ( htmlContent ) => notification.addItem( htmlContent, 'info' ),
		addSuccess: ( htmlContent ) => notification.addItem( htmlContent, 'success' )
	};

	AdPresso.notifications = publicApi;

	/**
	 * Initialises the notification container and binds click events
	 */
	function init() {
		wrapper = document.createElement( 'div' );
		wrapper.id = 'adpresso-notifications-flyout';
		innerWrapper = document.createElement( 'div' );
		innerWrapper.setAttribute( 'role', 'status' );
		innerWrapper.setAttribute( 'aria-live', 'polite' );
		innerWrapper.setAttribute( 'aria-relevant', 'additions' );
		wrapper.append( innerWrapper );
		document.getElementById( 'wpwrap' ).append( wrapper );

		wrapper.addEventListener( 'click', ( event ) => {
			const dismissButton = event.target.closest( '.dismiss' );
			if ( dismissButton ) {
				notification.dismiss( dismissButton.closest( '.item' ) );
			}
		} );

		// Renders the initial flyout notices
		if ( initialNotices ) {
			Object.values( initialNotices ).forEach( notice => {
				publicApi[notice.type === 'error' ? 'addError' : (notice.type === 'success' ? 'addSuccess' : 'addInfo')]( notice.message );
			} );
		}
	}

	/**
	 * Handler for persistent WP Admin Notices (Dismiss logic)
	 */
	/**
	 * Moves focus to the next notice's dismiss button, or to the page content, so it doesn't fall back to <body>.
	 *
	 * @param {HTMLElement} notice
	 */
	function moveFocusAwayFrom( notice ) {
		// A row of the Notifications page or a notice box.
		const isRow = notice.classList.contains( 'adpresso-notice-row' );
		let next = notice.nextElementSibling;
		while ( next && !( ( isRow || next.classList.contains( 'notice' ) ) && next.offsetParent !== null ) ) {
			next = next.nextElementSibling;
		}
		const nextButton = next ? next.querySelector( isRow ? '.adpresso-dismiss-button' : '.notice-dismiss' ) : null;
		if ( nextButton ) {
			nextButton.focus();
			return;
		}

		const content = document.getElementById( 'wpbody-content' );
		if ( content ) {
			if ( !content.hasAttribute( 'tabindex' ) ) {
				content.setAttribute( 'tabindex', '-1' );
			}
			content.focus( {preventScroll: true} );
		}
	}

	function initDismissHandlers() {
		document.body.addEventListener( 'click', ( e ) => {
			const button = e.target.closest( '.adpresso-dismiss-button' );
			if ( !button ) {
				return;
			}

			if ( !window.wp || !wp.apiFetch ) {
				console.warn( 'AdPresso: apiFetch not available.' );
				return;
			}

			e.preventDefault();

			const slug = button.dataset.slug;
			const noticeContainer = button.closest( '.adpresso-notice, .adpresso-notice-row' );
			const count = noticeContainer && noticeContainer.matches( '.adpresso-notice-row' ) ? document.querySelector( '.adpresso-notification-center .adpresso-tab-count' ) : null;
			const shiftCount = ( delta ) => {
				const value = count ? parseInt( count.textContent.replace( /\D/g, '' ), 10 ) : NaN;
				if ( !isNaN( value ) ) {
					count.textContent = String( Math.max( 0, value + delta ) );
				}
			};

			// Hides the notice immediately, optimistically
			if ( noticeContainer ) {
				moveFocusAwayFrom( noticeContainer );
				noticeContainer.style.display = 'none';
				shiftCount( -1 );
				if ( window.wp && wp.a11y && wp.a11y.speak ) {
					wp.a11y.speak( wp.i18n ? wp.i18n.__( 'Notice dismissed.', 'adpresso' ) : 'Notice dismissed.' );
				}
			}

			// A refused dismissal (expired session, missing capability) rejects like a network error.
			wp.apiFetch( {path: '/adpresso/v1/notifications/dismiss', method: 'POST', data: {slug: slug || ''}} )
				.catch( err => {
					// Show again when there is an error
					if ( noticeContainer ) {
						noticeContainer.style.display = '';
						shiftCount( 1 );
					}
					console.error( 'AdPresso: Failed to dismiss notice.', err );
				} );
		} );
	}

	document.addEventListener( 'DOMContentLoaded', () => {
		init();
		initDismissHandlers();
	} );

})( window.AdPresso, window.adpressoInitialNotices );
