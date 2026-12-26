<?php
namespace Blogmerch;

defined( 'ABSPATH' ) || exit;

function public_host( $url ) {
	$parts = wp_parse_url( $url );
	$host = $parts['host'] ?? '';
	if ( ! $host || ( isset( $parts['port'] ) && 443 !== $parts['port'] ) || ! preg_match( '/^[a-z0-9.-]+$/i', $host ) || ! str_contains( $host, '.' ) ) {
		return null;
	}
	$address = gethostbyname( $host );
	if ( ! filter_var( $address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE ) ) {
		return null;
	}
	return [ $host, $address ];
}

/**
 * DNS is resolved and checked once per hop. cURL connects to that address
 * while retaining the original hostname for TLS verification.
 */
function fetch_public( $url, $limit, $accept, $html_head_only = false ) {
	if ( ! function_exists( 'curl_init' ) ) {
		return null;
	}
	$deadline = microtime( true ) + 4.5;
	for ( $hop = 0; $hop < 3; $hop++ ) {
		$url = storefront_url( $url );
		$target = $url && ! _wp_http_get_object()->block_request( $url ) ? public_host( $url ) : null;
		$remaining = (int) ( ( $deadline - microtime( true ) ) * 1000 );
		if ( ! $target || $remaining < 100 ) {
			return null;
		}
		[$host, $address] = $target;
		$force_transport = static function ( &$request_url, &$headers, &$data, &$method, &$options ) use ( $url ) {
			if ( $url === $request_url ) {
				$options['transport'] = \WpOrg\Requests\Transport\Curl::class;
				unset( $options['proxy'] );
			}
		};
		$pin = static function ( $handle, $args, $request_url ) use ( $url, $host, $address, $remaining ) {
			if ( $url !== $request_url ) {
				return;
			}
			// WordPress has no HTTP argument that pins DNS. Keep hostname-based TLS verification.
			// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt_array -- Configure the WordPress HTTP transport, which owns the request.
			$ok = curl_setopt_array( $handle, [
				CURLOPT_RESOLVE => [ $host . ':443:' . $address ],
				CURLOPT_PROXY => '',
				CURLOPT_CONNECTTIMEOUT_MS => min( 1500, $remaining ),
				CURLOPT_TIMEOUT_MS => $remaining,
				CURLOPT_SSL_VERIFYPEER => true,
				CURLOPT_SSL_VERIFYHOST => 2,
			] );
			if ( ! $ok ) {
				throw new \WpOrg\Requests\Exception( 'Could not pin the storefront destination.', 'blogmerch_dns' );
			}
		};
		add_action( 'requests-requests.before_request', $force_transport, PHP_INT_MAX, 5 );
		add_action( 'http_api_curl', $pin, PHP_INT_MAX, 3 );
		try {
			$response = wp_safe_remote_get( $url, [
				'timeout' => $remaining / 1000,
				'redirection' => 0,
				'limit_response_size' => $limit,
				'user-agent' => 'wpoverdrive-blogmerch/' . VERSION,
				'headers' => [ 'Accept' => $accept ],
			] );
		} finally {
			remove_action( 'requests-requests.before_request', $force_transport, PHP_INT_MAX );
			remove_action( 'http_api_curl', $pin, PHP_INT_MAX );
		}
		if ( is_wp_error( $response ) ) {
			return null;
		}
		$status = wp_remote_retrieve_response_code( $response );
		$location = wp_remote_retrieve_header( $response, 'location' );
		if ( is_string( $location ) && $location && in_array( $status, [ 301, 302, 303, 307, 308 ], true ) ) {
			$url = \WP_Http::make_absolute_url( $location, $url );
			continue;
		}
		if ( $status >= 200 && $status < 300 ) {
			$body = wp_remote_retrieve_body( $response );
			if ( $html_head_only && false !== ( $head = stripos( $body, '</head>' ) ) ) {
				$body = substr( $body, 0, $head + 7 );
			}
			return [ 'body' => $body, 'type' => (string) wp_remote_retrieve_header( $response, 'content-type' ), 'url' => $url ];
		}
		break;
	}
	return null;
}

function extract_preview( $html, $base ) {
	$document = new \DOMDocument();
	if ( ! $document->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING ) ) {
		return [];
	}
	$values = [];
	foreach ( $document->getElementsByTagName( 'meta' ) as $tag ) {
		$key = strtolower( $tag->getAttribute( 'property' ) ?: $tag->getAttribute( 'name' ) );
		$content = trim( $tag->getAttribute( 'content' ) );
		if ( $content && ! isset( $values[ $key ] ) ) {
			$values[ $key ] = $content;
		}
	}
	$description = $values['og:description'] ?? $values['description'] ?? '';
	$image = $values['og:image:secure_url'] ?? $values['og:image'] ?? $values['twitter:image'] ?? '';
	$data = [];
	$title = $values['og:title'] ?? $document->getElementsByTagName( 'title' )->item( 0 )?->textContent ?? '';
	if ( $title ) {
		$data['title'] = wp_html_excerpt( sanitize_text_field( $title ), 200, '' );
	}
	if ( $description ) {
		$data['description'] = wp_html_excerpt( sanitize_text_field( $description ), 360, '' );
	}
	if ( $image ) {
		$image = preg_replace( '~^http://~i', 'https://', \WP_Http::make_absolute_url( $image, $base ) );
		$image = storefront_url( $image );
		if ( $image && public_host( $image ) ) {
			$data['image'] = $image;
		}
	}
	return $data;
}

function preview_product( $url ) {
	if ( ! $url || ! class_exists( 'DOMDocument' ) ) {
		return [];
	}
	$key = 'blogmerch_preview_' . url_key( $url );
	$cached = get_transient( $key );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$rate = 'blogmerch_preview_rate_' . get_current_user_id();
	$count = (int) get_transient( $rate );
	if ( $count >= 12 ) {
		return [];
	}
	set_transient( $rate, $count + 1, MINUTE_IN_SECONDS );
	$result = fetch_product_details( $url );
	set_transient( $key, $result, $result ? HOUR_IN_SECONDS : 2 * MINUTE_IN_SECONDS );
	return $result;
}

function fetch_product_details( $url ) {
	if ( ! class_exists( 'DOMDocument' ) ) {
		return [];
	}
	$response = fetch_public( $url, 900000, 'text/html, application/xhtml+xml', true );
	return $response && preg_match( '~^(text/html|application/xhtml\\+xml)\b~i', $response['type'] )
		? extract_preview( $response['body'], $response['url'] ) : [];
}

function fetch_preview_image( $url, $limit ) {
	$response = fetch_public( $url, $limit, 'image/jpeg, image/png, image/webp, image/gif' );
	if ( ! $response || ! str_starts_with( $response['type'], 'image/' ) ) {
		return null;
	}
	$image = @getimagesizefromstring( $response['body'] );
	$extension = [ 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif' ][ $image['mime'] ?? '' ] ?? '';
	if ( ! $extension || $image[0] * $image[1] > 16000000 ) {
		return null;
	}
	return [ 'bytes' => $response['body'], 'mime' => $image['mime'], 'extension' => $extension ];
}

function editor_product_details( $url ) {
	$preview = preview_product( $url );
	$remote = $preview['image'] ?? '';
	unset( $preview['image'] );
	if ( $remote ) {
		$preview['imageAvailable'] = true;
		$image = fetch_preview_image( $remote, MB_IN_BYTES );
		if ( $image ) {
			$preview['image'] = 'data:' . $image['mime'] . ';base64,' . base64_encode( $image['bytes'] );
		}
	}
	return $preview;
}

function import_preview_image( $url, $name ) {
	$image = current_user_can( 'upload_files' ) ? fetch_preview_image( $url, 4 * MB_IN_BYTES ) : null;
	if ( ! $image ) {
		return 0;
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$tmp = wp_tempnam( 'blogmerch-image' );
	if ( ! $tmp ) {
		return 0;
	}
	try {
		if ( false === file_put_contents( $tmp, $image['bytes'] ) ) {
			return 0;
		}
		$id = media_handle_sideload( [ 'tmp_name' => $tmp, 'name' => ( sanitize_file_name( $name ) ?: 'product' ) . '.' . $image['extension'] ], 0, $name );
		return is_wp_error( $id ) ? 0 : (int) $id;
	} finally {
		if ( is_file( $tmp ) ) {
			wp_delete_file( $tmp );
		}
	}
}
