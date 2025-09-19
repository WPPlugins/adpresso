<?php
/**
 * Textarea field template.
 *
 * @var string $id
 * @var string $name
 * @var string $label
 * @var string $placeholder
 * @var string $value
 * @var string $desc
 * @var string $rows
 * @var string $columns
 */
if ( ! defined( 'ABSPATH' ) ) exit;
?>
<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html($label); ?></label>
<textarea id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>" placeholder="<?php echo esc_attr($placeholder); ?>" rows="<?php echo esc_attr($rows); ?>" cols="<?php echo esc_attr($columns); ?>"><?php echo esc_textarea( $value ); ?></textarea>
<?php if ( $desc ) : ?>
	<p class="description"><?php echo esc_html($desc); ?></p>
<?php endif; ?>
