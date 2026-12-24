<?php
/**
 * リンクボタンの表示名と rel (公開側のブロック。spec §6.2)。
 */

namespace DoujinProfile\Blocks;

use DoujinProfile\Data\Services;

final class LinkLabel {

	/**
	 * リンク 1 件の表示名。表示名が無ければサービス名。作品の販売先の文言 (「〜で見る」) は lib/Shops/Shop.php。
	 *
	 * @param array $link 正規化済みのリンク。
	 * @return string
	 */
	public static function of( array $link ): string {
		if ( '' !== $link['label'] ) {
			return $link['label'];
		}

		return Services::OTHER === $link['service'] ? 'リンク' : Services::name( $link['service'] );
	}

	/**
	 * rel 属性: noopener を常に、アフィリエイトなら sponsored を足す。
	 *
	 * @param bool $sponsored アフィリエイトか。
	 * @return string
	 */
	public static function rel( bool $sponsored ): string {
		return $sponsored ? 'noopener sponsored' : 'noopener';
	}
}
