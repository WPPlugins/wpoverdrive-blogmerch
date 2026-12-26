<?php
/**
 * Plugin Name: WPOverdrive BlogMerch
 * Description: Save products once and tag them in your WordPress articles.
 * Version: 0.6.4
 * Author: WPOverdrive
 * Author URI: https://wpoverdrive.com/
 * Requires at least: 6.8
 * Requires PHP: 8.2
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: wpoverdrive-blogmerch
 */
namespace Blogmerch;

defined( 'ABSPATH' ) || exit;

if ( defined( __NAMESPACE__ . '\\CAPABILITY_API' ) ) {
	register_activation_hook( __FILE__, static function () {
		wp_die( esc_html__( 'Deactivate the currently active product tag library before activating this package.', 'wpoverdrive-blogmerch' ) );
	} );
	return;
}

const VERSION = '0.6.4';
const DIRECTORY_EDITION = true;
const EDITOR_PICK_REQUIRES_OPT_IN = true;
const CAPABILITY_API = 1;
const PRODUCT = 'blogmerch_product';
const MANAGE  = 'edit_others_posts';
const PATH    = __DIR__ . '/';

const ENTRY_FILE = __FILE__;

require PATH . 'includes/catalog.php';
require PATH . 'includes/preview.php';
require PATH . 'includes/render.php';
require PATH . 'includes/mentions.php';
require PATH . 'includes/editions.php';
require PATH . 'includes/admin.php';
require PATH . 'includes/agent-guide.php';

add_action( 'init', __NAMESPACE__ . '\\register_catalog' );
add_action( 'init', __NAMESPACE__ . '\\register_editor' );
add_action( 'rest_api_init', __NAMESPACE__ . '\\register_routes' );
add_action( 'rest_api_init', __NAMESPACE__ . '\\register_agent_prompt_route' );
add_action( 'rest_api_init', __NAMESPACE__ . '\\register_mention_route' );
add_action( 'admin_init', __NAMESPACE__ . '\\register_editor_pick_setting' );
add_action( 'admin_menu', __NAMESPACE__ . '\\admin_menu' );
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\admin_assets' );
add_action( 'admin_post_blogmerch_save', __NAMESPACE__ . '\\handle_save' );
add_action( 'admin_post_blogmerch_archive', __NAMESPACE__ . '\\handle_archive' );
add_filter( 'render_block_core/paragraph', __NAMESPACE__ . '\\render_inline' );
add_filter( 'render_block', static fn( $content, $block ) => null === $block['blockName'] ? render_inline( $content ) : $content, 10, 2 );
add_filter( 'wp_insert_post_data', __NAMESPACE__ . '\\save_product_mentions' );
add_filter( 'wp_insert_post_empty_content', __NAMESPACE__ . '\\protect_legacy_layouts', 10, 2 );
add_action( 'rest_api_init', __NAMESPACE__ . '\\register_layout_guards' );

add_action( 'wp_enqueue_scripts', static function () {
	$post = get_queried_object();
	if ( $post instanceof \WP_Post && ( has_block( 'blogmerch/product-card', $post ) || str_contains( $post->post_content, 'data-blogmerch-product' ) ) ) {
		wp_enqueue_style( 'blogmerch-product' );
	}
} );
