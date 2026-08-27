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

	const adpressoDebugActive = Number( window.adpressoData?.adpressoDebugActive );
	const IS_DEBUG_MODE = adpressoDebugActive >= 2;

	if ( !AdPresso.events ) {
		if ( IS_DEBUG_MODE ) {
			console.error( 'AdPresso Controller: AdPresso.events (Event Bus) is not available.' );
		}
		return;
	}
	if ( typeof AdPresso.evaluateConditionsJS !== 'function' ) {
		if ( IS_DEBUG_MODE ) {
			console.error( 'AdPresso Controller: AdPresso.evaluateConditionsJS (Condition Evaluator) is not available.' );
		}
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
			if ( !placeholderElement ) {
				if ( IS_DEBUG_MODE ) {
					console.error( 'AdPresso Controller: Invalid placeholderElement provided.' );
				}
				this.status = 'error';
				return;
			}

			this.placeholderElement = placeholderElement;
			this.config = specificPlacementConfig;

			// Check if the config has an valid ID
			if ( !this.config || !this.config.id ) {
				if ( IS_DEBUG_MODE ) {
					console.warn( `AdPresso Controller: Configuration or Placement ID not found. Placeholder will be removed.` );
				}
				this.status = 'error';
				this.removePlaceholder();
				this.dispatchError( 'Configuration not found' );
				return;
			}

			this.placementId = this.config.id;

			this.itemConfig = this.config.item || null;
			// AdPipelineProcessor::_prepare_placement_output() sends the primary item's frontend-only conditions as a SIBLING of `item` on the placement config (config.item_conditions_json).
			if ( this.itemConfig && this.config.item_conditions_json ) {
				this.itemConfig.item_conditions_json = this.config.item_conditions_json;
			}
			if ( !this.itemConfig ) {
				if ( IS_DEBUG_MODE ) {
					console.warn( `AdPresso Controller [P#${this.placementId}]: No item (Ad/Group) configured. Placeholder will be removed.` );
				}
				this.status = 'error';
				this.removePlaceholder();
				this.dispatchError( 'No item configured' );
				return;
			}

			if ( window.adpressoData && window.adpressoData.debugLog && window.adpressoData.debugLog[this.placementId] ) {
				window.adpressoData.debugLog[this.placementId].execution.hook_fired = true;
			}

			// Tell the adminbar that the hook was fired.
			AdPresso.events.dispatch( 'adpresso:debugStatusUpdate', {
				placementId:   this.placementId,
				status:        'initialized_js',
				reason:        'Placeholder found in DOM.',
				placementType: this.config.placement_type,
				hookFired:     true
			} );

			// Handle automatic refresh when privacy consent is granted/revoked after initial timeout.
			AdPresso.events.on( 'adpresso:privacyStateChange', ( event ) => {
				const newState = event.detail.status;
				const oldState = this.consentInfo?.status;

				// If previously rejected/timeout, and now we have consent, we should refresh the placement.
				const wasBlockedByPrivacy = ( oldState === 'rejected' || oldState === 'unknown' );
				const nowHasConsent = ( newState === 'accepted' || newState === 'partial' );

				// consent that was there got withdrawn after we already rendered.
				const wasAllowedByPrivacy = ( oldState === 'accepted' || oldState === 'partial' || oldState === 'not_needed' );
				const nowBlocked = ( newState === 'rejected' );

				if ( wasBlockedByPrivacy && nowHasConsent ) {
					if ( IS_DEBUG_MODE ) {
						console.log( `AdPresso Controller [P#${this.placementId}]: Late consent detected (${newState}). Refreshing placement...` );
					}
					this.refresh();
				} else if ( wasAllowedByPrivacy && nowBlocked ) {
					if ( IS_DEBUG_MODE ) {
						console.log( `AdPresso Controller [P#${this.placementId}]: Consent withdrawn. Handling privacy withdrawal...` );
					}
					this.handlePrivacyWithdrawal();
				}

				// Update internal consentInfo for future reference.
				this.consentInfo = event.detail;
			} );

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
			AdPresso.events.dispatch( 'adpresso:debugStatusUpdate', {
				placementId:   this.placementId,
				status:        'processing_frontend',
				reason:        'Starting frontend checks...',
				placementType: this.config.placement_type
			} );

			try {
				// Global gates, a single, page-wide check shared across every placement
				if ( AdPresso.globalGates && typeof AdPresso.globalGates.check === 'function' ) {
					const gateResult = await AdPresso.globalGates.check();
					if ( !gateResult.allowed ) {
						this.skipProcessing( `Blocked by a global gate (${gateResult.reason || 'unknown'})` );
						return;
					}
				}

				if ( AdPresso.privacy && typeof AdPresso.privacy.getEffectiveConsentDetails === 'function' ) {
					const allowedTypes = window.adpressoData?.privacyConfig?.allowed_privacy_types || [];
					const isExceptionalType = allowedTypes.includes( this.itemConfig.type ) || allowedTypes.includes( this.itemConfig.type_slug ) || !!this.itemConfig.ignore_privacy;

					if ( isExceptionalType ) {
						if ( IS_DEBUG_MODE ) {
							console.log( `AdPresso Controller [P#${this.placementId}]: Ad "${this.itemConfig.name || this.itemConfig.type}" is exempt from privacy consent.` );
						}
						this.consentInfo = {status: 'not_needed', reason: 'Ad type exempt from privacy', renderNPA: false};
						AdPresso.events.dispatch( 'adpresso:debugStatusUpdate', {
							placementId:   this.placementId,
							status:        'consent-not_needed',
							reason:        'Privacy: Ad type exempt from privacy',
							placementType: this.config.placement_type,
							hookFired:     true
						} );
					} else {
						if ( IS_DEBUG_MODE ) {
							console.log( `AdPresso Controller [P#${this.placementId}]: Awaiting privacy consent details...` );
						}
						this.consentInfo = await AdPresso.privacy.getEffectiveConsentDetails( this.config, this.itemConfig );
					}

					AdPresso.events.dispatch( 'adpresso:debugStatusUpdate', {
						placementId:   this.placementId,
						status:        `consent-${this.consentInfo.status}`,
						reason:        `Privacy: ${this.consentInfo.reason}`,
						placementType: this.config.placement_type
					} );
					if ( IS_DEBUG_MODE ) {
						console.log( `AdPresso Controller [P#${this.placementId}]: Consent details received:`, this.consentInfo );
					}

					if ( this.consentInfo.status === 'rejected' ) {

						// 1. Prüfe auf das globale Privacy Fallback aus dem Pro-Plugin
						const globalPrivacyFallback = window.adpressoData?.globalFallbacks?.privacy;

						if ( globalPrivacyFallback && globalPrivacyFallback.config ) {
							if ( IS_DEBUG_MODE ) {
								console.log( `AdPresso Controller [P#${this.placementId}]: Consent rejected. Evaluating global privacy fallback...` );
							}

							const fallbackConfig = { ...globalPrivacyFallback.config, type_slug: globalPrivacyFallback.type };
							const fallbackAds = await this.evaluateItem( fallbackConfig );

							if ( fallbackAds && fallbackAds.length > 0 ) {
								this.adsToRenderConfigs = fallbackAds;
								this.status = 'ready_to_render';

								AdPresso.events.dispatch( 'adpresso:debugStatusUpdate', {
									placementId:   this.placementId,
									status:        'rendered_fallback',
									reason:        'Privacy consent rejected. Rendering global privacy fallback.',
									fallbackType:  'privacy_global',
									placementType: this.config.placement_type
								} );

								AdPresso.events.dispatch( 'adpresso:placementReadyToRender', {
									placementId:        this.placementId,
									controller:         this,
									adsToRenderConfigs: this.adsToRenderConfigs,
									placeholderElement: this.placeholderElement,
									isFallback:         true
								} );

								return;
							}
						}

						// Wenn kein Privacy-Fallback da ist oder es leere Ads zurückgibt -> Hart blockieren
						this.skipProcessing( `Consent rejected: ${this.consentInfo.reason}` );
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

				let selectedAds = await this.evaluateItem( this.itemConfig ) || [];
				let usingFallback = false;

				// If the primary item doesn't work, try to load a fallback.
				if ( !selectedAds || selectedAds.length === 0 ) {
					if ( IS_DEBUG_MODE ) {
						console.log( `AdPresso Controller [P#${this.placementId}]: Primary item failed. Looking for fallbacks...` );
					}

					let fallbackConfig;
					let fallbackSource = 'none';

					const globalPrivacyFallback = window.adpressoData?.globalFallbacks?.privacy;
					if (this.consentInfo?.status === 'rejected' && globalPrivacyFallback && globalPrivacyFallback.config) {
						fallbackConfig = { ...globalPrivacyFallback.config, type_slug: globalPrivacyFallback.type };
						fallbackSource = 'global_privacy';
					} else {
						fallbackConfig = this.config.fallback_item;
						fallbackSource = 'placement_local';
						if ( !fallbackConfig ) {
							const globalGeneralFallback = window.adpressoData?.globalFallbacks?.general;
							if ( globalGeneralFallback && globalGeneralFallback.config ) {
								fallbackConfig = { ...globalGeneralFallback.config, type_slug: globalGeneralFallback.type };
								fallbackSource = 'global_general';
							}
						}
					}

					if ( fallbackConfig ) {
						selectedAds = await this.evaluateItem( fallbackConfig );

						if ( selectedAds && selectedAds.length > 0 ) {
							usingFallback = true;
							AdPresso.events.dispatch( 'adpresso:debugStatusUpdate', {
								placementId:   this.placementId,
								status:        'rendered_fallback',
								reason:        `Primary item failed. Using ${fallbackSource} fallback.`,
								fallbackType:  fallbackSource,
								placementType: this.config.placement_type
							} );
						}
					}
				}

				if ( !selectedAds || selectedAds.length === 0 ) {
					this.skipProcessing( 'No suitable ad found (Primary and Fallback failed)' );
					return;
				}

				this.adsToRenderConfigs = selectedAds;

				// Ads are selected, and ready to render
				this.status = 'ready_to_render';
				AdPresso.events.dispatch( 'adpresso:placementReadyToRender', {
					placementId:        this.placementId,
					controller:         this,
					adsToRenderConfigs: this.adsToRenderConfigs,
					placeholderElement: this.placeholderElement,
					isFallback:         usingFallback // Info for Debugging/Events
				} );

			} catch ( error ) {
				if ( IS_DEBUG_MODE ) {
					console.error( `AdPresso Controller [P#${this.placementId}]: Error during processing:`, error );
				}
				this.dispatchError( `JS Error: ${error.message}` );
				this.removePlaceholder();
			}
		}

		/**
		 * Helper: Evaluates a single item (Ad or Group) and selects ads to render.
		 * Returns an array of ad configs or null if conditions failed.
		 */
		async evaluateItem( itemConfig ) {
			// 1. Check Item Conditions
			if ( !await AdPresso.evaluateConditionsJS( itemConfig.item_conditions_json, this.placementId, itemConfig.id || itemConfig.adId ) ) {
				if ( IS_DEBUG_MODE ) {
					console.log( `AdPresso Controller [P#${this.placementId}]: Item conditions not met for ${itemConfig.type || 'Ad'}.` );
				}
				return null;
			}

			// 1b. Scheduling - live check against the browser's clock (see scheduling-check.js)
			if ( itemConfig.schedule && typeof AdPresso.isWithinSchedule === 'function' && !AdPresso.isWithinSchedule( itemConfig.schedule ) ) {
				if ( IS_DEBUG_MODE ) {
					console.log( `AdPresso Controller [P#${this.placementId}]: Item outside its scheduled window.` );
				}
				return null;
			}

			let resumeFn;
			// 2. Event for modules (Capping, etc.)
			let adSelectionEventData = {
				placementId: this.placementId,
				controller:  this,
				itemConfig:  itemConfig,
				proceed:     true,
				skipReason:  '',
				asyncValidation: false,
				resume:          () => {
					if ( resumeFn ) resumeFn();
				}
			};
			AdPresso.events.dispatch( 'adpresso:beforeAdSelection', adSelectionEventData );

			if ( adSelectionEventData.asyncValidation ) {
				await new Promise( resolve => {
					resumeFn = resolve;
				} );
			}

			if ( !adSelectionEventData.proceed ) {
				if ( IS_DEBUG_MODE ) {
					console.log( `AdPresso: Item skipped by module: ${adSelectionEventData.skipReason}` );
				}
				return null;
			}

			// 3. Select ads
			// Check for type_slug (for the Fallback) or type (for main item)
			const isGroup = (itemConfig.type === 'group' || itemConfig.type_slug === 'group');

			if ( isGroup ) {
				return await AdPresso.utils.selectAdsFromGroup( itemConfig, this.placementId, adSelectionEventData );
			} else {
				return [itemConfig];
			}
		}

		skipProcessing( reason = 'Skipped by controller' ) {
			this.status = 'skipped';
			AdPresso.events.dispatch( 'adpresso:debugStatusUpdate', {
				placementId:   this.placementId,
				status:        'skipped',
				reason:        reason,
				placementType: this.config.placement_type
			} );
			AdPresso.events.dispatch( 'adpresso:placementSkipped', {placementId: this.placementId, reason: reason, controller: this} );
			this.removePlaceholder();
		}

		markAsRendered( renderedCount = 0 ) {
			this.status = 'rendered';
			AdPresso.events.dispatch( 'adpresso:debugStatusUpdate', {
				placementId:   this.placementId,
				status:        'displayed_js',
				reason:        `${renderedCount} Ad(s) rendered.`,
				placementType: this.config.placement_type
			} );
			AdPresso.events.dispatch( 'adpresso:placementRendered', {placementId: this.placementId, renderedCount: renderedCount, controller: this} );
		}

		removePlaceholder() {
			if ( this.placeholderElement && this.placeholderElement.parentNode ) {
				this.placeholderElement.remove();
			}
		}

		dispatchError( errorMessage ) {
			this.status = 'error';
			AdPresso.events.dispatch( 'adpresso:debugStatusUpdate', {
				placementId:   this.placementId,
				status:        'error',
				reason:        errorMessage,
				placementType: this.config?.placement_type
			} );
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
			const reason = data.reason || `Rendering ${fallbackType} fallback.`;
			AdPresso.events.dispatch( 'adpresso:debugStatusUpdate', {
				placementId: this.placementId,
				status: 'rendered_fallback',
				reason: reason,
				fallbackType: fallbackType
			} );
			AdPresso.events.dispatch( 'adpresso:renderFallback', {
				placementId: this.placementId,
				fallbackType: fallbackType,
				data: data,
				controller: this
			} );
		}

		refresh() {
			const canRefresh = ['rendered', 'skipped', 'rendered_fallback'].includes(this.status);

			if ( ! canRefresh ) {
				if ( IS_DEBUG_MODE ) console.log(`AdPresso: Refresh blocked, status is "${this.status}"`);
				return;
			}

			this.status = 'processing_refresh'; // Wichtig: Status ändern

			this.evaluateItem( this.itemConfig ).then( selectedAds => {
				if ( selectedAds && selectedAds.length > 0 ) {
					this.adsToRenderConfigs = selectedAds;

					AdPresso.events.dispatch( 'adpresso:placementReadyToRender', {
						placementId:        this.placementId,
						controller:         this,
						adsToRenderConfigs: this.adsToRenderConfigs,
						placeholderElement: this.placeholderElement,
						isRefresh:          true
					} );
				} else {
					// Falls keine Ads gefunden wurden, zurück auf rendered setzen
					this.status = 'skipped';
				}
			} );
		}

		/**
		 * Reacts to consent being withdrawn after this placement already showed something.
		 */
		handlePrivacyWithdrawal() {
			const canWithdraw = ['rendered', 'rendered_fallback'].includes( this.status );
			if ( ! canWithdraw ) {
				return;
			}

			const globalPrivacyFallback = window.adpressoData?.globalFallbacks?.privacy;

			const showFallbackOrRemove = ( fallbackAds ) => {
				if ( fallbackAds && fallbackAds.length > 0 ) {
					this.status = 'processing_refresh';
					this.adsToRenderConfigs = fallbackAds;
					AdPresso.events.dispatch( 'adpresso:placementReadyToRender', {
						placementId:        this.placementId,
						controller:         this,
						adsToRenderConfigs: this.adsToRenderConfigs,
						placeholderElement: this.placeholderElement,
						isRefresh:          true,
						isFallback:         true
					} );
					return;
				}

				this.removeRenderedContent();
				this.status = 'skipped';
				AdPresso.events.dispatch( 'adpresso:debugStatusUpdate', {
					placementId:   this.placementId,
					status:        'skipped',
					reason:        'Consent withdrawn after rendering, no privacy fallback available.',
					placementType: this.config.placement_type
				} );
				AdPresso.events.dispatch( 'adpresso:placementSkipped', {placementId: this.placementId, reason: 'Consent withdrawn', controller: this} );
			};

			if ( globalPrivacyFallback && globalPrivacyFallback.config ) {
				const fallbackConfig = { ...globalPrivacyFallback.config, type_slug: globalPrivacyFallback.type };
				this.evaluateItem( fallbackConfig ).then( showFallbackOrRemove );
			} else {
				showFallbackOrRemove( null );
			}
		}

		/**
		 * Removes the already-rendered ad wrapper from the DOM.
		 */
		removeRenderedContent() {
			const prefix = window.adpressoData?.frontendPrefix || 'wpadp';
			const wrapper = document.querySelector( `[data-${prefix}-wrap="${this.config.public_id}"]` );
			if ( wrapper ) {
				wrapper.remove();
			}
		}

	}

	AdPresso.AdPlacementController = AdPlacementController;

})( window.AdPresso, window.adpressoData?.placementConfig || {} );
