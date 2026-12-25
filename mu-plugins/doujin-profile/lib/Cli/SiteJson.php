<?php
/**
 * サイトの JSON (spec §6.4) の読み書きの決まり。WP-CLI の import / export が使う。
 *
 * 文は文字列か { "ja": …, "en": … } (en は読み飛ばす)。作品の slug は key → パッケージ画像の商品 ID → タイトル。
 * 画像は 3 つの書き方: 商品 ID {"shop","product_id"}、https の URL、JSON からの相対の道筋。
 */

declare( strict_types=1 );

namespace DoujinProfile\Cli;

use DoujinProfile\Domain\Shop;
use DoujinProfile\Domain\ShopList;
use DoujinProfile\Parts\ShopDefinition;

final class SiteJson {

	/** 画像の指定の種類。 */
	public const string IMAGE_PRODUCT = 'product';
	public const string IMAGE_URL     = 'url';
	public const string IMAGE_PATH    = 'path';
	public const string IMAGE_INVALID = 'invalid';

	/**
	 * 日本語の文を取り出す。文字列ならそのまま、{ "ja": …, "en": … } なら ja (en は読み飛ばす)。
	 *
	 * @param mixed $value JSON の値。
	 * @return string
	 */
	public static function ja( $value ): string {
		if ( is_array( $value ) ) {
			$value = isset( $value['ja'] ) ? $value['ja'] : '';
		}

		return is_string( $value ) ? trim( $value ) : '';
	}

	/**
	 * 作品の slug: key → パッケージ画像の商品 ID → タイトル。
	 *
	 * @param array    $work           JSON の作品。
	 * @param string   $title          日本語のタイトル。
	 * @param callable $sanitize_title slug にする (fn( string ): string。WordPress の sanitize_title())。
	 * @return string 決められなければ空。
	 */
	public static function workKey( array $work, string $title, callable $sanitize_title ): string {
		if ( ! empty( $work['key'] ) && is_string( $work['key'] ) ) {
			$key = $work['key'];
		} else {
			$key = self::productId( $work['cover'] ?? null ) ?? $title;
		}

		return (string) $sanitize_title( $key );
	}

	/**
	 * 作品の状態: publish か draft。
	 *
	 * @param array $work JSON の作品。
	 * @return string
	 */
	public static function importStatus( array $work ): string {
		return isset( $work['status'] ) && 'publish' === $work['status'] ? 'publish' : 'draft';
	}

	/**
	 * 書き出すときの状態: publish・future は publish、それ以外は draft。
	 *
	 * @param string $post_status 投稿の状態。
	 * @return string
	 */
	public static function exportStatus( string $post_status ): string {
		return in_array( $post_status, array( 'publish', 'future' ), true ) ? 'publish' : 'draft';
	}

	/**
	 * 行の一覧を JSON の形から整える (label の {ja,en} を文字列に)。中身の検査はドメインの型に任せる。
	 *
	 * @param mixed $rows JSON の値。
	 * @return list<array<string, mixed>>
	 */
	private static function rows( mixed $rows ): array {
		$out = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( is_array( $row ) ) {
				$out[] = array( 'label' => self::ja( $row['label'] ?? '' ) ) + $row;
			}
		}

		return $out;
	}

	/**
	 * 販売サイトのサークルページ。新しい名前は circle_pages、古い名前は shops (URL からサークル ID を取り出す)。
	 *
	 * @param array<string, mixed> $data JSON 全体。
	 * @return list<array<string, mixed>>|null 書かれていなければ null。
	 */
	public static function circlePages( array $data ): ?array {
		if ( array_key_exists( 'circle_pages', $data ) ) {
			return self::rows( $data['circle_pages'] );
		}

		return array_key_exists( 'shops', $data ) ? array_map( self::circlePageFromLink( ... ), self::rows( $data['shops'] ) ) : null;
	}

	/**
	 * 古い形のリンク 1 件 {service, url, label, sponsored} を、販売サイトのサークルページにする。
	 *
	 * @param array<string, mixed> $link 1 件。
	 * @return array<string, mixed>
	 */
	public static function circlePageFromLink( array $link ): array {
		$shop      = ShopDefinition::find( $link['service'] ?? null ) ?? ShopDefinition::other();
		$circle_id = $shop->circleId?->fromUrl( $link['url'] ?? '' ) ?? '';

		return '' !== $circle_id ? array( 'shop' => $shop->key, 'circle_id' => $circle_id ) : array( 'shop' => $shop->key ) + $link;
	}

	/**
	 * ソーシャルアカウント。新しい名前は social_accounts、古い名前は accounts (1 件の形は同じ)。
	 *
	 * @param array<string, mixed> $data JSON 全体。
	 * @return list<array<string, mixed>>|null 書かれていなければ null。
	 */
	public static function socialAccounts( array $data ): ?array {
		$key = array_key_exists( 'social_accounts', $data ) ? 'social_accounts' : 'accounts';

		return array_key_exists( $key, $data ) ? self::rows( $data[ $key ] ) : null;
	}

	/**
	 * 作品の販売先。新しい名前は shops。
	 *
	 * 古い形の links と release_at も読む: リンクの URL から商品 ID を取り出し、作品に 1 つだった発売日時は先頭の販売先に入れる。
	 *
	 * @param array<string, mixed> $work    JSON の作品。
	 * @param ShopList             $current いまの販売先。日時の無い JSON を入れ直しても、販売先ごとの発売日時が消えないように引き継ぐ。
	 * @return list<array<string, mixed>>|null 販売先について何も書かれていなければ null (いまの値を変えない)。
	 */
	public static function shops( array $work, ShopList $current ): ?array {
		$old_date = is_string( $work['release_at'] ?? null ) ? trim( $work['release_at'] ) : '';
		if ( array_key_exists( 'shops', $work ) ) {
			$rows     = self::rows( $work['shops'] );
			$old_date = '';
		} elseif ( array_key_exists( 'links', $work ) ) {
			$rows = array_map( self::shopFromLink( ... ), self::rows( $work['links'] ) );
		} elseif ( '' !== $old_date && ! count( $current ) ) {
			$rows = array( array( 'shop' => ShopDefinition::other()->key ) ); // 商品 ID も URL も決まっていない予告。
		} else {
			return null; // 日時だけの古い JSON では、すでにある販売先に触らない。
		}
		if ( '' !== $old_date && $rows ) {
			$rows[0]['release_at'] = $old_date;
		}

		return array_map( static fn( array $row ): array => self::keepReleaseDate( $row, $current ), $rows );
	}

	/**
	 * 古い形のリンク 1 件 {service, url, label, sponsored} を、販売先にする。
	 * URL から商品 ID が取れたら、URL と手書きの文言は引き継がない (リンクも文言も、発売の前後で替わるため)。
	 *
	 * @param array<string, mixed> $link 1 件。
	 * @return array<string, mixed>
	 */
	public static function shopFromLink( array $link ): array {
		$shop       = ShopDefinition::find( $link['service'] ?? null ) ?? ShopDefinition::other();
		$product_id = $shop->productId?->fromUrl( $link['url'] ?? '' ) ?? '';

		return '' !== $product_id ? array( 'shop' => $shop->key, 'product_id' => $product_id ) : array( 'shop' => $shop->key ) + $link;
	}

	/**
	 * JSON に発売日時も状態も書かれていなければ、いまの同じ販売先のものを引き継ぐ。
	 *
	 * @param array<string, mixed> $row     1 件。
	 * @param ShopList             $current いまの販売先。
	 * @return array<string, mixed>
	 */
	private static function keepReleaseDate( array $row, ShopList $current ): array {
		$shop = Shop::fromArray( $row );
		if ( ! $shop || ! $shop->isDateUnset() || ! empty( $row['release_at'] ) ) {
			return $row;
		}
		foreach ( $current as $old ) {
			if ( $old->identity() === $shop->identity() ) {
				return array_intersect_key( $old->toArray(), array_flip( array( 'release_at', 'release_at_auto', 'status_without_date' ) ) ) + $row;
			}
		}

		return $row;
	}

	/**
	 * 保存する形の行を JSON の形にする (空の項目は書かない)。
	 *
	 * @param list<array<string, mixed>> $rows 販売先・販売サイトのサークルページ・ソーシャルアカウントの toArray()。
	 * @return list<array<string, mixed>>
	 */
	public static function toJson( array $rows ): array {
		return array_map(
			static function ( array $row ): array {
				$item = array_filter( $row, static fn( mixed $value ): bool => '' !== $value && false !== $value );
				if ( isset( $item['label'] ) ) {
					$item['label'] = array( 'ja' => $item['label'] );
				}

				return $item;
			},
			$rows
		);
	}

	/**
	 * 画像の指定に書かれた商品 ID (検査はしない)。id は古い名前。
	 *
	 * @param mixed $spec JSON の値。
	 * @return string|null 商品 ID の指定でなければ null。
	 */
	public static function productId( $spec ): ?string {
		$id = is_array( $spec ) ? $spec['product_id'] ?? $spec['id'] ?? null : null;

		return is_scalar( $id ) ? (string) $id : null;
	}

	/**
	 * 画像の指定の種類: 商品 ID ({shop,product_id}) / https の URL / 道筋 / 形が違う。
	 *
	 * @param mixed $spec JSON の値。
	 * @return string IMAGE_PRODUCT | IMAGE_URL | IMAGE_PATH | IMAGE_INVALID。
	 */
	public static function imageKind( $spec ): string {
		if ( null !== self::productId( $spec ) ) {
			return self::IMAGE_PRODUCT;
		}
		if ( ! is_string( $spec ) || '' === trim( $spec ) ) {
			return self::IMAGE_INVALID;
		}

		return str_starts_with( trim( $spec ), 'https://' ) ? self::IMAGE_URL : self::IMAGE_PATH;
	}

	/**
	 * 相対の道筋を起点から解く (絶対の道筋はそのまま)。
	 *
	 * @param string $spec   JSON の道筋。
	 * @param string $images 起点のディレクトリ (末尾 / 無し)。
	 * @return string
	 */
	public static function resolvePath( string $spec, string $images ): string {
		return str_starts_with( $spec, '/' ) ? $spec : $images . '/' . $spec;
	}

	/**
	 * 画像の指定をログ用に短く。
	 *
	 * @param mixed $spec JSON の値。
	 * @return string
	 */
	public static function describe( $spec ): string {
		if ( is_array( $spec ) ) {
			$product_id = self::productId( $spec );

			return null !== $product_id ? '商品 ID ' . $product_id : '(形が違う)';
		}

		return is_string( $spec ) ? $spec : '(形が違う)';
	}

	/**
	 * サンプルの一覧のログ: 「N 件 (最初 … 最後)」。
	 *
	 * @param array $items サンプルの指定の並び。
	 * @return string
	 */
	public static function describeSamples( array $items ): string {
		$range = '';
		if ( $items ) {
			$range = ' (' . self::describe( $items[0] ) . ( count( $items ) > 1 ? ' … ' . self::describe( end( $items ) ) : '' ) . ')';
		}

		return sprintf( '  サンプル: %d 件%s', count( $items ), $range );
	}
}
