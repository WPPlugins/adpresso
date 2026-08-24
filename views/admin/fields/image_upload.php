<?php
/**
 * Image uploader field template.
 *
 * @var string $id
 * @var string $name
 * @var string $value
 * @var string $preview
 */
if ( ! defined( 'ABSPATH' ) ) exit;
$value   = absint( $value );
$preview = $value ? wp_get_attachment_image( $value, 'medium' ) : '';
?>

<div class="adpresso-image-upload-wrapper">
	<button type="button" class="button adpresso-image-upload-button">
		<?php esc_html_e( 'Select Image', 'adpresso' ); ?>
	</button>
	<input type="hidden" name="<?php echo esc_attr( $name ); ?>" id="<?php echo esc_attr( $id ); ?>" value="<?php echo esc_attr( $value ); ?>">
	<?php // $preview is built via wp_get_attachment_image(), which already returns escaped markup. ?>
	<div class="adpresso-image-preview"><?php echo $preview; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_get_attachment_image() already returns escaped markup. ?></div>
</div>
