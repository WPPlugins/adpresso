import {useState} from '@wordpress/element';
import {__, _n, sprintf} from '@wordpress/i18n';
import {speak} from '@wordpress/a11y';
import {humanTimeDiff} from '@wordpress/date';
import {ActionButton, TileActions} from './Card';
import {fetchHealth} from '../utils';

const VISIBLE_FINDINGS = 5;

export const FINDINGS_ID = 'adpresso-dash-findings';

// Tag colour per finding (design system: magenta = problem, gold = warning).
const TAGS = {
	critical: {label: __( 'Problem', 'adpresso' ), className: 'adpresso-dash-tag--critical'},
	warning:  {label: __( 'Warning', 'adpresso' ), className: 'adpresso-dash-tag--warning'},
	info:     {label: __( 'Note', 'adpresso' ), className: 'adpresso-dash-tag--info'}
};

const count = ( items, level ) => items.filter( ( item ) => item.level === level ).length;

export const headline = ( report ) => {
	const critical = count( report.items, 'critical' );
	const warning = count( report.items, 'warning' );

	switch ( report.level ) {
		case 'critical':
			/* translators: %d: number of problems */
			return sprintf( _n( '%d problem needs your attention', '%d problems need your attention', critical, 'adpresso' ), critical );
		case 'warning':
			/* translators: %d: number of warnings */
			return sprintf( _n( '%d thing needs a look', '%d things need a look', warning, 'adpresso' ), warning );
		case 'good':
			return __( 'Everything is running', 'adpresso' );
		default:
			return __( 'Nothing to check yet', 'adpresso' );
	}
};

const placementsChecked = ( report ) => {
	const placements = report.counts?.placements || 0;
	/* translators: %d: number of placements */
	return sprintf( _n( '%d placement checked', '%d placements checked', placements, 'adpresso' ), placements );
};

/**
 * The status report with "Check again": shared by the status counts and the findings tile.
 */
export const useHealth = ( initial ) => {
	const [report, setReport] = useState( initial );
	const [busy, setBusy] = useState( false );
	const [failed, setFailed] = useState( false );

	const recheck = () => {
		setBusy( true );
		setFailed( false );
		fetchHealth( true )
			.then( ( next ) => {
				setReport( next );
				speak( headline( next ), 'polite' );
			} )
			.catch( () => {
				setFailed( true );
				speak( __( 'The check failed. Your ads are not affected.', 'adpresso' ), 'assertive' );
			} )
			.finally( () => setBusy( false ) );
	};

	return {report, busy, failed, recheck};
};

/**
 * W1, the counts: problems / warnings / notes, each a link to the findings; the level colour sits on the number only.
 */
export const StatusKpis = ( {report} ) => {
	const neutral = report.level === 'neutral';
	const cells = [
		{key: 'critical', label: __( 'Problems', 'adpresso' )},
		{key: 'warning', label: __( 'Warnings', 'adpresso' )},
		{key: 'info', label: __( 'Notes', 'adpresso' )}
	];

	return (
		<>
			{cells.map( ( cell ) => {
				const n = count( report.items, cell.key );

				return (
					<a key={cell.key} className={`adpresso-dash-cell adpresso-dash-cell--${n > 0 && !neutral ? cell.key : 'zero'}`} href={`#${FINDINGS_ID}`}>
						<span className="adpresso-dash-cell__label">{cell.label}</span>
						<span className="adpresso-dash-cell__num">{neutral ? '–' : n}</span>
					</a>
				);
			} )}
			{report.level === 'good' && (
				<span className="adpresso-dash-cells__note">
					<span className="dashicons dashicons-yes" aria-hidden="true"/> {headline( report )} · {placementsChecked( report )}
				</span>
			)}
			{neutral && (
				<span className="adpresso-dash-cells__note is-neutral">{__( 'No placement is published yet. Start with the first steps.', 'adpresso' )}</span>
			)}
		</>
	);
};

/**
 * W1, the list: one row per finding with one action; "Check again" and the check time in the tile head.
 */
export const FindingsCard = ( {report, busy, failed, recheck} ) => {
	const [showAll, setShowAll] = useState( false );
	const items = showAll ? report.items : report.items.slice( 0, VISIBLE_FINDINGS );

	return (
		<div className="adpresso-dash-findings-card" aria-busy={busy}>
			<TileActions>
				<span className="adpresso-dash-tile__meta">
					{/* translators: %s: time since the check, e.g. "4 minutes ago" */}
					{sprintf( __( 'Checked %s', 'adpresso' ), humanTimeDiff( new Date( report.checked_at * 1000 ) ) )}
				</span>
				{/* aria-disabled instead of disabled, so the button keeps the focus while checking. */}
				<ActionButton onClick={busy ? undefined : recheck} aria-disabled={busy}>
					<span className={`dashicons dashicons-update${busy ? ' adpresso-dash-spin' : ''}`} aria-hidden="true"/>
					{busy ? __( 'Checking…', 'adpresso' ) : __( 'Check again', 'adpresso' )}
				</ActionButton>
			</TileActions>
			{failed && <p className="adpresso-dash-error">{__( 'The check failed. Your ads are not affected.', 'adpresso' )}</p>}

			{report.items.length === 0 && (
				<p className="adpresso-dash-text adpresso-dash-muted">
					{report.level === 'neutral'
						? __( 'No placement is published yet. Start with the first steps.', 'adpresso' )
						/* translators: %s: e.g. "12 placements checked" */
						: sprintf( __( 'Nothing to report. %s.', 'adpresso' ), placementsChecked( report ) )}
				</p>
			)}

			{report.items.length > 0 && (
				<table className="adpresso-data-table adpresso-dash-table adpresso-dash-findings">
					<thead>
						<tr>
							<th scope="col">{__( 'Status', 'adpresso' )}</th>
							<th scope="col">{__( 'Affected', 'adpresso' )}</th>
							<th scope="col"><span className="screen-reader-text">{__( 'Action', 'adpresso' )}</span></th>
						</tr>
					</thead>
					<tbody>
						{items.map( ( item ) => {
							const tag = TAGS[item.level] || TAGS.info;

							return (
								<tr key={item.id} className={`adpresso-dash-finding adpresso-dash-finding--${item.level}`}>
									<td className="adpresso-dash-finding__tag"><span className={`adpresso-badge adpresso-dash-tag ${tag.className}`}>{tag.label}</span></td>
									<td>
										<strong>{item.title}</strong>
										<span className="adpresso-dash-muted">{item.detail}</span>
									</td>
									<td className="adpresso-dash-finding__action">
										{item.action
											? <a className="adpresso-btn adpresso-btn-action adpresso-color-inactive" href={item.action.url}>{item.action.label}</a>
											: <span className="adpresso-dash-muted">{__( 'Ask an administrator to change this.', 'adpresso' )}</span>}
									</td>
								</tr>
							);
						} )}
					</tbody>
				</table>
			)}
			{report.items.length > VISIBLE_FINDINGS && (
				<button type="button" className="adpresso-btn adpresso-btn-link adpresso-dash-link" aria-expanded={showAll} onClick={() => setShowAll( !showAll )}>
					{showAll
						? __( 'Show fewer', 'adpresso' )
						/* translators: %d: number of findings */
						: sprintf( __( 'Show all %d', 'adpresso' ), report.items.length )}
				</button>
			)}
		</div>
	);
};
