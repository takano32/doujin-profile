<?php
/**
 * 外へのリンク 1 本。販売先・販売サイトのサークルページ・ソーシャルアカウントから作る。保存しない。
 */

declare( strict_types=1 );

namespace DoujinProfile\Parts;

final readonly class Link {

	/**
	 * @param string $url       URL (https)。
	 * @param string $text      文言。
	 * @param bool   $sponsored アフィリエイトか。
	 */
	public function __construct(
		public string $url,
		public string $text,
		public bool $sponsored,
	) {}

	/**
	 * rel 属性: noopener を常に、アフィリエイトなら sponsored を足す。
	 */
	public function rel(): string {
		return $this->sponsored ? 'noopener sponsored' : 'noopener';
	}

	/**
	 * 表示側の JS に渡す形 (発売日時での切り替え)。
	 *
	 * @return array{url: string, text: string, rel: string, sponsored: bool}
	 */
	public function toArray(): array {
		return array(
			'url'       => $this->url,
			'text'      => $this->text,
			'rel'       => $this->rel(),
			'sponsored' => $this->sponsored,
		);
	}
}
