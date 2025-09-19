<?php
/**
 * HTML 5 upload field template.
 *
 * @var string $id
 * @var string $value
 */
if ( ! defined( 'ABSPATH' ) ) exit;
?>
<p>
	<button type="button" class="button adpresso-html5-upload-btn" data-target="<?php echo  esc_attr( $id ); ?>"><?php echo  esc_html__( 'Upload ZIP', 'adpresso' ); ?></button>
	<input type="hidden" name="<?php echo  esc_attr( $id ); ?>" id="<?php echo  esc_attr( $id ); ?>" value="<?php echo  esc_attr( $value ); ?>"/>
	<span class="adpresso-html5-status"><?php echo  ( $value ? esc_html( $value ) : esc_html__( 'No ZIP uploaded yet.', 'adpresso' ) ); ?></span>
</p>
