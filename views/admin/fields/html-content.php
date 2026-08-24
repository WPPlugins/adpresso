<?php
/**
 * Simple HTML content output
 *
 * @var string $html
 */
if ( ! defined( 'ABSPATH' ) ) exit;
?>
<div>
	<?php
	// $html for 'html-content' fields always comes from static field definitions or render
	// callbacks authored in code (see AdFieldRegistry etc.), never from request input.
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- See comment above.
	echo $html;
	?>
</div>
