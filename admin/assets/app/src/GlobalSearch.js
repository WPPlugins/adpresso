/**
 * AdPresso - GlobalSearch Component
 * =================================
 *
 * A self-contained React component for the global "Command Palette" search.
 * It handles its own state, data fetching with debouncing, and renders the results.
 */
import { useState, useEffect, useRef } from '@wordpress/element';
import { Spinner } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

// Get AJAX data localized from PHP
const localizedData = window.adpressoAdminData || {};
const { globalSearchAjaxUrl, globalSearchNonce } = {
	globalSearchAjaxUrl: window.ajaxurl || '',
	globalSearchNonce: '',
	...localizedData
};

const GlobalSearch = () => {
	const [searchTerm, setSearchTerm] = useState('');
	const [results, setResults] = useState([]);
	const [isLoading, setIsLoading] = useState(false);
	const [isPanelOpen, setIsPanelOpen] = useState(false);
	const [activeIndex, setActiveIndex] = useState(-1);
	const searchContainerRef = useRef(null);

	// Custom hook for debouncing
	const useDebounce = (value, delay) => {
		const [debouncedValue, setDebouncedValue] = useState(value);
		useEffect(() => {
			const handler = setTimeout(() => {
				setDebouncedValue(value);
			}, delay);
			return () => {
				clearTimeout(handler);
			};
		}, [value, delay]);
		return debouncedValue;
	};

	const debouncedSearchTerm = useDebounce(searchTerm, 300);

	// Effect to fetch data when the debounced search term changes
	useEffect(() => {
		if (debouncedSearchTerm.length < 2) {
			setResults([]);
			if (isPanelOpen) setIsPanelOpen(false);
			return;
		}

		const abortController = new AbortController();
		const { signal } = abortController;

		const fetchResults = async () => {
			setIsLoading(true);
			setIsPanelOpen(true);

			const formData = new URLSearchParams();
			formData.append('action', 'adpresso_global_search');
			formData.append('_ajax_nonce', globalSearchNonce);
			formData.append('s', debouncedSearchTerm);

			try {
				const response = await fetch(globalSearchAjaxUrl, {
					method: 'POST',
					body: formData,
					signal,
				});

				if (!response.ok) throw new Error('Network response was not ok.');

				const data = await response.json();
				if (data.success) {
					setResults(data.data);
					setActiveIndex(-1); // Reset active index on new results
				} else {
					throw new Error(data.data?.message || 'Failed to fetch results.');
				}
			} catch (error) {
				if (error.name !== 'AbortError') {
					console.error("Global Search Error:", error);
					setResults([{ isError: true, title: __('Search request failed.', 'adpresso') }]);
				}
			} finally {
				if (!signal.aborted) {
					setIsLoading(false);
				}
			}
		};

		fetchResults();

		return () => abortController.abort();
	}, [debouncedSearchTerm]);

	// Effect to handle clicks outside the component to close the results panel
	useEffect(() => {
		const handleClickOutside = (event) => {
			if (searchContainerRef.current && !searchContainerRef.current.contains(event.target)) {
				setIsPanelOpen(false);
			}
		};
		document.addEventListener('mousedown', handleClickOutside);
		return () => document.removeEventListener('mousedown', handleClickOutside);
	}, []);


	// Handle keyboard navigation
	const handleKeyDown = (e) => {
		if (results.length === 0) return;

		switch (e.key) {
			case 'ArrowDown':
				e.preventDefault();
				setActiveIndex(prev => (prev < results.length - 1 ? prev + 1 : 0));
				break;
			case 'ArrowUp':
				e.preventDefault();
				setActiveIndex(prev => (prev > 0 ? prev - 1 : results.length - 1));
				break;
			case 'Enter':
				e.preventDefault();
				if (activeIndex >= 0 && results[activeIndex] && results[activeIndex].url) {
					window.location.href = results[activeIndex].url;
				}
				break;
			case 'Escape':
				setIsPanelOpen(false);
				break;
		}
	};

	return (
		<div className="adpresso-global-search-container" ref={searchContainerRef}>
			<span className="dashicons dashicons-search"></span>
			<input
				type="search"
				id="adpresso-global-search-input"
				placeholder={__('Search entities and settings...', 'adpresso')}
				value={searchTerm}
				onChange={(e) => setSearchTerm(e.target.value)}
				onFocus={() => { if (searchTerm.length > 1) setIsPanelOpen(true); }}
				onKeyDown={handleKeyDown}
				autoComplete="off"
			/>
			{isPanelOpen && (
				<ul className="adpresso-search-results">
					{isLoading ? (
						<li className="adpresso-search-result-item is-loading"><Spinner /></li>
					) : (
						results.map((item, index) => (
							<li
								key={item.url || index}
								className={`adpresso-search-result-item result-type--${item.type_slug} ${index === activeIndex ? 'is-active' : ''}`}
							>
								{item.isError ? (
									<span className="error-message">{item.title}</span>
								) : (
									<a href={item.url}>
										<span className="result-title">{item.title}</span>
										{item.description && <span className="result-description">{item.description}</span>}
										<span className="result-context">{`${item.type}${item.context ? ' - ' + item.context : ''}`}</span>
									</a>
								)}
							</li>
						))
					)}
					{results.length === 0 && !isLoading && (
						<li className="adpresso-search-result-item no-results">{__('No results found.', 'adpresso')}</li>
					)}
				</ul>
			)}
		</div>
	);
};

export default GlobalSearch;
