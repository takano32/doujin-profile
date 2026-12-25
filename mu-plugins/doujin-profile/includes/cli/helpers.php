<?php
/**
 * WP-CLI の子コマンドが共用する小物。
 */

namespace DoujinProfile;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_CLI;

/**
 * メインサイトでは止める (プロフィールのサイトで使うコマンド)。
 */
function cli_require_profile_site() {
	if ( is_multisite() && is_main_site() ) {
		WP_CLI::error( 'このコマンドはプロフィールのサイトで使います。--url=https://<名前>.dp.no32.tk を付けてください (メインサイトには効かせません)。' );
	}
}

/**
 * サイトの名前 (サブドメインの最初のラベル。例 ftsf)。
 *
 * @return string
 */
function cli_site_name() {
	$domain = is_multisite() ? get_site()->domain : (string) wp_parse_url( home_url(), PHP_URL_HOST );

	return (string) strtok( $domain, '.' );
}

/**
 * 新しく作る投稿の作者: いまのユーザ (--user)、無ければサイトの管理者 (最初の 1 人)。
 *
 * @return int
 */
function cli_author_id() {
	if ( get_current_user_id() ) {
		return get_current_user_id();
	}

	return first_admin_id();
}

/**
 * コアの検証 (WP_Error) の文を 1 行にする (HTML は外す)。
 *
 * @param WP_Error $errors 検証の結果。
 * @return string
 */
function cli_error_text( $errors ) {
	return wp_strip_all_tags( implode( ' / ', $errors->get_error_messages() ) );
}

/**
 * サイトを公開する・準備中に戻す (wp dp publish・unpublish)。印は設定 COMING_SOON_OPTION (includes/coming-soon.php)。
 *
 * @param string $name        サイトの名前 (<名前>.dp.no32.tk)。
 * @param bool   $coming_soon 真なら準備中に戻す。
 */
function cli_set_coming_soon( string $name, bool $coming_soon ): void {
	if ( ! is_multisite() ) {
		WP_CLI::error( 'Multisite でだけ使えます。' );
	}
	$name = strtolower( trim( $name ) );
	$site = get_sites(
		array(
			'domain' => $name . '.' . get_network()->domain,
			'number' => 1,
		)
	)[0] ?? null;
	if ( ! $site ) {
		WP_CLI::error( "サイト「{$name}」はありません (wp site list で確かめてください)。" );
	}
	if ( is_main_site( $site->blog_id ) ) {
		WP_CLI::error( 'メインサイトには効かせません。' );
	}

	switch_to_blog( $site->blog_id );
	if ( (bool) get_option( COMING_SOON_OPTION, false ) === $coming_soon ) {
		WP_CLI::log( "https://{$site->domain}/ はすでに" . ( $coming_soon ? '準備中' : '公開中' ) . 'です。' );
	} else {
		update_option( COMING_SOON_OPTION, $coming_soon );
	}
	restore_current_blog();
	WP_CLI::success( "https://{$site->domain}/ を" . ( $coming_soon ? '準備中に戻しました' : '公開しました' ) . '。' );
}
