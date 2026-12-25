<?php
/**
 * 前の版へ戻せるようにしておくための仮のもの (docs/domain.md §4)。**T58 の公開が落ち着いたら、このファイルと古いキーを消す。**
 *
 * - 前の版は古いキーしか読まないので、保存のたびに同じ内容を古いキーにも書き出す。新しい版は古いキーを読まない。
 *     投稿メタ doujin_shop_links・doujin_release_at・doujin_sample_ids、設定 doujin_profile_links・doujin_profile_preparing
 * - 入れ替える前から開いていたマイページは、古いキーを送ってくる。黙って捨てると「保存しました」と出て中身が消えるので、断る。
 */

namespace DoujinProfile;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use DoujinProfile\Domain\CirclePage;
use DoujinProfile\Domain\SocialAccount;
use DoujinProfile\Parts\JapanTime;
use DoujinProfile\Parts\Link;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

/**
 * 古い形のリンク 1 件。
 */
function old_link( string $service, Link $link, string $label ): array {
	return array(
		'service'   => $service,
		'url'       => $link->url,
		'label'     => $label,
		'sponsored' => $link->sponsored,
	);
}

/**
 * 作品 1 件を、古い形で書く。
 */
function write_old_work( int $post_id ): void {
	$work = work( $post_id );
	if ( ! $work ) {
		return;
	}

	// 新しいキーがまだ無いもの (移し替えていない作品) は、古いキーがただ 1 つの中身なので、空で上書きしない。
	if ( metadata_exists( 'post', $post_id, SAMPLE_PAGES_META ) ) {
		update_post_meta( $post_id, 'doujin_sample_ids', $work->sample->pages );
	}
	if ( ! metadata_exists( 'post', $post_id, SHOPS_META ) ) {
		return;
	}

	$affiliate_ids = circle()->affiliateIds;
	$statuses      = $work->shops->statuses( time() );
	$links         = array();
	foreach ( $work->shops as $i => $shop ) {
		$link = $shop->link( $affiliate_ids, $statuses[ $i ] );
		if ( $link ) {
			$links[] = old_link( $shop->definition->key, $link, $shop->label );
		}
	}
	update_post_meta( $post_id, 'doujin_shop_links', wp_slash( $links ) );
	update_post_meta( $post_id, 'doujin_release_at', $work->shops->firstReleaseAt()?->format( JapanTime::FORMAT ) ?? '' );
}

/**
 * 作品のメタが変わったとき。
 *
 * @param int    $meta_id  メタ ID。
 * @param int    $post_id  投稿 ID。
 * @param string $meta_key メタのキー。
 */
function write_old_work_on_change( $meta_id, $post_id, $meta_key ): void {
	if ( in_array( $meta_key, array( SHOPS_META, SAMPLE_PAGES_META ), true ) ) {
		write_old_work( (int) $post_id );
	}
}
add_action( 'added_post_meta', __NAMESPACE__ . '\\write_old_work_on_change', 20, 3 );
add_action( 'updated_post_meta', __NAMESPACE__ . '\\write_old_work_on_change', 20, 3 );

/**
 * 発売日時が来たとき (予告ページのリンクが、発売後のリンクに替わる)。
 *
 * @param int $post_id 投稿 ID。
 */
function write_old_work_on_release( $post_id ): void {
	write_old_work( (int) $post_id );
}
add_action( RELEASE_HOOK, __NAMESPACE__ . '\\write_old_work_on_release', 20 );

/**
 * サイトの設定を、古い形で書く。アフィリエイト ID が変わると作品のリンクも変わるので、作品も書き直す。
 */
function write_old_settings(): void {
	$circle = circle();
	update_option(
		'doujin_profile_links',
		array(
			'shops'    => array_map( static fn( CirclePage $page ): array => old_link( $page->definition->key, $page->link( $circle->affiliateIds ), $page->label ), $circle->circlePages ),
			'accounts' => array_map( static fn( SocialAccount $account ): array => old_link( $account->service, $account->link(), $account->label ), $circle->socialAccounts ),
		)
	);
	foreach ( work_posts() as $post ) {
		write_old_work( $post->ID );
	}
}
foreach ( array( AFFILIATE_IDS_OPTION, CIRCLE_PAGES_OPTION, SOCIAL_ACCOUNTS_OPTION ) as $old_version_option ) {
	add_action( "add_option_{$old_version_option}", __NAMESPACE__ . '\\write_old_settings', 20, 0 );
	add_action( "update_option_{$old_version_option}", __NAMESPACE__ . '\\write_old_settings', 20, 0 );
}

/**
 * 準備中の印を、古い名前にも書く。前の版に戻したとき、準備中のサイトが公開されてしまわないように。
 */
function write_old_coming_soon(): void {
	update_option( 'doujin_profile_preparing', is_site_coming_soon() );
}
add_action( 'add_option_doujin_profile_coming_soon', __NAMESPACE__ . '\\write_old_coming_soon', 20, 0 );
add_action( 'update_option_doujin_profile_coming_soon', __NAMESPACE__ . '\\write_old_coming_soon', 20, 0 );

/**
 * 新しいサイトの分。wp dp invite の印は、コアがフックを通さずに書くので、上の 2 つでは拾えない。
 *
 * @param \WP_Site $new_site できたサイト。
 */
function write_old_coming_soon_of_new_site( $new_site ): void {
	switch_to_blog( $new_site->id );
	write_old_coming_soon();
	restore_current_blog();
}
add_action( 'wp_initialize_site', __NAMESPACE__ . '\\write_old_coming_soon_of_new_site', 110 );

/**
 * 前の版の画面からの保存を断る。画面には文がそのまま出て、入力は残る。
 *
 * @param mixed           $response いまの応答。
 * @param array           $handler  経路の処理。
 * @param WP_REST_Request $request  リクエスト。
 * @return mixed
 */
function reject_old_screen( $response, $handler, $request ) {
	if ( WP_REST_Server::READABLE === $request->get_method() ) {
		return $response;
	}
	$meta     = is_array( $request['meta'] ) ? $request['meta'] : array();
	$is_old   = array_intersect_key( $meta, array_flip( array( 'doujin_shop_links', 'doujin_release_at', 'doujin_sample_ids', 'doujin_release_label' ) ) );
	$old_post = ( $is_old || null !== $request['artist'] ) && str_starts_with( $request->get_route(), '/wp/v2/posts' );
	$old_site = '/wp/v2/settings' === $request->get_route() && null !== $request['doujin_profile_links'];

	return $old_post || $old_site
		? new WP_Error( 'doujin_profile_old_screen', 'マイページが新しくなりました。この画面は古いので、入力した内容を控えてから、ページを読み込み直してください。', array( 'status' => 409 ) )
		: $response;
}
add_filter( 'rest_request_before_callbacks', __NAMESPACE__ . '\\reject_old_screen', 10, 3 );
