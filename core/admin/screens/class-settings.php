<?php

namespace AdPresso\Admin\Screens;

use AdPresso\Admin\Settings\Tabs\GeneralTab;
use AdPresso\Constants;
use AdPresso\Fields\FieldRenderer;
use AdPresso\Infrastructure\Params;
use AdPresso\Infrastructure\Settings;
use AdPresso\Settings\SettingsTabInterface;

/**
 * Settings Screen.
 */
class SettingsPage extends Screen {

	private static ?self $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return self
	 */
	public static function get(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Register hooks for the settings screen.
	 */
	public function hooks(): void {
		add_action( 'admin_init', [ $this, 'register_settings' ] );
	}

	/**
	 * Get screen unique ID.
	 * TODO: Rename ID to 'adpresso_settings'
	 */
	public function get_id(): string {
		return 'adpresso';
	}

	/**
	 * Tab menu ordering.
	 */
	public function get_order(): int {
		return 0;
	}

	/**
	 * Register screen in the WordPress admin area.
	 */
	public function register_screen(): void {
		add_submenu_page(
			Constants::ADPRESSO_SLUG,
			__( 'AdPresso Settings', 'adpresso' ),
			__( 'Settings', 'adpresso' ),
			'manage_options',
//			$this->get_id(),
			Constants::ADPRESSO_SLUG,
			[ $this, 'render' ]
		);
	}

	/**
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( 'You do not have permission to access this page.', 'adpresso' ), 403 );
		}
		$tabs = $this->get_tabs();
		usort( $tabs, function( $a, $b ) {
			return $b->get_order() <=> $a->get_order();
		} );
		if ( empty( $tabs ) ) {
			echo '<div class="wrap"><h1>' . esc_html__( 'AdPresso Settings', 'adpresso' ) . '</h1><p>' . esc_html__( 'No settings tabs have been registered.', 'adpresso' ) . '</p></div>';
			return;
		}
		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'AdPresso Settings', 'adpresso' ) . '</h1>';

		$current_tab_id = Params::get()->getKey( 'tab', 'general' );
		$current_tab    = $this->get_tab( $current_tab_id );
		$has_form       = $current_tab->has_form();

		// Fallback if no tab is specified in the URL.
		if ( is_null( $current_tab ) ) {
			$current_tab_id = array_key_first( $tabs );
			$current_tab    = $this->get_tab( $current_tab_id );
		}

		?>
		<div class="wrap adpresso-settings-wrap">
			<nav class="nav-tab-wrapper adpresso-nav-tab-wrapper">
				<?php foreach ( $tabs as $tab ): ?>
					<?php
					$is_active = ( $tab->get_id() === $current_tab_id ) ? ' nav-tab-active' : '';
					$url       = admin_url( 'admin.php?page=' . $this->get_id() . '&tab=' . $tab->get_id() );
					?>
					<a href="<?php echo esc_url( $url ); ?>" class="nav-tab<?php echo esc_attr( $is_active ); ?>">
						<?php echo esc_html( $tab->get_title() ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<div class="adpresso-tab-content">
				<?php // The render method of the tab returns the form and displays the fields.  ?>
				<?php if ( $current_tab && method_exists( $current_tab, 'render' ) ) {
					$current_tab->render( $has_form );
				} ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Register a tab.
	 *
	 * @param SettingsTabInterface $tab
	 *
	 * @return void
	 */
	public function register_tab( SettingsTabInterface $tab ): void {
		$this->tabs[ $tab->get_id() ] = $tab;

		Settings::get_instance()->register_options_from_tab( $tab->get_id(), $tab->get_options() );
	}

	/**
	 * Get all registered tabs.
	 *
	 * @return array
	 */
	public function get_tabs(): array {
		return apply_filters( 'adpresso_settings_tabs', $this->tabs );
	}

	/**
	 * Get a specific tab by its ID.
	 *
	 * @param string $id
	 *
	 * @return SettingsTabInterface|null
	 */
	public function get_tab( string $id ): ?SettingsTabInterface {
		return $this->get_tabs()[ $id ] ?? null;
	}

	/**
	 * Register sections and options for all tabs.
	 *
	 * @return void
	 */
	public function register_settings(): void {
		$tabs = $this->get_tabs();
		usort( $tabs, function( $a, $b ) {
			return $b->get_order() <=> $a->get_order();
		} );
		foreach ( $tabs as $tab ) {
			if ( method_exists( $tab, 'register_settings' ) ) {
				$tab->register_settings();
			}

			$tab_id       = $tab->get_id();
			$option_group = 'adpresso_settings_' . $tab_id;

			register_setting( $option_group, $option_group, [ 'sanitize_callback' => [ $tab, 'sanitize_settings' ] ] );

			foreach ( $tab->get_sections() as $section_id => $section ) {
				add_settings_section(
					$section_id,
					null,
					[ $this, 'render_section_header' ],
					$option_group,
					[
						'section' => $section_id,
						'tab_id'  => $tab_id,
						'args'    => $section,
					]
				);
			}

			foreach ( $tab->get_options() as $key => $option ) {
				add_settings_field(
					$key,
					$option['label'],
					[ $this, 'render_settings_field' ],
					$option_group,
					$option['section'],
					[
						'key'           => $key,
						'tab_id'        => $tab_id,
						'option_config' => $option,
					]
				);
			}
		}
	}

	/**
	 *  Callback for add_settings_section.
	 *  Displays the section header and description.
	 *  Adds data attributes for the accordion logic.
	 *
	 * @param array $args
	 *
	 * @return void
	 */
	public function render_section_header( array $args ): void {
		$section_id    = $args['id'];
		$section       = $args['args'] ?? [];
		$title         = $section['title'] ?? '';
		$description   = $section['description'] ?? '';
		$controlled_by = $section['controlled_by'] ?? '';

		$classes    = [ 'adpresso-section-title' ];
		$attributes = '';
		if ( ! empty( $controlled_by ) ) {
			$attributes .= ' data-controlled-by="' . esc_attr( $controlled_by ) . '"';
			$attributes .= ' data-controls-content="section-' . esc_attr( $section_id ) . '-content"';
			$attributes .= ' class="adpresso-accordion-trigger"';
			$classes[]  = 'adpresso-accordion-trigger';
		}

		if ( ! empty( $title ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attributes are predefined and has been escaped before.
			echo '<h2 ' . $attributes . ' class="' . esc_attr( implode( ' ', $classes ) ) . '">' . esc_html( $title ) . '</h2>';
		}
		if ( ! empty( $description ) ) {
			echo '<p class="description">' . wp_kses_post( $description ) . '</p>';
		}

		// Important for JS: The section ID is used to identify the section in the accordion logic.
		// WordPress generates a <table> for the settings fields.
		// We provide a marker for the JS to find the start of the content.
		echo '<div class="adpresso-accordion-content-marker" data-section-id="' . esc_attr( $section_id ) . '" style="display:none;"></div>';
	}

	/**
	 * Renders a settings field on the settings page.
	 *
	 * @param array $args
	 *
	 * @return void
	 */
	public function render_settings_field( array $args ): void {
		$key           = $args['key'];
		$tab_id        = $args['tab_id'];
		$option_config = $args['option_config'];
		$option_name   = Constants::META_PREFIX . 'settings_' . $tab_id;
		$value         = Settings::get_setting( $key, $option_config['default'] ?? null );

		// check if enabled/disabled
		$is_disabled = false;
		if ( ! empty( $option_config['section'] ) ) {
			$section_config = $this->get_tab( $tab_id )?->get_sections()[ $option_config['section'] ] ?? null;

			if ( ! empty( $section_config['controlled_by'] ) ) {
				$master_value = $all_current_tab_values[ $section_config['controlled_by'] ] ?? null;
				$is_disabled  = empty( $master_value );
			}
		}

		$render_args          = $option_config;
		$render_args['name']  = $option_name . '[' . $key . ']';
		$render_args['id']    = $key;
		$render_args['value'] = $value;
		// TODO: There is some kind of bug in the disabled state handling. E.g. it's always true for ad_label.
		$render_args['disabled'] = false; // $is_disabled;

		FieldRenderer::render( $render_args );
	}
}
