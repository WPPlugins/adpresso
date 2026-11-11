/**
 * Editor side of the Advanced Ads block takeover:
 * shows saved advads/gblock blocks and converts them to the AdPresso block.
 */

import { registerBlockType, getBlockType, createBlock } from '@wordpress/blocks';
import { useBlockProps, store as blockEditorStore } from '@wordpress/block-editor';
import { Button, Notice } from '@wordpress/components';
import { useDispatch } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { LEGACY_BLOCK_NAME, convertAttributes, dropsPlacementLayout, parseItemId } from './legacy-advads';

/**
 * Registers advads/gblock, as long as AdPresso took the block over (PHP passes the maps only then).
 *
 * @param {Object} data adpressoBlockAdInserterData.
 */
export const registerLegacyAdvadsBlock = ( data ) => {
	const maps = data?.legacyAdvads;
	if ( ! maps || getBlockType( LEGACY_BLOCK_NAME ) ) {
		return;
	}

	const lists = { ad: data.ads || [], group: data.groups || [], placement: data.manualPlacements || [] };
	const itemLabel = ( attributes ) => {
		const converted = convertAttributes( attributes, maps );
		const type = parseItemId( attributes.itemID )?.type;
		if ( ! converted || ! type ) {
			return null;
		}
		const found = lists[ type ].find( ( item ) => String( item.value ) === converted.selectedItem );
		return found ? found.label : `#${ converted.selectedItem }`;
	};

	const toAdpresso = ( attributes ) => createBlock( 'adpresso/ad-inserter', convertAttributes( attributes, maps ) );

	registerBlockType( LEGACY_BLOCK_NAME, {
		apiVersion: 3,
		title: __( 'Advanced Ads (legacy)', 'adpresso' ),
		description: __( 'A block saved by Advanced Ads, now rendered by AdPresso.', 'adpresso' ),
		category: 'widgets',
		icon: 'megaphone',
		supports: { inserter: false, html: false },
		// Same types as Advanced Ads, so saved values survive parsing and re-saving.
		attributes: {
			className: { type: 'string', default: '' },
			itemID: { type: 'string', default: '' },
			width: { type: 'string', default: '' },
			height: { type: 'string', default: '' },
			align: { type: 'string', default: 'default' },
			fixed_widget: {},
		},
		transforms: {
			to: [
				{
					type: 'block',
					blocks: [ 'adpresso/ad-inserter' ],
					isMatch: ( attributes ) => !! convertAttributes( attributes, maps ),
					transform: toAdpresso,
				},
			],
		},
		edit: function LegacyAdvadsEdit( { attributes, clientId } ) {
			const blockProps = useBlockProps();
			const { replaceBlocks } = useDispatch( blockEditorStore );
			const label = itemLabel( attributes );

			return (
				<div { ...blockProps }>
					<div className="adpresso-block-placeholder-preview">
						<div className="adpresso-block-placeholder-label">{ __( 'Advanced Ads block (rendered by AdPresso)', 'adpresso' ) }</div>
						{ label ? (
							<>
								<p>{ label }</p>
								{ dropsPlacementLayout( attributes ) && (
									<Notice status="info" isDismissible={ false }>
										{ __( 'The alignment and size of this block are not carried over to a placement. You can set them in the placement itself.', 'adpresso' ) }
									</Notice>
								) }
								<Button variant="primary" onClick={ () => replaceBlocks( clientId, toAdpresso( attributes ) ) }>
									{ __( 'Convert to AdPresso block', 'adpresso' ) }
								</Button>
							</>
						) : (
							<Notice status="warning" isDismissible={ false }>
								{ __( 'This item was not imported into AdPresso, so nothing is shown here. Import it with the Advanced Ads importer or remove the block.', 'adpresso' ) }
							</Notice>
						) }
					</div>
				</div>
			);
		},
		save: () => null,
	} );
};
