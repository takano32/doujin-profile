<?php
/**
 * 作品の販売先の一覧 (投稿メタ doujin_shops) の形と正規化 (docs/shops-design.md §2.1)。どの店も同じ形の 1 件。
 *
 *   service     店 (サービス種別)
 *   product_id  商品 ID (番号からリンクを作れる店だけ)
 *   release_at  その店での発売日時 (ISO 8601。空でよい)
 *   state       release_at が空のときだけ: '' (ほかの販売先と同じ) / upcoming (予告中) / released (発売済み)
 *   url・label・sponsored  商品 ID を使わず、URL を手で入れるときだけ
 *
 * 正規化した結果は、必ず REST のスキーマに通る形にする (通らないと、コアがその作品のメタの保存を毎回断る)。
 */

namespace DoujinProfile\Shops;

use DateTimeZone;
use DoujinProfile\Data\Links;
use DoujinProfile\Data\ReleaseDate;
use DoujinProfile\Data\Services;

final class Entries {

	/** 一覧の上限。 */
	public const MAX = 30;

	public const UPCOMING = 'upcoming';
	public const RELEASED = 'released';

	/** @var callable URL を整える。https: 以外は空を返す (fn( string ): string)。 */
	private $sanitize_url;

	/** @var callable プレーンテキストにする (fn( string ): string)。 */
	private $sanitize_text;

	/** @var DateTimeZone サイトのタイムゾーン。 */
	private $timezone;

	/**
	 * @param callable     $sanitize_url  URL を整える。https: 以外は空を返す。
	 * @param callable     $sanitize_text プレーンテキストにする。
	 * @param DateTimeZone $timezone      発売日時を読むタイムゾーン。
	 */
	public function __construct( callable $sanitize_url, callable $sanitize_text, DateTimeZone $timezone ) {
		$this->sanitize_url  = $sanitize_url;
		$this->sanitize_text = $sanitize_text;
		$this->timezone      = $timezone;
	}

	/**
	 * 販売先 1 件の REST スキーマ。商品 ID の形はここでは弾かない (コアは投稿の本体を先に保存するので、
	 * 弾くと「失敗」と出るのに題だけ変わる。画面が保存の前に知らせ、ここまで来た形の違う ID は正規化で落とす)。
	 *
	 * @return array
	 */
	public static function schema(): array {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'service'    => array(
					'type' => 'string',
					'enum' => array_keys( Services::all() ),
				),
				'product_id' => array(
					'type'      => 'string',
					'maxLength' => 50,
				),
				'release_at' => array(
					'type'      => 'string',
					'pattern'   => ReleaseDate::REST_PATTERN,
					'maxLength' => ReleaseDate::REST_MAX_LENGTH,
				),
				'state'      => array(
					'type' => 'string',
					'enum' => array( '', self::UPCOMING, self::RELEASED ),
				),
				'url'        => array(
					'type'      => 'string',
					'pattern'   => '^$|^https://',
					'maxLength' => Links::MAX_URL,
				),
				'label'      => array(
					'type'      => 'string',
					'maxLength' => Links::MAX_LABEL,
				),
				'sponsored'  => array(
					'type' => 'boolean',
				),
			),
			'required'             => array( 'service' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * 販売先 1 件を正規化する。中身が何も無ければ null。
	 *
	 * @param mixed $entry 入力値。
	 * @return array{service: string, product_id: string, release_at: string, state: string, url: string, label: string, sponsored: bool}|null
	 */
	public function one( $entry ): ?array {
		if ( ! is_array( $entry ) ) {
			return null;
		}

		$service = isset( $entry['service'] ) && is_string( $entry['service'] ) && Services::has( $entry['service'] ) ? $entry['service'] : Services::OTHER;
		$out     = array(
			'service'    => $service,
			'product_id' => Shop::of( $service )->productId( $entry['product_id'] ?? '' ),
			'release_at' => ReleaseDate::normalize( $entry['release_at'] ?? '', $this->timezone ),
			'state'      => '',
			'url'        => '',
			'label'      => '',
			'sponsored'  => false,
		);
		if ( '' === $out['release_at'] && in_array( $entry['state'] ?? '', array( self::UPCOMING, self::RELEASED ), true ) ) {
			$out['state'] = $entry['state'];
		}
		if ( '' === $out['product_id'] && isset( $entry['url'] ) && is_string( $entry['url'] ) ) {
			$url = (string) ( $this->sanitize_url )( trim( $entry['url'] ) );
			if ( str_starts_with( $url, 'https://' ) && strlen( $url ) <= Links::MAX_URL ) {
				$out['url']       = $url;
				$out['label']     = isset( $entry['label'] ) && is_string( $entry['label'] ) ? mb_substr( (string) ( $this->sanitize_text )( $entry['label'] ), 0, Links::MAX_LABEL ) : '';
				$out['sponsored'] = ! empty( $entry['sponsored'] ) && 'false' !== $entry['sponsored'];
			}
		}

		// 商品 ID も URL も無くても、日時か状態があれば残す (番号が決まる前の予告)。
		return '' === $out['product_id'] . $out['url'] . $out['release_at'] . $out['state'] ? null : $out;
	}

	/**
	 * 販売先の一覧を正規化する (上限 30。空の件・壊れた件は捨てる)。
	 *
	 * @param mixed $entries 入力値。
	 * @return array
	 */
	public function many( $entries ): array {
		$clean = array();
		foreach ( is_array( $entries ) ? $entries : array() as $entry ) {
			$entry = $this->one( $entry );
			if ( $entry ) {
				$clean[] = $entry;
			}
			if ( count( $clean ) >= self::MAX ) {
				break;
			}
		}

		return $clean;
	}
}
