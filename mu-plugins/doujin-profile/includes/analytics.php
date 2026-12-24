<?php
/**
 * Google アナリティクス 4 (仕様 docs/specs/v0.2.1.md。T10)。
 *
 * 測定 ID はサイトの設定 doujin_profile_ga4_id に持ち (持ち主がマイページで変えられる。標準の REST wp/v2/settings)、
 * 公開ページの head に Google タグを 1 回だけ出す。テーマに書かないので、テーマを替えても更新しても残る。
 * 管理画面・ログイン画面・準備中の画面は wp_head を通らないので出ない。下書きのプレビューとカスタマイザーでは出さない。
 * タグの形は lib/Head/GoogleAnalytics.php。
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use DoujinProfile\Head\GoogleAnalytics;

const DOUJIN_PROFILE_GA4_OPTION = 'doujin_profile_ga4_id';

/**
 * 設定の登録 (サイト単位。init で毎回)。
 */
function doujin_profile_register_analytics() {
	register_setting(
		'doujin_profile',
		DOUJIN_PROFILE_GA4_OPTION,
		array(
			'type'              => 'string',
			'label'             => 'Google アナリティクスの測定 ID',
			'description'       => 'G- で始まる GA4 の測定 ID。空なら計測しない',
			'default'           => '',
			'sanitize_callback' => array( GoogleAnalytics::class, 'normalize' ),
			'show_in_rest'      => array(
				'schema' => array(
					'type'    => 'string',
					'pattern' => GoogleAnalytics::REST_PATTERN,
				),
			),
		)
	);
}
add_action( 'init', 'doujin_profile_register_analytics' );

/**
 * head に Google タグを出す。
 */
function doujin_profile_analytics_head() {
	if ( is_preview() || is_customize_preview() ) {
		return;
	}

	echo GoogleAnalytics::tag( (string) get_option( DOUJIN_PROFILE_GA4_OPTION, '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 測定 ID は形を検査済み
}
add_action( 'wp_head', 'doujin_profile_analytics_head', 1 );
