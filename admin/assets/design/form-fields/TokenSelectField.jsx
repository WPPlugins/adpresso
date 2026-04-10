import {useState, useEffect, useMemo} from '@wordpress/element';
import {Spinner} from '@wordpress/components';
import FieldControl from '../components/FieldControl';
import {useDebounce} from '@wordpress/compose';
import {addQueryArgs} from '@wordpress/url';
import TokenSelect from '../components/TokenSelect';

const {restUrl, apiNonce} = window.adpressoAdminData || {};

const TokenSelectField = ( {field, value, onChange, variantClass, tokenClassName} ) => {
	const isValueEmpty = value === undefined || value === null || value === '';

	useEffect(() => {
		if (isValueEmpty && field.default !== undefined) {
			onChange(field.id, field.default);
		}
	}, [isValueEmpty, field.default, field.id, onChange]);

	// 2. BACKWARD COMPATIBILITY: Sichere Formatierung der statischen Optionen
	const initialOptions = useMemo(() => {
		if (!field.options) return [];
		// Wenn es schon ein Array ist (wie von unserem neuen PHP), nimm es.
		if (Array.isArray(field.options)) return field.options;
		// Wenn es ein Objekt aus altem PHP-Code ist ({ 1: 'Admin' }), mach ein Array draus.
		return Object.entries(field.options).map(([val, label]) => ({ value: val, label: label }));
	}, [field.options]);

	const currentSelectionIds = useMemo(() => {
		if (value === null || value === undefined) return [];
		return Array.isArray(value) ? value : [value];
	}, [value]);


	// States für die Daten-Logik
	const [searchQuery, setSearchQuery] = useState( '' );
	const debouncedSearchQuery = useDebounce( searchQuery, 300 );
	const [availableOptions, setAvailableOptions] = useState( field.options || [] );
	const [isLoading, setIsLoading] = useState( false );

	// Effekt zum Laden der dynamischen Optionen
	useEffect( () => {
		if ( !field.options_callback?.rest_endpoint ) {
			return;
		}

		const abortController = new AbortController();
		const fetchOptions = async () => {
			setIsLoading( true );
			const endpointPath = field.options_callback.rest_endpoint;
			const queryArgs = debouncedSearchQuery ? { search: debouncedSearchQuery } : {};
			const finalUrl = addQueryArgs(`${restUrl}${endpointPath}`, queryArgs);

			try {
				const options = await wp.apiFetch({
					path: finalUrl,
					signal: abortController.signal,
				});
				setAvailableOptions( options );
			} catch ( error ) {
				if ( error.name !== 'AbortError' ) {
					console.error( `Failed to fetch options from '${endpointPath}'.`, error );
				}
			} finally {
				setIsLoading( false );
			}
		};

		fetchOptions();
		return () => abortController.abort();
	}, [debouncedSearchQuery, field.options_callback] );

	const selectedOptions = useMemo(() => {
		return currentSelectionIds.map(id => {
			// Suche in flacher Liste
			let found = availableOptions.find(opt => opt.value == id);

			// Wenn nicht gefunden, suche in Gruppen (falls vorhanden)
			if (!found) {
				for (const group of availableOptions) {
					if (group.options && Array.isArray(group.options)) {
						found = group.options.find(opt => opt.value == id);
						if (found) break; // Gefunden!
					}
				}
			}
			return found;
		}).filter(Boolean); // Entferne nicht gefundene Optionen
	}, [currentSelectionIds, availableOptions]);

	const handleSelectionChange = (newSelectedOptions) => {
		// newSelectedOptions ist bei isSingle null (wenn gelöscht) oder ein Array
		if (!newSelectedOptions) {
			onChange(field.id, field.isSingle ? '' : []);
			return;
		}

		const newIds = newSelectedOptions.map(opt => opt.value);

		// Bei Single-Select speichern wir den Einzelwert, bei Multi das Array
		const valueToSave = field.isSingle ? (newIds[0] || '') : newIds;

		onChange(field.id, valueToSave);
	};

	return (
		<FieldControl label={field.label} help={field.description} id={field.id} link={field.link}>
			<TokenSelect
				options={availableOptions}
				selectedOptions={selectedOptions}
				onChange={handleSelectionChange}
				onSearch={setSearchQuery}
				placeholder={field.placeholder || 'Select...'}
				isLoading={isLoading}
				isSingle={field.isSingle}
				className={variantClass}
				tokenClassName={tokenClassName}
			/>
		</FieldControl>
	);
};

export default TokenSelectField;
