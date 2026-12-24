<?php
/**
 * 「さらに作品を見る」の描画 (T31.4)。
 *
 * コアの「次のページ」ブロック (core/query-pagination-next) と同じ標準の API だけで、クエリーループの
 * 次のページの URL を求めてリンクにする。view.js がそのページを取り、投稿テンプレートの中身を下へ継ぎ足す。
 * JS が無ければ普通のリンクとして次のページへ移る。本体・テーマには手を入れない。
 *
 * 入れ物の div は、次のページが無くても出す (継ぎ足したあと、view.js が返ってきた HTML の中で同じクエリーを探す目印)。
 *
 * @var array    $attributes 属性 (label: ボタンの文言)。
 * @var string   $content    内側の内容 (無い)。
 * @var WP_Block $block      ブロック (context に queryId・query)。
 */

namespace DoujinProfile;

use WP_Query;

if ( ! isset( $block->context['queryId'] ) ) {
	echo editor_notice( '「さらに作品を見る」は、クエリーループの中 (投稿テンプレートの後) に置いてください。' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	return;
}

$label    = isset( $attributes['label'] ) && '' !== trim( (string) $attributes['label'] ) ? (string) $attributes['label'] : 'さらに作品を見る';
$query_id = (int) $block->context['queryId'];
$page_key = 'query-' . $query_id . '-page';
$page     = empty( $_GET[ $page_key ] ) ? 1 : max( 1, (int) $_GET[ $page_key ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$next_url = '';

if ( ! empty( $block->context['query']['inherit'] ) ) {
	// メインのクエリー (投稿ページやアーカイブ) に乗っているとき。
	global $wp_query;
	$max_page = $wp_query instanceof WP_Query ? (int) $wp_query->max_num_pages : 0;
	if ( $max_page > max( 1, (int) get_query_var( 'paged' ) ) ) {
		$next_url = (string) next_posts( $max_page, false );
	}
} else {
	$max_page = isset( $block->context['query']['pages'] ) ? (int) $block->context['query']['pages'] : 0;
	if ( ! $max_page || $max_page > $page ) {
		$query = new WP_Query( build_query_vars_from_query_block( $block, $page ) );
		if ( (int) $query->max_num_pages > $page ) {
			$next_url = add_query_arg( $page_key, $page + 1 );
		}
		wp_reset_postdata();
	}
}
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'wp-block-buttons is-layout-flex is-content-justification-center doujin-profile-more-works', 'data-query-id' => $query_id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php if ( '' !== $next_url ) : ?>
		<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url( $next_url ); ?>" data-doujin-profile-more-works><?php echo esc_html( $label ); ?></a></div>
	<?php endif; ?>
</div>
