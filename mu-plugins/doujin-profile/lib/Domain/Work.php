<?php
/**
 * 作品: サークルが作って売るもの 1 点 (docs/domain.md)。投稿 1 件。販売サイトの商品 ID が 1 つも無くても成り立つ。
 * WordPress との読み書きは includes/data/works.php の 1 か所。
 */

declare( strict_types=1 );

namespace DoujinProfile\Domain;

final readonly class Work {

	/**
	 * @param int          $id      投稿 ID。
	 * @param string       $title   タイトル。
	 * @param string       $summary あらすじ。
	 * @param list<string> $artists 作家 (作画担当) の名前。
	 * @param int          $cover   パッケージ画像の添付 ID。無ければ 0。
	 * @param Sample       $sample  サンプル。
	 * @param ShopList     $shops   販売先。
	 */
	public function __construct(
		public int $id,
		public string $title,
		public string $summary,
		public array $artists,
		public int $cover,
		public Sample $sample,
		public ShopList $shops,
	) {}
}
