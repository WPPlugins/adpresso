<?php
/**
 * Usage Modal for Manual Placements
 *
 * @var Placement $placement
 */
if ( ! defined( 'ABSPATH' ) ) exit;
use AdPresso\Entities\Placement;
?>

<div class="adpresso-modal-overlay adpresso-modal-hidden" id="modal-placement-usage-<?php echo esc_attr( $placement->get_id() ); ?>">
	<div class="adpresso-modal">
		<button class="adpresso-modal-close" data-modal-close>&times;</button>
		<h2><?php esc_html_e( 'Usage Instructions', 'adpresso' ); ?></h2>
		<p><strong>Shortcode:</strong></p>
		<code>[adpresso_placement id="<?php echo esc_attr( $placement->get_id() ); ?>"]</code>

		<p><strong>PHP Function:</strong></p>
		<code>&lt;?php if ( function_exists( 'the_ad_placement' ) ) { the_ad_placement( '<?php echo esc_html( $placement->get_id() ); ?>' ); } ?&gt;</code>
	</div>
</div>

