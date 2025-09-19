/**
 * AdPresso - Condition Builder Component (Mailchimp-Style)
 * =========================================================
 *
 */

import {useState, useEffect, Fragment} from '@wordpress/element';
import {Button, SelectControl, TextControl, CheckboxControl} from '@wordpress/components';
import {__} from '@wordpress/i18n';

const generateUniqueId = () => `item_${Math.random().toString( 36 ).substring( 2, 9 )}`;

const ConditionRow = ( {condition, availableConditions, onUpdate, onRemove} ) => {
	const {type, operator, value} = condition;

	const currentConditionConfig = availableConditions[type] || {operators: {}, valueField: {type: 'text'}};
	const operatorOptions = Object.entries( currentConditionConfig.operators || {} ).map( ( [opValue, opLabel] ) => ({
		label: opLabel,
		value: opValue
	}) );

	const handleUpdate = ( key, newValue ) => {
		onUpdate( {...condition, [key]: newValue} );
	};

	/**
	 * Dynamically renders the correct value input field based on the condition's config.
	 * A unique `key` is added to force React to re-mount the component when the type changes.
	 */
	const renderValueField = () => {
		const {valueField} = currentConditionConfig;
		const fieldType = valueField.type || 'text';
		const fieldKey = `${condition.id}-value-field-${type}`;

		switch ( fieldType ) {
			case 'select':
				const selectOptions = Object.entries( valueField.options || {} ).map( ( [optValue, optLabel] ) => ({
					label: optLabel,
					value: optValue
				}) );
				return (
					<SelectControl
						key={fieldKey} // Force re-mount on type change
						multiple={valueField.multiple || false}
						value={value}
						options={selectOptions}
						onChange={( newValue ) => handleUpdate( 'value', newValue )}
						placeholder={valueField.placeholder || ''}
					/>
				);

			case 'checkbox_group':
				const checkboxOptions = valueField.options || {};
				const currentValue = Array.isArray( value ) ? value : [];
				return (
					<div key={fieldKey} className="adpresso-checkbox-group">
						{Object.entries( checkboxOptions ).map( ( [cbValue, cbLabel] ) => (
							<CheckboxControl
								key={cbValue}
								label={cbLabel}
								checked={currentValue.includes( cbValue )}
								onChange={( isChecked ) => {
									const newValues = isChecked ? [...currentValue, cbValue] : currentValue.filter( v => v !== cbValue );
									handleUpdate( 'value', newValues );
								}}
							/>
						) )}
					</div>
				);

			case 'text':
			default:
				return (
					<TextControl
						key={fieldKey} // Force re-mount on type change
						value={value || ''}
						onChange={( newValue ) => handleUpdate( 'value', newValue )}
						placeholder={valueField.placeholder || 'Enter value...'}
					/>
				);
		}
	};

	return (
		<div className="adpresso-condition-row">
			<div className="adpresso-condition-part adpresso-condition-type">
				<SelectControl
					value={type}
					options={Object.entries( availableConditions ).map( ( [id, config] ) => ({
						label: config.label,
						value: id
					}) )}
					onChange={( newType ) => {
						const newTypeConfig = availableConditions[newType] || {};
						const newDefaultOperator = Object.keys( newTypeConfig.operators || {} )[0] || '';

						onUpdate( {...condition, type: newType, operator: newDefaultOperator, value: ''} );
					}}
				/>
			</div>
			<div className="adpresso-condition-part adpresso-condition-operator">
				<SelectControl
					key={`${condition.id}-operator-${type}`} // Force re-mount on type change
					value={operator}
					options={operatorOptions}
					onChange={( newOperator ) => handleUpdate( 'operator', newOperator )}
				/>
			</div>
			<div className="adpresso-condition-part adpresso-condition-value">
				{renderValueField()}
			</div>
			<div className="adpresso-condition-actions">
				<Button isSmall isDestructive icon="trash" onClick={onRemove} label={__( 'Remove Condition', 'adpresso' )}/>
			</div>
		</div>
	);
};

const ConditionGroup = ( {group, availableConditions, onUpdateGroup, onRemoveGroup, innerConnector} ) => {
	const handleAddCondition = () => {
		const defaultConditionType = Object.keys( availableConditions )[0] || 'user_role';
		const defaultConfig = availableConditions[defaultConditionType] || {};
		const defaultOperator = Object.keys( defaultConfig.operators || {'is': 'is'} )[0];

		const newCondition = {
			id:       generateUniqueId(),
			type:     defaultConditionType,
			operator: defaultOperator,
			value:    ''
		};

		const newConditions = [...group.conditions, newCondition];
		onUpdateGroup( {...group, conditions: newConditions} );
	};

	const addButtonLabel = group.conditions.length === 0
		? __( '+ Add condition', 'adpresso' )
		: `${__( '+ Add', 'adpresso' )} "${innerConnector}" ${__( 'condition', 'adpresso' )}`;

	return (
		<div className="adpresso-condition-group">
			<div className="adpresso-condition-group-body">
				{group.conditions.map( ( condition, index ) => (
					<Fragment key={condition.id || index}>
						{index > 0 && (
							<div className="adpresso-inner-connector">
								<span>{innerConnector}</span>
							</div>
						)}
						<ConditionRow
							condition={condition}
							availableConditions={availableConditions}
							onUpdate={( updatedCondition ) => {
								const newConditions = [...group.conditions];
								newConditions[index] = updatedCondition;
								onUpdateGroup( {...group, conditions: newConditions} );
							}}
							onRemove={() => {
								const newConditions = group.conditions.filter( ( _, i ) => i !== index );
								onUpdateGroup( {...group, conditions: newConditions} );
							}}
						/>
					</Fragment>
				) )}
			</div>
			<div className="adpresso-condition-group-footer">
				<Button variant="secondary" onClick={handleAddCondition}>
					{addButtonLabel}
				</Button>
			</div>
		</div>
	);
};

const ConditionBuilder = () => {
	const {conditions: availableConditions = {}} = window.adpressoConditionBuilderData || {};
	const hiddenInput = document.getElementById( 'adpresso-conditions-json-input' );

	const [conditionTree, setConditionTree] = useState( {
		outer_connector: 'AND',
		groups:          [{id: generateUniqueId(), conditions: []}]
	} );

	useEffect( () => {
		if ( hiddenInput && hiddenInput.value ) {
			try {
				const loadedData = JSON.parse( hiddenInput.value );
				if ( loadedData && Array.isArray( loadedData.groups ) ) {
					setConditionTree( loadedData );
				}
			} catch ( e ) {
				console.error( 'AdPresso Condition Builder: Could not parse initial data.', e );
			}
		}
	}, [] );

	useEffect( () => {
		if ( hiddenInput ) {
			hiddenInput.value = JSON.stringify( conditionTree );
		}
	}, [conditionTree] );

	const handleAddGroup = () => {
		const newGroup = {id: generateUniqueId(), conditions: []};
		setConditionTree( prevTree => ({
			...prevTree,
			groups: [...prevTree.groups, newGroup]
		}) );
	};

	const outerConnector = conditionTree.outer_connector;
	const innerConnector = outerConnector === 'AND' ? 'or' : 'and';
	const outerConnectorText = outerConnector === 'AND' ? 'And' : 'Or';

	return (
		<div className="adpresso-condition-builder">
			<div className="adpresso-condition-builder-header">
				<SelectControl
					label={__( 'Match', 'adpresso' )}
					value={conditionTree.outer_connector}
					options={[
						{label: __( 'all of the following groups (and)', 'adpresso' ), value: 'AND'},
						{label: __( 'any of the following groups (or)', 'adpresso' ), value: 'OR'}
					]}
					onChange={( newConnector ) => setConditionTree( {...conditionTree, outer_connector: newConnector} )}
				/>
			</div>

			{conditionTree.groups.map( ( group, groupIndex ) => (
				<Fragment key={group.id || groupIndex}>
					{groupIndex > 0 && (
						<div className="adpresso-outer-connector">
							<span>{outerConnectorText}</span>
						</div>
					)}
					<ConditionGroup
						group={group}
						availableConditions={availableConditions}
						innerConnector={innerConnector}
						onUpdateGroup={( updatedGroup ) => {
							const newGroups = [...conditionTree.groups];
							newGroups[groupIndex] = updatedGroup;
							setConditionTree( {...conditionTree, groups: newGroups} );
						}}
						onRemoveGroup={() => {
							if ( conditionTree.groups.length <= 1 ) {
								return;
							}
							const newGroups = conditionTree.groups.filter( ( _, i ) => i !== groupIndex );
							setConditionTree( {...conditionTree, groups: newGroups} );
						}}
					/>
				</Fragment>
			) )}

			<div className="adpresso-condition-builder-actions">
				<Button variant="primary" onClick={handleAddGroup}>
					{`+ Add "${outerConnectorText}" condition group`}
				</Button>
			</div>
		</div>
	);
};

export default ConditionBuilder;
