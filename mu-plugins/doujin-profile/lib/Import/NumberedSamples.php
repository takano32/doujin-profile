<?php
/**
 * 連番の URL のサンプル。1 枚目から順に、画像が返るところまで探る。
 */

declare( strict_types=1 );

namespace DoujinProfile\Import;

final readonly class NumberedSamples implements SampleSource {

	/**
	 * @param string $format URL の形 (sprintf。例 https://…-%03d.jpg)。
	 */
	public function __construct( private string $format ) {}

	public function urls( HttpClient $http, int $max ): ?array {
		$urls = array();
		for ( $i = 1; $i <= $max; $i++ ) {
			$response = $http->head( $this->url( $i ) );
			if ( 0 === $response->status ) {
				return null;
			}
			if ( 200 !== $response->status || ! str_starts_with( $response->type, 'image/' ) ) {
				break;
			}
			$urls[] = $this->url( $i );
		}

		return $urls;
	}

	public function url( int $index ): string {
		return sprintf( $this->format, $index );
	}
}
