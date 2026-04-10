import {useState, useRef, useEffect, useMemo} from '@wordpress/element';
import {__} from '@wordpress/i18n';
import './TokenSelect.scss';
import {Popover} from '@wordpress/components';

const TokenSelect = ( {
						  options,
						  selectedOptions, // Erwartet Array bei Multi, Einzelobjekt oder null bei Single
						  onChange,
						  onSearch,
						  placeholder,
						  isLoading,
						  isSingle = false,
						  className = '',
						  tokenClassName = ''
					  } ) => {
	const [isOpen, setIsOpen] = useState( false );
	const [query, setQuery] = useState( '' );
	const containerRef = useRef( null );
	const inputRef = useRef( null );

	// Normalisiere selectedOptions zu einem Array für interne Verarbeitung
	const selection = useMemo( () => {
		if ( !selectedOptions ) {
			return [];
		}
		return Array.isArray( selectedOptions ) ? selectedOptions : [selectedOptions];
	}, [selectedOptions] );

	// Schließe bei Klick außerhalb
	useEffect( () => {
		const handleClickOutside = ( event ) => {
			// Prüfe, ob der Klick im Container ODER im Popover war
			const popoverContent = document.querySelector( '.adpresso-token-select__popover-content' );

			if (
				containerRef.current &&
				!containerRef.current.contains( event.target ) &&
				(!popoverContent || !popoverContent.contains( event.target ))
			) {
				setIsOpen( false );
				setQuery( '' );
			}
		};
		document.addEventListener( 'mousedown', handleClickOutside );
		return () => document.removeEventListener( 'mousedown', handleClickOutside );
	}, [] );

	const handleRemoveOption = ( optionToRemove ) => {
		if ( isSingle ) {
			onChange( null ); // Bei Single einfach leeren
		} else {
			onChange( selection.filter( opt => opt.value !== optionToRemove.value ) );
		}
		inputRef.current?.focus();
	};

	const handleSelectOption = ( optionToAdd ) => {
		if ( isSingle ) {
			onChange( [optionToAdd] ); // Bei Single: Array mit einem Element (oder direkt Objekt, je nach Handler)
			setIsOpen( false );
		} else {
			onChange( [...selection, optionToAdd] );
			setQuery( '' );
			onSearch && onSearch( '' );
			inputRef.current?.focus(); // Fokus zurück ins Input für weitere Eingaben
		}
	};

	// --- Filter-Logik (unterstützt flache Listen und Gruppen) ---
	const filteredOptions = useMemo( () => {
		const q = query.toLowerCase();

		// Helper: Prüft, ob eine Option bereits gewählt ist
		const isSelected = ( opt ) => selection.some( sel => sel.value === opt.value );
		// Helper: Prüft, ob eine Option zur Suche passt
		const matchesQuery = ( opt ) => opt.label.toLowerCase().includes( q );

		// Ist es eine gruppierte Liste? (Erstes Element hat 'options' Property)
		const isGrouped = options.length > 0 && options[0].options;

		if ( isGrouped ) {
			return options.map( group => {
				// Filtere Optionen innerhalb der Gruppe
				const groupOptions = group.options.filter( opt =>
					!isSelected( opt ) && matchesQuery( opt )
				);
				// Gib Gruppe nur zurück, wenn sie noch Optionen hat
				return groupOptions.length > 0 ? {...group, options: groupOptions} : null;
			} ).filter( Boolean ); // Entferne leere Gruppen
		} else {
			// Flache Liste
			return options.filter( opt => !isSelected( opt ) && matchesQuery( opt ) );
		}
	}, [options, selection, query] );

	return (
		<div className={`adpresso-token-select ${isSingle ? 'is-single' : 'is-multi'} ${isOpen ? 'is-open' : ''}`} ref={containerRef}>

			{/* --- Control Area (Chips + Input) --- */}
			<div className={`adpresso-token-select__control ${className}`} onClick={() => inputRef.current?.focus()}>

				{/* Chips rendern (nur wenn nicht Single oder wenn wir Chips in Single wollen) */}
				{selection.map( option => (
					<span key={option.value} className={`adpresso-token-select__token ${tokenClassName}`}>
                        {option.label}
						<button
							type="button"
							className="adpresso-token-select__remove"
							onClick={( e ) => {
								e.stopPropagation();
								handleRemoveOption( option );
							}}
						>&times;</button>
                    </span>
				) )}

				{/* Input Feld (Automatischer Umbruch durch Flexbox) */}
				<input
					ref={inputRef}
					type="text"
					className="adpresso-token-select__input"
					value={query}
					onChange={( e ) => {
						setQuery( e.target.value );
						onSearch && onSearch( e.target.value );
						setIsOpen( true );
					}}
					onFocus={() => setIsOpen( true )}
					placeholder={selection.length === 0 ? placeholder : ''}
					// Bei Single Select: Verstecke Input (opacity 0), wenn ein Wert gewählt ist,
					// aber erlaube Tippen, um Suche zu starten/Wert zu ersetzen
				/>
			</div>

			{/* --- Dropdown Menu --- */}
			{isOpen && (
				<Popover
					anchor={containerRef.current} // Dockt an das Input-Feld an
					onClose={() => setIsOpen( false )}
					position="bottom center" // Positionierung
					noArrow={true} // Kein Pfeil nötig
					className="adpresso-token-select__popover" // Klasse für Styling
					focusOnMount={false} // Wichtig, damit man weitertippen kann
				>
					<div className="adpresso-token-select__popover-content">
						<ul className="adpresso-token-select__menu">
							{isLoading && <li className="is-loading">{__( 'Loading...', 'adpresso' )}</li>}

							{!isLoading && filteredOptions.length === 0 && (
								<li className="is-empty">{__( 'No results found.', 'adpresso' )}</li>
							)}

							{!isLoading && filteredOptions.map( ( item, index ) => {
								// Rendere Gruppe
								if ( item.options ) {
									return (
										<li key={index} className="adpresso-token-select__group">
											<div className="adpresso-token-select__group-label">{item.label}</div>
											<ul className="adpresso-token-select__group-options">
												{item.options.map( opt => (
													<li
														key={opt.value}
														className="adpresso-token-select__option"
														onClick={() => handleSelectOption( opt )}
													>
														{opt.label}
													</li>
												) )}
											</ul>
										</li>
									);
								}
								// Rendere flache Option
								return (
									<li
										key={item.value}
										className="adpresso-token-select__option"
										onClick={() => handleSelectOption( item )}
									>
										{item.label}
									</li>
								);
							} )}
						</ul>
					</div>
				</Popover>
			)}
		</div>
	);
};

export default TokenSelect;
