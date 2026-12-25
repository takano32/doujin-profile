<?php
/**
 * サイト内検索の手当て (spec §6.0。T31.2・T66.1): 作家名でも当たる、作品だけを探す、全角の空白でも言葉を区切れる。
 *
 * 標準の検索はタイトル・本文・抜粋を見る。検索語に名前が部分一致する作家 (分類 doujin_profile_artist) があれば、
 * その作家の作品も結果に含める。検索の SQL (posts_search) の前に OR で足すだけで、
 * 並び順・ページ送り・検索ブロックは標準のまま。高度な絞り込みは作らない。SQL の組み立ては lib/Search/ArtistSearch.php。
 */

namespace DoujinProfile;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use DoujinProfile\Search\ArtistSearch;

/**
 * 検索語に当たる作家の作品を、検索の WHERE 句に OR で足す。
 *
 * @param string   $search 検索の SQL (WHERE 句の一部)。
 * @param WP_Query $query  クエリー。
 * @return string
 */
function search_by_artist( $search, $query ) {
	global $wpdb;

	if ( '' === $search || empty( $query->query_vars['search_terms'] ) || ! is_array( $query->query_vars['search_terms'] ) ) {
		return $search;
	}

	$tt_ids = array();
	foreach ( $query->query_vars['search_terms'] as $term ) {
		$found = get_terms(
			array(
				'taxonomy'   => ARTIST_TAXONOMY,
				'name__like' => $term,
				'fields'     => 'tt_ids',
				'hide_empty' => true,
			)
		);
		if ( is_array( $found ) ) {
			$tt_ids = array_merge( $tt_ids, $found );
		}
	}

	$tt_ids = ArtistSearch::uniqueIds( $tt_ids );
	if ( ! $tt_ids ) {
		return $search;
	}

	return ArtistSearch::wrap( $search, $tt_ids, $wpdb->posts, $wpdb->term_relationships, ! is_user_logged_in() );
}
add_filter( 'posts_search', __NAMESPACE__ . '\\search_by_artist', 10, 2 );

/**
 * サイト内検索は作品を探すもの。固定ページ (ホーム) は、結果の中にトップページが丸ごと入ってしまうので出さない。
 *
 * @param WP_Query $query クエリー。
 */
function search_works_only( $query ): void {
	if ( ! is_admin() && $query->is_main_query() && $query->is_search() && ! $query->get( 'post_type' ) ) {
		$query->set( 'post_type', WORK_POST_TYPE );
	}
}
add_action( 'pre_get_posts', __NAMESPACE__ . '\\search_works_only' );

/**
 * 全角の空白でも言葉を区切れるようにする。コアは半角の空白・タブ・カンマでしか分けないので、「作品名　作家名」が 1 つの言葉になり、必ず 0 件になる。
 *
 * @param WP_Query $query クエリー。
 */
function split_search_at_wide_spaces( $query ): void {
	$search = $query->get( 's' );
	if ( is_string( $search ) && '' !== $search ) {
		$query->set( 's', preg_replace( '/\p{Zs}/u', ' ', $search ) ?? $search ); // 壊れた UTF-8 なら null。そのまま渡す。
	}
}
add_action( 'pre_get_posts', __NAMESPACE__ . '\\split_search_at_wide_spaces' );
