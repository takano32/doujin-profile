<?php
/**
 * 作品の並び (公開日時)。保存時の 1 ルール: 公開日時 = いちばん早い発売日時と今の早いほう (docs/shops-design.md §2.4)。
 *
 * 未来の日付のままだと「予約」になって公開されないため。公開する作品 (publish。コアが未来の日付で future に変えたものも含む) で、
 * 販売先に発売日時があるときだけ効く。下書きの日付はコアの既定に任せる。計算は lib/Shops/Release.php。
 *
 * 発売前に公開した作品は「最後に保存した日時」に並ぶので、発売日時になったら 1 回だけ保存し直して並べ直す
 * (コア標準の WP-Cron。フック doujin_profile_reorder。ユーザ裁定 2026-12-25「自動で並べ直す」)。
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use DoujinProfile\Shops\Release;

/** 発売日時になったら並べ直す予定 (引数は作品の投稿 ID)。 */
const DOUJIN_PROFILE_REORDER_HOOK = 'doujin_profile_reorder';

/**
 * 販売先から、ルールに従う公開日時 (GMT、MySQL 形式) を求める。
 *
 * @param array $shops 正規化済みの販売先。
 * @return string|null 決められなければ null (コアの既定に任せる)。
 */
function doujin_profile_shops_post_date_gmt( $shops ) {
	return Release::postDateGmt( $shops, time(), wp_timezone() );
}

/**
 * 販売先は、同じ保存で渡された meta_input があればそれを、無ければ保存済みのメタを見る
 * (REST はメタを投稿のあとに保存するので、そちらは doujin_profile_shops_changed() が受けて再保存する)。
 *
 * @param array $data    保存される投稿データ (サニタイズ済み)。
 * @param array $postarr 渡された投稿データ。
 * @return array
 */
function doujin_profile_apply_release_date( $data, $postarr ) {
	if ( 'post' !== $data['post_type'] || ! in_array( $data['post_status'], array( 'publish', 'future' ), true ) ) {
		return $data;
	}

	if ( isset( $postarr['meta_input'] ) && is_array( $postarr['meta_input'] ) && array_key_exists( 'doujin_shops', $postarr['meta_input'] ) ) {
		$shops = doujin_profile_sanitize_shops( $postarr['meta_input']['doujin_shops'] );
	} elseif ( ! empty( $postarr['ID'] ) ) {
		$shops = doujin_profile_shops( (int) $postarr['ID'] );
	} else {
		return $data;
	}

	$date_gmt = doujin_profile_shops_post_date_gmt( $shops );
	if ( null === $date_gmt ) {
		return $data;
	}

	$data['post_date_gmt'] = $date_gmt;
	$data['post_date']     = get_date_from_gmt( $date_gmt );
	$data['post_status']   = 'publish'; // 今より先にはならないので、予約 (future) にはしない。

	return $data;
}
add_filter( 'wp_insert_post_data', 'doujin_profile_apply_release_date', 10, 2 );

/**
 * 販売先のメタが (REST などで投稿の保存のあとに) 変わったら、公開日時をルールに合わせて再保存し、並べ直しの予定を入れ直す。
 *
 * 再保存は wp_update_post() → doujin_profile_apply_release_date() の経路で、ここでは日付を計算しない。
 * 公開日時がすでに合っているときは何もしない (無駄な保存をしない)。
 *
 * @param int    $meta_id  メタ ID。
 * @param int    $post_id  投稿 ID。
 * @param string $meta_key メタのキー。
 */
function doujin_profile_shops_changed( $meta_id, $post_id, $meta_key ) {
	if ( 'doujin_shops' !== $meta_key ) {
		return;
	}

	$post = get_post( $post_id );
	if ( ! $post || 'post' !== $post->post_type ) {
		return;
	}
	if ( in_array( $post->post_status, array( 'publish', 'future' ), true ) ) {
		$date_gmt = doujin_profile_shops_post_date_gmt( doujin_profile_shops( $post_id ) );
		if ( null !== $date_gmt && ( $date_gmt !== $post->post_date_gmt || 'publish' !== $post->post_status ) ) {
			wp_update_post( array( 'ID' => $post_id ) );
		}
	}
	doujin_profile_schedule_reorder( $post_id );
}
add_action( 'added_post_meta', 'doujin_profile_shops_changed', 10, 3 );
add_action( 'updated_post_meta', 'doujin_profile_shops_changed', 10, 3 );

/**
 * 並べ直しの予定を入れ直す: 公開中で、いちばん早い発売日時がまだ先のときだけ、その時刻に 1 回。
 *
 * @param int $post_id 作品の投稿 ID。
 */
function doujin_profile_schedule_reorder( $post_id ) {
	$post_id = (int) $post_id;
	$at      = 'post' === get_post_type( $post_id ) && 'publish' === get_post_status( $post_id )
		? Release::sortTime( doujin_profile_shops( $post_id ), wp_timezone() )
		: null;
	$next    = wp_next_scheduled( DOUJIN_PROFILE_REORDER_HOOK, array( $post_id ) );
	$at      = null !== $at && $at > time() ? $at : false;
	if ( $next === $at ) {
		return;
	}

	wp_clear_scheduled_hook( DOUJIN_PROFILE_REORDER_HOOK, array( $post_id ) );
	if ( $at ) {
		wp_schedule_single_event( $at, DOUJIN_PROFILE_REORDER_HOOK, array( $post_id ) );
	}
}
add_action( 'wp_after_insert_post', 'doujin_profile_schedule_reorder' );

/**
 * 発売日時になった作品を並べ直す (保存し直すだけ。公開日時は保存時のルールが決める)。
 *
 * WP-Cron にはログイン中のユーザがいないので、そのまま保存すると本文がコアの kses で書き換わりうる。保存のあいだだけ外す。
 *
 * @param int $post_id 作品の投稿 ID。
 */
function doujin_profile_reorder( $post_id ) {
	if ( 'post' !== get_post_type( $post_id ) || 'publish' !== get_post_status( $post_id ) ) {
		return;
	}

	kses_remove_filters();
	wp_update_post( array( 'ID' => (int) $post_id ) );
	kses_init(); // いまのユーザに合わせて掛け直す。
}
add_action( DOUJIN_PROFILE_REORDER_HOOK, 'doujin_profile_reorder' );
