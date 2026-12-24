<?php

namespace DoujinProfile\Tests\Unit\Shops;

use DateTimeZone;
use DoujinProfile\Shops\Entries;
use DoujinProfile\Tests\Stubs;
use PHPUnit\Framework\TestCase;

final class EntriesTest extends TestCase {

	private function entries(): Entries {
		return new Entries( static fn( $url ) => str_starts_with( $url, 'https://' ) ? $url : '', Stubs::text(), new DateTimeZone( 'Asia/Tokyo' ) );
	}

	private function entry( array $set ): array {
		return $set + array( 'service' => 'other', 'product_id' => '', 'release_at' => '', 'state' => '', 'url' => '', 'label' => '', 'sponsored' => false );
	}

	private function assertEntry( array $expected, $actual ): void {
		$expected = $this->entry( $expected );
		$this->assertIsArray( $actual );
		ksort( $expected );
		ksort( $actual );
		$this->assertSame( $expected, $actual );
	}

	public function test_product_id_wins_over_a_hand_written_url(): void {
		$this->assertEntry(
			array( 'service' => 'dlsite', 'product_id' => 'RJ01726121', 'release_at' => '2026-12-24T00:00:00+09:00' ),
			$this->entries()->one( array( 'service' => 'dlsite', 'product_id' => ' rj01726121 ', 'release_at' => '2026-12-24T00:00', 'state' => 'upcoming', 'url' => 'https://x/', 'label' => 'x', 'sponsored' => true ) )
		);
	}

	public function test_url_is_used_when_there_is_no_product_id(): void {
		$this->assertEntry(
			array( 'service' => 'fanza', 'url' => 'https://www.dmm.co.jp/x/', 'label' => '電子版', 'sponsored' => true ),
			$this->entries()->one( array( 'service' => 'fanza', 'product_id' => 'RJ01726121', 'url' => ' https://www.dmm.co.jp/x/ ', 'label' => ' <b>電子版</b> ', 'sponsored' => 'true' ) )
		);
		$this->assertEntry( array( 'service' => 'booth', 'url' => 'https://x.booth.pm/' ), $this->entries()->one( array( 'service' => 'booth', 'product_id' => '1', 'url' => 'https://x.booth.pm/', 'sponsored' => 'false' ) ) );
	}

	public function test_dates_and_states_without_a_link_are_kept(): void {
		$this->assertEntry( array( 'release_at' => '2099-12-31T00:00:00+09:00' ), $this->entries()->one( array( 'service' => 'nope', 'release_at' => '2099-12-31' ) ) );
		$this->assertEntry( array( 'service' => 'dlsite', 'state' => 'upcoming' ), $this->entries()->one( array( 'service' => 'dlsite', 'state' => 'upcoming' ) ) );
	}

	public function test_empty_and_broken_entries_are_dropped(): void {
		$this->assertSame(
			array(),
			$this->entries()->many( array( array( 'service' => 'fanza' ), array( 'service' => 'fanza', 'product_id' => 'x', 'state' => 'sold' ), array( 'url' => 'http://insecure/' ), 'junk', null ) )
		);
		$this->assertSame( array(), $this->entries()->many( 'junk' ) );
		$this->assertCount( 30, $this->entries()->many( array_fill( 0, 40, array( 'url' => 'https://x/' ) ) ) );
	}

	/** 正規化の結果は必ず REST のスキーマに通る (通らないと、その作品のメタの保存が毎回失敗する)。 */
	public function test_normalized_entries_always_fit_the_schema(): void {
		$schema = Entries::schema();
		$this->assertSame( array( 'service' ), $schema['required'] );
		$inputs = array(
			array( 'service' => 'dlsite', 'product_id' => 'rj01726121' ),
			array( 'service' => 'fanza', 'release_at' => '2026-01-01', 'state' => 'released' ),
			array( 'service' => 'x', 'url' => 'https://x.com/', 'label' => str_repeat( 'あ', 300 ) ),
			array( 'service' => 'x', 'url' => 'https://x.com/' . str_repeat( 'a', 3000 ), 'state' => 'upcoming' ),
			array( 'state' => 'released' ),
		);
		foreach ( $this->entries()->many( $inputs ) as $entry ) {
			$this->assertSame( array_keys( $schema['properties'] ), array_keys( $entry ) );
			foreach ( $schema['properties'] as $key => $rule ) {
				$value = $entry[ $key ];
				$this->assertSame( $rule['type'], is_bool( $value ) ? 'boolean' : gettype( $value ), $key );
				if ( isset( $rule['enum'] ) ) {
					$this->assertContains( $value, $rule['enum'], $key );
				}
				if ( isset( $rule['pattern'] ) ) {
					$this->assertMatchesRegularExpression( '#' . $rule['pattern'] . '#u', $value, $key );
				}
				if ( isset( $rule['maxLength'] ) ) {
					$this->assertLessThanOrEqual( $rule['maxLength'], mb_strlen( $value ), $key );
				}
			}
		}
	}
}
