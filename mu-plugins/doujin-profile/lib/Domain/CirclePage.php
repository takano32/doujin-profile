<?php
/**
 * 販売サイトのサークルページ: 販売サイトの中にある、サークルのページ (docs/domain.md)。画面の見出しは「販売ページ」。
 * 作品の販売先 (Shop) とは別のもので、発売日時は無い。
 */

declare( strict_types=1 );

namespace DoujinProfile\Domain;

use DoujinProfile\Parts\Link;
use DoujinProfile\Parts\ShopDefinition;
use DoujinProfile\Parts\Text;

final readonly class CirclePage {

	/**
	 * @param ShopDefinition $definition どの販売サイトか。
	 * @param string         $circleId   サークル ID (形は検査済み)。無ければ空。
	 * @param string         $url        サークル ID が無いときの URL。
	 * @param string         $label      その文言。空なら販売サイトの名前。
	 * @param bool           $sponsored  それがアフィリエイトか。
	 */
	private function __construct(
		public ShopDefinition $definition,
		public string $circleId,
		public string $url,
		public string $label,
		public bool $sponsored,
	) {}

	/**
	 * 保存する形・入力から。間違ったものは落とし、理由を $problems に足す。中身が空なら null。
	 *
	 * @param array<array-key, mixed> $row      1 件。
	 * @param list<string>            $problems 理由を足す先。
	 */
	public static function fromArray( array $row, array &$problems = array() ): ?self {
		$definition = ShopDefinition::find( $row['shop'] ?? null ) ?? ShopDefinition::other();
		$typed      = Text::plain( $row['circle_id'] ?? '', 40 );
		$circle_id  = $definition->circleId?->normalize( $typed ) ?? '';
		$url        = '' === $circle_id ? Text::httpsUrl( $row['url'] ?? '' ) : '';
		if ( '' === $circle_id && '' !== $typed ) {
			$problems[] = "{$definition->name} のサークル ID「{$typed}」の形が違うので除きました。";
		}
		if ( '' === $circle_id . $url ) {
			$bad = Text::plain( $row['url'] ?? '', 100 );
			if ( '' !== $bad ) {
				$problems[] = "{$definition->name} のサークルページの URL「{$bad}」は https:// で始まる URL ではないので除きました。";
			}

			return null;
		}

		return new self( $definition, $circle_id, $url, '' !== $url ? Text::plain( $row['label'] ?? '', Text::MAX_LABEL ) : '', '' !== $url && ! empty( $row['sponsored'] ) && 'false' !== $row['sponsored'] );
	}

	/**
	 * リンク。サークル ID があれば、作品と同じアフィリエイト ID の設定から作る。
	 *
	 * @param array<string, string> $affiliateIds アフィリエイト ID (販売サイトのキー → ID)。
	 */
	public function link( array $affiliateIds ): Link {
		return '' !== $this->circleId
			? $this->definition->circleLink( $this->circleId, $affiliateIds[ $this->definition->key ] ?? '' )
			: new Link( $this->url, '' !== $this->label ? $this->label : $this->definition->calledInText(), $this->sponsored );
	}

	/**
	 * 保存する形。
	 *
	 * @return array{shop: string, circle_id: string, url: string, label: string, sponsored: bool}
	 */
	public function toArray(): array {
		return array(
			'shop'      => $this->definition->key,
			'circle_id' => $this->circleId,
			'url'       => $this->url,
			'label'     => $this->label,
			'sponsored' => $this->sponsored,
		);
	}

	/**
	 * 保存する形の REST スキーマ。
	 *
	 * @return array<string, mixed>
	 */
	public static function schema(): array {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'shop'      => array( 'type' => 'string', 'enum' => array_keys( ShopDefinition::all() ) ),
				'circle_id' => array( 'type' => 'string', 'maxLength' => 40 ),
				'url'       => array( 'type' => 'string', 'pattern' => '^$|^https://', 'maxLength' => Text::MAX_URL ),
				'label'     => array( 'type' => 'string', 'maxLength' => Text::MAX_LABEL ),
				'sponsored' => array( 'type' => 'boolean' ),
			),
			'required'             => array( 'shop' ),
			'additionalProperties' => false,
		);
	}
}
