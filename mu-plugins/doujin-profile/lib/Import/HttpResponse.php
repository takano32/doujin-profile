<?php
/**
 * HTTP の応答。
 */

declare( strict_types=1 );

namespace DoujinProfile\Import;

final readonly class HttpResponse {

	/**
	 * @param int    $status HTTP の状態。接続できなければ 0。
	 * @param string $body   本文。
	 * @param string $type   Content-Type。
	 */
	public function __construct(
		public int $status,
		public string $body = '',
		public string $type = '',
	) {}
}
