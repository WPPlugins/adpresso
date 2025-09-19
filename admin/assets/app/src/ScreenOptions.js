/**
 * AdPresso - ScreenOptions Component
 * =================================
 *
 * Renders a dropdown panel similar to WordPress's "Screen Options",
 * allowing users to toggle the visibility of columns in the data table.
 */
import { Dropdown, CheckboxControl, Button } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

const ScreenOptions = ({ allColumns, visibleColumns, setVisibleColumns }) => {

	const toggleColumn = (columnKey) => {
		const newVisibleColumns = { ...visibleColumns };
		newVisibleColumns[columnKey] = !newVisibleColumns[columnKey];
		setVisibleColumns(newVisibleColumns);
	};

	return (
		<Dropdown
			className="adpresso-screen-options-dropdown"
			contentClassName="adpresso-screen-options-content"
			popoverProps={{ placement: 'bottom-end' }}
			renderToggle={({ isOpen, onToggle }) => (
				<Button
					onClick={onToggle}
					aria-expanded={isOpen}
					isSecondary
				>
					{__('Screen Options', 'adpresso')}
				</Button>
			)}
			renderContent={() => (
				<div className="adpresso-screen-options-panel">
					<fieldset>
						<legend className="">{__('Columns', 'adpresso')}</legend>
						<div className="adpresso-screen-options-columns">
							{allColumns.map(column => (
								<CheckboxControl
									key={column.key}
									label={column.label}
									checked={visibleColumns[column.key]}
									onChange={() => toggleColumn(column.key)}
									__nextHasNoMarginBottom
								/>
							))}
						</div>
					</fieldset>
				</div>
			)}
		/>
	);
};

export default ScreenOptions;
