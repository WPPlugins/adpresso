/**
 * AdPresso Core Event Bus
 * ====================
 *
 * A simple, global event bus based on native browser events
 * (CustomEvent, addEventListener, dispatchEvent).
 *
 * Use:
 * AdPresso.events.on('meinEvent', (event) => { console.log(event.detail); });
 * AdPresso.events.dispatch('meinEvent', { daten: 'wert' });
 * AdPresso.events.off('meinEvent', callbackFunktion);
 */

window.AdPresso = window.AdPresso || {};

(function( AdPresso ) {
	"use strict";

	// The event dispatcher is the document object itself.
	// This allows for global event communication without complex instances.
	const dispatcher = document;

	/**
	 * Registers an event listener for a custom event.
	 * @param {string} eventName - Name of the event to listen for.
	 * @param {EventListenerOrEventListenerObject} callback - The function to call when the event is triggered.
	 * @param {object} [options={}] - Optional options for addEventListener (e.g. { once: true, capture: false }).
	 */
	function on(eventName, callback, options = {}) {
		if (!eventName || typeof callback !== 'function') {
			console.error('AdPresso.events.on: eventName and callback are required.');
			return;
		}
		dispatcher.addEventListener(eventName, callback, options);
	}

	/**
	 * Removes an event listener for a custom event.
	 * @param {string} eventName - Name of the event to stop listening for.
	 * @param {EventListenerOrEventListenerObject} callback - The function to remove.
	 * @param {object} [options={}] - Optional options for removeEventListener.
	 */
	function off(eventName, callback, options = {}) {
		if (!eventName || typeof callback !== 'function') {
			console.error('AdPresso.events.off: eventName and callback are required.');
			return;
		}
		dispatcher.removeEventListener(eventName, callback, options);
	}

	/**
	 * Triggers a custom event.
	 * @param {string} eventName - Name of the event to trigger.
	 * @param {object} [detail={}] - Object containing additional data to pass with the event.
	 * @param {object} [options={ bubbles: true, cancelable: true, composed: false }] - Optional options for the event.
	 */
	function dispatch(eventName, detail = {}, options = {}) {
		if (!eventName) {
			console.error('AdPresso.events.dispatch: eventName is required.');
			return;
		}

		// Default options for the event
		const eventOptions = {
			bubbles: true,    // Event bubbles up through the DOM
			cancelable: true, // Event can be canceled
			composed: false,  // Event doesn't cross the shadow DOM boundary
			...options,
			detail: detail
		};

		const event = new CustomEvent(eventName, eventOptions);
		dispatcher.dispatchEvent(event);
	}

	AdPresso.events = {
		on,
		off,
		dispatch
	};

})(window.AdPresso );
