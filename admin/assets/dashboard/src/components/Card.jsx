import {createContext, createPortal, useContext, useId, useState} from '@wordpress/element';
import {__} from '@wordpress/i18n';

const ActionsSlot = createContext( null );

const tileClasses = ( {span = 1, wideAt1100 = false, tall = false, premium = false, className = ''} ) => [
	'adpresso-dash-tile',
	span > 1 ? `is-${span}` : '',
	wideAt1100 ? 'is-2-at-1100' : '',
	tall ? 'is-tall' : '',
	premium ? 'is-premium' : '',
	className
].filter( Boolean ).join( ' ' );

/**
 * Dashboard tile: framed, with the page heading tab as its head (title left, actions right), content below.
 *
 * @param {number}  span       Grid columns (1-3).
 * @param {boolean} wideAt1100 Spans the full row on two-column screens.
 * @param {boolean} tall       Spans two rows.
 * @param {string}  sub        Small text after the title, e.g. "5 of 8 on".
 */
export const Tile = ( {title, sub = '', actions = null, id, children, ...layout} ) => {
	const uid = useId();
	const [slot, setSlot] = useState( null );

	return (
		<section id={id} className={tileClasses( layout )} aria-labelledby={`${uid}-title`}>
			<div className="adpresso-dash-tile__head">
				<h2 id={`${uid}-title`}>
					{title}
					{sub && <span className="adpresso-dash-tile__sub">{sub}</span>}
				</h2>
				<div className="adpresso-dash-tile__actions" ref={setSlot}>{actions}</div>
			</div>
			<ActionsSlot.Provider value={slot}>
				<div className="adpresso-dash-tile__body">{children}</div>
			</ActionsSlot.Provider>
		</section>
	);
};

/**
 * Tile of 2-3 number cells without a head (the list head's counts, as a tile).
 */
export const KpiTile = ( {label, cells = 3, children, ...layout} ) => (
	<section className={tileClasses( {...layout, className: `adpresso-dash-tile--kpi ${layout.className || ''}`} )} role="group" aria-label={label}>
		<div className={`adpresso-dash-tile__body adpresso-dash-cells${cells === 2 ? ' is-cells-2' : ''}`}>{children}</div>
	</section>
);

/**
 * Renders its children into the head of the surrounding Tile (for actions that need the card's state).
 */
export const TileActions = ( {children} ) => {
	const slot = useContext( ActionsSlot );

	return slot ? createPortal( children, slot ) : null;
};

/**
 * Link styled as an AdPresso button.
 *
 * @param {string} variant active (teal filled), inactive (teal outline), accent (gold), premium, premium-invert.
 */
export const ButtonLink = ( {href, variant = 'inactive', external = false, className = '', children, ...props} ) => (
	<a
		className={`adpresso-btn adpresso-btn-action adpresso-color-${variant} ${className}`}
		href={href}
		{...( external ? {target: '_blank', rel: 'noopener noreferrer'} : {} )}
		{...props}
	>
		{children}
		{external && <span className="screen-reader-text"> {__( '(opens in a new tab)', 'adpresso' )}</span>}
	</a>
);

export const ActionButton = ( {variant = 'inactive', className = '', children, ...props} ) => (
	<button type="button" className={`adpresso-btn adpresso-btn-action adpresso-color-${variant} ${className}`} {...props}>
		{children}
	</button>
);

export const CloseButton = ( {label, onClick} ) => (
	<button type="button" className="adpresso-dash-close" onClick={onClick} aria-label={label}>
		<span className="dashicons dashicons-no-alt" aria-hidden="true"/>
	</button>
);

/**
 * Intro/notice box of the design system: frame and text in one colour.
 *
 * @param {string} type success, error, warning, info, premium.
 */
export const Box = ( {type = 'info', className = '', children, ...props} ) => (
	<div className={`adpresso-notification-box adpresso-${type} adpresso-dash-box ${className}`} {...props}>
		<div className="adpresso-dash-box__body">{children}</div>
	</div>
);

export const ProBadge = () => <strong className="adpresso-badge adpresso-badge-pro">Pro</strong>;

export const LoadError = ( {message, onRetry} ) => (
	<div className="adpresso-dash-error" role="status">
		<p>{message} {__( 'Your ads are not affected.', 'adpresso' )}</p>
		{onRetry && <ActionButton onClick={onRetry}>{__( 'Try again', 'adpresso' )}</ActionButton>}
	</div>
);
