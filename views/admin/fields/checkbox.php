<?php
/**
 * Checkbox field template.
 *
 * @var string $id
 * @var string $name
 * @var string $label
 * @var string $value
 * @var string $desc
 * @var int    $checked
 * @var bool   $disabled
 * @var bool   $premium
 */
if ( ! defined( 'ABSPATH' ) ) exit;
?>

<label for="<?php echo esc_attr($id) ?>">
	<?php echo esc_html($label); ?>
</label>
<input type="hidden" name="<?php echo esc_attr($name); ?>" value="0">
<input type="checkbox" id="<?php echo esc_attr($id); ?>" <?php echo ! empty( $desc ) ? 'aria-describedby="' . esc_attr( $id ) . '-desc"' : ''; ?> name="<?php echo esc_attr($name); ?>" value="1" <?php echo checked( $checked, true, false ); ?> <?php echo $disabled ? 'disabled' : ''; ?>/>
<?php echo $premium ? '<span class="adpresso-premium-label">' . esc_html__( 'Upgrade', 'adpresso' ) . '</span>' : ''; ?>
<?php if ( $desc ) : ?>
	<p id="<?php echo esc_attr( $id ); ?>-desc" class="description"><?php echo esc_html($desc); ?></p>
<?php endif; ?>
