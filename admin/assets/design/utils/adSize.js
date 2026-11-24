/**
 * Fixed ad size stated in ad code: an <ins> or <iframe> with a pixel size, or a GPT defineSlot() (tallest size).
 * Twin of SpaceReservation::detect_size() (frontend/class-space-reservation.php).
 *
 * @param {string} html Ad code.
 * @returns {{width: number, height: number}|null}
 */
export function detectAdSize( html ) {
	if ( typeof html !== 'string' || html === '' ) {
		return null;
	}

	for ( const [tag] of html.matchAll( /<(?:ins|iframe)\b[^>]*>/gi ) ) {
		const size = tagSize( tag );
		if ( size ) {
			return size;
		}
	}

	const slot = html.match( /defineSlot\s*\(\s*['"][^'"]*['"]\s*,\s*(\[[\d\s,[\]]+\])/ );
	if ( slot ) {
		let best = null;
		for ( const [, w, h] of slot[1].matchAll( /(\d+)\s*,\s*(\d+)/g ) ) {
			if ( Number( h ) > 0 && ( !best || Number( h ) > best.height ) ) {
				best = {width: Number( w ), height: Number( h )};
			}
		}
		return best;
	}

	return null;
}

function tagSize( tag ) {
	const read = ( prop ) => {
		const style = tag.match( /\bstyle\s*=\s*(["'])(.*?)\1/is );
		const fromStyle = style && style[2].match( new RegExp( `(?:^|;)\\s*${prop}\\s*:\\s*(\\d+)\\s*px`, 'i' ) );
		if ( fromStyle ) {
			return Number( fromStyle[1] );
		}
		const attr = tag.match( new RegExp( `\\s${prop}\\s*=\\s*["']?(\\d+)(?:px)?["'\\s>]`, 'i' ) );
		return attr ? Number( attr[1] ) : 0;
	};

	const height = read( 'height' );
	return height > 0 ? {width: read( 'width' ), height} : null;
}
