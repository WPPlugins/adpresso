<?php
/**
 * The placement item select field template.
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
use AdPresso\Entities\Ad;
use AdPresso\Infrastructure\Util;

global $post;
$ad_repo    = adpresso_get_ad_repository();
$group_repo = adpresso_get_group_repository();
$post_id    = $post->ID ?? 0;
$item_id    = absint( $value );
$item_type  = get_post_meta( $post_id, 'adpresso_placement_item_type', true );
$ads        = $ad_repo->get_all();
$groups     = $group_repo->get_all();
$edit_link  = $item_id ? get_edit_post_link( $item_id ) : null;

?>
<label for="adpresso-placement-item-select"><?php echo esc_html( $label ); ?></label>
<select
	id="adpresso-placement-item-select"
	name="placement_item_id"
	class="adpresso-choices-select"
	data-type-target="#adpresso-placement-item-type"
>
	<option value=""><?php esc_html_e( 'Choose Item...', 'adpresso' ); ?></option>

	<optgroup label="<?php esc_attr_e( 'Ads', 'adpresso' ); ?>">
		<?php foreach ( $ads as $ad ): ?>
			<?php /*  @var Ad $ad */ ?>
			<option value="ad_<?php echo esc_attr( $ad->get_id() ); ?>"
					data-type="ad"
				<?php selected( $item_id, $ad->get_id() ); ?>>
				<?php echo esc_html( $ad->get_title() ); ?>
			</option>
		<?php endforeach; ?>
	</optgroup>

	<optgroup label="<?php esc_attr_e( 'Groups', 'adpresso' ); ?>">
		<?php foreach ( $groups as $group ): ?>
			<option value="group_<?php echo esc_attr( $group->get_id() ); ?>"
					data-type="group"
				<?php selected( $item_id, $group->get_id() ); ?>>
				<?php echo esc_html( $group->get_title() ); ?>
			</option>
		<?php endforeach; ?>
	</optgroup>
</select>
<?php if ( $edit_link ) : ?>
	<a href="<?php echo esc_url( $edit_link ); ?>"
	   class="button button-primary"
	   target="_blank"
	   style="display: inline-flex; align-items: center; gap: 6px; width: 120px;">
		<span class="dashicons dashicons-edit"></span>
		<?php esc_html_e( 'Edit item', 'adpresso' ); ?>
	</a>
<?php endif; ?>
<?php if ( $desc ) : ?>
	<p class="description"><?php echo esc_html($desc); ?></p>
<?php endif; ?>
<?php if ( ! Util::is_rest_request() ): ?>
	<input type="hidden" id="adpresso-placement-item-type" name="placement_item_type" value="<?php echo esc_attr( $item_type ); ?>"/>
<?php endif; ?>
