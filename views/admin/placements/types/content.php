<?php
if ( ! defined( 'ABSPATH' ) ) exit;
use AdPresso\Entities\Placement;

/**
 * Template for content placement options.
 *
 * @var Placement $placement
 */

$position     = $placement->get_meta( 'content_position', 'after' );
$paragraph    = (int) $placement->get_meta( 'content_paragraph', 1 );
$from_end     = (bool) $placement->get_meta( 'content_from_end', false );
$element_type = $placement->get_meta( 'content_element', 'p' );
?>

<div class="adpresso-content-placement-options">
	<h4><?php esc_html_e( 'Content Injection Options', 'adpresso' ); ?></h4>
	<p>
		<label>
			<?php esc_html_e( 'Position:', 'adpresso' ); ?>
			<select name="adpresso_meta[content_position]">
				<option value="before" <?php selected( $position, 'before' ); ?>><?php esc_html_e( 'Before', 'adpresso' ); ?></option>
				<option value="after" <?php selected( $position, 'after' ); ?>><?php esc_html_e( 'After', 'adpresso' ); ?></option>
			</select>
		</label>
	</p>

	<p>
		<label>
			<?php esc_html_e( 'Paragraph number:', 'adpresso' ); ?>
			<input type="number" name="adpresso_meta[content_paragraph]" value="<?php echo esc_attr( $paragraph ); ?>" min="1"/>
		</label>
	</p>

	<p>
		<label>
			<input type="checkbox" name="adpresso_meta[content_from_end]" value="1" <?php checked( $from_end ); ?> />
			<?php esc_html_e( 'Count from end', 'adpresso' ); ?>
		</label>
	</p>

	<p>
		<label>
			<?php esc_html_e( 'Target element:', 'adpresso' ); ?>
			<select name="adpresso_meta[content_element]">
				<option value="p" <?php selected( $element_type, 'p' ); ?>><?php esc_html_e( 'Paragraph (<p)', 'adpresso' ); ?></option>
				<option value="h2" <?php selected( $element_type, 'h2' ); ?>><?php esc_html_e( 'Heading 2 (<h2)', 'adpresso' ); ?></option>
				<option value="h3" <?php selected( $element_type, 'h3' ); ?>><?php esc_html_e( 'Heading 3 (<h3)', 'adpresso' ); ?></option>
				<option value="img" <?php selected( $element_type, 'img' ); ?>><?php esc_html_e( 'Image (<img)', 'adpresso' ); ?></option>
				<option value="div" <?php selected( $element_type, 'div' ); ?>><?php esc_html_e( 'Container (<div)', 'adpresso' ); ?></option>
			</select>
		</label>
	</p>
</div>
