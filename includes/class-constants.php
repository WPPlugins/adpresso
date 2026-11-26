<?php
/**
 * Constants for the AdPresso plugin.
 */

namespace AdPresso;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Constants.
 */
class Constants {
	/**
	 * Rest API base.
	 *
	 * @var string
	 */
	public const REST_BASE = 'adpresso/v1';

	/**
	 * Prefix of frontend selectors (id, class) that can be changed in the settings.
	 *
	 * @var string
	 */
	public const DEFAULT_FRONTEND_PREFIX = 'wpap';


	/**
	 * The ad post type slug.
	 *
	 * @var string
	 */
	public const POST_TYPE_AD = 'adpresso_ad';

	/**
	 * The placement post type slug.
	 *
	 * @var string
	 */
	public const POST_TYPE_PLACEMENT = 'adpresso_placement';

	/**
	 * The group post type slug.
	 *
	 * @var string
	 */
	public const POST_TYPE_GROUP = 'adpresso_group';

	/**
	 * Prefix for meta data.
	 */
	public const META_PREFIX = 'adpresso_';

	/**
	 * Prefix for WordPress options.
	 */
	public const OPTION_PREFIX = 'adpresso_';

	/**
	 * The general AdPresso plugin slug.
	 */
	public const ADPRESSO_SLUG = 'adpresso';

	/**
	 * Menu slug of the settings page (the main slug is the dashboard).
	 */
	public const SETTINGS_SLUG = 'adpresso-settings';

	/**
	 * The slug for the HTML5 ad type file system directory.
	 */
	public const HTML5_DIR = 'adpresso-html5';

	/**
	 * Ad post expired status
	 *
	 * @var string
	 */
	public const AD_STATUS_EXPIRED = 'adpresso_expired';

	/**
	 * Ad post expiring status
	 *
	 * @var string
	 */
	public const AD_STATUS_EXPIRING = 'adpresso_expiring';

	/**
	 * Link basis for cloaked links
	 */
	public const LINK_MASKING_LINKBASE = 'go';

	/**
	 * Docs page explaining why DOMContentLoaded/window.onload listeners inside
	 * a custom-code field (Ad Content, Custom Ad Code, Placement Custom Code) may never fire
	 *
	 * TODO: Replace constant directly with the URL.
	 */
	public const DOCS_URL_SCRIPT_LIFECYCLE = 'https://wpadpresso.com/docs/?utm_source=plugin-backend&utm_medium=manual-link&utm_campaign=script-lifecycle&utm_content=modal';
}
