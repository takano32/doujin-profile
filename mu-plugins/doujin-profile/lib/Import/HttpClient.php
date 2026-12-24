<?php
/**
 * 販売サイトの情報を読むための HTTP。中身は WordPress の関数で、糊 (includes/import/http.php) が作る。転送 (302) は追わない。
 */

declare( strict_types=1 );

namespace DoujinProfile\Import;

interface HttpClient {

	/**
	 * 本文を取る。
	 *
	 * @param string                $url     URL。
	 * @param array<string, string> $headers 足すヘッダ。
	 */
	public function get( string $url, array $headers = array() ): HttpResponse;

	/**
	 * ヘッダだけを見る。
	 *
	 * @param string $url URL。
	 */
	public function head( string $url ): HttpResponse;
}
