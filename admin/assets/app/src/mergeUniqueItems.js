/**
 * Appends newItems to existingItems, skipping any whose id already exists in
 * existingItems.
 *
 * @param {Array<{id: *}>} existingItems
 * @param {Array<{id: *}>} newItems
 * @return {Array<{id: *}>}
 */
export function mergeUniqueItems( existingItems, newItems ) {
	const seenIds = new Set( existingItems.map( item => item.id ) );
	const uniqueNewItems = newItems.filter( item => !seenIds.has( item.id ) );
	return [...existingItems, ...uniqueNewItems];
}
