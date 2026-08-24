<?php
/**
 * @var bool   $is_assigned
 * @var string $title
 * @var string $image
 * @var string $type
 * @var string $edit_link
 * @var string $card_notice
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="adpresso-card <?php echo $is_assigned ? 'is-assigned' : ''; ?>">
	<span class="adpresso-card__type-image">
		<?php
		// $image is the entity type's own icon markup (e.g. an inline <svg>), generated
		// internally by the ad/group type registry - never derived from request input.
		// wp_kses_post() would strip <svg>/<path>, so it's intentionally not used here.
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- See comment above.
		echo $image;
		?>
	</span>
	<div class="adpresso-card__main">
		<span class="adpresso-card__title"><?php echo esc_html( $title ); ?></span>
		<span class="adpresso-card__meta"><?php echo esc_html( $type ); ?></span>
		<div class="adpresso-card__notice" role="note">
			<?php echo wp_kses( $card_notice, wp_kses_allowed_html( 'post' ) ); ?>
			<span class="dashicons dashicons-info" aria-hidden="true"></span>
			<a href="<?php echo esc_url( $edit_link ); ?>>" class="adpresso-link"><?php echo esc_html__( 'Edit', 'adpresso' ); ?></a>
		</div>
	</div>
</div>
