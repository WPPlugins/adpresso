import React from 'react';
import {__} from '@wordpress/i18n';
import '../scss/_tab-nav.scss';

/**
 * Eine Tab-Navigation, die als Ersatz für ButtonGroup dient.
 * A module for our tab navigation.
 *
 * @param {object} props - Props: options, value, onChange, className
 */
const TabNav = ({ options, value, onChange, className = '' }) => {

	return (
		<div
			className={`adpresso-tab-nav ${className}`}
			role="tablist"
			aria-label={__( 'View Selection', 'adpresso' )}
		>
			{options.map((option) => {
				const isActive = value === option.key;

				return (
					<button
						key={option.key}
						type="button"
						role="tab"
						aria-selected={isActive}
						id={`tab-${option.key}`}

						className={`adpresso-tab-nav__item ${isActive ? 'is-active' : ''}`}
						onClick={() => onChange(option.key)}
					>
						{option.label}
					</button>
				);
			})}
		</div>
	);
};

export default TabNav;
