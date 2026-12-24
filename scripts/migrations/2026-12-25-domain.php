<?php
/**
 * 前の版のデータ (古いキー) を、ドメインの設計どおりの新しいキーに写す (docs/domain.md §4)。1 度だけ使う。
 *
 *   wp eval-file 2026-12-25-domain.php <新しい版の本体のディレクトリ> [go] --url=https://ftsf.me
 *
 * **前の版が動いているうちに**実行する (新しい版に入れ替えた瞬間から正しく出るように)。既定は書かずに、何をするかと、
 * いまのリンクと新しく作るリンクの違いを出す。写すだけで、古いキーは消さない。もう新しい販売先が入っている作品には触らない。
 */

use DoujinProfile\Autoloader;
use DoujinProfile\Cli\SiteJson;
use DoujinProfile\Domain\Circle;
use DoujinProfile\Domain\ReleaseStatus;
use DoujinProfile\Domain\Sample;
use DoujinProfile\Domain\ShopList;

list( $dir ) = $args;
$go          = in_array( 'go', $args, true );
if ( defined( 'DoujinProfile\\SHOPS_META' ) ) {
	WP_CLI::error( '新しい版がもう動いています。前の版が動いているうちに実行してください。' );
}
Autoloader::register( rtrim( $dir, '/' ) . '/lib' );

// 販売サイトに書かれている発売日 (2026-12-25 に確認。FANZA の配信開始日、DLsite の販売日)。時刻はどちらも日本時間の 0 時。
$official = array(
	'd_825320'   => '2026-12-24',
	'RJ01726121' => '2026-12-24',
	'd_857936'   => '2026-11-29',
	'RJ01777897' => '2026-11-30',
	'd_801879'   => '2026-08-13',
	'RJ01686832' => '2026-08-13',
	'd_793991'   => '2026-07-20',
	'RJ01674112' => '2026-07-20',
	'd_771085'   => '2026-05-29',
	'RJ01634826' => '2026-05-30',
	'd_755080'   => '2026-04-29',
	'RJ01607436' => '2026-04-29',
	'd_737824'   => '2026-03-26',
	'RJ01574837' => '2026-03-26',
);

$say     = static fn( string $text ) => WP_CLI::log( $text );
$compare = static function ( string $what, string $old, string $new ) use ( $say ): void {
	$say( $old === $new ? "  = {$what}: 同じ" : "  ! {$what}: 変わる\n      前   {$old}\n      新   {$new}" );
};
$write   = static function ( callable $save ) use ( $go ): void {
	if ( $go ) {
		$save();
	}
};
$say( ( $go ? '== 書き込みます: ' : '== 試し運転 (何も書きません): ' ) . home_url( '/' ) );

// サークル: アフィリエイト ID は、いまのリンクの URL に入っているものを使う。
$links = get_option( 'doujin_profile_links', array() ) + array( 'shops' => array(), 'accounts' => array() );
$posts = get_posts( array( 'post_type' => 'post', 'post_status' => array( 'publish', 'future', 'draft', 'pending', 'private' ), 'posts_per_page' => -1 ) );
$found = array( 'fanza' => array(), 'dlsite' => array() );
$urls  = array_column( $links['shops'], 'url' );
foreach ( $posts as $post ) {
	$urls = array_merge( $urls, array_column( (array) get_post_meta( $post->ID, 'doujin_shop_links', true ), 'url' ) );
}
foreach ( $urls as $url ) {
	foreach ( array( 'fanza' => '/[?&]af_id=([A-Za-z0-9_-]+)/', 'dlsite' => '~//dlaf\.jp/.*/aid/([A-Za-z0-9_-]+)~' ) as $shop => $pattern ) {
		if ( preg_match( $pattern, $url, $m ) ) {
			$found[ $shop ][ $m[1] ] = true;
		}
	}
}
foreach ( $found as $shop => $ids ) {
	if ( count( $ids ) > 1 ) {
		WP_CLI::error( "{$shop} のアフィリエイト ID が 2 つ以上あります: " . implode( ', ', array_keys( $ids ) ) );
	}
}
$affiliate_ids = Circle::affiliateIds( array_map( static fn( array $ids ): string => (string) array_key_first( $ids ), $found ) );
$problems      = array();
$circle        = new Circle(
	name: '',
	lead: '',
	icon: 0,
	affiliateIds: $affiliate_ids,
	circlePages: Circle::circlePages( array_map( SiteJson::circlePageFromLink( ... ), $links['shops'] ), $problems ),
	socialAccounts: Circle::socialAccounts( $links['accounts'], $problems ),
);
$say( 'アフィリエイト ID: ' . wp_json_encode( $affiliate_ids ) );
foreach ( $circle->circlePages as $i => $page ) {
	$compare( "販売ページ {$page->definition->name}", $links['shops'][ $i ]['url'], $page->link( $affiliate_ids )->url );
}
foreach ( $circle->socialAccounts as $i => $account ) {
	$compare( "ソーシャルアカウント {$account->service}", $links['accounts'][ $i ]['url'], $account->link()->url );
}
if ( count( $circle->circlePages ) !== count( $links['shops'] ) || count( $circle->socialAccounts ) !== count( $links['accounts'] ) || $problems ) {
	WP_CLI::error( '写せないリンクがあります: ' . implode( ' / ', $problems ) );
}

if ( $circle->circlePages || $circle->socialAccounts || array_filter( $affiliate_ids ) ) {
	$write(
		static function () use ( $circle ): void {
			update_option( 'doujin_profile_affiliate_ids', $circle->affiliateIds );
			update_option( 'doujin_profile_circle_pages', array_map( static fn( $page ): array => $page->toArray(), $circle->circlePages ) );
			update_option( 'doujin_profile_social_accounts', array_map( static fn( $account ): array => $account->toArray(), $circle->socialAccounts ) );
		}
	);
}

// 作品。
foreach ( $posts as $post ) {
	$say( "\n作品 {$post->ID}「{$post->post_title}」 ({$post->post_status})" );
	if ( get_post_meta( $post->ID, 'doujin_profile_shops', true ) ) {
		$say( '  もう新しい販売先が入っているので、触りません。' );
		continue;
	}
	$old_links = array_values( array_filter( (array) get_post_meta( $post->ID, 'doujin_shop_links', true ), 'is_array' ) );
	$old_date  = (string) get_post_meta( $post->ID, 'doujin_release_at', true );
	$rows      = array();
	foreach ( $old_links as $link ) {
		$row  = SiteJson::shopFromLink( $link );
		$date = $official[ $row['product_id'] ?? '' ] ?? '';
		$rows[] = '' !== $date ? $row + array( 'release_at' => "{$date}T00:00:00+09:00", 'release_at_auto' => true ) : $row + array( 'release_at' => $old_date );
	}
	$shops  = ShopList::fromArray( $rows );
	$sample = Sample::fromArray( get_post_meta( $post->ID, 'doujin_sample_ids', true ) );
	if ( $shops->problems || count( $shops ) !== count( $old_links ) ) {
		WP_CLI::error( "作品 {$post->ID}: 写せない販売先があります: " . implode( ' / ', $shops->problems ) );
	}
	$statuses = $shops->statuses( time() );
	foreach ( $shops as $i => $shop ) {
		$compare( sprintf( '%s %s (%s、%s)', $shop->definition->name, $shop->productId, $shop->releaseAt?->format( 'Y-m-d H:i' ) ?? '日時なし', ReleaseStatus::Upcoming === $statuses[ $i ] ? '予告中' : '発売済み' ), $old_links[ $i ]['url'], $shop->link( $affiliate_ids, $statuses[ $i ] )->url );
	}
	$say( sprintf( '  発売日時 %s → %s / サンプル %d ページ', '' !== $old_date ? $old_date : 'なし', $shops->firstReleaseAt()?->format( 'Y-m-d\TH:i:sP' ) ?? 'なし', count( $sample->pages ) ) );
	$write(
		static function () use ( $post, $shops, $sample ): void {
			update_post_meta( $post->ID, 'doujin_profile_shops', wp_slash( $shops->toArray() ) );
			update_post_meta( $post->ID, 'doujin_profile_sample_pages', $sample->pages );
		}
	);
}
$say( '' );
WP_CLI::success( sprintf( '%s作品 %d 件', $go ? '写しました: ' : '試し運転: ', count( $posts ) ) );
