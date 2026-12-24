<?php
/**
 * 状態: 販売先の、いまの状態 (docs/domain.md)。作品には無い。
 */

declare( strict_types=1 );

namespace DoujinProfile\Domain;

enum ReleaseStatus: string {

	/** 予告中。 */
	case Upcoming = 'upcoming';

	/** 発売済み。 */
	case Released = 'released';

	/**
	 * 発売日時から。ちょうどその時刻から発売済み。
	 */
	public static function at( int $releaseTime, int $now ): self {
		return $releaseTime > $now ? self::Upcoming : self::Released;
	}
}
