<?php
/**
 * ソーシャルアカウント: サークルが SNS などに持つアカウント (docs/domain.md)。画面の見出しは「お知らせ・活動情報」。
 * WordPress にログインするアカウントとは別のもの。
 */

declare( strict_types=1 );

namespace DoujinProfile\Domain;

use DoujinProfile\Parts\Link;
use DoujinProfile\Parts\Text;

final readonly class SocialAccount {

	public const string OTHER = 'other';

	/** サービス: 保存する値 → 名前と、アイコンを探すトップページ (空ならリンク先のサイト)。 */
	public const array SERVICES = array(
		'pixiv'     => array( 'name' => 'pixiv', 'homepage' => 'https://www.pixiv.net/' ),
		'x'         => array( 'name' => 'X', 'homepage' => 'https://x.com/' ),
		'bluesky'   => array( 'name' => 'Bluesky', 'homepage' => 'https://bsky.app/' ),
		'misskey'   => array( 'name' => 'Misskey', 'homepage' => '' ),
		'note'      => array( 'name' => 'note', 'homepage' => 'https://note.com/' ),
		'youtube'   => array( 'name' => 'YouTube', 'homepage' => 'https://www.youtube.com/' ),
		'fanbox'    => array( 'name' => 'FANBOX', 'homepage' => 'https://www.fanbox.cc/' ),
		'skeb'      => array( 'name' => 'Skeb', 'homepage' => 'https://skeb.jp/' ),
		'circlems'  => array( 'name' => 'Circle.ms', 'homepage' => 'https://portal.circle.ms/' ),
		'fantia'    => array( 'name' => 'Fantia', 'homepage' => 'https://fantia.jp/' ),
		self::OTHER => array( 'name' => 'その他', 'homepage' => '' ),
	);

	/**
	 * @param string $service サービス (SERVICES のキー)。
	 * @param string $url     URL。
	 * @param string $label   文言。空ならサービスの名前。
	 */
	private function __construct(
		public string $service,
		public string $url,
		public string $label,
	) {}

	/**
	 * 保存する形・入力から。間違ったものは落とし、理由を $problems に足す。中身が空なら null。
	 *
	 * @param array<array-key, mixed> $row      1 件。
	 * @param list<string>            $problems 理由を足す先。
	 */
	public static function fromArray( array $row, array &$problems = array() ): ?self {
		$service = is_string( $row['service'] ?? null ) && isset( self::SERVICES[ $row['service'] ] ) ? $row['service'] : self::OTHER;
		$url     = Text::httpsUrl( $row['url'] ?? '' );
		if ( '' === $url ) {
			$bad = Text::plain( $row['url'] ?? '', 100 );
			if ( '' !== $bad ) {
				$problems[] = self::SERVICES[ $service ]['name'] . " の URL「{$bad}」は https:// で始まる URL ではないので除きました。";
			}

			return null;
		}

		return new self( $service, $url, Text::plain( $row['label'] ?? '', Text::MAX_LABEL ) );
	}

	/**
	 * リンク。
	 */
	public function link(): Link {
		$name = self::OTHER === $this->service ? 'リンク' : self::SERVICES[ $this->service ]['name'];

		return new Link( $this->url, '' !== $this->label ? $this->label : $name, false );
	}

	/**
	 * 保存する形。
	 *
	 * @return array{service: string, url: string, label: string}
	 */
	public function toArray(): array {
		return array(
			'service' => $this->service,
			'url'     => $this->url,
			'label'   => $this->label,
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
				'service' => array( 'type' => 'string', 'enum' => array_keys( self::SERVICES ) ),
				'url'     => array( 'type' => 'string', 'pattern' => '^https://', 'maxLength' => Text::MAX_URL ),
				'label'   => array( 'type' => 'string', 'maxLength' => Text::MAX_LABEL ),
			),
			'required'             => array( 'service', 'url' ),
			'additionalProperties' => false,
		);
	}
}
