<?php
/**
 * Settings schema, defaults and sanitization – single source of truth for
 * global defaults and per-flipbook viewer settings.
 *
 * @package Advercio\Flipbook
 */

namespace Advercio\Flipbook;

defined( 'ABSPATH' ) || exit;

/**
 * Settings.
 */
final class Settings {

	const OPTION = 'advercio_flipbook_settings';

	/**
	 * Cached global options.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Viewer settings schema. type: bool|int|float|enum|color|url|text|attachment.
	 *
	 * @return array<string,array>
	 */
	public static function viewer_schema(): array {
		return array(
			'theme'             => array(
				'type'    => 'enum',
				'default' => 'light',
				'options' => array( 'light', 'dark', 'auto' ),
			),
			'accent_color'      => array(
				'type'    => 'color',
				'default' => '#7047EB',
			),
			'background_type'   => array(
				'type'    => 'enum',
				'default' => 'gradient',
				'options' => array( 'color', 'gradient', 'image', 'transparent' ),
			),
			'background_color'  => array(
				'type'    => 'color',
				'default' => '#EEEDF7',
			),
			'background_color2' => array(
				'type'    => 'color',
				'default' => '#D9D3F5',
			),
			'background_image'  => array(
				'type'    => 'attachment',
				'default' => 0,
			),
			'layout'            => array(
				'type'    => 'enum',
				'default' => 'auto',
				'options' => array( 'auto', 'single', 'double' ),
			),
			'width_mode'        => array(
				'type'    => 'enum',
				'default' => 'content',
				'options' => array( 'content', 'full' ),
			),
			'fit_mode'          => array(
				'type'    => 'enum',
				'default' => 'container',
				'options' => array( 'container', 'width', 'height', 'actual' ),
			),
			'height_mode'       => array(
				'type'    => 'enum',
				'default' => 'auto',
				'options' => array( 'auto', 'fixed', 'viewport' ),
			),
			'height'            => array(
				'type'    => 'int',
				'default' => 640,
				'min'     => 240,
				'max'     => 3000,
			),
			'height_vh'         => array(
				'type'    => 'int',
				'default' => 85,
				'min'     => 30,
				'max'     => 100,
			),
			'max_width'         => array(
				'type'    => 'int',
				'default' => 0,
				'min'     => 0,
				'max'     => 5000,
			),
			'show_cover'        => array(
				'type'    => 'bool',
				'default' => true,
			),
			'page_shadows'      => array(
				'type'    => 'bool',
				'default' => true,
			),
			'shadow_opacity'    => array(
				'type'    => 'float',
				'default' => 0.5,
				'min'     => 0,
				'max'     => 1,
			),
			'flip_speed'        => array(
				'type'    => 'int',
				'default' => 800,
				'min'     => 200,
				'max'     => 2500,
			),
			'page_corners'      => array(
				'type'    => 'bool',
				'default' => true,
			),
			'start_page'        => array(
				'type'    => 'int',
				'default' => 1,
				'min'     => 1,
				'max'     => 100000,
			),
			'toolbar_position'  => array(
				'type'    => 'enum',
				'default' => 'bottom',
				'options' => array( 'bottom', 'top' ),
			),
			'toolbar_style'     => array(
				'type'    => 'enum',
				'default' => 'floating',
				'options' => array( 'floating', 'bar' ),
			),
			'tb_thumbnails'     => array(
				'type'    => 'bool',
				'default' => true,
			),
			'tb_toc'            => array(
				'type'    => 'bool',
				'default' => true,
			),
			'tb_search'         => array(
				'type'    => 'bool',
				'default' => true,
			),
			'tb_zoom'           => array(
				'type'    => 'bool',
				'default' => true,
			),
			'tb_fullscreen'     => array(
				'type'    => 'bool',
				'default' => true,
			),
			'tb_slider'         => array(
				'type'    => 'bool',
				'default' => true,
			),
			'tb_share'          => array(
				'type'    => 'bool',
				'default' => true,
			),
			'tb_sound'          => array(
				'type'    => 'bool',
				'default' => true,
			),
			'sound'             => array(
				'type'    => 'bool',
				'default' => false,
			),
			'allow_download'    => array(
				'type'    => 'bool',
				'default' => true,
			),
			'allow_print'       => array(
				'type'    => 'bool',
				'default' => true,
			),
			'show_title'        => array(
				'type'    => 'bool',
				'default' => true,
			),
			'logo'              => array(
				'type'    => 'attachment',
				'default' => 0,
			),
			'logo_url'          => array(
				'type'    => 'url',
				'default' => '',
			),
			'show_branding'     => array(
				'type'    => 'bool',
				'default' => true,
			),
		);
	}

	/**
	 * Plugin-wide (non-viewer) option schema.
	 *
	 * @return array<string,array>
	 */
	public static function plugin_schema(): array {
		return array(
			'max_upload_mb'       => array(
				'type'    => 'int',
				'default' => 256,
				'min'     => 1,
				'max'     => 4096,
			),
			'reject_active_pdf'   => array(
				'type'    => 'bool',
				'default' => true,
			),
			'thumb_width'         => array(
				'type'    => 'int',
				'default' => 360,
				'min'     => 120,
				'max'     => 800,
			),
			'generate_all_thumbs' => array(
				'type'    => 'bool',
				'default' => true,
			),
			'analytics'           => array(
				'type'    => 'bool',
				'default' => true,
			),
			'delete_data'         => array(
				'type'    => 'bool',
				'default' => false,
			),
			'share_page'          => array(
				'type'    => 'bool',
				'default' => true,
			),
			// Share page address: /category/name/ (flipbooks with a category) or /flipbook/name/.
			'share_url'           => array(
				'type'    => 'enum',
				'options' => array( 'category', 'flipbook' ),
				'default' => 'category',
			),
			'category_archives'   => array(
				'type'    => 'bool',
				'default' => true,
			),
		);
	}

	/**
	 * Defaults for viewer settings.
	 *
	 * @return array
	 */
	public static function viewer_defaults(): array {
		return wp_list_pluck( self::viewer_schema(), 'default' );
	}

	/**
	 * Global options (plugin options + default viewer settings under 'viewer').
	 *
	 * @return array
	 */
	public static function all(): array {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			$stored      = is_array( $stored ) ? $stored : array();
			self::$cache = array_merge( wp_list_pluck( self::plugin_schema(), 'default' ), self::sanitize( $stored, self::plugin_schema(), false ) );
			$viewer      = isset( $stored['viewer'] ) && is_array( $stored['viewer'] ) ? $stored['viewer'] : array();

			self::$cache['viewer'] = array_merge( self::viewer_defaults(), self::sanitize( $viewer, self::viewer_schema(), false ) );
		}
		return self::$cache;
	}

	/**
	 * Get one plugin option.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( string $key ) {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	/**
	 * Save global options (already-validated input is re-sanitized).
	 *
	 * @param array $input Raw input.
	 * @return array Saved value.
	 */
	public static function save( array $input ): array {
		$current = self::all();
		$plugin  = array_merge( wp_list_pluck( self::plugin_schema(), 'default' ), array_intersect_key( $current, self::plugin_schema() ), self::sanitize( $input, self::plugin_schema(), false ) );
		$viewer  = isset( $input['viewer'] ) && is_array( $input['viewer'] ) ? $input['viewer'] : array();

		$plugin['viewer'] = array_merge( $current['viewer'], self::sanitize( $viewer, self::viewer_schema(), false ) );
		update_option( self::OPTION, $plugin, false );
		self::$cache = null;
		return self::all();
	}

	/**
	 * Merge per-flipbook settings over global viewer defaults.
	 *
	 * @param array $overrides Stored flipbook settings.
	 * @return array
	 */
	public static function resolve_viewer( array $overrides ): array {
		$all = self::all();
		return array_merge( $all['viewer'], self::sanitize( $overrides, self::viewer_schema(), false ) );
	}

	/**
	 * Sanitize values against a schema. Unknown keys are dropped.
	 *
	 * @param array $input       Raw values.
	 * @param array $schema      Schema.
	 * @param bool  $fill_defaults Whether missing keys get defaults.
	 * @return array
	 */
	public static function sanitize( array $input, array $schema, bool $fill_defaults = true ): array {
		$out = array();
		foreach ( $schema as $key => $def ) {
			if ( ! array_key_exists( $key, $input ) ) {
				if ( $fill_defaults ) {
					$out[ $key ] = $def['default'];
				}
				continue;
			}
			$out[ $key ] = self::sanitize_value( $input[ $key ], $def );
		}
		return $out;
	}

	/**
	 * Sanitize a single value.
	 *
	 * @param mixed $value Raw value.
	 * @param array $def   Field definition.
	 * @return mixed
	 */
	public static function sanitize_value( $value, array $def ) {
		switch ( $def['type'] ) {
			case 'bool':
				return is_string( $value ) ? in_array( strtolower( $value ), array( '1', 'true', 'yes', 'on' ), true ) : (bool) $value;
			case 'int':
			case 'attachment':
				$v = is_scalar( $value ) ? (int) $value : (int) $def['default'];
				if ( isset( $def['min'] ) ) {
					$v = max( (int) $def['min'], $v );
				}
				if ( isset( $def['max'] ) ) {
					$v = min( (int) $def['max'], $v );
				}
				return 'attachment' === $def['type'] ? max( 0, $v ) : $v;
			case 'float':
				$v = is_scalar( $value ) ? (float) $value : (float) $def['default'];
				return min( (float) $def['max'], max( (float) $def['min'], $v ) );
			case 'enum':
				$v = is_scalar( $value ) ? (string) $value : '';
				return in_array( $v, $def['options'], true ) ? $v : $def['default'];
			case 'color':
				$v = is_string( $value ) ? sanitize_hex_color( $value ) : null;
				return $v ? $v : $def['default'];
			case 'url':
				$v = is_string( $value ) ? esc_url_raw( trim( $value ), array( 'http', 'https' ) ) : '';
				return $v ? $v : '';
			default:
				return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : $def['default'];
		}
	}

	/**
	 * JSON schema for REST args.
	 *
	 * @return array
	 */
	public static function rest_schema(): array {
		$props = array();
		foreach ( self::viewer_schema() as $key => $def ) {
			$map           = array(
				'bool'       => 'boolean',
				'int'        => 'integer',
				'attachment' => 'integer',
				'float'      => 'number',
			);
			$props[ $key ] = array( 'type' => $map[ $def['type'] ] ?? 'string' );
			if ( 'enum' === $def['type'] ) {
				$props[ $key ]['enum'] = $def['options'];
			}
		}
		return $props;
	}

	/**
	 * Clear static cache (tests).
	 */
	public static function flush_cache(): void {
		self::$cache = null;
	}
}
