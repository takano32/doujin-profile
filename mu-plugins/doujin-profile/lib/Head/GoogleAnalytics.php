<?php
/**
 * Google アナリティクス 4 の測定 ID と、Google タグ (gtag.js) の組み立て (仕様 docs/specs/v0.2.1.md。T10)。
 */

declare( strict_types=1 );

namespace DoujinProfile\Head;

final class GoogleAnalytics {

	/** REST のスキーマ: 空か測定 ID (例 G-WV8DKYNT45)。 */
	public const string REST_PATTERN = '^$|^G-[A-Z0-9]{4,20}$';

	/**
	 * 測定 ID を整える (前後の空白を除き、大文字に)。形が違えば空 (タグを出さない)。
	 *
	 * @param mixed $value 入力値。
	 * @return string
	 */
	public static function normalize( mixed $value ): string {
		$id = is_string( $value ) ? strtoupper( trim( $value ) ) : '';

		return preg_match( '/\AG-[A-Z0-9]{4,20}\z/', $id ) ? $id : '';
	}

	/**
	 * head に出す Google タグ。Google の案内のとおりの形。
	 *
	 * @param string $id 測定 ID。
	 * @return string 測定 ID の形が違えば空。
	 */
	public static function tag( string $id ): string {
		$id = self::normalize( $id );
		if ( '' === $id ) {
			return '';
		}

		return <<<HTML
<!-- Google tag (gtag.js) -->
<script async src="https://www.googletagmanager.com/gtag/js?id={$id}"></script>
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());
  gtag('config', '{$id}');
</script>

HTML;
	}
}
