<?php
/**
 * 店からの作品情報の取り方 (spec §8.3、docs/shops-design.md §2.7)。どの店も同じ形の結果を返す:
 *
 *   image_url      書影の URL
 *   title          題
 *   artists        作家 (作画担当) の名前の配列
 *   release_at     その店での発売日時 (ISO 8601)
 *   samples        サンプルの URL の一覧。一覧の無い店は null で、sample_format (連番の URL の形) を探る
 *
 * 取れない項目は空。ここは HTTP とトランジェントだけで、読み方は lib/Import/ (Fanza・Dlsite)。転送 (302) は追わない。
 * 店を足すときは、読み方を 1 つ書いて doujin_profile_source_readers() に足す。
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use DoujinProfile\Failure;
use DoujinProfile\Import\Dlsite;
use DoujinProfile\Import\Fanza;
use DoujinProfile\Import\SampleUrls;
use DoujinProfile\Import\ShopFailure;
use DoujinProfile\Shops\Shop;

/**
 * 店 → 作品情報の読み方 (fn( string $id ): array|Failure)。
 *
 * @return array<string, callable>
 */
function doujin_profile_source_readers() {
	return array(
		'fanza'  => 'doujin_profile_read_fanza',
		'dlsite' => 'doujin_profile_read_dlsite',
	);
}

/**
 * 作品情報。1 時間はトランジェントに持つ (サンプルを 1 枚ずつ取るたびに読み直さないため)。
 *
 * @param array $product ProductId::parse() の結果 (service・id)。
 * @return array|WP_Error 形はこのファイルの先頭。
 */
function doujin_profile_source( $product ) {
	$cache_key = "doujin_profile_source_{$product['service']}_{$product['id']}";
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	$source = call_user_func( doujin_profile_source_readers()[ $product['service'] ], $product['id'] );
	if ( $source instanceof Failure ) {
		return doujin_profile_wp_error( $source );
	}
	// 題が取れなかった (店のページを読めなかった) ときは、短く持って読み直す。
	set_transient( $cache_key, $source, '' !== $source['title'] ? HOUR_IN_SECONDS : 5 * MINUTE_IN_SECONDS );

	return $source;
}

/**
 * FANZA: 作品のページの HTML を読む。ページが読めなくても、画像は番号から取れるので失敗にしない (その番号が無いときだけ失敗)。
 *
 * @param string $id 商品 ID (例 d_737824)。
 * @return array|Failure
 */
function doujin_profile_read_fanza( $id ) {
	$response = wp_safe_remote_get(
		Shop::of( 'fanza' )->pageUrl( $id ),
		array(
			'timeout'             => 15,
			'redirection'         => 0,
			'limit_response_size' => 2 * MB_IN_BYTES,
			'headers'             => array( 'Cookie' => Fanza::COOKIE ),
		)
	);
	$code     = (int) wp_remote_retrieve_response_code( $response );
	if ( 404 === $code ) {
		return ShopFailure::notFound( 'fanza', $id );
	}

	return Fanza::source( $id, 200 === $code ? (string) wp_remote_retrieve_body( $response ) : '', 'sanitize_text_field', wp_timezone() );
}

/**
 * DLsite: 作品情報の JSON を読む。
 *
 * @param string $id 商品 ID (例 RJ01634826)。
 * @return array|Failure
 */
function doujin_profile_read_dlsite( $id ) {
	$response = wp_safe_remote_get( Dlsite::apiUrl( $id ), array( 'timeout' => 15 ) );
	if ( is_wp_error( $response ) ) {
		return ShopFailure::connection( 'dlsite' );
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	if ( 200 !== $code ) {
		return ShopFailure::http( 'dlsite', $code );
	}

	return Dlsite::parse( json_decode( wp_remote_retrieve_body( $response ), true ), $id, 'sanitize_text_field', wp_timezone(), DOUJIN_PROFILE_MAX_SAMPLES );
}

/**
 * サンプル画像の URL の一覧。一覧が無ければ連番を HEAD で探る (枚数は 1 時間トランジェントに持つ)。
 *
 * @param array $product 商品 ID (service・id)。
 * @param array $source  作品情報。
 * @return string[]|WP_Error
 */
function doujin_profile_sample_urls( $product, $source ) {
	if ( is_array( $source['samples'] ) ) {
		return $source['samples'];
	}

	$cache_key = "doujin_profile_samples_{$product['service']}_{$product['id']}";
	$count     = get_transient( $cache_key );
	if ( false === $count ) {
		$count = SampleUrls::count(
			$source['sample_format'],
			DOUJIN_PROFILE_MAX_SAMPLES,
			static function ( $url ) {
				$response = wp_safe_remote_head( $url, array( 'timeout' => 10, 'redirection' => 0 ) );
				if ( is_wp_error( $response ) ) {
					return null;
				}

				return array(
					'code' => (int) wp_remote_retrieve_response_code( $response ),
					'type' => (string) wp_remote_retrieve_header( $response, 'content-type' ),
				);
			}
		);
		if ( null === $count ) {
			return doujin_profile_wp_error( ShopFailure::connection( $product['service'] ) );
		}
		set_transient( $cache_key, $count, HOUR_IN_SECONDS );
	}

	return SampleUrls::numbered( $source['sample_format'], (int) $count );
}
