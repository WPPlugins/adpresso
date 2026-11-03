<?php
/**
 * Hierarchy Toggles Template.
 * Renders a tree of toggles with parent-child dependency behavior.
 *
 * @var string $id
 * @var string $name
 * @var string $label
 * @var array  $value   Current saved values [ 'key1' => '1', 'key2' => '0' ]
 * @var array  $options Hierarchical array structure
 * @var string $desc
 * @var string $link
 * @var bool   $disabled
 * @var bool   $premium
 * @var bool   $section_premium
 */

use AdPresso\Infrastructure\Util;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Helper for recursion.
if ( ! function_exists( 'adpresso_render_toggle_tree' ) ) {
	/**
	 * @param $items
	 * @param $parent_name
	 * @param $current_values
	 * @param int $depth
	 * @param bool $premium
	 * @param bool $disabled
	 * @param bool $section_premium
	 * @param string|bool $link
	 * @param bool        $locked Below a locked premium toggle.
	 *
	 * @return void
	 */
	function adpresso_render_toggle_tree( $items, $parent_name, $current_values, int $depth = 0, bool $premium = false, bool $disabled = false, bool $section_premium = false, string|bool $link = false, bool $locked = false ): void {
		foreach ( $items as $key => $item ) {
			$item_label       = $item['label'];
			$has_children     = ! empty( $item['children'] );
			$item_is_premium  = $premium || ! empty( $item['premium'] );
			$item_is_disabled = $disabled || ! empty( $item['disabled'] );
			$item_is_locked   = $locked || $item_is_premium;

			// Detect the value. default is 1/true, when not set.
			$stored_value = isset( $current_values[ $key ] ) ? (bool) $current_values[ $key ] : (bool) ( $item['default'] ?? true );
			// A locked premium toggle (and its children) shows off but keeps its stored value.
			$is_checked = $stored_value && ! $item_is_locked;

			// Input Name: e.g. adpresso_settings[display][pages]
			$input_name = $parent_name . '[' . $key . ']';
			$input_id   = 'toggle_' . md5( $input_name ); // Unique ID

			// Wrapper-Klasse for intendation.
			$wrapper_class = 'adpresso-hierarchy-item';
			if ( $depth > 0 ) {
				$wrapper_class .= ' is-child level-' . $depth;
			}
			if ( $item_is_disabled ) {
				$wrapper_class .= ' is-disabled';
			}
			if ( $item_is_premium ) {
				$wrapper_class .= ' is-premium';
			}
			?>
			<div class="<?php echo esc_attr( $wrapper_class ); ?>" data-key="<?php echo esc_attr( $key ); ?>">
				<div class="adpresso-toggle-wrapper adpresso-mini-toggle <?php echo ! empty( $item['highlighted'] ) ? 'adpresso-highlighted' : ''; ?>">
					<div class="adpresso-toggle-control">
						<label for="<?php echo esc_attr( $input_id ); ?>" class="adpresso-toggle-switch">
							<?php if ( $item_is_locked && ! $item_is_disabled ) : ?>
								<input type="hidden" name="<?php echo esc_attr( $input_name ); ?>" value="<?php echo $stored_value ? '1' : '0'; ?>">
							<?php elseif ( ! $item_is_disabled ) : ?>
								<input type="hidden" name="<?php echo esc_attr( $input_name ); ?>" value="0">
							<?php endif; ?>
							<input
								type="checkbox"
								id="<?php echo esc_attr( $input_id ); ?>"
								name="<?php echo esc_attr( $input_name ); ?>"
								value="1"
								class="adpresso-toggle-input adpresso-hierarchy-parent"
								aria-labelledby="<?php echo esc_attr( $input_id ); ?>-label"
								<?php checked( $is_checked ); ?>
								<?php disabled( $disabled || $item_is_locked ); ?>
								<?php if ( $has_children ) {
									echo 'data-has-children="true"';
								} ?>
							>
							<span class="adpresso-toggle-slider" aria-hidden="true"></span>
						</label>
						<span class="adpresso-hierarchy-label<?php echo $item_is_disabled ? ' is-disabled' : ''; ?>" id="<?php echo esc_attr( $input_id ); ?>-label">
							<?php echo esc_html( $item_label ); ?>
						</span>
						<?php if ( ! empty( $item['description'] ) ) : ?>
							<div class="adpresso-tooltip-wrapper">
								<span class="adpresso-tooltip dashicons dashicons-info<?php echo $item_is_disabled ? ' is-disabled' : ''; ?>" <?php echo $item_is_disabled ? 'aria-disabled="true"' : ''; ?>></span>
								<span class="adpresso-tooltip-text">
                                    <?php echo wp_kses_post( $item['description'] ); ?>
                                </span>
							</div>
						<?php endif; ?>
						<?php if ( $item_is_premium && ! $section_premium ): ?>
							<?php require __DIR__ . '/../premium_label.php'; ?>
						<?php endif; ?>
						<?php if ( $link ): ?>
							<?php echo Util::create_manual_link( $link ); ?>
						<?php endif; ?>
					</div>
				</div>

				<?php if ( $has_children ) : ?>
					<div class="adpresso-hierarchy-children" data-parent-id="<?php echo esc_attr( $input_id ); ?>">
						<?php adpresso_render_toggle_tree( $item['children'], $parent_name, $current_values, $depth + 1, false, $item_is_disabled, false, false, $item_is_locked ); ?>
					</div>
				<?php endif; ?>
			</div>
			<?php
		}
	}
}
?>

<div class="adpresso-field-wrapper adpresso-hierarchy-toggles-wrapper <?php echo $disabled ? 'is-disabled' : ''; ?>" data-disabled="<?php echo $disabled ? '1' : '0'; ?>">
	<div class="adpresso-hierarchy-container">
		<?php
		adpresso_render_toggle_tree( $options, $name, (array) $value, 0, $premium, $disabled, $section_premium, $link );
		?>
	</div>

	<?php if ( ! empty( $desc ) ) : ?>
		<p class="description adpresso-field-description"><?php echo wp_kses_post( $desc ); ?></p>
	<?php endif; ?>
</div>
