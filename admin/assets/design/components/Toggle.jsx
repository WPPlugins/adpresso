import { Switch } from '@headlessui/react';
import './Toggle.scss';

/**
 * Dies ist unsere wiederverwendbare, gestylte Toggle-Komponente.
 * Sie nutzt die Logik von Headless UI.
 * @param {object} props - Props: enabled (bool), setEnabled (function), label (string)
 */
const Toggle = ({ enabled, setEnabled, label }) => {
	return (
		// Switch.Group und .Label sind Hilfskomponenten von Headless UI für perfekte Barrierefreiheit
		<Switch.Group as="div" className="adpresso-toggle-container">
			<Switch
				checked={enabled}
				onChange={setEnabled}
				className={`adpresso-toggle ${enabled ? 'is-active' : ''}`}
			>
				<span className="adpresso-toggle__thumb" />
			</Switch>
			{label && <Switch.Label className="adpresso-toggle-label">{label}</Switch.Label>}
		</Switch.Group>
	);
};

export default Toggle;
