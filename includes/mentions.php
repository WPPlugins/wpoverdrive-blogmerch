<?php
namespace Blogmerch;

defined( 'ABSPATH' ) || exit;

const MENTION_WORD = "~[\\p{L}\\p{M}\\p{N}_]+(?:[.'’][\\p{L}\\p{M}\\p{N}_]+)*(?:\\+{1,2}|#)?|[+&/]~u";
const MENTION_EXCLUDED_TAGS = [ 'A', 'CODE', 'PRE', 'BUTTON', 'SELECT', 'TEMPLATE', 'SVG', 'MATH' ];

function mention_key( array $words ) {
	$value = str_replace( '’', "'", search_key( implode( ' ', $words ) ) );
	return function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : $value;
}

function mention_catalog() {
	$names = [];
	foreach ( catalog_products( [ 'publish', 'private' ] ) as $item ) {
		preg_match_all( MENTION_WORD, $item['name'], $words );
		$key = mention_key( $words[0] );
		if ( '' !== $key ) {
			$names[ $key ][] = $item;
		}
	}
	return $names;
}

function mention_candidates( $tail, $max_words ) {
	preg_match_all( MENTION_WORD, $tail, $matches, PREG_OFFSET_CAPTURE );
	$candidates = [];
	$words = [];
	$end = 0;
	foreach ( $matches[0] as [ $word, $start ] ) {
		// Spaces and variant separators belong to names. Sentence punctuation ends a mention.
		if ( ! preg_match( '/^[\h\p{Pd}·]*$/u', substr( $tail, $end, $start - $end ) ) ) {
			break;
		}
		$end = $start + strlen( $word );
		$words[] = $word;
		$candidates[ mention_key( $words ) ] = $end;
		if ( count( $words ) === $max_words ) {
			break;
		}
	}
	return $candidates;
}

function nearest_mention( array $candidates, array $names ) {
	$by_count = [];
	foreach ( $candidates as $key => $end ) {
		$by_count[ substr_count( $key, ' ' ) ] = (string) $key;
	}
	$best = [];
	$best_distance = PHP_INT_MAX;
	foreach ( $names as $name => $items ) {
		$key = $by_count[ substr_count( $name, ' ' ) ] ?? '';
		$length = strlen( $key );
		if ( $length < 5 || preg_replace( '/\D+/', ' ', $key ) !== preg_replace( '/\D+/', ' ', $name ) ) {
			continue;
		}
		$distance = levenshtein( $key, $name );
		$limit = $length >= 9 ? 2 : 1;
		if ( $distance > $limit || $distance > $best_distance ) {
			continue;
		}
		if ( $distance < $best_distance ) {
			$best = [];
			$best_distance = $distance;
		}
		foreach ( $items as $item ) {
			$best[] = [ $item, $candidates[ $key ] ];
		}
	}
	return count( $best ) === 1 ? $best[0] : null;
}

function resolve_mentions( $text, array $names, $editing = false ) {
	if ( ! $names ) {
		return [];
	}
	$max_words = max( array_map( static fn( $name ) => substr_count( $name, ' ' ) + 1, array_keys( $names ) ) );
	$resolved = [];
	preg_match_all( '~(?<![^\s([{“"‘\x27,;:])@\h*\+?\h*(?=[\p{L}\p{N}])~u', $text, $markers, PREG_OFFSET_CAPTURE );
	foreach ( $markers[0] as $index => [ $marker, $start ] ) {
		$name_start = $start + strlen( $marker );
		$limit = $markers[0][ $index + 1 ][1] ?? strlen( $text );
		$tail = substr( $text, $name_start, $limit - $name_start );
		$candidates = mention_candidates( $tail, $max_words );
		$last_key = array_key_last( $candidates );
		if ( $editing && null !== $last_key && $limit === strlen( $text ) && '' === trim( substr( $tail, $candidates[ $last_key ] ) ) ) {
			// A shorter name can also be the start of a longer variant still being typed.
			foreach ( $names as $key => $items ) {
				if ( $key !== $last_key && str_starts_with( $key, (string) $last_key ) ) {
					continue 2;
				}
			}
		}

		$exact = array_intersect_key( $candidates, $names );
		if ( $exact ) {
			$key = array_key_last( $exact );
			$match = count( $names[ $key ] ) === 1 ? [ $names[ $key ][0], $exact[ $key ] ] : null;
		} else {
			$match = nearest_mention( $candidates, $names );
		}
		if ( $match && ! $match[0]['archived'] ) {
			[ $item, $length ] = $match;
			preg_match( '/[.!?,:;)\]]+$/u', $item['name'], $suffix );
			if ( $suffix && str_starts_with( substr( $tail, $length ), $suffix[0] ) ) {
				$length += strlen( $suffix[0] );
			}
			$resolved[] = [
				'start' => $start, 'end' => $name_start + $length, 'id' => $item['id'],
				'name' => $item['name'], 'url' => $item['url'], 'defaultLayout' => placement_layout( $item['defaultLayout'] ), 'hideEditorPick' => $item['hideEditorPick'],
			];
		}
	}
	return $resolved;
}

function register_mention_route() {
	register_rest_route( 'blogmerch/v1', '/resolve-mentions', [
		'methods' => \WP_REST_Server::CREATABLE,
		'permission_callback' => static fn() => current_user_can( 'edit_posts' ) || current_user_can( 'edit_pages' ),
		'args' => [ 'text' => [ 'type' => 'string', 'required' => true, 'maxLength' => 20000 ] ],
		'callback' => static function ( \WP_REST_Request $request ) {
			$text = $request['text'];
			$matches = resolve_mentions( $text, mention_catalog(), true );
			foreach ( $matches as &$match ) {
				if ( in_array( $match['defaultLayout'], CARD_LAYOUTS, true ) ) {
					$item = product( $match['id'] );
					$match['description'] = $item['description'] ?? '';
					$match['image'] = $item['image'] ?? '';
				}
				foreach ( [ 'start', 'end' ] as $edge ) {
					// JavaScript counts supplementary characters as two UTF-16 code units.
					$prefix = substr( $text, 0, $match[ $edge ] );
					$match[ $edge ] = preg_match_all( '/./us', $prefix )
						+ preg_match_all( '/[\x{10000}-\x{10FFFF}]/u', $prefix );
				}
			}
			return $matches;
		},
	] );
}

function track_mention_context( \WP_HTML_Tag_Processor $processor, array &$inside ) {
	$tag = $processor->get_tag();
	if ( ! in_array( $tag, MENTION_EXCLUDED_TAGS, true ) ) {
		return;
	}
	$count = ( $inside[ $tag ] ?? 0 ) + ( $processor->is_tag_closer() ? -1 : 1 );
	if ( $count > 0 ) {
		$inside[ $tag ] = $count;
	} else {
		unset( $inside[ $tag ] );
	}
}

function replace_mention_text( $html, &$names, array &$cards ) {
	$processor = new \WP_HTML_Tag_Processor( $html );
	$inside = [];
	$replacements = [];
	$prefix = 'blogmerch-' . wp_generate_uuid4() . '-';
	while ( $processor->next_token() ) {
		track_mention_context( $processor, $inside );
		if ( $inside || '#text' !== $processor->get_token_name() ) {
			continue;
		}
		$text = $processor->get_modifiable_text();
		if ( ! str_contains( $text, '@' ) ) {
			continue;
		}
		$matches = resolve_mentions( $text, $names ??= mention_catalog() );
		foreach ( $matches as $match ) {
			if ( in_array( $match['defaultLayout'], CARD_LAYOUTS, true ) ) {
				$item = product( $match['id'] );
				if ( $item ) {
					$cards[] = make_card_block( $item );
				}
			}
		}
		foreach ( array_reverse( $matches ) as $match ) {
			$key = $prefix . count( $replacements ) . '-link';
			$layout = $match['defaultLayout'];
			$replacements[ $key ] = in_array( $layout, CARD_LAYOUTS, true )
				? esc_html( $match['name'] )
				: inline_markup( $match, $layout );
			$text = substr_replace( $text, $key, $match['start'], $match['end'] - $match['start'] );
		}
		if ( $matches ) {
			$processor->set_modifiable_text( $text );
		}
	}
	// The HTML API escapes text, so insert the escaped link markup after processing.
	return $replacements ? strtr( $processor->get_updated_html(), $replacements ) : $html;
}

function resolve_classic_mentions( $html, &$names ) {
	$parts = [];
	$paragraph = '';
	foreach ( wp_html_split( $html ) as $token ) {
		$paragraph .= $token;
		if ( preg_match( '~^</p\s*>$~i', $token ) ) {
			$parts[] = $paragraph;
			$paragraph = '';
		}
	}
	$parts[] = $paragraph;
	if ( count( $parts ) > 1 ) {
		// A literal </p> inside script text or an attribute is not a paragraph boundary.
		$processor = new \WP_HTML_Tag_Processor( $html );
		$inside = [];
		$boundaries = 0;
		while ( $processor->next_tag( [ 'tag_closers' => 'visit' ] ) ) {
			track_mention_context( $processor, $inside );
			if ( ! $inside && 'P' === $processor->get_tag() && $processor->is_tag_closer() ) {
				$boundaries++;
			}
		}
		if ( $boundaries !== count( $parts ) - 1 ) {
			$parts = [ $html ];
		}
	}
	$output = '';
	foreach ( $parts as $part ) {
		$cards = [];
		$content = str_contains( $part, '@' ) ? replace_mention_text( $part, $names, $cards ) : $part;
		if ( $cards && wp_strip_all_tags( $part ) === $part ) {
			$content = wpautop( $content );
		}
		$output .= $content . serialize_blocks( $cards );
	}
	return $output;
}

function resolve_mentions_in_blocks( array $blocks, &$names, &$changed ) {
	$result = [];
	foreach ( $blocks as $block ) {
		$cards = [];
		$children = $block['innerBlocks'];
		$block['innerBlocks'] = [];
		$contents = [];
		$index = 0;
		foreach ( $block['innerContent'] as $part ) {
			if ( null === $part ) {
				$resolved = resolve_mentions_in_blocks( [ $children[ $index++ ] ], $names, $changed );
				array_push( $block['innerBlocks'], ...$resolved );
				array_push( $contents, ...array_fill( 0, count( $resolved ), null ) );
				continue;
			}
			$original = $part;
			if ( str_contains( $part, '@' ) ) {
				if ( 'core/paragraph' === $block['blockName'] ) {
					$part = replace_mention_text( $part, $names, $cards );
				} elseif ( null === $block['blockName'] ) {
					$part = resolve_classic_mentions( $part, $names );
				}
			}
			$changed = $changed || $part !== $original;
			$contents[] = $part;
		}
		$block['innerContent'] = $contents;
		array_push( $result, $block, ...$cards );
	}
	return $result;
}

function save_product_mentions( array $data ) {
	if ( ! str_contains( $data['post_content'], '@' ) || ! post_type_supports( $data['post_type'], 'editor' ) || 'revision' === $data['post_type'] ) {
		return $data;
	}
	$names = null;
	$changed = false;
	$blocks = resolve_mentions_in_blocks( parse_blocks( wp_unslash( $data['post_content'] ) ), $names, $changed );
	if ( $changed ) {
		$data['post_content'] = wp_slash( serialize_blocks( $blocks ) );
	}
	return $data;
}
