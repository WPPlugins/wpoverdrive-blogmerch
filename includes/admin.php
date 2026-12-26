<?php
namespace Blogmerch;

defined( 'ABSPATH' ) || exit;

function admin_url_for( array $args = [] ) {
	return add_query_arg( [ 'page' => 'blogmerch' ] + $args, admin_url( 'admin.php' ) );
}

function admin_menu() {
	add_menu_page( __( 'BlogMerch', 'wpoverdrive-blogmerch' ), __( 'BlogMerch', 'wpoverdrive-blogmerch' ), MANAGE, 'blogmerch', __NAMESPACE__ . '\\admin_screen', asset( 'menu.svg' ), 28 );
	add_submenu_page( 'blogmerch', __( 'Product library', 'wpoverdrive-blogmerch' ), __( 'Product library', 'wpoverdrive-blogmerch' ), MANAGE, 'blogmerch' );
	add_submenu_page( 'blogmerch', __( 'Add product', 'wpoverdrive-blogmerch' ), __( 'Add product', 'wpoverdrive-blogmerch' ), MANAGE, 'blogmerch-add', __NAMESPACE__ . '\\admin_screen' );
	add_submenu_page( 'blogmerch', __( 'AI writing guide', 'wpoverdrive-blogmerch' ), __( 'AI writing guide', 'wpoverdrive-blogmerch' ), MANAGE, 'blogmerch-agent-guide', __NAMESPACE__ . '\\admin_screen' );
}

function register_editor_pick_setting() {
	if ( ! EDITOR_PICK_REQUIRES_OPT_IN ) {
		return;
	}
	register_setting( 'blogmerch_settings', 'blogmerch_editor_pick_badge', [
		'type' => 'string',
		'default' => '0',
		'sanitize_callback' => static fn( $value ) => '1' === $value ? '1' : '0',
	] );
}

function editor_pick_consent_form() {
	if ( ! EDITOR_PICK_REQUIRES_OPT_IN || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	?>
	<form class="bm-editor-pick-consent bm-panel" action="options.php" method="post">
		<?php settings_fields( 'blogmerch_settings' ); ?>
		<?php settings_errors( 'blogmerch_settings' ); ?>
		<input type="hidden" name="blogmerch_editor_pick_badge" value="0">
		<div>
			<label>
				<input type="checkbox" name="blogmerch_editor_pick_badge" value="1" <?php checked( editor_pick_enabled() ); ?> aria-describedby="bm-editor-pick-description">
				<?php esc_html_e( 'Show the Editor’s pick badge on this site', 'wpoverdrive-blogmerch' ); ?>
			</label>
			<p id="bm-editor-pick-description"><?php esc_html_e( 'Adds a small “Editor’s pick · BlogMerch” link to wpoverdrive.com below your public recommendations.', 'wpoverdrive-blogmerch' ); ?></p>
		</div>
		<button class="bm-button" type="submit"><?php esc_html_e( 'Save badge preference', 'wpoverdrive-blogmerch' ); ?></button>
	</form>
	<?php
}

function admin_assets( $hook ) {
	if ( current_user_can( MANAGE ) ) {
		wp_add_inline_style( 'admin-menu', '#toplevel_page_blogmerch .wp-menu-image img{width:18px;height:18px;padding-top:8px;opacity:1}.admin-color-light #toplevel_page_blogmerch:not(.current):not(.wp-has-current-submenu):not(:hover) .wp-menu-image img{filter:brightness(0)}' );
	}
	if ( str_ends_with( $hook, '_page_blogmerch-agent-guide' ) ) {
		wp_enqueue_style( 'blogmerch-admin', asset( 'admin.css' ), [], VERSION );
		wp_enqueue_script( 'blogmerch-guide', asset( 'guide.js' ), [ 'wp-api-fetch' ], VERSION, true );
		return;
	}
	if ( 'toplevel_page_blogmerch' !== $hook && ! str_ends_with( $hook, '_page_blogmerch-add' ) ) {
		return;
	}
	wp_enqueue_style( 'blogmerch-product' );
	wp_enqueue_style( 'blogmerch-admin', asset( 'admin.css' ), [ 'blogmerch-product' ], VERSION );
	if ( current_user_can( 'upload_files' ) ) {
		wp_enqueue_media();
	}
	wp_enqueue_script( 'blogmerch-admin', asset( 'admin.js' ), [ 'wp-api-fetch', 'wp-i18n' ], VERSION, true );
	wp_set_script_translations( 'blogmerch-admin', 'wpoverdrive-blogmerch' );
	if ( 'toplevel_page_blogmerch' === $hook && ! isset( $_GET['product'] ) && 'add' !== request_value( 'action', $_GET ) ) {
		wp_enqueue_script( 'blogmerch-library', asset( 'library.js' ), [ 'wp-api-fetch' ], VERSION, true );
	}
}

function request_value( $key, $source ) {
	return isset( $source[ $key ] ) && is_scalar( $source[ $key ] ) ? (string) wp_unslash( $source[ $key ] ) : '';
}

function notice_key() {
	return 'blogmerch_save_notice_' . get_current_user_id();
}

function handle_save() {
	if ( ! current_user_can( MANAGE ) ) {
		wp_die( esc_html__( 'You cannot edit the product library.', 'wpoverdrive-blogmerch' ), '', [ 'response' => 403 ] );
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The ID selects the nonce action checked immediately below.
	$id = absint( request_value( 'product_id', $_POST ) );
	check_admin_referer( 'blogmerch-save-' . $id );
	$input = [
		'name' => sanitize_text_field( request_value( 'name', $_POST ) ),
		'url' => storefront_url( request_value( 'product_url', $_POST ) ),
		'description' => sanitize_textarea_field( request_value( 'description', $_POST ) ),
		'imageId' => absint( request_value( 'image_id', $_POST ) ),
		'manualImage' => '1' === request_value( 'manual_image', $_POST ),
		'manualDescription' => '1' === request_value( 'manual_description', $_POST ),
	];
	if ( '1' === request_value( 'fetch_details', $_POST ) && '' !== $input['url'] && '' !== $input['name'] && ( ! $input['manualImage'] || ! $input['manualDescription'] ) ) {
		$input['preview'] = preview_product( $input['url'] );
		$input['refresh'] = true;
	}
	$result = save_product( $input, $id );
	if ( is_wp_error( $result ) ) {
		unset( $input['preview'] );
		set_transient( notice_key(), [
			'input' => $input, 'code' => $result->get_error_code(),
			'message' => $result->get_error_message(), 'duplicate' => absint( $result->get_error_data() ),
		], MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url_for( $id ? [ 'product' => $id ] : [ 'action' => 'add' ] ) );
	} else {
		wp_safe_redirect( admin_url_for( [ 'product' => $result, 'saved' => 1 ] ) );
	}
	exit;
}

function handle_archive() {
	if ( ! current_user_can( MANAGE ) ) {
		wp_die( esc_html__( 'You cannot update this product.', 'wpoverdrive-blogmerch' ), '', [ 'response' => 403 ] );
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The ID selects the nonce action checked immediately below.
	$id = absint( request_value( 'product_id', $_POST ) );
	check_admin_referer( 'blogmerch-archive-' . $id );
	$operation = sanitize_key( request_value( 'operation', $_POST ) );
	if ( ! in_array( $operation, [ 'archive', 'restore' ], true ) ) {
		wp_die( esc_html__( 'Choose whether to archive or restore this product.', 'wpoverdrive-blogmerch' ), '', [ 'response' => 400 ] );
	}
	if ( ! set_archived( $id, 'archive' === $operation ) ) {
		wp_die( esc_html__( 'You cannot update this product.', 'wpoverdrive-blogmerch' ), '', [ 'response' => 403 ] );
	}
	wp_safe_redirect( admin_url_for( [ 'product' => $id, 'saved' => 1 ] ) );
	exit;
}

function admin_screen() {
	if ( ! current_user_can( MANAGE ) ) {
		return;
	}
	$id = absint( request_value( 'product', $_GET ) );
	$page = sanitize_key( request_value( 'page', $_GET ) );
	$add = 'add' === request_value( 'action', $_GET ) || 'blogmerch-add' === $page;
	$item = $id ? product( $id ) : null;
	?>
	<div class="wrap bm-admin">
		<div class="bm-brand"><a href="<?php echo esc_url( admin_url_for() ); ?>">
			<?php if ( DIRECTORY_EDITION ) : ?>
				<img src="<?php echo esc_url( asset( 'mark.svg' ) ); ?>" alt="" width="26" height="19">
				<strong><?php esc_html_e( 'WPOverdrive BlogMerch', 'wpoverdrive-blogmerch' ); ?></strong>
			<?php else : ?>
				<img src="<?php echo esc_url( asset( 'logo.svg' ) ); ?>" alt="<?php esc_attr_e( 'BlogMerch', 'wpoverdrive-blogmerch' ); ?>" width="160" height="28">
			<?php endif; ?>
		</a></div>
		<?php
		if ( 'blogmerch-agent-guide' === $page ) {
			render_agent_guide( 'prompt' === request_value( 'view', $_GET ) );
		} elseif ( $id && ! $item ) {
			echo '<p>' . esc_html__( 'This product is no longer in the library.', 'wpoverdrive-blogmerch' ) . '</p>';
		} elseif ( $item || $add ) {
			admin_form( $item );
			if ( $item && '1' === request_value( 'usage', $_GET ) ) {
				render_usage( $id );
			}
		} else {
			admin_library();
		}
		?>
	</div>
	<?php
}

function admin_library() {
	$q = sanitize_text_field( request_value( 'q', $_GET ) );
	$status = sanitize_key( request_value( 'status', $_GET ) ) ?: 'all';
	$sort = 'title' === request_value( 'sort', $_GET ) ? 'title' : 'modified';
	$page = max( 1, absint( request_value( 'paged', $_GET ) ) );
	$view = query_products( $q, $status, $page, 20, $sort );
	$items = serialize_products( $view->posts );
	$layouts = layout_options();
	?>
	<header class="bm-heading">
		<div><h1><?php esc_html_e( 'Product library', 'wpoverdrive-blogmerch' ); ?></h1><p><?php esc_html_e( 'Save products once and reuse them in any article.', 'wpoverdrive-blogmerch' ); ?></p></div>
		<a class="bm-button bm-primary" href="<?php echo esc_url( admin_url_for( [ 'action' => 'add' ] ) ); ?>"><?php esc_html_e( 'Add product', 'wpoverdrive-blogmerch' ); ?></a>
	</header>
	<?php editor_pick_consent_form(); ?>
	<div class="bm-filters">
		<nav aria-label="<?php esc_attr_e( 'Product status', 'wpoverdrive-blogmerch' ); ?>">
			<?php foreach ( [ 'all' => __( 'All', 'wpoverdrive-blogmerch' ), 'active' => __( 'Active', 'wpoverdrive-blogmerch' ), 'archived' => __( 'Archived', 'wpoverdrive-blogmerch' ) ] as $key => $label ) : ?>
				<a href="<?php echo esc_url( admin_url_for( [ 'status' => $key, 'sort' => $sort, 'q' => $q ] ) ); ?>" <?php if ( $status === $key ) echo 'aria-current="page"'; ?>><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		</nav>
		<form method="get" class="bm-search">
			<input type="hidden" name="page" value="blogmerch">
			<input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>">
			<label class="screen-reader-text" for="bm-search"><?php esc_html_e( 'Search name or product link', 'wpoverdrive-blogmerch' ); ?></label>
			<input type="search" id="bm-search" name="q" value="<?php echo esc_attr( $q ); ?>" placeholder="<?php esc_attr_e( 'Search name or product link', 'wpoverdrive-blogmerch' ); ?>">
			<label class="screen-reader-text" for="bm-sort"><?php esc_html_e( 'Sort products', 'wpoverdrive-blogmerch' ); ?></label>
			<select id="bm-sort" name="sort"><option value="modified" <?php selected( $sort, 'modified' ); ?>><?php esc_html_e( 'Recently updated', 'wpoverdrive-blogmerch' ); ?></option><option value="title" <?php selected( $sort, 'title' ); ?>><?php esc_html_e( 'Name', 'wpoverdrive-blogmerch' ); ?></option></select>
			<button class="bm-button" type="submit"><?php esc_html_e( 'Search', 'wpoverdrive-blogmerch' ); ?></button>
		</form>
	</div>
	<?php if ( ! $items ) : ?>
		<section class="bm-panel bm-empty"><h2><?php echo esc_html( $q || 'all' !== $status ? __( 'No matching products', 'wpoverdrive-blogmerch' ) : __( 'Add your first product', 'wpoverdrive-blogmerch' ) ); ?></h2>
			<p><?php echo esc_html( $q || 'all' !== $status ? __( 'Try a different search or status filter.', 'wpoverdrive-blogmerch' ) : __( 'Enter a name and storefront link, then type @ and the product name in a WordPress paragraph.', 'wpoverdrive-blogmerch' ) ); ?></p>
		</section>
	<?php else : ?>
		<div class="bm-panel bm-table-scroll">
			<table class="bm-table">
				<thead><tr>
					<th scope="col"><?php esc_html_e( 'Product', 'wpoverdrive-blogmerch' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Storefront', 'wpoverdrive-blogmerch' ); ?></th>
					<th scope="col" id="bm-layout-column"><?php esc_html_e( 'Default layout', 'wpoverdrive-blogmerch' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'wpoverdrive-blogmerch' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Updated', 'wpoverdrive-blogmerch' ); ?></th>
					<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'wpoverdrive-blogmerch' ); ?></span></th>
				</tr></thead>
				<tbody><?php foreach ( $items as $item ) : ?>
					<tr>
						<td><a class="bm-table-product" href="<?php echo esc_url( admin_url_for( [ 'product' => $item['id'] ] ) ); ?>"><span class="bm-thumb"><?php echo wp_kses_post( product_image( $item, 'thumbnail' ) ); ?></span><strong id="bm-product-name-<?php echo esc_attr( $item['id'] ); ?>"><?php echo esc_html( $item['name'] ); ?></strong></a></td>
						<td class="bm-storefront"><a title="<?php echo esc_attr( $item['url'] ); ?>" href="<?php echo esc_url( $item['url'], [ 'https' ] ); ?>"><?php echo esc_html( wp_parse_url( $item['url'], PHP_URL_HOST ) ); ?></a><span><?php echo esc_html( wp_parse_url( $item['url'], PHP_URL_PATH ) ?: '/' ); ?></span></td>
						<td class="bm-table-layout">
							<button type="button" class="bm-button bm-layout-trigger" data-bm-product="<?php echo esc_attr( $item['id'] ); ?>" data-bm-name="<?php echo esc_attr( $item['name'] ); ?>" data-bm-layout="<?php echo esc_attr( $item['defaultLayout'] ); ?>" aria-haspopup="dialog" aria-labelledby="bm-layout-column bm-product-name-<?php echo esc_attr( $item['id'] ); ?> bm-layout-<?php echo esc_attr( $item['id'] ); ?>" disabled>
								<span id="bm-layout-<?php echo esc_attr( $item['id'] ); ?>"><?php echo esc_html( $layouts[ $item['defaultLayout'] ][0] ); ?></span>
								<svg width="14" height="14" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="m4 6 4 4 4-4" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
							</button>
						</td>
						<td><span class="bm-status <?php echo $item['archived'] ? 'is-archived' : ''; ?>"><?php echo esc_html( $item['archived'] ? __( 'Archived', 'wpoverdrive-blogmerch' ) : __( 'Active', 'wpoverdrive-blogmerch' ) ); ?></span></td>
						<td><?php echo esc_html( $item['modified'] ); ?></td>
						<td><a href="<?php echo esc_url( admin_url_for( [ 'product' => $item['id'] ] ) ); ?>"><?php esc_html_e( 'Edit', 'wpoverdrive-blogmerch' ); ?></a></td>
					</tr>
				<?php endforeach; ?></tbody>
			</table>
		</div>
		<?php admin_layout_dialog( $layouts ); ?>
		<?php if ( $view->max_num_pages > 1 ) : ?>
			<nav class="bm-pagination" aria-label="<?php esc_attr_e( 'Result pages', 'wpoverdrive-blogmerch' ); ?>"><?php
			echo wp_kses_post( paginate_links( [
				'base' => str_replace( '987654321', '%#%', admin_url_for( [ 'status' => $status, 'sort' => $sort, 'q' => $q, 'paged' => 987654321 ] ) ),
				'format' => '', 'current' => $page, 'total' => $view->max_num_pages,
			] ) );
			?></nav>
		<?php endif; ?>
	<?php endif;
}

function admin_layout_dialog( array $layouts ) {
	?>
	<p data-bm-layout-status role="status" class="screen-reader-text"></p>
	<dialog class="bm-layout-dialog" aria-labelledby="bm-layout-title"
		data-loading="<?php esc_attr_e( 'Loading preview…', 'wpoverdrive-blogmerch' ); ?>"
		data-load-error="<?php esc_attr_e( 'Could not load the preview. Close this window and try again.', 'wpoverdrive-blogmerch' ); ?>"
		data-save-error="<?php esc_attr_e( 'Could not save the default layout. Try again.', 'wpoverdrive-blogmerch' ); ?>"
		data-saved="<?php esc_attr_e( 'Default layout saved.', 'wpoverdrive-blogmerch' ); ?>">
		<form class="bm-layout-form">
			<header class="bm-layout-header">
				<span class="bm-layout-brand"><img src="<?php echo esc_url( asset( 'mark.svg' ) ); ?>" width="26" height="19" alt=""></span>
				<div><h2 id="bm-layout-title"><?php esc_html_e( 'Set default layout', 'wpoverdrive-blogmerch' ); ?></h2><p data-bm-layout-product></p></div>
				<button class="bm-button bm-layout-close" type="button" data-bm-layout-close aria-label="<?php esc_attr_e( 'Close', 'wpoverdrive-blogmerch' ); ?>">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18" stroke="currentColor" stroke-width="1.65" stroke-linecap="round"/></svg>
				</button>
			</header>
			<div class="bm-layout-main">
				<fieldset class="bm-layout-list">
					<legend class="screen-reader-text"><?php esc_html_e( 'Default layout', 'wpoverdrive-blogmerch' ); ?></legend>
					<?php foreach ( $layouts as $id => [ $name, $description, $icon ] ) : ?>
						<label class="bm-layout-option">
							<input type="radio" name="layout" value="<?php echo esc_attr( $id ); ?>" aria-describedby="bm-layout-copy-<?php echo esc_attr( $id ); ?>">
							<span class="bm-layout-icon dashicons dashicons-<?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span>
							<span class="bm-layout-details"><span class="bm-layout-name" data-bm-layout-name><?php echo esc_html( $name ); ?></span>
								<?php if ( ! can_create_layout( $id ) ) : ?><span class="bm-layout-saved bm-pro-badge"><span class="dashicons dashicons-lock" aria-hidden="true"></span> <?php esc_html_e( 'PRO', 'wpoverdrive-blogmerch' ); ?></span><?php endif; ?>
								<span class="bm-layout-saved" data-bm-saved-badge hidden><?php esc_html_e( 'Saved', 'wpoverdrive-blogmerch' ); ?></span>
								<span class="bm-layout-copy" id="bm-layout-copy-<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $description ); ?></span>
							</span>
							<svg class="bm-layout-check" width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="m3 8 3.5 3.5L13 5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
						</label>
					<?php endforeach; ?>
				</fieldset>
				<section class="bm-layout-preview">
					<div class="bm-layout-preview-title"><h3><?php esc_html_e( 'Article preview', 'wpoverdrive-blogmerch' ); ?></h3><span data-bm-preview-layout class="bm-layout-saved"></span></div>
					<div class="bm-editor-pick-control" data-bm-badge-control hidden>
						<div class="bm-editor-pick-heading">
							<label class="bm-editor-pick-label" for="bm-show-editor-pick"><?php esc_html_e( 'Editor’s pick badge', 'wpoverdrive-blogmerch' ); ?></label>
							<?php if ( ! can_hide_editor_pick() ) : ?>
								<span class="bm-layout-saved bm-pro-badge"><span class="dashicons dashicons-lock" aria-hidden="true"></span> <?php esc_html_e( 'PRO', 'wpoverdrive-blogmerch' ); ?></span>
							<?php endif; ?>
						</div>
						<input class="bm-editor-pick-switch" id="bm-show-editor-pick" name="showEditorPick" type="checkbox" role="switch" aria-describedby="bm-editor-pick-note" disabled>
						<div id="bm-editor-pick-note">
							<p data-bm-badge-note="pro" hidden><?php esc_html_e( 'Show the badge on new placements for this product.', 'wpoverdrive-blogmerch' ); ?></p>
							<p data-bm-badge-note="free" hidden><?php esc_html_e( 'Pro lets you hide the badge on new placements for this product.', 'wpoverdrive-blogmerch' ); ?></p>
							<p data-bm-badge-note="off" hidden><?php esc_html_e( 'Enable the badge in the Product Library to show it on this site.', 'wpoverdrive-blogmerch' ); ?></p>
						</div>
					</div>
					<p class="bm-layout-message" data-bm-layout-message role="status"></p>
					<div class="bm-layout-specimen" data-bm-layout-preview hidden></div>
					<div class="bm-layout-message" data-bm-pro-preview hidden>
						<p><?php esc_html_e( 'Preview only. This layout is part of the Pro add-on.', 'wpoverdrive-blogmerch' ); ?></p>
						<?php if ( $checkout = pro_checkout_url() ) : ?>
							<a href="<?php echo esc_url( $checkout ); ?>"><?php esc_html_e( 'Explore the Pro add-on', 'wpoverdrive-blogmerch' ); ?></a>
						<?php endif; ?>
					</div>
				</section>
			</div>
			<footer class="bm-layout-footer">
				<p><?php esc_html_e( 'Applies to new @ tags. You can change each placement in Gutenberg.', 'wpoverdrive-blogmerch' ); ?></p>
				<div class="bm-layout-actions"><button class="bm-button" type="button" data-bm-layout-close><?php esc_html_e( 'Cancel', 'wpoverdrive-blogmerch' ); ?></button>
					<button class="bm-button bm-primary" type="submit" disabled><?php esc_html_e( 'Save default', 'wpoverdrive-blogmerch' ); ?></button>
				</div>
			</footer>
		</form>
	</dialog>
	<?php
}

function admin_form( $item ) {
	$id = (int) ( $item['id'] ?? 0 );
	$notice = get_transient( notice_key() );
	if ( is_array( $notice ) ) {
		delete_transient( notice_key() );
	}
	$values = ( $notice['input'] ?? [] ) + ( $item ?: [] ) + [ 'name' => '', 'url' => '', 'image' => '', 'description' => '', 'imageId' => 0, 'manualImage' => false, 'manualDescription' => false ];
	$values['image'] = $values['imageId'] ? wp_get_attachment_image_url( $values['imageId'], 'medium' ) ?: '' : '';
	$show_description = $values['manualDescription'];
	?>
	<a class="bm-back" href="<?php echo esc_url( admin_url_for() ); ?>">‹ <?php esc_html_e( 'Product library', 'wpoverdrive-blogmerch' ); ?></a>
	<header class="bm-heading"><div><h1><?php echo esc_html( $id ? __( 'Edit product', 'wpoverdrive-blogmerch' ) : __( 'Add product', 'wpoverdrive-blogmerch' ) ); ?></h1>
		<p><?php esc_html_e( 'Start with a product name and a link to its storefront.', 'wpoverdrive-blogmerch' ); ?></p></div>
		<?php if ( $id ) : ?><span class="bm-status <?php echo $item['archived'] ? 'is-archived' : ''; ?>"><?php echo esc_html( $item['archived'] ? __( 'Archived', 'wpoverdrive-blogmerch' ) : __( 'Active', 'wpoverdrive-blogmerch' ) ); ?></span><?php endif; ?>
	</header>
	<?php if ( isset( $_GET['saved'] ) ) : ?><p class="bm-success" role="status"><?php esc_html_e( 'Product saved.', 'wpoverdrive-blogmerch' ); ?></p><?php endif; ?>
	<?php if ( $notice ) : ?>
		<div class="bm-error" role="alert"><?php echo esc_html( $notice['message'] ); ?>
		<?php if ( 'duplicate_url' === $notice['code'] ) : ?><a href="<?php echo esc_url( admin_url_for( [ 'product' => $notice['duplicate'] ] ) ); ?>"><?php esc_html_e( 'Open existing product', 'wpoverdrive-blogmerch' ); ?></a><?php endif; ?></div>
	<?php endif; ?>
	<form class="bm-product-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-saved-url="<?php echo esc_attr( $item['url'] ?? '' ); ?>" data-saved-image="<?php echo esc_url( $item['image'] ?? '' ); ?>" data-saved-description="<?php echo esc_attr( $item['description'] ?? '' ); ?>">
		<input type="hidden" name="action" value="blogmerch_save">
		<input type="hidden" name="product_id" value="<?php echo esc_attr( $id ); ?>">
		<?php wp_nonce_field( 'blogmerch-save-' . $id ); ?>
		<section class="bm-panel bm-details">
			<h2><?php esc_html_e( 'Product details', 'wpoverdrive-blogmerch' ); ?></h2>
			<label for="bm-name"><?php esc_html_e( 'Product name', 'wpoverdrive-blogmerch' ); ?></label>
			<input required maxlength="200" id="bm-name" name="name" value="<?php echo esc_attr( $values['name'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. Studio Headphones', 'wpoverdrive-blogmerch' ); ?>" <?php if ( 'name' === ( $notice['code'] ?? '' ) ) echo 'aria-invalid="true"'; ?>>
			<?php if ( 'name' === ( $notice['code'] ?? '' ) ) : ?><p class="bm-field-error"><?php esc_html_e( 'Enter a product name.', 'wpoverdrive-blogmerch' ); ?></p><?php endif; ?>
			<label for="bm-url"><?php esc_html_e( 'Product link', 'wpoverdrive-blogmerch' ); ?></label>
			<input required type="url" maxlength="2048" id="bm-url" name="product_url" value="<?php echo esc_attr( $values['url'] ); ?>" placeholder="https://" aria-describedby="bm-url-help" <?php if ( in_array( $notice['code'] ?? '', [ 'url', 'duplicate_url' ], true ) ) echo 'aria-invalid="true"'; ?>>
			<p id="bm-url-help" class="bm-muted"><?php esc_html_e( 'Use the link to the exact product or variant.', 'wpoverdrive-blogmerch' ); ?></p>
			<label class="bm-fetch-option"><input type="checkbox" name="fetch_details" value="1" aria-describedby="bm-fetch-help"> <?php esc_html_e( 'Fetch product details', 'wpoverdrive-blogmerch' ); ?></label>
			<p id="bm-fetch-help" class="bm-muted"><?php esc_html_e( 'Allow BlogMerch to contact the product page and its image host for this link. You can enter the details yourself.', 'wpoverdrive-blogmerch' ); ?></p>
			<?php if ( in_array( $notice['code'] ?? '', [ 'url', 'duplicate_url' ], true ) ) : ?><p class="bm-field-error"><?php echo esc_html( $notice['message'] ); ?></p><?php endif; ?>
			<div class="bm-form-actions">
				<?php if ( $id ) : ?>
					<button class="bm-link" form="bm-archive-form" type="submit"><?php echo esc_html( $item['archived'] ? __( 'Restore product', 'wpoverdrive-blogmerch' ) : __( 'Archive product', 'wpoverdrive-blogmerch' ) ); ?></button>
				<?php else : ?>
					<a class="bm-button" href="<?php echo esc_url( admin_url_for() ); ?>"><?php esc_html_e( 'Cancel', 'wpoverdrive-blogmerch' ); ?></a>
				<?php endif; ?>
				<button class="bm-button bm-primary" type="submit"><?php esc_html_e( 'Save product', 'wpoverdrive-blogmerch' ); ?></button>
			</div>
			<?php if ( $id ) : ?><p class="bm-usage-link"><a href="<?php echo esc_url( admin_url_for( [ 'product' => $id, 'usage' => 1 ] ) . '#bm-usage' ); ?>"><?php esc_html_e( 'View articles using this product', 'wpoverdrive-blogmerch' ); ?></a></p><?php endif; ?>
		</section>
		<section class="bm-panel bm-preview">
			<header><h2><?php esc_html_e( 'Product preview', 'wpoverdrive-blogmerch' ); ?></h2><p data-bm-preview-status role="status"></p></header>
			<div class="bm-preview-empty" data-bm-empty><strong><?php esc_html_e( 'Paste a product link', 'wpoverdrive-blogmerch' ); ?></strong><p><?php esc_html_e( 'Fetch a preview or enter the details yourself.', 'wpoverdrive-blogmerch' ); ?></p></div>
			<div class="bm-preview-card" data-bm-card hidden>
				<div class="bm-preview-image" data-bm-image-area hidden><img data-bm-image alt="" referrerpolicy="no-referrer"></div>
				<strong data-bm-title></strong><p data-bm-description></p><a class="bm-button bm-dark" data-bm-destination target="_blank" rel="noopener noreferrer" hidden><?php esc_html_e( 'View product', 'wpoverdrive-blogmerch' ); ?> ↗</a>
			</div>
			<div class="bm-preview-options" data-bm-options <?php if ( ! $values['url'] ) echo 'hidden'; ?>>
				<?php if ( current_user_can( 'upload_files' ) ) : ?><button type="button" class="bm-button" data-bm-upload><?php esc_html_e( 'Choose image', 'wpoverdrive-blogmerch' ); ?></button><?php endif; ?>
				<button type="button" class="bm-button" data-bm-edit-description aria-controls="bm-description-field" aria-expanded="<?php echo $show_description ? 'true' : 'false'; ?>"><?php esc_html_e( 'Edit description', 'wpoverdrive-blogmerch' ); ?></button>
			</div>
			<input type="hidden" name="image_id" value="<?php echo esc_attr( $values['imageId'] ); ?>">
			<input type="hidden" name="manual_image" value="<?php echo $values['manualImage'] ? '1' : '0'; ?>">
			<input type="hidden" name="manual_description" value="<?php echo $values['manualDescription'] ? '1' : '0'; ?>">
			<div id="bm-description-field" class="bm-optional-description" <?php if ( ! $show_description ) echo 'hidden'; ?>>
				<label for="bm-description"><?php esc_html_e( 'Description (optional)', 'wpoverdrive-blogmerch' ); ?></label>
				<textarea id="bm-description" name="description" rows="3" maxlength="360"><?php echo esc_textarea( $values['description'] ); ?></textarea>
			</div>
			<p class="bm-preview-help"><img src="<?php echo esc_url( asset( 'mark.svg' ) ); ?>" alt="" width="18" height="13"><?php esc_html_e( 'After saving, type @ and the product name in a paragraph to tag it.', 'wpoverdrive-blogmerch' ); ?></p>
		</section>
	</form>
	<?php if ( $id ) : ?>
		<form method="post" id="bm-archive-form" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="blogmerch_archive"><input type="hidden" name="product_id" value="<?php echo esc_attr( $id ); ?>"><input type="hidden" name="operation" value="<?php echo $item['archived'] ? 'restore' : 'archive'; ?>">
			<?php wp_nonce_field( 'blogmerch-archive-' . $id ); ?>
		</form>
	<?php endif;
}

function render_usage( $id ) {
	global $wpdb;
	$tag = '%data-blogmerch-product="' . $wpdb->esc_like( (string) $id ) . '"%';
	$card = '%<!-- wp:blogmerch/product-card%"productId":' . $wpdb->esc_like( (string) $id );
	$articles = $wpdb->get_results( $wpdb->prepare(
		"SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type IN ('post','page') AND post_status NOT IN ('trash','auto-draft','inherit') AND (post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s) ORDER BY post_modified DESC LIMIT 50",
		$tag, $card . ',%', $card . '}%'
	) );
	$articles = array_filter( $articles, static fn( $post ) => current_user_can( 'edit_post', $post->ID ) );
	?>
	<section id="bm-usage" class="bm-panel bm-usage">
		<h2><?php esc_html_e( 'Recent articles using this product', 'wpoverdrive-blogmerch' ); ?></h2>
		<?php if ( $articles ) : ?><ul><?php foreach ( $articles as $article ) : ?><li><a href="<?php echo esc_url( get_edit_post_link( $article->ID, 'raw' ) ); ?>"><?php echo esc_html( $article->post_title ?: __( 'Untitled article', 'wpoverdrive-blogmerch' ) ); ?></a></li><?php endforeach; ?></ul>
		<?php else : ?><p><?php esc_html_e( 'No matching posts or pages found.', 'wpoverdrive-blogmerch' ); ?></p><?php endif; ?>
	</section>
	<?php
}
