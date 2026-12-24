<?php
/**
 * 作品カードの描画 (spec §6.2、並びは T32.3.3.2)。
 *
 * パッケージ画像 → タイトル・作家 → 発売日の表記 (すべての販売先が同じ日のとき) → あらすじ (抜粋) →
 * 「シェア」→ 販売先を縦に (「予告」の印は販売先ごと)。データはすべて投稿から読む (属性は無い)。
 *
 * サンプルの入口は、一覧ではパッケージ画像の全体 (案内「サンプルを見る」を重ねる。仕様 v0.2.0 の 1)。
 * パッケージ画像をカードが出さないとき (作品のページ・画像が無い作品) は、ボタン「サンプルを見る」。
 *
 * 単体ページ (作品のページ) では、テーマのテンプレートがタイトルとパッケージ画像を出すので、カードはそれを重ねない。
 * サンプルビューアは <dialog> で、画像の一覧は JSON で持ち、view.js が開いたときに描く。最後のページでは、画像の下に販売先のボタンを出す (同 2)。
 *
 * @var array    $attributes ブロックの属性 (表示の指定だけ。いまは無い)。
 * @var string   $content    内側の内容 (無い)。
 * @var WP_Block $block      ブロック (context に postId)。
 */

namespace DoujinProfile;

use DoujinProfile\View\ShopListView;

$post_id = isset( $block->context['postId'] ) ? (int) $block->context['postId'] : (int) get_the_ID();
$work    = $post_id ? work( $post_id ) : null;

if ( ! $work ) {
	echo editor_notice( '作品カードは、作品 (投稿) の本文か、クエリーループの中に置いてください。' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	return;
}

$work_post = get_post( $post_id );
$in_single = is_singular() && (int) get_queried_object_id() === $post_id;
$permalink = get_permalink( $work_post );
$title     = get_the_title( $work_post );
$view      = ShopListView::of( $work->shops, circle()->affiliateIds, time() );
$pages     = viewer_pages( $work->sample );
$artists   = get_the_term_list( $post_id, ARTIST_TAXONOMY, '', '、' );
$excerpt   = has_excerpt( $work_post ) ? get_the_excerpt( $work_post ) : '';
$cover     = $in_single ? '' : get_the_post_thumbnail( $work_post, 'large' );
$linked    = $view->linked();

$wrapper = get_block_wrapper_attributes( array( 'class' => 'doujin-profile-work-card' ) );
?>
<article <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php if ( ! $in_single ) : ?>
		<?php if ( '' !== $cover ) : ?>
			<figure class="doujin-profile-work-card__cover">
				<?php if ( $pages ) : ?>
					<button type="button" class="doujin-profile-work-card__sample" data-doujin-profile-viewer="open" aria-haspopup="dialog" aria-label="<?php echo esc_attr( $title ); ?> のサンプルを見る"><?php echo $cover; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- コアが作る img ?><span class="doujin-profile-work-card__sample-label">サンプルを見る</span></button>
				<?php else : ?>
					<a href="<?php echo esc_url( $permalink ); ?>"><?php echo $cover; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- コアが作る img ?></a>
				<?php endif; ?>
			</figure>
		<?php endif; ?>
		<h2 class="doujin-profile-work-card__title"><a href="<?php echo esc_url( $permalink ); ?>"><?php echo esc_html( $title ); ?></a></h2>
	<?php endif; ?>

	<?php if ( is_string( $artists ) && '' !== $artists ) : ?>
		<p class="doujin-profile-work-card__artists">作家: <?php echo $artists; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- コアが作るリンク ?></p>
	<?php endif; ?>

	<?php echo render_release_date( $view->date ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

	<?php if ( '' !== $excerpt ) : ?>
		<div class="doujin-profile-work-card__summary"><?php echo wpautop( wp_kses_post( $excerpt ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
	<?php endif; ?>

	<div class="wp-block-buttons is-layout-flex doujin-profile-work-card__actions">
		<?php if ( $pages && '' === $cover ) : ?>
			<div class="wp-block-button is-style-outline"><button type="button" class="wp-block-button__link wp-element-button" data-doujin-profile-viewer="open" aria-haspopup="dialog">サンプルを見る</button></div>
		<?php endif; ?>
		<div class="wp-block-button is-style-outline"><button type="button" class="wp-block-button__link wp-element-button" data-doujin-profile-share data-url="<?php echo esc_url( $permalink ); ?>" data-title="<?php echo esc_attr( $title ); ?>">シェア</button></div>
	</div>

	<?php echo render_shops( $view ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

	<?php if ( $pages ) : ?>
		<dialog class="doujin-profile-viewer" aria-label="<?php echo esc_attr( $title ); ?> のサンプル">
			<script type="application/json" class="doujin-profile-viewer__pages"><?php echo wp_json_encode( $pages, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP ); ?></script>
			<?php // 全画面にできるのは dialog の中の箱 (dialog そのものは、ブラウザが断る)。 ?>
			<div class="doujin-profile-viewer__screen">
				<div class="doujin-profile-viewer__bar">
					<span class="doujin-profile-viewer__title"><?php echo esc_html( $title ); ?></span>
					<output class="doujin-profile-viewer__count" aria-live="polite"></output>
					<?php // 全画面の記号は文字 (⛶) だとスマホで崩れるので、WordPress 同梱の @wordpress/icons の fullscreen を素の SVG で。 ?>
					<button type="button" class="doujin-profile-viewer__button" data-doujin-profile-viewer="fullscreen" aria-label="全画面" title="全画面"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" focusable="false"><path d="M4.75 10V4.75H10M4.75 4.75L10 10M14 19.25H19.25V14M19.25 19.25L14 14" /></svg></button>
					<button type="button" class="doujin-profile-viewer__button" data-doujin-profile-viewer="close" aria-label="閉じる" title="閉じる (Esc)">×</button>
				</div>
				<div class="doujin-profile-viewer__stage" data-doujin-profile-viewer="stage"></div>
				<?php if ( $linked->rows ) : ?>
					<div class="doujin-profile-viewer__shops" hidden><?php echo render_shops( $linked ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
				<?php endif; ?>
				<div class="doujin-profile-viewer__nav">
					<button type="button" class="doujin-profile-viewer__button" data-doujin-profile-viewer="next" aria-label="次のページ" title="次のページ (←)">‹</button>
					<input type="range" class="doujin-profile-viewer__range" dir="rtl" min="1" max="<?php echo count( $pages ); ?>" value="1" step="1" data-doujin-profile-viewer="range" aria-label="ページを移動">
					<button type="button" class="doujin-profile-viewer__button" data-doujin-profile-viewer="prev" aria-label="前のページ" title="前のページ (→)">›</button>
				</div>
			</div>
		</dialog>
	<?php endif; ?>
</article>
