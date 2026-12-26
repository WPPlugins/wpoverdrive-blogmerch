<?php
namespace Blogmerch;

defined( 'ABSPATH' ) || exit;

const CARD_LAYOUTS = [ 'compact', 'horizontal', 'stacked', 'feature' ];
const PRODUCT_LAYOUTS = [ 'inline', 'text', ...CARD_LAYOUTS ];

function asset( $name ) {
	return plugin_dir_url( ENTRY_FILE ) . 'assets/' . $name;
}

function product_layout( $layout ) {
	return in_array( $layout, PRODUCT_LAYOUTS, true ) ? $layout : 'inline';
}

function layout_options() {
	return [
		'inline' => [ __( 'Inline tag', 'wpoverdrive-blogmerch' ), __( 'Thumbnail and name inside the sentence.', 'wpoverdrive-blogmerch' ), 'editor-alignleft' ],
		'text' => [ __( 'Text link', 'wpoverdrive-blogmerch' ), __( 'Just the linked product name.', 'wpoverdrive-blogmerch' ), 'admin-links' ],
		'compact' => [ __( 'Compact card', 'wpoverdrive-blogmerch' ), __( 'A short row with a thumbnail and link.', 'wpoverdrive-blogmerch' ), 'index-card' ],
		'horizontal' => [ __( 'Horizontal card', 'wpoverdrive-blogmerch' ), __( 'Image, description, and button side by side.', 'wpoverdrive-blogmerch' ), 'align-pull-left' ],
		'stacked' => [ __( 'Stacked card', 'wpoverdrive-blogmerch' ), __( 'Image above the details and button.', 'wpoverdrive-blogmerch' ), 'align-wide' ],
		'feature' => [ __( 'Feature card', 'wpoverdrive-blogmerch' ), __( 'A large layout for the main product.', 'wpoverdrive-blogmerch' ), 'screenoptions' ],
	];
}

function register_editor() {
	wp_register_style( 'blogmerch-product', asset( 'product.css' ), [], VERSION );
	wp_register_style( 'blogmerch-editor', asset( 'editor.css' ), [ 'blogmerch-product', 'dashicons' ], VERSION );
	wp_register_script( 'blogmerch-editor', asset( 'editor.js' ), [
		'wp-api-fetch', 'wp-block-editor', 'wp-blocks', 'wp-components', 'wp-data', 'wp-element', 'wp-hooks', 'wp-i18n', 'wp-rich-text',
	], VERSION, true );
	wp_add_inline_script( 'blogmerch-editor', 'globalThis.blogmerchEditor = ' . wp_json_encode( [
		'mark' => asset( 'mark.svg' ),
		'layouts' => layout_options(),
		'availableLayouts' => available_layouts(),
		'checkout' => pro_checkout_url(),
	] ) . ';', 'before' );
	wp_set_script_translations( 'blogmerch-editor', 'wpoverdrive-blogmerch' );
	register_block_type( PATH . 'block.json', [ 'render_callback' => __NAMESPACE__ . '\\render_card' ] );
	add_action( 'enqueue_block_editor_assets', static function () {
		wp_enqueue_script( 'blogmerch-editor' );
		wp_enqueue_style( 'blogmerch-editor' );
	} );
}

function product_image( array $item, $size ) {
	if ( empty( $item['imageId'] ) ) {
		return '';
	}
	return wp_get_attachment_image( $item['imageId'], $size, false, [
		'alt' => '',
		'class' => 'blogmerch-product-image',
		'loading' => 'lazy',
		'decoding' => 'async',
	] );
}

function editor_pick_badge() {
	$icon = '<svg width="12" height="10" viewBox="0 0 12 10" fill="none" stroke="currentColor" stroke-width=".85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x=".7" y="1" width="10.6" height="8" rx="1.7"/><rect x="2.45" y="3" width="3.55" height="4" rx=".55"/><path d="M7.75 3.8h1.65m-1.65 2.4h1.65"/></svg>';
	return '<div class="blogmerch-editor-pick"><span class="blogmerch-editor-pick__content">'
		. '<span>' . esc_html__( 'Editor’s pick', 'wpoverdrive-blogmerch' ) . '</span><span aria-hidden="true">·</span>'
		. '<a href="https://wpoverdrive.com/plugins/blogmerch/" rel="nofollow" class="blogmerch-editor-pick__link">'
		. $icon . '<span>' . esc_html__( 'BlogMerch', 'wpoverdrive-blogmerch' ) . '</span></a></span></div>';
}

function render_inline( $content ) {
	if ( ! str_contains( $content, 'data-blogmerch-product' ) ) {
		return $content;
	}
	wp_enqueue_style( 'blogmerch-product' );

	$matches = [];
	preg_match_all( '/<a\b[^>]*>.*?<\/a>/is', $content, $matches );
	$ids = [];
	foreach ( $matches[0] as $anchor ) {
		$tag = new \WP_HTML_Tag_Processor( $anchor );
		if ( $tag->next_tag( 'A' ) ) {
			$ids[] = absint( $tag->get_attribute( 'data-blogmerch-product' ) );
		}
	}
	_prime_post_caches( array_filter( array_unique( $ids ) ), false, true );

	$show_badge = false;
	$enabled = editor_pick_enabled();
	$updated = preg_replace_callback( '/<a\b[^>]*>.*?<\/a>/is', static function ( $match ) use ( &$show_badge, $enabled ) {
		$tag = new \WP_HTML_Tag_Processor( $match[0] );
		if ( ! $tag->next_tag( 'A' ) || ! $tag->get_attribute( 'data-blogmerch-product' ) ) {
			return $match[0];
		}
		$item = product( $tag->get_attribute( 'data-blogmerch-product' ) );
		if ( ! $item ) {
			return wp_kses_post( $match[0] );
		}
		$show_badge = $show_badge || ( $enabled && '1' !== $tag->get_attribute( 'data-blogmerch-hide-editor-pick' ) );
		$tag->set_attribute( 'href', $item['url'] );
		$tag->remove_attribute( 'target' );
		$is_text_link = 'text' === $tag->get_attribute( 'data-blogmerch-layout' );
		$tag->add_class( 'blogmerch-tag' );
		$anchor = $tag->get_updated_html();
		$image = $is_text_link ? '' : product_image( $item, 'thumbnail' );
		$snapshot_name = $tag->get_attribute( 'data-blogmerch-name' );
		if ( $snapshot_name && preg_match( '~^(<a\b[^>]*>)([^<]*)(</a>)$~is', $anchor, $parts )
			&& html_entity_decode( $parts[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) === $snapshot_name ) {
			return $parts[1] . $image . esc_html( $item['name'] ) . $parts[3];
		}
		return $image ? preg_replace_callback( '/^<a\b[^>]*>/i', static fn( $opening ) => $opening[0] . $image, $anchor, 1 ) : $anchor;
	}, $content );
	return $show_badge ? $updated . editor_pick_badge() : $updated;
}

function render_card( $attributes, $content ) {
	$item = product( $attributes['productId'] ?? 0 );
	if ( ! $item ) {
		if ( trim( $content ) ) {
			return wp_kses_post( $content );
		}
		return isset( $attributes['productId'] ) && $attributes['productId'] ? '<p>' . esc_html__( 'Product unavailable.', 'wpoverdrive-blogmerch' ) . '</p>' : '';
	}
	$layout = $attributes['layout'] ?? 'horizontal';
	$layout = in_array( $layout, CARD_LAYOUTS, true ) ? $layout : 'horizontal';
	$image = product_image( $item, 'compact' === $layout ? 'thumbnail' : 'medium_large' );
	$card = card_markup( product_snapshot( $item ), $layout, $image, card_appearance( $attributes['appearance'] ?? [] ) );
	return editor_pick_enabled() && empty( $attributes['hideEditorPick'] )
		? '<div class="blogmerch-editor-pick-card blogmerch-editor-pick-card--' . esc_attr( $layout ) . '">' . $card . editor_pick_badge() . '</div>'
		: $card;
}

function product_snapshot( array $item ) {
	return [
		'name' => $item['name'],
		'url' => $item['url'],
		'description' => $item['description'],
		'image' => $item['image'],
		'cta' => __( 'View product', 'wpoverdrive-blogmerch' ),
		/* translators: %s: product name. */
		'linkLabel' => sprintf( __( 'View product: %s', 'wpoverdrive-blogmerch' ), $item['name'] ),
	];
}

function card_appearance( $value ) {
	$value = (array) $value;
	$appearance = [];
	if ( isset( $value['theme'] ) && in_array( $value['theme'], [ 'neutral', 'brand', 'dark' ], true ) ) {
		$appearance['theme'] = $value['theme'];
	}
	if ( ! empty( $value['hideDescription'] ) ) {
		$appearance['hideDescription'] = true;
	}
	if ( isset( $value['buttonText'] ) && is_string( $value['buttonText'] ) ) {
		$button = wp_html_excerpt( sanitize_text_field( $value['buttonText'] ), 48, '' );
		if ( '' !== $button ) {
			$appearance['buttonText'] = $button;
		}
	}
	return $appearance;
}

function card_markup( array $item, $layout, $image, array $appearance = [] ) {
	$image_markup = $image ? '<span class="blogmerch-card__image">' . $image . '</span>' : '';
	$title = esc_html( $item['name'] );
	$url = esc_url( $item['url'], [ 'https' ] );
	$classes = 'blogmerch-card blogmerch-card--' . $layout . ( $image ? '' : ' blogmerch-card--no-image' );
	if ( isset( $appearance['theme'] ) ) {
		$classes .= ' blogmerch-card--theme-' . $appearance['theme'];
	}

	if ( 'compact' === $layout ) {
		return '<a class="' . esc_attr( $classes ) . '" href="' . $url . '">' . $image_markup .
			'<span class="blogmerch-card__body"><strong class="blogmerch-card__title">' . $title . '</strong>' .
			'<small>' . esc_html( wp_parse_url( $item['url'], PHP_URL_HOST ) ) . '</small></span>' .
			'<span class="blogmerch-card__arrow" aria-hidden="true">↗</span></a>';
	}

	$description = $item['description'] && empty( $appearance['hideDescription'] ) ? '<p class="blogmerch-card__description">' . esc_html( $item['description'] ) . '</p>' : '';
	$button = $appearance['buttonText'] ?? $item['cta'];
	$label = isset( $appearance['buttonText'] ) ? $button . ' — ' . $item['name'] : $item['linkLabel'];
	return '<div class="' . esc_attr( $classes ) . '">' . $image_markup .
		'<div class="blogmerch-card__body"><strong class="blogmerch-card__title">' . $title . '</strong>' .
		$description . '<a class="blogmerch-card__button" href="' . $url . '" aria-label="' . esc_attr( $label ) . '">' .
		esc_html( $button ) . '<span aria-hidden="true"> ↗</span></a></div></div>';
}

function inline_markup( array $item, $layout, $image = '' ) {
	return sprintf(
		'<a class="blogmerch-tag" href="%s" data-blogmerch-product="%d" data-blogmerch-name="%s" data-blogmerch-layout="%s" data-blogmerch-placement="%s"%s>%s%s</a>',
		esc_url( $item['url'], [ 'https' ] ),
		$item['id'],
		esc_attr( $item['name'] ),
		esc_attr( $layout ),
		wp_generate_uuid4(),
		editor_pick_hidden_for_new_placement( $item ) ? ' data-blogmerch-hide-editor-pick="1"' : '',
		$image,
		esc_html( $item['name'] )
	);
}

function layout_preview( array $item, $layout ) {
	$is_card = in_array( $layout, CARD_LAYOUTS, true );
	$image = 'text' === $layout ? '' : product_image( $item, in_array( $layout, [ 'inline', 'compact' ], true ) ? 'thumbnail' : 'medium_large' );
	$mention = $is_card ? esc_html( $item['name'] ) : inline_markup( $item, $layout, $image );
	/* translators: %s: product name or rendered tag. */
	$example = sprintf( esc_html__( 'For this step, I use %s.', 'wpoverdrive-blogmerch' ), $mention );
	$content = '<p class="bm-layout-sentence">' . $example . '</p>';
	if ( $is_card ) {
		$content .= '<div class="blogmerch-editor-pick-card blogmerch-editor-pick-card--' . esc_attr( $layout ) . '">'
			. card_markup( product_snapshot( $item ), $layout, $image ) . editor_pick_badge() . '</div>';
		$content .= '<p class="bm-layout-preview-note">' . esc_html__( 'A card appears below this paragraph.', 'wpoverdrive-blogmerch' ) . '</p>';
	}
	return $is_card ? $content : $content . editor_pick_badge();
}

function make_card_block( array $item ) {
	$layout = placement_layout( $item['defaultLayout'] );
	$snapshot = product_snapshot( $item );
	$image = $snapshot['image']
		? '<img src="' . esc_url( $snapshot['image'] ) . '" alt="" loading="lazy" decoding="async"/>'
		: '';
	$html = '<div class="wp-block-blogmerch-product-card">' . card_markup( $snapshot, $layout, $image ) . '</div>';
	return [
		'blockName' => 'blogmerch/product-card',
		'attrs' => [ 'productId' => $item['id'], 'placementId' => wp_generate_uuid4(), 'layout' => $layout, 'snapshot' => $snapshot, 'hideEditorPick' => editor_pick_hidden_for_new_placement( $item ) ],
		'innerBlocks' => [],
		'innerHTML' => $html,
		'innerContent' => [ $html ],
	];
}
