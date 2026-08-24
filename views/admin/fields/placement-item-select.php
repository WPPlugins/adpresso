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
 * @var bool                  $disabled
 * @var bool                  $premium
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use AdPresso\Constants;
use AdPresso\Entities\Ad;
use AdPresso\Infrastructure\Util;

global $post;
$ad_repo    = adpresso_get_ad_repository();
$group_repo = adpresso_get_group_repository();
$post_id    = $post->ID ?? 0;
$item_id    = absint( $value );
$item_type  = '';
if ( $item_id ) {
	$raw_post_type = get_post_type( $item_id );
	$item_type     = ( $raw_post_type === Constants::POST_TYPE_GROUP ) ? 'group' : 'ad';
}
$ads       = $ad_repo->get_all( [ 'publish', 'draft' ], false );
$groups    = $group_repo->get_all( [ 'publish', 'draft' ], false );
$edit_link = $item_id ? Util::get_entity_edit_url( $item_type, $item_id, $item_type ) : '';
?>
<label for="adpresso-placement-item-select-<?php echo esc_attr( $id ); ?>" class="<?php echo $premium ? 'is-premium' : ''; ?>"><?php echo esc_html( $label ); ?></label>
<div class="adpresso-edit-link-wrapper">
	<select
		id="adpresso-placement-item-select-<?php echo esc_attr( $id ); ?>"
		name="<?php echo esc_attr( $name ); ?>"
		class="adpresso-choices-select <?php echo $premium ? 'is-premium' : ''; ?>"
		<?php disabled( $disabled ); ?>
	>
		<option value=""><?php esc_html_e( 'Choose Item...', 'adpresso' ); ?></option>
		<optgroup label="<?php esc_attr_e( 'Ads', 'adpresso' ); ?>">
			<?php foreach ( $ads as $ad ): ?>
				<?php /*  @var Ad $ad */ ?>
				<option value="<?php echo esc_attr( $ad->get_id() ); ?>"
						data-type="ad"
					<?php selected( $item_id, $ad->get_id() ); ?>>
					<?php echo esc_html( $ad->get_title() ); ?>
				</option>
			<?php endforeach; ?>
		</optgroup>
		<optgroup label="<?php esc_attr_e( 'Groups', 'adpresso' ); ?>">
			<?php foreach ( $groups as $group ): ?>
				<option value="<?php echo esc_attr( $group->get_id() ); ?>"
						data-type="group"
					<?php selected( $item_id, $group->get_id() ); ?>>
					<?php echo esc_html( $group->get_title() ); ?>
				</option>
			<?php endforeach; ?>
		</optgroup>
	</select>
	<?php if ( $premium ): ?>
		<?php require __DIR__ . '/../premium_label.php'; ?>
	<?php endif; ?>
	<?php if ( $edit_link ) : ?>
		<a href="<?php echo esc_url( $edit_link ); ?>"
		   class="adpresso-color-primary adpresso-edit-link"
		   target="_blank"
		   style="display: inline-flex; align-items: center; gap: 6px; width: 120px;">
			<?php esc_html_e( 'Edit item', 'adpresso' ); ?>
		</a>
	<?php endif; ?>
</div>
<?php if ( $desc ) : ?>
	<p class="description <?php echo $premium ? 'is-premium' : ''; ?>"><?php echo esc_html( $desc ); ?></p>
<?php endif; ?>
