<?php
/**
 * Usage Modal for Manual Placements
 *
 * @var Placement $placements
 * @var Group     $groups
 */
if ( ! defined( 'ABSPATH' ) ) exit;
use AdPresso\Entities\Group;
use AdPresso\Entities\Placement;

?>
<?php if ( ! empty( $groups ) ): ?>
	<strong><?php esc_html_e( 'Groups:', 'adpresso' ); ?></strong><br>
	<?php foreach ( $groups as $group ):
		$url = get_edit_post_link( $group->get_id() );
		?>
		<?php echo sprintf(
		'<a href="%s">%s (#%d)</a><br>',
		esc_url( $url ),
		esc_html( $group->get_title() ),
		absint( $group->get_id() )
	); ?>
	<?php endforeach; ?>
	<?php if ( ! empty( $placements ) ): ?>
		<br/>
	<?php endif; ?>
<?php endif; ?>

<?php if ( ! empty( $placements ) ): ?>
	<strong><?php esc_html_e( 'Placements:', 'adpresso' ); ?></strong><br>
	<?php foreach ( $placements as $placement ):
		$url = get_edit_post_link( $placement->get_id() );
		?>
		<?php echo sprintf(
		'<a href="%s">%s (#%d)</a><br>',
		esc_url( $url ),
		esc_html( $placement->get_title() ),
		absint( $placement->get_id() )
	); ?>
	<?php endforeach; ?>
<?php endif; ?>

