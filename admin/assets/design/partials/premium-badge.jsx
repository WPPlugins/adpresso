import { __ } from '@wordpress/i18n';

export default function PremiumBadge({ label, href }) {

	const upgradeUrl = href || window.adpressoAdminData?.upgradeUrl || 'https://wpadpresso.com/pricing/?utm_source=plugin-backend&utm_medium=upgrade-link&utm_campaign=pro&utm_content=premium-badge';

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
