<?php
/**
 * 販売先の一覧: 1 作品の Shop の配列と、一覧ぜんたいの決まり (docs/domain.md §2・§3)。
 *
 *   - 同じ販売先を 2 回入れない
 *   - 未入力の販売先の状態を、ほかの販売先から決める
 *   - 最初の発売日時
 *   - 予告作品かどうか (すべての販売先が予告中)
 *
 * 同じ決まりがマイページの JS にもある (src/my-page/lib/shop-list.js)。両方を tests/fixtures/domain.json で試験する。
 */

declare( strict_types=1 );

namespace DoujinProfile\Domain;

use ArrayIterator;
use Countable;
use DateTimeImmutable;
use IteratorAggregate;

/**
 * @implements IteratorAggregate<int, Shop>
 */
final readonly class ShopList implements Countable, IteratorAggregate {

	/** 上限。 */
	public const int MAX = 30;

	/**
	 * @param list<Shop>   $shops    販売先。
	 * @param list<string> $problems 入力から落とした・直したものの理由 (人が読む文)。
	 */
	public function __construct(
		private array $shops = array(),
		public array $problems = array(),
	) {}

	/**
	 * 保存する形・入力から。間違ったものを黙って捨てず、理由を problems に入れる。空の欄は、理由なしで落とす。
	 */
	public static function fromArray( mixed $rows ): self {
		$shops    = array();
		$problems = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$shop = is_array( $row ) ? Shop::fromArray( $row, $problems ) : null;
			if ( ! $shop ) {
				continue;
			}
			if ( isset( $shops[ $shop->identity() ] ) ) {
				$problems[] = "{$shop->definition->name} の同じ販売先が 2 件あったので、先のものだけを残しました。";
				continue;
			}
			if ( count( $shops ) >= self::MAX ) {
				$problems[] = '販売先は ' . self::MAX . ' 件までなので、残りを除きました。';
				break;
			}
			$shops[ $shop->identity() ] = $shop;
		}

		return new self( array_values( $shops ), $problems );
	}

	/**
	 * それぞれの販売先の、いまの状態 (docs/domain.md §3.1)。同じ並びで返す。
	 *
	 * @return list<ReleaseStatus>
	 */
	public function statuses( int $now ): array {
		return array_map(
			fn( Shop $shop ): ReleaseStatus => match ( true ) {
				null !== $shop->releaseAt => ReleaseStatus::at( $shop->releaseAt->getTimestamp(), $now ),
				null !== $shop->statusWithoutDate => $shop->statusWithoutDate,
				self::waitsForItsOwnDate( $shop ) => ReleaseStatus::Upcoming,
				default => $this->statusOfOthers( $now ),
			},
			$this->shops
		);
	}

	/**
	 * それぞれの販売先が、いつ予告中から発売済みに替わるか (UNIX 時刻)。替わらない・分からないなら null。同じ並びで返す。
	 *
	 * @return list<int|null>
	 */
	public function changeTimes( int $now ): array {
		$statuses = $this->statuses( $now );
		$first    = $this->nextReleaseTime( $now );

		return array_map(
			static fn( Shop $shop, ReleaseStatus $status ): ?int => match ( true ) {
				ReleaseStatus::Released === $status => null,
				null !== $shop->releaseAt => $shop->releaseAt->getTimestamp(),
				null !== $shop->statusWithoutDate, self::waitsForItsOwnDate( $shop ) => null,
				default => $first, // ほかの販売先のどれかが発売されたら、合わせて替わる。
			},
			$this->shops,
			$statuses
		);
	}

	/**
	 * 未入力でも、自分の日時が分かるまで予告中とみなすか: 予告ページのある販売サイトの商品。まだ売っていないページへ送らないため。
	 */
	private static function waitsForItsOwnDate( Shop $shop ): bool {
		return $shop->isDateUnset() && '' !== $shop->productId && $shop->definition->hasAnnouncePage();
	}

	/**
	 * 日時か状態のある販売先の状態。すべて予告中なら予告中、そうでなければ (1 件も無いときも) 発売済み。
	 */
	private function statusOfOthers( int $now ): ReleaseStatus {
		$known = 0;
		foreach ( $this->shops as $shop ) {
			if ( $shop->isDateUnset() ) {
				continue;
			}
			++$known;
			$status = $shop->releaseAt ? ReleaseStatus::at( $shop->releaseAt->getTimestamp(), $now ) : $shop->statusWithoutDate;
			if ( ReleaseStatus::Released === $status ) {
				return ReleaseStatus::Released;
			}
		}

		return $known ? ReleaseStatus::Upcoming : ReleaseStatus::Released;
	}

	/**
	 * 最初の発売日時: いちばん早いもの。日時を入れずに「発売済み」を選んだ販売先があれば、分からないので null
	 * (その販売サイトでの発売のほうが早いかもしれない)。
	 */
	public function firstReleaseAt(): ?DateTimeImmutable {
		$first = null;
		foreach ( $this->shops as $shop ) {
			if ( ReleaseStatus::Released === $shop->statusWithoutDate ) {
				return null;
			}
			if ( $shop->releaseAt && ( ! $first || $shop->releaseAt < $first ) ) {
				$first = $shop->releaseAt;
			}
		}

		return $first;
	}

	/**
	 * これから来る、いちばん近い発売日時 (UNIX 時刻)。無ければ null。
	 */
	public function nextReleaseTime( int $now ): ?int {
		$times = array();
		foreach ( $this->shops as $shop ) {
			if ( $shop->releaseAt && $shop->releaseAt->getTimestamp() > $now ) {
				$times[] = $shop->releaseAt->getTimestamp();
			}
		}

		return $times ? min( $times ) : null;
	}

	/**
	 * 予告作品か: 販売先が 1 件以上あり、すべて予告中。
	 */
	public function allUpcoming( int $now ): bool {
		return $this->shops && ! in_array( ReleaseStatus::Released, $this->statuses( $now ), true );
	}

	/**
	 * それぞれの販売先を替えた一覧。
	 *
	 * @param callable(Shop): Shop $change 1 件を替える。
	 */
	public function map( callable $change ): self {
		return new self( array_map( $change, $this->shops ) );
	}

	/**
	 * 保存する形。
	 *
	 * @return list<array<string, mixed>>
	 */
	public function toArray(): array {
		return array_map( static fn( Shop $shop ): array => $shop->toArray(), $this->shops );
	}

	public function getIterator(): ArrayIterator {
		return new ArrayIterator( $this->shops );
	}

	public function count(): int {
		return count( $this->shops );
	}
}
