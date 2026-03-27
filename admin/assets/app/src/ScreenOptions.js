import {Dropdown, Button} from '@wordpress/components';
import {__} from '@wordpress/i18n';
import CheckboxButtonGroup from '../../design/components/CheckboxButtonGroup';

const ScreenOptions = ( {allColumns, visibleColumns, setVisibleColumns, label = __( 'Show columns', 'adpresso' )} ) => {

	const buttonGroupValues = {};
	Object.keys( visibleColumns ).forEach( key => {
		if ( visibleColumns[key] ) {
			buttonGroupValues[key] = '1';
		}
	} );

	const handleGroupChange = ( newValues ) => {
		// Konvertiere zurück zu Boolean für die App ({ key: '1' } -> { key: true })
		const booleanState = {};
		allColumns.forEach( col => {
			booleanState[col.key] = !!newValues[col.key];
		} );
		setVisibleColumns( booleanState );
	};

	// 3. Value Vorbereitung: visibleColumns ist { key: true }.
	// CheckboxButtonGroupField erwartet { key: '1' }.
	const fieldValue = {};
	Object.keys( visibleColumns ).forEach( key => {
		if ( visibleColumns[key] ) {
			fieldValue[key] = '1';
		}
	} );

	return (
		<Dropdown
			className="adpresso-screen-options-dropdown"
			popoverProps={{
				placement: 'bottom-end',
				className: 'adpresso-screen-options-popover'
				// shift: true // Versucht es im Viewport zu halten (WordPress > 5.9)
			}}
			renderToggle={( {isOpen, onToggle} ) => (
				<Button
					onClick={onToggle}
					aria-expanded={isOpen}
					isSecondary
				>
					{__( 'Screen Options', 'adpresso' )}
				</Button>
			)}
			renderContent={() => (
				<div className="adpresso-screen-options-panel">
					<legend className="adpresso-screen-options-legend">{label}</legend>
					<CheckboxButtonGroup
						options={allColumns}
						values={buttonGroupValues}
						onChange={handleGroupChange}
						name="screen_options_cols"
					/>
				</div>
			)}
		/>
	);
};

export default ScreenOptions;
