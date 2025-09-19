<?php
/**
 * Renders the field for adding and managing ads in a group.
 *
 * @var array $field
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use AdPresso\Conditions\ConditionHelper;

$ads           = $field['value'] ?? [];
$field_id      = $field['id'] ?? 'group_ads';
$ad_repository = adpresso_get_ad_repository();
$all_ads       = $ad_repository->get_all();

?>
	<div class="adpresso-group-ads-wrapper" data-name="<?php echo esc_attr( $field_id ); ?>">
		<table class="widefat adpresso-group-ads-table">
			<thead>
			<tr>
				<th><?php esc_html_e( 'Ad', 'adpresso' ); ?></th>
				<th><?php esc_html_e( 'Weight', 'adpresso' ); ?></th>
				<th><?php esc_html_e( 'Actions', 'adpresso' ); ?></th>
			</tr>
			</thead>
			<tbody class="adpresso-group-ads-rows">
			<?php if ( ! empty( $ads ) ): ?>
				<?php foreach ( $ads as $ad_id => $weight ) :
					$ad = $ad_repository->get( $ad_id );
					$condition_summary = ConditionHelper::summarize_conditions_recursive( json_decode( $ad->conditions_json, true ) ?? [] );
					if ( ! $ad ) {
						continue;
					}
					$edit_link = get_edit_post_link( $ad->get_id() );
					?>
					<tr>
						<td>
							<?php echo esc_html( $ad->get_title() ); ?>
							<input type="hidden" name="<?php echo esc_attr( $field_id ); ?>[<?php echo esc_attr( $ad_id ); ?>][ad_id]" value="<?php echo esc_attr( $ad_id ); ?>">
						</td>
						<td>
							<label>
								<select name="<?php echo esc_attr( $field_id ); ?>[<?php echo esc_attr( $ad_id ); ?>][weight]" class="adpresso-weight-select">
									<?php for ( $i = 1; $i <= 20; $i++ ) : ?>
										<option value="<?php echo esc_attr( $i ); ?>" <?php selected( $i, $weight ); ?>><?php echo esc_attr( $i ); ?></option>
									<?php endfor; ?>
								</select>
							</label>
						</td>
						<td>
							<a href="<?php echo esc_url( $edit_link ); ?>"
							   class="button button-primary"
							   title="<?php esc_attr_e( 'Edit this ad', 'adpresso' ); ?>"
							   target="_blank"
							   style="display: inline-flex; align-items: center;">
								<span class="dashicons dashicons-edit"></span>
							</a>
							<button type="button"
									title="<?php esc_attr_e( 'Remove this ad from the group', 'adpresso' ); ?>"
									class="button adpresso-remove-ad-row"
									style="display: inline-flex; align-items: center;">
								<span class="dashicons dashicons-remove"></span></button>
							<button type="button"
									title="<?php esc_attr_e( 'Show conditions', 'adpresso' ); ?>"
									class="button adpresso-groups-show-conditions"
									style="display: inline-flex; align-items: center;">
								<span class="dashicons dashicons-database-export"></span></button>
							<div class="tooltip-container">
								<div class="tooltip-content" role="tooltip">
									<?php
									if ( empty( $condition_summary ) ) {
										echo '<em>' . esc_html__( 'No conditions', 'adpresso' ) . '</em>';
									} else {
										echo '<ul class="adpresso-condition-summary">';
										foreach ( $condition_summary as $label => $value ) {
											echo '<li>' . esc_html( $label ) . ': ' . esc_html( $value ) . '</li>';
										}
										echo '</ul>';
									}
									?>
								</div>
							</div>
						</td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
			</tbody>
		</table>

		<div class="adpresso-add-ad-row">
			<label>
				<select class="adpresso-select2 adpresso-ad-selector">
					<option value=""><?php esc_html_e( 'Select an ad', 'adpresso' ); ?></option>
					<?php foreach ( $all_ads as $ad ) : ?>
						<?php
						$ad_status = $ad->get_post()->post_status;
						?>
						<option value="<?php echo esc_attr( $ad->get_id() ); ?>"><?php echo esc_html( $ad->get_title() ); ?><?php echo esc_html( $ad_status !== 'publish' ? '( ' . $ad_status . ' )' : '' ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>

			<label>
				<select class="adpresso-weight-select adpresso-new-weight">
					<?php for ( $i = 1; $i <= 20; $i++ ) : ?>
						<option value="<?php echo esc_attr( $i ); ?>" <?php selected( $i, 10 ); ?>><?php echo esc_attr( $i ); ?></option>
					<?php endfor; ?>
				</select>
			</label>

			<button type="button" class="button button-primary adpresso-add-ad-to-group"><?php esc_html_e( 'Add', 'adpresso' ); ?></button>
		</div>
	</div>
<?php
$inline_css = "
	.tooltip-container {
		position: relative;
		display: inline-block;
	}

	.tooltip-content {
		opacity: 0;
		visibility: hidden;
		pointer-events: none;
		background-color: #333;
		color: white;
		padding: 8px 12px;
		border-radius: 4px;
		position: absolute;
		bottom: 125%;
		left: 50%;
		transform: translateX(-50%);
		transition: opacity 0.2s ease-in-out, visibility 0.2s ease-in-out;
		min-width: 150px;
	}

	.tooltip-content.is-visible {
		opacity: 1;
		visibility: visible;
		pointer-events: auto;
	}

	.tooltip-content::after {
		content: '';
		position: absolute;
		top: 100%;
		left: 50%;
		margin-left: -5px;
		border-width: 5px;
		border-style: solid;
		border-color: #333 transparent transparent transparent;
	}

	.tooltip-content ul.adpresso-condition-summary {
		color: white;
	}
";
wp_add_inline_style( 'wp-admin', $inline_css );
