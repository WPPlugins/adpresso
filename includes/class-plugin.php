<?php

namespace AdPresso;

use AdPresso\Admin\Admin_Menu;
use AdPresso\Admin\AdminNotices;
use AdPresso\Admin\Ajax\GlobalSearchHandler;
use AdPresso\Admin\Ajax\Html5UploadHandler;
use AdPresso\Admin\Ajax\UserRoleConditionAjaxHandler;
use AdPresso\Admin\MediaIntegration;
use AdPresso\Admin\Metabox_Ad;
use AdPresso\Admin\Metabox_Group;
use AdPresso\Admin\Metabox_Placement;
use AdPresso\Admin\Screens\SettingsPage;
use AdPresso\Admin\Settings\Tabs\FallbackTab;
use AdPresso\Admin\Settings\Tabs\GeneralTab;
use AdPresso\Ads\AdRepository;
use AdPresso\Ads\AdTypeRegistry;
use AdPresso\Ads\Types\Dummy;
use AdPresso\Ads\Types\Html;
use AdPresso\Ads\Types\Html5;
use AdPresso\Ads\Types\Image;
use AdPresso\Conditions\Author_Condition;
use AdPresso\Conditions\BrowserLanguageCondition;
use AdPresso\Conditions\Condition_Registry;
use AdPresso\Conditions\Content_Age_Condition;
use AdPresso\Conditions\DeviceCondition;
use AdPresso\Conditions\GeneralPageTypeCondition;
use AdPresso\Conditions\PageTemplateCondition;
use AdPresso\Conditions\ParentPageCondition;
use AdPresso\Conditions\Post_Condition;
use AdPresso\Conditions\Post_Type_Condition;
use AdPresso\Core\Assets;
use AdPresso\Core\Blocks\AdInserterBlock;
use AdPresso\Core\Rest\AdController;
use AdPresso\Core\Rest\AssignmentController;
use AdPresso\Core\Rest\BulkActionsController;
use AdPresso\Core\Rest\FilterOptionsController;
use AdPresso\Core\Rest\GeneralController;
use AdPresso\Core\Rest\GroupController;
use AdPresso\Core\Rest\PlacementController;
use AdPresso\Core\Tools\ImportExportManager;
use AdPresso\Fields\AdFieldRegistry;
use AdPresso\Fields\AdFieldsHandler;
use AdPresso\Fields\GroupFieldRegistry;
use AdPresso\Fields\PlacementFieldRegistry;
use AdPresso\Fields\PlacementFieldsHandler;
use AdPresso\Frontend\Adminbar_Handler;
use AdPresso\Frontend\FrontendHooks;
use AdPresso\Frontend\Injector;
use AdPresso\Groups\GroupRepository;
use AdPresso\Groups\GroupTypeRegistry;
use AdPresso\Groups\Registrar;
use AdPresso\Groups\Types\DefaultGroup;
use AdPresso\Infrastructure\Settings;
use AdPresso\Install\Installer;
use AdPresso\Modules\AdblockerCounter\AdblockerTab;
use AdPresso\Modules\ModuleManager;
use AdPresso\Notifications\Conditionals_Debug;
use AdPresso\Notifications\Environments_Debug;
use AdPresso\Notifications\NotificationManager;
use AdPresso\Placements\PlacementRepository;
use AdPresso\Placements\PlacementTypeRegistry;
use AdPresso\Placements\Types\AfterContent;
use AdPresso\Placements\Types\BeforeContent;
use AdPresso\Placements\Types\Content;
use AdPresso\Placements\Types\Footer;
use AdPresso\Placements\Types\Header;
use AdPresso\Placements\Types\Manual;
use Exception;
use ReflectionClass;
use ReflectionException;

defined( 'ABSPATH' ) || exit;

/**
 * Main starter point of plugin.
 */
class Plugin {

	public array $globals = [];

	public array $context = [];

	private static ?Plugin $instance = null;

	/**
	 * @return Plugin
	 */
	public static function get(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->setup();
		}

		return self::$instance;
	}

	/**
	 * @return void
	 */
	private function setup(): void {
		$this->define_constants();
	}

	/**
	 * Initial boot method to load all integrations.
	 *
	 * @return void
	 * @throws Exception
	 */
	public function boot(): void {
		if ( ! did_action( 'init' ) ) {
			add_action( 'init', [ $this, 'load_integrations' ] );
		} else {
			$this->load_integrations();
		}
	}

	/**
	 * Start loading all integrations.
	 *
	 * @return void
	 * @throws Exception
	 */
	public function load_integrations(): void {

		require_once ADPRESSO_ABSPATH . 'includes/functions/capabilities.php';

		$this->load_textdomain();
		add_action( 'wp', [ $this, 'gather_context' ], 0 );
		$this->load_repositories();
		$this->register_entities();

		// Load Module Manager first to guarantee that we can use all the hooks and filters.
		require_once ADPRESSO_ABSPATH . 'modules/loader.php';
		$this->hook( ModuleManager::class );
		require_once ADPRESSO_ABSPATH . 'includes/functions/placement.php';
		require_once ADPRESSO_ABSPATH . 'includes/functions/ad.php';
		require_once ADPRESSO_ABSPATH . 'includes/functions/group.php';

		if ( is_admin() ) {
			$this->load_admin_integration();
		} else {
			$this->load_frontend_integrations();
		}
		ModuleManager::register_all_ui();
		$this->hook( AdInserterBlock::class );

		$this->load_rest_controllers();

		$this->hook( UserRoleConditionAjaxHandler::class );
		// Register Settings
		$settings_page = SettingsPage::get();
		$settings_page->register_tab( new GeneralTab() );
		$settings_page->register_tab( new FallbackTab() );
		$settings_page->register_tab( new AdblockerTab() );
		$this->register_conditions();
		$this->register_entity_types();

		// Frontend rendering logic
		$this->hook( Injector::class, true );
		$this->hook( Assets::class, true );

		do_action( 'adpresso_load_integrations' );
	}

	/**
	 * Load all integrations that are needed in admin context.
	 *
	 * @return void
	 * @throws ReflectionException
	 */
	protected function load_admin_integration(): void {
		// Admin functionality
		$this->hook( Admin_Menu::class, true );
		$this->hook( Metabox_Placement::class );
		$this->hook( Metabox_Group::class );
		$this->hook( Metabox_Ad::class );
		$this->hook( PlacementFieldsHandler::class );
		$this->hook( AdFieldsHandler::class );
		$this->hook( Html5UploadHandler::class );
		$this->hook( MediaIntegration::class );
		$this->hook( ImportExportManager::class, true );
		$this->hook( AdminNotices::class );
		$this->hook( NotificationManager::class );

		add_action( 'admin_footer', function() {
			require_once ADPRESSO_ABSPATH . 'views/admin/modal.php';
		} );
	}

	/**
	 * Load all integrations that are needed in frontend context.
	 *
	 * @return void
	 * @throws ReflectionException
	 */
	protected function load_frontend_integrations(): void {
		$this->hook( Runtime::class );
		$disable_admin_notifications = ! empty( Settings::get_setting( 'disable_admin_notifications', false ) );
		if ( ! $disable_admin_notifications ) {
			$this->hook( Adminbar_Handler::class );
			$this->hook( Conditionals_Debug::class );
			$this->hook( Environments_Debug::class );
		}
		$this->hook( FrontendHooks::class );
	}

	/**
	 * Load the text domain.
	 *
	 * @return void
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain(
			'adpresso',
			false,
			dirname( ADPRESSO_PLUGIN_BASENAME ) . '/languages/'
		);
	}

	/**
	 * Register all conditions.
	 *
	 * @return void
	 * @throws Exception
	 */
	protected function register_conditions(): void {
		$registry = Condition_Registry::get();

		$registry->register_condition( new Author_Condition() );
		$registry->register_condition( new BrowserLanguageCondition() );
		$registry->register_condition( new Content_Age_Condition() );
		$registry->register_condition( new Post_Condition() );
		$registry->register_condition( new GeneralPageTypeCondition() );
		$registry->register_condition( new Post_Type_Condition() );
		$registry->register_condition( new ParentPageCondition() );
		$registry->register_condition( new PageTemplateCondition() );

		$registry->register_condition( new DeviceCondition() );
		do_action( 'adpresso_register_conditions', $registry );
	}

	/**
	 * @return void
	 * @throws ReflectionException
	 */
	protected function register_entities(): void {
		// Entity & CPT setup
		$this->hook( \AdPresso\Placements\Registrar::class );
		$this->hook( \AdPresso\Ads\Registrar::class );
		$this->hook( Registrar::class );
		do_action( 'adpresso_register_entities' );
	}

	/**
	 * @return void
	 */
	protected function register_entity_types(): void {
		$placement_type_registry = PlacementTypeRegistry::get();
		$ad_type_registry        = AdTypeRegistry::get();
		$group_type_registry     = GroupTypeRegistry::get();

		$placement_type_registry->register( new Content() );
		$placement_type_registry->register( new Header() );
		$placement_type_registry->register( new Footer() );
		$placement_type_registry->register( new BeforeContent() );
		$placement_type_registry->register( new AfterContent() );
		$placement_type_registry->register( new Manual() );

		$ad_type_registry->register( new Dummy() );
		$ad_type_registry->register( new Html() );
		$ad_type_registry->register( new Image() );
		$ad_type_registry->register( new Html5() );
		$group_type_registry->register( new DefaultGroup() );

		AdFieldRegistry::get();
		PlacementFieldRegistry::get();
		GroupFieldRegistry::get();

		do_action( 'adpresso_placement_types_registered', $placement_type_registry );
		do_action( 'adpresso_ad_types_registered', $ad_type_registry );
		do_action( 'adpresso_group_types_registered', $group_type_registry );
	}

	/**
	 * Load all repositories that are needed and save them persistent in the globals array.
	 *
	 * @return void
	 * @throws ReflectionException
	 */
	public function load_repositories(): void {
		$this->hook( PlacementRepository::class, true );
		$this->hook( AdRepository::class, true );
		$this->hook( GroupRepository::class, true );
		do_action( 'adpresso_load_repositories' );
	}

	/**
	 * Load all REST controllers that are needed.
	 *
	 * @return void
	 * @throws ReflectionException
	 */
	public function load_rest_controllers(): void {

		$this->hook( PlacementController::class );
		$this->hook( AdController::class );
		$this->hook( GroupController::class );
		$this->hook( AssignmentController::class );
		$this->hook( FilterOptionsController::class );
		$this->hook( BulkActionsController::class );
		$this->hook( GeneralController::class );
		$this->hook( GlobalSearchHandler::class );
		do_action( 'adpresso_load_rest_controllers' );
	}

	/**
	 * @param string $class_name
	 * @param bool   $persistent
	 *
	 * @return void
	 * @throws ReflectionException
	 */
	private function hook( string $class_name, bool $persistent = false ): void {
		if ( ! class_exists( $class_name ) ) {
			return;
		}
		$container = new ReflectionClass( $class_name );
		$instance  = $container->newInstanceArgs();

		if ( method_exists( $instance, 'hooks' ) ) {
			$instance->hooks();
		}

		if ( $persistent ) {
			$this->globals[ $class_name ] = $instance;
		}
	}

	/**
	 * Method to define a constant if it is not already defined.
	 *
	 * @param string      $name
	 * @param string|bool $value
	 *
	 * @return void
	 */
	private function define( string $name, string|bool $value ): void {
		if ( ! defined( $name ) ) {
			define( $name, $value );
		}
	}

	/**
	 * Define all necessary constants for the plugin.
	 *
	 * @return void
	 */
	private function define_constants(): void {
		$this->define( 'ADPRESSO_ABSPATH', dirname( ADPRESSO_FILE ) . '/' );
		$this->define( 'ADPRESSO_PLUGIN_BASENAME', plugin_basename( ADPRESSO_FILE ) );
		$this->define( 'ADPRESSO_BASE_URL', plugin_dir_url( ADPRESSO_FILE ) );
	}

	/**
	 * Gather internal context information for the current request.
	 * Can be used for tests.
	 *
	 * @return void
	 */
	public function gather_context(): void {
		global $wp_query;

		if ( is_admin() ) {
			return;
		}

		$queried = get_queried_object();

		if ( is_singular() ) {
			$post_type = $queried->post_type ?? null;
		} elseif ( is_post_type_archive() ) {
			$post_type = get_query_var( 'post_type' );
			if ( is_array( $post_type ) ) {
				$post_type = reset( $post_type ) ?: null;
			}
		} else {
			$post_type = null;
		}

		$this->context = [
			'is_singular'          => is_singular(),
			'is_page'              => is_page(),
			'is_post'              => is_singular( 'post' ),
			'is_single'            => is_single(),
			'is_home'              => is_home(),
			'is_front_page'        => is_front_page(),
			'is_archive'           => is_archive(),
			'is_attachment'        => is_attachment(),
			'is_post_type_archive' => is_post_type_archive(),
			'is_category'          => is_category(),
			'is_tag'               => is_tag(),
			'is_tax'               => is_tax(),
			'is_author'            => is_author(),
			'is_search'            => is_search(),
			'is_404'               => is_404(),
			'post_type'            => $post_type,
			'queried_object_id'    => $wp_query->queried_object_id ?? null,
			'queried_object'       => $wp_query->queried_object ?? null,
			'current_time_gmt'     => current_time( 'mysql', true ),
		];
	}
}
