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
	ExternalLink,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { Fragment } from '@wordpress/element';
import { MARGIN_SIDES } from '../../design/utils/layoutOverrides';
import { registerLegacyAdvadsBlock } from './legacy-advads-block';

// Import the block's metadata from block.json.
import block from './block.json';
import './editor.scss';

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
	const { selectedItem, position, margin, width, height, inline } = attributes;

	const blockProps = useBlockProps();

	// Prepare the options for the SelectControl component.
	const selectOptions = [
		{ value: '', label: i18n.selectItem || 'Select an item...' },
		// Ads Optgroup ---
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
		// Groups Optgroup ---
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
		// Manual Placements Optgroup ---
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
					(opt) => String(opt.value) === String(selectedItem)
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
	const getSelectedType = () => {
		const matches = (list) => list.some((item) => String(item.value) === String(selectedItem));
		if (!selectedItem) return null;
		if (matches(ads)) return 'ad';
		if (matches(groups)) return 'group';
		if (matches(manualPlacements)) return 'placement';
		return null;
	};

	const getEditLink = () => {
		// selectedItem is the plain post ID, the type comes from the list it is in.
		const type = getSelectedType();
		if (!type || !editLinks[type]) return null;

		return editLinks[type].replace('%ID%', selectedItem);
	};

	const positionOptions = [
		{ value: 'none', label: __("Theme's default", 'adpresso') },
		{ value: 'left_float', label: __('Float left (text wraps)', 'adpresso') },
		{ value: 'right_float', label: __('Float right (text wraps)', 'adpresso') },
		{ value: 'left_nofloat', label: __('Block left', 'adpresso') },
		{ value: 'center_nofloat', label: __('Block centered', 'adpresso') },
		{ value: 'right_nofloat', label: __('Block right', 'adpresso') },
	];

	const marginLabels = {
		top: __('Top', 'adpresso'),
		right: __('Right', 'adpresso'),
		bottom: __('Bottom', 'adpresso'),
		left: __('Left', 'adpresso'),
	};

	const toNumberOrUndefined = (value) => (value === '' || Number.isNaN(Number(value)) ? undefined : Math.trunc(Number(value)));

	const setMarginSide = (side, value) => {
		const next = { ...(margin || {}) };
		const number = toNumberOrUndefined(value);
		if (number === undefined) {
			delete next[side];
		} else {
			next[side] = number;
		}
		setAttributes({ margin: next });
	};

	const twoColumns = { display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '8px' };

	// Placements bring their own layout, like in the shortcode builder.
	const hasLayout = getSelectedType() !== 'placement';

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
				{hasLayout ? (
					<PanelBody title={__('Positioning & Layout', 'adpresso')}>
						<SelectControl
							label={__('Position', 'adpresso')}
							value={position}
							options={positionOptions}
							onChange={(value) => setAttributes({ position: value })}
						/>
						<p style={{ marginBottom: 8 }}>{__('Margin (px)', 'adpresso')}</p>
						<div style={twoColumns}>
							{MARGIN_SIDES.map((side) => (
								<TextControl
									key={side}
									type="number"
									label={marginLabels[side]}
									value={margin?.[side] ?? ''}
									onChange={(value) => setMarginSide(side, value)}
								/>
							))}
						</div>
						<p style={{ marginBottom: 8 }}>{__('Reserve space (px)', 'adpresso')}</p>
						<div style={twoColumns}>
							<TextControl
								type="number"
								min={0}
								label={__('Width', 'adpresso')}
								value={width ?? ''}
								onChange={(value) => setAttributes({ width: toNumberOrUndefined(value) })}
							/>
							<TextControl
								type="number"
								min={0}
								label={__('Minimum height', 'adpresso')}
								value={height ?? ''}
								onChange={(value) => setAttributes({ height: toNumberOrUndefined(value) })}
							/>
						</div>
						<ToggleControl
							label={__('Inline', 'adpresso')}
							help={__('Wraps the ad in a span, so it can sit inside a line of text.', 'adpresso')}
							checked={!!inline}
							onChange={(value) => setAttributes({ inline: value })}
						/>
					</PanelBody>
				) : (
					<PanelBody title={__('Positioning & Layout', 'adpresso')}>
						<p>{__('Manual placements use the layout set in the placement itself.', 'adpresso')}</p>
						<ToggleControl
							label={__('Inline', 'adpresso')}
							checked={!!inline}
							onChange={(value) => setAttributes({ inline: value })}
						/>
					</PanelBody>
				)}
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

// Saved Advanced Ads blocks, once AdPresso took them over.
registerLegacyAdvadsBlock({ ads, groups, manualPlacements, legacyAdvads: blockData.legacyAdvads });
