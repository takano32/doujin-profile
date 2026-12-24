<?php
/**
 * 販売サイトが付ける番号 (商品 ID・サークル ID) の形と、URL からの取り出し方。
 */

declare( strict_types=1 );

namespace DoujinProfile\Parts;

final readonly class IdFormat {

	/**
	 * 正規表現は、PHP と JS の両方で使える書き方で。
	 *
	 * @param string $pattern 形。
	 * @param bool   $upper   大文字にそろえるか (いいえなら小文字)。
	 * @param string $example 記入例。
	 * @param string $inUrl   URL から取り出す形 (1 つめの組が番号)。URL は 1 回デコードしてから当てる。
	 */
	public function __construct(
		public string $pattern,
		public bool $upper,
		public string $example,
		public string $inUrl,
	) {}

	/**
	 * 番号を整える。形が違えば空。
	 */
	public function normalize( mixed $value ): string {
		$text = is_string( $value ) ? trim( $value ) : '';
		$id   = $this->upper ? strtoupper( $text ) : strtolower( $text );

		return preg_match( "~{$this->pattern}~D", $id ) ? $id : '';
	}

	/**
	 * URL (アフィリエイトの URL も) から番号を取り出す。無ければ空。
	 */
	public function fromUrl( mixed $url ): string {
		return is_string( $url ) && preg_match( "~{$this->inUrl}~i", rawurldecode( $url ), $m ) ? $this->normalize( $m[1] ) : '';
	}

	/**
	 * JS に渡す形。
	 *
	 * @return array{pattern: string, upper: bool, example: string, inUrl: string}
	 */
	public function toArray(): array {
		return array(
			'pattern' => $this->pattern,
			'upper'   => $this->upper,
			'example' => $this->example,
			'inUrl'   => $this->inUrl,
		);
	}
}
