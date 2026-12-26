<?php
namespace Blogmerch;

defined( 'ABSPATH' ) || exit;

const FREE_LAYOUTS = [ 'inline', 'text', 'compact', 'horizontal' ];

function editor_pick_enabled() {
	return ! EDITOR_PICK_REQUIRES_OPT_IN || '1' === (string) get_option( 'blogmerch_editor_pick_badge', '0' );
}

function can_hide_editor_pick() {
	return (bool) apply_filters( 'blogmerch_can_hide_editor_pick', false );
}

function editor_pick_hidden_for_new_placement( array $item ) {
	return can_hide_editor_pick() && ! empty( $item['hideEditorPick'] );
}

function available_layouts() {
	$extended = (array) apply_filters( 'blogmerch_creation_layouts_v1', FREE_LAYOUTS );
	return array_values( array_intersect( PRODUCT_LAYOUTS, array_merge( FREE_LAYOUTS, $extended ) ) );
}

function can_create_layout( $layout ) {
	return in_array( $layout, available_layouts(), true );
}

function placement_layout( $layout ) {
	return can_create_layout( $layout ) ? $layout : 'inline';
}

function pro_checkout_url() {
	return storefront_url( (string) apply_filters( 'blogmerch_pro_checkout_url', 'https://wpoverdrive.com/plugins/blogmerch/#pricing' ) );
}

function restricted_layout_counts( $content ) {
	$counts = [];
	$blocks = parse_blocks( $content );
	while ( $blocks ) {
		$block = array_pop( $blocks );
		array_push( $blocks, ...$block['innerBlocks'] );
		if ( 'blogmerch/product-card' !== $block['blockName'] ) {
			continue;
		}
		$attrs = $block['attrs'];
		$id = absint( $attrs['productId'] ?? 0 );
		$layout = product_layout( $attrs['layout'] ?? 'horizontal' );
		$appearance = card_appearance( $attrs['appearance'] ?? [] );
		if ( $id && ( ! can_create_layout( $layout ) || $appearance ) ) {
			$placement = $attrs['placementId'] ?? '';
			$key = wp_json_encode( [ $layout, $placement ?: $id, $appearance ] );
			$counts[ $key ] = ( $counts[ $key ] ?? 0 ) + 1;
		}
	}
	return $counts;
}

function can_save_layouts( $content, $post_id ) {
	if ( ! str_contains( $content, 'wp:blogmerch/product-card' ) || available_layouts() === PRODUCT_LAYOUTS ) {
		return true;
	}
	$added = restricted_layout_counts( $content );
	if ( ! $added ) {
		return true;
	}
	$before = $post_id ? restricted_layout_counts( (string) get_post_field( 'post_content', $post_id, 'raw' ) ) : [];
	foreach ( $added as $key => $count ) {
		if ( $count > ( $before[ $key ] ?? 0 ) ) {
			return false;
		}
	}
	return true;
}

function register_layout_guards() {
	foreach ( get_post_types( [ 'show_in_rest' => true ] ) as $type ) {
		add_filter( 'rest_pre_insert_' . $type, static function ( $prepared, $request ) {
			if ( ! is_wp_error( $prepared ) && isset( $prepared->post_content ) &&
				! can_save_layouts( $prepared->post_content, absint( $request['id'] ) ) ) {
				return new \WP_Error( 'blogmerch_pro_layout', __( 'Choose an available layout before saving. New premium cards require the Pro add-on.', 'wpoverdrive-blogmerch' ), [ 'status' => 403 ] );
			}
			return $prepared;
		}, 10, 2 );
	}
}

function protect_legacy_layouts( $empty, array $postarr ) {
	if ( $empty || 'revision' === ( $postarr['post_type'] ?? '' ) ) {
		return $empty;
	}
	return ! can_save_layouts( wp_unslash( $postarr['post_content'] ?? '' ), absint( $postarr['ID'] ?? 0 ) );
}
