import {memo, useEffect, useCallback, useMemo, useRef, forwardRef} from '@wordpress/element';
import FieldRenderer from '../../../design/FieldRenderer';
import SummaryRenderer from './SummaryRenderer';

const Section = forwardRef(( {entityData, section, allMetaData, onDataChange, availableConditions, compatibleConditions, i18n, setDependentFields, setCompatibleConditions, injectedFields, isCollapsed, onToggleSection, sectionId, onSetDirty}, ref ) => {

	const handleToggle = useCallback( () => {
		onToggleSection( sectionId );
	}, [onToggleSection, sectionId] );


	const { controllerFields, regularFields } = useMemo(() => {
		const controllers = [];
		const regulars = [];

		// Make sure, that section.fields exist
		(section.fields || []).forEach(field => {
			if (field.controls_dependencies === true) {
				controllers.push(field);
			} else {
				regulars.push(field);
			}
		});

		return { controllerFields: controllers, regularFields: regulars };
	}, [section.fields]);

	// Find the master field
	const controllerField = useMemo(
		() => section.fields.find( f => f.controls_dependencies === true ),
		[section.fields]
	);
	const selectedOption = useMemo( () => {
		if ( ! controllerField ) {
			return null;
		}
		const selectedValue = allMetaData[controllerField.id];
		return controllerField.options ? controllerField.options[selectedValue] : null;
	}, [controllerField, allMetaData] );

	// Take care of dependent fields and the condition-compatibility restriction
	useEffect( () => {
		if ( typeof setDependentFields === 'function' ) {
			setDependentFields( selectedOption?.dependent_fields || [] );
		}
		if ( typeof setCompatibleConditions === 'function' ) {
			setCompatibleConditions( selectedOption?.compatible_conditions ?? null );
		}
	}, [selectedOption, setDependentFields, setCompatibleConditions] );

	// Narrows the condition catalog to whatever the currently selected type allows
	const conditionsForBuilder = useMemo( () => {
		if ( !availableConditions || !Array.isArray( compatibleConditions ) ) {
			return availableConditions;
		}
		return Object.fromEntries(
			Object.entries( availableConditions ).map( ( [id, config] ) => [
				id,
				{...config, incompatibleWithType: !compatibleConditions.includes( id )}
			] )
		);
	}, [availableConditions, compatibleConditions] );

	// Never-saved fields (incl. collapsed sections and type fields after a type switch) get their
	// registered default into the form state, so a save sends it like the classic form does.
	useEffect( () => {
		const allFields = [...(section.fields || []), ...(Array.isArray( injectedFields ) ? injectedFields : [])];
		allFields.forEach( ( field ) => {
			if ( !field?.id || field.default === undefined || field.id === 'content' || field.id === 'conditions_tree' ) {
				return;
			}
			const current = field.meta_key ? allMetaData?.[field.meta_key]?.[field.id] : allMetaData?.[field.id];
			if ( current === undefined ) {
				onDataChange( field.id, field.default, field.meta_key || null, {silent: true} );
			}
		} );
	}, [section.fields, injectedFields, allMetaData, onDataChange] );

	const conditionsField = useMemo( () => ({id: 'conditions_tree', type: 'conditions'}), [] );

	// The assignment field keeps its unsaved changes in its own state: once shown, it stays mounted
	// (hidden) while the section is collapsed, or a save would send none of them.
	const keepsOwnState = useMemo( () => (section.fields || []).some( field => field?.type === 'assignment' ), [section.fields] );
	const entityId = entityData?.id;
	const openedFor = useRef( null );
	if ( !isCollapsed ) {
		openedFor.current = entityId;
	}
	const showFields = !isCollapsed || (keepsOwnState && openedFor.current === entityId);

	const renderFieldList = (fields) => {
		if (!Array.isArray(fields) || fields.length === 0) return null;
		return fields.map(field => (
			<FieldRenderer
				ref={ref}
				key={field.id}
				field={field}
				allMetaData={allMetaData}
				onDataChange={onDataChange}
				entityData={entityData}
				onSetDirty={onSetDirty}
				fields={fields}
				variantClass={field.class}
			/>
		));
	};

	return (
		<div className={`adpresso-modal-section ${isCollapsed ? 'is-collapsed' : 'is-open'}`}>
			<h2 className="adpresso-modal-section-title" onClick={handleToggle}>
				{section.title}
			</h2>
			{isCollapsed && (
				<div className="adpresso-modal-section-summary" onClick={handleToggle}>
					<SummaryRenderer section={section} allMetaData={allMetaData} entityData={entityData} i18n={i18n} availableConditions={availableConditions}/>
				</div>
			)}
			{showFields && (
				// Keyed by the entity, so that state never travels to the next one.
				<div className="adpresso-modal-section-fields" key={keepsOwnState ? entityId : undefined} style={isCollapsed ? {display: 'none'} : undefined}>

					{section.id === 'adpresso_conditions' ? (
						// Special case: Conditions
						<FieldRenderer field={conditionsField}
									   allMetaData={allMetaData}
									   onDataChange={onDataChange}
									   availableConditions={conditionsForBuilder}
									   entityData={entityData}
						/>
					) : (
						// Default section with sorted order
						<>
							{renderFieldList(controllerFields)}
							{renderFieldList(Array.isArray(injectedFields) ? injectedFields : [])}
							{renderFieldList(regularFields)}
						</>
					)}
				</div>
			)}
		</div>
	);
});

export default memo( Section );
