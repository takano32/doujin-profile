<?php
/**
 * 発売日の文と、発売日時が来たら替わる文。
 */

declare( strict_types=1 );

namespace DoujinProfile\View;

use DoujinProfile\Parts\JapanTime;

final readonly class DateLabel {

	/**
	 * @param string   $text      いまの文。
	 * @param string   $after     発売日時が来たあとの文。
	 * @param int|null $changesAt 替わる時刻。もう発売済みなら null。
	 */
	private function __construct(
		public string $text,
		public string $after,
		public ?int $changesAt,
	) {}

	/**
	 * 「2026年11月30日発売」。まだなら「発売予定日: 2026年11月30日」。
	 */
	public static function of( int $releaseTime, int $now ): self {
		$day   = JapanTime::day( $releaseTime );
		$after = "{$day}発売";

		return $releaseTime > $now ? new self( "発売予定日: {$day}", $after, $releaseTime ) : new self( $after, $after, null );
	}
}
