<?php
/**
 * リンクボタンの描画 (spec §6.2)。販売サイトのサークルページ (list = shops) か
 * ソーシャルアカウント (list = accounts) を、
 * コアのボタンブロックの形で横に並べる (折り返し・中央寄せ)。表示の種類「カード」(is-style-cards。T57.1) なら、
 * アイコン付きのカードを格子に並べる。
 *
 * @var array    $attributes 属性 (list: shops | accounts)。
 * @var string   $content    内側の内容 (無い)。
 * @var WP_Block $block      ブロック。
 */

namespace DoujinProfile;

$list  = 'accounts' === ( $attributes['list'] ?? '' ) ? 'accounts' : 'shops';
$items = circle_links( $list );

if ( ! $items ) {
	$name = 'accounts' === $list ? 'お知らせ・活動情報' : '販売ページ';
	echo editor_notice( "「{$name}」が空です。マイページの「リンク集」で足すと、ここに並びます。" ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	return;
}
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'doujin-profile-links doujin-profile-links--' . $list ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php
	$is_cards = preg_match( '/(^|\s)is-style-cards(\s|$)/', (string) ( $attributes['className'] ?? '' ) );
	echo $is_cards ? render_link_cards( $items ) : render_link_buttons( $items, 'is-content-justification-center' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	?>
</div>
