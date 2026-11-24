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
	// An unanswered ad blocker detection never holds an ad for longer than this.
	const ADBLOCK_TIMEOUT_MS = 5000;
	// An AdSense unit without any status after this counts as unfilled (the script never ran or answered).
	const ADSENSE_UNFILLED_TIMEOUT_MS = 8000;
	// For blocked visitors: how long a rendered primary gets to show up before it counts as blocked.
	const BLOCKED_CHECK_DELAY_MS = 1500;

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
		 * Skipped for missing consent with the placeholder kept, so a late consent can still render in place.
		 * @type {boolean}
		 */
		skippedForConsent = false;

		/**
		 * True while a fallback stands in for an item consent blocks (the privacy fallback, else the general one).
		 * @type {boolean}
		 */
		showingPrivacyFallback = false;

		/**
		 * The configuration of the ads that are selected for rendering.
		 * @type {object[]|null}
		 */
		adsToRenderConfigs = null;

		/**
		 * The item (primary or a fallback) whose ads were last sent to render.
		 * @type {object|null}
		 */
		renderedItemConfig = null;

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
		 * The view this placement belongs to: 'page', or the content loaded later it came with (dynamic-content.js).
		 * @type {string}
		 */
		viewId = 'page';

		/**
		 * The live wrapper this controller rendered into; set by the CoreRenderer.
		 * @type {HTMLElement|null}
		 */
		wrapperElement = null;

		/**
		 * Top-level nodes of the placement code on the page; set by the CoreRenderer.
		 * @type {Node[]}
		 */
		placementCodeNodes = [];

		/**
		 * True once the placement code was output (it is withheld with the privacy fallback).
		 * @type {boolean}
		 */
		placementCodeInserted = false;

		/**
		 * The consent scope changed while a render was in flight; re-checked once rendered.
		 * @type {boolean}
		 */
		scopeRecheckPending = false;

		/**
		 * The visitor's ad blocker state once checked (only checked when the ad blocker fallback is set).
		 * @type {boolean|null}
		 */
		adblockerActive = null;

		/**
		 * True while the ad blocker fallback stands in for a primary an ad blocker stops.
		 * @type {boolean}
		 */
		blockedByAdblocker = false;

		/**
		 * Which fallback replaced the primary after it rendered ('adblocker', 'adsense'), or null.
		 * @type {string|null}
		 */
		postRenderFallback = null;

		/**
		 * Why a fallback stands in ('privacy', 'adblocker', 'adsense', 'group', 'general'); null while the primary shows.
		 * The renderer hands it on in adpresso:adRendered.
		 */
		renderedFallbackReason = null;

		/**
		 * Whether what shows is the primary item (possibly without its blockable ads), not a fallback.
		 * @type {boolean}
		 */
		renderedIsPrimary = false;

		/**
		 * Stops the watchers on the rendered primary (AdSense status, blocked check).
		 * @type {Function[]}
		 */
		watchers = [];

		/**
		 * Listener for adpresso:privacyStateChange, kept so destroy() can remove it.
		 * @type {Function|null}
		 */
		privacyStateHandler = null;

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
			// Own copy: several placeholders can share one config, and the renderer writes to it.
			this.config = specificPlacementConfig ? { ...specificPlacementConfig } : specificPlacementConfig;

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

			this.itemConfig = this.config.item ? { ...this.config.item } : null;
			// AdPipelineProcessor::_prepare_placement_output() sends the primary item's frontend-only conditions as a SIBLING of `item` on the placement config (config.item_conditions_json).
			if ( this.itemConfig && this.config.item_conditions_json ) {
				this.itemConfig.item_conditions_json = this.config.item_conditions_json;
			}
			if ( !this.itemConfig && !this.config.fallback_item && !this.config.privacy_fallback_item ) {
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
			this.privacyStateHandler = ( event ) => {
				// Seen from the primary item: one bound to a banner service follows that service.
				const subject = this.itemConfig || this.config.fallback_item;
				const oldConsent = this.consentInfo ? this.consentFor( subject ) : null;
				const newConsent = this.consentFor( subject, event.detail );
				const newState = newConsent.status;
				const oldState = oldConsent?.status;

				// If previously rejected/timeout, and now we have consent, we should refresh the placement.
				// A shown item that needs no consent was never blocked (e.g. 'unknown' while a cached consent awaits the CMP).
				const wasBlockedByPrivacy = ( oldState === 'rejected' || oldState === 'unknown' )
					&& ( this.skippedForConsent || this.showingPrivacyFallback || this.renderedItemRequiresConsent() );
				// 'not_needed' from the consent source (e.g. TCF: GDPR does not apply) counts as consent.
				const isGranted = ( state ) => state === 'accepted' || state === 'partial' || state === 'not_needed';
				const nowHasConsent = isGranted( newState );

				// Consent that was there got withdrawn after we already rendered. Items that need no consent stay.
				const wasAllowedByPrivacy = isGranted( oldState );
				const nowBlocked = ( newState === 'rejected' ) && this.renderedItemRequiresConsent();

				// Consent narrowed or widened (accepted <-> partial, or the NPA flag flipped); 'not_needed' is full scope.
				const scopeLevel = ( state ) => ( state === 'not_needed' ? 'accepted' : state );
				const scopeChanged = isGranted( oldState ) && isGranted( newState )
					&& ( scopeLevel( oldState ) !== scopeLevel( newState ) || !!oldConsent?.renderNPA !== !!newConsent.renderNPA );

				// Updated first, so refresh() checks the new state.
				this.consentInfo = event.detail;

				if ( wasBlockedByPrivacy && nowHasConsent ) {
					if ( IS_DEBUG_MODE ) {
						console.log( `AdPresso Controller [P#${this.placementId}]: Late consent detected (${newState}). Refreshing placement...` );
					}
					if ( this.skippedForConsent ) {
						// Nothing was rendered yet (placeholder kept), so run the full processing instead of a refresh.
						this.skippedForConsent = false;
						this.status = 'initialized';
						this.process();
						return;
					}
					if ( this.showingPrivacyFallback ) {
						// Selects the primary, else a general fallback the consent now allows.
						this.handleConsentScopeChange();
						return;
					}
					this.refresh();
				} else if ( wasAllowedByPrivacy && nowBlocked ) {
					if ( IS_DEBUG_MODE ) {
						console.log( `AdPresso Controller [P#${this.placementId}]: Consent withdrawn. Handling privacy withdrawal...` );
					}
					this.handlePrivacyWithdrawal();
				} else if ( scopeChanged && ( this.showingPrivacyFallback || this.renderedItemRequiresConsent() ) ) {
					if ( IS_DEBUG_MODE ) {
						console.log( `AdPresso Controller [P#${this.placementId}]: Consent scope changed (${oldState} -> ${newState}). Re-rendering...` );
					}
					this.handleConsentScopeChange();
				}
			};
			AdPresso.events.on( 'adpresso:privacyStateChange', this.privacyStateHandler );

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
					// Released (e.g. content removed by dynamic-content) while this awaited: stop, render nothing.
					if ( this.status === 'destroyed' ) {
						return;
					}
					if ( !gateResult.allowed ) {
						this.skipProcessing( `Blocked by a global gate (${gateResult.reason || 'unknown'})` );
						return;
					}
				}

				// Event for privacy modules or other pre-condition checks
				let preConditionEvent = {placementId: this.placementId, controller: this, proceed: true, skipReason: ''};
				AdPresso.events.dispatch( 'adpresso:beforePlacementProcessing', preConditionEvent );
				if ( !preConditionEvent.proceed ) {
					this.skipProcessing( preConditionEvent.skipReason || 'Processing skipped by module (before conditions)' );
					return;
				}

				// Placement conditions before consent: a placement that must not run here shows no fallback either.
				if ( !await AdPresso.evaluateConditionsJS( this.config.placement_conditions_json, this.placementId, null ) ) {
					this.skipProcessing( 'Placement frontend conditions not met' );
					return;
				}
				if ( this.status === 'destroyed' ) {
					return;
				}
				AdPresso.events.dispatch( 'adpresso:placementConditionsMet', {placementId: this.placementId, controller: this} );

				if ( AdPresso.privacy && typeof AdPresso.privacy.getEffectiveConsentDetails === 'function' ) {
					const consentItem = this.itemConfig || this.config.fallback_item || {};

					// Precomputed by ConsentPolicy::add_js_flag(); a missing flag fails safe (consent needed).
					if ( consentItem.requires_consent === false ) {
						if ( IS_DEBUG_MODE ) {
							console.log( `AdPresso Controller [P#${this.placementId}]: Item "${consentItem.name || consentItem.type}" does not require consent.` );
						}
						// The visitor's actual state (not the item's 'not_needed'), so a fallback needing consent stays gated.
						this.consentInfo = this.getCurrentConsent();
						AdPresso.events.dispatch( 'adpresso:debugStatusUpdate', {
							placementId:   this.placementId,
							status:        'consent-not_needed',
							reason:        'Privacy: Item does not require consent',
							placementType: this.config.placement_type,
							hookFired:     true
						} );
					} else {
						if ( IS_DEBUG_MODE ) {
							console.log( `AdPresso Controller [P#${this.placementId}]: Awaiting privacy consent details...` );
						}
						this.consentInfo = await AdPresso.privacy.getEffectiveConsentDetails( this.config, consentItem );
						if ( this.status === 'destroyed' ) {
							return;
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

						// No answer counts as missing consent too: the fallbacks fill the slot until consent arrives.
						const itemStatus = this.consentFor( consentItem ).status;
						if ( itemStatus === 'rejected' || itemStatus === 'unknown' ) {
							await this.renderPrivacyFallbackOrSkip();
							return;
						}
					}
				} else {
					if ( IS_DEBUG_MODE ) {
						console.log( `AdPresso Controller [P#${this.placementId}]: Privacy module not active/found. Proceeding without consent check.` );
					}
					this.consentInfo = {status: 'not_needed', reason: 'Privacy module inactive', renderNPA: false};
				}

				// Ad blocker fallback: a blocked visitor gets the primary without the ads a blocker stops, else the fallback.
				let primaryConfig = this.itemConfig;
				let blockedPrimary = false;
				if ( this.itemConfig && this.getAdblockerFallback() && this.itemHasBlockableAds( this.itemConfig ) ) {
					const blocked = await this.isAdblockerActive();
					if ( this.status === 'destroyed' ) {
						return;
					}
					if ( blocked ) {
						primaryConfig = this.withoutBlockableAds( this.itemConfig );
						blockedPrimary = !primaryConfig;
					}
				}

				// null: the item's own checks failed; an empty list: a group that has no ad to show.
				const primarySelection = primaryConfig ? await this.selectItem( primaryConfig ) : null;
				let selectedAds = primarySelection || [];
				if ( this.status === 'destroyed' ) {
					return;
				}
				let usingFallback = false;
				let fallbackSource = '';
				// The item actually rendered - its layout (e.g. grid) applies, not the primary's.
				let renderedItemConfig = primaryConfig;

				if ( blockedPrimary ) {
					if ( IS_DEBUG_MODE ) {
						console.log( `AdPresso Controller [P#${this.placementId}]: Ad blocker detected and the item loads ad network code. Looking for the ad blocker fallback...` );
					}
					const substitute = await this.selectSubstitute( [ this.getAdblockerFallback(), this.getGeneralFallback() ] );
					if ( this.status === 'destroyed' ) {
						return;
					}
					if ( substitute ) {
						selectedAds = substitute.ads;
						usingFallback = true;
						fallbackSource = substitute.source;
						renderedItemConfig = substitute.config;
						this.blockedByAdblocker = true;
						AdPresso.events.dispatch( 'adpresso:debugStatusUpdate', {
							placementId:   this.placementId,
							status:        'rendered_fallback',
							reason:        `Ad blocker detected. Using ${fallbackSource} fallback.`,
							fallbackType:  fallbackSource,
							placementType: this.config.placement_type
						} );
					}
				} else if ( !selectedAds || selectedAds.length === 0 ) {
					// If the primary item doesn't work, try to load a fallback.
					if ( IS_DEBUG_MODE ) {
						console.log( `AdPresso Controller [P#${this.placementId}]: Primary item failed. Looking for fallbacks...` );
					}

					// Consent was not rejected here (that case returned above), so this is the general fallback chain:
					// a group without an ad to show offers its own fallback first.
					const candidates = [
						Array.isArray( primarySelection ) ? this.getGroupFallback( primaryConfig ) : null,
						this.getGeneralFallback()
					].filter( Boolean );

					for ( const candidate of candidates ) {
						selectedAds = await this.selectItem( candidate.config );
						if ( this.status === 'destroyed' ) {
							return;
						}
						if ( selectedAds && selectedAds.length > 0 ) {
							usingFallback = true;
							fallbackSource = candidate.source;
							renderedItemConfig = candidate.config;
							AdPresso.events.dispatch( 'adpresso:debugStatusUpdate', {
								placementId:   this.placementId,
								status:        'rendered_fallback',
								reason:        `Primary item failed. Using ${fallbackSource} fallback.`,
								fallbackType:  fallbackSource,
								placementType: this.config.placement_type
							} );
							break;
						}
					}
				}

				if ( !selectedAds || selectedAds.length === 0 ) {
					this.skipProcessing( 'No suitable ad found (Primary and Fallback failed)' );
					return;
				}

				// A fallback needing consent behind a consent-free primary: wait for an open answer like any such item.
				if ( !this.consentAllowsItem( renderedItemConfig ) && this.consentFor( renderedItemConfig )?.status === 'unknown'
					&& typeof AdPresso.privacy?.getEffectiveConsentDetails === 'function' ) {
					this.consentInfo = await AdPresso.privacy.getEffectiveConsentDetails( this.config, renderedItemConfig );
				}

				// Consent can be withdrawn while the checks above awaited.
				if ( !this.consentAllowsItem( renderedItemConfig ) ) {
					await this.renderPrivacyFallbackOrSkip();
					return;
				}

				this.adsToRenderConfigs = selectedAds;
				this.renderedItemConfig = renderedItemConfig;
				this.renderedIsPrimary = !usingFallback;
				this.renderedFallbackReason = usingFallback ? ( blockedPrimary ? 'adblocker' : ( fallbackSource === 'group' ? 'group' : 'general' ) ) : null;
				// A general fallback shown without consent stands in like the privacy fallback: placement code withheld.
				this.showingPrivacyFallback = usingFallback && !this.consentAllowsItem( null );

				// Ads are selected, and ready to render
				if ( this.status === 'destroyed' ) {
					return;
				}
				this.status = 'ready_to_render';
				AdPresso.events.dispatch( 'adpresso:placementReadyToRender', {
					placementId:        this.placementId,
					controller:         this,
					itemConfig:         renderedItemConfig,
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
		 * Consent missing: render the consent substitute, else skip with the placeholder kept for a late consent.
		 */
		async renderPrivacyFallbackOrSkip() {
			if ( IS_DEBUG_MODE ) {
				console.log( `AdPresso Controller [P#${this.placementId}]: Consent ${this.consentInfo?.status}. Evaluating fallbacks...` );
			}

			const substitute = await this.selectConsentSubstitute();
			if ( this.status === 'destroyed' ) {
				return;
			}

			if ( substitute ) {
				this.adsToRenderConfigs = substitute.ads;
				this.renderedItemConfig = substitute.config;
				this.renderedIsPrimary = false;
				this.renderedFallbackReason = 'privacy';
				this.showingPrivacyFallback = true;
				this.status = 'ready_to_render';

				AdPresso.events.dispatch( 'adpresso:debugStatusUpdate', {
					placementId:   this.placementId,
					status:        'rendered_fallback',
					reason:        `Privacy consent ${this.consentInfo?.status}. Rendering ${substitute.source} fallback.`,
					fallbackType:  substitute.source,
					placementType: this.config.placement_type
				} );

				AdPresso.events.dispatch( 'adpresso:placementReadyToRender', {
					placementId:        this.placementId,
					controller:         this,
					itemConfig:         substitute.config,
					adsToRenderConfigs: this.adsToRenderConfigs,
					placeholderElement: this.placeholderElement,
					isFallback:         true
				} );

				return;
			}

			// Placeholder stays, so a later consent can still render the ad in place.
			this.skipProcessing( `Consent rejected: ${this.consentInfo?.reason}`, true );
		}

		/**
		 * What stands in for an item consent blocks: the privacy fallback if the consent allows it, else the
		 * general fallback (PHP flags it consent-free, so it shows regardless of consent).
		 *
		 * @param {function(object): Promise<object[]|null>} select Selects the ads of a fallback config.
		 * @returns {Promise<{config: object, source: string, ads: object[]}|null>}
		 */
		async selectConsentSubstitute( select = ( config ) => this.selectItem( config ) ) {
			return this.selectSubstitute( [ this.getPrivacyFallback(), this.getGeneralFallback() ], select );
		}

		/**
		 * The first candidate the consent allows and that selects ads.
		 *
		 * @param {Array<{config: object, source: string}|null>} candidates In order of preference.
		 * @param {function(object): Promise<object[]|null>} select Selects the ads of a fallback config.
		 * @returns {Promise<{config: object, source: string, ads: object[]}|null>}
		 */
		async selectSubstitute( candidates, select = ( config ) => this.selectItem( config ) ) {
			for ( const candidate of candidates.filter( Boolean ) ) {
				if ( !this.consentAllowsItem( candidate.config ) ) {
					continue;
				}
				const ads = await select( candidate.config );
				if ( ads && ads.length > 0 ) {
					return {...candidate, ads};
				}
			}
			return null;
		}

		/**
		 * The visitor's ad blocker state from adblocker-check.js; without the detector, or past the timeout, "no blocker".
		 *
		 * @returns {Promise<boolean>}
		 */
		async isAdblockerActive() {
			if ( this.adblockerActive !== null ) {
				return this.adblockerActive;
			}
			const detect = window.adpresso?.detectAdblocker;
			if ( typeof detect !== 'function' ) {
				this.adblockerActive = false;
				return false;
			}
			try {
				const timeout = new Promise( ( resolve ) => setTimeout( () => resolve( false ), ADBLOCK_TIMEOUT_MS ) );
				this.adblockerActive = ( await Promise.race( [ detect(), timeout ] ) ) === true;
			} catch ( e ) {
				this.adblockerActive = false;
			}
			return this.adblockerActive;
		}

		isGroupConfig( item ) {
			return !!item && ( item.type === 'group' || item.type_slug === 'group' );
		}

		/**
		 * Whether the item is, or contains, an ad an ad blocker stops (PHP flags them as blockable).
		 *
		 * @param {object} itemConfig
		 * @returns {boolean}
		 */
		itemHasBlockableAds( itemConfig ) {
			if ( this.isGroupConfig( itemConfig ) ) {
				return Object.values( itemConfig.ads || {} ).some( ( ad ) => !!( ad && ad.blockable ) );
			}
			return !!itemConfig.blockable;
		}

		/**
		 * The item without the ads an ad blocker stops: a group keeps its other ads; null when nothing is left.
		 *
		 * @param {object} itemConfig
		 * @returns {object|null}
		 */
		withoutBlockableAds( itemConfig ) {
			if ( !this.isGroupConfig( itemConfig ) ) {
				return itemConfig.blockable ? null : itemConfig;
			}
			const ads = Object.fromEntries( Object.entries( itemConfig.ads || {} ).filter( ( [, ad] ) => !( ad && ad.blockable ) ) );
			return Object.keys( ads ).length > 0 ? {...itemConfig, ads} : null;
		}

		/**
		 * Selection awaits, so copies of a placement can pick the same ad: modules claim the pick synchronously,
		 * a refused claim selects again (the claimed ad is then taken).
		 */
		async selectItem( itemConfig ) {
			const attempts = Object.keys( itemConfig.ads || {} ).length + 1;
			for ( let attempt = 0; attempt < attempts; attempt++ ) {
				const selectedAds = await this.evaluateItem( itemConfig );
				if ( !selectedAds || selectedAds.length === 0 ) {
					return selectedAds;
				}

				const claim = {placementId: this.placementId, controller: this, itemConfig, ads: selectedAds, proceed: true};
				AdPresso.events.dispatch( 'adpresso:claimSelectedAds', claim );
				if ( claim.proceed ) {
					return selectedAds;
				}
			}
			return null;
		}

		/**
		 * Helper: Evaluates a single item (Ad or Group) and selects ads to render.
		 * Returns an array of ad configs or null if conditions failed.
		 */
		async evaluateItem( itemConfig ) {
			// Check Item Conditions
			if ( !await AdPresso.evaluateConditionsJS( itemConfig.item_conditions_json, this.placementId, itemConfig.id || itemConfig.adId ) ) {
				if ( IS_DEBUG_MODE ) {
					console.log( `AdPresso Controller [P#${this.placementId}]: Item conditions not met for ${itemConfig.type || 'Ad'}.` );
				}
				return null;
			}

			// Scheduling - live check against the browser's clock (see scheduling-check.js)
			if ( itemConfig.schedule && typeof AdPresso.isWithinSchedule === 'function' && !AdPresso.isWithinSchedule( itemConfig.schedule ) ) {
				if ( IS_DEBUG_MODE ) {
					console.log( `AdPresso Controller [P#${this.placementId}]: Item outside its scheduled window.` );
				}
				return null;
			}

			let resumeFn;
			// Event for modules (Capping, etc.)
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

			// Select ads
			// Check for type_slug (for the Fallback) or type (for main item)
			const isGroup = (itemConfig.type === 'group' || itemConfig.type_slug === 'group');

			if ( isGroup ) {
				return await AdPresso.utils.selectAdsFromGroup( itemConfig, this.placementId, adSelectionEventData );
			} else {
				return [itemConfig];
			}
		}

		/**
		 * Fallback for rejected consent: the placement's own privacy fallback, else the global one.
		 *
		 * @returns {{config: object, source: string}|null}
		 */
		getPrivacyFallback() {
			if ( this.config.privacy_fallback_item ) {
				return {config: this.config.privacy_fallback_item, source: 'privacy_placement'};
			}
			const globalPrivacyFallback = window.adpressoData?.globalFallbacks?.privacy;
			if ( globalPrivacyFallback && globalPrivacyFallback.config ) {
				return {config: {...globalPrivacyFallback.config, type_slug: globalPrivacyFallback.type}, source: 'privacy_global'};
			}
			return null;
		}

		/**
		 * The fallback a group brings for when none of its ads can be shown (Group::get_fallback_entity()).
		 *
		 * @param {object|null} itemConfig
		 * @returns {{config: object, source: string}|null}
		 */
		getGroupFallback( itemConfig ) {
			if ( this.isGroupConfig( itemConfig ) && itemConfig.fallback_item ) {
				return {config: itemConfig.fallback_item, source: 'group'};
			}
			return null;
		}

		/**
		 * General fallback for a primary item that rendered nothing: the placement's own, else the global one.
		 *
		 * @returns {{config: object, source: string}|null}
		 */
		getGeneralFallback() {
			if ( this.config.fallback_item ) {
				return {config: this.config.fallback_item, source: 'placement_local'};
			}
			return this.getGlobalFallback( 'general', 'global_general' );
		}

		/**
		 * Fallback for a primary an ad blocker stops (global setting, Pro).
		 *
		 * @returns {{config: object, source: string}|null}
		 */
		getAdblockerFallback() {
			return this.getGlobalFallback( 'adblocker', 'adblocker_global' );
		}

		/**
		 * Fallback for an unfilled AdSense unit (global setting, Pro).
		 *
		 * @returns {{config: object, source: string}|null}
		 */
		getAdSenseFallback() {
			return this.getGlobalFallback( 'adsense', 'adsense_global' );
		}

		getGlobalFallback( slot, source ) {
			const entry = window.adpressoData?.globalFallbacks?.[slot];
			if ( entry && entry.config ) {
				return {config: {...entry.config, type_slug: entry.type}, source};
			}
			return null;
		}

		skipProcessing( reason = 'Skipped by controller', keepPlaceholder = false ) {
			if ( this.status === 'destroyed' ) {
				return;
			}
			this.skippedForConsent = keepPlaceholder;
			this.status = 'skipped';
			AdPresso.events.dispatch( 'adpresso:debugStatusUpdate', {
				placementId:   this.placementId,
				status:        'skipped',
				reason:        reason,
				placementType: this.config.placement_type
			} );
			AdPresso.events.dispatch( 'adpresso:placementSkipped', {placementId: this.placementId, reason: reason, controller: this} );
			if ( !keepPlaceholder ) {
				this.removePlaceholder();
			}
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

			this.watchRenderedPrimary();

			if ( this.scopeRecheckPending ) {
				this.scopeRecheckPending = false;
				this.handleConsentScopeChange();
			}
		}

		/**
		 * After the primary rendered: watches its AdSense units for "unfilled" and, for blocked visitors, whether
		 * the ad shows at all. Either swaps in the matching fallback (replaceWithFallback).
		 */
		watchRenderedPrimary() {
			this.stopWatchers();
			if ( !this.renderedIsPrimary || this.postRenderFallback || !this.wrapperElement ) {
				return;
			}
			if ( this.getAdSenseFallback() ) {
				this.watchAdSense();
			}
			if ( this.getAdblockerFallback() ) {
				this.isAdblockerActive().then( ( blocked ) => {
					if ( blocked && this.status === 'rendered' && this.renderedIsPrimary ) {
						this.watchBlocked();
					}
				} );
			}
		}

		/**
		 * AdSense sets data-ad-status on each unit once it answered; a unit with no answer at all counts as unfilled
		 * after a grace period. Only when every unit stays empty does the fallback take the slot.
		 */
		watchAdSense() {
			const units = Array.from( this.wrapperElement.querySelectorAll( 'ins.adsbygoogle' ) );
			if ( !units.length || typeof MutationObserver !== 'function' ) {
				return;
			}
			const status = ( ins ) => ins.getAttribute( 'data-ad-status' );
			const isFilled = ( ins ) => status( ins ) === 'filled' || status( ins ) === 'unfill-optimized' || !!ins.querySelector( 'iframe' );
			const isUnfilled = ( ins ) => status( ins ) === 'unfilled';

			let timer = null;
			const observer = new MutationObserver( () => settle( false ) );
			const stop = () => {
				observer.disconnect();
				clearTimeout( timer );
			};
			const settle = ( timedOut ) => {
				if ( units.every( ( ins ) => isUnfilled( ins ) || ( timedOut && !isFilled( ins ) ) ) ) {
					stop();
					this.replaceWithFallback( 'adsense' );
				} else if ( units.every( isFilled ) ) {
					stop();
				}
			};
			units.forEach( ( ins ) => observer.observe( ins, {attributes: true, attributeFilter: ['data-ad-status'], childList: true} ) );
			timer = setTimeout( () => settle( true ), ADSENSE_UNFILLED_TIMEOUT_MS );
			this.watchers.push( stop );
			settle( false );
		}

		/**
		 * A blocked visitor's primary that shows nothing after the delay (hidden, collapsed, image request blocked)
		 * gives way to the ad blocker fallback.
		 */
		watchBlocked() {
			const prefix = window.adpressoData?.frontendPrefix || 'wpap';
			const timer = setTimeout( () => {
				const nodes = Array.from( this.wrapperElement?.querySelectorAll( `[data-${prefix}-rid]` ) || [] );
				if ( nodes.length > 0 && nodes.every( ( node ) => this.isCollapsed( node ) ) ) {
					this.replaceWithFallback( 'adblocker' );
				}
			}, BLOCKED_CHECK_DELAY_MS );
			this.watchers.push( () => clearTimeout( timer ) );
		}

		isCollapsed( node ) {
			if ( !node.isConnected ) {
				return true;
			}
			const style = window.getComputedStyle( node );
			if ( style.display === 'none' || style.visibility === 'hidden' ) {
				return true;
			}
			const image = node.querySelector( 'img' );
			if ( image && image.complete && image.naturalWidth === 0 ) {
				return true;
			}
			return node.offsetHeight === 0;
		}

		stopWatchers() {
			this.watchers.splice( 0 ).forEach( ( stop ) => stop() );
		}

		/**
		 * Swaps the rendered primary for a fallback: the one for the reason ('adblocker', 'adsense'), else the
		 * general fallback. Nothing suitable: the primary stays.
		 *
		 * @param {string} kind
		 */
		replaceWithFallback( kind ) {
			if ( this.status !== 'rendered' || this.postRenderFallback ) {
				return;
			}
			const own = kind === 'adsense' ? this.getAdSenseFallback() : this.getAdblockerFallback();
			this.status = 'processing_refresh';

			this.selectSubstitute( [ own, this.getGeneralFallback() ], ( config ) => this.evaluateItem( config ) ).then( ( substitute ) => {
				if ( this.status === 'destroyed' ) {
					return;
				}
				if ( !substitute ) {
					this.status = 'rendered';
					return;
				}
				this.stopWatchers();
				this.postRenderFallback = kind;
				this.blockedByAdblocker = kind === 'adblocker';
				this.adsToRenderConfigs = substitute.ads;
				this.renderedItemConfig = substitute.config;
				this.renderedIsPrimary = false;
				this.renderedFallbackReason = kind;
				AdPresso.events.dispatch( 'adpresso:debugStatusUpdate', {
					placementId:   this.placementId,
					status:        'rendered_fallback',
					reason:        `${kind === 'adsense' ? 'AdSense unit unfilled' : 'Ad blocked'}. Rendering ${substitute.source} fallback.`,
					fallbackType:  substitute.source,
					placementType: this.config.placement_type
				} );
				AdPresso.events.dispatch( 'adpresso:placementReadyToRender', {
					placementId:        this.placementId,
					controller:         this,
					itemConfig:         substitute.config,
					adsToRenderConfigs: this.adsToRenderConfigs,
					placeholderElement: this.placeholderElement,
					isRefresh:          true,
					isFallback:         true
				} );
			} ).catch( () => {
				this.status = 'rendered';
			} );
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

		// API for Modules ---
		proceedWithProcessing() {
			if ( this.status === 'initialized' || this.status === 'pending_processing' ) {
				this.status = 'pending_processing';
				this.process();
			}
		}

		refresh() {
			const canRefresh = ['rendered', 'skipped'].includes(this.status);

			if ( ! canRefresh ) {
				if ( IS_DEBUG_MODE ) console.log(`AdPresso: Refresh blocked, status is "${this.status}"`);
				return;
			}

			const previousStatus = this.status;
			this.status = 'processing_refresh';

			const baseItem = this.itemConfig || this.config.fallback_item;
			if ( !baseItem ) {
				this.status = 'skipped';
				return;
			}

			// A blocked visitor never gets the blockable ads back; without a usable rest the fallback stays.
			let refreshItem = baseItem;
			if ( this.adblockerActive && baseItem === this.itemConfig && this.getAdblockerFallback() ) {
				refreshItem = this.withoutBlockableAds( baseItem );
				if ( !refreshItem ) {
					this.status = previousStatus;
					return;
				}
			}

			// Never brings back an item the current consent doesn't allow (e.g. over a privacy fallback).
			if ( !this.consentAllowsItem( refreshItem ) ) {
				if ( IS_DEBUG_MODE ) console.log( 'AdPresso: Refresh blocked, consent does not allow the item.' );
				this.status = previousStatus;
				return;
			}

			this.evaluateItem( refreshItem ).then( selectedAds => {
				if ( this.status === 'destroyed' ) {
					return;
				}
				// Consent withdrawn while evaluating: the withdrawal was ignored (not 'rendered'), so run it now.
				if ( !this.consentAllowsItem( refreshItem ) ) {
					this.status = previousStatus;
					if ( this.status === 'rendered' && this.renderedItemRequiresConsent() ) {
						this.handlePrivacyWithdrawal();
					}
					return;
				}

				if ( selectedAds && selectedAds.length > 0 ) {
					this.adsToRenderConfigs = selectedAds;
					this.renderedItemConfig = refreshItem;
					this.renderedIsPrimary = true;
					this.renderedFallbackReason = null;
					this.postRenderFallback = null;
					this.showingPrivacyFallback = false;

					AdPresso.events.dispatch( 'adpresso:placementReadyToRender', {
						placementId:        this.placementId,
						controller:         this,
						itemConfig:         refreshItem,
						adsToRenderConfigs: this.adsToRenderConfigs,
						placeholderElement: this.placeholderElement,
						isRefresh:          true
					} );
				} else {
					// Nothing to show: what was there (e.g. the privacy fallback) stays.
					this.status = previousStatus;
					if ( this.scopeRecheckPending ) {
						this.scopeRecheckPending = false;
						this.handleConsentScopeChange();
					}
				}
			} );
		}

		/**
		 * Whether the current consent state allows rendering the given item.
		 *
		 * @param {object} item
		 * @returns {boolean}
		 */
		consentAllowsItem( item ) {
			if ( !AdPresso.privacy || ( item && item.requires_consent === false ) ) {
				return true;
			}
			const status = this.consentFor( item )?.status;
			return status === 'accepted' || status === 'partial' || status === 'not_needed';
		}

		/**
		 * Consent as it applies to one item (an ad bound to a banner service follows that service).
		 *
		 * @param {object|null} item
		 * @param {object|null} details Defaults to the current state.
		 * @returns {object|null}
		 */
		consentFor( item, details = this.consentInfo ) {
			if ( details && typeof AdPresso.privacy?.forItem === 'function' ) {
				return AdPresso.privacy.forItem( details, item || null );
			}
			return details;
		}

		/**
		 * Whether what this placement currently shows needs consent; a missing flag fails safe.
		 *
		 * @returns {boolean}
		 */
		renderedItemRequiresConsent() {
			const item = this.renderedItemConfig || this.itemConfig || this.config.fallback_item;
			return !( item && item.requires_consent === false );
		}

		/**
		 * The visitor's current consent; without a readable state it fails safe ('unknown').
		 *
		 * @returns {object}
		 */
		getCurrentConsent() {
			if ( typeof AdPresso.privacy?.getCurrentConsentDetails === 'function' ) {
				const current = AdPresso.privacy.getCurrentConsentDetails();
				if ( current && current.status ) {
					return current;
				}
			}
			return {status: 'unknown', reason: 'Consent state not available', renderNPA: false};
		}

		/**
		 * Same consent by value: the watcher re-dispatches an unchanged state as a new object.
		 *
		 * @param {object|null} a
		 * @param {object|null} b
		 * @returns {boolean}
		 */
		isSameConsent( a, b ) {
			if ( !a || !b ) {
				return a === b;
			}
			return a.status === b.status && !!a.renderNPA === !!b.renderNPA
				&& JSON.stringify( a.services || {} ) === JSON.stringify( b.services || {} );
		}

		/**
		 * Consent narrowed or widened (accepted <-> partial): select again, so NPA signal and vendor checks apply.
		 * An item the new scope doesn't allow gives way to the privacy fallback, else it is removed.
		 */
		handleConsentScopeChange() {
			if ( this.status === 'skipped' && this.skippedForConsent ) {
				this.skippedForConsent = false;
				this.status = 'initialized';
				this.process();
				return;
			}
			if ( this.status !== 'rendered' ) {
				this.scopeRecheckPending = [ 'processing', 'ready_to_render', 'rendering', 'processing_refresh' ].includes( this.status );
				return;
			}

			const scope = this.consentInfo;
			const generalFallback = this.getGeneralFallback();
			// A blocked visitor: the primary without its blockable ads, else the ad blocker fallback.
			const primary = this.itemConfig && this.adblockerActive && this.getAdblockerFallback()
				? this.withoutBlockableAds( this.itemConfig )
				: this.itemConfig;
			const candidates = [
				primary,
				this.getGroupFallback( primary )?.config,
				!primary && this.blockedByAdblocker ? this.getAdblockerFallback()?.config : null,
				generalFallback?.config
			].filter( Boolean );
			this.status = 'processing_refresh';

			const select = async () => {
				for ( const item of candidates ) {
					const ads = await this.evaluateItem( item );
					if ( !this.isSameConsent( this.consentInfo, scope ) ) {
						return 'stale';
					}
					if ( ads && ads.length > 0 && this.consentAllowsItem( item ) ) {
						return {item, ads};
					}
				}
				return null;
			};

			select().then( ( result ) => {
				if ( this.status === 'destroyed' ) {
					return;
				}
				if ( result === 'stale' ) {
					// A newer change was ignored while this ran (not 'rendered'), so handle the current state now.
					this.status = 'rendered';
					const status = this.consentFor( this.itemConfig )?.status;
					if ( status === 'accepted' || status === 'partial' || status === 'not_needed' ) {
						this.handleConsentScopeChange();
					} else if ( this.renderedItemRequiresConsent() ) {
						this.handlePrivacyWithdrawal();
					}
					return;
				}
				if ( result ) {
					this.adsToRenderConfigs = result.ads;
					this.renderedItemConfig = result.item;
					this.renderedIsPrimary = result.item === primary;
					this.renderedFallbackReason = result.item === primary ? null : 'privacy';
					this.postRenderFallback = null;
					this.showingPrivacyFallback = false;
					AdPresso.events.dispatch( 'adpresso:placementReadyToRender', {
						placementId:        this.placementId,
						controller:         this,
						itemConfig:         result.item,
						adsToRenderConfigs: this.adsToRenderConfigs,
						placeholderElement: this.placeholderElement,
						isRefresh:          true
					} );
					return;
				}
				this.status = 'rendered';
				// The privacy fallback already shows: keep it.
				if ( !this.showingPrivacyFallback ) {
					this.handlePrivacyWithdrawal( scope );
				}
			} ).catch( () => {
				this.status = 'rendered';
			} );
		}

		/**
		 * Reacts to consent being withdrawn after this placement already showed something.
		 *
		 * @param {object|null} scope Narrowed consent the item is not allowed under (null: consent withdrawn).
		 */
		handlePrivacyWithdrawal( scope = null ) {
			const canWithdraw = this.status === 'rendered';
			if ( ! canWithdraw ) {
				return;
			}

			const showFallbackOrRemove = ( fallbackAds, fallbackConfig = null ) => {
				if ( this.status === 'destroyed' ) {
					return;
				}
				if ( fallbackAds && fallbackAds.length > 0 ) {
					this.removePlacementCode();
					this.status = 'processing_refresh';
					this.adsToRenderConfigs = fallbackAds;
					this.renderedItemConfig = fallbackConfig;
					this.renderedIsPrimary = false;
					this.renderedFallbackReason = 'privacy';
					this.showingPrivacyFallback = true;
					AdPresso.events.dispatch( 'adpresso:placementReadyToRender', {
						placementId:        this.placementId,
						controller:         this,
						itemConfig:         fallbackConfig,
						adsToRenderConfigs: this.adsToRenderConfigs,
						placeholderElement: this.placeholderElement,
						isRefresh:          true,
						isFallback:         true
					} );
					return;
				}

				// With the placeholder back in place, a late consent re-renders through process().
				this.skippedForConsent = this.removeRenderedContent();
				this.showingPrivacyFallback = false;
				this.status = 'skipped';
				AdPresso.events.dispatch( 'adpresso:debugStatusUpdate', {
					placementId:   this.placementId,
					status:        'skipped',
					reason:        'Consent withdrawn after rendering, no privacy fallback available.',
					placementType: this.config.placement_type
				} );
				AdPresso.events.dispatch( 'adpresso:placementSkipped', {placementId: this.placementId, reason: 'Consent withdrawn', controller: this} );
			};

			if ( this.getPrivacyFallback() || this.getGeneralFallback() ) {
				this.selectConsentSubstitute( ( config ) => this.evaluateItem( config ) ).then( ( substitute ) => {
					// Consent came back or changed again (or a refresh started) while evaluating.
					const status = this.consentFor( this.itemConfig )?.status;
					const stillApplies = scope ? this.isSameConsent( this.consentInfo, scope ) : !( status === 'accepted' || status === 'partial' || status === 'not_needed' );
					if ( this.status !== 'rendered' || !stillApplies ) {
						return;
					}
					showFallbackOrRemove( substitute?.ads ?? null, substitute?.config ?? null );
				} );
			} else {
				showFallbackOrRemove( null );
			}
		}

		/**
		 * Removes the already-rendered ad wrapper and placement code, leaving the placeholder in their place.
		 *
		 * @returns {boolean} Whether the placeholder is in the page again (anchor for a later render).
		 */
		removeRenderedContent() {
			const prefix = window.adpressoData?.frontendPrefix || 'wpap';
			// :not(script): the placeholder carries the same attribute.
			const wrapper = this.wrapperElement || document.querySelector( `[data-${prefix}-wrap="${this.config.public_id}"]:not(script)` );
			// Only a removed wrapper takes the ads with it; raw items stay, so no anchor (a re-render would duplicate them).
			let anchored = false;
			if ( wrapper && wrapper.isConnected && this.placeholderElement ) {
				if ( !this.placeholderElement.isConnected ) {
					wrapper.parentNode.insertBefore( this.placeholderElement, wrapper );
				}
				anchored = true;
			}
			if ( wrapper ) {
				wrapper.remove();
			}
			this.wrapperElement = null;
			this.removePlacementCode();
			return anchored;
		}

		/**
		 * Removes the placement code nodes; a later render may output it again.
		 */
		removePlacementCode() {
			this.placementCodeNodes.forEach( node => node.remove() );
			this.placementCodeNodes = [];
			this.placementCodeInserted = false;
		}

		/**
		 * Detaches this controller from the page, e.g. when its content is removed again.
		 */
		destroy() {
			if ( this.status === 'destroyed' ) {
				return;
			}
			if ( this.privacyStateHandler ) {
				AdPresso.events.off( 'adpresso:privacyStateChange', this.privacyStateHandler );
				this.privacyStateHandler = null;
			}
			this.stopWatchers();
			this.status = 'destroyed';
			AdPresso.events.dispatch( 'adpresso:placementDestroyed', {placementId: this.placementId, controller: this} );
		}

	}

	AdPresso.AdPlacementController = AdPlacementController;

})( window.AdPresso, window.adpressoData?.placementConfig || {} );
