<?php
/**
 * 独自ブロックの render.php (build/blocks/∗/render.php) が共用する描き方 (spec §6.2)。
 *
 * 見た目はテーマに任せる: ボタンはコアのボタンブロックのクラス (wp-block-button__link wp-element-button) を
 * 借りて、テーマの theme.json のボタンの装いを継ぐ。色・大きさ・余白の独自の指定はしない (T32.3.3.2)。
 * 作品の販売先の描き方は includes/blocks/shops.php。
 */

namespace DoujinProfile;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use DoujinProfile\Domain\Sample;
use DoujinProfile\Links\IconSource;
use DoujinProfile\Parts\Link;

/**
 * ブロックエディタからのプレビュー描画 (REST の block-renderer) かどうか。
 * 公開側では何も出さない場面で、エディタにだけ案内を出すのに使う。
 *
 * @return bool
 */
function is_editor_preview() {
	return defined( 'REST_REQUEST' ) && REST_REQUEST && isset( $_GET['context'] ) && 'edit' === $_GET['context']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
}

/**
 * エディタにだけ出す案内 (公開側では空)。
 *
 * @param string $message 文。
 * @return string
 */
function editor_notice( $message ) {
	if ( ! is_editor_preview() ) {
		return '';
	}

	return '<p class="doujin-profile-editor-notice">' . esc_html( $message ) . '</p>';
}

/**
 * コアのボタンブロックの形のリンク (テーマのボタンの装いを継ぐ)。外部のページなので新しいタブで開く。
 *
 * @param string $key  販売サイトかサービスのキー (クラスに使う)。
 * @param Link   $link リンク。
 */
function render_button( string $key, Link $link ): string {
	return sprintf(
		'<div class="wp-block-button doujin-profile-link doujin-profile-link--%1$s"><a class="wp-block-button__link wp-element-button" href="%2$s" target="_blank" rel="%3$s">%4$s</a></div>',
		esc_attr( $key ),
		esc_url( $link->url ),
		esc_attr( $link->rel() ),
		esc_html( $link->text )
	);
}

/**
 * アフィリエイトの注記。
 *
 * @param bool $now   いま、アフィリエイトのリンクがあるか。
 * @param bool $later 発売日時が来たら、アフィリエイトになるリンクがあるか (隠して入れておき、表示側の JS が出す)。
 */
function render_affiliate_note( bool $now, bool $later = false ): string {
	return $now || $later ? '<p class="doujin-profile-affiliate-note"' . ( $now ? '' : ' hidden' ) . '><small>※ アフィリエイトリンクを含みます</small></p>' : '';
}

/**
 * リンクの一覧をボタンで描く。
 *
 * @param array  $items   circle_links() の結果。
 * @param string $classes wp-block-buttons に足すクラス。
 * @return string 空の一覧なら空文字。
 */
function render_link_buttons( array $items, string $classes = '' ): string {
	if ( ! $items ) {
		return '';
	}

	return '<div class="wp-block-buttons is-layout-flex ' . esc_attr( trim( $classes ) ) . '">'
		. implode( '', array_map( static fn( array $item ): string => render_button( $item['key'], $item['link'] ), $items ) ) . '</div>'
		. render_affiliate_note( in_array( true, array_column( array_column( $items, 'link' ), 'sponsored' ), true ) );
}

/**
 * リンクの一覧をアイコン付きのカードで描く (リンクのブロックの表示の種類「カード」。T57.1)。
 *
 * アイコンはサイトのメディアに置いたもの (includes/links/icons.php)。無ければ頭文字の丸。
 *
 * @param array $items circle_links() の結果。
 * @return string 空の一覧なら空文字。
 */
function render_link_cards( array $items ): string {
	if ( ! $items ) {
		return '';
	}

	$cards = '';
	foreach ( $items as $item ) {
		$link   = $item['link'];
		$icon   = link_icon_url( IconSource::key( $item['key'], $item['homepage'], $link->url ) );
		$cards .= sprintf(
			'<li><a class="doujin-profile-link-card doujin-profile-link--%1$s" href="%2$s" target="_blank" rel="%3$s">%4$s<span class="doujin-profile-link-card__label">%5$s</span></a></li>',
			esc_attr( $item['key'] ),
			esc_url( $link->url ),
			esc_attr( $link->rel() ),
			'' !== $icon
				? '<img class="doujin-profile-link-card__icon" src="' . esc_url( $icon ) . '" alt="" width="32" height="32" loading="lazy" decoding="async">'
				: '<span class="doujin-profile-link-card__icon is-initial" aria-hidden="true">' . esc_html( IconSource::initial( $link->text ) ) . '</span>',
			esc_html( $link->text )
		);
	}

	return '<ul class="doujin-profile-link-cards">' . $cards . '</ul>'
		. render_affiliate_note( in_array( true, array_column( array_column( $items, 'link' ), 'sponsored' ), true ) );
}

/**
 * サンプルのページを、ビューアが読む形にする。画像でない・消された添付は飛ばす。
 *
 * @return array<int, array{src: string, srcset: string, alt: string}>
 */
function viewer_pages( Sample $sample ): array {
	$pages = array();
	foreach ( $sample->pages as $attachment_id ) {
		if ( ! wp_attachment_is_image( $attachment_id ) ) {
			continue;
		}
		$src = wp_get_attachment_image_url( $attachment_id, 'large' );
		if ( ! $src ) {
			continue;
		}
		$srcset  = wp_get_attachment_image_srcset( $attachment_id, 'large' );
		$pages[] = array(
			'src'    => $src,
			'srcset' => is_string( $srcset ) ? $srcset : '',
			'alt'    => (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ),
		);
	}

	return $pages;
}
