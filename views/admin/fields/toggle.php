<?php
/**
 * Toggle field template (PHP equivalent of the React Toggle component).
 *
 * @var string          $id
 * @var string          $name
 * @var string          $label
 * @var bool|int|string $value
 * @var string          $desc
 * @var string          $link
 * @var bool            $highlighted
 * @var bool            $disabled
 * @var bool            $premium
 * @var bool            $section_premium
 * @var string          $notice
 */

use AdPresso\Infrastructure\Util;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// A locked premium toggle shows off: Free must not look like the feature is running.
$is_checked = (bool) $value && ! $premium;
?>
<div class="adpresso-field-wrapper adpresso-toggle-wrapper <?php echo $highlighted ? 'adpresso-highlighted' : ''; ?> <?php echo $premium ? 'is-premium' : ''; ?> <?php echo $disabled ? 'is-disabled' : ''; ?>">
	<div class="adpresso-toggle-control">
		<label for="<?php echo esc_attr( $id ); ?>" class="adpresso-toggle-switch">
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="0">
			<input
				type="checkbox"
				id="<?php echo esc_attr( $id ); ?>"
				name="<?php echo esc_attr( $name ); ?>"
				value="1"
				class="adpresso-toggle-input"
				aria-labelledby="<?php echo esc_attr( $id ); ?>-label"
				<?php echo ! empty( $desc ) ? 'aria-describedby="' . esc_attr( $id ) . '-desc"' : ''; ?>
				<?php disabled( $disabled ); ?>
				<?php checked( $is_checked ); ?>
			>
			<span class="adpresso-toggle-slider" aria-hidden="true"></span>
		</label>
		<span class="adpresso-toggle-label" id="<?php echo esc_attr( $id ); ?>-label"><?php echo esc_html( $label ); ?></span>
		<?php if ( $premium && ! $section_premium ): ?>
			<?php require __DIR__ . '/../premium_label.php'; ?>
		<?php endif; ?>
		<?php if ( empty( $desc ) && $link ): ?>
			<?php echo Util::create_manual_link( $link ); ?>
		<?php endif; ?>
	</div>

	<?php if ( ! empty( $desc ) ) : ?>
		<p class="description adpresso-field-description" id="<?php echo esc_attr( $id ); ?>-desc">
			<?php echo wp_kses_post( $desc ); ?>
			<?php if ( $link ): ?>
				<?php echo Util::create_manual_link( $link ); ?>
			<?php endif; ?>
		</p>
	<?php endif; ?>

	<?php if ( ! empty( $notice ) ) : ?>
		<p class="adpresso-field-notice">
			<?php echo esc_html( $notice ); ?>
		</p>
	<?php endif; ?>
</div>
