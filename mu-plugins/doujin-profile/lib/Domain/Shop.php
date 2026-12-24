<?php
/**
 * 販売先: 作品を売っている所 1 件 (docs/domain.md)。作品ごとに持ち、どの販売サイトでも同じ形。
 * 販売サイトそのもの (FANZA・DLsite) と、その決まりは ShopDefinition。
 */

declare( strict_types=1 );

namespace DoujinProfile\Domain;

use DateTimeImmutable;
use DoujinProfile\Parts\JapanTime;
use DoujinProfile\Parts\Link;
use DoujinProfile\Parts\ShopDefinition;
use DoujinProfile\Parts\Text;

final readonly class Shop {

	/** 発売日時を過ぎたあとも、販売サイトで確かめ続ける長さ (秒)。直前に延期されたときのため。 */
	public const int CHECK_AFTER_RELEASE = 3 * 86400;

	/**
	 * @param ShopDefinition         $definition        どの販売サイトか。
	 * @param string                 $productId         商品 ID (形は検査済み)。無ければ空。
	 * @param DateTimeImmutable|null $releaseAt         発売日時。無ければ null。
	 * @param bool                   $releaseAtAuto     発売日時を販売サイトから読んだか (持ち主が入れたなら false)。
	 * @param ReleaseStatus|null     $statusWithoutDate 日時が無いときの状態。持ち主が選ぶ。選んでいなければ null (未入力)。
	 * @param string                 $url               商品 ID が無いときの URL。
	 * @param string                 $label             その文言。空ならふつうの文言。
	 * @param bool                   $sponsored         それがアフィリエイトか。
	 */
	private function __construct(
		public ShopDefinition $definition,
		public string $productId = '',
		public ?DateTimeImmutable $releaseAt = null,
		public bool $releaseAtAuto = false,
		public ?ReleaseStatus $statusWithoutDate = null,
		public string $url = '',
		public string $label = '',
		public bool $sponsored = false,
	) {}

	/**
	 * 保存する形・入力から。間違ったものは落とし、理由を $problems に足す。中身が空なら null。
	 *
	 * @param array<array-key, mixed> $row      1 件。
	 * @param list<string>            $problems 理由 (人が読む文) を足す先。
	 */
	public static function fromArray( array $row, array &$problems = array() ): ?self {
		$definition = ShopDefinition::find( $row['shop'] ?? null );
		if ( ! $definition ) {
			$problems[] = '「' . Text::plain( $row['shop'] ?? '', 30 ) . '」は知らない販売サイトなので、「その他」にしました。';
			$definition = ShopDefinition::other();
		}
		$name = $definition->name;

		$typed      = Text::plain( $row['product_id'] ?? '', 60 );
		$product_id = $definition->productId?->normalize( $typed ) ?? '';
		if ( '' === $product_id && '' !== $typed ) {
			$problems[] = "{$name} の商品 ID「{$typed}」の形が違うので除きました。" . ( $definition->productId ? "例: {$definition->productId->example}" : '' );
		}

		$url = '';
		if ( '' === $product_id && '' !== trim( (string) ( is_string( $row['url'] ?? null ) ? $row['url'] : '' ) ) ) {
			$url = Text::httpsUrl( $row['url'] );
			if ( '' === $url ) {
				$problems[] = "{$name} の URL「" . Text::plain( $row['url'], 100 ) . '」は https:// で始まる URL ではないので除きました。';
			}
		}

		$date       = Text::plain( $row['release_at'] ?? '', 40 );
		$release_at = JapanTime::parse( $date );
		if ( ! $release_at && '' !== $date ) {
			$problems[] = "{$name} の発売日時「{$date}」が読めないので空にしました。";
		}
		$status = $release_at || ! is_string( $row['status_without_date'] ?? null ) ? null : ReleaseStatus::tryFrom( $row['status_without_date'] );

		if ( '' === $product_id . $url && ! $release_at && ! $status ) {
			return null;
		}

		return new self(
			definition: $definition,
			productId: $product_id,
			releaseAt: $release_at,
			releaseAtAuto: $release_at && true === ( $row['release_at_auto'] ?? false ),
			statusWithoutDate: $status,
			url: $url,
			label: '' !== $url ? Text::plain( $row['label'] ?? '', Text::MAX_LABEL ) : '',
			sponsored: '' !== $url && ! empty( $row['sponsored'] ) && 'false' !== $row['sponsored'],
		);
	}

	/**
	 * 未入力か (発売日時も、日時が無いときの状態も無い)。
	 */
	public function isDateUnset(): bool {
		return ! $this->releaseAt && ! $this->statusWithoutDate;
	}

	/**
	 * 同じ販売先かを決める印: 同じ販売サイトの、同じ商品 ID (無ければ同じ URL)。
	 */
	public function identity(): string {
		return $this->definition->key . ' ' . ( '' !== $this->productId ? $this->productId : $this->url );
	}

	/**
	 * 発売日時を販売サイトで確かめるか (docs/domain.md §3.4)。
	 *
	 * 未入力のものも読む (空いている欄を埋める)。持ち主が入れた日時・持ち主が選んだ「発売済み」は変えない。発売日時から 3 日を過ぎたら、もう確かめない。
	 */
	public function isCheckedAtShop( int $now ): bool {
		if ( '' === $this->productId ) {
			return false;
		}
		if ( $this->releaseAt ) {
			return $this->releaseAtAuto && $this->releaseAt->getTimestamp() + self::CHECK_AFTER_RELEASE >= $now;
		}

		return ReleaseStatus::Released !== $this->statusWithoutDate;
	}

	/**
	 * 販売サイトから読んだ発売日時にした販売先。null なら、販売サイトで日付が決まっていない (日時なしの予告中)。
	 */
	public function withReleaseAtShop( ?DateTimeImmutable $at ): self {
		return new self( $this->definition, $this->productId, $at, null !== $at, $at ? null : ReleaseStatus::Upcoming, $this->url, $this->label, $this->sponsored );
	}

	/**
	 * 販売リンク (docs/domain.md §3.2)。保存しない。
	 *
	 * @param array<string, string> $affiliateIds サークルのアフィリエイト ID (販売サイトのキー → ID)。
	 * @param ReleaseStatus         $status       いまの状態 (ShopList::statuses())。
	 * @return Link|null 商品 ID も URL も無ければ null。
	 */
	public function link( array $affiliateIds, ReleaseStatus $status ): ?Link {
		if ( '' !== $this->productId ) {
			return $this->definition->productLink( $this->productId, $affiliateIds[ $this->definition->key ] ?? '', $status );
		}

		return '' !== $this->url ? new Link( $this->url, '' !== $this->label ? $this->label : $this->definition->buttonText(), $this->sponsored ) : null;
	}

	/**
	 * 保存する形 (投稿メタ・REST)。
	 *
	 * @return array{shop: string, product_id: string, release_at: string, release_at_auto: bool, status_without_date: string, url: string, label: string, sponsored: bool}
	 */
	public function toArray(): array {
		return array(
			'shop'                => $this->definition->key,
			'product_id'          => $this->productId,
			'release_at'          => $this->releaseAt?->format( JapanTime::FORMAT ) ?? '',
			'release_at_auto'     => $this->releaseAtAuto,
			'status_without_date' => $this->statusWithoutDate->value ?? '',
			'url'                 => $this->url,
			'label'               => $this->label,
			'sponsored'           => $this->sponsored,
		);
	}

	/**
	 * 保存する形の REST スキーマ。
	 *
	 * 商品 ID の形はここでは弾かない (コアは投稿の本体を先に保存するので、弾くと「失敗」と出るのに題だけ変わる。画面が保存の前に知らせる)。
	 *
	 * @return array<string, mixed>
	 */
	public static function schema(): array {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'shop'                => array( 'type' => 'string', 'enum' => array_keys( ShopDefinition::all() ) ),
				'product_id'          => array( 'type' => 'string', 'maxLength' => 60 ),
				'release_at'          => array( 'type' => 'string', 'pattern' => '^$|^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}', 'maxLength' => 32 ),
				'release_at_auto'     => array( 'type' => 'boolean' ),
				'status_without_date' => array( 'type' => 'string', 'enum' => array( '', ReleaseStatus::Upcoming->value, ReleaseStatus::Released->value ) ),
				'url'                 => array( 'type' => 'string', 'pattern' => '^$|^https://', 'maxLength' => Text::MAX_URL ),
				'label'               => array( 'type' => 'string', 'maxLength' => Text::MAX_LABEL ),
				'sponsored'           => array( 'type' => 'boolean' ),
			),
			'required'             => array( 'shop' ),
			'additionalProperties' => false,
		);
	}
}
