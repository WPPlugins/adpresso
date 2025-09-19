<?php
/**
 * Radio butotn field template.
 *
 * @var string                $name
 * @var string                $label
 * @var string                $value
 * @var array<string, string> $options
 * @var string|null           $desc
 */
if ( ! defined( 'ABSPATH' ) ) exit;
?>

<fieldset>
	<legend><?php echo esc_html($label); ?></legend>
	<?php foreach ( $options as $key => $option_label ) : ?>
		<label>
			<input type="radio" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr( $key ) ?>" <?php echo checked( $value, $key, false ) ?> />
			<?php echo esc_html( $option_label ) ?>
		</label><br/>
	<?php endforeach; ?>
	<?php if ( $desc ) : ?>
		<p class="description"><?php echo esc_html($desc); ?></p>
	<?php endif; ?>
</fieldset>
