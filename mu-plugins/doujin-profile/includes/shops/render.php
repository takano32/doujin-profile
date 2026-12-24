<?php
/**
 * 作品の販売先の描き方 (docs/shops-design.md §2.5・§2.8)。作品カードと、これから足すサンプルの最終ページが同じものを使う。
 *
 * 発売前の販売先には、切り替わる時刻と発売後の中身を data-doujin-switch に JSON で入れておき、
 * src/blocks/work-card/view.js が時刻で (押そうとしたときにも) 替える。店の名前は見ない。
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use DoujinProfile\Shops\View;

/**
 * 作品の販売先を描く形にする。
 *
 * @param int $post_id 作品の投稿 ID。
 * @return array{release: array|null, shops: array[]} 形は lib/Shops/View.php。
 */
function doujin_profile_shops_view( $post_id ) {
	return View::build(
		doujin_profile_shops( $post_id ),
		doujin_profile_affiliate_ids(),
		doujin_profile_sanitize_release_label( get_post_meta( $post_id, 'doujin_release_label', true ) ),
		time(),
		wp_timezone(),
		static function ( $timestamp ) {
			return wp_date( 'Y年n月j日', $timestamp );
		}
	);
}

/**
 * 切り替えの中身の属性 (無ければ空)。
 *
 * @param array|null $later View の later。
 * @return string
 */
function doujin_profile_switch_attribute( $later ) {
	return $later ? ' data-doujin-switch="' . esc_attr( wp_json_encode( $later, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) . '"' : '';
}

/**
 * 作品に 1 つの発売日の表記 (すべての店が同じ日のときと、手書きのとき)。
 *
 * @param array|null $release View の release。
 * @return string 無ければ空文字。
 */
function doujin_profile_render_release( $release ) {
	if ( ! $release ) {
		return '';
	}

	return '<p class="doujin-profile-work-card__release"><span class="doujin-profile-work-card__release-label"' . doujin_profile_switch_attribute( $release['later'] ) . '>'
		. esc_html( $release['text'] ) . '</span></p>';
}

/**
 * 販売先の一覧。1 店 1 行で、リンクのボタンの横に「予告」の印と (店ごとに日が違えば) 日付。
 *
 * @param array[] $shops View の shops。
 * @return string 出すものが無ければ空文字。
 */
function doujin_profile_render_shops( $shops ) {
	$rows      = '';
	$sponsored = false;
	$becomes   = false; // 発売後にアフィリエイトになるリンクがあるか
	foreach ( $shops as $shop ) {
		if ( ! $shop['link'] && ! $shop['upcoming'] && '' === $shop['date'] ) {
			continue;
		}
		$sponsored = $sponsored || ( $shop['link'] && str_contains( $shop['link']['rel'], 'sponsored' ) );
		$becomes   = $becomes || ( isset( $shop['later']['link'] ) && str_contains( $shop['later']['link']['rel'], 'sponsored' ) );

		$main = $shop['link']
			? sprintf(
				'<div class="wp-block-button doujin-profile-link doujin-profile-link--%1$s"><a class="wp-block-button__link wp-element-button" href="%2$s" target="_blank" rel="%3$s">%4$s</a></div>',
				esc_attr( $shop['service'] ),
				esc_url( $shop['link']['url'] ),
				esc_attr( $shop['link']['rel'] ),
				esc_html( $shop['link']['text'] )
			)
			: ( 'other' === $shop['service'] ? '' : '<span class="doujin-profile-shop__name">' . esc_html( $shop['name'] ) . '</span>' );
		$info = ( $shop['upcoming'] ? '<span class="doujin-profile-shop__upcoming">予告</span>' : '' )
			. ( '' !== $shop['date'] ? '<span class="doujin-profile-shop__date">' . esc_html( $shop['date'] ) . '</span>' : '' );

		$rows .= '<div class="doujin-profile-shop"' . doujin_profile_switch_attribute( $shop['later'] ) . '>' . $main
			. ( '' !== $info ? '<span class="doujin-profile-shop__release">' . $info . '</span>' : '' ) . '</div>';
	}
	if ( '' === $rows ) {
		return '';
	}

	return '<div class="doujin-profile-shops">' . $rows . '</div>'
		. ( $sponsored || $becomes ? '<p class="doujin-profile-affiliate-note"' . ( $sponsored ? '' : ' hidden' ) . '><small>※ アフィリエイトリンクを含みます</small></p>' : '' );
}
