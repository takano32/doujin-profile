<?php
/**
 * wp dp fetch-icons: リンクのカードのアイコンを取る・取り直す (T57.1。仕組みは includes/links/icons.php)。
 */

namespace DoujinProfile\Commands;

use DoujinProfile\Links\IconSource;
use WP_CLI;
use function DoujinProfile\circle_links;
use function DoujinProfile\cli_require_profile_site;
use function DoujinProfile\fetch_link_icons;
use function DoujinProfile\link_icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class FetchIcons {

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
	 *     wp dp fetch-icons --url=https://ftsf.me
	 *     wp dp fetch-icons --url=https://ftsf.me --refresh
	 */
	public function __invoke( $args, $assoc_args ) {
		cli_require_profile_site();

		$results = fetch_link_icons( (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'refresh', false ) );
		$failed  = 0;
		foreach ( $results as $key => $result ) {
			if ( is_wp_error( $result ) ) {
				++$failed;
				WP_CLI::warning( "{$key}: " . $result->get_error_message() );
			} else {
				WP_CLI::log( "{$key}: 添付 {$result} " . wp_get_attachment_url( $result ) );
			}
		}

		$map = link_icons();
		foreach ( array( ...circle_links( 'shops' ), ...circle_links( 'accounts' ) ) as $item ) {
			$unit = IconSource::key( $item['key'], $item['homepage'], $item['link']->url );
			if ( '' !== $unit && ! isset( $map[ $unit ] ) && ! isset( $results[ $unit ] ) ) {
				WP_CLI::log( "{$unit}: アイコンなし (頭文字で出す)" );
			}
		}

		WP_CLI::success( sprintf( '取りに行った %d 件 (失敗 %d)。アイコンのある単位は %d。', count( $results ), $failed, count( $map ) ) );
	}
}
