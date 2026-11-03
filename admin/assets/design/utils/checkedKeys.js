const TRUTHY_FLAGS = [ '1', 'true', 'on' ];

/**
 * Checked keys of a checkbox_button_group value: a key list (canonical) or a legacy flags object like { a: '1', b: '0' }.
 *
 * @param {*} value
 * @returns {string[]}
 */
export function getCheckedKeys( value ) {
	let keys = [];

	if ( Array.isArray( value ) ) {
		keys = value.filter( ( key ) => ( typeof key === 'string' || typeof key === 'number' ) && key !== '' ).map( String );
	} else if ( value && typeof value === 'object' ) {
		keys = Object.keys( value ).filter( ( key ) => {
			const flag = value[ key ];
			return flag === true || flag === 1 || ( typeof flag === 'string' && TRUTHY_FLAGS.includes( flag.toLowerCase() ) );
		} );
	}

	return [ ...new Set( keys ) ];
}
