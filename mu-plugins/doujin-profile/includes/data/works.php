<?php
/**
 * 作品 (docs/domain.md) と WordPress の投稿の対応。メタのキーと読み出しはここだけに置く。
 *
 *   投稿 1 件 = 作品 1 件。投稿は作品にだけ使う。
 *   タイトル・あらすじ (抜粋)・パッケージ画像 (アイキャッチ)・作家 (分類) は、コアの項目
 *   doujin_profile_shops         販売先の一覧。1 件の形は Domain\Shop
 *   doujin_profile_sample_pages  サンプルのページの画像の添付 ID (順 = 読む順)
 */

namespace DoujinProfile;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use DoujinProfile\Domain\Sample;
use DoujinProfile\Domain\Shop;
use DoujinProfile\Domain\ShopList;
use DoujinProfile\Domain\Work;
use WP_Post;

const WORK_POST_TYPE    = 'post';
const SHOPS_META        = 'doujin_profile_shops';
const SAMPLE_PAGES_META = 'doujin_profile_sample_pages';

/**
 * 作品を読む。作品でない投稿・無い投稿なら null。
 */
function work( int $post_id ): ?Work {
	$post = get_post( $post_id );
	if ( ! $post || WORK_POST_TYPE !== $post->post_type ) {
		return null;
	}
	$artists = get_the_terms( $post, ARTIST_TAXONOMY );

	return new Work(
		id: $post->ID,
		title: $post->post_title,
		summary: $post->post_excerpt,
		artists: is_array( $artists ) ? wp_list_pluck( $artists, 'name' ) : array(),
		cover: (int) get_post_thumbnail_id( $post ),
		sample: Sample::fromArray( get_post_meta( $post->ID, SAMPLE_PAGES_META, true ) ),
		shops: ShopList::fromArray( get_post_meta( $post->ID, SHOPS_META, true ) ),
	);
}

/**
 * すべての作品の投稿 (新しい順)。
 *
 * @param string[] $statuses 投稿の状態。
 * @return WP_Post[]
 */
function work_posts( array $statuses = array( 'publish', 'future', 'draft', 'pending', 'private' ) ): array {
	return get_posts(
		array(
			'post_type'      => WORK_POST_TYPE,
			'post_status'    => $statuses,
			'posts_per_page' => -1,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => true,
		)
	);
}

/**
 * 販売先を保存する。
 */
function save_shops( int $post_id, ShopList $shops ): void {
	update_post_meta( $post_id, SHOPS_META, wp_slash( $shops->toArray() ) );
}

/**
 * 販売先を、保存する形にそろえる (メタの sanitize_callback)。
 */
function sanitize_shops( mixed $value ): array {
	return ShopList::fromArray( $value )->toArray();
}

/**
 * サンプルのページを、保存する形にそろえる (メタの sanitize_callback)。
 */
function sanitize_sample_pages( mixed $value ): array {
	return Sample::fromArray( $value )->pages;
}

/**
 * メタの登録 (サイト単位。init で毎回)。
 */
function register_work_meta(): void {
	foreach ( array(
		SHOPS_META        => array( '販売先', '販売サイト・商品 ID・発売日時', 'sanitize_shops', ShopList::MAX, Shop::schema() ),
		SAMPLE_PAGES_META => array(
			'サンプルのページ',
			'画像の添付 ID。順 = 読む順',
			'sanitize_sample_pages',
			Sample::MAX_PAGES,
			array(
				'type'    => 'integer',
				'minimum' => 1,
			),
		),
	) as $key => list( $label, $description, $sanitize, $max, $schema ) ) {
		register_post_meta(
			WORK_POST_TYPE,
			$key,
			array(
				'single'            => true,
				'type'              => 'array',
				'label'             => $label,
				'description'       => $description,
				'default'           => array(),
				'auth_callback'     => __NAMESPACE__ . '\\can_edit_work_meta',
				'sanitize_callback' => __NAMESPACE__ . '\\' . $sanitize,
				'show_in_rest'      => array(
					'schema' => array(
						'type'     => 'array',
						'maxItems' => $max,
						'items'    => $schema,
					),
				),
			)
		);
	}
}
add_action( 'init', __NAMESPACE__ . '\\register_work_meta' );

/**
 * メタを書けるのは、その投稿を編集できる人だけ。
 *
 * @param bool   $allowed   既定の判定。
 * @param string $meta_key  メタのキー。
 * @param int    $object_id 投稿 ID。
 */
function can_edit_work_meta( $allowed, $meta_key, $object_id ): bool {
	return current_user_can( 'edit_post', (int) $object_id );
}
