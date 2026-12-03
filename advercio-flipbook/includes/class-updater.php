<?php
/**
 * Self-hosted updates from GitHub Releases.
 *
 * The plugin header declares an "Update URI" on github.com, so WordPress never
 * asks WordPress.org about this plugin and instead calls the
 * `update_plugins_github.com` filter. We answer it with the latest GitHub
 * release that carries an `advercio-flipbook.zip` asset. WordPress then shows
 * the normal "Update now" button and the auto-update toggle.
 *
 * Constants (wp-config.php):
 * - ADVERCIO_FLIPBOOK_DISABLE_UPDATES  true to turn update checks off.
 * - ADVERCIO_FLIPBOOK_UPDATE_REPO      "owner/repo" to use another repository.
 *
 * @package Advercio\Flipbook
 */

namespace Advercio\Flipbook;

defined( 'ABSPATH' ) || exit;

/**
 * GitHub release updater.
 */
final class Updater {

	const DEFAULT_REPO = 'nirvanfreelancing-design/Advercio-Flipbook-Plugin';
	const ASSET        = 'advercio-flipbook.zip';
	const SLUG         = 'advercio-flipbook';
	const CACHE        = 'advercio_flipbook_release';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		if ( defined( 'ADVERCIO_FLIPBOOK_DISABLE_UPDATES' ) && ADVERCIO_FLIPBOOK_DISABLE_UPDATES ) {
			return;
		}
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'check' ), 10, 3 );
		add_filter( 'plugins_api', array( __CLASS__, 'info' ), 20, 3 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'after_upgrade' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( ADVERCIO_FLIPBOOK_FILE ), array( __CLASS__, 'action_links' ) );
		add_action( 'admin_post_advercio_flipbook_check_updates', array( __CLASS__, 'force_check' ) );
	}

	/**
	 * Repository "owner/name".
	 *
	 * @return string
	 */
	public static function repo(): string {
		$repo = defined( 'ADVERCIO_FLIPBOOK_UPDATE_REPO' ) ? (string) ADVERCIO_FLIPBOOK_UPDATE_REPO : self::DEFAULT_REPO;
		$repo = (string) apply_filters( 'advercio_flipbook_update_repo', $repo );
		return preg_match( '#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $repo ) ? $repo : self::DEFAULT_REPO;
	}

	/**
	 * Latest release (cached).
	 *
	 * @param bool $force Bypass the cache.
	 * @return array|null { version, package, url, notes, published }
	 */
	public static function release( bool $force = false ): ?array {
		$cached = $force ? false : get_site_transient( self::CACHE );
		if ( is_array( $cached ) ) {
			return $cached['version'] ? $cached : null;
		}
		$repo     = self::repo();
		$response = wp_remote_get(
			'https://api.github.com/repos/' . $repo . '/releases/latest',
			array(
				'timeout'    => 10,
				'headers'    => array( 'Accept' => 'application/vnd.github+json' ),
				'user-agent' => 'Advercio-Flipbook-Updater',
			)
		);
		$code     = (int) wp_remote_retrieve_response_code( $response );
		$data     = 200 === $code ? json_decode( (string) wp_remote_retrieve_body( $response ), true ) : null;
		$rel      = is_array( $data ) ? self::parse( $data, $repo ) : null;
		// Failures are cached briefly so a GitHub outage never slows the admin down.
		set_site_transient( self::CACHE, $rel ? $rel : array( 'version' => '' ), $rel ? 6 * HOUR_IN_SECONDS : 30 * MINUTE_IN_SECONDS );
		return $rel;
	}

	/**
	 * Validate a GitHub release payload.
	 *
	 * @param array  $data Release JSON.
	 * @param string $repo Repository.
	 * @return array|null
	 */
	public static function parse( array $data, string $repo ): ?array {
		if ( ! empty( $data['draft'] ) || ! empty( $data['prerelease'] ) ) {
			return null;
		}
		$version = ltrim( (string) ( $data['tag_name'] ?? '' ), 'vV' );
		if ( ! preg_match( '/^\d+\.\d+(\.\d+)?$/', $version ) ) {
			return null;
		}
		// Only accept the release asset served by GitHub for this repository.
		$prefix  = 'https://github.com/' . $repo . '/releases/download/';
		$package = '';
		foreach ( (array) ( $data['assets'] ?? array() ) as $asset ) {
			$url = (string) ( $asset['browser_download_url'] ?? '' );
			if ( self::ASSET === ( $asset['name'] ?? '' ) && 0 === strpos( $url, $prefix ) ) {
				$package = $url;
				break;
			}
		}
		if ( ! $package ) {
			return null;
		}
		return array(
			'version'   => $version,
			'package'   => esc_url_raw( $package ),
			'url'       => esc_url_raw( 'https://github.com/' . $repo . '/releases/tag/' . rawurlencode( (string) $data['tag_name'] ) ),
			'notes'     => substr( (string) ( $data['body'] ?? '' ), 0, 20000 ),
			'published' => (string) ( $data['published_at'] ?? '' ),
		);
	}

	/**
	 * Answer WordPress' update check for this plugin.
	 *
	 * @param array|false $update      Update data or false.
	 * @param array       $plugin_data Plugin header data.
	 * @param string      $plugin_file Plugin basename.
	 * @return array|false
	 */
	public static function check( $update, $plugin_data, $plugin_file ) {
		if ( plugin_basename( ADVERCIO_FLIPBOOK_FILE ) !== $plugin_file ) {
			return $update;
		}
		$rel = self::release();
		if ( ! $rel ) {
			return $update;
		}
		return array(
			'id'           => 'github.com/' . self::repo(),
			'slug'         => self::SLUG,
			'plugin'       => $plugin_file,
			'version'      => $rel['version'],
			'url'          => $rel['url'],
			'package'      => $rel['package'],
			'requires'     => $plugin_data['RequiresWP'] ?? '',
			'requires_php' => $plugin_data['RequiresPHP'] ?? '',
		);
	}

	/**
	 * "View details" modal.
	 *
	 * @param false|object|array $result Result.
	 * @param string             $action Action.
	 * @param object             $args   Args.
	 * @return false|object|array
	 */
	public static function info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || self::SLUG !== ( $args->slug ?? '' ) ) {
			return $result;
		}
		$rel = self::release();
		if ( ! $rel ) {
			return $result;
		}
		return (object) array(
			'name'          => 'Advercio Flipbook',
			'slug'          => self::SLUG,
			'version'       => $rel['version'],
			'author'        => 'Advercio',
			'homepage'      => $rel['url'],
			'download_link' => $rel['package'],
			'last_updated'  => $rel['published'],
			'requires'      => '6.2',
			'requires_php'  => '7.4',
			'sections'      => array(
				'changelog' => self::notes_html( $rel['notes'] ),
			),
		);
	}

	/**
	 * Release notes (plain text / simple Markdown) to safe HTML.
	 *
	 * @param string $notes Notes.
	 * @return string
	 */
	public static function notes_html( string $notes ): string {
		if ( '' === trim( $notes ) ) {
			return '<p>' . esc_html__( 'See the release page for details.', 'advercio-flipbook' ) . '</p>';
		}
		$html = '';
		$list = false;
		foreach ( preg_split( '/\r\n|\r|\n/', $notes ) as $line ) {
			$line = trim( $line );
			if ( preg_match( '/^[*-]\s+(.*)$/', $line, $m ) ) {
				$html .= ( $list ? '' : '<ul>' ) . '<li>' . esc_html( $m[1] ) . '</li>';
				$list  = true;
				continue;
			}
			if ( $list ) {
				$html .= '</ul>';
				$list  = false;
			}
			if ( '' === $line ) {
				continue;
			}
			$html .= preg_match( '/^#+\s*(.*)$/', $line, $m ) ? '<h4>' . esc_html( $m[1] ) . '</h4>' : '<p>' . esc_html( $line ) . '</p>';
		}
		return $html . ( $list ? '</ul>' : '' );
	}

	/**
	 * Clear the cache after this plugin was updated.
	 *
	 * @param object $upgrader Upgrader.
	 * @param array  $options  Options.
	 */
	public static function after_upgrade( $upgrader, $options ): void {
		if ( 'update' === ( $options['action'] ?? '' ) && 'plugin' === ( $options['type'] ?? '' ) ) {
			delete_site_transient( self::CACHE );
		}
	}

	/**
	 * "Check for updates" link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ): array {
		$links = (array) $links;
		if ( current_user_can( 'update_plugins' ) ) {
			$url     = wp_nonce_url( admin_url( 'admin-post.php?action=advercio_flipbook_check_updates' ), 'advercio_flipbook_check_updates' );
			$links[] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Check for updates', 'advercio-flipbook' ) . '</a>';
		}
		return $links;
	}

	/**
	 * Force an update check now.
	 */
	public static function force_check(): void {
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( esc_html__( 'You are not allowed to update plugins.', 'advercio-flipbook' ), 403 );
		}
		check_admin_referer( 'advercio_flipbook_check_updates' );
		self::release( true );
		delete_site_transient( 'update_plugins' );
		wp_update_plugins();
		wp_safe_redirect( self_admin_url( 'plugins.php' ) );
		exit;
	}
}
