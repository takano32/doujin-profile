<?php
/**
 * wp dp icons: リンクのカードのアイコンを取る・取り直す (T57.1。仕組みは includes/links/icons.php)。
 */

namespace DoujinProfile\Commands;

use DoujinProfile\Links\IconSource;
use WP_CLI;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Icons {

	/**
	 * リンク集のアイコンのうち、まだ無いものを取る。--refresh なら全部取り直す。
	 *
	 * アイコンはサービスのトップページの指定 (apple-touch-icon・icon) から探し、サイトのメディアに置く。
	 * 取れなかったものは、公開側で頭文字の丸になる。
	 *
	 * ## OPTIONS
	 *
	 * [--refresh]
	 * : すでにあるアイコンも取り直す (前にここで取ったものは消す)。
	 *
	 * ## EXAMPLES
	 *
	 *     wp dp icons --url=https://ftsf.me
	 *     wp dp icons --url=https://ftsf.me --refresh
	 */
	public function __invoke( $args, $assoc_args ) {
		doujin_profile_cli_require_profile_site();

		$links   = get_option( 'doujin_profile_links', array() );
		$results = doujin_profile_fetch_link_icons( $links, (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'refresh', false ) );
		$failed  = 0;
		foreach ( $results as $key => $result ) {
			if ( is_wp_error( $result ) ) {
				++$failed;
				WP_CLI::warning( "{$key}: " . $result->get_error_message() );
			} else {
				WP_CLI::log( "{$key}: 添付 {$result} " . wp_get_attachment_url( $result ) );
			}
		}

		$map = doujin_profile_link_icons();
		foreach ( doujin_profile_sanitize_profile_links( $links ) as $list ) {
			foreach ( $list as $link ) {
				$key = IconSource::key( $link['service'], $link['url'] );
				if ( '' !== $key && ! isset( $map[ $key ] ) && ! isset( $results[ $key ] ) ) {
					WP_CLI::log( "{$key}: アイコンなし (頭文字で出す)" );
				}
			}
		}

		WP_CLI::success( sprintf( '取りに行った %d 件 (失敗 %d)。アイコンのある単位は %d。', count( $results ), $failed, count( $map ) ) );
	}
}
