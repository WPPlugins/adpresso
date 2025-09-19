<?php
/**
 * Select field template.
 *
 * @var string                $id
 * @var string                $name
 * @var string                $label
 * @var string                $value
 * @var array<string, string> $options
 * @var string|null           $desc
 * @var bool                  $multiple
 */
if ( ! defined( 'ABSPATH' ) ) exit;
?>
<label for="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></label>
<select id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>" class="adpresso-select2" <?php echo $multiple ? 'multiple' : ''; ?>>
	<?php foreach ( $options as $key => $option_label ) : ?>
		<option value="<?php echo esc_attr( $key ) ?>" <?php selected( in_array( $key, (array) $value ), true ); ?>>
			<?php echo esc_html( $option_label ) ?>
		</option>
	<?php endforeach; ?>
</select>
<?php if ( $desc ) : ?>
	<p class="description"><?php echo esc_html($desc); ?></p>
<?php endif; ?>
