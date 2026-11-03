<?php
/**
 * Checkbox Group Buttons Template.
 *
 * @var string $id
 * @var string $name
 * @var string $label
 * @var mixed  $value   Bei multiple=true: Array von Keys ['editor', 'author']
 *                      Bei multiple=false: einzelner Wert als String, z.B. 'editor'
 * @var mixed  $default Entspricht dem Format von $value
 * @var array  $options Array der Optionen
 * @var string $desc
 * @var string $link
 * @var bool   $multiple
 */

use AdPresso\Infrastructure\Util;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Make sure the name ends with '[]' for checkbox button groups, we always allow multiple values.
if ( ! str_ends_with( $name, '[]' ) ) {
	$name .= '[]';
}

// A saved empty list means "nothing checked", not "use the default". Legacy flags objects are read as their checked keys.
if ( is_array( $value ) ) {
	$current_values = Util::get_checked_keys( $value );
} elseif ( is_array( $default ?? null ) ) {
	$current_values = Util::get_checked_keys( $default );
} else {
	$current_values = [];
}

?>

<div class="adpresso-field-wrapper adpresso-checkbox-group-wrapper">
	<label class="adpresso-field-label">
		<?php echo esc_html( $label ); ?>
		<?php if ( empty( $desc ) && $link ): ?>
			<?php echo Util::create_manual_link( $link ); ?>
		<?php endif; ?>
	</label>

	<div class="adpresso-checkbox-group-buttons">
		<?php // Posts the key as '' (sanitized to []) when every box is unchecked; must precede the checkboxes. ?>
		<input type="hidden" name="<?php echo esc_attr( substr( $name, 0, -2 ) ); ?>" value="">
		<?php foreach ( $options as $opt_key => $opt_label ) : ?>
			<?php
			$option_key  = is_array( $opt_label ) ? $opt_label['key'] : $opt_key;
			$option_text = is_array( $opt_label ) ? $opt_label['label'] : $opt_label;
			$is_checked  = in_array( (string) $option_key, $current_values, true );
			$input_id    = $id . '_' . sanitize_key( $option_key );
			?>

			<label for="<?php echo esc_attr( $input_id ); ?>" class="adpresso-checkbox-button <?php echo $is_checked ? 'is-checked' : ''; ?>">
				<input
					type="checkbox"
					id="<?php echo esc_attr( $input_id ); ?>"
					name="<?php echo esc_attr( $name ); ?>"
					value="<?php echo esc_attr( $option_key ); ?>"
					class="adpresso-checkbox-input"
					<?php checked( $is_checked ); ?>
				>
				<svg width="13" height="13" viewBox="0 0 13 13" fill="none" stroke="currentColor"><path d="M1.5 6l3.5 3.5l6.5 -6.5" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"></path></svg>
				<span class="adpresso-button-label"><?php echo esc_html( $option_text ); ?></span>
			</label>
		<?php endforeach; ?>
	</div>

	<?php if ( ! empty( $desc ) ) : ?>
		<p class="description adpresso-field-description">
			<?php echo wp_kses_post( $desc ); ?>
			<?php if ( $link ): ?>
				<?php echo Util::create_manual_link( $link ); ?>
			<?php endif; ?>
		</p>
	<?php endif; ?>
</div>
