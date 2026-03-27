import {useState, useRef, useEffect} from '@wordpress/element';
import { Popover } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { format, parseISO, isValid } from 'date-fns';
import CalendarPopover from '../../../../admin/assets/design/components/CalendarPopover';
import TextInput from './TextInput';

const DateRangePicker = ({ value, onChange, className = '' }) => {
	const [isCalendarOpen, setIsCalendarOpen] = useState(false);
	const [draftRange, setDraftRange] = useState(undefined);
	// Ref für das Input-Element, an dem der Popover kleben soll
	const anchorRef = useRef(null);

	useEffect(() => {
		if (isCalendarOpen) {
			if (value && typeof value === 'object' && value.start && value.end) {
				const s = parseISO(value.start);
				const e = parseISO(value.end);
				if (isValid(s) && isValid(e)) {
					setDraftRange({ from: s, to: e });
				}
			} else {
				// Falls "Last 30 Days" aktiv ist, starten wir leer oder mit dem aktuellen Datum
				setDraftRange(undefined);
			}
		}
	}, [isCalendarOpen, value]);


	const handleApply = () => {
		if (!draftRange || !draftRange.from || !draftRange.to) {
			return;
		}

		// Hier bauen wir das finale Objekt für deine App
		const finalPayload = {
			key: 'custom', // Wichtig für die FilterBar Logic
			start: format(draftRange.from, 'yyyy-MM-dd'),
			end: format(draftRange.to, 'yyyy-MM-dd'),
			// Label optional, falls du es brauchst
			label: `${format(draftRange.from, 'MMM d')} - ${format(draftRange.to, 'MMM d, yyyy')}`
		};

		onChange(finalPayload);
		setIsCalendarOpen(false);
	};

	let displayStart = '';
	let displayEnd = '';

	if (isCalendarOpen && draftRange?.from) {
		displayStart = format(draftRange.from, 'yyyy-MM-dd');
	} else if (!isCalendarOpen && value && typeof value === 'object' && value.start) {
		displayStart = value.start;
	}

	// End-Datum Logik
	if (isCalendarOpen && draftRange?.to) {
		displayEnd = format(draftRange.to, 'yyyy-MM-dd');
	} else if (!isCalendarOpen && value && typeof value === 'object' && value.end) {
		displayEnd = value.end;
	}

	return (
		<div className={`adpresso-date-range-picker ${className}`} ref={anchorRef}>
			{__('From', 'adpresso')}
			<TextInput
				placeholder="YYYY-MM-DD"
				value={displayStart}
				onClick={() => setIsCalendarOpen(true)}
				readOnly
			/>
			{__('To', 'adpresso')}
			<TextInput
				placeholder="YYYY-MM-DD"
				value={displayEnd}
				onClick={() => setIsCalendarOpen(true)}
				readOnly
			/>
			<button
				type="button"
				className="adpresso-calendar-button"
				onClick={() => setIsCalendarOpen(!isCalendarOpen)}
			>
				<span className="dashicons dashicons-calendar-alt"></span>
			</button>

			{isCalendarOpen && (
				<Popover
					anchor={anchorRef.current}
					onClose={() => setIsCalendarOpen(false)}
					position="bottom center"
					className="adpresso-date-popover-wrapper"
					noArrow={false}
				>
					<CalendarPopover
						currentSelection={draftRange}
						onSelect={setDraftRange}
						onApply={handleApply}
					/>
				</Popover>
			)}
		</div>
	);
};

export default DateRangePicker;
