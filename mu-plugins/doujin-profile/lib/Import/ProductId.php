<?php
/**
 * 商品 ID (例 d_737824、RJ01634826。spec §8.3) から、どの店の番号かを判定する。
 *
 * 形は店の定義 (lib/Shops/Definitions.php) が持つ。任意の URL は受けない (取る元を決まった URL に限るため)。
 */

namespace DoujinProfile\Import;

use DoujinProfile\Shops\Definitions;
use DoujinProfile\Shops\Shop;

final class ProductId {

	/**
	 * 形が違うときの案内 (REST の validate_callback と WP-CLI で同じ文)。
	 *
	 * @return string
	 */
	public static function badFormatMessage(): string {
		$examples = array();
		foreach ( Definitions::all() as $service => $definition ) {
			$examples[] = Shop::of( $service )->name . ' は ' . $definition['id_example'];
		}

		return '商品 ID の形が違います (例: ' . implode( '、', $examples ) . ')。';
	}

	/**
	 * 商品 ID を整えて、どの店の番号かを判定する。
	 *
	 * @param mixed $product_id 入力値。
	 * @return array{service: string, id: string}|null 形が合わなければ null。
	 */
	public static function parse( $product_id ): ?array {
		foreach ( Shop::withProductId() as $shop ) {
			$id = $shop->productId( is_scalar( $product_id ) ? (string) $product_id : '' );
			if ( '' !== $id ) {
				return array(
					'service' => $shop->service,
					'id'      => $id,
				);
			}
		}

		return null;
	}
}
