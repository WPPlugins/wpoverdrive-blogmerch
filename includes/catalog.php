<?php
namespace Blogmerch;

defined( 'ABSPATH' ) || exit;

function register_catalog() {
	register_post_type( PRODUCT, [
		'label' => __( 'Products in Blog', 'wpoverdrive-blogmerch' ),
		'public' => false,
		'show_ui' => false,
		'show_in_rest' => false,
		'supports' => [ 'title' ],
	] );
}

function storefront_url( $url ) {
	$url = trim( (string) $url );
	if ( strlen( $url ) > 2048 || ! filter_var( $url, FILTER_VALIDATE_URL ) || preg_match( '/[[:cntrl:]\\\\]/', $url ) ) {
		return '';
	}
	$parts = wp_parse_url( $url );
	if ( ! $parts || strtolower( $parts['scheme'] ?? '' ) !== 'https' || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
		return '';
	}
	return $url;
}

function url_key( $url ) {
	return hash( 'sha256', preg_replace_callback( '~^https://[^/?#]+~i', static fn( $match ) => strtolower( $match[0] ), $url ) );
}

function search_key( $value ) {
	return strtolower( remove_accents( (string) $value, 'vi_VN' ) );
}

function product( $id, $include_image_url = true ) {
	$post = get_post( (int) $id );
	if ( ! $post || PRODUCT !== $post->post_type || ! in_array( $post->post_status, [ 'publish', 'private' ], true ) ) {
		return null;
	}
	$data = get_post_meta( $post->ID, '_blogmerch_product', true );
	if ( ! is_array( $data ) || ! storefront_url( $data['url'] ?? '' ) ) {
		return null;
	}
	$image_id = (int) ( $data['imageId'] ?? 0 );
	return [
		'id' => $post->ID,
		'name' => $post->post_title,
		'url' => $data['url'],
		'description' => $data['description'] ?? '',
		'defaultLayout' => product_layout( get_post_meta( $post->ID, '_blogmerch_default_layout', true ) ),
		'hideEditorPick' => can_hide_editor_pick() && '1' === get_post_meta( $post->ID, '_blogmerch_hide_editor_pick', true ),
		'imageId' => $image_id,
		'image' => $include_image_url && $image_id ? ( wp_get_attachment_image_url( $image_id, 'medium' ) ?: '' ) : '',
		'archived' => 'private' === $post->post_status,
		'modified' => get_post_modified_time( get_option( 'date_format' ), false, $post, true ),
		'manualImage' => ! empty( $data['manualImage'] ),
		'manualDescription' => ! empty( $data['manualDescription'] ),
	];
}

function query_products( $search = '', $status = 'all', $page = 1, $per_page = 20, $sort = 'modified' ) {
	$args = [
		'post_type' => PRODUCT,
		'post_status' => [ 'active' => 'publish', 'archived' => 'private' ][ $status ] ?? [ 'publish', 'private' ],
		'fields' => 'ids',
		'paged' => max( 1, (int) $page ),
		'posts_per_page' => min( 60, max( 1, (int) $per_page ) ),
		'orderby' => 'title' === $sort ? [ 'title' => 'ASC', 'ID' => 'ASC' ] : [ 'modified' => 'DESC', 'ID' => 'DESC' ],
	];
	if ( '' !== trim( $search ) ) {
		$args['meta_query'] = [ [
			'key' => '_blogmerch_search',
			'value' => search_key( trim( $search ) ),
			'compare' => 'LIKE',
		] ];
	}
	return new \WP_Query( $args );
}

function serialize_products( array $ids ) {
	_prime_post_caches( $ids, false, true );
	return array_values( array_filter( array_map( __NAMESPACE__ . '\\product', $ids ) ) );
}

function catalog_products( $status = 'publish' ) {
	$posts = get_posts( [
		'post_type' => PRODUCT,
		'post_status' => $status,
		'posts_per_page' => -1,
		'orderby' => [ 'title' => 'ASC', 'ID' => 'ASC' ],
		'update_post_term_cache' => false,
	] );

	return array_values( array_filter( array_map( static fn( $post ) => product( $post->ID, false ), $posts ) ) );
}

function save_product( array $input, $id ) {
	if ( ! current_user_can( MANAGE ) ) {
		return new \WP_Error( 'forbidden', __( 'You cannot edit the product library.', 'wpoverdrive-blogmerch' ) );
	}
	$old = $id ? product( $id ) : null;
	if ( $id && ! $old ) {
		return new \WP_Error( 'missing', __( 'This product is no longer in the library.', 'wpoverdrive-blogmerch' ) );
	}

	$name = sanitize_text_field( $input['name'] ?? '' );
	$url  = storefront_url( $input['url'] ?? '' );
	if ( '' === $name ) {
		return new \WP_Error( 'name', __( 'Enter a product name.', 'wpoverdrive-blogmerch' ) );
	}
	if ( '' === $url ) {
		return new \WP_Error( 'url', __( 'Enter a valid HTTPS product link.', 'wpoverdrive-blogmerch' ) );
	}

	$hash = url_key( $url );
	global $wpdb;
	$lock = 'bm_' . substr( hash( 'sha256', $wpdb->posts . $hash ), 0, 56 );
	if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 3)', $lock ) ) ) {
		return new \WP_Error( 'busy', __( 'The product library is busy. Try saving again.', 'wpoverdrive-blogmerch' ) );
	}
	try {
		$matches = get_posts( [
			'post_type' => PRODUCT,
			'post_status' => [ 'publish', 'private' ],
			'fields' => 'ids',
			'numberposts' => 1,
			'post__not_in' => $id ? [ (int) $id ] : [],
			'meta_key' => '_blogmerch_url_key',
			'meta_value' => $hash,
		] );
		if ( $matches ) {
			return new \WP_Error( 'duplicate_url', __( 'This product link is already saved.', 'wpoverdrive-blogmerch' ), (int) $matches[0] );
		}

		$image_id = absint( $input['imageId'] ?? $old['imageId'] ?? 0 );
		if ( $image_id && ! wp_attachment_is_image( $image_id ) ) {
			return new \WP_Error( 'image', __( 'Choose an image from the Media Library.', 'wpoverdrive-blogmerch' ) );
		}
		$manual_image = ! empty( $input['manualImage'] ?? $old['manualImage'] ?? false );
		$manual_description = ! empty( $input['manualDescription'] ?? $old['manualDescription'] ?? false );
		$changed_url = ! $old || $old['url'] !== $url;
		$refresh = $changed_url || ! empty( $input['refresh'] );
		$description = sanitize_textarea_field( $input['description'] ?? $old['description'] ?? '' );
		$preview = $input['preview'] ?? [];
		if ( $refresh && ! $manual_description ) {
			$description = sanitize_textarea_field( $preview['description'] ?? '' );
		}
		if ( $refresh && ! $manual_image ) {
			$image_id = isset( $preview['image'] ) ? import_preview_image( $preview['image'], $name ) : ( $changed_url ? 0 : $image_id );
		}
		$description = wp_html_excerpt( $description, 360, '' );
		$stored = wp_insert_post( wp_slash( [
			'ID' => (int) $id,
			'post_type' => PRODUCT,
			'post_status' => ! empty( $old['archived'] ) ? 'private' : 'publish',
			'post_title' => $name,
			'meta_input' => [
				'_blogmerch_product' => [
					'url' => $url,
					'description' => $description,
					'imageId' => $image_id,
					'manualImage' => $manual_image,
					'manualDescription' => $manual_description,
				],
				'_blogmerch_url_key' => $hash,
				'_blogmerch_search' => search_key( $name . ' ' . $url ),
			],
		] ), true );
		if ( ! is_wp_error( $stored ) ) {
			do_action( 'blogmerch_product_updated', $stored );
		}
		return $stored;
	} finally {
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
	}
}

function set_archived( $id, $archived ) {
	if ( ! current_user_can( MANAGE ) || ! product( $id ) ) {
		return false;
	}
	$result = wp_update_post( [ 'ID' => (int) $id, 'post_status' => $archived ? 'private' : 'publish' ], true );
	if ( ! is_wp_error( $result ) ) {
		do_action( 'blogmerch_product_updated', $id );
		return true;
	}
	return false;
}

function register_routes() {
	$can_tag = static fn() => current_user_can( 'edit_posts' ) || current_user_can( 'edit_pages' );
	register_rest_route( 'blogmerch/v1', '/products', [
		'methods' => 'GET',
		'permission_callback' => $can_tag,
		'args' => [
			'q' => [ 'type' => 'string', 'default' => '' ],
			'page' => [ 'type' => 'integer', 'minimum' => 1, 'default' => 1 ],
		],
		'callback' => static function ( \WP_REST_Request $request ) {
			$search = wp_html_excerpt( wp_check_invalid_utf8( $request['q'] ), 250, '' );
			$query = query_products( $search, 'active', absint( $request['page'] ), 12 );
			return [ 'items' => serialize_products( $query->posts ), 'total' => (int) $query->found_posts ];
		},
	] );
	register_rest_route( 'blogmerch/v1', '/products/(?P<id>\d+)', [
		'methods' => 'GET',
		'permission_callback' => $can_tag,
		'callback' => static function ( \WP_REST_Request $request ) {
			$item = product( absint( $request['id'] ) );
			if ( ! $item || ( $item['archived'] && ! current_user_can( MANAGE ) ) ) {
				return new \WP_Error( 'not_found', __( 'Product unavailable.', 'wpoverdrive-blogmerch' ), [ 'status' => 404 ] );
			}
			return $item;
		},
	] );
	register_rest_route( 'blogmerch/v1', '/products/(?P<id>\d+)/default-layout', [
		[
			'methods' => \WP_REST_Server::READABLE,
			'permission_callback' => static fn() => current_user_can( MANAGE ),
			'callback' => static function ( \WP_REST_Request $request ) {
				$item = product( $request['id'] );
				if ( ! $item ) {
					return new \WP_Error( 'not_found', __( 'Product unavailable.', 'wpoverdrive-blogmerch' ), [ 'status' => 404 ] );
				}
				$previews = [];
				foreach ( PRODUCT_LAYOUTS as $layout ) {
					$previews[ $layout ] = layout_preview( $item, $layout );
				}
				return new \WP_REST_Response(
					[ 'layout' => $item['defaultLayout'], 'previews' => $previews, 'availableLayouts' => available_layouts(),
						'editorPickEnabled' => editor_pick_enabled(),
						'showEditorPick' => editor_pick_enabled() && ! editor_pick_hidden_for_new_placement( $item ),
						'canHideEditorPick' => can_hide_editor_pick(),
					],
					200,
					[ 'Cache-Control' => 'private, no-store' ]
				);
			},
		],
		[
			'methods' => \WP_REST_Server::CREATABLE,
			'permission_callback' => static fn() => current_user_can( MANAGE ),
			'args' => [
				'layout' => [ 'type' => 'string', 'required' => true, 'enum' => PRODUCT_LAYOUTS ],
				'showEditorPick' => [ 'type' => 'boolean' ],
			],
			'callback' => static function ( \WP_REST_Request $request ) {
				if ( ! can_create_layout( $request['layout'] ) ) {
					return new \WP_Error( 'blogmerch_pro_layout', __( 'This layout requires the Pro add-on.', 'wpoverdrive-blogmerch' ), [ 'status' => 403 ] );
				}
				$item = product( $request['id'], false );
				if ( ! $item ) {
					return new \WP_Error( 'not_found', __( 'Product unavailable.', 'wpoverdrive-blogmerch' ), [ 'status' => 404 ] );
				}
				$show_badge = $request->get_param( 'showEditorPick' );
				if ( null !== $show_badge && ( ! can_hide_editor_pick() || ! editor_pick_enabled() ) ) {
					return new \WP_Error(
						'blogmerch_editor_pick_unavailable',
						__( 'This setting requires the Pro add-on and site-wide badge opt-in.', 'wpoverdrive-blogmerch' ),
						[ 'status' => 403 ]
					);
				}
				update_post_meta( $item['id'], '_blogmerch_default_layout', $request['layout'] );
				if ( $request['layout'] !== product_layout( get_post_meta( $item['id'], '_blogmerch_default_layout', true ) ) ) {
					return new \WP_Error( 'layout_save_failed', __( 'Could not save the default layout. Try again.', 'wpoverdrive-blogmerch' ), [ 'status' => 500 ] );
				}
				if ( null !== $show_badge ) {
					$hidden = $show_badge ? '0' : '1';
					update_post_meta( $item['id'], '_blogmerch_hide_editor_pick', $hidden );
					if ( $hidden !== get_post_meta( $item['id'], '_blogmerch_hide_editor_pick', true ) ) {
						return new \WP_Error( 'editor_pick_save_failed', __( 'Could not save the badge setting. Try again.', 'wpoverdrive-blogmerch' ), [ 'status' => 500 ] );
					}
				}
				return [ 'layout' => $request['layout'] ];
			},
		],
	] );
	register_rest_route( 'blogmerch/v1', '/preview', [
		'methods' => 'POST',
		'permission_callback' => static fn() => current_user_can( MANAGE ),
		'args' => [
			'url' => [ 'type' => 'string', 'required' => true ],
			'consent' => [ 'type' => 'boolean', 'required' => true, 'enum' => [ true ] ],
		],
		'callback' => static fn( \WP_REST_Request $r ) => editor_product_details( storefront_url( $r['url'] ) ),
	] );
}
