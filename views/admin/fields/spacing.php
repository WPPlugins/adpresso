<?php
/**
 * Settings for the spacing
 *
 * @var array $options    array with values for top, right, bottom, left spacing pixel values.
 * @var bool  $is_centered Whether the "Block Center" position has been selected.
 */
if ( ! defined( 'ABSPATH' ) ) exit;
?>

<div class="adpresso-ad-positioning-spacing adpresso-option-list">
	<span class="label"><?php esc_html_e( 'Margin', 'adpresso' ); ?></span>

	<div class="adpresso-ad-positioning-spacing-wrapper">
		<?php foreach ( $options as $direction => $spacing ) : ?>
			<?php $input_id = 'adpresso-ad-positioning-spacing-' . $direction; ?>

			<label for="<?php echo esc_attr( $input_id ); ?>">
				<?php // TODO: Add screen-reader-text class ?>
				<span class="label screen-rader-text"><?php echo esc_html( $spacing['label'] ); ?></span>

				<input
					type="number"
					step="1"
					id="<?php echo esc_attr( $input_id ); ?>"
					class="adpresso-ad-positioning-spacing-option"
					name="adpresso_layout_settings[margin][<?php echo esc_attr( $direction ); ?>]"
					value="<?php echo esc_attr( $spacing['value'] ); ?>"
					<?php __checked_selected_helper( $is_centered && ( in_array( $direction, [ 'left', 'right' ], true ) ), true, true, 'readonly' ); ?>
				>
			</label>

			<div class="adpresso-ad-positioning-spacing-direction <?php echo esc_attr( $input_id ); ?>" aria-hidden="true">
				<?php
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- allow inline svg
//				echo preg_replace( '/\s+/', ' ', file_get_contents( ADPRESSO_ABSPATH . 'admin/assets/img/adpresso-bknd-ui-pos-margin.svg' ) );
				?>
			</div>
		<?php endforeach; ?>
		<div class="adpresso-ad-positioning-spacing-adcenter" aria-hidden="true">
			<?php esc_html_e( 'Ad', 'adpresso' ); ?>
		</div>
		<span class="adpresso-ad-positioning-spacing-legend"><?php echo esc_html_x( 'in px', 'Ad positioning spacing legend text', 'adpresso' ); ?></span>
	</div>
</div>
