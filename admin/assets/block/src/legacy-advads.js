/**
 * Advanced Ads block (advads/gblock) to adpresso/ad-inserter conversion.
 */

export const LEGACY_BLOCK_NAME = 'advads/gblock';

const POSITION_MAP = {
	default: 'none',
	'float-left': 'left_float',
	'float-right': 'right_float',
	'block-left': 'left_nofloat',
	'block-right': 'right_nofloat',
	center: 'center_nofloat',
};

const TYPE_MAP = { ad: 'ad', group: 'group', place: 'placement' };

/**
 * Splits an itemID like "ad_12", "group_7" or "place_sidebar-top".
 *
 * @param {string} itemID The legacy item ID.
 * @return {{type: string, legacyId: string}|null} The AdPresso type and the legacy ID.
 */
export const parseItemId = ( itemID ) => {
	const match = /^(ad|group|place)_(.+)$/.exec( String( itemID || '' ) );
	return match ? { type: TYPE_MAP[ match[ 1 ] ], legacyId: match[ 2 ] } : null;
};

/**
 * The AdPresso post ID the legacy item was imported as.
 *
 * @param {string} itemID The legacy item ID.
 * @param {Object} maps   Legacy ID maps keyed 'ad', 'group', 'placement'.
 * @return {number|null} The AdPresso ID, or null when not imported.
 */
export const resolveItem = ( itemID, maps ) => {
	const parsed = parseItemId( itemID );
	const id = parsed ? maps?.[ parsed.type ]?.[ parsed.legacyId ] : undefined;
	return id ? Number( id ) : null;
};

const positiveInt = ( value ) => {
	const number = Math.trunc( Number( value ) );
	return number > 0 ? number : undefined;
};

/**
 * Whether converting drops layout settings: placements keep the layout set in the placement itself.
 *
 * @param {Object} attributes The advads/gblock attributes.
 * @return {boolean} True for a placement with an alignment or size.
 */
export const dropsPlacementLayout = ( attributes ) =>
	parseItemId( attributes?.itemID )?.type === 'placement' &&
	( ( attributes.align && attributes.align !== 'default' ) || !! positiveInt( attributes.width ) || !! positiveInt( attributes.height ) );

/**
 * adpresso/ad-inserter attributes for a legacy block.
 *
 * @param {Object} attributes The advads/gblock attributes.
 * @param {Object} maps       Legacy ID maps keyed 'ad', 'group', 'placement'.
 * @return {Object|null} The new attributes, or null when the item was not imported.
 */
export const convertAttributes = ( attributes, maps ) => {
	const id = resolveItem( attributes?.itemID, maps );
	if ( ! id ) {
		return null;
	}

	const converted = { selectedItem: String( id ) };
	if ( attributes.className ) {
		converted.className = attributes.className;
	}
	if ( parseItemId( attributes.itemID ).type === 'placement' ) {
		return converted;
	}

	const position = POSITION_MAP[ attributes.align ] ?? 'none';
	if ( position !== 'none' ) {
		converted.position = position;
	}
	const width = positiveInt( attributes.width );
	const height = positiveInt( attributes.height );
	if ( width ) {
		converted.width = width;
	}
	if ( height ) {
		converted.height = height;
	}

	return converted;
};
