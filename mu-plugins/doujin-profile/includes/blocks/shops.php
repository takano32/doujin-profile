<?php
/**
 * 作品の販売先の描き方 (docs/domain.md §3.2・§3.3)。作品カードと、これから足すサンプルの最後のページの下が、同じものを使う。
 *
 * 予告中の販売先には、替わる時刻と発売後の中身を data-doujin-profile-release に JSON で入れておき、
 * src/blocks/work-card/view.js が時刻で (押そうとしたときにも) 替える。
 */

namespace DoujinProfile;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use DoujinProfile\View\DateLabel;
use DoujinProfile\View\ShopListView;
use DoujinProfile\View\ShopRow;

/**
 * 発売日時に替わる中身の属性。替わらなければ空。
 *
 * @param int|null   $at   替わる時刻 (UNIX 時刻)。
 * @param array|null $link 発売後のリンク (Link::toArray())。
 * @param string     $date 発売後の日付の文。
 */
function release_attribute( ?int $at, ?array $link, string $date ): string {
	return null === $at ? '' : ' data-doujin-profile-release="' . esc_attr(
		wp_json_encode(
			array(
				'at'   => $at,
				'link' => $link,
				'date' => $date,
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		)
	) . '"';
}

/**
 * 作品に 1 つの発売日 (すべての販売先が同じ日のとき)。無ければ空文字。
 */
function render_release_date( ?DateLabel $date ): string {
	return $date
		? '<p class="doujin-profile-work-card__release"><span class="doujin-profile-work-card__release-label"' . release_attribute( $date->changesAt, null, $date->after ) . '>' . esc_html( $date->text ) . '</span></p>'
		: '';
}

/**
 * 販売先の一覧。1 件 1 行で、ボタンの横に「予告」の印と (販売先ごとに日が違えば) 発売日。販売先が無ければ空文字。
 */
function render_shops( ShopListView $view ): string {
	if ( ! $view->rows ) {
		return '';
	}

	return '<div class="doujin-profile-shops">' . implode( '', array_map( __NAMESPACE__ . '\\render_shop', $view->rows ) ) . '</div>'
		. render_affiliate_note(
			(bool) array_filter( $view->rows, static fn( ShopRow $row ): bool => $row->link->sponsored ?? false ),
			(bool) array_filter( $view->rows, static fn( ShopRow $row ): bool => null !== $row->changesAt && ( $row->linkAfter->sponsored ?? false ) )
		);
}

/**
 * 販売先 1 行。
 */
function render_shop( ShopRow $row ): string {
	$button = $row->link
		? render_button( $row->shop->definition->key, $row->link )
		: '<span class="doujin-profile-shop__name">' . esc_html( $row->shop->definition->calledInText() ) . '</span>';
	$info   = ( $row->upcoming ? '<span class="doujin-profile-shop__upcoming">予告</span>' : '' )
		. ( $row->date ? '<span class="doujin-profile-shop__date">' . esc_html( $row->date->text ) . '</span>' : '' );

	return '<div class="doujin-profile-shop"' . release_attribute( $row->changesAt, $row->linkAfter?->toArray(), $row->date->after ?? '' ) . '>' . $button
		. ( '' !== $info ? '<span class="doujin-profile-shop__release">' . $info . '</span>' : '' ) . '</div>';
}
