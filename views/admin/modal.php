<?php
/**
 * AdPresso - Backend Modal (Template)
 *
 * Dynamisches Modal für alle Backend-Komponenten
 *
 * @package AdPresso
 */
if ( ! defined( 'ABSPATH' ) ) exit;

?>
<dialog id="adpresso-backend-modal" class="adpresso-modal" hidden>
	<div class="adpresso-modal__overlay" id="adpresso-modal-close-background" data-adpresso-modal-close></div>
	<div class="adpresso-modal__box" id="adpresso-modal-content" role="dialog" aria-modal="true" aria-labelledby="adpresso-modal-title">
		<header class="adpresso-modal__header" id="adpresso-modal-header">
			<h2 id="adpresso-modal-title" class="adpresso-modal__title">Modal Title</h2>
			<button class="adpresso-modal__close" data-adpresso-modal-close id="adpresso-modal-close" type="button" aria-label="Close modal">&times;</button>
		</header>
		<div class="adpresso-modal__body" id="adpresso-modal-body">
			<!-- Content will be loaded dynamically -->
		</div>
		<footer class="adpresso-modal__footer" id="adpresso-modal-footer">
			<button type="button" class="button button-secondary" data-adpresso-modal-close>
				<?php esc_html_e( 'Cancel', 'adpresso' ); ?>
			</button>
			<button type="submit" class="button button-primary" id="adpresso-modal-save">
				<?php esc_html_e( 'Save', 'adpresso' ); ?>
			</button>
		</footer>
	</div>
</dialog>
