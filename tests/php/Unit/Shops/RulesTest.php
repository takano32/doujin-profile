<?php

namespace DoujinProfile\Tests\Unit\Shops;

use DateTimeZone;
use DoujinProfile\Shops\Definitions;
use DoujinProfile\Shops\Release;
use DoujinProfile\Shops\Shop;
use PHPUnit\Framework\TestCase;

/**
 * 販売先の規則。表 (tests/fixtures/shops.json) は JS の試験 (src/my-page/lib/shops.test.js) と同じもの。
 */
final class RulesTest extends TestCase {

	private static function table( string $key ): array {
		return json_decode( (string) file_get_contents( dirname( __DIR__, 3 ) . '/fixtures/shops.json' ), true, 512, JSON_THROW_ON_ERROR )[ $key ];
	}

	private static function rows( string $key ): array {
		$rows = array();
		foreach ( self::table( $key ) as $i => $row ) {
			$rows[ $row['name'] ?? "{$row['service']} #{$i}" ] = array( $row );
		}

		return $rows;
	}

	public function test_table_uses_the_real_definitions(): void {
		$this->assertSame( self::table( 'definitions' ), Definitions::all() );
	}

	public function stateRows(): array {
		return self::rows( 'states' );
	}

	/** @dataProvider stateRows */
	public function test_each_shop_is_upcoming_or_released_by_the_same_rule( array $row ): void {
		$states = Release::states( $row['entries'], strtotime( $row['now'] ), new DateTimeZone( 'Asia/Tokyo' ) );
		$this->assertSame( $row['upcoming'], array_column( $states, 'upcoming' ) );
		$this->assertSame( $row['at'], array_map( static fn( $s ) => $s['at'], $states ) );
	}

	public function sortRows(): array {
		return self::rows( 'sort' );
	}

	/** @dataProvider sortRows */
	public function test_sort_time( array $row ): void {
		$tz = new DateTimeZone( 'Asia/Tokyo' );
		$this->assertSame( $row['at'], Release::sortTime( $row['entries'], $tz ) );
		$this->assertSame( null === $row['at'] ? null : gmdate( 'Y-m-d H:i:s', $row['at'] ), Release::postDateGmt( $row['entries'], 4102444800, $tz ), '過ぎたら発売日時' );
		$this->assertSame( null === $row['at'] ? null : '2001-09-09 01:46:40', Release::postDateGmt( $row['entries'], 1000000000, $tz ), 'まだなら今' );
	}

	public function linkRows(): array {
		return self::rows( 'links' );
	}

	/** @dataProvider linkRows */
	public function test_links( array $row ): void {
		$expected = null === $row['before'] ? null : array( 'before' => $row['before'], 'after' => $row['after'] );
		$this->assertSame( $expected, Shop::of( $row['entry']['service'] )->links( $row['entry'], $row['aid'] ) );
	}

	public function idRows(): array {
		return self::rows( 'product_ids' );
	}

	/** @dataProvider idRows */
	public function test_product_id( array $row ): void {
		$this->assertSame( $row['id'], Shop::of( $row['service'] )->productId( $row['input'] ) );
	}

	public function urlRows(): array {
		return self::rows( 'product_ids_in_urls' );
	}

	/** @dataProvider urlRows */
	public function test_product_id_in_url( array $row ): void {
		$this->assertSame( $row['id'], Shop::of( $row['service'] )->productIdFromUrl( $row['url'] ) );
	}
}
