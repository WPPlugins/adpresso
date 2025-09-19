/**
 * TODO: Old conditions UI/UX. Could be deleted in the future.
 */
document.addEventListener('DOMContentLoaded', () => {
	const rootElement = document.getElementById('adpresso-conditions-ui-root');
	const hiddenInput = document.getElementById('adpresso-conditions-json-input');
	const groupTemplate = document.getElementById('adpresso-condition-group-template');
	const itemTemplate = document.getElementById('adpresso-condition-item-template');
	// Lade die Details aller Condition-Typen (Operatoren, Value Config)
	// Annahme: Diese sind via wp_localize_script als `adpressoConditionTypeDetails` verfügbar
	const conditionTypeDetails = window.adpressoConditionTypeDetails || {};

	if (!rootElement || !hiddenInput || !groupTemplate || !itemTemplate) {
		console.error('AdPresso Conditions UI: Missing essential elements.');
		return;
	}

	// --- Haupt-Datenstruktur (Repräsentation des Baums im JS) ---
	let conditionTree = JSON.parse(hiddenInput.value || '{"connector":"AND","children":[]}');

	// --- Event Listener (Event Delegation am Root) ---
	rootElement.addEventListener('click', (event) => {
		const target = event.target;

		if (target.matches('.adpresso-add-condition-button')) {
			handleAddCondition(target);
		} else if (target.matches('.adpresso-add-group-button')) {
			handleAddGroup(target);
		} else if (target.matches('.adpresso-remove-button')) {
			handleRemoveNode(target);
		}
	});

	rootElement.addEventListener('change', (event) => {
		const target = event.target;
		if (target.matches('.adpresso-condition-type-select')) {
			handleTypeChange(target);
			handleDataChange(); // Auch Daten aktualisieren nach Typwechsel
		} else if (target.matches('.adpresso-group-connector') || target.matches('.adpresso-condition-operator-select') || target.matches('.adpresso-condition-value-input')) {
			handleDataChange(); // Trigger Update bei jeder relevanten Änderung
		}
	});

	// --- Handler-Funktionen ---

	function handleTypeChange(selectElement) {
		const conditionItem = selectElement.closest('.adpresso-condition-item');
		const conditionTypeId = selectElement.value;
		const details = conditionTypeDetails[conditionTypeId];

		if (!conditionItem || !details) return;

		const operatorSelect = conditionItem.querySelector('.adpresso-condition-operator-select');
		const valueContainer = conditionItem.querySelector('.adpresso-condition-value-container');

		// Update Operator Dropdown
		operatorSelect.innerHTML = ''; // Leeren
		for (const [opId, opLabel] of Object.entries(details.operators)) {
			const option = document.createElement('option');
			option.value = opId;
			option.textContent = opLabel;
			operatorSelect.appendChild(option);
		}

		// Update Value Field(s) - Sehr vereinfacht!
		// Hier müsste man basierend auf details.value_config das HTML neu generieren
		valueContainer.innerHTML = ''; // Leeren
		renderValueFieldJS(valueContainer, details.value_config, null, conditionItem.dataset.nodeId); // Rendere leeres Feld neu
		conditionItem.dataset.conditionType = conditionTypeId; // Update data attribute
	}

	function handleAddCondition(buttonElement) {
		const groupChildrenContainer = buttonElement.closest('.adpresso-condition-group').querySelector('.adpresso-group-children');
		// Klone die Vorlage
		const newCondition = itemTemplate.content.firstElementChild.cloneNode(true);
		setNewNodeId(newCondition); // Gib dem neuen Knoten eine ID

		// Entferne ggf. "No conditions" Text
		const noConditionsP = groupChildrenContainer.querySelector('.adpresso-no-conditions');
		if(noConditionsP) noConditionsP.remove();

		groupChildrenContainer.appendChild(newCondition);
		handleDataChange(); // Update JSON nach Hinzufügen
	}

	function handleAddGroup(buttonElement) {
		const groupChildrenContainer = buttonElement.closest('.adpresso-condition-group').querySelector('.adpresso-group-children');
		// Klone die Vorlage
		const newGroup = groupTemplate.content.firstElementChild.cloneNode(true);
		setNewNodeId(newGroup); // Gib dem neuen Knoten eine ID

		// Entferne ggf. "No conditions" Text
		const noConditionsP = groupChildrenContainer.querySelector('.adpresso-no-conditions');
		if(noConditionsP) noConditionsP.remove();

		// Füge Standard-Kind hinzu oder leere Kinder? Vorerst leer lassen
		const childrenContainer = newGroup.querySelector('.adpresso-group-children');
		if(childrenContainer) childrenContainer.innerHTML = '<p class="adpresso-no-conditions">No conditions added to this group yet.</p>'; // Oder leer

		groupChildrenContainer.appendChild(newGroup);
		handleDataChange(); // Update JSON nach Hinzufügen
	}

	function handleRemoveNode(buttonElement) {
		const nodeToRemove = buttonElement.closest('.adpresso-condition-group, .adpresso-condition-item');
		if (nodeToRemove && confirm('Are you sure you want to remove this item and all its children?')) {
			const parentGroupContainer = nodeToRemove.parentNode;
			nodeToRemove.remove();
			// Prüfe, ob Gruppe jetzt leer ist
			if(parentGroupContainer && !parentGroupContainer.querySelector('.adpresso-condition-group, .adpresso-condition-item')) {
				parentGroupContainer.innerHTML = '<p class="adpresso-no-conditions">No conditions added to this group yet.</p>';
			}
			handleDataChange(); // Update JSON nach Entfernen
		}
	}


	function handleDataChange() {
		// Liest den aktuellen DOM-Zustand aus und baut den JSON-Baum neu auf
		conditionTree = buildTreeFromDOM(rootElement.querySelector('.adpresso-condition-tree > .adpresso-condition-group'));
		updateHiddenInput();
	}

	function buildTreeFromDOM(rootGroupElement) {
		if (!rootGroupElement || !rootGroupElement.matches('.adpresso-condition-group')) {
			return { connector: 'AND', children: [] }; // Default leerer Baum
		}

		const groupData = {
			connector: rootGroupElement.querySelector('.adpresso-group-connector')?.value || 'AND',
			children: []
		};

		const childrenContainer = rootGroupElement.querySelector(':scope > .adpresso-group-children');
		if(childrenContainer) {
			childrenContainer.querySelectorAll(':scope > .adpresso-condition-group, :scope > .adpresso-condition-item').forEach(childElement => {
				if (childElement.matches('.adpresso-condition-group')) {
					groupData.children.push(buildTreeFromDOM(childElement)); // Rekursiv für Gruppen
				} else if (childElement.matches('.adpresso-condition-item')) {
					const conditionData = {
						type: childElement.dataset.conditionType || childElement.querySelector('.adpresso-condition-type-select')?.value,
						operator: childElement.querySelector('.adpresso-condition-operator-select')?.value,
						value: getFieldValue(childElement.querySelector('.adpresso-condition-value-container'))
					};
					// Nur hinzufügen, wenn Typ vorhanden ist
					if(conditionData.type) {
						groupData.children.push(conditionData);
					}
				}
			});
		}
		return groupData;
	}

	// Hilfsfunktion zum Auslesen des Wertes (vereinfacht)
	function getFieldValue(valueContainer) {
		if (!valueContainer) return null;
		const input = valueContainer.querySelector('.adpresso-condition-value-input');
		const select = valueContainer.querySelector('select.adpresso-condition-value-input'); // Besser Klasse
		const keyInput = valueContainer.querySelector('.adpresso-key-input');
		const valueInputForKeyValue = valueContainer.querySelector('.adpresso-value-input'); // Besser Klasse


		if (select && select.multiple) {
			return Array.from(select.selectedOptions).map(option => option.value);
		} else if (select) {
			return select.value;
		} else if(keyInput && valueInputForKeyValue) { // Key-Value Pair
			return {
				key: keyInput.value,
				value: valueInputForKeyValue.value
			};
		} else if (input) {
			// TODO: Besser prüfen, ob es ein Array sein sollte (z.B. bei Textarea mit Komma-Trennung?)
			return input.value;
		}
		return null;
	}

	// Hilfsfunktion zum Rendern des Value-Feldes im JS (sehr rudimentär!)
	function renderValueFieldJS(container, valueConfig, currentValue, nodeId) {
		const fieldType = valueConfig.type || 'text';
		const fieldName = `value_${nodeId}`; // Nicht wirklich im JS gebraucht, außer für Struktur
		container.dataset.fieldType = fieldType; // Typ speichern
		container.innerHTML = ''; // Sicherstellen, dass leer

		if (fieldType === 'select') {
			const select = document.createElement('select');
			select.className = 'adpresso-condition-value-input';
			select.name = fieldName + (valueConfig.multiple ? '[]' : '');
			if(valueConfig.multiple) select.multiple = true;

			if (!valueConfig.multiple && valueConfig.placeholder) {
				const phOption = document.createElement('option');
				phOption.value = '';
				phOption.textContent = valueConfig.placeholder;
				select.appendChild(phOption);
			}

			for (const [optVal, optLabel] of Object.entries(valueConfig.options || {})) {
				const option = document.createElement('option');
				option.value = optVal;
				option.textContent = optLabel;
				// Setze 'selected' basierend auf currentValue (muss Array/String-Vergleich machen)
				if (valueConfig.multiple) {
					option.selected = Array.isArray(currentValue) && currentValue.includes(optVal);
				} else {
					option.selected = currentValue == optVal;
				}
				select.appendChild(option);
			}
			container.appendChild(select);

		} else if (fieldType === 'key-value-pair') {
			const keyInput = document.createElement('input');
			keyInput.type = 'text';
			keyInput.className = 'adpresso-condition-value-input adpresso-key-input';
			keyInput.name = fieldName + '[key]';
			keyInput.placeholder = valueConfig.key_placeholder || 'Key';
			keyInput.value = currentValue?.key || '';
			container.appendChild(keyInput);
			container.appendChild(document.createTextNode(' ')); // Abstand
			const valueInput = document.createElement('input');
			valueInput.type = 'text';
			valueInput.className = 'adpresso-condition-value-input adpresso-value-input';
			valueInput.name = fieldName + '[value]';
			valueInput.placeholder = valueConfig.value_placeholder || 'Value';
			valueInput.value = currentValue?.value || '';
			container.appendChild(valueInput);
		}
		else { // Default 'text'
			const input = document.createElement('input');
			input.type = 'text';
			input.className = 'adpresso-condition-value-input';
			input.name = fieldName;
			input.placeholder = valueConfig.placeholder || '';
			input.value = Array.isArray(currentValue) ? currentValue.join(',') : (currentValue || '');
			container.appendChild(input);
		}
	}

	// Hilfsfunktion, um neuen Knoten eindeutige IDs zu geben (für JS-Handling)
	function setNewNodeId(element) {
		const newId = 'node_' + Math.random().toString(36).substring(2, 10);
		element.dataset.nodeId = newId;
		// Ggf. IDs/Names von Kindelementen (select, input) auch anpassen? Nicht zwingend nötig für diese Struktur.
	}


	function updateHiddenInput() {
		hiddenInput.value = JSON.stringify(conditionTree);
		// Optional: Trigger change event falls anderer Code darauf hört
		hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));
	}

	// --- Initialisierung (einmalig den Zustand vom DOM lesen, falls JS später lädt) ---
	// handleDataChange(); // Besser nicht, sonst wird initialer Wert überschrieben, wenn PHP ihn nicht perfekt rendert
	console.log('AdPresso Conditions UI Initialized. Initial Tree:', conditionTree);

});
