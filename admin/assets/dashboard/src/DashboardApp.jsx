import {useState} from '@wordpress/element';
import {__, sprintf} from '@wordpress/i18n';
import {KpiTile, Tile} from './components/Card';
import {DashboardNav} from './components/DashboardNav';
import {EntityKpis, TodayKpis} from './components/KpiCards';
import {FINDINGS_ID, FindingsCard, StatusKpis, headline, useHealth} from './components/StatusCard';
import {OnboardingCard} from './components/OnboardingCard';
import {PerformanceCard} from './components/PerformanceCard';
import {NotificationsCard} from './components/NotificationsCard';
import {MigrationCard} from './components/MigrationCard';
import {LicenseExpiredCard, PitchCard, ProTipsCard} from './components/PitchCard';
import {ModulesCard} from './components/ModulesCard';
import {LearnCard} from './components/LearnCard';
import {dismiss} from './utils';

/**
 * Tile grid (3 columns, 2 at 1100px, 1 on phones): migration and first steps (when relevant) on top, then the
 * KPI tiles (status counts, today, content), Modules | Findings, Performance | Notifications + Pro, Learn.
 */
export const DashboardApp = ( {data} ) => {
	const [showOnboarding, setShowOnboarding] = useState( data.onboarding.visible );
	const [showMigration, setShowMigration] = useState( !!data.migration );
	const [importSkipped, setImportSkipped] = useState( false );
	const health = useHealth( data.health );
	const showToday = data.caps.analytics && data.tracking.active && data.tracking.hasData;
	const unlocked = data.modules.filter( ( module ) => !module.locked );

	// "Not now" on the Advanced Ads card or "Skip" on the import step: both go away until an import happens.
	const skipImport = () => {
		setImportSkipped( true );
		setShowMigration( false );
		dismiss( 'import' ).catch( () => {} );
	};
	const onboarding = importSkipped
		? {...data, onboarding: {...data.onboarding, steps: data.onboarding.steps.filter( ( step ) => step.id !== 'import' )}}
		: data;

	let suggestion = null;
	if ( data.isPro && data.tips.length > 0 ) {
		suggestion = <Tile title={__( 'Pro Tips', 'adpresso' )} premium wideAt1100><ProTipsCard tips={data.tips}/></Tile>;
	} else if ( !data.isPro && data.licenseExpired && data.caps.settings ) {
		suggestion = <Tile title={__( 'Pro', 'adpresso' )} premium wideAt1100><LicenseExpiredCard accountUrl={data.urls.account}/></Tile>;
	} else if ( !data.isPro && data.pitch ) {
		suggestion = <Tile title={__( 'Pro', 'adpresso' )} premium wideAt1100><PitchCard pitch={data.pitch} upgradeUrl={data.urls.upgrade}/></Tile>;
	}

	return (
		<div className="adpresso-dash">
			<DashboardNav/>
			<div className="adpresso-dash-content">
				<div className="adpresso-dash-grid">
					{showMigration && (
						<Tile title={__( 'Advanced Ads', 'adpresso' )} span={3}>
							<MigrationCard migration={data.migration} urls={data.urls} canUseTools={data.caps.tools} onHide={() => setShowMigration( false )} onSkip={skipImport}/>
						</Tile>
					)}
					{showOnboarding && (
						<Tile title={__( 'First steps', 'adpresso' )} span={3}>
							<OnboardingCard key={importSkipped ? 'no-import' : 'all'} data={onboarding} onHide={() => setShowOnboarding( false )} onSkipImport={skipImport}/>
						</Tile>
					)}
					{/* Own row: dense packing would otherwise move the next tile in when Today is missing and stretch the number tiles to its height. */}
					<div className={`adpresso-dash-kpi-row${showToday ? '' : ' has-2'}`}>
						<KpiTile label={headline( health.report )}>
							<StatusKpis report={health.report}/>
						</KpiTile>
						{showToday && (
							<KpiTile label={__( 'Today', 'adpresso' )} cells={2}>
								<TodayKpis today={data.tracking.today}/>
							</KpiTile>
						)}
						<KpiTile label={__( 'Content', 'adpresso' )} wideAt1100>
							<EntityKpis counts={data.counts} urls={data.urls} canCreate={data.caps.create}/>
						</KpiTile>
					</div>
					{/* translators: 1: modules on, 2: modules available */}
					<Tile title={__( 'Modules', 'adpresso' )} sub={sprintf( __( '%1$d of %2$d on', 'adpresso' ), unlocked.filter( ( module ) => module.active ).length, unlocked.length )}>
						<ModulesCard modules={data.modules} canManage={data.caps.settings} settingsUrl={data.urls.settings} upgradeUrl={data.urls.upgrade}/>
					</Tile>
					<Tile title={__( 'Findings', 'adpresso' )} id={FINDINGS_ID} span={2}>
						<FindingsCard {...health}/>
					</Tile>
					{data.caps.analytics && (
						// Without numbers the card is a single sentence: a normal tile instead of a large empty one. On two
						// columns it is full width, otherwise it would fill the hole next to Modules and stretch to its height.
						<Tile title={__( 'Performance', 'adpresso' )} span={showToday ? 2 : 1} tall={showToday} wideAt1100>
							<PerformanceCard data={data}/>
						</Tile>
					)}
					{/* translators: %d: number of open notifications */}
					<Tile title={__( 'Notifications', 'adpresso' )} sub={sprintf( __( '%d open', 'adpresso' ), data.notifications.total )}>
						<NotificationsCard notifications={data.notifications} url={data.caps.settings ? data.urls.notices : null}/>
					</Tile>
					{suggestion}
					<Tile title={__( 'Learn', 'adpresso' )} span={3}>
						<LearnCard learn={data.learn} urls={data.urls}/>
					</Tile>
				</div>
			</div>
		</div>
	);
};
