<?php
/**
 * Heading template.
 *
 * @var string $html_class
 * @var string $html_id
 * @var string $label
 * @var string $desc
 */
if ( ! defined( 'ABSPATH' ) ) exit;
?>
<h2 id="<?php echo esc_attr($html_id); ?>" class="<?php echo esc_attr($html_class); ?>">
	<?php echo esc_html($label); ?>
</h2>
<?php if ( $desc ) : ?>
	<p class="description"><?php echo esc_html($desc); ?></p>
<?php endif; ?>
