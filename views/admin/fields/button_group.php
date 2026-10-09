<?php
/**
 * Button Group field template.
 *
 * @var string $id
 * @var string $name
 * @var string $label
 * @var string $value
 * @var array  $options Array of ['key' => '...', 'label' => '...']
 * @var string $desc
 * @var string $html_class
 * @var bool   $disabled
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$options = $options ?? [];
?>

<div class="adpresso-field-wrapper adpresso-button-group-wrapper">
	<label class="adpresso-field-label" id="<?php echo esc_attr( $id ); ?>-label"><?php echo esc_html( $label ); ?></label>

	<input
		type="hidden"
		id="<?php echo esc_attr( $id ); ?>"
		name="<?php echo esc_attr( $name ); ?>"
		value="<?php echo esc_attr( $value ); ?>"
		class="adpresso-button-group-input"
	>

	<div class="adpresso-button-group" role="group" aria-labelledby="<?php echo esc_attr( $id ); ?>-label" <?php echo ! empty( $desc ) ? 'aria-describedby="' . esc_attr( $id ) . '-desc"' : ''; ?>>
		<?php foreach ( $options as $option ) : ?>
			<?php
			$is_disabled = $disabled ?: ($option['disabled'] ?? false);
			$is_active   = $value === (string) $option['key'];
			$class_names = 'adpresso-button-group__button';
			if ( $is_active ) {
				$class_names .= ' is-active';
			}
			if ( ! empty( $option['isDestructive'] ) ) {
				$class_names .= ' is-destructive';
			}
			if ( $html_class !== '') {
				$class_names .= ' ' . $html_class;
			}
			?>
			<button
				type="button"
				class="<?php echo esc_attr( $class_names ); ?>"
				data-value="<?php echo esc_attr( $option['key'] ); ?>"
				aria-pressed="<?php echo $is_active ? 'true' : 'false'; ?>"
				<?php echo $is_disabled ? 'disabled' : ''; ?>
			>
				<svg width="13" height="13" viewBox="0 0 13 13" fill="none" stroke="currentColor" aria-hidden="true"><path d="M1.5 6l3.5 3.5l6.5 -6.5" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"></path></svg>
				<?php echo esc_html( $option['label'] ); ?>
			</button>
		<?php endforeach; ?>
	</div>

	<?php if ( ! empty( $desc ) ) : ?>
		<p id="<?php echo esc_attr( $id ); ?>-desc" class="description adpresso-field-description"><?php echo wp_kses_post( $desc ); ?></p>
	<?php endif; ?>
</div>
