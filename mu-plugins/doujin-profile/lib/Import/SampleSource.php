<?php
/**
 * サンプル画像の取り方。
 */

declare( strict_types=1 );

namespace DoujinProfile\Import;

interface SampleSource {

	/**
	 * URL の一覧。
	 *
	 * @param HttpClient $http HTTP (一覧の無い販売サイトで、あるかどうかを探るのに使う)。
	 * @param int        $max  上限。
	 * @return list<string>|null 接続できなければ null。
	 */
	public function urls( HttpClient $http, int $max ): ?array;

	/**
	 * 何枚目かの URL (1 から)。無ければ空。
	 */
	public function url( int $index ): string;
}
