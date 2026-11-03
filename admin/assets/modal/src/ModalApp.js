import {useEffect, useState, useCallback} from '@wordpress/element';
import {getQueryArgs} from '@wordpress/url';
import {Modal} from '@wordpress/components';
import {__} from '@wordpress/i18n';
import ModalEntityEditor from './components/ModalEntityEditor';
import ShortcodeBuilder from './components/ShortcodeBuilder';

const useSessionStorageBoolean = ( key, defaultValue = false ) => {
	const [value, setValue] = useState( () => {
		try {
			const raw = window.sessionStorage.getItem( key );
			return raw === null ? defaultValue : raw === '1';
		} catch {
			return defaultValue;
		}
	} );

	useEffect( () => {
		try {
			window.sessionStorage.setItem( key, value ? '1' : '0' );
		} catch {}
	}, [key, value] );

	return [value, setValue];
};

const ModalApp = () => {
	const [modalConfig, setModalConfig] = useState( {isOpen: false, mode: null, context: {}} );
	const [modalTitle, setModalTitle] = useState( '' );
	const [hasUnsavedChanges, setHasUnsavedChanges] = useState( false );
	const FULLSCREEN_KEY = 'adpresso_modal_fullscreen';
	const [isFullscreen, setIsFullscreen] = useSessionStorageBoolean( FULLSCREEN_KEY, false );

	// Initial Load with URL Parameters
	useEffect( () => {
		const queryParams = getQueryArgs( window.location.search );
		const {action, entity_type, entity_id} = queryParams;

		if ( !modalConfig.isOpen && action === 'edit' && entity_type && entity_id ) {
			setModalConfig( {
				isOpen:  true,
				mode:    'edit-entity',
				context: {
					entityType:      entity_type,
					entityId:        parseInt( entity_id, 10 ),
					navigableIds:    window.adpressoAdmin?.navigableIds || [],
					navigationStack: []
				}
			} );
		}
	}, [] );

	// Global Event Listener
	useEffect( () => {
		const handleOpenModal = ( event ) => {
			const {mode = 'edit-entity', context, entityType, entityId, isInlineNavigation} = event.detail;

			// Switching to another entity would discard unsaved changes, so confirm like closing does.
			if ( modalConfig.isOpen && hasUnsavedChanges && !window.confirm( __( 'You have unsaved changes. Are you sure you want to navigate away?', 'adpresso' ) ) ) {
				return;
			}

			// Backwards compatibility for our old "adpresso:openEditModal" event
			let finalContext = context;

			if ( !context && entityType && entityId !== undefined ) {
				finalContext = {
					entityType,
					entityId,
					navigableIds:    window.adpressoAdmin?.navigableIds || [],
					navigationStack: isInlineNavigation && modalConfig.context.entityId
										 ? [...(modalConfig.context.navigationStack || []), {entityType: modalConfig.context.entityType, entityId: modalConfig.context.entityId}]
										 : []
				};
			}

			setHasUnsavedChanges( false );
			setModalConfig( {isOpen: true, mode, context: finalContext || {}} );

			// Only now the entity is really open (a switch can be cancelled above) - the list table syncs its URL on this.
			if ( mode === 'edit-entity' && finalContext?.entityType && finalContext.entityId !== undefined ) {
				AdPresso.events.dispatch( 'adpresso:modalEntityOpened', {entityType: finalContext.entityType, entityId: finalContext.entityId} );
			}
		};

		AdPresso.events.on( 'adpresso:openModal', handleOpenModal );
		AdPresso.events.on( 'adpresso:openEditModal', handleOpenModal );

		return () => {
			AdPresso.events.off( 'adpresso:openModal', handleOpenModal );
			AdPresso.events.off( 'adpresso:openEditModal', handleOpenModal );
		};
	}, [modalConfig.context, modalConfig.isOpen, hasUnsavedChanges] );

	const closeModal = useCallback( () => {
		if ( hasUnsavedChanges && !window.confirm( __( 'You have unsaved changes. Are you sure you want to close?', 'adpresso' ) ) ) {
			return;
		}
		setModalConfig( {isOpen: false, mode: null, context: {}} );
		setHasUnsavedChanges( false );
		AdPresso.events.dispatch( 'adpresso:modalClosed' );
	}, [hasUnsavedChanges] );

	if ( !modalConfig.isOpen ) {
		return null;
	}

	return (
		<Modal
			className={`adpresso-entity-editor-modal ${isFullscreen ? 'is-fullscreen' : ''} mode-${modalConfig.mode}`}
			title={modalTitle}
			onRequestClose={closeModal}
			shouldCloseOnClickOutside={true}
		>
			{modalConfig.mode === 'edit-entity' && (
				<ModalEntityEditor
					context={modalConfig.context}
					closeModal={closeModal}
					setModalTitle={setModalTitle}
					setHasUnsavedChanges={setHasUnsavedChanges}
					isFullscreen={isFullscreen}
					setIsFullscreen={setIsFullscreen}
				/>
			)}

			{modalConfig.mode === 'shortcode' && (
				<ShortcodeBuilder
					context={modalConfig.context}
					closeModal={closeModal}
					setModalTitle={setModalTitle}
					setIsFullscreen={setIsFullscreen}
					isFullscreen={isFullscreen}
				/>
			)}
		</Modal>
	);
};

export default ModalApp;
