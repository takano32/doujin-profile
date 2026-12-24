<?php
/**
 * 販売サイトのページの HTML から、欄の値を取り出す。ページの作りが変わったら空になるだけで、失敗にはしない。
 */

declare( strict_types=1 );

namespace DoujinProfile\Import;

use DateTimeImmutable;
use DoujinProfile\Parts\JapanTime;
use DoujinProfile\Parts\Text;

final class Html {

	/**
	 * 見出しの次の要素の中身 (HTML)。例: <dt>作者</dt><dd>…</dd>。無ければ空。
	 */
	public static function field( string $html, string $label ): string {
		return preg_match( '~<(dt|div|p)\b[^>]*>\s*' . preg_quote( $label, '~' ) . '\s*</\1>\s*<(dd|div|p)\b[^>]*>(.*?)</\2>~su', $html, $m ) ? $m[3] : '';
	}

	/**
	 * og: の meta の値。無ければ空。
	 */
	public static function og( string $html, string $name ): string {
		return preg_match( '~<meta\s+property="og:' . preg_quote( $name, '~' ) . '"\s+content="([^"]*)"~u', $html, $m ) ? Text::fromHtml( $m[1] ) : '';
	}

	/**
	 * 欄の中のリンクの文字 (人の名前) の一覧。
	 *
	 * @return list<string>
	 */
	public static function names( string $fieldHtml ): array {
		preg_match_all( '~<a\b[^>]*>(.*?)</a>~su', $fieldHtml, $links );

		return self::unique( array_map( Text::fromHtml( ... ), $links[1] ) );
	}

	/**
	 * 空と重なりを除く。
	 *
	 * @param string[] $names 名前。
	 * @return list<string>
	 */
	public static function unique( array $names ): array {
		return array_values( array_unique( array_filter( $names, static fn( string $name ): bool => '' !== $name ) ) );
	}

	/**
	 * 販売サイトの書き方の日付 (「2026/11/29 00:00」「2026年11月30日」)。日まで決まっていなければ (「2026年12月下旬」「未定」) null。
	 */
	public static function date( string $text ): ?DateTimeImmutable {
		return preg_match( '~^(\d{4})(?:/|年)(\d{1,2})(?:/|月)(\d{1,2})日?(?: (\d{1,2}):(\d{2}))?$~u', trim( $text ), $m )
			? JapanTime::parse( sprintf( '%04d-%02d-%02dT%02d:%02d', $m[1], $m[2], $m[3], $m[4] ?? 0, $m[5] ?? 0 ) )
			: null;
	}
}
