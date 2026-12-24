<?php
/**
 * 失敗の値。lib/ が WP_Error に依存しないための入れ物で、糊 (includes/) が to_wp_error() で WP_Error にする。
 */

declare( strict_types=1 );

namespace DoujinProfile;

final readonly class Failure {

	/**
	 * @param string $code    エラーコード (例 doujin_profile_not_found)。
	 * @param string $message 人に見せる文。
	 * @param int    $status  HTTP の状態 (REST の応答に使う。0 なら無し)。
	 */
	public function __construct(
		public string $code,
		public string $message,
		public int $status = 0,
	) {}
}
