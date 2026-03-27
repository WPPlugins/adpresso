import {Checkbox as HeadlessCheckbox, Field, Label} from '@headlessui/react';
import './Checkbox.scss';

/**
 * A custom, headless-based Checkbox component.
 * Replaces WordPress CheckboxControl.
 *
 * @param {boolean} checked - The current state.
 * @param {function} onChange - Callback receiving the new boolean value (true/false).
 * @param {string} label - Optional label text next to the checkbox.
 * @param {boolean} disabled - Whether the checkbox is interactive.
 * @param {string} className - Additional classes.
 */
const Checkbox = ( {
					   checked,
					   onChange,
					   label,
					   disabled = false,
					   className = '',
					   variantClass,
					   ...props
				   } ) => {

	// Das SVG-Icon für den Haken
	const checkIcon = (
		// <svg viewBox="0 0 14 14" fill="none" className="adpresso-checkbox-icon">
		// 	<path d="M3 8L6 11L11 3.5" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
		// </svg>
		<svg viewBox="0 0 14 14" fill="none" className="adpresso-checkbox-icon">
			<path d="M3.2 6.75L6 9.5L10.6 4.75" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"></path>
		</svg>
	);

	const checkboxMarkup = (
		<HeadlessCheckbox
			checked={checked}
			onChange={onChange}
			disabled={disabled}
			className={`adpresso-checkbox ${className} ${variantClass}`}
			{...props}
		>
			{/* Der Haken ist immer im DOM, wird aber per CSS (opacity) ein/ausgeblendet */}
			<span className="adpresso-checkbox-check">
                {checkIcon}
            </span>
		</HeadlessCheckbox>
	);

	// Wenn ein Label vorhanden ist, wrappen wir es in ein Headless Field für korrekte Klick-Verknüpfung
	if ( label ) {
		return (
			<Field className="adpresso-checkbox-field">
				{checkboxMarkup}
				<Label className="adpresso-checkbox-label">{label}</Label>
			</Field>
		);
	}

	return checkboxMarkup;
};

export default Checkbox;
