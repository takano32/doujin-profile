<?php
/**
 * 販売サイトを読むための HTTP (lib/Import/HttpClient.php) の、WordPress での中身。転送 (302) は追わない。
 */

namespace DoujinProfile;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use DoujinProfile\Import\HttpClient;
use DoujinProfile\Import\HttpResponse;

final class WordPressHttpClient implements HttpClient {

	public function get( string $url, array $headers = array() ): HttpResponse {
		return self::response(
			wp_safe_remote_get(
				$url,
				array(
					'timeout'             => 15,
					'redirection'         => 0,
					'limit_response_size' => 2 * MB_IN_BYTES,
					'headers'             => $headers,
				)
			)
		);
	}

	public function head( string $url ): HttpResponse {
		return self::response(
			wp_safe_remote_head(
				$url,
				array(
					'timeout'     => 10,
					'redirection' => 0,
				)
			)
		);
	}

	/**
	 * @param array|\WP_Error $response wp_safe_remote_* の結果。
	 */
	private static function response( $response ): HttpResponse {
		return is_wp_error( $response ) ? new HttpResponse( 0 ) : new HttpResponse(
			(int) wp_remote_retrieve_response_code( $response ),
			(string) wp_remote_retrieve_body( $response ),
			(string) wp_remote_retrieve_header( $response, 'content-type' )
		);
	}
}
