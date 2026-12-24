<?php
/**
 * 発売日の表記 (メタ doujin_release_label。空なら販売先の発売日時から自動。spec §6.0)。
 */

namespace DoujinProfile\Data;

final class ReleaseLabel {

	/** 表記の上限 (文字)。 */
	public const MAX_LENGTH = 200;

	/**
	 * プレーンテキスト 200 文字まで。
	 *
	 * @param mixed    $value         入力値。
	 * @param callable $sanitize_text プレーンテキストにする (fn( string ): string)。
	 * @return string
	 */
	public static function sanitize( $value, callable $sanitize_text ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}

		return mb_substr( (string) $sanitize_text( $value ), 0, self::MAX_LENGTH );
	}

	/**
	 * 発売日時からの自動の表記: 「2026年5月30日発売」、未来なら「発売予定日: 2026年5月30日」。
	 *
	 * @param string $date     日付の文 (例 2026年5月30日)。
	 * @param bool   $upcoming 未来か。
	 * @return string
	 */
	public static function auto( string $date, bool $upcoming ): string {
		return $upcoming ? '発売予定日: ' . $date : $date . '発売';
	}
}
