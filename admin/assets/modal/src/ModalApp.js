import {useEffect, useState, useCallback, useRef} from '@wordpress/element';
import {addQueryArgs, getQueryArgs} from '@wordpress/url';
import {Modal, Spinner} from '@wordpress/components';
import {__} from '@wordpress/i18n';
import ModalHeader from './components/ModalHeader';
import ModalFooter from './components/ModalFooter';
import SectionRenderer from './components/SectionRenderer';
import {clearAssignmentCacheForItem} from '../../design/form-fields/AssignmentField';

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

/**
 * The main application component for the entity editing modal.
 * It listens for an event to open, fetches data, and renders the modal UI.
 */
const ModalApp = () => {
	// State to manage the entity being edited (e.g., { entityType: 'ads', entityId: 123 })
	const [editingEntity, setEditingEntity] = useState( null );
	const isNewItem = !editingEntity?.entityId || editingEntity.entityId === 0;
	const [entityCache, setEntityCache] = useState( {} );
	const [entityData, setEntityData] = useState( null );
	const [navigableIds, setNavigableIds] = useState( [] );
	const FULLSCREEN_KEY = 'adpresso_modal_fullscreen';
	const [isLoading, setIsLoading] = useState( false );
	const assignmentFieldRef = useRef( null );
	// State to track if there are unsaved changes
	const [isDirty, setIsDirty] = useState( false );
	const [navigationStack, setNavigationStack] = useState( [] );
	const stateRefs = useRef( {isDirty, editingEntity} );

	const handleSetDirty = useCallback( () => {
		setIsDirty( true );
	}, [] );

	const [isFullscreen, setIsFullscreen] = useSessionStorageBoolean( FULLSCREEN_KEY, false );

	// Save the current values in refs
	useEffect( () => {
		stateRefs.current = {isDirty, editingEntity};
	}, [isDirty, editingEntity] );

	// Listen for modal opening triggers
	useEffect( () => {
		const queryParams = getQueryArgs( window.location.search );
		const {action, entity_type, entity_id} = queryParams;

		// Only open, if we aren't already editing.
		if ( !editingEntity && action === 'edit' && entity_type && entity_id ) {
			setEditingEntity( {
				entityType: entity_type,
				entityId:   parseInt( entity_id, 10 )
			} );
		}
	}, [] );

	const handleNavigateBack = () => {
		if ( isDirty && !window.confirm( __( 'You have unsaved changes...', 'adpresso' ) ) ) {
			return;
		}
		setIsDirty( false );

		// Get the last item from the stack.
		const previousEntity = navigationStack[navigationStack.length - 1];

		if ( previousEntity ) {
			// set the `editingEntity` to the previous item
			setEditingEntity( previousEntity );
			// remove the last item from the stack
			setNavigationStack( prevStack => prevStack.slice( 0, - 1 ) );
		}
	};

	/**
	 * Effect hook to listen for the global custom event that opens the modal.
	 */
	useEffect( () => {
		const handleOpenModal = ( event ) => {
			const {isDirty: currentIsDirty, editingEntity: currentEditingEntity} = stateRefs.current;
			const {entityType, entityId, isInlineNavigation} = event.detail;
			if ( entityType ) {
				if ( isDirty && !window.confirm( __( 'You have unsaved changes. Are you sure you want to navigate away?', 'adpresso' ) ) ) {
					return;
				}
				setIsDirty( false ); // reset state for the new item

				setEditingEntity( {entityType, entityId} );
				setNavigableIds( window.adpressoAdmin?.navigableIds || [] );

				if ( isInlineNavigation && editingEntity ) {
					setNavigationStack( prevStack => [...prevStack, {entityType: editingEntity.entityType, entityId: editingEntity.entityId}] );
				} else {
					setNavigationStack( [] );
				}
			}
		};

		// Listen for the event on the document body
		AdPresso.events.on( 'adpresso:openEditModal', handleOpenModal );

		// Cleanup: remove the event listener when the component unmounts
		return () => {
			AdPresso.events.off( 'adpresso:openEditModal', handleOpenModal );
		};
	}, [] );

	/**
	 * Effect hook to fetch entity data when `editingEntity` changes.
	 */
	useEffect( () => {
		if ( !editingEntity ) {
			setEntityData( null );
			return;
		}

		const {entityType, entityId} = editingEntity;

		if ( !isNewItem && entityCache[entityId] ) {
			setEntityData( entityCache[entityId] );
			setTimeout( () => setIsLoading( false ), 100 );
			console.log( `Loaded entity #${entityId} from cache.` );
			return;
		}

		const abortController = new AbortController();
		const {signal} = abortController;

		const fetchData = async () => {
			setIsLoading( true );
			setEntityData( null ); // Clear previous data

			try {
				let endpoint;

				if ( isNewItem ) {
					endpoint = `adpresso/v1/schema/${entityType}`;
				} else {
					endpoint = `adpresso/v1/${entityType}/${entityId}`;
				}

				const data = await wp.apiFetch( {path: endpoint, signal} );
				if ( isNewItem ) {
					const newTitleMapping = {
						'ads':        __( 'New Ad', 'adpresso' ),
						'groups':     __( 'New Group', 'adpresso' ),
						'placements': __( 'New Placement', 'adpresso' )
					};

					// Fallback, for unknown types.
					data.title = newTitleMapping[entityType] || __( 'New Item', 'adpresso' );
				}

				setEntityData( data );
				if ( !isNewItem ) {
					setEntityCache( prevCache => ({
						...prevCache,
						[entityId]: data
					}) );
				}

			} catch ( error ) {
				if ( error.name !== 'AbortError' ) {
					console.error( `Error fetching entity data for ${entityType} #${entityId}:`, error );
					// Optionally close the modal or show an error state
					setEditingEntity( null );
				}
			} finally {
				if ( !signal.aborted ) {
					setIsLoading( false );
				}
			}
		};

		fetchData();

		return () => abortController.abort();
	}, [editingEntity, entityCache] );

	const [isSaving, setIsSaving] = useState( false );

	const handleDataChange = useCallback( ( fieldId, newValue, metaKey = null ) => {
		setIsDirty( true );
		setEntityData( prevData => {

			if ( !prevData ) {
				return prevData;
			}
			// Create a copy of the meta_data object.
			const newMetaData = {...prevData.meta_data};

			if ( fieldId === 'content' ) {
				return {...prevData, content: newValue};
			}

			if ( fieldId === 'conditions_tree' ) {
				if ( newValue == null || newValue === '' ) {
					return prevData;
				}
				try { JSON.parse( newValue ); } catch { return prevData; }
			}

			if ( metaKey ) {
				newMetaData[metaKey] = {...(newMetaData[metaKey] || {}), [fieldId]: newValue};
			} else {
				newMetaData[fieldId] = newValue;
			}

			return {...prevData, meta_data: newMetaData};
		} );
	}, [] );

	const handleStatusChange = ( newStatus ) => {
		setEntityData( prevData => ({...prevData, status: newStatus}) );
		setIsDirty( true );
	};

	const handleClone = useCallback( () => {
		if ( isDirty && !window.confirm( __( 'You have unsaved changes that will be lost. Are you sure you want to clone this item?', 'adpresso' ) ) ) {
			return;
		}

		setIsLoading( true );
		const {entityType, entityId} = editingEntity;

		wp.apiFetch( {
			path:   `adpresso/v1/duplicate/${entityType}/${entityId}`,
			method: 'POST'
		} )
		  .then( newEntityData => {
			  // TODO: Use global duplicate handler from App.js

			  // update the cache with new data
			  setEntityCache( prevCache => ({
				  ...prevCache,
				  [newEntityData.id]: newEntityData
			  }) );

			  // load the modal with the new entity
			  setEditingEntity( {entityType: entityType, entityId: newEntityData.id} );
			  setIsDirty( false );
		  } )
		  .catch( error => {
			  console.error( 'Clone failed:', error );
			  alert( 'Could not clone the item. ' + error.message );
			  setIsLoading( false );
		  } );

	}, [editingEntity, isDirty] );

	const handleSave = async () => {
		if ( !isDirty ) {
			return;
		}
		setIsSaving( true );
		const {entityType, entityId} = editingEntity;
		const isNewItem = !entityId || entityId === 0;

		try {
			const assignmentChanges = assignmentFieldRef.current?.getChanges() || [];
			// Prepare data payload from the current state
			const payload = {
				title:              entityData.title,
				status:             entityData.status || 'draft',
				content:            entityData.content || '',
				meta_data:          entityData.meta_data,
				assignment_changes: assignmentChanges
			};

			let response;

			if ( isNewItem ) {
				response = await wp.apiFetch( {
					path:   `adpresso/v1/${entityType}`,
					method: 'POST',
					data:   {
						...payload,
						entity_type: entityType
					}
				} );
			} else {
				response = await wp.apiFetch( {
					path:   `adpresso/v1/${entityType}/${entityId}`,
					method: 'POST',
					data:   payload
				} );
			}

			const updatedEntity = response;
			setEntityCache( prevCache => ({
				...prevCache,
				[updatedEntity.id]: updatedEntity
			}) );
			setEntityData( updatedEntity );
			setIsDirty( false );
			clearAssignmentCacheForItem( updatedEntity.id );

			if ( isNewItem ) {
				setEditingEntity( {entityType, entityId: updatedEntity.id} );
				const newUrl = addQueryArgs( window.location.href, {
					action:      'edit',
					entity_type: entityType,
					entity_id:   updatedEntity.id
				} );
				window.history.pushState( {path: newUrl}, '', newUrl );
			}

			const eventName = isNewItem ? 'adpresso:entityCreated' : 'adpresso:entityUpdated';
			const eventMessage = isNewItem ? __( 'Items successfully created.', 'adpresso' ) : __( 'Items successfully updated.', 'adpresso' );
			AdPresso.events.dispatch( eventName, {
				bubbles: true,
				detail:  {
					entityType:  entityType,
					entityId:    isNewItem ? updatedEntity.id : entityId,
					updatedData: updatedEntity
				}
			} );
			if ( window.AdPresso?.notifications ) {
				window.AdPresso.notifications.addSuccess( eventMessage );
			}

		} catch ( error ) {
			console.error( 'Error saving entity:', error );
			alert( 'Error: Could not save changes. Please check the console for details.' );
			if ( window.AdPresso?.notifications ) {
				window.AdPresso.notifications.addError( __( 'Item couldn´t be created.', 'adpresso' ) );
			}
		} finally {
			setIsSaving( false );
		}
	};

	const handleRefresh = () => {
		if ( isDirty && !window.confirm( __( 'You have unsaved changes that will be lost. Are you sure you want to refresh?', 'adpresso' ) ) ) {
			return;
		}
		setIsDirty( false );

		const {entityId} = editingEntity;

		console.log( `Refreshing data for entity #${entityId}...` );

		// Empty the cache
		setEntityCache( prevCache => {
			const newCache = {...prevCache};
			delete newCache[entityId];
			return newCache;
		} );

		setIsLoading( true );

		// Important: We need to re-trigger useEffect.
		// Since `entityCache` is a dependency, a re-render would do this,
		// but to force it, we can reset `setEditingEntity` with the same value.
		setEditingEntity( {...editingEntity} );
	};

	const handleDelete = async () => {
		if ( !window.confirm( __( 'Are you sure you want to move this item to the trash?', 'adpresso' ) ) ) {
			return;
		}

		setIsSaving( true );
		const {entityType, entityId} = editingEntity;

		try {
			await wp.apiFetch( {
				path:   `adpresso/v1/${entityType}/${entityId}`,
				method: 'DELETE'
			} );

			AdPresso.events.dispatch( 'adpresso:entityDeleted', {
				entityType: entityType,
				entityId:   entityId
			} );

			// Close the modal after deleting
			setEditingEntity( null );
			setIsDirty( false );

		} catch ( error ) {
			console.error( 'Error deleting entity:', error );
			alert( 'Error: Could not delete item. Please check the console for details.' );
		} finally {
			setIsSaving( false );
		}
	};

	const handleTitleChange = ( newTitle ) => {
		setEntityData( prevData => ({...prevData, title: newTitle}) );
		setIsDirty( true );
	};

	const handleNavigation = ( direction ) => {
		if ( isDirty && !window.confirm( __( 'You have unsaved changes. Are you sure you want to navigate away?', 'adpresso' ) ) ) {
			return;
		}

		setIsLoading( true );

		const currentId = editingEntity.entityId;
		const currentIndex = navigableIds.indexOf( currentId );
		if ( currentIndex === - 1 ) {
			return;
		}

		let newEntityId = null;
		if ( direction === 'prev' && currentIndex > 0 ) {
			newEntityId = navigableIds[currentIndex - 1];
		} else if ( direction === 'next' && currentIndex < navigableIds.length - 1 ) {
			newEntityId = navigableIds[currentIndex + 1];
		}

		if ( newEntityId ) {
			setIsDirty( false );
			setEditingEntity( prev => ({...prev, entityId: newEntityId}) );
		}
	};

	const closeModal = () => {
		if ( isDirty && !window.confirm( __( 'You have unsaved changes. Are you sure you want to close?', 'adpresso' ) ) ) {
			return;
		}

		if ( editingEntity ) {
			clearAssignmentCacheForItem( editingEntity.entityId );
		}

		setEditingEntity( null );
		setIsDirty( false );
		AdPresso.events.dispatch( 'adpresso:modalClosed' );
	};

	const currentIndex = navigableIds.indexOf( editingEntity?.entityId );
	const isPrevDisabled = currentIndex <= 0;
	const isNextDisabled = currentIndex >= navigableIds.length - 1;

	// If no entity is being edited, render nothing (modal is closed).
	if ( !editingEntity ) {
		return null;
	}

	const previousEntity = navigationStack.length > 0 ? navigationStack[navigationStack.length - 1] : null;

	return (
		<Modal
			className={`adpresso-entity-editor-modal ${isFullscreen ? 'is-fullscreen' : ''}`}
			title={__( 'Edit Item', 'adpresso' )}
			onRequestClose={closeModal}
			shouldCloseOnClickOutside={true}
		>
			{isLoading && (
				<div className="adpresso-modal-spinner">
					<Spinner/>
				</div>
			)}

			{entityData && (
				<div className="adpresso-modal-content">
					<ModalHeader
						entityData={entityData}
						onTitleChange={handleTitleChange}
						onNavigate={handleNavigation}
						onClose={closeModal}
						isPrevDisabled={isPrevDisabled}
						isNextDisabled={isNextDisabled}
						onNavigateBack={handleNavigateBack}
						previousEntity={previousEntity}
						onRefresh={handleRefresh}
						setIsFullscreen={setIsFullscreen}
						isFullscreen={isFullscreen}
					/>
					<SectionRenderer
						sections={entityData.edit_ui_sections}
						allMetaData={entityData.meta_data}
						onDataChange={handleDataChange}
						availableConditions={entityData.condition_builder_data}
						entityData={entityData}
						ref={assignmentFieldRef}
						onSetDirty={handleSetDirty}
					/>
					<ModalFooter
						entityData={entityData}
						onSave={handleSave}
						onDelete={handleDelete}
						onStatusChange={handleStatusChange}
						/*[adpresso_fs()->can_use_premium_code()]*/
						onClone={handleClone}
						/*[adpresso_fs()->can_use_premium_code()]*/
						isDirty={isDirty}
						isSaving={isSaving}
						isNewItem={isNewItem}
					/>
				</div>
			)}
		</Modal>
	);
};

export default ModalApp;
