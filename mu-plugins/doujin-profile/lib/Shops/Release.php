<?php
/**
 * 発売前か発売後か (docs/shops-design.md §2.4)。販売先ごとに決める。どの店も同じ規則。
 *
 *   1. release_at があれば、今がそれより前なら発売前。同じかあとなら発売後。
 *   2. 無くて state があれば、それに従う。
 *   3. どちらも無ければ、同じ作品のほかの販売先に合わせる: 日時があればいちばん早い日時。
 *      無ければ、発売済みが 1 つでもあれば発売後、予告中だけなら発売前。何も無ければ発売後。
 *
 * 作品としての「発売前」は持たない。作品に 1 つしか無い並び (公開日時) だけ、販売先から導く。
 * 同じ規則がマイページの JS にもある (src/my-page/lib/shops.js)。両方を tests/fixtures/shops.json で試験する。
 */

namespace DoujinProfile\Shops;

use DateTimeZone;
use DoujinProfile\Data\ReleaseDate;

final class Release {

	/**
	 * 販売先ごとの、発売前か・いつ切り替わるか。
	 *
	 * @param array[]      $entries  正規化済みの販売先。
	 * @param int          $now      今 (UNIX 時刻)。
	 * @param DateTimeZone $timezone サイトのタイムゾーン。
	 * @return array<int, array{upcoming: bool, at: int|null}> at は発売日時 (合わせた日時も)。無ければ null。
	 */
	public static function states( array $entries, int $now, DateTimeZone $timezone ): array {
		$times    = self::times( $entries, $timezone );
		$known    = array_filter( $times, 'is_int' );
		$explicit = array_filter( array_column( $entries, 'state' ) );
		$at       = $known ? min( $known ) : null;
		$shared   = array(
			'upcoming' => null !== $at ? $at > $now : ( $explicit && ! in_array( Entries::RELEASED, $explicit, true ) ),
			'at'       => $at,
		);

		$states = array();
		foreach ( array_values( $entries ) as $i => $entry ) {
			if ( null !== $times[ $i ] ) {
				$states[] = array(
					'upcoming' => $times[ $i ] > $now,
					'at'       => $times[ $i ],
				);
			} elseif ( '' !== $entry['state'] ) {
				$states[] = array(
					'upcoming' => Entries::UPCOMING === $entry['state'],
					'at'       => null,
				);
			} else {
				$states[] = $shared;
			}
		}

		return $states;
	}

	/**
	 * 並びに使う日時: いちばん早い発売日時。日時の無い「発売済み」の店があるときは null
	 * (いつ発売したか分からない既刊が、ほかの店の日時で動かないように)。
	 *
	 * @param array[]      $entries  正規化済みの販売先。
	 * @param DateTimeZone $timezone サイトのタイムゾーン。
	 * @return int|null UNIX 時刻。
	 */
	public static function sortTime( array $entries, DateTimeZone $timezone ): ?int {
		if ( in_array( Entries::RELEASED, array_column( $entries, 'state' ), true ) ) {
			return null;
		}
		$known = array_filter( self::times( $entries, $timezone ), 'is_int' );

		return $known ? min( $known ) : null;
	}

	/**
	 * 公開日時 (GMT、MySQL 形式): 並びに使う日時と今の早いほう。決められなければ null (コアの既定に任せる)。
	 *
	 * @param array[]      $entries  正規化済みの販売先。
	 * @param int          $now      今 (UNIX 時刻)。
	 * @param DateTimeZone $timezone サイトのタイムゾーン。
	 * @return string|null
	 */
	public static function postDateGmt( array $entries, int $now, DateTimeZone $timezone ): ?string {
		$at = self::sortTime( $entries, $timezone );

		return null === $at ? null : gmdate( 'Y-m-d H:i:s', min( $at, $now ) );
	}

	/**
	 * それぞれの release_at の UNIX 時刻 (無ければ null)。
	 *
	 * @param array[]      $entries  正規化済みの販売先。
	 * @param DateTimeZone $timezone サイトのタイムゾーン。
	 * @return array<int, int|null>
	 */
	private static function times( array $entries, DateTimeZone $timezone ): array {
		return array_map(
			static function ( $entry ) use ( $timezone ) {
				$datetime = ReleaseDate::parse( $entry['release_at'], $timezone );

				return $datetime ? $datetime->getTimestamp() : null;
			},
			array_values( $entries )
		);
	}
}
