/**
 * AdPresso - Shared sessionStorage API cache
 * ===========================================
 *
 * Handles all cache entries written by the admin list-table app
 */

export const CACHE_PREFIX = 'adpresso_api_cache_';

export const clearApiCache = () => {
	Object.keys( sessionStorage ).forEach( key => {
		if ( key.startsWith( CACHE_PREFIX ) ) {
			sessionStorage.removeItem( key );
		}
	} );
};

/**
 * Reads a cache entry, returning null on a miss, a parse error, or an expired entry.
 *
 * @param {string} key
 * @return {*|null}
 */
export const readCache = ( key ) => {
	try {
		const raw = sessionStorage.getItem( key );
		if ( !raw ) {
			return null;
		}
		const entry = JSON.parse( raw );
		return entry.expires > Date.now() ? entry.data : null;
	} catch ( e ) {
		console.warn( 'AdPresso: Could not read from sessionStorage cache.', e );
		return null;
	}
};

/**
 * Writes a cache entry with a TTL.
 *
 * @param {string} key
 * @param {*} data
 * @param {number} ttlMs
 */
export const writeCache = ( key, data, ttlMs ) => {
	const raw = JSON.stringify( {data, expires: Date.now() + ttlMs} );
	try {
		sessionStorage.setItem( key, raw );
	} catch ( e ) {
		console.warn( 'AdPresso: SessionStorage quota exceeded. Clearing old cache and retrying.' );
		clearApiCache();
		try {
			sessionStorage.setItem( key, raw );
		} catch ( retryError ) {
			console.warn( 'AdPresso: Caching failed completely. Proceeding without cache.' );
		}
	}
};
