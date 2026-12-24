<?php
/**
 * ある販売サイトの商品情報の読み方 (docs/domain.md §3.4)。どの販売サイトも同じ形 (ProductInfo) で返す。
 * 販売サイトを足すときは、これを実装して includes/import/products.php の一覧に足す。読み方の無い販売サイトには、画面が取り込みのボタンを出さない。
 */

declare( strict_types=1 );

namespace DoujinProfile\Import;

use DoujinProfile\Failure;

interface ProductReader {

	/**
	 * 商品情報を読む。
	 *
	 * @param string $productId 商品 ID (形は検査済み)。
	 */
	public function read( string $productId ): ProductInfo|Failure;
}
