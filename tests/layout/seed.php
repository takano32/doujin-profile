<?php
/**
 * レイアウトの試験の見本を入れる (tests/remote/layout.sh が、使い捨ての WordPress で wp eval-file する)。
 *
 * 作品の題・あらすじ・画像はどれも仮のもの。画像はファイルを持たず、名前と大きさだけを登録し、
 * 手元のブラウザ (tests/layout/run.mjs) が、名前を書いた板に差し替える。本物の作品は使わない。
 */

if ( 'dp.test' !== substr( (string) wp_parse_url( home_url(), PHP_URL_HOST ), -7 ) ) {
	WP_CLI::error( '試験の WordPress (dp.test) でだけ使えます。' );
}

foreach ( get_posts( array( 'post_type' => array( 'post', 'attachment' ), 'post_status' => 'any', 'posts_per_page' => -1 ) ) as $old ) {
	wp_delete_post( $old->ID, true );
}

$image = static function ( string $name, int $width, int $height ): int {
	$id = wp_insert_post( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image/png', 'post_title' => $name ) );
	update_post_meta( $id, '_wp_attached_file', "layout/{$name}.png" );
	update_post_meta( $id, '_wp_attachment_metadata', array( 'width' => $width, 'height' => $height, 'file' => "layout/{$name}.png", 'sizes' => array() ) );
	return $id;
};
$fanza  = static fn( string $release ): array => array( 'shop' => 'fanza', 'product_id' => 'd_1', 'release_at' => $release );
$dlsite = static fn( string $release ): array => array( 'shop' => 'dlsite', 'product_id' => 'RJ00000001', 'release_at' => $release );
$booth  = static fn( string $release ): array => array( 'shop' => 'booth', 'url' => 'https://example.booth.pm/items/1', 'release_at' => $release );

update_option( 'blogname', '見本のサークル' );
update_option( 'blogdescription', 'これはレイアウトを見るための仮の文です。サークルの紹介が 2 行くらいになるように、少し長めに書いてあります。' );
$icon = $image( 'icon', 512, 512 );
update_option( 'site_icon', $icon );
update_option( 'site_logo', $icon );
update_option( 'doujin_profile_affiliate_ids', array( 'fanza' => 'layout-1', 'dlsite' => 'layout-2' ) );
update_option( 'doujin_profile_circle_pages', array( array( 'shop' => 'fanza', 'circle_id' => '1' ), array( 'shop' => 'dlsite', 'circle_id' => 'RG00001' ), array( 'shop' => 'melonbooks', 'url' => 'https://example.com/' ) ) );
update_option( 'doujin_profile_social_accounts', array( array( 'service' => 'x', 'url' => 'https://x.com/example' ), array( 'service' => 'pixiv', 'url' => 'https://www.pixiv.net/users/1' ) ) );

$summary = 'これはあらすじの見本です。文字の並び方と行の長さを見るためのもので、意味はありません。だいたいこのくらいの長さの文が入ります。';
$works   = array( // 番号 => 題・サンプルのページ数・パッケージ画像があるか・販売先
	1 => array( '見本の作品 1: 販売先が 3 つで発売日が違う予告の、折り返すくらい長い題', 3, true, array( $fanza( '2099-12-23' ), $dlsite( '2099-12-24' ), $booth( '2099-12-24' ) ) ),
	2 => array( '見本の作品 2', 4, true, array( $fanza( '2026-06-01' ), $dlsite( '2026-06-01' ) ) ),
	3 => array( '見本の作品 3: サンプルが 1 ページ', 1, true, array( $fanza( '2026-05-01' ), $dlsite( '2026-05-02' ) ) ),
	4 => array( '見本の作品 4: サンプルが無い', 0, true, array( $dlsite( '2026-04-01' ) ) ),
	5 => array( '見本の作品 5: パッケージ画像が無い', 2, false, array( $fanza( '2026-03-01' ) ) ),
	6 => array( '見本の作品 6', 5, true, array( $fanza( '2026-02-01' ), $dlsite( '2026-02-01' ) ) ),
	7 => array( '見本の作品 7', 2, true, array( $fanza( '2026-01-01' ), $dlsite( '2026-01-01' ) ) ),
);
foreach ( $works as $n => list( $title, $page_count, $has_cover, $shops ) ) {
	$pages = array();
	for ( $i = 1; $i <= $page_count; $i++ ) {
		$pages[] = $image( "page-{$n}-{$i}", 1000, 1414 );
	}
	$id = wp_insert_post(
		array(
			'post_type'    => 'post',
			'post_status'  => 'publish',
			'post_title'   => $title,
			'post_name'    => "layout-{$n}",
			'post_excerpt' => $summary,
			'post_content' => '<!-- wp:doujin-profile/work-card /-->',
			'meta_input'   => array( 'doujin_profile_shops' => $shops, 'doujin_profile_sample_pages' => $pages ),
		)
	);
	if ( $has_cover ) {
		set_post_thumbnail( $id, $image( "cover-{$n}", 560, 420 ) );
	}
	wp_set_object_terms( $id, 0 === $n % 2 ? '見本の作家' : 'layout-artist', 'doujin_profile_artist' );
}
switch_theme( 'doujin-profile-tt5' );
WP_CLI::success( sprintf( '見本の作品 %d 件', count( $works ) ) );
