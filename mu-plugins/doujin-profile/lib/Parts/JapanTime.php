<?php
/**
 * 発売日時の読み書き。販売サイトの日時なので、いつも日本時間 (サイトの設定には依らない)。
 */

declare( strict_types=1 );

namespace DoujinProfile\Parts;

use DateTimeImmutable;
use DateTimeZone;

final class JapanTime {

	/** 保存する形 (例 2026-11-30T00:00:00+09:00)。 */
	public const string FORMAT = 'Y-m-d\TH:i:sP';

	private const string TIMEZONE = 'Asia/Tokyo';

	/** 受ける形。時差の無いものは日本時間で、日付だけならその日の 0:00。 */
	private const array FORMATS = array( 'Y-m-d\TH:i:sP', 'Y-m-d\TH:iP', 'Y-m-d\TH:i:s', 'Y-m-d\TH:i', 'Y-m-d' );

	/**
	 * 日時の文字列を読む。形が違う・無い日付 (2 月 31 日など) なら null。
	 */
	public static function parse( string $text ): ?DateTimeImmutable {
		$timezone = new DateTimeZone( self::TIMEZONE );
		foreach ( self::FORMATS as $format ) {
			$at     = DateTimeImmutable::createFromFormat( '!' . $format, trim( $text ), $timezone );
			$errors = DateTimeImmutable::getLastErrors();
			if ( $at && ( false === $errors || 0 === $errors['warning_count'] ) ) {
				return $at->setTimezone( $timezone );
			}
		}

		return null;
	}

	/**
	 * 日付の文 (例 2026年11月30日)。
	 */
	public static function day( int $time ): string {
		return ( new DateTimeImmutable( "@{$time}" ) )->setTimezone( new DateTimeZone( self::TIMEZONE ) )->format( 'Y年n月j日' );
	}
}
