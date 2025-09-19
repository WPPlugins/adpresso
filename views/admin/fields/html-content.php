<?php
/**
 * Simple HTML content output
 *
 * @var string $html
 */
if ( ! defined( 'ABSPATH' ) ) exit;
?>
<div>
	<?php echo wp_kses_post( $html ); ?>
</div>
