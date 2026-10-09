/**
 * Condition Builder Component (Mailchimp-Style)
 */

import './scss/main.scss';
import {useMemo, Fragment} from '@wordpress/element';
import {__} from '@wordpress/i18n';

import FieldRenderer from '../../design/FieldRenderer';
import Select from '../../design/components/Select';
import Button from '../../design/components/Button';
import ButtonGroup from '../../design/components/ButtonGroup';
import CloseIcon from '../../design/icons/CloseIcon';
import PlusIcon from '../../design/icons/PlusIcon';
import ManualLink from '../../design/partials/ManualLink';

const generateUniqueId = () => `item_${Math.random().toString( 36 ).substring( 2, 9 )}`;

// The inner connector (between conditions in a group) is always the opposite of
// the outer one (between groups) - the UI only exposes the outer toggle.
const innerFor = ( outerConnector ) => ( outerConnector === 'AND' ? 'OR' : 'AND' );

// Condition types that are exclusively managed elsewhere
const READ_ONLY_CONDITION_TYPES = [ 'max_impressions' ];

const formatMaxImpressionsValue = ( value ) => {
	if ( !value || typeof value !== 'object' ) {
		return '';
	}
	const {count, period_amount: periodAmount, period_unit: periodUnit} = value;
	return `${count} ${__( 'times per', 'adpresso' )} ${periodAmount} ${periodUnit}`;
};

const ConditionRow = ( {condition, availableConditions, onUpdate, onRemove} ) => {
	const {type, operator, value} = condition;

	const currentConditionConfig = availableConditions[type] || {operators: {}, valueField: {type: 'text'}};
	const isReadOnly = READ_ONLY_CONDITION_TYPES.includes( type );
	// Set by Section.jsx when the currently selected Placement Type (or any other type with a `compatible_conditions` restriction) no longer supports this row's condition
	const isIncompatible = !!currentConditionConfig.incompatibleWithType;

	const operatorOptions = Object.entries( currentConditionConfig.operators || {} ).map( ( [opValue, opLabel] ) => ({value: opValue, label: opLabel}) );

	const typeOptions = useMemo( () => {
		const groupedObj = Object.entries( availableConditions ).reduce( ( acc, [id, config] ) => {
			// Don't offer incompatible types for a *new* selection
			if ( config.incompatibleWithType && id !== type ) {
				return acc;
			}
			// Read-only types (e.g. max_impressions) are exclusively managed elsewhere.
			if ( READ_ONLY_CONDITION_TYPES.includes( id ) && id !== type ) {
				return acc;
			}
			const group = config.group || 'Other'; // Fallback-Group
			if ( !acc[group] ) {
				acc[group] = [];
			}
			acc[group].push( {value: id, label: config.label, disabled: !!config.premium} );
			return acc;
		}, {} );

		return Object.entries( groupedObj ).map( ([groupName, options]) => ({
			label: groupName,
			options: options
		}));
	}, [availableConditions] );

	const selectedTypeOption = useMemo(() => {
		for (const group of typeOptions) {
			if (group.options) {
				const found = group.options.find( opt => opt.value === type );
				if (found) return found;
			}
		}
		return null;
	}, [typeOptions, type]);

	const selectedOperator = operatorOptions.find( opt => opt.value === operator );

	const handleUpdate = ( key, newValue ) => {
		onUpdate( {...condition, [key]: newValue} );
	};

	// virtual field object for the FieldRenderer
	const valueFieldConfig = {
		...(currentConditionConfig.valueField || {}),
		id:    'value',
		label: ''
	};

	if ( isReadOnly ) {
		return (
			<div className="adpresso-condition-row adpresso-condition-row__readonly">
				<div className="adpresso-condition-part adpresso-condition-type">
					<span className="adpresso-condition-readonly-label">{currentConditionConfig.label || type}</span>
				</div>
				<div className="adpresso-condition-part adpresso-condition-value">
					<span className="adpresso-condition-readonly-value">{formatMaxImpressionsValue( value )}</span>
					<span className="adpresso-condition-readonly-hint">
						{__( 'Managed in the Impression Limits section', 'adpresso' )}
					</span>
				</div>
				<div className="adpresso-condition-actions">
					<Button variant="destructive" className="adpresso-btn adpresso-condition-close" icon={<CloseIcon width="7" height="7"/>} onClick={onRemove} title={__( 'Remove Condition', 'adpresso' )}/>
				</div>
			</div>
		);
	}

	return (
		<div className={`adpresso-condition-row${isIncompatible ? ' adpresso-condition-row__incompatible' : ''}`}>
			{isIncompatible && (
				<span className="adpresso-condition-incompatible-hint">
					{__( 'Not supported for the current Placement Type - this condition is ignored.', 'adpresso' )}
				</span>
			)}
			<div className="adpresso-condition-part adpresso-condition-type">
				<Select
					options={typeOptions}
					selected={selectedTypeOption}
					variantClass="adpresso-color-accent-invert"
					ariaLabel={__( 'Condition type', 'adpresso' )}
					setSelected={( newOption ) => {
						if ( !newOption ) {
							return;
						}

						const newType = newOption.value;
						const newTypeConfig = availableConditions[newType] || {};
						const newDefaultOperator = Object.keys( newTypeConfig.operators || {} )[0] || '';
						onUpdate( {...condition, type: newType, operator: newDefaultOperator, value: ''} );
					}}
				/>
			</div>
			<div className="adpresso-condition-part adpresso-condition-operator">
				<Select
					options={operatorOptions}
					selected={selectedOperator}
					setSelected={( newOperator ) => handleUpdate( 'operator', newOperator ? newOperator.value : '' )}
					variantClass="adpresso-color-accent-invert"
					ariaLabel={__( 'Operator', 'adpresso' )}
				/>
			</div>
			<div className="adpresso-condition-part adpresso-condition-value">
				<FieldRenderer
					key={`${condition.id}-${condition.type}`}
					field={valueFieldConfig}
					allMetaData={condition}
					onDataChange={handleUpdate}
					variantClass="adpresso-color-inactive"
				/>
			</div>
			<div className="adpresso-condition-actions">
				<Button variant="destructive" className="adpresso-btn adpresso-condition-close" icon={<CloseIcon width="7" height="7"/>} onClick={onRemove} title={__( 'Remove Condition', 'adpresso' )}>

				</Button>
			</div>
		</div>
	);
};

const ConditionGroup = ( {groupIndex, group, availableConditions, onUpdateGroup, onRemoveGroup, innerConnector} ) => {
	const handleAddCondition = () => {
		const selectableIds = Object.keys( availableConditions ).filter( id => !READ_ONLY_CONDITION_TYPES.includes( id ) );
		const compatibleIds = selectableIds.filter( id => !availableConditions[id]?.incompatibleWithType );
		const idsToConsider = compatibleIds.length > 0 ? compatibleIds : selectableIds;
		const defaultConditionType = idsToConsider[0] || 'user_role';
		const defaultConfig = availableConditions[defaultConditionType] || {};
		const defaultOperator = Object.keys( defaultConfig.operators || {'is': 'is'} )[0];
		const newCondition = {id: generateUniqueId(), type: defaultConditionType, operator: defaultOperator, value: ''};
		const newConditions = [...group.conditions, newCondition];
		onUpdateGroup( {...group, conditions: newConditions} );

	};

	const addButtonLabel = group.conditions.length === 0
		? __( 'Add condition', 'adpresso' )
		: `${__( 'Add', 'adpresso' )} ${innerConnector} ${__( 'condition', 'adpresso' )}`;

	return (
		<div className="adpresso-condition-group">
			<div className="adpresso-condition-group-body">
				{group.conditions.map( ( condition, index ) => (
					<Fragment key={condition.id || index}>
						{index > 0 && <div className="adpresso-inner-connector"><span className="adpresso-pill">{innerConnector}</span></div>}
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
				{groupIndex > 0 && (
					<div className="adpresso-condition-actions">
						<Button variant="destructive-invert" className="adpresso-btn adpresso-condition-close" icon={<CloseIcon width="7" height="7"/>} onClick={onRemoveGroup} title={__( 'Remove Group', 'adpresso' )}/>
					</div>
				)}
			</div>
			<div className="adpresso-condition-group-footer">
				<Button icon={<PlusIcon width="13" height="13"/>} variant="accent" className="adpresso-btn adpresso-btn-action" onClick={handleAddCondition}>
					{addButtonLabel}
				</Button>
			</div>
		</div>
	);
};

const ConditionBuilder = ( {value, onChange, availableConditions} ) => {
	const conditionTree = value || {outer_connector: 'AND', groups: [{id: generateUniqueId(), inner_connector: 'OR', conditions: []}]};

	const handleAddGroup = () => {
		const newGroup = {id: generateUniqueId(), inner_connector: innerFor( conditionTree.outer_connector ), conditions: []};
		onChange( {
			...conditionTree,
			groups: [...conditionTree.groups, newGroup]
		} );
	};

	const handleOuterConnectorChange = ( newConnectorKey ) => {
		onChange( {
			...conditionTree,
			outer_connector: newConnectorKey,
			groups:          conditionTree.groups.map( ( group ) => ({...group, inner_connector: innerFor( newConnectorKey )}) )
		} );
	};

	const outerConnector = conditionTree.outer_connector;
	const innerConnector = outerConnector === 'AND' ? __( 'OR', 'adpresso' ) : __( 'AND', 'adpresso' );
	const outerConnectorText = outerConnector === 'AND' ? __( 'AND', 'adpresso' ) : __( 'OR', 'adpresso' );

	const connectorOptions = [
		{label: __( 'all of the following sets (AND)', 'adpresso' ), key: 'AND'},
		{label: __( 'any of the following sets (OR)', 'adpresso' ), key: 'OR'}
	];
	const selectedConnector = connectorOptions.find( opt => opt.key === outerConnector );

	return (
		<div className="adpresso-condition-builder">
			<div className="adpresso-condition-builder-header">
				<ButtonGroup
					options={connectorOptions}
					value={outerConnector}
					onChange={handleOuterConnectorChange}
				/>
				<span>{__( 'of these groups must be true:', 'adpresso' )}</span>
				<ManualLink url="https://wpadpresso.com/docs/conditions/?utm_source=plugin-backend&utm_medium=manual-link&utm_campaign=conditions&utm_content=modal" />
			</div>

			{conditionTree.groups.map( ( group, groupIndex ) => (
				<Fragment key={group.id || groupIndex}>
					{groupIndex > 0 && <div className="adpresso-outer-connector"><span className="adpresso-pill">{outerConnectorText}</span></div>}
					<ConditionGroup
						groupIndex={groupIndex}
						group={group}
						availableConditions={availableConditions}
						innerConnector={innerConnector}
						onUpdateGroup={( updatedGroup ) => {
							const newGroups = [...conditionTree.groups];
							newGroups[groupIndex] = {...updatedGroup, inner_connector: innerFor( outerConnector )};
							onChange( {...conditionTree, groups: newGroups} );
						}}
						onRemoveGroup={() => {
							if ( conditionTree.groups.length <= 1 ) {
								return;
							}
							const newGroups = conditionTree.groups.filter( ( _, i ) => i !== groupIndex );
							onChange( {...conditionTree, groups: newGroups} );
						}}
					/>
				</Fragment>
			) )}

			<div className="adpresso-condition-builder-actions">
				<Button icon={<PlusIcon width="13" height="13"/>} variant="primary" className="adpresso-btn adpresso-btn-action" onClick={handleAddGroup}>
					{`Add ${outerConnectorText} condition set`}
				</Button>
			</div>
		</div>
	);
};

export default ConditionBuilder;
