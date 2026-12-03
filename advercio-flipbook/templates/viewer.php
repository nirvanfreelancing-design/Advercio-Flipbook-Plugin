<?php
/**
 * Viewer root markup. The viewer script builds the UI inside this element.
 *
 * Variables: $config, $classes, $style, $s.
 *
 * @package Advercio\Flipbook
 */

defined( 'ABSPATH' ) || exit;

$afb_json = wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
?>
<div class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" style="<?php echo esc_attr( $style ); ?>" data-afb-config="<?php echo esc_attr( $afb_json ); ?>" role="region" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: flipbook title */ __( 'Flipbook: %s', 'advercio-flipbook' ), $config['title'] ) ); ?>" tabindex="0">
	<div class="afb-boot">
		<?php if ( $config['cover'] ) : ?>
			<img class="afb-boot-cover" src="<?php echo esc_url( $config['cover'] ); ?>" alt="" loading="lazy" decoding="async">
		<?php endif; ?>
		<div class="afb-boot-spinner" aria-hidden="true"></div>
	</div>
	<noscript>
		<p class="afb-noscript">
			<?php echo esc_html( $config['title'] ); ?>
			<?php if ( $config['download'] ) : ?>
				– <a href="<?php echo esc_url( $config['download'] ); ?>"><?php esc_html_e( 'Download PDF', 'advercio-flipbook' ); ?></a>
			<?php endif; ?>
		</p>
	</noscript>
</div>
