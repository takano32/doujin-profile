<?php
/**
 * 店から作品情報を取れなかったときの失敗 (どの店も同じ文。docs/shops-design.md §2.7)。
 */

namespace DoujinProfile\Import;

use DoujinProfile\Data\Services;
use DoujinProfile\Failure;

final class ShopFailure {

	/**
	 * 接続できなかった。
	 *
	 * @param string $service サービス種別。
	 * @return Failure
	 */
	public static function connection( string $service ): Failure {
		return new Failure( 'doujin_profile_fetch_failed', Services::name( $service ) . ' に接続できませんでした。しばらくしてからもう一度お試しください。', 502 );
	}

	/**
	 * 200 以外が返った。
	 *
	 * @param string $service サービス種別。
	 * @param int    $code    HTTP の状態。
	 * @return Failure
	 */
	public static function http( string $service, int $code ): Failure {
		return new Failure( 'doujin_profile_fetch_failed', Services::name( $service ) . " から作品情報を取れませんでした (HTTP {$code})。", 502 );
	}

	/**
	 * その番号の作品が無い。
	 *
	 * @param string $service サービス種別。
	 * @param string $id      商品 ID。
	 * @return Failure
	 */
	public static function notFound( string $service, string $id ): Failure {
		return new Failure( 'doujin_profile_not_found', Services::name( $service ) . " に商品 ID {$id} の作品が見つかりません。番号を確かめてください。", 404 );
	}
}
