<?php
/**
 * 作品 1 件ぶんの販売先を、公開側に描く形にする (docs/domain.md §3.2・§3.3)。
 *
 * 発売日は、すべて同じ日なら上に 1 つ、違えば販売先ごと。発売日時に替わる中身 (リンク・文言・印・日付) も一緒に持たせ、
 * 表示側の JS (src/blocks/work-card/view.js) が時刻で替える。
 */

declare( strict_types=1 );

namespace DoujinProfile\View;

use DoujinProfile\Domain\ReleaseStatus;
use DoujinProfile\Domain\Shop;
use DoujinProfile\Domain\ShopList;
use DoujinProfile\Parts\JapanTime;

final readonly class ShopListView {

	/**
	 * @param DateLabel|null $date 上に 1 つにまとめた発売日。まとめないなら null。
	 * @param list<ShopRow>  $rows 販売先ごとの行。
	 */
	private function __construct(
		public ?DateLabel $date,
		public array $rows,
	) {}

	/**
	 * @param ShopList              $shops        販売先。
	 * @param array<string, string> $affiliateIds アフィリエイト ID (販売サイトのキー → ID)。
	 * @param int                   $now          今 (UNIX 時刻)。
	 */
	public static function of( ShopList $shops, array $affiliateIds, int $now ): self {
		$date = self::commonDate( $shops, $now );

		return new self(
			$date,
			array_map(
				static fn( Shop $shop, ReleaseStatus $status, ?int $changesAt ): ShopRow => new ShopRow(
					shop: $shop,
					upcoming: ReleaseStatus::Upcoming === $status,
					link: $shop->link( $affiliateIds, $status ),
					linkAfter: $shop->link( $affiliateIds, ReleaseStatus::Released ),
					date: $date || ! $shop->releaseAt ? null : DateLabel::of( $shop->releaseAt->getTimestamp(), $now ),
					changesAt: $changesAt,
				),
				iterator_to_array( $shops ),
				$shops->statuses( $now ),
				$shops->changeTimes( $now )
			)
		);
	}

	/**
	 * リンクのある販売先だけにしたもの (サンプルの最後のページの下に出すボタン)。
	 */
	public function linked(): self {
		return new self( $this->date, array_values( array_filter( $this->rows, static fn( ShopRow $row ): bool => null !== $row->link ) ) );
	}

	/**
	 * 1 つにまとめた発売日。日時のある販売先がすべて同じ日のときだけ。
	 * 日時を入れずに状態を選んだ販売先があれば、まとめない (その販売サイトの発売日と読めてしまうため)。
	 */
	private static function commonDate( ShopList $shops, int $now ): ?DateLabel {
		$times = array();
		foreach ( $shops as $shop ) {
			if ( $shop->statusWithoutDate ) {
				return null;
			}
			if ( $shop->releaseAt ) {
				$times[] = $shop->releaseAt->getTimestamp();
			}
		}

		return $times && 1 === count( array_unique( array_map( JapanTime::day( ... ), $times ) ) ) ? DateLabel::of( min( $times ), $now ) : null;
	}
}
