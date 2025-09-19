<?php
/**
 * Template for ad positioning.
 *
 * @var string $positioning         how should the ad be positioned.
 * @var array  $spacing             the spacing around the ad.
 * @var array  $positioning_options array of positioning options.
 */
if ( ! defined( 'ABSPATH' ) ) exit;
?>
<div class="adpresso-ad-positioning-position adpresso-option-list">
	<span class="label"><?php esc_html_e( 'Text Flow', 'adpresso' ); ?></span>

	<div class="adpresso-ad-positioning-position-groups-wrapper">
		<?php foreach ( $positioning_options as $group_name => $group ) : ?>
			<div class="adpresso-ad-positioning-position-group">
				<h3 class="adpresso-ad-positioning-position-group-heading"><?php echo esc_html( $group['title'] ); ?></h3>

				<?php foreach ( $group['options'] as $option_name => $option ) : ?>
					<?php $input_id = 'adpresso-ad-positioning-position-' . $option_name; ?>
					<label
						class="adpresso-ad-positioning-position-wrapper<?php echo( $option_name === $positioning ? ' is-checked' : '' ); ?>"
						for="<?php echo esc_attr( $input_id ); ?>"
					>
						<input
							type="radio"
							class="adpresso-ad-positioning-position-otion"
							name="adpresso_layout_settings[position]"
							id="<?php echo esc_attr( $input_id ); ?>"
							value="<?php echo esc_attr( $option_name ); ?>"
							<?php checked( $option_name, $positioning ); ?>
						>

						<div class="adpresso-ad-positioning-position-ico">
							<?php
							echo esc_html( $option_name );
							// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- allow inline svg
//							echo preg_replace( '/\s+/', ' ', file_get_contents( sprintf( ADPRESSO_ABSPATH . 'admin/assets/img/adpresso-bknd-ui-pos-%s.svg', esc_attr( $option['img'] ?? $group_name ) ) ) );
							?>
						</div>
					</label>
				<?php endforeach; ?>
				<p class="adpresso-ad-positioning-position-group-description">
					<?php echo esc_html( $group['description'] ); ?>
				</p>
			</div>
		<?php endforeach; ?>
	</div>
</div>
