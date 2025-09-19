<?php
/**
 * Admin Menu Manager
 *
 * @package AdPresso
 */

namespace AdPresso\Admin;

use AdPresso\Admin\ListTables\Ad_List_Table;
use AdPresso\Admin\ListTables\Group_List_Table;
use AdPresso\Admin\ListTables\Placement_List_Table;
use AdPresso\Admin\Screens\Ads;
use AdPresso\Admin\Screens\Groups;
use AdPresso\Admin\Screens\ListTableViewScreen;
use AdPresso\Admin\Screens\Screen;
use AdPresso\Admin\Screens\SettingsPage;
use AdPresso\Admin\Screens\Dashboard;
use AdPresso\Admin\Screens\Placements;
use AdPresso\Admin\Screens\Tools;
use AdPresso\Constants;

defined( 'ABSPATH' ) || exit;

/**
 * The Admin Menu class is responsible for managing the admin menu screens in the AdPresso plugin.
 */
class Admin_Menu {

	/**
	 * Registered screens.
	 *
	 * @var array<string, Screen>
	 */
	private array $screens = [];

	/**
	 * Init hooks.
	 */
	public function hooks(): void {
		add_action( 'admin_menu', [ $this, 'register_screens' ], 999 );
		add_action( 'current_screen', function( $screen ) {
			if ( 'edit-' . Constants::POST_TYPE_AD === $screen->id ) {
				( new Ad_List_Table() )->hooks();
			}
			if ( 'edit-' . Constants::POST_TYPE_PLACEMENT === $screen->id ) {
				( new Placement_List_Table() )->hooks();
			}
			if ( 'edit-' . Constants::POST_TYPE_GROUP === $screen->id ) {
				( new Group_List_Table() )->hooks();
			}
		} );
		add_action( 'parent_file', [ $this, 'highlight_menu' ] );

		add_action( 'submenu_file', [ $this, 'highlight_menu' ] );
	}

	/**
	 * Highlights the 'AdPresso' menu item in the menu when an entity edit page is open
	 *
	 * @param $file
	 *
	 * @return string|null
	 */
	public function highlight_menu( $file ): ?string {
		global $post_type, $submenu_file;

		if ( in_array( $post_type, [ Constants::POST_TYPE_AD, Constants::POST_TYPE_PLACEMENT, Constants::POST_TYPE_GROUP ], true ) ) {
			if ( current_filter() === 'parent_file' ) {
				return Constants::ADPRESSO_SLUG;
			}

			if ( current_filter() === 'submenu_file' ) {
				$submenu_file = 'edit.php?post_type=' . $post_type;
				return $submenu_file;
			}
		}

		return $file;
	}

	/**
	 * Returns all registered screens.
	 *
	 * @return Screen[]
	 */
	public function get_screens(): array {
		return $this->screens;
	}

	/**
	 * Register all default screens.
	 *
	 * @return void
	 */
	public function register_screens(): void {
		$this->add_screen( new Dashboard() );
		$this->add_screen( new Placements() );
		$this->add_screen( new Ads() );
		$this->add_screen( new Groups() );
//		$this->add_screen( new ListTableViewScreen() );
		$this->add_screen( new Tools() );
		$this->add_screen( SettingsPage::get() );

		// Allow 3rd-party extensions to register their own screens.
		do_action( 'adpresso-admin-menu-init', $this );

		// Sort by order.
		uasort( $this->screens, fn( $a, $b ) => $a->get_order() <=> $b->get_order() );

		foreach ( $this->screens as $screen ) {
			$screen->register_screen();
			$screen->hooks();
		}
	}

	/**
	 * Add a screen.
	 *
	 * @param Screen $screen
	 *
	 * @return void
	 */
	public function add_screen( Screens\Screen $screen ): void {
		$this->screens[ $screen->get_id() ] = $screen;
	}
}
