<?php
/**
 * 交換形式 (spec §6.4) の読み書きの決まり。WP-CLI の import / export が使う。
 *
 * 文は文字列か { "ja": …, "en": … } (en は読み飛ばす)。作品の slug は key → 書影の作品番号 → タイトル。
 * 画像は 3 つの書き方: 作品番号 {"service","id"}、https の URL、JSON からの相対の道筋。
 */

namespace DoujinProfile\Cli;

use DoujinProfile\Data\Services;
use DoujinProfile\Shops\Shop;

final class Exchange {

	/** 画像の指定の種類。 */
	public const IMAGE_PRODUCT = 'product';
	public const IMAGE_URL     = 'url';
	public const IMAGE_PATH    = 'path';
	public const IMAGE_BAD     = 'bad';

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
	 * 作品の slug: key → 書影の作品番号 → タイトル。
	 *
	 * @param array    $work           JSON の作品。
	 * @param string   $title          日本語のタイトル。
	 * @param callable $sanitize_title slug にする (fn( string ): string。WordPress の sanitize_title())。
	 * @return string 決められなければ空。
	 */
	public static function workKey( array $work, string $title, callable $sanitize_title ): string {
		if ( ! empty( $work['key'] ) && is_string( $work['key'] ) ) {
			$key = $work['key'];
		} elseif ( isset( $work['cover']['id'] ) && is_string( $work['cover']['id'] ) ) {
			$key = $work['cover']['id'];
		} else {
			$key = $title;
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
	 * リンクの一覧を JSON の形から整える (label の {ja,en} を文字列に)。検査はデータ層の正規化に任せる。
	 *
	 * @param mixed $list JSON の値。
	 * @return array
	 */
	public static function linksFromJson( $list ): array {
		$links = array();
		foreach ( is_array( $list ) ? $list : array() as $link ) {
			if ( is_array( $link ) ) {
				$link['label'] = self::ja( isset( $link['label'] ) ? $link['label'] : '' );
				$links[]       = $link;
			}
		}

		return $links;
	}

	/**
	 * リンクの一覧を JSON の形にする (label は {ja}、sponsored は true のときだけ)。
	 *
	 * @param array $links 正規化済みのリンク。
	 * @return array
	 */
	public static function linksToJson( array $links ): array {
		$out = array();
		foreach ( $links as $link ) {
			$item = array(
				'service' => $link['service'],
				'url'     => $link['url'],
			);
			if ( '' !== $link['label'] ) {
				$item['label'] = array( 'ja' => $link['label'] );
			}
			if ( $link['sponsored'] ) {
				$item['sponsored'] = true;
			}
			$out[] = $item;
		}

		return $out;
	}

	/**
	 * 作品の販売先を JSON の形から整える。検査はデータ層の正規化に任せる。
	 *
	 * 新しい形は shops (1 件は service・id・release_at・state、商品 ID を使わないなら url・label・sponsored)。
	 * 古い形の links と release_at も読む: リンクの URL から商品 ID を取り出し、作品に 1 つだった発売日時は先頭の店に入れる
	 * (ほかの店は空 = 先頭の店と同じ日時になるので、前と同じ意味)。リンクが無ければ、店の決まっていない 1 件にする。
	 *
	 * @param array $work JSON の作品。
	 * @return array|null shops も links も release_at も無ければ null (いまの値を変えない)。
	 */
	public static function shopsFromJson( array $work ): ?array {
		if ( array_key_exists( 'shops', $work ) ) {
			$shops = array();
			foreach ( self::linksFromJson( $work['shops'] ) as $shop ) {
				if ( isset( $shop['id'] ) ) {
					$shop['product_id'] = $shop['id'];
				}
				$shops[] = $shop;
			}

			return $shops;
		}
		if ( ! array_key_exists( 'links', $work ) && ! array_key_exists( 'release_at', $work ) ) {
			return null;
		}

		$shops = array();
		foreach ( self::linksFromJson( $work['links'] ?? array() ) as $link ) {
			$service = isset( $link['service'] ) && is_string( $link['service'] ) ? $link['service'] : '';
			$id      = Shop::of( $service )->productIdFromUrl( isset( $link['url'] ) && is_string( $link['url'] ) ? $link['url'] : '' );
			$shops[] = '' !== $id ? array(
				'service'    => $service,
				'product_id' => $id,
			) : $link;
		}
		$release_at = $work['release_at'] ?? '';
		if ( is_string( $release_at ) && '' !== trim( $release_at ) ) {
			$shops                  = $shops ? $shops : array( array( 'service' => Services::OTHER ) );
			$shops[0]['release_at'] = $release_at;
		}

		return $shops;
	}

	/**
	 * JSON の販売先に、いまの販売先の日時と状態を引き継ぐ (店と商品 ID で突き合わせ、JSON に日時も状態も無いときだけ)。
	 * 古い形の JSON を入れ直しても、店ごとに入れた発売日時が消えないように。
	 *
	 * @param array[] $shops   JSON からの販売先 (正規化済み)。
	 * @param array[] $current いまの販売先 (正規化済み)。
	 * @return array[]
	 */
	public static function keepDates( array $shops, array $current ): array {
		foreach ( $shops as $i => $shop ) {
			foreach ( $current as $old ) {
				if ( '' === $shop['release_at'] . $shop['state'] && array( $shop['service'], $shop['product_id'], $shop['url'] ) === array( $old['service'], $old['product_id'], $old['url'] ) ) {
					$shops[ $i ]['release_at'] = $old['release_at'];
					$shops[ $i ]['state']      = $old['state'];
				}
			}
		}

		return $shops;
	}

	/**
	 * 作品の販売先を JSON の形にする (空の項目は書かない)。
	 *
	 * @param array[] $shops 正規化済みの販売先。
	 * @return array
	 */
	public static function shopsToJson( array $shops ): array {
		return array_map(
			static function ( $shop ) {
				$item = array( 'service' => $shop['service'] );
				foreach ( array( 'id' => 'product_id', 'release_at' => 'release_at', 'state' => 'state', 'url' => 'url' ) as $key => $from ) {
					if ( '' !== $shop[ $from ] ) {
						$item[ $key ] = $shop[ $from ];
					}
				}
				if ( '' !== $shop['label'] ) {
					$item['label'] = array( 'ja' => $shop['label'] );
				}
				if ( $shop['sponsored'] ) {
					$item['sponsored'] = true;
				}

				return $item;
			},
			$shops
		);
	}

	/**
	 * 画像の指定の種類: 作品番号 ({service,id}) / https の URL / 道筋 / 形が違う。
	 *
	 * @param mixed $spec JSON の値。
	 * @return string IMAGE_PRODUCT | IMAGE_URL | IMAGE_PATH | IMAGE_BAD。
	 */
	public static function imageKind( $spec ): string {
		if ( is_array( $spec ) && isset( $spec['id'] ) ) {
			return self::IMAGE_PRODUCT;
		}
		if ( ! is_string( $spec ) || '' === trim( $spec ) ) {
			return self::IMAGE_BAD;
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
			return isset( $spec['id'] ) ? '作品番号 ' . $spec['id'] : '(形が違う)';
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
