<?php
/**
 * 商品情報: 販売サイトから読んだ、売り物の情報 (docs/domain.md §3.4)。作品と販売先に入れる候補で、保存しない。取れない項目は空。
 */

declare( strict_types=1 );

namespace DoujinProfile\Import;

use DateTimeImmutable;

final readonly class ProductInfo {

	/**
	 * @param string                 $title     タイトル。
	 * @param list<string>           $artists   作者 (作画担当) の名前。
	 * @param DateTimeImmutable|null $releaseAt 発売日時。販売サイトに日付しか無ければ、その日の 0:00。
	 * @param bool                   $undecided 販売サイトで予告中で、日付がまだ決まっていないか (「下旬」「未定」)。
	 * @param string                 $coverUrl  パッケージ画像の URL。
	 * @param SampleSource           $samples   サンプルの画像の取り方。
	 */
	public function __construct(
		public string $title,
		public array $artists,
		public ?DateTimeImmutable $releaseAt,
		public bool $undecided,
		public string $coverUrl,
		public SampleSource $samples,
	) {}
}
