/**
 * AdPresso Block
 * ==========================
 *
 * This file registers the AdPresso block and defines its behavior
 * within the Gutenberg editor. It uses data localized from the server
 * to populate a dropdown menu for selecting Ads, Groups, or Manual Placements.
 */

import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import {
	Placeholder,
	SelectControl,
	PanelBody,
	Button,
	ExternalLink,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { Fragment } from '@wordpress/element';

// Import the block's metadata from block.json.
import block from './block.json';

const blockData = window.adpressoBlockAdInserterData || {};
const { ads, groups, manualPlacements, i18n, editLinks } = {
	ads: [],
	groups: [],
	manualPlacements: [],
	i18n: {},
	editLinks: {},
	...blockData,
};

/**
 * The edit function describes the structure of the block in the editor.
 *
 * @param {object} props The block's properties.
 * @return {WPElement} Element to render.
 */
function Edit(props) {
	const { attributes, setAttributes } = props;
	const { selectedItem } = attributes;

	const blockProps = useBlockProps();

	console.log('AdPresso Block: Received data from PHP:', { ads, groups, manualPlacements });

	// Prepare the options for the SelectControl component.
	const selectOptions = [
		{ value: '', label: i18n.selectItem || 'Select an item...' },
		// --- Ads Optgroup ---
		...(ads.length > 0
			? [
				{
					label: i18n.adsOptgroup || 'Ads',
					options: ads.map((ad) => ({
						value: ad.value,
						label: ad.label,
					})),
				},
			]
			: []),
		// --- Groups Optgroup ---
		...(groups.length > 0
			? [
				{
					label: i18n.groupsOptgroup || 'Groups',
					options: groups.map((group) => ({
						value: group.value,
						label: group.label,
					})),
				},
			]
			: []),
		// --- Manual Placements Optgroup ---
		...(manualPlacements.length > 0
			? [
				{
					label: i18n.placementsOptgroup || 'Manual Placements',
					options: manualPlacements.map((placement) => ({
						value: placement.value,
						label: placement.label,
					})),
				},
			]
			: []),
	];

	const flatOptions = [
		{ value: '', label: i18n.selectItem || 'Select an item...' },
		// Optional: Visual separator for Ads
		...(ads.length > 0 ? [{ value: '', label: '----- ' + (i18n.adsOptgroup || 'Ads') + ' -----', disabled: true }] : []),
		...ads.map(ad => ({
			value: ad.value,
			label: `[Ad] ${ad.label}`,
		})),
		// Optional: Visual separator for Groups
		...(groups.length > 0 ? [{ value: '', label: '----- ' + (i18n.groupsOptgroup || 'Groups') + ' -----', disabled: true }] : []),
		...groups.map(group => ({
			value: group.value,
			label: `[Group] ${group.label}`,
		})),
		// Optional: Visual separator for Manual Placements
		...(manualPlacements.length > 0 ? [{ value: '', label: '----- ' + (i18n.placementsOptgroup || 'Manual Placements') + ' -----', disabled: true }] : []),
		...manualPlacements.map(placement => ({
			value: placement.value,
			label: `[Placement] ${placement.label}`,
		})),
	];


	console.log('AdPresso Block: Constructed options for SelectControl:', JSON.stringify(selectOptions, null, 2));
	console.log('AdPresso Block: Flat options for SelectControl:', JSON.stringify(flatOptions, null, 2));

	/**
	 * Handles changes to the select control.
	 * @param {string} newItemValue The new value from the select control.
	 */
	const onSelectItem = (newItemValue) => {
		setAttributes({ selectedItem: newItemValue });
	};

	/**
	 * Gets the label of the currently selected item for display.
	 * @return {string} The label of the selected item.
	 */
	const getSelectedItemLabel = () => {
		for (const group of selectOptions) {
			if (group.options) {
				const found = group.options.find(
					(opt) => opt.value === selectedItem
				);
				if (found) return found.label;
			}
		}
		return '...';
	};

	/**
	 * Gets the edit link for the currently selected item.
	 * @return {string|null} The edit URL or null.
	 */
	const getEditLink = () => {
		if (!selectedItem) return null;

		const [type, id] = selectedItem.split('_');
		if (!id || !editLinks[type]) return null;

		return editLinks[type].replace('%ID%', id);
	};

	return (
		<Fragment>
			<div {...blockProps}>
				{!selectedItem ? (
					// Display a placeholder component if no item is selected
					<Placeholder
						icon="megaphone"
						label={i18n.blockTitle || 'AdPresso Inserter'}
						instructions={__(
							'Select an Ad, Group, or Manual Placement from the dropdown below.',
							'adpresso'
						)}
					>
						<SelectControl
							label={__('Select Item', 'adpresso')}
							hideLabelFromVision={true}
							value={selectedItem}
							options={selectOptions}
							onChange={onSelectItem}
						/>
					</Placeholder>
				) : (
					// Display a summary of the selected item
					<div className="adpresso-block-placeholder-preview">
						<div className="adpresso-block-placeholder-label">
							{i18n.blockTitle || 'AdPresso Inserter'}
						</div>
						<div className="adpresso-block-placeholder-selection">
							<span>{getSelectedItemLabel()}</span>
							{getEditLink() && (
								<ExternalLink
									className="adpresso-block-edit-link"
									href={getEditLink()}
									title={__('Edit selected item', 'adpresso')}
								>
									<span className="dashicons dashicons-edit"></span>
								</ExternalLink>
							)}
						</div>
						<SelectControl
							label={__('Change Item', 'adpresso')}
							hideLabelFromVision={true}
							value={selectedItem}
							options={flatOptions}
							onChange={onSelectItem}
							className="adpresso-block-reselect"
						/>
					</div>
				)}
			</div>
			<InspectorControls>
				<PanelBody title={__('Block Settings', 'adpresso')}>
					<p>
						{__(
							'Alignment and size settings are managed within the Placement itself for consistency. For advanced layout options, please use a "Manual Placement".',
							'adpresso'
						)}
					</p>
				</PanelBody>
			</InspectorControls>
		</Fragment>
	);
}

/**
 * Register the block.
 */
registerBlockType(block.name, {
	/**
	 * The edit function is what the user sees in the editor.
	 */
	edit: Edit,

	/**
	 * The save function defines how the block is rendered on the frontend.
	 * Returning null because we are using server-side rendering via `render_callback`.
	 */
	save: () => {
		return null;
	},
});
