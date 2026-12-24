<?php
/**
 * 作品の並び (docs/domain.md §3.3)。予告作品を発売が近い順に先頭へ、ほかは公開日時の新しい順。
 *
 * 決め方は Parts\SortKey。ここは、それを投稿の menu_order と公開日時に写し、作品を並べる問い合わせに順を指定する。
 * 発売日時が来たら 1 回、発売日時を販売サイトで確かめて (release-check.php)、保存し直す (コア標準の WP-Cron)。
 */

namespace DoujinProfile;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use DoujinProfile\Domain\ShopList;
use DoujinProfile\Parts\SortKey;
use WP_Post;
use WP_Query;

/** 発売日時が来たときの予定 (引数は作品の投稿 ID)。 */
const RELEASE_HOOK = 'doujin_profile_release';

/** 作品の一覧の並べ方。 */
const WORKS_ORDERBY = array(
	'menu_order' => 'DESC',
	'date'       => 'DESC',
	'ID'         => 'DESC', // 同じ日の作品が、「さらに作品を見る」の前後で重なったり抜けたりしないように。
);

/**
 * 保存される投稿に、並びを写す (公開する作品だけ。下書きの日付はコアの既定に任せる)。
 *
 * 販売先は、同じ保存で渡された meta_input があればそれを、無ければ保存済みのメタを見る
 * (REST はメタを投稿のあとに保存するので、そちらは on_shops_changed() が受けて保存し直す)。
 *
 * @param array $data    保存される投稿データ (サニタイズ済み)。
 * @param array $postarr 渡された投稿データ。
 * @return array
 */
function apply_sort_key( $data, $postarr ) {
	if ( WORK_POST_TYPE !== $data['post_type'] || ! in_array( $data['post_status'], array( 'publish', 'future' ), true ) ) {
		return $data;
	}

	$meta_input = is_array( $postarr['meta_input'] ?? null ) ? $postarr['meta_input'] : array();
	if ( array_key_exists( SHOPS_META, $meta_input ) ) {
		$shops = ShopList::fromArray( $meta_input[ SHOPS_META ] );
	} elseif ( ! empty( $postarr['ID'] ) ) {
		$shops = work( (int) $postarr['ID'] )?->shops;
	}
	if ( empty( $shops ) ) {
		return $data;
	}

	$key                = SortKey::of( $shops, time() );
	$data['menu_order'] = $key->menuOrder;
	$published_at       = $key->publishedAt;
	if ( null === $published_at && $key->menuOrder > 0 && 'future' === $data['post_status'] ) {
		$published_at = time(); // 予告作品を未来の日付で公開しても、「予約」にはしない。
	}
	if ( null !== $published_at ) {
		$data['post_date_gmt'] = gmdate( 'Y-m-d H:i:s', $published_at );
		$data['post_date']     = get_date_from_gmt( $data['post_date_gmt'] );
		$data['post_status']   = 'publish';
	}

	return $data;
}
add_filter( 'wp_insert_post_data', __NAMESPACE__ . '\\apply_sort_key', 10, 2 );

/**
 * 並びが、販売先から決まるものとずれているか。
 */
function is_out_of_order( WP_Post $post, ShopList $shops ): bool {
	$key = SortKey::of( $shops, time() );
	if ( 'future' === $post->post_status ) {
		return $key->menuOrder > 0 || null !== $key->publishedAt; // 販売先から決まるなら、「予約」にはしない。
	}

	return 'publish' === $post->post_status && (
		$post->menu_order !== $key->menuOrder
		|| ( null !== $key->publishedAt && gmdate( 'Y-m-d H:i:s', $key->publishedAt ) !== $post->post_date_gmt )
	);
}

/**
 * 作品をそのまま保存し直す (並びを写し直すため)。
 *
 * 中身は変えないので、保存のあいだだけコアの kses を外す: WP-Cron にはログイン中のユーザがいないため、そのままだと本文が書き換わりうる。
 */
function resave_work( int $post_id ): void {
	// wp_update_post() は、キャッシュの投稿に重ねて全部の列を書く。古いキャッシュ (販売サイトを読んでいるあいだに、
	// 持ち主が題や状態を保存した) で書くと元に戻してしまうので、読み直してから。
	clean_post_cache( $post_id );
	kses_remove_filters();
	wp_update_post( array( 'ID' => $post_id ) );
	kses_init(); // いまのユーザに合わせて掛け直す。
}

/**
 * 販売先が (REST などで投稿の保存のあとに) 変わったら、並びを直し、予定を入れ直す。
 *
 * @param int    $meta_id  メタ ID。
 * @param int    $post_id  投稿 ID。
 * @param string $meta_key メタのキー。
 */
function on_shops_changed( $meta_id, $post_id, $meta_key ): void {
	if ( SHOPS_META !== $meta_key ) {
		return;
	}

	// wp_insert_post() は「投稿を更新 → meta_input のメタ → キャッシュを消す」の順なので、ここではキャッシュが更新前のことがある。
	// 古い中身で保存し直すと、いま書かれたばかりの題や状態を元に戻してしまう。
	clean_post_cache( (int) $post_id );
	$work = work( (int) $post_id );
	if ( $work && is_out_of_order( get_post( $work->id ), $work->shops ) ) {
		resave_work( $work->id );
	}
	schedule_release( (int) $post_id );
}
add_action( 'added_post_meta', __NAMESPACE__ . '\\on_shops_changed', 10, 3 );
add_action( 'updated_post_meta', __NAMESPACE__ . '\\on_shops_changed', 10, 3 );

/**
 * 次の発売日時に、予定を 1 回入れる (公開中の作品だけ)。もう無ければ予定を消す。
 *
 * @param int $post_id 投稿 ID。
 */
function schedule_release( $post_id ): void {
	$args    = array( (int) $post_id );
	$work    = 'publish' === get_post_status( (int) $post_id ) ? work( (int) $post_id ) : null;
	$at      = $work?->shops->nextReleaseTime( time() );
	$planned = wp_next_scheduled( RELEASE_HOOK, $args );
	if ( $planned === ( $at ?? false ) ) {
		return;
	}

	wp_clear_scheduled_hook( RELEASE_HOOK, $args );
	if ( null !== $at ) {
		wp_schedule_single_event( $at, RELEASE_HOOK, $args );
	}
}
add_action( 'wp_after_insert_post', __NAMESPACE__ . '\\schedule_release' );

/**
 * 投稿を完全に消したら、予定も消す。
 *
 * @param int $post_id 投稿 ID。
 */
function forget_release( $post_id ): void {
	wp_clear_scheduled_hook( RELEASE_HOOK, array( (int) $post_id ) );
}
add_action( 'deleted_post', __NAMESPACE__ . '\\forget_release' );

/**
 * 発売日時が来た: 販売サイトで日時を確かめ (直前に延期されていれば直る)、並べ直す。次の発売日時があれば、保存のときに予定が入る。
 *
 * @param int $post_id 投稿 ID。
 */
function on_release( $post_id ): void {
	if ( 'publish' === get_post_status( (int) $post_id ) && work( (int) $post_id ) ) {
		check_releases( (int) $post_id );
		resave_work( (int) $post_id );
	}
}
add_action( RELEASE_HOOK, __NAMESPACE__ . '\\on_release' );

/**
 * クエリーループ (トップページなど) で作品を新しい順に並べるときは、予告作品を先頭にする。「さらに作品を見る」も同じ問い合わせ。
 *
 * @param array $query クエリーの引数。
 * @return array
 */
function order_query_loop( $query ) {
	if ( WORK_POST_TYPE === ( $query['post_type'] ?? '' ) && 'date' === ( $query['orderby'] ?? 'date' ) && 'DESC' === strtoupper( $query['order'] ?? 'DESC' ) && empty( $query['s'] ) ) {
		$query['orderby'] = WORKS_ORDERBY;
	}

	return $query;
}
add_filter( 'query_loop_block_query_vars', __NAMESPACE__ . '\\order_query_loop' );

/**
 * 作家ごとの一覧も同じ並びにする。
 *
 * @param WP_Query $query クエリー。
 */
function order_artist_archive( $query ): void {
	if ( ! is_admin() && $query->is_main_query() && $query->is_tax( ARTIST_TAXONOMY ) && ! $query->get( 'orderby' ) ) {
		$query->set( 'orderby', WORKS_ORDERBY );
	}
}
add_action( 'pre_get_posts', __NAMESPACE__ . '\\order_artist_archive' );
