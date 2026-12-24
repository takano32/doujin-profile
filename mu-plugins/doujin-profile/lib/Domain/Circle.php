<?php
/**
 * サークル: サイトが紹介する相手 (docs/domain.md)。サイト 1 つに 1 つ。
 * WordPress との読み書きは includes/data/circle.php の 1 か所。
 */

declare( strict_types=1 );

namespace DoujinProfile\Domain;

use DoujinProfile\Parts\ShopDefinition;

final readonly class Circle {

	/** 販売サイトのサークルページ・ソーシャルアカウントの、それぞれの上限。 */
	public const int MAX_LINKS = 30;

	/** アフィリエイト ID の形 (URL に入れて安全な文字だけ)。空は未設定。 */
	public const string AFFILIATE_ID_PATTERN = '^[A-Za-z0-9_-]{0,60}$';

	/**
	 * @param string                $name           サークル名。
	 * @param string                $lead           リード文。
	 * @param int                   $icon           アイコンの添付 ID。無ければ 0。
	 * @param array<string, string> $affiliateIds   アフィリエイト ID (販売サイトのキー → ID。未設定は空)。販売先と販売サイトのサークルページの両方に使う。
	 * @param list<CirclePage>      $circlePages    販売サイトのサークルページ。
	 * @param list<SocialAccount>   $socialAccounts ソーシャルアカウント。
	 */
	public function __construct(
		public string $name,
		public string $lead,
		public int $icon,
		public array $affiliateIds,
		public array $circlePages,
		public array $socialAccounts,
	) {}

	/**
	 * アフィリエイト ID を、保存する形・入力から。リンクを作れない販売サイト・形の違う ID は落とす。
	 *
	 * @return array<string, string>
	 */
	public static function affiliateIds( mixed $ids ): array {
		$clean = array();
		foreach ( ShopDefinition::all() as $key => $definition ) {
			if ( $definition->productId ) {
				$id            = is_array( $ids ) && is_string( $ids[ $key ] ?? null ) ? trim( $ids[ $key ] ) : '';
				$clean[ $key ] = preg_match( '~' . self::AFFILIATE_ID_PATTERN . '~D', $id ) ? $id : '';
			}
		}

		return $clean;
	}

	/**
	 * 販売サイトのサークルページを、保存する形・入力から。
	 *
	 * @param mixed        $rows     一覧。
	 * @param list<string> $problems 落としたものの理由を足す先。
	 * @return list<CirclePage>
	 */
	public static function circlePages( mixed $rows, array &$problems = array() ): array {
		return self::read( $rows, static function ( array $row ) use ( &$problems ): ?CirclePage {
			return CirclePage::fromArray( $row, $problems );
		} );
	}

	/**
	 * ソーシャルアカウントを、保存する形・入力から。
	 *
	 * @param mixed        $rows     一覧。
	 * @param list<string> $problems 落としたものの理由を足す先。
	 * @return list<SocialAccount>
	 */
	public static function socialAccounts( mixed $rows, array &$problems = array() ): array {
		return self::read( $rows, static function ( array $row ) use ( &$problems ): ?SocialAccount {
			return SocialAccount::fromArray( $row, $problems );
		} );
	}

	/**
	 * 一覧を 1 件ずつ読む (壊れた件・上限を超えた分は落とす)。
	 *
	 * @param mixed    $rows 一覧。
	 * @param callable $read 1 件の読み方。
	 * @return list<object>
	 */
	private static function read( mixed $rows, callable $read ): array {
		$items = array_map( $read, array_filter( is_array( $rows ) ? array_values( $rows ) : array(), is_array( ... ) ) );

		return array_slice( array_values( array_filter( $items ) ), 0, self::MAX_LINKS );
	}
}
