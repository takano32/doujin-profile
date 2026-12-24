<?php
/**
 * 前の版のメタへの一方向の書き出し (docs/shops-design.md §5)。**戻せる期間だけの仮のもの**。
 *
 * 前の版の本体は doujin_release_at (作品に 1 つの発売日時) と doujin_shop_links (URL の一覧) を読む。
 * 販売先 (doujin_shops) が保存されるたびに、同じ内容を古い形で書いておくので、本体を前の版に戻しても
 * リンクと並びがそのまま出る。新しい版はこの 2 つを読まない。
 * T58 の公開が落ち着いたら、このファイルと 2 つのメタを消す。
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use DoujinProfile\Shops\Release;
use DoujinProfile\Shops\Shop;

/**
 * 販売先を古い形で書く。
 *
 * @param int    $meta_id  メタ ID。
 * @param int    $post_id  投稿 ID。
 * @param string $meta_key メタのキー。
 */
function doujin_profile_write_legacy_meta( $meta_id, $post_id, $meta_key ) {
	if ( 'doujin_shops' !== $meta_key ) {
		return;
	}

	$shops  = doujin_profile_shops( $post_id );
	$ids    = doujin_profile_affiliate_ids();
	$states = Release::states( $shops, time(), wp_timezone() );
	$links  = array();
	foreach ( $shops as $i => $entry ) {
		$link = Shop::of( $entry['service'] )->links( $entry, $ids[ $entry['service'] ] ?? '' );
		if ( $link ) {
			$link    = $link[ $states[ $i ]['upcoming'] ? 'before' : 'after' ];
			$links[] = array(
				'service'   => $entry['service'],
				'url'       => $link['url'],
				'label'     => $entry['label'],
				'sponsored' => $link['sponsored'],
			);
		}
	}
	$at = Release::sortTime( $shops, wp_timezone() );

	update_post_meta( $post_id, 'doujin_shop_links', wp_slash( $links ) );
	update_post_meta( $post_id, 'doujin_release_at', null === $at ? '' : wp_date( 'Y-m-d\TH:i:sP', $at ) );
}
add_action( 'added_post_meta', 'doujin_profile_write_legacy_meta', 20, 3 );
add_action( 'updated_post_meta', 'doujin_profile_write_legacy_meta', 20, 3 );
