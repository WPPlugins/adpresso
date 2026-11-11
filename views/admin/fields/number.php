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
 * @var string $step
 * @var string $suffix
 * @var bool   $disabled
 * @var bool   $premium
 * @var bool   $section_premium
 */
if ( ! defined( 'ABSPATH' ) ) exit;
// A stored 0 below the minimum means "not set": the field stays empty and shows its placeholder.
?>
<label for="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></label>
<?php if ( $premium && ! $section_premium ): ?>
	<?php require __DIR__ . '/../premium_label.php'; ?>
<?php endif; ?>
<input
	type="number"
	min="<?php echo esc_attr( $min ); ?>"
	<?php echo $max > 0 ? 'max="' . esc_attr( $max ) . '"' : ''; ?>
	<?php echo '' !== $step ? 'step="' . esc_attr( $step ) . '"' : ''; ?>
	id="<?php echo esc_attr( $id ); ?>"
	<?php echo ! empty( $desc ) ? 'aria-describedby="' . esc_attr( $id ) . '-desc"' : ''; ?>
	name="<?php echo esc_attr( $name ); ?>"
	value="<?php echo esc_attr( $min > 0 && 0 === (int) $value ? '' : $value ); ?>"
	placeholder="<?php echo esc_attr( $placeholder ); ?>"
	class="adpresso-input regular-text"
	<?php echo $disabled ? 'disabled' : ''; ?>
><?php echo esc_html( $suffix ); ?>
<?php if ( $desc ) : ?>
	<p id="<?php echo esc_attr( $id ); ?>-desc" class="description"><?php echo esc_html($desc); ?></p>
<?php endif; ?>
