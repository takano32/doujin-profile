<?php
/**
 * 販売先 1 件の、公開側に描く形。
 */

declare( strict_types=1 );

namespace DoujinProfile\View;

use DoujinProfile\Domain\Shop;
use DoujinProfile\Parts\Link;

final readonly class ShopRow {

	/**
	 * @param Shop           $shop        販売先。
	 * @param bool           $upcoming    予告中か (「予告」の印を出す)。
	 * @param Link|null      $link        販売リンク。無ければ null。
	 * @param Link|null      $linkAfter   発売日時が来たあとの販売リンク。
	 * @param DateLabel|null $date        この販売先の発売日。上に 1 つにまとめたときは null。
	 * @param int|null       $changesAt   予告中から発売済みに替わる時刻。替わらない・分からないなら null。
	 */
	public function __construct(
		public Shop $shop,
		public bool $upcoming,
		public ?Link $link,
		public ?Link $linkAfter,
		public ?DateLabel $date,
		public ?int $changesAt,
	) {}
}
