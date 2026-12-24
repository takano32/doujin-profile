<?php
/**
 * サンプル画像の URL。作品情報に一覧があればそれを、無ければ連番 (sample_format) を HEAD で探る
 * (探る処理は注入。結果の保存は糊)。どちらの形かは店の情報の読み方 (lib/Import/) が決め、ここは店の名前を見ない。
 */

namespace DoujinProfile\Import;

final class SampleUrls {

	/**
	 * 連番のサンプルの枚数。1 枚目から順に、画像が返るところまで数える。
	 *
	 * @param string   $format 連番の URL の形 (sprintf。例 https://…-%03d.jpg)。
	 * @param int      $max    上限。
	 * @param callable $probe  URL を HEAD で見る (fn( string $url ): array{code: int, type: string}|null。null は接続できなかった)。
	 * @return int|null 接続できなければ null。
	 */
	public static function count( string $format, int $max, callable $probe ): ?int {
		$count = 0;
		for ( $i = 1; $i <= $max; $i++ ) {
			$response = $probe( sprintf( $format, $i ) );
			if ( null === $response ) {
				return null;
			}
			if ( 200 !== (int) $response['code'] || ! str_starts_with( (string) $response['type'], 'image/' ) ) {
				break;
			}
			$count = $i;
		}

		return $count;
	}

	/**
	 * 連番のサンプルの URL の一覧 (1 枚目から count 枚)。
	 *
	 * @param string $format 連番の URL の形。
	 * @param int    $count  枚数。
	 * @return string[]
	 */
	public static function numbered( string $format, int $count ): array {
		$urls = array();
		for ( $i = 1; $i <= $count; $i++ ) {
			$urls[] = sprintf( $format, $i );
		}

		return $urls;
	}

	/**
	 * サンプル画像 1 枚の URL。連番のときは番号から組む (無ければ取るときに分かる)。
	 *
	 * @param array $source 作品情報 (samples か sample_format を持つ)。
	 * @param int   $index  何枚目か (1 から)。
	 * @return string 無ければ空。
	 */
	public static function one( array $source, int $index ): string {
		if ( is_array( $source['samples'] ) ) {
			return $source['samples'][ $index - 1 ] ?? '';
		}

		return '' !== $source['sample_format'] ? sprintf( $source['sample_format'], $index ) : '';
	}
}
