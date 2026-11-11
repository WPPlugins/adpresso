/**
 * Shared layout overrides of the shortcode builder and the block.
 */

export const MARGIN_SIDES = [ 'top', 'right', 'bottom', 'left' ];

/**
 * Margin object to a CSS shorthand, unset sides become 0. Mirrors AdInserterBlock::attributes_to_atts().
 *
 * @param {Object} margin Values per side, numbers or ''.
 * @return {string} e.g. "10px 0 20px 0", or '' when no side is set.
 */
export const marginToShorthand = ( margin = {} ) => {
	const sides = MARGIN_SIDES.map( ( side ) => {
		const value = margin?.[ side ];
		return value === '' || value === null || value === undefined || Number.isNaN( Number( value ) )
			? null
			: `${ Math.trunc( Number( value ) ) }px`;
	} );

	return sides.some( ( side ) => side !== null ) ? sides.map( ( side ) => side ?? '0' ).join( ' ' ) : '';
};

const positiveInt = ( value ) => {
	const number = Math.trunc( Number( value ) );
	return number > 0 ? number : 0;
};

/**
 * Builds the shortcode string.
 *
 * @param {string} type    'ad', 'group' or 'placement'.
 * @param {number} id      Entity ID.
 * @param {Object} options position, margin, className, width, height, inline.
 * @return {string} The shortcode.
 */
export const buildShortcode = ( type, id, options = {} ) => {
	const { position = 'none', margin = {}, className = '', width, height, inline = false } = options;
	const atts = [ `id="${ id }"` ];

	if ( position && position !== 'none' ) {
		atts.push( `align="${ position }"` );
	}
	const marginValue = marginToShorthand( margin );
	if ( marginValue ) {
		atts.push( `margin="${ marginValue }"` );
	}
	// Quotes would end the attribute, the class sanitizer drops anything else.
	const classValue = String( className ).replace( /["\]\[]/g, '' ).trim();
	if ( classValue ) {
		atts.push( `class="${ classValue }"` );
	}
	if ( positiveInt( width ) ) {
		atts.push( `width="${ positiveInt( width ) }"` );
	}
	if ( positiveInt( height ) ) {
		atts.push( `height="${ positiveInt( height ) }"` );
	}
	if ( inline ) {
		atts.push( 'inline="true"' );
	}

	return `[adpresso_${ type } ${ atts.join( ' ' ) }]`;
};
