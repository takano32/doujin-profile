<?php
/**
 * 作品の並び (docs/domain.md §3.3) を、WordPress の並べ替えに使う 2 つの値に写す。
 *
 * 予告作品が先頭で、発売が近い順。日時の無い予告作品はそのあと。ほかの作品は公開日時の新しい順で、
 * 最初の発売日時が分かる作品は、公開日時をそれに合わせる。
 */

declare( strict_types=1 );

namespace DoujinProfile\Parts;

use DoujinProfile\Domain\ShopList;

final readonly class SortKey {

	/** 予告作品の順位の上限。分で数えた発売時刻を引くので、近いほど大きい (西暦 2160 年ごろまで正の数)。 */
	private const int TOP = 100_000_000;

	/**
	 * @param int      $menuOrder   投稿の menu_order。大きいほど先。予告作品でなければ 0、日時の無い予告作品は 1。
	 * @param int|null $publishedAt 投稿の公開日時にする時刻。null なら、いまの公開日時のまま。
	 */
	private function __construct(
		public int $menuOrder,
		public ?int $publishedAt,
	) {}

	/**
	 * 販売先から。
	 */
	public static function of( ShopList $shops, int $now ): self {
		$first = $shops->firstReleaseAt()?->getTimestamp();
		if ( $shops->allUpcoming( $now ) ) {
			return new self( null === $first ? 1 : max( 2, self::TOP - intdiv( $first, 60 ) ), null );
		}

		return new self( 0, null !== $first && $first <= $now ? $first : null );
	}
}
