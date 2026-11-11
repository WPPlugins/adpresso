import {__, _n, sprintf} from '@wordpress/i18n';
import {Fragment} from '@wordpress/element';
import {getCheckedKeys} from '../../../design/utils/checkedKeys';

const outputFragments = ( summaryParts ) => {
	return summaryParts.map( ( part, index ) => (
		<Fragment key={index}>
			{index > 0 && ' • '}
			{part}
		</Fragment>
	) );
};

/**
 * Recipe for the ad type section.
 * Shows the label for the selected ad type.
 */
const getAdTypeSummary = ( section, allMetaData, entityData, i18n ) => {
	const adTypeField = section.fields.find( f => f.id === 'ad_type' );
	const summaryParts = [];
	if ( !adTypeField ) {
		return '';
	}

	const selectedType = allMetaData[adTypeField.id];

	summaryParts.push(
		<span key="placement-type" className="is-set">
            {adTypeField.options?.[selectedType]?.label || __( 'None', 'adpresso' )}
        </span>
	);

	return outputFragments( summaryParts );
};

/**
 * Recipe for the placement type section.
 * Shows the label for the selected ad type.
 */
const getPlacementTypeSummary = ( section, allMetaData, entityData, i18n ) => {
	const placementTypeField = section.fields.find( f => f.id === 'placement_type' );
	const summaryParts = [];
	if ( !placementTypeField ) {
		return '';
	}

	const selectedType = allMetaData[placementTypeField.id];

	summaryParts.push(
		<span key="placement-type" className="is-set">
            {placementTypeField.options?.[selectedType]?.label || __( 'None', 'adpresso' )}
        </span>
	);

	return outputFragments( summaryParts );
};

/**
 * Eine Sammlung von Mini-Funktionen, eine für jeden Ad-Typ.
 * A collection of mini-functions, one for each ad type.
 * This object is extendable by other plugins or themes.
 */
let adTypeSummaries = {
	html:  ( allMetaData, entityData, i18n ) => {
		const content = entityData['content'] || '';
		const hasContent = /\S/.test( content ); // \S = "non-whitespace character"
		return (
			<span key="id" className={hasContent ? 'is-set' : 'is-not-set'}>
				{hasContent ? __( 'Ad content provided', 'adpresso' ) : __( 'No ad content provided', 'adpresso' )}
			</span>
		);

		// const wordCount = content.trim().split( /\s+/ ).filter( Boolean ).length;
		// const lineCount = content.trim().split( '\n' ).length;
		// return `${wordCount} words, ${lineCount} lines`;
	},
	image: ( allMetaData, entityData, i18n ) => {
		return (
			<span key="id" className={allMetaData['image_id'] ? 'is-set' : 'is-not-set'}>
				{allMetaData['image_id'] ? __( 'Image selected', 'adpresso' ) : __( 'No Image selected', 'adpresso' )}
			</span>
		);
	},
	dummy: ( allMetaData, entityData, i18n ) => {
		return (
			<span key="id" className="is-set">
				{__( 'Dummy Ad', 'adpresso' )}
			</span>);
	},
	html5: ( allMetaData, entityData, i18n ) => {
		return (
			<span key="id" className={allMetaData['html5_directory'] ? 'is-set' : 'is-not-set'}>
				{allMetaData['html5_directory'] ? __( 'ZIP file selected', 'adpresso' ) : __( 'No ZIP file selected', 'adpresso' )}
			</span>
		);
	}
};

// Allow other plugins or themes to extend the collection.
if ( window.adpresso?.hooks?.applyFilters ) {
	adTypeSummaries = window.adpresso.hooks.applyFilters( 'adpresso.adTypeSummaries', adTypeSummaries );
}
/**
 * Creates the summary for the URL section.
 */
const getUrlSummary = ( section, allMetaData, i18n ) => {
	const {target_url, target_blank, add_nofollow, add_sponsored} = allMetaData;

	const summaryParts = [];

	summaryParts.push(
		<span key="id" className={target_url ? 'is-set' : 'is-not-set'}>
            {target_url ? target_url : __( 'No target URL', 'adpresso' )}
        </span>
	);

	if ( target_blank === '1' ) {
		summaryParts.push(
			<span key="id" className="is-set">
            {__( 'Open in New Tab', 'adpresso' )}
        </span>
		);
	}

	if ( add_nofollow === '1' ) {
		summaryParts.push(
			<span key="id" className="is-set">
            {__( 'Add nofollow', 'adpresso' )}
        </span>
		);
	}
	if ( add_sponsored === '1' ) {
		summaryParts.push(
			<span key="id" className="is-set">
            {__( 'Add sponsored', 'adpresso' )}
        </span>
		);
	}

	return outputFragments( summaryParts );
};

/**
 * Creates the summary for the placement genral section.
 */
const getPlacementGeneralSummary = ( section, allMetaData ) => {
	const {adblocker_item} = allMetaData;
	const summaryParts = [];
	const hasAdblocker = parseInt( adblocker_item ) > 0;

	summaryParts.push(
		<span key="classes" className={hasAdblocker ? 'is-set' : 'is-not-set'}>
            {hasAdblocker ? __( 'AdBlocker item set', 'adpresso' ) : __( 'No AdBlocker item', 'adpresso' )}
        </span>
	);

	return outputFragments( summaryParts );
};

/**
 * The main function for the "Content & Author" summary.
 * Does not have any logic anymore, it just delegates to the ad type-specific summary.
 */
const getContentAuthorSummary = ( section, allMetaData, entityData, i18n ) => {
	const adType = allMetaData['ad_type'];
	const summaryParts = [];

	// Finds the appropriate summary generator for the ad type.
	const summaryGenerator = adTypeSummaries[adType];

	if ( typeof summaryGenerator === 'function' ) {
		const typeSummary = summaryGenerator( allMetaData, entityData, i18n );
		if ( typeSummary ) {
			summaryParts.push( typeSummary );
		}
	}

	if ( summaryParts.length === 0 ) {
		return __( 'No content', 'adpresso' );
	}

	return outputFragments( summaryParts );
};

/**
 * Creates the summary for the Layout section.
 *
 * @param section
 * @param allMetaData
 * @param i18n
 * @returns {*}
 */
const getLayoutSummary = ( section, allMetaData, i18n ) => {

	const {custom_id, custom_classes, inline_css, label_override, custom_placement_code, custom_ad_code} = allMetaData;
	const {margin, position} = allMetaData.layout_settings || {};
	const summaryParts = [];
	const hasId = !!custom_id;

	summaryParts.push(
		<span key="id" className={hasId ? 'is-set' : 'is-not-set'}>
            {hasId ? __( 'Custom HTML ID', 'adpresso' ) : __( 'No Custom HTML ID', 'adpresso' )}
        </span>
	);

	const hasClasses = !!custom_classes;
	summaryParts.push(
		<span key="classes" className={hasClasses ? 'is-set' : 'is-not-set'}>
            {hasClasses ? __( 'Custom HTML Classes', 'adpresso' ) : __( 'No Custom HTML Classes', 'adpresso' )}
        </span>
	);

	const hasCss = !!inline_css;
	summaryParts.push(
		<span key="css" className={hasCss ? 'is-set' : 'is-not-set'}>
            {hasCss ? __( 'Inline CSS', 'adpresso' ) : __( 'No Inline CSS', 'adpresso' )}
        </span>
	);

	if ( label_override !== '' ) {
		summaryParts.push(
			<span key="label" className="is-set">
            {__( 'Label override', 'adpresso' )}
        </span>
		);
	}

	if ( position !== 'none' ) {
		summaryParts.push(
			<span key="position" className="is-set">
            {__( 'Custom layout position', 'adpresso' )}
        </span>
		);
	}

	if ( (custom_placement_code?.trim()) ||
		(custom_ad_code?.trim()) ) {
		summaryParts.push(
			<span key="code" className="is-set">
            {__( 'Custom Code', 'adpresso' )}
        </span>
		);
	}

	const hasMargin = margin && Object.values( margin ).some( val => parseInt( val, 10 ) > 0 );
	summaryParts.push(
		<span key="margin" className={hasMargin ? 'is-set' : 'is-not-set'}>
            {hasMargin ? __( 'Custom Margin', 'adpresso' ) : __( 'No Custom Margin', 'adpresso' )}
        </span>
	);

	return outputFragments( summaryParts );
};

/**
 * Creates the summary for the condition section.
 * Lists all conditions that are active.
 */
const getConditionsSummary = ( section, allMetaData, entityData, i18n, availableConditions ) => {
	const conditionsTree = allMetaData['conditions_tree'];
	const summaryParts = [];

	try {
		if ( !conditionsTree || typeof conditionsTree !== 'string' ) {
			throw new Error();
		}

		const tree = JSON.parse( conditionsTree );

		// Gathers all unique condition types from all condition groups
		const conditionTypes = new Set();
		tree.groups?.forEach( group => {
			group.conditions?.forEach( condition => {
				if ( availableConditions[condition.type] ) {
					conditionTypes.add( availableConditions[condition.type].label );
				}
			} );
		} );

		if ( conditionTypes.size === 0 ) {
			summaryParts.push(
				<span key="conditionTypes" className="is-not-set">
					{__( 'No Conditions applied yet', 'adpresso' )}
				</span>
			);
		} else {
			summaryParts.push(
				<span key="conditions" className="is-set">
					{Array.from( conditionTypes ).join( ' • ' )}
				</span>
			);
		}

	} catch ( e ) {
		summaryParts.push(
			<span key="conditionTypes" className="is-not-set">
					{__( 'No Conditions applied yet', 'adpresso' )}
				</span>
		);
	}

	return outputFragments( summaryParts );
};

// Counts from the ad's REST payload (used_in): the assignment field itself only loads while the section is open.
const getAssignmentSummary = ( section, allMetaData, entityData ) => {
	const placements = entityData?.used_in?.placements?.length || 0;
	const groups = entityData?.used_in?.groups?.length || 0;
	/* translators: %d: number of placements */
	const placementsLabel = sprintf( _n( '%d Placement', '%d Placements', placements, 'adpresso' ), placements );
	/* translators: %d: number of groups */
	const groupsLabel = sprintf( _n( '%d Group', '%d Groups', groups, 'adpresso' ), groups );

	return outputFragments( [
		<span key="placements" className={placements ? 'is-set' : 'is-not-set'}>{placementsLabel}</span>,
		<span key="groups" className={groups ? 'is-set' : 'is-not-set'}>{groupsLabel}</span>
	] );
};

const getGroupBannerBlindnessSummary = ( section, allMetaData, entityData, i18n ) => {
	const {random} = allMetaData;
	const summaryParts = [];
	if ( random === '1' || random === true ) {
		summaryParts.push(
			<span key="random" className="is-set">
					{__( 'Random output', 'adpresso' )}
				</span>
		);
	} else {
		summaryParts.push(
			<span key="random" className="is-not-set">
					{__( 'Weighted output', 'adpresso' )}
			</span>
		);
	}
	return outputFragments( summaryParts );
};

const getGroupOutputSummary = ( section, allMetaData, entityData, i18n ) => {
	const {visible_ads, output, columns, rows, random} = allMetaData;
	const summaryParts = [];

	if ( visible_ads ) {
		summaryParts.push(
			<span key="visible_ads" className="is-set">
				{`${visible_ads} ${__( 'visible ads', 'adpresso' )}`}
			</span>
		);
	}

	if ( output ) {
		summaryParts.push(
			<span key="output" className="is-set">
				{output === 'grid' ? __( 'Grid layout', 'adpresso' ) : __( 'Sequence', 'adpresso' )}
			</span>
		);
		if ( output === 'grid' ) {
			summaryParts.push(
				<span key="grid_dimensions" className="is-set">
					{`${columns} ${__( 'columns', 'adpresso' )} x ${rows} ${__( 'rows', 'adpresso' )}`}
				</span>
			);
		}
	}

	return outputFragments( summaryParts );
};

const getGroupAssignmentSummary = ( section, allMetaData, entityData, i18n ) => {
	const {ads_with_weights} = allMetaData;
	const summaryParts = [];
	const count = ads_with_weights?.length || 0;
	if ( count === 1 ) {
		summaryParts.push(
			<span key="ads_with_weights" className="is-set">
				{__( '1 Ad assigned', 'adpresso' )}
			</span>
		);
	} else if ( count > 1 ) {
		summaryParts.push(
			<span key="ads_with_weights" className="is-set">
				{`${count} ${__( 'Ads assigned', 'adpresso' )}`}
			</span>
		);
	} else {
		summaryParts.push(
			<span key="ads_with_weights" className="is-not-set">
				{__( 'No Ads assigned', 'adpresso' )}
			</span>
		);
	}
	return outputFragments( summaryParts );
};

const getPlacementPerformanceSummary = ( section, allMetaData, entityData, i18n ) => {
	const {lazyloading} = allMetaData;
	const summaryParts = [];

	if ( lazyloading === '0' || lazyloading === undefined || lazyloading === '' ) {
		summaryParts.push(
			<span key="lazy_loading" className="is-not-set">
				{__( 'No performance optimizations', 'adpresso' )}
			</span>
		);
	} else {
		summaryParts.push(
			<span key="lazy_loading" className="is-set">
				{lazyloading === 'lazy_loading' ? __( 'Lazy Loading enabled', 'adpresso' ) : __( 'Prioritising enabled', 'adpresso' )}
			</span>
		);
	}

	return outputFragments( summaryParts );
};

/**
 * Creates the summary for the merged "Scheduling & Frequency" section:
 * active period (ads only, gated by 'scheduling_enabled'), impression
 * limit + cooldown, and single-appearance (ads only).
 */
const getSchedulingFrequencySummary = ( section, allMetaData, entityData, i18n ) => {
	const {
		scheduling_enabled, start_date, end_date, schedule_days,
		schedule_time_mode, schedule_time_start, schedule_time_end,
		max_impressions_shortcut, display_only_once,
	} = allMetaData;
	const summaryParts = [];

	// Scheduling only applies to ads - allMetaData simply won't have these
	// keys for groups/placements, so this block is a harmless no-op there.
	if ( scheduling_enabled !== undefined || start_date || schedule_days ) {
		const schedulingOn = scheduling_enabled === '1' || scheduling_enabled === 1 || scheduling_enabled === true;

		if ( !schedulingOn ) {
			summaryParts.push(
				<span key="scheduling" className="is-not-set">
					{__( 'Always active', 'adpresso' )}
				</span>
			);
		} else {
			const scheduleParts = [];

			if ( start_date ) {
				scheduleParts.push(
					<span key="start_date" className="is-set">
						{__( 'Start date on', 'adpresso' )} {start_date}
					</span>
				);
			}

			if ( end_date ) {
				scheduleParts.push(
					<span key="end_date" className="is-set">
						{__( 'End date on', 'adpresso' )} {end_date}
					</span>
				);
			}

			const scheduleDays = getCheckedKeys( schedule_days );
			if ( scheduleDays.length > 0 && scheduleDays.length < 7 ) {
				scheduleParts.push(
					<span key="week_days" className="is-set">
						{__( 'Runs on', 'adpresso' )}{' '}
						{scheduleDays
						       .map( ( day ) => day ? day.charAt( 0 ).toUpperCase() + day.slice( 1 ) : '' )
						       .join( ', ' )}
					</span>
				);
			}

			if ( schedule_time_mode === 'scheduled' && schedule_time_start && schedule_time_end ) {
				scheduleParts.push(
					<span key="schedule_time" className="is-set">
						{__( 'from', 'adpresso' )} {schedule_time_start} {__( 'until', 'adpresso' )} {schedule_time_end}
					</span>
				);
			}

			if ( scheduleParts.length === 0 ) {
				scheduleParts.push(
					<span key="scheduling" className="is-set">
						{__( 'Scheduling enabled', 'adpresso' )}
					</span>
				);
			}

			summaryParts.push( ...scheduleParts );
		}
	}

	const shortcut = max_impressions_shortcut || {};
	const isImpressionLimitEnabled = Boolean( Number( shortcut.enabled ) || shortcut.enabled === true );
	if ( isImpressionLimitEnabled ) {
		const cooldownMinutes = Number( shortcut.cooldown_minutes ) || 0;
		summaryParts.push(
			<span key="max_impressions" className="is-set">
				{`${shortcut.count} ${__( 'times per', 'adpresso' )} ${shortcut.period_amount} ${shortcut.period_unit}`}
				{cooldownMinutes > 0 && `, ${__( 'cooldown', 'adpresso' )} ${cooldownMinutes} ${__( 'min.', 'adpresso' )}`}
			</span>
		);
	} else {
		summaryParts.push(
			<span key="max_impressions" className="is-not-set">
				{__( 'No impression limit', 'adpresso' )}
			</span>
		);
	}

	if ( display_only_once === '1' || display_only_once === 1 || display_only_once === true ) {
		summaryParts.push(
			<span key="display_only_once" className="is-set">
				{__( 'Single Appearance', 'adpresso' )}
			</span>
		);
	}

	return outputFragments( summaryParts );
};

export const summaryRegistry = {
	getAdTypeSummary,
	getContentAuthorSummary,
	getLayoutSummary,
	getConditionsSummary,
	getSchedulingFrequencySummary,
	getUrlSummary,
	getAssignmentSummary,
	getPlacementTypeSummary,
	getPlacementGeneralSummary,
	getPlacementPerformanceSummary,
	getGroupOutputSummary,
	getGroupBannerBlindnessSummary,
	getGroupAssignmentSummary,
};
