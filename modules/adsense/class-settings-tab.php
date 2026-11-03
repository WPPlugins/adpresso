<?php

namespace AdPresso\Modules\Adsense;

use AdPresso\Admin\Settings\Tabs\AbstractSettingsTab;
use AdPresso\Infrastructure\Params;
use AdPresso\Infrastructure\Util;
use AdPresso\Modules\AdsTxt\AdsTxtService;

defined( 'ABSPATH' ) || exit;

/**
 * Creates the settings tab for the AdSense module.
 */
class SettingsTab extends AbstractSettingsTab {

	public const CREATE_ENTITIES_AJAX_ACTION = 'adpresso_adsense_create_entities';

	private const AUTO_ADS_ID_KEYS = [ 'auto_ads_ad_id', 'auto_ads_placement_id' ];

	/**
	 * Constructor.
	 */
	public function __construct() {
		// Lazy: the tab is registered even while the module is inactive.
		add_action( 'wp_ajax_' . self::CREATE_ENTITIES_AJAX_ACTION, static fn() => AdSenseService::get()->create_entities() );
		add_action( 'admin_enqueue_scripts', function( $hook_suffix ) {
			$tab = Params::get()->getKey( 'tab' );
			if ( $tab !== 'adsense' ) {
				return;
			}

			$settings     = (array) get_option( 'adpresso_settings_adsense', [] );
			$ad_id        = (int) ( $settings['auto_ads_ad_id'] ?? 0 );
			$placement_id = (int) ( $settings['auto_ads_placement_id'] ?? 0 );

			$inline_js = "
             document.addEventListener( 'DOMContentLoaded', function () {
                const announce = function ( msg ) {
                	if ( window.wp && wp.a11y && wp.a11y.speak ) {
                		wp.a11y.speak( msg );
                	}
                };
                // Re-shows the success message after the reload below, so it isn't lost.
                try {
                	const saved = sessionStorage.getItem( 'adpresso_adsense_feedback' );
                	if ( saved ) {
                		sessionStorage.removeItem( 'adpresso_adsense_feedback' );
                		const target = document.getElementById( 'adpresso-create-entities-feedback' );
                		if ( target ) {
                			target.style.display = 'block';
                			target.style.color   = '#46b450';
                			target.textContent   = saved;
                		}
                		announce( saved );
                	}
                } catch ( e ) {}
                const button   = document.getElementById( 'adpresso-create-entities-btn' );
                if ( !button ) {
                	return;
                }

                const spinner  = document.getElementById( 'adpresso-create-entities-spinner' );
                const feedback = document.getElementById( 'adpresso-create-entities-feedback' );

                button.addEventListener( 'click', function () {
                   button.disabled        = true;
                   spinner.style.display  = 'inline-block';
                   feedback.style.display = 'block';
                   feedback.textContent   = '" . esc_js( __( 'Creating...', 'adpresso' ) ) . "';
                   feedback.style.color   = '';

                   const data = new URLSearchParams();
                   data.append( 'action', '" . esc_js( self::CREATE_ENTITIES_AJAX_ACTION ) . "' );
                   data.append( '_ajax_nonce', '" . esc_js( wp_create_nonce( self::CREATE_ENTITIES_AJAX_ACTION ) ) . "' );
                   data.append( 'ad_id', '" . $ad_id . "' );
                   data.append( 'placement_id', '" . $placement_id . "' );

                   fetch( ajaxurl, {
                      method: 'POST',
                      body:   data
                   } )
                      .then( response => response.json() )
                      .then( result => {
                         if ( result.success ) {
                            feedback.textContent = result.data.message;
                            feedback.style.color = '#46b450';
                            announce( result.data.message );
                            try { sessionStorage.setItem( 'adpresso_adsense_feedback', result.data.message ); } catch ( e ) {}
                            // Reload the page to show the new status.
                            setTimeout( () => window.location.reload(), 1500 );
                         } else {
                            feedback.textContent = '" . esc_js( __( 'Error:', 'adpresso' ) ) . " ' + result.data.message;
                            feedback.style.color = '#d63638';
                            announce( feedback.textContent );
                         }
                      } )
                      .catch( error => {
                         feedback.textContent = '" . esc_js( __( 'An unexpected error occurred.', 'adpresso' ) ) . "';
                         feedback.style.color = '#d63638';
                         announce( feedback.textContent );
                         console.error( 'Entities creation error:', error );
                      } )
                      .finally( () => {
                         button.disabled        = false;
                         spinner.style.display  = 'none';
                      } );
                } );
             } );
          ";

			wp_enqueue_script( 'wp-a11y' );
			wp_add_inline_script( 'adpresso-admin-main', $inline_js );
		} );
	}

	/**
	 * @return string
	 */
	public function get_id(): string {
		return 'adsense';
	}

	/**
	 * @return string
	 */
	public function get_title(): string {
		return __( 'AdSense', 'adpresso' );
	}

	/**
	 * Define the sections for this settings tab.
	 *
	 * @return string[] section_id => title
	 */
	public function get_sections(): array {
		return [
			'adsense_module_activation' => [
				'title' => __( 'AdSense Settings', 'adpresso' ),
			],
			'adsense_connect'           => [
				'title'          => __( 'Account Identity', 'adpresso' ),
				'controlled_by'  => 'enable_module_' . $this->get_id(),
				'initially_open' => true,
			],
			'adsense_auto_ads'          => [
				'title'          => __( 'AdSense Auto Ads', 'adpresso' ),
				'description'    => __( 'Connect your website to AdSense to enable Google Auto Ads and verify your domain.', 'adpresso' ),
				'controlled_by'  => 'enable_module_' . $this->get_id(),
				'initially_open' => true,
			],
		];
	}

	/**
	 * Define the options for this settings tab.
	 *
	 * @return array
	 */
	protected function define_options(): array {
		$options = [];
		// Need to get the settings here directly since the options aren't registered yet.
		$adsense_settings = (array) get_option( 'adpresso_settings_adsense', [] );
		$adstxt_settings  = (array) get_option( 'adpresso_settings_ads_txt', [] );
		$adstxt_src       = $adstxt_settings['ads_txt_source'] ?? 'virtual';
		$is_pub_id_found  = false;
		if ( $adstxt_src === 'physical' ) {
			$ads_txt_records = AdsTxtService::parse_physical_ads_txt();
			foreach ( $ads_txt_records as $record ) {
				if ( $record['domain'] === 'google.com' && $record['publisher_id'] === ( $adsense_settings['adsense_publisher_id'] ?? '' ) ) {
					$is_pub_id_found = true;
					break;
				}
			}
		}

		$options[ 'enable_module_' . $this->get_id() ] = [
			'type'          => 'toggle',
			'label'         => __( 'Enable AdSense Module', 'adpresso' ),
			'default'       => 0,
			'description'   => __( 'Access the full AdSense functionality, including Auto Ads management, website verification, and the automatic inclusion of the required ads.txt entry.', 'adpresso' ),
			'link'          => 'https://wpadpresso.com/docs/adsense-settings/?utm_source=plugin-backend&utm_medium=manual-link&utm_campaign=adsense&utm_content=settings-page',
			'sanitize_type' => 'uint',
			'highlighted'   => true,
			'section'       => 'adsense_module_activation',
		];
		if($adstxt_src === 'physical') {
			if ( $is_pub_id_found ) {
				$options['adsense_publisher_id_notification'] = [
					'type'    => 'html-content',
					'html'    => '<div class="adpresso-notification-box adpresso-success">' . __( 'Your AdSense Publisher ID is already part of your physical ads.txt.', 'adpresso' ) . '</div>',
					'section' => 'adsense_connect',
				];
			} else {
				$options['adsense_publisher_id_notification'] = [
					'type'    => 'html-content',
					'html'    => '<div class="adpresso-notification-box adpresso-error">' . __( '<strong>Attention:</strong>&nbsp;Your AdSense Publisher ID is not part of your physical ads.txt.', 'adpresso' ) . '</div>',
					'section' => 'adsense_connect',
				];
			}
		}

		$options['adsense_publisher_id'] = [
			'type'        => 'text',
			'label'       => __( 'Fill in your AdSense Publisher ID to enable ad delivery on this website.', 'adpresso' ),
			'description' => __( 'e.g. pub-123456789', 'adpresso' ),
			'section'     => 'adsense_connect',
			'default'     => '',
			'placeholder' => 'pub-123456789',
			'depends_on'  => [
				[
					'field_id' => 'enable_module_' . $this->get_id(),
					'operator' => 'is',
					'value'    => 1,
				],
			],
		];

		$options['auto_ads_status'] = [
			'type'       => 'html-content',
			'section'    => 'adsense_auto_ads',
			'label'      => __( 'Auto Ads status', 'adpresso' ),
			'html'       => function() use ( $adsense_settings ) {
				return $this->get_auto_ads_status_html( $adsense_settings );
			},
			'depends_on' => [
				[
					'field_id' => 'enable_module_' . $this->get_id(),
					'operator' => 'is',
					'value'    => 1,
				],
			],
		];

		$auto_ads_setup_ready = ! empty( $adsense_settings['auto_ads_placement_id'] ) && ! empty( $adsense_settings['auto_ads_ad_id'] );

		$options['adsense_enable_auto_ads'] = [
			'type'          => 'toggle',
			'label'         => __( 'Embed Auto Ads code', 'adpresso' ),
			'description'   => $auto_ads_setup_ready ? __( 'Insert the global AdSense code to verify your website and enable Auto Ads functionality.', 'adpresso' ) : __( 'Available after setup.', 'adpresso' ),
			'default'       => 0,
			'sanitize_type' => 'uint',
			'section'       => 'adsense_auto_ads',
			'disabled'      => ! $auto_ads_setup_ready,
			'depends_on'    => [
				[
					'field_id' => 'enable_module_' . $this->get_id(),
					'operator' => 'is',
					'value'    => 1,
				],
			],
		];

		// Managed by AdSenseService, never rendered (no section). Registered so get_setting() resolves them.
		foreach ( self::AUTO_ADS_ID_KEYS as $key ) {
			$options[ $key ] = [
				'type'          => 'html-content',
				'section'       => '',
				'sanitize_type' => 'id',
			];
		}

		return $options;
	}

	/**
	 * The form never posts the Auto Ads IDs (nor a usable Auto Ads toggle while it's disabled),
	 * so keep the stored ones unless they are written explicitly.
	 *
	 * @param mixed $options Submitted tab options.
	 *
	 * @return array
	 */
	public function sanitize_settings( $options ): array {
		$sanitized = parent::sanitize_settings( $options );
		$stored    = (array) get_option( 'adpresso_settings_adsense', [] );

		foreach ( self::AUTO_ADS_ID_KEYS as $key ) {
			if ( ! isset( $sanitized[ $key ] ) && isset( $stored[ $key ] ) ) {
				$sanitized[ $key ] = absint( $stored[ $key ] );
			}
		}

		// A disabled toggle only posts its hidden "0", so keep the stored value instead.
		// Writes that bring a ready setup along (Auto Ads entity creation) are taken as-is.
		$fields         = $this->get_options();
		$incoming_ready = ! empty( $sanitized['auto_ads_placement_id'] ) && ! empty( $sanitized['auto_ads_ad_id'] );
		if ( ! empty( $fields['adsense_enable_auto_ads']['disabled'] ) && ! $incoming_ready ) {
			unset( $sanitized['adsense_enable_auto_ads'] );
			if ( isset( $stored['adsense_enable_auto_ads'] ) ) {
				$sanitized['adsense_enable_auto_ads'] = absint( $stored['adsense_enable_auto_ads'] );
			}
		}

		return $sanitized;
	}

	/**
	 * Renders the button to create the Auto Ads entities automatically.
	 *
	 * @param array $old_values
	 *
	 * @return string
	 */
	public function render_create_entities_button( array $old_values ): string {
		$update      = false;
		$label       = __( 'Set up Auto Ads', 'adpresso' );
		$color_class = 'adpresso-color-primary';
		if ( $old_values['placement_id'] > 0 && $old_values['ad_id'] > 0 ) {
			$update      = true;
			$label       = __( 'Regenerate ad and placement', 'adpresso' );
			$color_class = 'adpresso-color-accent';
		}
		ob_start();
		?>
		<button type="button" class="adpresso-btn adpresso-btn-action <?php echo esc_attr( $color_class ); ?>" id="adpresso-create-entities-btn">
			<?php echo esc_html( $label ); ?>
		</button>
		<?php if ( $update ): ?>
			<p class="description"><?php echo esc_html__( 'You need to regenerate your AdSense ad and placement after updating your publisher ID.', 'adpresso' ); ?></p>
		<?php else: ?>
			<p class="description"><?php echo esc_html__( 'The setup creates one ad and one placement that inject the global Auto Ads code. Nothing will be created without your confirmation.', 'adpresso' ); ?></p>
		<?php endif; ?>
		<span class="spinner" id="adpresso-create-entities-spinner" style="float: none; display: none; vertical-align: middle;"></span>
		<p class="description" style="display: none;" id="adpresso-create-entities-feedback" role="status" aria-live="polite" aria-atomic="true"></p>
		<?php

		return ob_get_clean();
	}

	/**
	 * Generates the HTML for the Auto Ads status section.
	 *
	 * @param array $settings
	 *
	 * @return string
	 */
	private function get_auto_ads_status_html( array $settings ): string {
		$placement_id = $settings['auto_ads_placement_id'] ?? 0;
		$ad_id        = $settings['auto_ads_ad_id'] ?? 0;
		$setup_ready  = $placement_id > 0 && $ad_id > 0;
		$output       = '<div class="adpresso-auto-ads-status">';
		$placement    = adpresso_get_placement( $placement_id, false );
		$ad           = adpresso_get_ad( $ad_id, false );

		$output .= '<p>';
		if ( ! $setup_ready ) {
			$output .= '<span class="adpresso-hint">' . __( 'AdSense Auto Ads are not set up.', 'adpresso' ) . ' </span>';
		} elseif ( $placement && $placement->get_post()->post_status === 'publish' && $ad && $ad->get_post()->post_status === 'publish' ) {
			$output .= '<span class="adpresso-success-hint">' . __( 'AdSense Auto Ads are ready.', 'adpresso' ) . ' </span>' . __( 'The required ad and placement full functional and running. ', 'adpresso' );
		}
		$output .= '<a href="https://wpadpresso.com/docs/adsense-settings/" target="_blank">Learn more</a>';
		$output .= '</p>';

		$output .= '<div class="adpresso-auto-ads-entities">';
		$output .= $this->render_entity_card( $ad, $ad_id, __( 'No AdSense ad found', 'adpresso' ) );
		$output .= $this->render_entity_card( $placement, $placement_id, __( 'No AdSense placement found', 'adpresso' ) );
		$output .= '</div>';

		$output .= $this->render_create_entities_button( [ 'placement_id' => $placement_id, 'ad_id' => $ad_id ] );

		$output .= '</div>';

		return $output;
	}

	/**
	 * Renders an entity card.
	 *
	 * @param $entity
	 * @param $entity_id
	 * @param $empty_text
	 *
	 * @return bool|string
	 */
	private function render_entity_card( $entity, $entity_id, $empty_text ): bool|string {
		if ( ! $entity ) {
			return '<div class="adpresso-card is-disabled">' . esc_html( $empty_text ) . '</div>';
		}

		$title     = $entity->get_title();
		$type      = $entity->get_type_object()->get_title();
		$edit_link = Util::get_post_edit_url( (int) $entity_id );
		$image     = $entity->get_image();

		$status_obj  = get_post_status_object( $entity->get_post()->post_status );
		$card_notice = $status_obj ? $status_obj->label : '';

		ob_start();
		require ADPRESSO_ABSPATH . 'views/admin/entity-card.php';
		return ob_get_clean();
	}
}
