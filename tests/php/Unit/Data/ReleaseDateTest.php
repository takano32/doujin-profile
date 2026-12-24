<?php

namespace DoujinProfile\Tests\Unit\Data;

use DateTimeZone;
use DoujinProfile\Data\ReleaseDate;
use PHPUnit\Framework\TestCase;

final class ReleaseDateTest extends TestCase {

	private function tokyo(): DateTimeZone {
		return new DateTimeZone( 'Asia/Tokyo' );
	}

	public function test_parse_reads_offsetless_values_in_site_timezone(): void {
		$datetime = ReleaseDate::parse( ' 2026-05-29T00:00 ', $this->tokyo() );
		$this->assertNotNull( $datetime );
		$this->assertSame( '2026-05-28T15:00:00+00:00', $datetime->setTimezone( new DateTimeZone( 'UTC' ) )->format( DATE_ATOM ) );
	}

	public function test_parse_keeps_an_explicit_offset(): void {
		$datetime = ReleaseDate::parse( '2026-05-29T00:00:00Z', $this->tokyo() );
		$this->assertSame( 1780012800, $datetime->getTimestamp() ); // 2026-05-29T00:00:00Z
	}

	public function test_parse_returns_null_for_empty_or_unreadable(): void {
		$tz = $this->tokyo();
		$this->assertNull( ReleaseDate::parse( '', $tz ) );
		$this->assertNull( ReleaseDate::parse( '   ', $tz ) );
		$this->assertNull( ReleaseDate::parse( null, $tz ) );
		$this->assertNull( ReleaseDate::parse( 123, $tz ) );
		$this->assertNull( ReleaseDate::parse( '2026-13-45', $tz ) );
		$this->assertNull( ReleaseDate::parse( 'nonsense', $tz ) );
	}

	public function test_normalize_formats_in_site_timezone(): void {
		$tz = $this->tokyo();
		$this->assertSame( '2026-05-29T09:00:00+09:00', ReleaseDate::normalize( '2026-05-29T00:00:00Z', $tz ) );
		$this->assertSame( '2026-05-29T00:00:00+09:00', ReleaseDate::normalize( '2026-05-29', $tz ) );
		$this->assertSame( '', ReleaseDate::normalize( 'nonsense', $tz ) );
		$this->assertSame( '', ReleaseDate::normalize( array(), $tz ) );
	}

	public function test_rest_schema_constants(): void {
		$this->assertSame( 1, preg_match( '/' . ReleaseDate::REST_PATTERN . '/', '2026-05-29T00:00' ) );
		$this->assertSame( 1, preg_match( '/' . ReleaseDate::REST_PATTERN . '/', '' ) );
		$this->assertSame( 0, preg_match( '/' . ReleaseDate::REST_PATTERN . '/', '2026-05-29' ) );
		$this->assertSame( 32, ReleaseDate::REST_MAX_LENGTH );
	}
}
