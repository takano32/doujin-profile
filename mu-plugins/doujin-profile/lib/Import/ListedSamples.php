<?php
/**
 * 商品情報に URL の一覧があるサンプル。
 */

declare( strict_types=1 );

namespace DoujinProfile\Import;

final readonly class ListedSamples implements SampleSource {

	/**
	 * @param list<string> $list URL の一覧。
	 */
	public function __construct( private array $list = array() ) {}

	public function urls( HttpClient $http, int $max ): array {
		return array_slice( $this->list, 0, $max );
	}

	public function url( int $index ): string {
		return $this->list[ $index - 1 ] ?? '';
	}
}
