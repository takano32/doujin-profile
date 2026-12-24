<?php
/**
 * 店 1 つ (docs/shops-design.md §2.2)。商品 ID の読み方と、販売先 1 件のリンク (発売前・発売後) の組み立て。
 *
 * 定義のある店も無い店も同じ使い方。定義が無い店は、手で入れた URL をそのまま使う。
 */

namespace DoujinProfile\Shops;

use DoujinProfile\Data\Services;

final class Shop {

	/** アフィリエイト ID の形 (URL に入れて安全な文字だけ)。空は未設定。 */
	public const AFFILIATE_ID_PATTERN = '^[A-Za-z0-9_-]{0,60}$';

	/** @var string サービス種別。 */
	public $service;

	/** @var string 表示名。 */
	public $name;

	/** @var array<string, string> 定義 (無い店は空)。 */
	private $definition;

	/**
	 * @param string                $service    サービス種別。
	 * @param string                $name       表示名。
	 * @param array<string, string> $definition 定義 (Definitions の 1 件。無ければ空)。
	 */
	public function __construct( string $service, string $name, array $definition = array() ) {
		$this->service    = $service;
		$this->name       = $name;
		$this->definition = $definition;
	}

	/**
	 * サービス種別の店。
	 *
	 * @param string $service サービス種別。
	 * @return self
	 */
	public static function of( string $service ): self {
		return new self( $service, Services::name( $service ), Definitions::all()[ $service ] ?? array() );
	}

	/**
	 * 商品 ID からリンクを作れる店の一覧。
	 *
	 * @return self[]
	 */
	public static function withProductId(): array {
		return array_map( array( self::class, 'of' ), array_keys( Definitions::all() ) );
	}

	/**
	 * 商品 ID からリンクを作れるか。
	 *
	 * @return bool
	 */
	public function hasProductId(): bool {
		return array() !== $this->definition;
	}

	/**
	 * 商品 ID を整える。形が違えば空。
	 *
	 * @param mixed $value 入力値。
	 * @return string
	 */
	public function productId( $value ): string {
		if ( ! $this->hasProductId() || ! is_string( $value ) ) {
			return '';
		}
		$id = 'upper' === $this->definition['id_case'] ? strtoupper( trim( $value ) ) : strtolower( trim( $value ) );

		return preg_match( '~' . $this->definition['id_pattern'] . '~D', $id ) ? $id : '';
	}

	/**
	 * この店の作品の URL (アフィリエイトの URL も) から商品 ID を取り出す。無ければ空。
	 *
	 * @param string $url URL。
	 * @return string
	 */
	public function productIdFromUrl( string $url ): string {
		if ( ! $this->hasProductId() || ! preg_match( '~' . $this->definition['id_in_url'] . '~i', rawurldecode( $url ), $m ) ) {
			return '';
		}

		return $this->productId( $m[1] );
	}

	/**
	 * 作品のページ (アフィリエイトなし) の URL。
	 *
	 * @param string $product_id 商品 ID。
	 * @return string
	 */
	public function pageUrl( string $product_id ): string {
		return strtr( $this->definition['page'], array( '{id}' => $product_id ) );
	}

	/**
	 * 発売の前後でリンクが変わる店か。
	 *
	 * @return bool
	 */
	public function changesAtRelease(): bool {
		return $this->hasProductId() && '' !== $this->definition['before'];
	}

	/**
	 * 販売先 1 件のリンク (発売前と発売後)。リンクを作れなければ null。
	 *
	 * @param array  $entry        正規化済みの販売先 (Entries::one())。
	 * @param string $affiliate_id この店のアフィリエイト ID (未設定なら空)。
	 * @return array{before: array{url: string, text: string, sponsored: bool}, after: array{url: string, text: string, sponsored: bool}}|null
	 */
	public function links( array $entry, string $affiliate_id ): ?array {
		$see = Services::OTHER === $this->service ? '販売ページを見る' : $this->name . 'で見る';

		if ( '' === $entry['product_id'] ) {
			if ( '' === $entry['url'] ) {
				return null;
			}
			$link = array(
				'url'       => $entry['url'],
				'text'      => '' !== $entry['label'] ? $entry['label'] : $see,
				'sponsored' => (bool) $entry['sponsored'],
			);

			return array(
				'before' => $link,
				'after'  => $link,
			);
		}

		$fill  = array(
			'{id}'  => $entry['product_id'],
			'{aid}' => $affiliate_id,
		);
		$after = array(
			'url'       => strtr( $this->definition[ '' !== $affiliate_id ? 'after' : 'page' ], $fill ),
			'text'      => $see,
			'sponsored' => '' !== $affiliate_id,
		);

		return array(
			'before' => $this->changesAtRelease()
				? array(
					'url'       => strtr( $this->definition['before'], $fill ),
					'text'      => $this->name . 'で予告を見る',
					'sponsored' => false,
				)
				: $after,
			'after'  => $after,
		);
	}
}
