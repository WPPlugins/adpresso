import { __ } from '@wordpress/i18n';

export default function PremiumBadge({ label, href }) {

	const upgradeUrl = href || window.adpressoAdminData?.upgradeUrl || 'https://wpadpresso.com/pricing/?utm_source=wordpress&utm_medium=description-link&utm_campaign=pro&utm_content=description';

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
