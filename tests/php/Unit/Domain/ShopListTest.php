<?php

namespace DoujinProfile\Tests\Unit\Domain;

use DoujinProfile\Domain\ReleaseStatus;
use DoujinProfile\Domain\Shop;
use DoujinProfile\Domain\ShopList;
use PHPUnit\Framework\TestCase;

final class ShopListTest extends TestCase {

	private function read( array ...$rows ): ShopList {
		return ShopList::fromArray( $rows );
	}

	public function test_a_shop_has_a_product_id_or_a_url_or_nothing_yet(): void {
		$list = $this->read(
			array( 'shop' => 'dlsite', 'product_id' => ' rj01726121 ', 'url' => 'https://x/', 'label' => 'x', 'sponsored' => true, 'release_at' => '2026-12-24T00:00', 'status_without_date' => 'released' ),
			array( 'shop' => 'booth', 'url' => ' https://x.booth.pm/ ', 'label' => " <b>紙の\n本</b> ", 'sponsored' => 'true' ),
			array( 'shop' => 'fanza', 'status_without_date' => 'upcoming' ),
		);
		$this->assertSame( array(), $list->problems );
		$this->assertCount( 3, $list );
		list( $dlsite, $booth, $fanza ) = iterator_to_array( $list );

		$this->assertSame( array( 'RJ01726121', '', '', false ), array( $dlsite->productId, $dlsite->url, $dlsite->label, $dlsite->sponsored ), '商品 ID があれば URL は使わない' );
		$this->assertSame( array( '2026-12-24T00:00:00+09:00', null ), array( $dlsite->releaseAt->format( DATE_ATOM ), $dlsite->statusWithoutDate ), '日時があれば状態は持たない' );
		$this->assertSame( array( 'https://x.booth.pm/', '紙の 本', true ), array( $booth->url, $booth->label, $booth->sponsored ) );
		$this->assertSame( ReleaseStatus::Upcoming, $fanza->statusWithoutDate );
	}

	public function test_empty_rows_disappear_quietly(): void {
		$list = $this->read( array( 'shop' => 'fanza' ), array( 'shop' => 'dlsite', 'product_id' => '', 'status_without_date' => '' ) );
		$this->assertSame( array( 0, array() ), array( count( $list ), $list->problems ) );
		$this->assertCount( 0, ShopList::fromArray( 'junk' ) );
	}

	/** 間違った入力を黙って捨てない (docs/domain.md §3.5)。 */
	public function test_mistakes_are_reported(): void {
		$list = $this->read(
			array( 'shop' => 'fanza', 'product_id' => 'RJ01726121' ),
			array( 'shop' => 'booth', 'url' => 'http://insecure/' ),
			array( 'shop' => 'dlsite', 'product_id' => 'RJ01726121', 'release_at' => 'tomorrow' ),
			array( 'shop' => 'dlsite', 'product_id' => 'rj01726121', 'status_without_date' => 'released' ),
			array( 'shop' => 'x', 'url' => 'https://x.com/a' ),
		);
		$this->assertSame(
			array(
				'FANZA の商品 ID「RJ01726121」の形が違うので除きました。例: d_801879',
				'BOOTH の URL「http://insecure/」は https:// で始まる URL ではないので除きました。',
				'DLsite の発売日時「tomorrow」が読めないので空にしました。',
				'DLsite の同じ販売先が 2 件あったので、先のものだけを残しました。',
				'「x」は知らない販売サイトなので、「その他」にしました。',
			),
			$list->problems
		);
		$this->assertSame( array( 'dlsite', 'other' ), array_map( static fn( Shop $shop ): string => $shop->definition->key, iterator_to_array( $list ) ) );
	}

	public function test_same_shop_with_another_product_is_another_entry(): void {
		$this->assertCount( 2, $this->read( array( 'shop' => 'dlsite', 'product_id' => 'RJ00000001' ), array( 'shop' => 'dlsite', 'product_id' => 'RJ00000002' ) ), '分冊や、紙と電子' );
	}

	public function test_there_is_a_limit(): void {
		$list = ShopList::fromArray( array_map( static fn( int $i ): array => array( 'shop' => 'other', 'url' => "https://x/{$i}" ), range( 1, 40 ) ) );
		$this->assertCount( 30, $list );
		$this->assertCount( 1, $list->problems );
	}

	/** 保存する形は必ず REST のスキーマに通り、読み直しても変わらない (通らないと、その作品のメタの保存が毎回失敗する)。 */
	public function test_saved_form_fits_the_schema_and_reads_back(): void {
		$list = $this->read(
			array( 'shop' => 'dlsite', 'product_id' => 'RJ01726121', 'release_at' => '2026-12-24', 'release_at_auto' => true ),
			array( 'shop' => 'booth', 'url' => 'https://b/', 'label' => str_repeat( 'あ', 300 ), 'status_without_date' => 'released' ),
			array( 'shop' => 'fanza', 'product_id' => 'd_1', 'status_without_date' => 'upcoming' ),
			array( 'shop' => 'other', 'release_at' => '2099-12-31T00:00:00+09:00', 'release_at_auto' => 'true' ),
		);
		$this->assertCount( 4, $list );
		$properties = Shop::schema()['properties'];
		foreach ( $list->toArray() as $row ) {
			$this->assertSame( array_keys( $properties ), array_keys( $row ) );
			foreach ( $properties as $key => $rule ) {
				$this->assertSame( $rule['type'], is_bool( $row[ $key ] ) ? 'boolean' : gettype( $row[ $key ] ), $key );
				if ( isset( $rule['enum'] ) ) {
					$this->assertContains( $row[ $key ], $rule['enum'], $key );
				}
				if ( isset( $rule['pattern'] ) ) {
					$this->assertMatchesRegularExpression( "#{$rule['pattern']}#u", $row[ $key ], $key );
				}
				if ( isset( $rule['maxLength'] ) ) {
					$this->assertLessThanOrEqual( $rule['maxLength'], mb_strlen( $row[ $key ] ), $key );
				}
			}
		}
		$again = ShopList::fromArray( $list->toArray() );
		$this->assertSame( array( $list->toArray(), array() ), array( $again->toArray(), $again->problems ) );
		$this->assertSame( array( true, false, false, false ), array_column( $again->toArray(), 'release_at_auto' ), '販売サイトから読んだ印は、真偽の真だけ' );
	}

	/** 発売日時を販売サイトで確かめる対象 (docs/domain.md §3.4)。 */
	public function test_which_shops_are_checked_at_the_shop(): void {
		$now  = strtotime( '2026-12-25T00:00:00+09:00' );
		$is   = static fn( array $row ): bool => Shop::fromArray( $row + array( 'shop' => 'dlsite', 'product_id' => 'RJ01726121' ) )->isCheckedAtShop( $now );
		$auto = array( 'release_at_auto' => true );
		$this->assertTrue( $is( array( 'release_at' => '2027-01-10' ) + $auto ), '発売前' );
		$this->assertTrue( $is( array( 'release_at' => '2026-12-24' ) + $auto ), '発売の翌日 (直前の延期に気付くため)' );
		$this->assertTrue( $is( array( 'release_at' => '2026-12-22' ) + $auto ), 'ちょうど 3 日' );
		$this->assertFalse( $is( array( 'release_at' => '2026-12-21' ) + $auto ), '3 日を過ぎた' );
		$this->assertFalse( $is( array( 'release_at' => '2027-01-10' ) ), '持ち主が入れた日時' );
		$this->assertTrue( $is( array() ), '未入力' );
		$this->assertTrue( $is( array( 'status_without_date' => 'upcoming' ) ), '日時なしの予告中' );
		$this->assertFalse( $is( array( 'status_without_date' => 'released' ) ), '日時なしの発売済みを選んだ' );
		$this->assertFalse( Shop::fromArray( array( 'shop' => 'booth', 'url' => 'https://b/', 'status_without_date' => 'upcoming' ) )->isCheckedAtShop( $now ), '商品 ID が無い' );
	}

	public function test_a_date_read_at_the_shop(): void {
		$shop = Shop::fromArray( array( 'shop' => 'dlsite', 'product_id' => 'RJ01726121', 'release_at' => '2026-12-24', 'release_at_auto' => true ) );
		$late = $shop->withReleaseAtShop( new \DateTimeImmutable( '2027-01-10T00:00:00+09:00' ) );
		$this->assertSame( array( '2027-01-10T00:00:00+09:00', true, '' ), array( $late->toArray()['release_at'], $late->releaseAtAuto, $late->toArray()['status_without_date'] ) );
		$undecided = $shop->withReleaseAtShop( null );
		$this->assertSame( array( '', false, 'upcoming' ), array( $undecided->toArray()['release_at'], $undecided->releaseAtAuto, $undecided->toArray()['status_without_date'] ), '「下旬」「未定」に変わった' );
	}

	public function test_next_release_time(): void {
		$list = $this->read( array( 'shop' => 'fanza', 'product_id' => 'd_1', 'release_at' => '2026-12-23' ), array( 'shop' => 'dlsite', 'product_id' => 'RJ01726121', 'release_at' => '2026-12-24' ) );
		$this->assertSame( strtotime( '2026-12-23T00:00:00+09:00' ), $list->nextReleaseTime( strtotime( '2026-12-01T00:00:00+09:00' ) ) );
		$this->assertSame( strtotime( '2026-12-24T00:00:00+09:00' ), $list->nextReleaseTime( strtotime( '2026-12-23T00:00:00+09:00' ) ), '1 件めが発売されたら 2 件め' );
		$this->assertNull( $list->nextReleaseTime( strtotime( '2026-12-24T00:00:00+09:00' ) ) );
	}
}
