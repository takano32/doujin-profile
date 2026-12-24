<?php
/**
 * 販売サイトから商品情報を取れなかったときの失敗 (どの販売サイトも同じ文)。
 */

declare( strict_types=1 );

namespace DoujinProfile\Import;

use DoujinProfile\Failure;

final class ProductFailure {

	/**
	 * 接続できなかった。
	 */
	public static function connection( string $shop ): Failure {
		return new Failure( 'doujin_profile_fetch_failed', "{$shop} に接続できませんでした。しばらくしてからもう一度お試しください。", 502 );
	}

	/**
	 * 想定しない応答が返った。
	 */
	public static function http( string $shop, int $status ): Failure {
		return 0 === $status ? self::connection( $shop ) : new Failure( 'doujin_profile_fetch_failed', "{$shop} から商品情報を取れませんでした (HTTP {$status})。", 502 );
	}

	/**
	 * その番号の商品が無い。
	 */
	public static function notFound( string $shop, string $productId ): Failure {
		return new Failure( 'doujin_profile_not_found', "{$shop} に商品 ID {$productId} の作品が見つかりません。番号を確かめてください。", 404 );
	}
}
