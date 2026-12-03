<?php
/**
 * Full-screen share page for a flipbook (/flipbook/{slug}).
 *
 * @package Advercio\Flipbook
 */

defined( 'ABSPATH' ) || exit;

$afb_post = get_queried_object();
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
	<?php wp_head(); ?>
	<style>
		/* The share page shows only the flipbook: theme/page-builder headers, menus,
			sticky bars and floating buttons printed by wp_footer() are hidden. */
		html,body{margin:0!important;padding:0!important;height:100%;background:#111426;overflow:hidden}
		html{margin-top:0!important}
		body.afb-share>*:not(.afb-viewer):not(script):not(style):not(link):not(noscript):not(template):not(#afb-print-frame):not(.afb-gate):not(.afb-notice){display:none!important}
		body.afb-share>.afb-viewer{position:fixed!important;inset:0!important;z-index:2147483000!important;width:100%!important;height:100%!important;max-width:none!important;margin:0!important;border-radius:0!important}
	</style>
</head>
<body <?php body_class( 'afb-share' ); ?>>
<?php
// wp_body_open() is intentionally not called: themes use it to print their header.
echo \Advercio\Flipbook\Renderer::render( (int) $afb_post->ID, array( 'height' => '100vh' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in template.
wp_footer();
?>
</body>
</html>
