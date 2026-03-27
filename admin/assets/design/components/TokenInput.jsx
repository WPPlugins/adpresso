import { useState, useRef, useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import './TokenInput.scss';

const TokenInput = ({ tokens, onChange, placeholder }) => {
	const [inputValue, setInputValue] = useState('');
	const containerRef = useRef(null);

	const handleRemoveTag = (tagToRemove) => {
		onChange(tokens.filter(tag => tag !== tagToRemove));
	};

	const handleAddTag = (newTag) => {
		const trimmedTag = newTag.trim();
		// Füge den Tag nur hinzu, wenn er nicht leer ist und noch nicht existiert
		if (trimmedTag && !tokens.includes(trimmedTag)) {
			onChange([...tokens, trimmedTag]);
		}
		setInputValue(''); // Setze das Eingabefeld immer zurück
	};

	const handleKeyDown = (e) => {
		if (e.key === 'Enter') {
			e.preventDefault(); // Verhindert Formular-Absendung
			handleAddTag(inputValue);
		}
	};

	return (
		<div className="adpresso-token-input" ref={containerRef}>
			<div className="adpresso-token-input__control">
				{tokens.map(tag => (
					<span key={tag} className="adpresso-token-input__token">
                        {tag}
						<button
							type="button"
							className="adpresso-token-input__token-remove"
							onClick={() => handleRemoveTag(tag)}
						>&times;</button>
                    </span>
				))}
				<input
					type="text"
					className="adpresso-token-input__input"
					value={inputValue}
					onChange={(e) => setInputValue(e.target.value)}
					onKeyDown={handleKeyDown}
					placeholder={tokens.length === 0 ? placeholder : ''}
				/>
			</div>
			{/* Das "Dropdown" ist jetzt nur noch eine simple "Hinzufügen"-Aufforderung */}
			{inputValue && (
				<ul className="adpresso-token-input__dropdown">
					<li
						className="adpresso-token-input__option"
						onClick={() => handleAddTag(inputValue)}
					>
						{__('Add', 'adpresso')} "<strong>{inputValue}</strong>"
					</li>
				</ul>
			)}
		</div>
	);
};

export default TokenInput;
