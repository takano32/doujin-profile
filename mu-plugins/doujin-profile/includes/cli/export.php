<?php
/**
 * wp dp export: いまのサイトの内容をサイトの JSON (spec §6.4) で書き出す。形の決まりは lib/Cli/SiteJson.php。
 */

namespace DoujinProfile\Commands;

use DoujinProfile\Cli\SiteJson;
use DoujinProfile\Domain\CirclePage;
use DoujinProfile\Domain\SocialAccount;
use WP_CLI;
use function DoujinProfile\circle;
use function DoujinProfile\cli_require_profile_site;
use function DoujinProfile\cli_site_name;
use function DoujinProfile\work;
use function DoujinProfile\work_posts;
use const DoujinProfile\GA4_OPTION;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Export {

	/**
	 * いまのサイトの内容をサイトの JSON (spec §6.4) で書き出す。画像は URL。
	 *
	 * ## OPTIONS
	 *
	 * [--out=<file>]
	 * : 書き出す先。省くと標準出力。
	 *
	 * ## EXAMPLES
	 *
	 *     wp dp export --url=https://ftsf.dp.no32.tk --out=ftsf.json
	 */
	public function __invoke( $args, $assoc_args ) {
		cli_require_profile_site();

		$circle = circle();
		$data   = array(
			'name'            => cli_site_name(),
			'title'           => array( 'ja' => $circle->name ),
			'lead'            => array( 'ja' => $circle->lead ),
			'icon'            => (string) wp_get_attachment_url( $circle->icon ),
			'ga4_id'          => (string) get_option( GA4_OPTION, '' ),
			'mature'          => is_multisite() && (bool) get_site()->mature,
			'theme'           => get_stylesheet(),
			'affiliate_ids'   => (object) array_filter( $circle->affiliateIds ),
			'circle_pages'    => SiteJson::toJson( array_map( static fn( CirclePage $page ): array => $page->toArray(), $circle->circlePages ) ),
			'social_accounts' => SiteJson::toJson( array_map( static fn( SocialAccount $account ): array => $account->toArray(), $circle->socialAccounts ) ),
			'works'           => array(),
		);

		$posts = work_posts();
		foreach ( $posts as $post ) {
			$data['works'][] = $this->export_work( $post );
		}

		$json = wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n";
		if ( isset( $assoc_args['out'] ) ) {
			if ( false === file_put_contents( (string) $assoc_args['out'], $json ) ) {
				WP_CLI::error( "書き出せませんでした: {$assoc_args['out']}" );
			}
			WP_CLI::success( sprintf( '%s に書き出しました (作品 %d 件)。', $assoc_args['out'], count( $posts ) ) );
		} else {
			WP_CLI::line( rtrim( $json, "\n" ) );
		}
	}

	/**
	 * 作品 1 件をサイトの JSONにする。
	 *
	 * @param \WP_Post $post 投稿。
	 * @return array
	 */
	private function export_work( $post ) {
		$work = work( $post->ID );
		$item = array(
			'key'          => $post->post_name,
			'status'       => SiteJson::exportStatus( $post->post_status ),
			'title'        => array( 'ja' => $work->title ),
			'summary'      => array( 'ja' => $work->summary ),
			'artists'      => $work->artists,
			'cover'        => (string) wp_get_attachment_url( $work->cover ),
			'shops'        => SiteJson::toJson( $work->shops->toArray() ),
			'sample_pages' => array_values( array_filter( array_map( wp_get_attachment_url( ... ), $work->sample->pages ) ) ),
		);

		return array_filter( $item, static fn( $value ): bool => '' !== $value );
	}
}
