<?php

namespace DoujinProfile\Tests\Unit\Shops;

use DoujinProfile\Shops\Shop;
use PHPUnit\Framework\TestCase;

/**
 * 店を足すときに要るのは定義 1 件だけ。店の名前を知らないまま動くこと (架空の 3 つめの店で)。
 */
final class ShopTest extends TestCase {

	private function third( string $before ): Shop {
		return new Shop(
			'third',
			'三番館',
			array(
				'id_pattern' => '^t-[0-9]+$',
				'id_case'    => 'lower',
				'id_example' => 't-1',
				'id_in_url'  => '/item/(t-[0-9]+)',
				'page'       => 'https://third.example/item/{id}',
				'before'     => $before,
				'after'      => 'https://third.example/go?to={id}&a={aid}',
			)
		);
	}

	private function entry( string $id ): array {
		return array( 'service' => 'third', 'product_id' => $id, 'release_at' => '', 'state' => '', 'url' => '', 'label' => '', 'sponsored' => false );
	}

	public function test_a_new_shop_needs_only_a_definition(): void {
		$shop = $this->third( 'https://third.example/soon/{id}' );
		$this->assertTrue( $shop->hasProductId() );
		$this->assertTrue( $shop->changesAtRelease() );
		$this->assertSame( 't-42', $shop->productId( ' T-42 ' ) );
		$this->assertSame( 't-42', $shop->productIdFromUrl( 'https://third.example/item/T-42?x=1' ) );
		$this->assertSame(
			array(
				'before' => array( 'url' => 'https://third.example/soon/t-42', 'text' => '三番館で予告を見る', 'sponsored' => false ),
				'after'  => array( 'url' => 'https://third.example/go?to=t-42&a=me', 'text' => '三番館で見る', 'sponsored' => true ),
			),
			$shop->links( $this->entry( 't-42' ), 'me' )
		);
	}

	public function test_a_shop_without_a_before_link_does_not_change(): void {
		$shop  = $this->third( '' );
		$links = $shop->links( $this->entry( 't-42' ), '' );
		$this->assertFalse( $shop->changesAtRelease() );
		$this->assertSame( $links['before'], $links['after'] );
		$this->assertSame( 'https://third.example/item/t-42', $links['after']['url'] );
	}

	public function test_a_shop_without_a_definition_uses_the_given_url(): void {
		$shop = Shop::of( 'booth' );
		$this->assertFalse( $shop->hasProductId() );
		$this->assertFalse( $shop->changesAtRelease() );
		$this->assertSame( '', $shop->productId( '123' ) );
		$this->assertSame( '', $shop->productIdFromUrl( 'https://x.booth.pm/items/123' ) );
	}

	public function test_with_product_id_lists_defined_shops(): void {
		$this->assertSame( array( 'fanza', 'dlsite' ), array_column( Shop::withProductId(), 'service' ) );
	}
}
