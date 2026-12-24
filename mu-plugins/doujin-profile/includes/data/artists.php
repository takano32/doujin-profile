<?php
/**
 * 作家: 作品の作画担当 (docs/domain.md)。タグ型の分類。1 作品に複数可、役割の区別はしない (T31.1)。
 * 一覧ページは /artist/<slug>/ (T31.3)。分類の名前を替えたら、既存のサイトで一度 wp rewrite flush。
 */

namespace DoujinProfile;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const ARTIST_TAXONOMY = 'doujin_profile_artist';

/**
 * 分類の登録 (サイト単位。init で毎回)。
 */
function register_artist_taxonomy(): void {
	register_taxonomy(
		ARTIST_TAXONOMY,
		WORK_POST_TYPE,
		array(
			'labels'            => array(
				'name'          => '作家',
				'singular_name' => '作家',
				'search_items'  => '作家を検索',
				'all_items'     => 'すべての作家',
				'edit_item'     => '作家を編集',
				'update_item'   => '作家を更新',
				'add_new_item'  => '作家を追加',
				'new_item_name' => '新しい作家の名前',
				'not_found'     => '作家が見つかりません',
				'menu_name'     => '作家',
			),
			'description'       => '作品の作画担当。1 作品に複数可、役割の区別はしない (T31.1)',
			'public'            => true,
			'hierarchical'      => false,
			'show_admin_column' => true,
			'show_in_rest'      => true,
			'rewrite'           => array( 'slug' => 'artist' ),
		)
	);
}
add_action( 'init', __NAMESPACE__ . '\\register_artist_taxonomy' );
