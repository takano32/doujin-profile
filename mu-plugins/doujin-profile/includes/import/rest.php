<?php
/**
 * 販売サイトからの取り込みの入口。唯一の独自 REST (spec §8.3)。マイページの、作品の販売先の欄から呼ぶ。
 *
 *   GET  /wp-json/doujin-profile/v1/works/<投稿 ID>/product       商品情報を読む (何も保存しない)
 *   POST /wp-json/doujin-profile/v1/works/<投稿 ID>/cover         パッケージ画像を取ってメディアに入れ、アイキャッチにする
 *   GET  /wp-json/doujin-profile/v1/works/<投稿 ID>/sample-pages  サンプルの枚数と、取り込み済みの添付
 *   POST /wp-json/doujin-profile/v1/works/<投稿 ID>/sample-pages  index 枚目を取ってメディアに入れる
 *
 * どれも shop (販売サイト) と product_id (商品 ID) を受け取る。番号の形から販売サイトを推測しない。任意の URL は受けない。
 * サンプルを 1 枚ずつ取るのは、さくらの実行時間の上限に収めるため。
 * 題・作家・発売日時・ページの並びは画面が未保存の編集として受け取り、持ち主が「保存」で標準の REST に書く (保存口を増やさない)。
 * 同じ画像は 2 度取らない (添付のメタに元の URL を残し、同じ作品の下で照合する。media.php)。
 */

namespace DoujinProfile;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use DoujinProfile\Domain\Sample;
use DoujinProfile\Import\ImportTitle;
use DoujinProfile\Import\ProductInfo;
use DoujinProfile\Parts\JapanTime;
use DoujinProfile\Parts\ShopDefinition;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

const REST_NAMESPACE = 'doujin-profile/v1';

/**
 * 経路の登録。
 */
function register_import_routes(): void {
	$args  = array(
		'shop'       => array(
			'type'        => 'string',
			'required'    => true,
			'description' => '販売サイト',
			'enum'        => array_keys( product_readers() ),
		),
		'product_id' => array(
			'type'        => 'string',
			'required'    => true,
			'description' => '商品 ID (例 d_737824、RJ01634826)',
			'maxLength'   => 60,
		),
		'title'      => array(
			'type'              => 'string',
			'default'           => '',
			'description'       => '画面で入力中のタイトル (販売サイトから題を取れないときの、添付の題名に使う)',
			'maxLength'         => 300,
			'sanitize_callback' => 'sanitize_text_field',
		),
	);
	$route = static fn( string $method, string $callback, array $more = array() ): array => array(
		'methods'             => $method,
		'callback'            => __NAMESPACE__ . '\\' . $callback,
		'permission_callback' => __NAMESPACE__ . '\\can_import',
		'args'                => $args + $more,
	);

	register_rest_route( REST_NAMESPACE, '/works/(?P<id>\d+)/product', $route( WP_REST_Server::READABLE, 'rest_read_product' ) );
	register_rest_route( REST_NAMESPACE, '/works/(?P<id>\d+)/cover', $route( WP_REST_Server::CREATABLE, 'rest_import_cover' ) );
	register_rest_route(
		REST_NAMESPACE,
		'/works/(?P<id>\d+)/sample-pages',
		array(
			$route( WP_REST_Server::READABLE, 'rest_list_sample_pages' ),
			$route(
				WP_REST_Server::CREATABLE,
				'rest_import_sample_page',
				array(
					'index' => array(
						'type'        => 'integer',
						'required'    => true,
						'description' => '何枚目か (1 から)',
						'minimum'     => 1,
						'maximum'     => Sample::MAX_PAGES,
					),
				)
			),
		)
	);
}
add_action( 'rest_api_init', __NAMESPACE__ . '\\register_import_routes' );

/**
 * 権限: 画像を上げられて (upload_files)、その作品を編集できる人だけ。
 */
function can_import( WP_REST_Request $request ): bool|WP_Error {
	$work = work( (int) $request['id'] );
	if ( ! $work ) {
		return new WP_Error( 'doujin_profile_no_work', 'その作品が見つかりません。', array( 'status' => 404 ) );
	}
	if ( ! current_user_can( 'upload_files' ) || ! current_user_can( 'edit_post', $work->id ) ) {
		return new WP_Error( 'doujin_profile_forbidden', 'この作品に画像を取り込む権限がありません。', array( 'status' => rest_authorization_required_code() ) );
	}

	return true;
}

/**
 * リクエストの販売サイトと商品 ID。形が違えば 400。
 *
 * @return array{0: ShopDefinition, 1: string}|WP_Error
 */
function requested_product( WP_REST_Request $request ): array|WP_Error {
	$shop       = ShopDefinition::find( $request['shop'] );
	$product_id = $shop?->productId?->normalize( $request['product_id'] ) ?? '';

	return '' !== $product_id
		? array( $shop, $product_id )
		: new WP_Error( 'doujin_profile_invalid_product_id', "{$shop?->name} の商品 ID の形が違います。例: {$shop?->productId?->example}", array( 'status' => 400 ) );
}

/**
 * リクエストの商品情報。
 *
 * @return array{0: ShopDefinition, 1: string, 2: ProductInfo}|WP_Error
 */
function requested_product_info( WP_REST_Request $request ): array|WP_Error {
	$product = requested_product( $request );
	$info    = is_wp_error( $product ) ? $product : read_product( ...$product );

	return $info instanceof ProductInfo ? array( ...$product, $info ) : $info;
}

/**
 * 画面に渡す商品情報。どの販売サイトも同じ形。
 */
function product_response( ShopDefinition $shop, string $product_id, ProductInfo $info ): array {
	return array(
		'shop'       => $shop->key,
		'product_id' => $product_id,
		'release_at' => $info->releaseAt?->format( JapanTime::FORMAT ) ?? '',
		'undecided'  => $info->undecided,
		'title'      => $info->title,
		'artists'    => $info->artists,
	);
}

/**
 * 商品情報を読む (何も保存しない)。商品 ID を入れたときに、発売日時などの空いている欄を埋めるため。
 */
function rest_read_product( WP_REST_Request $request ): WP_REST_Response|WP_Error {
	$product = requested_product_info( $request );

	return is_wp_error( $product ) ? $product : rest_ensure_response( product_response( ...$product ) );
}

/**
 * パッケージ画像の取り込み。
 */
function rest_import_cover( WP_REST_Request $request ): WP_REST_Response|WP_Error {
	$product = requested_product_info( $request );
	if ( is_wp_error( $product ) ) {
		return $product;
	}
	list( , $product_id, $info ) = $product;

	$post_id       = (int) $request['id'];
	$previous_id   = (int) get_post_thumbnail_id( $post_id );
	$attachment_id = import_image( $info->coverUrl, $post_id, ImportTitle::resolve( $info->title, (string) $request['title'], $product_id ) );
	if ( is_wp_error( $attachment_id ) ) {
		return $attachment_id;
	}

	set_post_thumbnail( $post_id, $attachment_id );
	if ( $previous_id && $previous_id !== $attachment_id ) {
		delete_imported_cover( $previous_id, $post_id );
	}

	return rest_ensure_response(
		array(
			'featured_media' => $attachment_id,
			'cover_url'      => (string) wp_get_attachment_image_url( $attachment_id, 'medium' ),
		) + product_response( ...$product )
	);
}

/**
 * サンプルの枚数と、取り込み済みの添付 (画像は取らない)。
 *
 * @return WP_REST_Response|WP_Error { shop, product_id, …, pages: [ { index, attachment_id (未取り込みなら 0) } ] }
 */
function rest_list_sample_pages( WP_REST_Request $request ): WP_REST_Response|WP_Error {
	$product = requested_product_info( $request );
	$urls    = is_wp_error( $product ) ? $product : sample_urls( ...$product );
	if ( is_wp_error( $urls ) ) {
		return $urls;
	}
	$imported = imported_attachments( (int) $request['id'] );

	return rest_ensure_response(
		product_response( ...$product ) + array(
			'pages' => array_map(
				static fn( int $i, string $url ): array => array(
					'index'         => $i + 1,
					'attachment_id' => $imported[ $url ] ?? 0,
				),
				array_keys( $urls ),
				$urls
			),
		)
	);
}

/**
 * サンプルのページ 1 枚の取り込み。
 *
 * @return WP_REST_Response|WP_Error { index, attachment_id }
 */
function rest_import_sample_page( WP_REST_Request $request ): WP_REST_Response|WP_Error {
	$product = requested_product_info( $request );
	if ( is_wp_error( $product ) ) {
		return $product;
	}
	list( , $product_id, $info ) = $product;

	$index = (int) $request['index'];
	$url   = $info->samples->url( $index );
	if ( '' === $url ) {
		return new WP_Error( 'doujin_profile_no_sample', "{$index} 枚目のサンプル画像はありません。", array( 'status' => 404 ) );
	}
	$title         = ImportTitle::sample( ImportTitle::resolve( $info->title, (string) $request['title'], $product_id ), $index );
	$attachment_id = import_image( $url, (int) $request['id'], $title );

	return is_wp_error( $attachment_id ) ? $attachment_id : rest_ensure_response(
		array(
			'index'         => $index,
			'attachment_id' => $attachment_id,
		)
	);
}
