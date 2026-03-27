import { useEffect } from '@wordpress/element';
import FieldControl from '../components/FieldControl';
import Select from '../components/Select';

const SelectField = ({ field, value, onChange, variantClass }) => {

	// 1. Smarter Mapper: Erkennt automatisch, ob es flache Optionen oder Gruppen sind
	const selectOptions = Object.keys(field.options || {}).map((key) => {
		const item = field.options[key];

		// Wenn 'item' ein Objekt ist, handelt es sich um eine Gruppe (Optgroup)
		if (typeof item === 'object' && item !== null && !Array.isArray(item)) {
			return {
				label: key, // Der Name der Gruppe (z.B. "Überschriften")
				options: Object.entries(item).map(([val, label]) => ({
					value: val,
					label: label,
				}))
			};
		}

		// Andernfalls ist es eine normale, flache Option
		return {
			value: key,
			label: item,
		};
	});

	// Data State synchronisieren
	useEffect(() => {
		if (value === undefined && field.default !== undefined) {
			onChange(field.id, field.default);
		}
	}, [value, field.default, field.id, onChange]);

	// 2. Smarter Finder: Sucht den ausgewählten Wert auch in Gruppen
	let selectedOption = null;
	if (value !== undefined) {
		// Zuerst auf der flachen Ebene suchen
		selectedOption = selectOptions.find(opt => String(opt.value) === String(value));

		// Wenn nicht gefunden, in den Gruppen suchen
		if (!selectedOption) {
			for (const group of selectOptions) {
				if (group.options) {
					const foundInGroup = group.options.find(opt => String(opt.value) === String(value));
					if (foundInGroup) {
						selectedOption = foundInGroup;
						break;
					}
				}
			}
		}
	}

	const handleSelectChange = (selectedObject) => {
		onChange(field.id, selectedObject.value);
	};

	return (
		<FieldControl label={field.label} help={field.description} id={field.id}>
			<Select
				options={selectOptions}
				selected={selectedOption || null}
				setSelected={handleSelectChange}
				placeholder={field.placeholder}
				variantClass={variantClass}
			/>
		</FieldControl>
	);
};

export default SelectField;
