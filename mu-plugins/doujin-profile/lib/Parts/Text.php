<?php
/**
 * 入力の文字の整え方。WordPress を読まない (出すときの esc_html・esc_url は、描く側がする)。
 */

declare( strict_types=1 );

namespace DoujinProfile\Parts;

final class Text {

	/** URL の上限 (文字)。 */
	public const int MAX_URL = 2000;

	/** 文言の上限 (文字)。 */
	public const int MAX_LABEL = 100;

	/**
	 * プレーンテキストにする: タグと制御文字を外し、空白をまとめ、長さで切る。文字列でなければ空。
	 */
	public static function plain( mixed $value, int $max = 200 ): string {
		if ( ! is_string( $value ) || ! mb_check_encoding( $value, 'UTF-8' ) ) {
			return '';
		}

		return mb_substr( trim( (string) preg_replace( '/[\s\p{Cc}]+/u', ' ', strip_tags( $value ) ) ), 0, $max );
	}

	/**
	 * HTML の断片をプレーンテキストにする (文字参照も戻す)。
	 */
	public static function fromHtml( string $html, int $max = 300 ): string {
		return self::plain( html_entity_decode( strip_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $max );
	}

	/**
	 * https の URL だけを通す。ちがえば空。
	 */
	public static function httpsUrl( mixed $value ): string {
		$url = is_string( $value ) ? trim( $value ) : '';

		return strlen( $url ) <= self::MAX_URL && preg_match( '~^https://[^\s/?#"\'<>\\\\]+[^\s"\'<>\\\\]*$~D', $url ) ? $url : '';
	}
}
