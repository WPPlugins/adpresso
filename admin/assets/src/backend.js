document.addEventListener('DOMContentLoaded', () => {

	// Event Delegation: Wir lauschen auf Klicks im gesamten Dokument,
	// fangen aber nur die ab, die auf einen Button-Group-Button gehen.
	document.body.addEventListener('click', (e) => {
		const button = e.target.closest('.adpresso-button-group__button');

		// Ist es ein Button unserer Gruppe?
		if (!button) return;

		const wrapper = button.closest('.adpresso-button-group-wrapper');
		if (!wrapper) return;

		e.preventDefault(); // Verhindert Formular-Submit

		// 1. Den Wert holen
		const newValue = button.dataset.value;

		// 2. Das versteckte Input-Feld finden und aktualisieren
		const input = wrapper.querySelector('.adpresso-button-group-input');
		if (input) {
			input.value = newValue;
			// Optional: Trigger change event, falls andere Skripte darauf hören
			input.dispatchEvent(new Event('change', { bubbles: true }));
		}

		// 3. Visuellen Zustand aktualisieren
		// Entferne 'is-active' von allen Geschwistern
		wrapper.querySelectorAll('.adpresso-button-group__button').forEach(btn => {
			btn.classList.remove('is-active');
			btn.setAttribute('aria-pressed', 'false');
		});

		// Füge 'is-active' zum geklickten Button hinzu
		button.classList.add('is-active');
		button.setAttribute('aria-pressed', 'true');
	});

	document.addEventListener('change', (e) => {
		if (e.target.classList.contains('adpresso-checkbox-input')) {
			const label = e.target.closest('.adpresso-checkbox-button');
			if (label) {
				if (e.target.checked) {
					label.classList.add('is-checked');
				} else {
					label.classList.remove('is-checked');
				}
			}
		}
	});

	const updateHierarchyState = (parentInput) => {
		const isChecked = parentInput.checked;
		const inputId = parentInput.id;

		// Finde den Container der Kinder
		// Wir suchen nach dem div, das data-parent-id passend zur ID hat
		// (Annahme: Das Template rendert das Input und dann den Children-Container im selben Wrapper oder danach)
		const wrapper = parentInput.closest('.adpresso-hierarchy-item');
		const childrenContainer = wrapper.querySelector(`.adpresso-hierarchy-children`);

		if (childrenContainer) {
			if (isChecked) {
				childrenContainer.classList.remove('is-locked');
			} else {
				childrenContainer.classList.add('is-locked');
			}

			// Rekursion: Wenn wir Kinder sperren, müssen wir auch deren Kinder visuell updaten?
			// Eigentlich nicht nötig, da opacity vererbt wird und pointer-events auch.
			// Aber: Wenn man den Parent wieder aktiviert, sollen die Kinder ihren alten Zustand behalten.
			// Das passiert mit CSS automatisch korrekt.
		}
	};

	// 1. Initialer Check beim Laden
	document.querySelectorAll('.adpresso-toggle-input[data-has-children="true"]').forEach(input => {
		updateHierarchyState(input);
	});

	// 2. Event Listener für Änderungen
	document.body.addEventListener('change', (e) => {
		if (e.target.matches('.adpresso-toggle-input[data-has-children="true"]')) {
			updateHierarchyState(e.target);
		}
	});

});
