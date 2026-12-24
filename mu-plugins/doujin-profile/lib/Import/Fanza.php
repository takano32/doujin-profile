<?php
/**
 * FANZA (同人) の作品情報の読み方。画像の URL は商品 ID から組み、題・作家・配信開始日は作品のページの HTML から読む。
 *
 * 結果の形はどの店も同じ (Dlsite と同じ。docs/shops-design.md §2.7)。作品情報の API は無い。
 * 作品のページは年齢確認済みの Cookie が要る (無いと 302)。ページの作りが変わったら空になるだけで、画像は番号から取れる。
 * 無い番号の画像は「準備中」の画像へ 302 で転送されるので、取るときは転送を追わない。
 */

namespace DoujinProfile\Import;

use DateTimeZone;
use DoujinProfile\Data\ReleaseDate;

final class Fanza {

	/** 作品のページを読むための Cookie。 */
	public const COOKIE = 'age_check_done=1';

	/**
	 * 作品情報。
	 *
	 * @param string       $cid           商品 ID (例 d_737824)。
	 * @param string       $html          作品のページの HTML (読めなかったら空)。
	 * @param callable     $sanitize_text プレーンテキストにする (fn( string ): string)。
	 * @param DateTimeZone $timezone      発売日時を読むタイムゾーン。
	 * @return array{image_url: string, title: string, artists: string[], release_at: string, samples: null, sample_format: string}
	 */
	public static function source( string $cid, string $html, callable $sanitize_text, DateTimeZone $timezone ): array {
		$title = preg_match( '/<meta\s+property="og:title"\s+content="([^"]*)"/u', $html, $m ) ? self::text( $m[1], $sanitize_text ) : '';

		$artists = array();
		if ( preg_match_all( '/<a\b[^>]*>(.*?)<\/a>/su', self::field( $html, '作者' ), $links ) ) {
			$artists = array_values( array_unique( array_filter( array_map( static fn( $name ) => self::text( $name, $sanitize_text ), $links[1] ), 'strlen' ) ) );
		}

		$release = self::text( self::field( $html, '配信開始日' ), $sanitize_text );
		$release = preg_match( '#^\d{4}/\d{1,2}/\d{1,2}( \d{1,2}:\d{2})?$#', $release ) ? ReleaseDate::normalize( $release, $timezone ) : '';

		return array(
			'image_url'     => "https://doujin-assets.dmm.co.jp/digital/comic/{$cid}/{$cid}pl.jpg",
			'title'         => $title,
			'artists'       => $artists,
			'release_at'    => $release,
			'samples'       => null, // 一覧は無い。連番を探る。
			'sample_format' => "https://doujin-assets.dmm.co.jp/digital/comic/{$cid}/{$cid}jp-%03d.jpg",
		);
	}

	/**
	 * 作品のページの情報欄の 1 項目 (<dt>見出し</dt><dd>…</dd>) の中身の HTML。
	 *
	 * @param string $html  HTML。
	 * @param string $label 見出し。
	 * @return string 無ければ空。
	 */
	private static function field( string $html, string $label ): string {
		return preg_match( '/<dt\b[^>]*>\s*' . preg_quote( $label, '/' ) . '\s*<\/dt>\s*<dd\b[^>]*>(.*?)<\/dd>/su', $html, $m ) ? $m[1] : '';
	}

	/**
	 * HTML の断片をプレーンテキストにする。
	 *
	 * @param string   $html          HTML。
	 * @param callable $sanitize_text プレーンテキストにする。
	 * @return string
	 */
	private static function text( string $html, callable $sanitize_text ): string {
		return trim( (string) $sanitize_text( html_entity_decode( $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	}
}
