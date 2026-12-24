<?php
/**
 * WordPress の関数の代わり (lib/ が callable で受ける所に渡す)。本物と同じ結果を保証するものではなく、
 * 「渡した関数が使われること」と lib/ 側の決まりを確かめるための小さなもの。
 */

namespace DoujinProfile\Tests;

final class Stubs {

	/**
	 * wp_strip_all_tags() の代わり: タグを外して前後の空白を落とす。
	 */
	public static function text(): \Closure {
		return static fn( string $text ): string => trim( strip_tags( $text ) );
	}

	/**
	 * sanitize_title() の代わり: 小文字にして空白を - に。
	 *
	 * @return callable
	 */
	public static function slug(): callable {
		return static function ( $text ) {
			return trim( preg_replace( '/\s+/u', '-', mb_strtolower( trim( (string) $text ) ) ), '-' );
		};
	}
}
