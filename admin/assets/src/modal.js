/**
 * Old modal functionality.
 * TODO: Replace after the UI/UX is clear.
 */
(() => {
	const modal = document.getElementById('adpresso-backend-modal');
	const modalTitle = modal.querySelector('#adpresso-modal-title');
	const modalContent = modal.querySelector('#adpresso-modal-body');
	const closeButtons = modal.querySelectorAll('[data-adpresso-modal-close]');
	const saveButton = modal.querySelector('#adpresso-modal-save');

	let saveCallback = null;

	const openModal = ({ title = '', content = '', onSave = null }) => {
		modalTitle.textContent = title;
		modalContent.innerHTML = content;

		saveCallback = typeof onSave === 'function' ? onSave : null;

		modal.removeAttribute('hidden');
		modal.showModal();
	};

	const closeModal = () => {
		modal.close();
		modal.setAttribute('hidden', '');
		modalContent.innerHTML = '';
		saveCallback = null;
	};

	// Event: Schließen per Button oder Overlay
	closeButtons.forEach(button => {
		button.addEventListener('click', closeModal);
	});

	// Event: ESC Taste
	modal.addEventListener('cancel', e => {
		e.preventDefault();
		closeModal();
	});

	// Event: Speichern
	saveButton.addEventListener('click', e => {
		if (saveCallback) {
			saveCallback(closeModal);
		} else {
			closeModal();
		}
	});

	// Globale Zugriffsmöglichkeit
	window.AdPressoModal = {
		open: openModal,
		close: closeModal,
	};
})();
