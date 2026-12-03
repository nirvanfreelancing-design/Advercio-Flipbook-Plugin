<?php
/**
 * REST API (namespace advercio-flipbook/v1). Every route has an explicit
 * permission_callback; cookie-auth nonces are enforced by WordPress core
 * and never used as authorization.
 *
 * @package Advercio\Flipbook
 */

namespace Advercio\Flipbook;

defined( 'ABSPATH' ) || exit;

/**
 * REST controller.
 */
final class Rest_Controller {

	const NS = 'advercio-flipbook/v1';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Register routes.
	 */
	public static function routes(): void {
		$id_arg = array(
			'id' => array(
				'type'              => 'integer',
				'required'          => true,
				'sanitize_callback' => 'absint',
			),
		);

		register_rest_route(
			self::NS,
			'/flipbooks',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'list_items' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
					'args'                => array(
						'search'   => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'page'     => array(
							'type'    => 'integer',
							'default' => 1,
							'minimum' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'default' => 24,
							'minimum' => 1,
							'maximum' => 100,
						),
						'status'   => array(
							'type'    => 'string',
							'enum'    => array( 'any', 'publish', 'draft', 'private' ),
							'default' => 'any',
						),
					),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'create_item' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
					'args'                => array(
						'upload_id'     => array(
							'type' => 'string',
						),
						'attachment_id' => array(
							'type'              => 'integer',
							'sanitize_callback' => 'absint',
						),
						'title'         => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/flipbooks/(?P<id>\d+)',
			array(
				'args' => $id_arg,
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_item' ),
					'permission_callback' => array( __CLASS__, 'can_edit_item' ),
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( __CLASS__, 'update_item' ),
					'permission_callback' => array( __CLASS__, 'can_edit_item' ),
					'args'                => array(
						'title'      => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'status'     => array(
							'type' => 'string',
							'enum' => array( 'publish', 'draft', 'private' ),
						),
						'access'     => array(
							'type' => 'string',
							'enum' => array( 'public', 'logged_in' ),
						),
						'password'   => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'categories' => array(
							'type'     => 'array',
							'items'    => array( 'type' => 'integer' ),
							'maxItems' => 100,
						),
						'settings'   => array(
							'type'                 => 'object',
							'properties'           => Settings::rest_schema(),
							'additionalProperties' => false,
						),
					),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( __CLASS__, 'delete_item' ),
					'permission_callback' => array( __CLASS__, 'can_delete_item' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/flipbooks/(?P<id>\d+)/replace',
			array(
				'args'                => $id_arg,
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'replace_document' ),
				'permission_callback' => array( __CLASS__, 'can_edit_item' ),
			)
		);

		register_rest_route(
			self::NS,
			'/flipbooks/(?P<id>\d+)/thumbnails',
			array(
				'args'                => array_merge(
					$id_arg,
					array(
						'page' => array(
							'type'     => 'integer',
							'required' => true,
							'minimum'  => 0,
							'maximum'  => 100000,
						),
					)
				),
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'upload_thumbnail' ),
				'permission_callback' => array( __CLASS__, 'can_edit_item' ),
			)
		);

		register_rest_route(
			self::NS,
			'/flipbooks/(?P<id>\d+)/processing',
			array(
				'args'                => array_merge(
					$id_arg,
					array(
						'state'  => array(
							'type'     => 'string',
							'enum'     => array( Flipbook::STATUS_PROCESSING, Flipbook::STATUS_READY, Flipbook::STATUS_ERROR ),
							'required' => true,
						),
						'pages'  => array(
							'type'    => 'integer',
							'minimum' => 0,
							'maximum' => 100000,
						),
						'width'  => array(
							'type'    => 'number',
							'minimum' => 1,
							'maximum' => 20000,
						),
						'height' => array(
							'type'    => 'number',
							'minimum' => 1,
							'maximum' => 20000,
						),
						'info'   => array(
							'type' => 'object',
						),
						'error'  => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
					)
				),
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'update_processing' ),
				'permission_callback' => array( __CLASS__, 'can_edit_item' ),
			)
		);

		register_rest_route(
			self::NS,
			'/flipbooks/(?P<id>\d+)/track',
			array(
				'args'                => array_merge(
					$id_arg,
					array(
						'event' => array(
							'type'     => 'string',
							'enum'     => Analytics::METRICS,
							'required' => true,
						),
					)
				),
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'track' ),
				'permission_callback' => '__return_true', // Public; access is checked in the callback.
			)
		);

		register_rest_route(
			self::NS,
			'/uploads',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'upload_init' ),
				'permission_callback' => array( __CLASS__, 'can_upload' ),
				'args'                => array(
					'size'     => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
					'filename' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/uploads/(?P<upload_id>[a-f0-9]{32})',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'upload_chunk' ),
					'permission_callback' => array( __CLASS__, 'can_upload' ),
					'args'                => array(
						'offset' => array(
							'type'     => 'integer',
							'required' => true,
							'minimum'  => 0,
						),
					),
				),
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'upload_status' ),
					'permission_callback' => array( __CLASS__, 'can_upload' ),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( __CLASS__, 'upload_abort' ),
					'permission_callback' => array( __CLASS__, 'can_upload' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/stats',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'stats' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'args'                => array(
					'days'     => array(
						'type'    => 'integer',
						'default' => 30,
						'minimum' => 1,
						'maximum' => 365,
					),
					'flipbook' => array(
						'type'    => 'integer',
						'default' => 0,
						'minimum' => 0,
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/settings',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_settings' ),
					'permission_callback' => array( __CLASS__, 'can_settings' ),
				),
				array(
					'methods'             => \WP_REST_Server::EDITABLE,
					'callback'            => array( __CLASS__, 'save_settings' ),
					'permission_callback' => array( __CLASS__, 'can_settings' ),
					'args'                => array(
						'options' => array( 'type' => 'object' ),
						'viewer'  => array(
							'type'                 => 'object',
							'properties'           => Settings::rest_schema(),
							'additionalProperties' => false,
						),
						'roles'   => array( 'type' => 'object' ),
					),
				),
			)
		);
	}

	// Permissions.

	/**
	 * Can manage flipbooks at all.
	 *
	 * @return bool
	 */
	public static function can_manage(): bool {
		return current_user_can( 'edit_afb_flipbooks' );
	}

	/**
	 * Can upload PDFs.
	 *
	 * @return bool
	 */
	public static function can_upload(): bool {
		return current_user_can( 'edit_afb_flipbooks' ) && current_user_can( 'upload_files' );
	}

	/**
	 * Can change plugin settings.
	 *
	 * @return bool
	 */
	public static function can_settings(): bool {
		return current_user_can( Post_Type::SETTINGS_CAP );
	}

	/**
	 * Can edit a flipbook (object-level check).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool|\WP_Error
	 */
	public static function can_edit_item( \WP_REST_Request $request ) {
		$post = Flipbook::get( $request['id'] );
		if ( ! $post ) {
			return new \WP_Error( 'rest_not_found', __( 'Flipbook not found.', 'advercio-flipbook' ), array( 'status' => 404 ) );
		}
		return current_user_can( 'edit_post', $post->ID );
	}

	/**
	 * Can delete a flipbook.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool|\WP_Error
	 */
	public static function can_delete_item( \WP_REST_Request $request ) {
		$post = Flipbook::get( $request['id'] );
		if ( ! $post ) {
			return new \WP_Error( 'rest_not_found', __( 'Flipbook not found.', 'advercio-flipbook' ), array( 'status' => 404 ) );
		}
		return current_user_can( 'delete_post', $post->ID );
	}

	// Flipbooks.

	/**
	 * List flipbooks the user may edit.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function list_items( \WP_REST_Request $request ) {
		$args = array(
			'post_type'      => Post_Type::NAME,
			'post_status'    => 'any' === $request['status'] ? array( 'publish', 'draft', 'private', 'pending' ) : $request['status'],
			'posts_per_page' => (int) $request['per_page'],
			'paged'          => (int) $request['page'],
			'orderby'        => 'modified',
			'order'          => 'DESC',
		);
		if ( ! empty( $request['search'] ) ) {
			$args['s'] = $request['search'];
		}
		if ( ! current_user_can( 'edit_others_afb_flipbooks' ) ) {
			$args['author'] = get_current_user_id();
		}
		$query = new \WP_Query( $args );
		$items = array();
		foreach ( $query->posts as $post ) {
			if ( current_user_can( 'edit_post', $post->ID ) ) {
				$items[] = Flipbook::to_array( $post );
			}
		}
		$response = rest_ensure_response( $items );
		$response->header( 'X-WP-Total', (string) $query->found_posts );
		$response->header( 'X-WP-TotalPages', (string) $query->max_num_pages );
		return $response;
	}

	/**
	 * Get a flipbook.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function get_item( \WP_REST_Request $request ) {
		$post = Flipbook::get( $request['id'] );
		$data = Flipbook::to_array( $post );

		$data['meta']     = Flipbook::meta( $post->ID );
		$data['resolved'] = Flipbook::settings( $post->ID );
		$data['password'] = $post->post_password;
		return rest_ensure_response( $data );
	}

	/**
	 * Create from a finished upload session or a Media Library attachment.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function create_item( \WP_REST_Request $request ) {
		$stored = self::stored_document_from_request( $request );
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}
		$title = $request['title'] ? $request['title'] : self::title_from_filename( (string) ( $stored['original'] ?? '' ) ? $stored['original'] : $stored['name'] );
		$id    = wp_insert_post(
			array(
				'post_type'   => Post_Type::NAME,
				'post_title'  => $title,
				'post_status' => current_user_can( 'publish_afb_flipbooks' ) ? 'publish' : 'draft',
				'post_author' => get_current_user_id(),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			Storage::delete_dir( Storage::private_dir() . '/' . $stored['token'] );
			return $id;
		}
		self::attach_document( (int) $id, $stored );
		$response = rest_ensure_response( Flipbook::to_array( get_post( $id ) ) );
		$response->set_status( 201 );
		return $response;
	}

	/**
	 * Replace the PDF of an existing flipbook.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function replace_document( \WP_REST_Request $request ) {
		$post   = Flipbook::get( $request['id'] );
		$stored = self::stored_document_from_request( $request );
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}
		$old = Flipbook::document( $post->ID );
		Thumbnails::reset( $post->ID );
		self::attach_document( $post->ID, $stored );
		if ( ! empty( $old['token'] ) && Storage::valid_token( $old['token'] ) && $old['token'] !== $stored['token'] ) {
			Storage::delete_dir( Storage::private_dir() . '/' . $old['token'] );
		}
		return rest_ensure_response( Flipbook::to_array( get_post( $post->ID ) ) );
	}

	/**
	 * Resolve upload_id / attachment_id into a validated stored document.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	private static function stored_document_from_request( \WP_REST_Request $request ) {
		if ( ! current_user_can( 'upload_files' ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to upload files.', 'advercio-flipbook' ), array( 'status' => 403 ) );
		}
		if ( ! empty( $request['attachment_id'] ) ) {
			return self::import_attachment( (int) $request['attachment_id'] );
		}
		$upload_id = (string) $request['upload_id'];
		if ( ! Storage::valid_token( $upload_id ) ) {
			return new \WP_Error( 'afb_upload_invalid', __( 'Invalid upload session.', 'advercio-flipbook' ), array( 'status' => 400 ) );
		}
		return Upload_Manager::finalize( $upload_id );
	}

	/**
	 * Copy a Media Library PDF into private storage.
	 *
	 * @param int $attachment_id Attachment.
	 * @return array|\WP_Error
	 */
	private static function import_attachment( int $attachment_id ) {
		$att = get_post( $attachment_id );
		if ( ! $att || 'attachment' !== $att->post_type || ! current_user_can( 'edit_post', $attachment_id ) ) {
			return new \WP_Error( 'afb_attachment', __( 'Media item not found.', 'advercio-flipbook' ), array( 'status' => 404 ) );
		}
		$file = get_attached_file( $attachment_id );
		if ( ! $file || 'application/pdf' !== get_post_mime_type( $att ) || ! is_file( $file ) ) {
			return new \WP_Error( 'afb_attachment', __( 'The selected media item is not a PDF.', 'advercio-flipbook' ), array( 'status' => 415 ) );
		}
		$uploads = wp_upload_dir( null, false );
		if ( ! Storage::contained( $file, $uploads['basedir'] ) ) {
			return new \WP_Error( 'afb_attachment', __( 'Media item not found.', 'advercio-flipbook' ), array( 'status' => 404 ) );
		}
		$session = Upload_Manager::init( (int) filesize( $file ), basename( $file ) );
		if ( is_wp_error( $session ) ) {
			return $session;
		}
		$fh     = fopen( $file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$offset = 0;
		while ( $fh && ! feof( $fh ) ) {
			$buf = (string) fread( $fh, 4 * MB_IN_BYTES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			if ( '' === $buf ) {
				break;
			}
			$res = Upload_Manager::append( $session['upload_id'], $offset, $buf );
			if ( is_wp_error( $res ) ) {
				fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				Upload_Manager::discard( $session['upload_id'] );
				return $res;
			}
			$offset = $res['received'];
		}
		if ( $fh ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
		$stored = Upload_Manager::finalize( $session['upload_id'] );
		if ( ! is_wp_error( $stored ) ) {
			$stored['name'] = get_the_title( $att ) . '.pdf';
		}
		return $stored;
	}

	/**
	 * Store document meta on a post.
	 *
	 * @param int   $id     Post ID.
	 * @param array $stored Stored document.
	 */
	private static function attach_document( int $id, array $stored ): void {
		$old = Flipbook::document( $id );
		update_post_meta(
			$id,
			'_afb_document',
			array(
				'token'       => $stored['token'],
				'file'        => $stored['file'],
				'name'        => sanitize_file_name( $stored['name'] ),
				'original'    => Pdf_Delivery::clean_name( (string) ( $stored['original'] ?? $stored['name'] ) ),
				'ver'         => substr( $stored['token'], 0, 8 ),
				'thumb_token' => ! empty( $old['thumb_token'] ) ? $old['thumb_token'] : Storage::token( 12 ),
				'thumb_ext'   => $old['thumb_ext'] ?? '',
			)
		);
		$meta = Flipbook::meta( $id );
		update_post_meta(
			$id,
			'_afb_meta',
			array(
				'pages'   => (int) $stored['validation']['pages'],
				'width'   => $meta['width'],
				'height'  => $meta['height'],
				'size'    => (int) $stored['validation']['size'],
				'version' => $stored['validation']['version'],
				'active'  => $stored['validation']['active'],
				'info'    => array(),
			)
		);
		update_post_meta( $id, '_afb_status', Flipbook::STATUS_UPLOADED );
	}

	/**
	 * Human title from a file name.
	 *
	 * @param string $name File name.
	 * @return string
	 */
	private static function title_from_filename( string $name ): string {
		$t = trim( (string) preg_replace( '/\.pdf$/i', '', $name ) );
		// "my-catalog_2026" style names become words; names that already have spaces stay as typed.
		if ( false === strpos( $t, ' ' ) ) {
			$t = trim( (string) preg_replace( '/[_\-]+/', ' ', $t ) );
		}
		return '' !== $t ? $t : __( 'Untitled flipbook', 'advercio-flipbook' );
	}

	/**
	 * Update title/status/access/settings.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function update_item( \WP_REST_Request $request ) {
		$post   = Flipbook::get( $request['id'] );
		$update = array( 'ID' => $post->ID );
		if ( null !== $request['title'] ) {
			$update['post_title'] = '' !== $request['title'] ? $request['title'] : $post->post_title;
		}
		if ( null !== $request['status'] && $request['status'] !== $post->post_status ) {
			if ( in_array( $request['status'], array( 'publish', 'private' ), true ) && ! current_user_can( 'publish_afb_flipbooks' ) ) {
				return new \WP_Error( 'rest_cannot_publish', __( 'Sorry, you are not allowed to publish flipbooks.', 'advercio-flipbook' ), array( 'status' => 403 ) );
			}
			$update['post_status'] = $request['status'];
		}
		if ( null !== $request['password'] ) {
			$update['post_password'] = substr( $request['password'], 0, 255 );
		}
		if ( count( $update ) > 1 ) {
			$res = wp_update_post( wp_slash( $update ), true );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
		}
		if ( is_array( $request['categories'] ) ) {
			$tax = get_taxonomy( Categories::TAX );
			if ( ! $tax || ! current_user_can( $tax->cap->assign_terms ) ) {
				return new \WP_Error( 'rest_cannot_assign_term', __( 'Sorry, you are not allowed to assign categories.', 'advercio-flipbook' ), array( 'status' => 403 ) );
			}
			$ids = array();
			foreach ( $request['categories'] as $term_id ) {
				$term = get_term( absint( $term_id ), Categories::TAX );
				if ( ! $term instanceof \WP_Term ) {
					return new \WP_Error( 'rest_invalid_term', __( 'Unknown category.', 'advercio-flipbook' ), array( 'status' => 400 ) );
				}
				$ids[] = $term->term_id;
			}
			$res = wp_set_object_terms( $post->ID, array_values( array_unique( $ids ) ), Categories::TAX );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			if ( $ids ) {
				Categories::sync_cover_image( $post->ID );
			}
		}
		if ( null !== $request['access'] ) {
			update_post_meta( $post->ID, '_afb_access', 'logged_in' === $request['access'] ? 'logged_in' : 'public' );
		}
		if ( is_array( $request['settings'] ) ) {
			$clean = Settings::sanitize( $request['settings'], Settings::viewer_schema(), false );
			foreach ( array( 'logo', 'background_image' ) as $att_key ) {
				if ( ! empty( $clean[ $att_key ] ) && ! wp_attachment_is_image( $clean[ $att_key ] ) ) {
					$clean[ $att_key ] = 0;
				}
			}
			update_post_meta( $post->ID, '_afb_settings', $clean );
		}
		return self::get_item( $request );
	}

	/**
	 * Permanently delete flipbook + files + stats.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function delete_item( \WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( ! wp_delete_post( $id, true ) ) {
			return new \WP_Error( 'afb_delete', __( 'The flipbook could not be deleted.', 'advercio-flipbook' ), array( 'status' => 500 ) );
		}
		return rest_ensure_response(
			array(
				'deleted' => true,
				'id'      => $id,
			)
		);
	}

	/**
	 * Receive one thumbnail (multipart field "image").
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function upload_thumbnail( \WP_REST_Request $request ) {
		$files = $request->get_file_params();
		if ( empty( $files['image']['tmp_name'] ) || ! empty( $files['image']['error'] ) || ! is_uploaded_file( $files['image']['tmp_name'] ) ) {
			return new \WP_Error( 'afb_thumb_missing', __( 'No thumbnail received.', 'advercio-flipbook' ), array( 'status' => 400 ) );
		}
		$meta = Flipbook::meta( (int) $request['id'] );
		$page = (int) $request['page'];
		if ( $meta['pages'] > 0 && $page > $meta['pages'] ) {
			return new \WP_Error( 'afb_thumb_page', __( 'Invalid page number.', 'advercio-flipbook' ), array( 'status' => 400 ) );
		}
		$res = Thumbnails::save( (int) $request['id'], $page, $files['image']['tmp_name'] );
		return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
	}

	/**
	 * Processing state + metadata extracted by the browser.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function update_processing( \WP_REST_Request $request ) {
		$id   = (int) $request['id'];
		$meta = Flipbook::meta( $id );
		if ( null !== $request['pages'] && $request['pages'] > 0 ) {
			$meta['pages'] = (int) $request['pages'];
		}
		if ( null !== $request['width'] && null !== $request['height'] ) {
			$meta['width']  = round( (float) $request['width'], 2 );
			$meta['height'] = round( (float) $request['height'], 2 );
		}
		if ( is_array( $request['info'] ) ) {
			$info = array();
			foreach ( array( 'Title', 'Author', 'Subject', 'Keywords', 'Creator', 'Producer' ) as $k ) {
				if ( isset( $request['info'][ $k ] ) && is_scalar( $request['info'][ $k ] ) ) {
					$info[ $k ] = mb_substr( sanitize_text_field( (string) $request['info'][ $k ] ), 0, 300 );
				}
			}
			$meta['info']    = $info;
			$meta['outline'] = ! empty( $request['info']['hasOutline'] );
		}
		update_post_meta( $id, '_afb_meta', $meta );
		update_post_meta( $id, '_afb_status', $request['state'] );
		if ( Flipbook::STATUS_ERROR === $request['state'] ) {
			update_post_meta( $id, '_afb_error', (string) $request['error'] );
		} else {
			delete_post_meta( $id, '_afb_error' );
		}
		if ( Flipbook::STATUS_READY === $request['state'] ) {
			Thumbnails::rescan( $id );
		}
		return rest_ensure_response( Flipbook::to_array( get_post( $id ) ) );
	}

	/**
	 * Public analytics beacon.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function track( \WP_REST_Request $request ) {
		$post = Flipbook::get( $request['id'] );
		if ( ! $post || ! Flipbook::can_view( $post ) || 'publish' !== $post->post_status ) {
			return new \WP_Error( 'rest_not_found', __( 'Flipbook not found.', 'advercio-flipbook' ), array( 'status' => 404 ) );
		}
		$event    = $request['event'];
		$windows  = array(
			'view' => 30 * MINUTE_IN_SECONDS,
			'page' => 2,
		);
		$recorded = false;
		if ( Analytics::throttle( $post->ID, $event, $windows[ $event ] ?? 10 ) ) {
			$recorded = Analytics::record( $post->ID, $event );
		}
		return rest_ensure_response( array( 'recorded' => $recorded ) );
	}

	// Uploads.

	/**
	 * Start upload.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function upload_init( \WP_REST_Request $request ) {
		$res = Upload_Manager::init( (int) $request['size'], (string) $request['filename'] );
		return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
	}

	/**
	 * Receive a raw binary chunk (Content-Type: application/octet-stream).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function upload_chunk( \WP_REST_Request $request ) {
		$res = Upload_Manager::append( (string) $request['upload_id'], (int) $request['offset'], (string) $request->get_body() );
		return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
	}

	/**
	 * Upload progress (resume support).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function upload_status( \WP_REST_Request $request ) {
		$s = Upload_Manager::session( (string) $request['upload_id'] );
		if ( is_wp_error( $s ) ) {
			return $s;
		}
		return rest_ensure_response(
			array(
				'received' => $s['received'],
				'size'     => $s['size'],
			)
		);
	}

	/**
	 * Abort upload.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function upload_abort( \WP_REST_Request $request ) {
		$s = Upload_Manager::session( (string) $request['upload_id'] );
		if ( is_wp_error( $s ) ) {
			return $s;
		}
		Upload_Manager::discard( (string) $request['upload_id'] );
		return rest_ensure_response( array( 'deleted' => true ) );
	}

	// Stats & settings.

	/**
	 * Stats.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function stats( \WP_REST_Request $request ) {
		$days = (int) $request['days'];
		$fb   = (int) $request['flipbook'];
		if ( $fb && ! current_user_can( 'edit_post', $fb ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to view these stats.', 'advercio-flipbook' ), array( 'status' => 403 ) );
		}
		$top = array();
		foreach ( Analytics::top( $days, 10 ) as $row ) {
			$post = Flipbook::get( $row['id'] );
			if ( $post && current_user_can( 'edit_post', $post->ID ) ) {
				$row['title'] = get_the_title( $post );
				$row['cover'] = Flipbook::cover_url( $post->ID );
				$top[]        = $row;
			}
		}
		// Global totals only for users who can see all flipbooks.
		$scope = ( $fb || current_user_can( 'edit_others_afb_flipbooks' ) ) ? $fb : -1;
		if ( -1 === $scope ) {
			return rest_ensure_response(
				array(
					'totals' => array(),
					'series' => array(),
					'top'    => $top,
				)
			);
		}
		return rest_ensure_response(
			array(
				'totals' => Analytics::totals( $days, $scope ),
				'series' => array(
					'view'     => Analytics::series( 'view', $days, $scope ),
					'page'     => Analytics::series( 'page', $days, $scope ),
					'download' => Analytics::series( 'download', $days, $scope ),
				),
				'top'    => $top,
			)
		);
	}

	/**
	 * Settings payload.
	 *
	 * @return \WP_REST_Response
	 */
	public static function get_settings() {
		$all   = Settings::all();
		$roles = array();
		foreach ( wp_roles()->role_objects as $name => $role ) {
			if ( 'administrator' === $name || ! $role->has_cap( 'edit_posts' ) ) {
				continue;
			}
			$roles[ $name ] = array(
				'label'  => translate_user_role( wp_roles()->role_names[ $name ] ?? $name ),
				'access' => Post_Type::role_access( $role ),
			);
		}
		$viewer = $all['viewer'];
		unset( $all['viewer'] );
		return rest_ensure_response(
			array(
				'options' => $all,
				'viewer'  => $viewer,
				'roles'   => $roles,
			)
		);
	}

	/**
	 * Save settings.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function save_settings( \WP_REST_Request $request ) {
		$input = is_array( $request['options'] ) ? $request['options'] : array();
		if ( is_array( $request['viewer'] ) ) {
			$input['viewer'] = $request['viewer'];
		}
		$old_share = (bool) Settings::get( 'share_page' );
		Settings::save( $input );
		if ( (bool) Settings::get( 'share_page' ) !== $old_share ) {
			update_option( 'advercio_flipbook_flush', 1, false );
		}
		if ( is_array( $request['roles'] ) && current_user_can( 'promote_users' ) ) {
			foreach ( $request['roles'] as $role => $level ) {
				$role = sanitize_key( $role );
				if ( in_array( $level, array( 'none', 'own', 'all' ), true ) && get_role( $role ) && get_role( $role )->has_cap( 'edit_posts' ) ) {
					Post_Type::set_role_access( $role, $level );
				}
			}
		}
		return self::get_settings();
	}
}
