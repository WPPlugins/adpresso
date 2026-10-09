<?php
/**
 * URL field template.
 *
 * @var string $id
 * @var string $name
 * @var string $placeholder
 * @var string $value
 * @var string $desc
 */
if ( ! defined( 'ABSPATH' ) ) exit;
?>
<p>
	<label for="<?php echo esc_attr( $id ); ?>"></label>
	<input type="url" name="<?php echo esc_attr( $name ); ?>"
		   id="<?php echo esc_attr( $id ); ?>" <?php echo ! empty( $desc ) ? 'aria-describedby="' . esc_attr( $id ) . '-desc"' : ''; ?>
		   value="<?php echo esc_attr( $value ); ?>"
		   placeholder="<?php echo esc_attr( $placeholder ); ?>"
		   class="adpresso-input regular-text"/>
</p>
<?php if ( ! empty( $desc ) ) : ?>
	<p id="<?php echo esc_attr( $id ); ?>-desc" class="description"><?php echo esc_html( $desc ); ?></p>
<?php endif; ?>
