<?php
/**
 * Number field template.
 *
 * @var string $id
 * @var string $name
 * @var string $label
 * @var string $placeholder
 * @var string $value
 * @var string $desc
 * @var int    $min
 * @var int    $max
 * @var string $suffix
 */
if ( ! defined( 'ABSPATH' ) ) exit;
?>
<label for="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></label>
<input type="number" min="<?php echo esc_attr($min); ?>" max="<?php echo esc_attr($max); ?>" id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr( $value ) ?>" placeholder="<?php echo esc_attr($placeholder); ?>" class="adpresso-input regular-text"><?php echo esc_html($suffix); ?>
<?php if ( $desc ) : ?>
	<p class="description"><?php echo esc_html($desc); ?></p>
<?php endif; ?>
