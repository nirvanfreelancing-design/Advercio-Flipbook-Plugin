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
	<style>html,body{margin:0;padding:0;height:100%;background:#111426;overflow:hidden}body.afb-share .afb-viewer{position:fixed;inset:0;height:100%;max-width:none;border-radius:0}#wpadminbar{display:none}html{margin-top:0!important}</style>
</head>
<body <?php body_class( 'afb-share' ); ?>>
<?php
if ( function_exists( 'wp_body_open' ) ) {
	wp_body_open();
}
echo \Advercio\Flipbook\Renderer::render( (int) $afb_post->ID, array( 'height' => '100vh' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in template.
wp_footer();
?>
</body>
</html>
