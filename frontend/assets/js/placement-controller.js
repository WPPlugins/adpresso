/**
 * AdPresso AdPlacementController
 * ===========================
 *
 * This class manages the lifecycle and processing of a single ad placement in the frontend.
 * For each placeholder, an instance of this class is created.
 *
 * Responsibilities include:
 * Load the specific configuration for the placement.
 * Trigger events at various points in the processing cycle.
 * Initiate evaluation of frontend conditions.
 * Signal when an ad is ready to render.
 * Provide an API for modules (Lazy Loading, Capping, A/B Tests, etc.).
 */


(function ( AdPresso, globalPlacementConfig ) {
	'use strict';

	const IS_DEBUG_MODE = window.adpressoData?.adpressoDebugActive || true;

	if ( !AdPresso.events ) {
		console.error( 'AdPresso Controller: AdPresso.events (Event Bus) is not available.' );
		return;
	}
	if ( typeof AdPresso.evaluateConditionsJS !== 'function' ) {
		console.error( 'AdPresso Controller: AdPresso.evaluateConditionsJS (Condition Evaluator) is not available.' );
		return;
	}

	class AdPlacementController {
		/**
		 * The placeholder script element in the DOM.
		 * @type {HTMLScriptElement}
		 */
		placeholderElement;

		/**
		 * ID of the placement.
		 * @type {string}
		 */
		placementId;

		/**
		 * The configuration for this placement.
		 * @type {object|null}
		 */
		config = null;

		/**
		 * The current status of the placement.
		 * @type {string}
		 */
		status = 'pending'; // 'pending', 'initialized', 'processing', 'ready_to_render', 'rendering', 'rendered', 'skipped', 'error'

		/**
		 * The assigned item configuration (Ad or Group) for this placement.
		 * @type {object|null}
		 */
		itemConfig = null;

		/**
		 * The configuration of the ads that are selected for rendering.
		 * @type {object[]|null}
		 */
		adsToRenderConfigs = null;

		/**
		 * True if the placement is managed by a Lazy Loader module.
		 * @type {boolean}
		 */
		isLazyManaged = false;

		/**
		 * True if the placement was set to 'visible' by the Lazy Loader.
		 * @type {boolean}
		 */
		isVisible = false;

		/**
		 * Creates a new instance of the AdPlacementController.
		 * @param {HTMLScriptElement} placeholderElement - The placeholder script element in the DOM.
		 * @param {object} specificPlacementConfig - The specific configuration for this placement.
		 */
		constructor( placeholderElement, specificPlacementConfig ) {
			if ( !placeholderElement || !placeholderElement.dataset || !placeholderElement.dataset.placementId ) {
				console.error( 'AdPresso Controller: Invalid placeholderElement provided.' );
				this.status = 'error';
				return;
			}
			this.placeholderElement = placeholderElement;
			this.placementId = placeholderElement.dataset.placementId;
			this.config = specificPlacementConfig;

			if ( !this.config ) {
				console.warn( `AdPresso Controller [P#${this.placementId}]: Configuration not found. Placeholder will be removed.` );
				this.status = 'error';
				this.removePlaceholder();
				this.dispatchError( 'Configuration not found' );
				return;
			}

			this.itemConfig = this.config.item || null;
			if ( !this.itemConfig ) {
				console.warn( `AdPresso Controller [P#${this.placementId}]: No item (Ad/Group) configured. Placeholder will be removed.` );
				this.status = 'error';
				this.removePlaceholder();
				this.dispatchError( 'No item configured' );
				return;
			}

			this.status = 'initialized';
			AdPresso.events.dispatch( 'adpresso:placementInitialized', {
				placementId:        this.placementId,
				controller:         this,
				config:             this.config,
				placeholderElement: this.placeholderElement
			} );
		}

		/**
		 * Starts the main processing for this placement.
		 * Will be called by the main script or a Lazy Loader module.
		 */
		async process() {
			if ( this.status !== 'initialized' && this.status !== 'pending_processing' ) {
				if ( IS_DEBUG_MODE ) {
					console.log( `AdPresso Debug [P#${this.placementId}]: Processing aborted, status is ${this.status}.` );
				}
				return;
			}

			this.status = 'processing';
			if ( IS_DEBUG_MODE ) {
				AdPresso.events.dispatch( 'adpresso:debugStatusUpdate', {placementId: this.placementId, status: 'processing_frontend', reason: 'Starting frontend checks...'} );
			}

			try {
				if ( AdPresso.privacy && typeof AdPresso.privacy.getEffectiveConsentDetails === 'function' ) {
					if ( IS_DEBUG_MODE ) {
						console.log( `AdPresso Controller [P#${this.placementId}]: Awaiting privacy consent details...` );
					}
					this.consentInfo = await AdPresso.privacy.getEffectiveConsentDetails( this.config, this.itemConfig );
					if ( IS_DEBUG_MODE ) {
						AdPresso.events.dispatch( 'adpresso:debugStatusUpdate', {
							placementId: this.placementId,
							status:      `consent-${this.consentInfo.status}`,
							reason:      `Privacy: ${this.consentInfo.reason}`
						} );
						console.log( `AdPresso Controller [P#${this.placementId}]: Consent details received:`, this.consentInfo );
					}

					if ( this.consentInfo.status === 'rejected' ) {
						this.skipProcessing( `Consent rejected: ${this.consentInfo.reason}` );
						// Optional: this.renderFallback('privacy_rejected', { reason: this.consentInfo.reason });
						return;
					}
					if ( this.consentInfo.status === 'unknown' ) {
						this.skipProcessing( `Consent unknown: ${this.consentInfo.reason}` );
						return;
					}
				} else {
					if ( IS_DEBUG_MODE ) {
						console.log( `AdPresso Controller [P#${this.placementId}]: Privacy module not active/found. Proceeding without consent check.` );
					}
					this.consentInfo = {status: 'not_needed', reason: 'Privacy module inactive', renderNPA: false};
				}

				// 1. Event for privacy modules or other pre-condition checks
				let preConditionEvent = {placementId: this.placementId, controller: this, proceed: true, skipReason: ''};
				AdPresso.events.dispatch( 'adpresso:beforePlacementProcessing', preConditionEvent );
				if ( !preConditionEvent.proceed ) {
					this.skipProcessing( preConditionEvent.skipReason || 'Processing skipped by module (before conditions)' );
					// A module could also call renderFallback here
					return;
				}

				// 2. Check the placement frontend conditions
				if ( !await AdPresso.evaluateConditionsJS( this.config.placement_conditions_json, this.placementId, null ) ) {
					this.skipProcessing( 'Placement frontend conditions not met' );
					return;
				}
				AdPresso.events.dispatch( 'adpresso:placementConditionsMet', {placementId: this.placementId, controller: this} );

				// 3. Check the item (Ad/Group) frontend conditions
				if ( !await AdPresso.evaluateConditionsJS( this.config.item_conditions_json, this.placementId, this.itemConfig.id || this.itemConfig.adId ) ) {
					this.skipProcessing( `Item (${this.itemConfig.type || 'N/A'}) frontend conditions not met` );
					return;
				}
				AdPresso.events.dispatch( 'adpresso:itemConditionsMet', {placementId: this.placementId, controller: this, itemConfig: this.itemConfig} );

				// 4. Event for modules like Lazy Loading, Capping, A/B Tests, etc. before the ad selection
				let adSelectionEventData = {
					placementId: this.placementId,
					controller:  this,
					itemConfig:  this.itemConfig,
					proceed:     true, // Modules can set this to false to skip ad selection
					skipReason:  ''
					// Modules can modify a list of candidate ads here
					// candidateAdConfigs: (this.itemConfig.type === 'group') ? [...Object.values(this.itemConfig.ads)] : [this.itemConfig]
				};
				AdPresso.events.dispatch( 'adpresso:beforeAdSelection', adSelectionEventData );

				if ( !adSelectionEventData.proceed ) {
					this.skipProcessing( adSelectionEventData.skipReason || 'Skipped by module before ad selection' );
					return;
				}

				// 5. Chose ads to render
				if ( this.itemConfig.type === 'group' ) {
					this.adsToRenderConfigs = await AdPresso.utils.selectAdsFromGroup( this.itemConfig, this.placementId, adSelectionEventData );
				} else {
					this.adsToRenderConfigs = [this.itemConfig];
				}

				if ( !this.adsToRenderConfigs || this.adsToRenderConfigs.length === 0 ) {
					this.skipProcessing( 'No suitable ad found after selection process' );
					return;
				}

				// Ads are selected, and ready to render
				this.status = 'ready_to_render';
				AdPresso.events.dispatch( 'adpresso:placementReadyToRender', {
					placementId:        this.placementId,
					controller:         this,
					adsToRenderConfigs: this.adsToRenderConfigs,
					placeholderElement: this.placeholderElement
				} );

			} catch ( error ) {
				console.error( `AdPresso Controller [P#${this.placementId}]: Error during processing:`, error );
				this.dispatchError( `JS Error: ${error.message}` );
				this.removePlaceholder();
			}
		}

		skipProcessing( reason = 'Skipped by controller' ) {
			this.status = 'skipped';
			if ( IS_DEBUG_MODE ) {
				AdPresso.events.dispatch( 'adpresso:debugStatusUpdate', {placementId: this.placementId, status: 'skipped', reason: reason} );
			}
			AdPresso.events.dispatch( 'adpresso:placementSkipped', {placementId: this.placementId, reason: reason, controller: this} );
			this.removePlaceholder();
		}

		markAsRendered( renderedCount = 0 ) {
			this.status = 'rendered';
			if ( IS_DEBUG_MODE ) {
				AdPresso.events.dispatch( 'adpresso:debugStatusUpdate', {placementId: this.placementId, status: 'displayed_js', reason: `${renderedCount} Ad(s) rendered.`} );
			}
			AdPresso.events.dispatch( 'adpresso:placementRendered', {placementId: this.placementId, renderedCount: renderedCount, controller: this} );
		}

		removePlaceholder() {
			if ( this.placeholderElement && this.placeholderElement.parentNode ) {
				this.placeholderElement.remove();
			}
		}

		dispatchError( errorMessage ) {
			this.status = 'error';
			if ( IS_DEBUG_MODE ) {
				AdPresso.events.dispatch( 'adpresso:debugStatusUpdate', {placementId: this.placementId, status: 'error', reason: errorMessage} );
			}
			AdPresso.events.dispatch( 'adpresso:placementError', {placementId: this.placementId, message: errorMessage, controller: this} );
		}

		// --- API for Modules ---
		proceedWithProcessing() {
			if ( this.status === 'initialized' || this.status === 'pending_processing' ) {
				this.status = 'pending_processing';
				this.process();
			}
		}

		setAdsToRender( adConfigs ) {
			this.adsToRenderConfigs = Array.isArray( adConfigs ) ? adConfigs : (adConfigs ? [adConfigs] : []);
			if ( this.adsToRenderConfigs.length > 0 ) {
				this.status = 'ready_to_render';
				AdPresso.events.dispatch( 'adpresso:placementReadyToRender', { /* data */} );
			} else {
				this.skipProcessing( 'No ads set by module' );
			}
		}

		renderFallback( fallbackType, data = {} ) {
			this.status = 'rendered_fallback';
			if ( IS_DEBUG_MODE ) {
				AdPresso.events.dispatch( 'adpresso:debugStatusUpdate', { /* data */} );
			}
			AdPresso.events.dispatch( 'adpresso:renderFallback', { /* data */} );
		}

	}

	AdPresso.AdPlacementController = AdPlacementController;

})( window.AdPresso, window.adpressoData?.placementConfig || {} );
