<?php
/**
 * 取り込んだ添付の題名。
 */

declare( strict_types=1 );

namespace DoujinProfile\Import;

final class ImportTitle {

	/**
	 * 販売サイトの作品情報の題名 → 画面で入力中のタイトル → 商品 ID。
	 *
	 * @param string $source_title  販売サイトの作品情報の題名 (取れなければ空)。
	 * @param string $request_title 画面で入力中のタイトル。
	 * @param string $product_id    商品 ID。
	 * @return string
	 */
	public static function resolve( string $source_title, string $request_title, string $product_id ): string {
		if ( '' !== $source_title ) {
			return $source_title;
		}
		$title = trim( $request_title );

		return '' !== $title ? $title : $product_id;
	}

	/**
	 * サンプル 1 枚の題名 (「<題名> サンプル 01」)。
	 *
	 * @param string $title 作品の題名。
	 * @param int    $index 何枚目か (1 から)。
	 * @return string
	 */
	public static function sample( string $title, int $index ): string {
		return sprintf( '%s サンプル %02d', $title, $index );
	}
}
