<?php
/**
 * 販売サイトの商品情報 (docs/domain.md §3.4)。どの販売サイトも同じ形 (Import\ProductInfo) で読む。
 * 読み方は販売サイトごとに lib/Import/*Reader.php。足すときは、ProductReader を実装して product_readers() に足す。
 */

namespace DoujinProfile;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use DoujinProfile\Domain\Sample;
use DoujinProfile\Import\DlsiteReader;
use DoujinProfile\Import\FanzaReader;
use DoujinProfile\Import\ProductFailure;
use DoujinProfile\Import\ProductInfo;
use DoujinProfile\Import\ProductReader;
use DoujinProfile\Parts\ShopDefinition;
use WP_Error;

/**
 * 販売サイト (キー) → 商品情報の読み方。
 *
 * @return array<string, ProductReader>
 */
function product_readers(): array {
	static $readers = null;

	return $readers ??= array(
		'fanza'  => new FanzaReader( new WordPressHttpClient() ),
		'dlsite' => new DlsiteReader( new WordPressHttpClient() ),
	);
}

/**
 * 商品情報を読む。1 時間はトランジェントに持つ (サンプルを 1 枚ずつ取るたびに読み直さないため)。
 *
 * @param ShopDefinition $shop       販売サイト。
 * @param string         $product_id 商品 ID (形は検査済み)。
 * @param bool           $fresh      持っているものを使わずに読み直すか。
 */
function read_product( ShopDefinition $shop, string $product_id, bool $fresh = false ): ProductInfo|WP_Error {
	$reader = product_readers()[ $shop->key ] ?? null;
	if ( ! $reader ) {
		return new WP_Error( 'doujin_profile_cannot_read', "{$shop->name} からの取り込みはできません。", array( 'status' => 400 ) );
	}

	$cache_key = "doujin_profile_product_{$shop->key}_{$product_id}";
	$cached    = $fresh ? false : get_transient( $cache_key );
	if ( $cached instanceof ProductInfo ) {
		return $cached;
	}

	$info = $reader->read( $product_id );
	if ( ! $info instanceof ProductInfo ) {
		return to_wp_error( $info );
	}
	// 題が取れなかった (ページを読めなかった) ときは、短く持って読み直す。
	set_transient( $cache_key, $info, '' !== $info->title ? HOUR_IN_SECONDS : 5 * MINUTE_IN_SECONDS );

	return $info;
}

/**
 * サンプルの画像の URL の一覧。1 時間はトランジェントに持つ (連番の販売サイトでは 1 枚ずつ探るため)。
 *
 * @return string[]|WP_Error
 */
function sample_urls( ShopDefinition $shop, string $product_id, ProductInfo $info ): array|WP_Error {
	$cache_key = "doujin_profile_samples_{$shop->key}_{$product_id}";
	$urls      = get_transient( $cache_key );
	if ( is_array( $urls ) ) {
		return $urls;
	}

	$urls = $info->samples->urls( new WordPressHttpClient(), Sample::MAX_PAGES );
	if ( null === $urls ) {
		return to_wp_error( ProductFailure::connection( $shop->name ) );
	}
	set_transient( $cache_key, $urls, HOUR_IN_SECONDS );

	return $urls;
}
