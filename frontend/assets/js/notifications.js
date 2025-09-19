/**
 * AdPresso Notifications Module
 *
 *
 */

window.adpresso = window.adpresso || {};

window.adpresso.notifications = (function () {
	const targetList = document.getElementById('wp-admin-bar-adpresso-notifications-default');
	let items = [];

	const add = (id, message, { type = 'info', href = '#', tooltip = '', dismissible = false } = {}) => {
		if (!targetList || document.getElementById(getNoticeId(id))) return;

		const li = document.createElement('li');
		li.id = getNoticeId(id);
		li.className = `adpresso-adminbar-notice adpresso-notice-${type}`;

		const a = document.createElement('a');
		a.className = 'ab-item';
		a.setAttribute('role', 'menuitem');
		a.setAttribute('target', '_blank');
		a.setAttribute('title', tooltip || message);
		a.href = href;
		a.innerText = message;

		li.appendChild(a);
		targetList.appendChild(li);

		items.push(id);
	};

	const getNoticeId = (id) => `wp-admin-bar-adpresso-notice-${id}`;

	const remove = (id) => {
		const el = document.getElementById(getNoticeId(id));
		if (el) {
			el.remove();
			items = items.filter(item => item !== id);
		}
	};

	return {
		add,
		remove,
		getAll: () => [...items],
	};
})();

window.adpresso.checkAdblocker( (isBlocked) => {
	if (isBlocked) {
		window.adpresso.notifications.add('adblock-detected', '⚠️ Adblocker detected. Ads could be blocked.', {
			type: 'warning',
			href: '#',
			tooltip: 'Adblocker is blocking elements or scripts on this page. This may prevent ads from displaying correctly.',
		});
	}
});

