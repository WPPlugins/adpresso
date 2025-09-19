<?php
/**
 * HTML field template.
 *
 * @var string $value
 * @var string $current_editor
 */
if ( ! defined( 'ABSPATH' ) ) exit;
?>

<div id="adpresso-editor-tabs" class="adpresso-tabs">
	<button class="adpresso-tab" data-editor="text"><?php echo esc_html__( 'Plain Text', 'adpresso' ); ?></button>
	<button class="adpresso-tab" data-editor="classic"><?php echo esc_html__( 'Classic Editor', 'adpresso' ); ?></button>
</div>
<input type="hidden" name="editor_type" id="adpresso-editor-type" value="<?php echo esc_attr( $current_editor ); ?>"/>
<div id="adpresso-editor-text" data-editor="text" class="adpresso-editor-container <?php echo $current_editor === 'text' ? 'active' : ''; ?>">
	<label>
		<textarea name="adpresso_ad[content_text]" rows="10" class="large-text"><?php echo esc_textarea( $value ); ?></textarea>
	</label>
</div>
<div id="adpresso-editor-classic" data-editor="classic" class="adpresso-editor-container <?php echo $current_editor === 'classic' ? 'active' : ''; ?>">
	<input type="hidden" id="adpresso-classic-content" name="adpresso_ad[content_classic]" value="<?php echo esc_attr( $value ); ?>"/>
</div>
