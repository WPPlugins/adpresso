<?php
/**
 * URL field template: the text field with type="url".
 *
 * @var string $id
 * @var string $name
 * @var string $label
 * @var string $placeholder
 * @var string $value
 * @var string $desc
 * @var string $required
 * @var string $disabled
 * @var bool   $premium
 * @var bool   $section_premium
 */
if ( ! defined( 'ABSPATH' ) ) exit;
?>
<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
<?php if ( $premium && ! $section_premium ) : ?>
	<?php require __DIR__ . '/../premium_label.php'; ?>
<?php endif; ?>
<input type="url" class="adpresso-input regular-text" id="<?php echo esc_attr( $id ); ?>" <?php echo ! empty( $desc ) ? 'aria-describedby="' . esc_attr( $id ) . '-desc"' : ''; ?> name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>" <?php echo $disabled ? 'disabled' : ''; ?> <?php echo $required ? 'required' : ''; ?>>
<?php if ( ! empty( $desc ) ) : ?>
	<p id="<?php echo esc_attr( $id ); ?>-desc" class="description"><?php echo esc_html( $desc ); ?></p>
<?php endif; ?>
