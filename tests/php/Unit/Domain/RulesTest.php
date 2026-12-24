<?php

namespace DoujinProfile\Tests\Unit\Domain;

use DoujinProfile\Domain\ReleaseStatus;
use DoujinProfile\Domain\Shop;
use DoujinProfile\Domain\ShopList;
use DoujinProfile\Parts\JapanTime;
use DoujinProfile\Parts\Link;
use DoujinProfile\Parts\ShopDefinition;
use DoujinProfile\Parts\SortKey;
use PHPUnit\Framework\TestCase;

/**
 * ドメインの決まり (docs/domain.md §3)。表 (tests/fixtures/domain.json) は JS の試験 (src/my-page/lib/shop-list.test.js) と同じもの。
 */
final class RulesTest extends TestCase {

	private static function rows( string $key ): array {
		$table = json_decode( (string) file_get_contents( dirname( __DIR__, 3 ) . '/fixtures/domain.json' ), true, 512, JSON_THROW_ON_ERROR )[ $key ];
		$rows  = array();
		foreach ( $table as $i => $row ) {
			$rows[ $row['name'] ?? "{$row['shop']} #{$i}" ] = array( $row );
		}

		return $rows;
	}

	private static function link( ?Link $link ): ?array {
		return $link ? array( 'url' => $link->url, 'text' => $link->text, 'sponsored' => $link->sponsored ) : null;
	}

	public function statusRows(): array {
		return self::rows( 'statuses' );
	}

	/** @dataProvider statusRows */
	public function test_status_of_each_shop( array $row ): void {
		$shops = ShopList::fromArray( $row['shops'] );
		$now   = strtotime( $row['now'] );
		$this->assertSame( array(), $shops->problems );
		$this->assertSame( $row['upcoming'], array_map( static fn( ReleaseStatus $status ): bool => ReleaseStatus::Upcoming === $status, $shops->statuses( $now ) ) );
		$this->assertSame( $row['changes'], $shops->changeTimes( $now ) );
	}

	public function sortRows(): array {
		return self::rows( 'sort_keys' );
	}

	/** @dataProvider sortRows */
	public function test_sort_key( array $row ): void {
		$shops = ShopList::fromArray( $row['shops'] );
		$now   = strtotime( $row['now'] );
		$key   = SortKey::of( $shops, $now );
		$this->assertSame( array( $row['menu_order'], $row['published_at'] ), array( $key->menuOrder, $key->publishedAt ) );
		$this->assertSame( $row['first_release_at'], $shops->firstReleaseAt()?->format( JapanTime::FORMAT ) );
		$this->assertSame( $row['all_upcoming'], $shops->allUpcoming( $now ) );
	}

	public function linkRows(): array {
		return self::rows( 'links' );
	}

	/** @dataProvider linkRows */
	public function test_links( array $row ): void {
		$shop = Shop::fromArray( $row['shop'] );
		$ids  = array( $row['shop']['shop'] => $row['affiliate_id'] );
		$this->assertSame( $row['upcoming'], self::link( $shop->link( $ids, ReleaseStatus::Upcoming ) ) );
		$this->assertSame( $row['released'], self::link( $shop->link( $ids, ReleaseStatus::Released ) ) );
	}

	public function circleRows(): array {
		return self::rows( 'circle_pages' );
	}

	/** @dataProvider circleRows */
	public function test_circle_pages( array $row ): void {
		$definition = ShopDefinition::find( $row['shop'] );
		$link       = $definition->circleLink( $row['circle_id'], $row['affiliate_id'] );
		$this->assertSame( array( $row['url'], $row['sponsored'], $definition->name ), array( $link->url, $link->sponsored, $link->text ) );
		$this->assertSame( $row['circle_id'], $definition->circleId->fromUrl( $row['url'] ), '作ったリンクから番号を読み戻せる' );
	}

	public function idRows(): array {
		return self::rows( 'product_ids' );
	}

	/** @dataProvider idRows */
	public function test_product_ids( array $row ): void {
		$this->assertSame( $row['product_id'], ShopDefinition::find( $row['shop'] )->productId->normalize( $row['input'] ) );
	}

	public function urlRows(): array {
		return self::rows( 'product_ids_in_urls' );
	}

	/** @dataProvider urlRows */
	public function test_product_ids_in_urls( array $row ): void {
		$this->assertSame( $row['product_id'], ShopDefinition::find( $row['shop'] )->productId->fromUrl( $row['url'] ) );
	}
}
