import { __ } from '@wordpress/i18n';

export default function PremiumBadge({ label }) {

	const upgradeUrl = window.adpressoAdminData?.upgradeUrl || 'https://wpadpresso.com/pricing';

	return (
		<span className="adpresso-premium-label">
			<strong className="adpresso-badge adpresso-badge-pro">Pro</strong>
			{' '}
			<a href={upgradeUrl}>
				{label || __('Upgrade', 'adpresso')}
			</a>
		</span>
	);
}
