<?php
/**
 * Admin app shell. Variables: $page.
 *
 * @package Advercio\Flipbook
 */

defined( 'ABSPATH' ) || exit;

$afb_nav = array(
	'dashboard' => array( 'advercio-flipbook', __( 'Dashboard', 'advercio-flipbook' ), 'M3 13h8V3H3zM13 21h8V11h-8zM3 21h8v-6H3zM13 3v6h8V3z' ),
	'library'   => array( 'advercio-flipbook-library', __( 'Library', 'advercio-flipbook' ), 'M2 4h7a3 3 0 0 1 3 3v13a2 2 0 0 0-2-2H2zM22 4h-7a3 3 0 0 0-3 3v13a2 2 0 0 1 2-2h8z' ),
	'create'    => array( 'advercio-flipbook-create', __( 'Create', 'advercio-flipbook' ), 'M12 5v14M5 12h14' ),
	'analytics' => array( 'advercio-flipbook-analytics', __( 'Analytics', 'advercio-flipbook' ), 'M3 3v18h18M7 15l4-4 3 3 6-6' ),
	'settings'  => array( 'advercio-flipbook-settings', __( 'Settings', 'advercio-flipbook' ), 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z' ),
);
if ( ! current_user_can( \Advercio\Flipbook\Post_Type::SETTINGS_CAP ) ) {
	unset( $afb_nav['settings'] );
}
$afb_active = 'edit' === $page ? 'library' : $page;
?>
<div class="wrap afb-wrap">
	<h1 class="screen-reader-text"><?php esc_html_e( 'Advercio Flipbook', 'advercio-flipbook' ); ?></h1>
	<div class="afb-app" data-page="<?php echo esc_attr( $page ); ?>">
		<aside class="afb-side">
			<div class="afb-brand">
				<span class="afb-brand-mark" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 4h7a3 3 0 0 1 3 3v13a2 2 0 0 0-2-2H2zM22 4h-7a3 3 0 0 0-3 3v13a2 2 0 0 1 2-2h8z"/></svg></span>
				<span class="afb-brand-name">Advercio <b><?php esc_html_e( 'Flipbook', 'advercio-flipbook' ); ?></b></span>
			</div>
			<nav class="afb-nav" aria-label="<?php esc_attr_e( 'Flipbook sections', 'advercio-flipbook' ); ?>">
				<?php foreach ( $afb_nav as $afb_key => $afb_item ) : ?>
					<a class="afb-nav-link<?php echo $afb_key === $afb_active ? ' is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $afb_item[0] ) ); ?>"<?php echo $afb_key === $afb_active ? ' aria-current="page"' : ''; ?>>
						<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="<?php echo esc_attr( $afb_item[2] ); ?>"/></svg>
						<span><?php echo esc_html( $afb_item[1] ); ?></span>
					</a>
				<?php endforeach; ?>
			</nav>
			<div class="afb-side-foot">v<?php echo esc_html( ADVERCIO_FLIPBOOK_VERSION ); ?></div>
		</aside>
		<main class="afb-main" id="afb-main" tabindex="-1">
			<div class="afb-skeleton" aria-hidden="true"><span></span><span></span><span></span></div>
			<noscript><p><?php esc_html_e( 'Advercio Flipbook requires JavaScript in the admin area.', 'advercio-flipbook' ); ?></p></noscript>
		</main>
	</div>
</div>
