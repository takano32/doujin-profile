<?php
/**
 * サンプル: 作品の試し読み (docs/domain.md)。作品に 1 つで、中にページ (画像) が読む順に並ぶ。販売サイトごとには持たない。
 */

declare( strict_types=1 );

namespace DoujinProfile\Domain;

final readonly class Sample {

	/** ページの上限。 */
	public const int MAX_PAGES = 80;

	/**
	 * @param list<int> $pages ページの画像の添付 ID。順 = 読む順。
	 */
	private function __construct( public array $pages ) {}

	/**
	 * 保存する形・入力から (正の整数、重複なし、上限 80)。
	 */
	public static function fromArray( mixed $ids ): self {
		$pages = array();
		foreach ( is_array( $ids ) ? $ids : array() as $id ) {
			$page = is_numeric( $id ) ? (int) $id : 0;
			if ( $page > 0 && ! in_array( $page, $pages, true ) && count( $pages ) < self::MAX_PAGES ) {
				$pages[] = $page;
			}
		}

		return new self( $pages );
	}
}
