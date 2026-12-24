<?php
/**
 * サイト設定 (spec §6.0):
 *   doujin_profile_links          リンク集 (shops[] と accounts[]。各 上限 30)
 *   doujin_profile_affiliate_ids  アフィリエイト ID (店 → ID)。全作品の販売先のリンクに共通で使う (docs/shops-design.md §2.3)
 * register_setting() で標準の REST (wp/v2/settings) に載せるので、マイページは標準の保存口だけで書く。
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use DoujinProfile\Shops\Shop;

/**
 * 設定の登録 (サイト単位。init で毎回)。
 */
function doujin_profile_register_settings() {
	$links_list_schema = array(
		'type'     => 'array',
		'maxItems' => DOUJIN_PROFILE_MAX_LINKS,
		'items'    => doujin_profile_link_schema(),
	);
	register_setting(
		'doujin_profile',
		'doujin_profile_links',
		array(
			'type'              => 'object',
			'label'             => 'リンク集',
			'description'       => '販売ページ (shops) とお知らせ・活動情報 (accounts) の 2 つの一覧',
			'default'           => array(
				'shops'    => array(),
				'accounts' => array(),
			),
			'sanitize_callback' => 'doujin_profile_sanitize_profile_links',
			'show_in_rest'      => array(
				'schema' => array(
					'type'                 => 'object',
					'properties'           => array(
						'shops'    => $links_list_schema,
						'accounts' => $links_list_schema,
					),
					'additionalProperties' => false,
				),
			),
		)
	);

	$affiliate_ids = array();
	foreach ( Shop::withProductId() as $shop ) {
		$affiliate_ids[ $shop->service ] = array(
			'type'    => 'string',
			'pattern' => Shop::AFFILIATE_ID_PATTERN,
		);
	}
	register_setting(
		'doujin_profile',
		'doujin_profile_affiliate_ids',
		array(
			'type'              => 'object',
			'label'             => 'アフィリエイト ID',
			'description'       => '店ごとのアフィリエイト ID。空なら、その店へはアフィリエイトなしのリンク',
			'default'           => array_fill_keys( array_keys( $affiliate_ids ), '' ),
			'sanitize_callback' => 'doujin_profile_sanitize_affiliate_ids',
			'show_in_rest'      => array(
				'schema' => array(
					'type'                 => 'object',
					'properties'           => $affiliate_ids,
					'additionalProperties' => false,
				),
			),
		)
	);
}
add_action( 'init', 'doujin_profile_register_settings' );
