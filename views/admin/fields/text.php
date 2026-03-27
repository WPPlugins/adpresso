<?php
/**
 * Text field template.
 *
 * @var string $id
 * @var string $name
 * @var string $label
 * @var string $placeholder
 * @var string $value
 * @var string $desc
 * @var string $required
 * @var string $disabled
 */
if ( ! defined( 'ABSPATH' ) ) exit;
?>
<label for="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></label>
<input type="text" class="adpresso-input regular-text" id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr( $value ) ?>" placeholder="<?php echo esc_attr($placeholder); ?>"  <?php echo $disabled ? 'disabled' : ''; ?> <?php echo $required ? 'required' : ''; ?>>
<?php if ( $desc ) : ?>
	<p class="description"><?php echo esc_html($desc); ?></p>
<?php endif; ?>
