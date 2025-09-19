<?php
/**
 * Div field template.
 *
 * @var string $html_class
 * @var string $html_id
 * @var string $value
 */
if ( ! defined( 'ABSPATH' ) ) exit;
?>
<div id="<?php echo esc_attr($html_id); ?>" class="<?php echo esc_attr($html_class); ?>">
	<?php echo wp_kses_post( $value ); ?>
</div>
