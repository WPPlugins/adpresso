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
 * @var bool   $disabled
 * @var bool   $premium
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="adpresso-label-wrapper">
	<label for="<?php echo esc_attr( $id ); ?>" class="<?php echo $premium ? 'is-premium' : ''; ?>"><?php echo esc_html( $label ); ?></label>
	<?php if ( $premium ): ?>
		<?php require __DIR__ . '/../premium_label.php'; ?>
	<?php endif; ?>
</div>
<textarea class="adpresso-input <?php echo $premium ? 'is-premium' : ''; ?>" id="<?php echo esc_attr( $id ); ?>" <?php echo ! empty( $desc ) ? 'aria-describedby="' . esc_attr( $id ) . '-desc"' : ''; ?> name="<?php echo esc_attr( $name ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>" rows="<?php echo esc_attr( $rows ); ?>" cols="<?php echo esc_attr( $columns ); ?>" <?php echo $disabled ? 'disabled' : ''; ?>><?php echo esc_textarea( $value ); ?></textarea>
<?php if ( $desc ) : ?>
	<p id="<?php echo esc_attr( $id ); ?>-desc" class="description"><?php echo esc_html( $desc ); ?></p>
<?php endif; ?>
