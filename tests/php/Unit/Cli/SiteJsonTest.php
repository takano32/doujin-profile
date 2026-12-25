<?php

namespace DoujinProfile\Tests\Unit\Cli;

use DoujinProfile\Cli\SiteJson;
use DoujinProfile\Domain\ShopList;
use DoujinProfile\Tests\Stubs;
use PHPUnit\Framework\TestCase;

final class SiteJsonTest extends TestCase {

	public function test_ja_reads_strings_and_ja_keys(): void {
		$this->assertSame( '題名', SiteJson::ja( ' 題名 ' ) );
		$this->assertSame( '題名', SiteJson::ja( array( 'ja' => '題名', 'en' => 'Title' ) ) );
		$this->assertSame( '', SiteJson::ja( array( 'en' => 'Title' ) ) );
		$this->assertSame( '', SiteJson::ja( null ) );
		$this->assertSame( '', SiteJson::ja( 12 ) );
	}

	public function test_work_key_prefers_key_then_cover_id_then_title(): void {
		$slug = Stubs::slug();
		$this->assertSame( 'my-key', SiteJson::workKey( array( 'key' => 'My Key', 'cover' => array( 'product_id' => 'd_1' ) ), '題名', $slug ) );
		$this->assertSame( 'd_1', SiteJson::workKey( array( 'cover' => array( 'product_id' => 'd_1' ) ), '題名', $slug ) );
		$this->assertSame( '題名', SiteJson::workKey( array( 'cover' => 'https://x/a.jpg' ), '題名', $slug ) );
		$this->assertSame( '', SiteJson::workKey( array( 'key' => '' ), '', $slug ) );
	}

	public function test_statuses(): void {
		$this->assertSame( 'publish', SiteJson::importStatus( array( 'status' => 'publish' ) ) );
		$this->assertSame( 'draft', SiteJson::importStatus( array( 'status' => 'future' ) ) );
		$this->assertSame( 'draft', SiteJson::importStatus( array() ) );
		$this->assertSame( 'publish', SiteJson::exportStatus( 'future' ) );
		$this->assertSame( 'publish', SiteJson::exportStatus( 'publish' ) );
		$this->assertSame( 'draft', SiteJson::exportStatus( 'private' ) );
	}

	private const FANZA_LINK = 'https://al.fanza.co.jp/?lurl=https%3A%2F%2Fwww.dmm.co.jp%2Fdc%2Fdoujin%2F-%2Fdetail%2F%3D%2Fcid%3Dd_801879%2F&af_id=ftsf-005&ch=toolbar&ch_id=link';

	public function test_circle_pages_new_and_old_names(): void {
		$this->assertNull( SiteJson::circlePages( array() ), '書かれていなければ、いまの値を変えない' );
		$this->assertSame( array( array( 'label' => 'メロブ', 'shop' => 'melonbooks', 'url' => 'https://m/' ) ), SiteJson::circlePages( array( 'circle_pages' => array( array( 'shop' => 'melonbooks', 'url' => 'https://m/', 'label' => array( 'ja' => 'メロブ', 'en' => 'M' ) ), 'broken' ) ) ) );
		$old = SiteJson::circlePages( array( 'shops' => array( array( 'service' => 'dlsite', 'url' => 'https://dlaf.jp/maniax/dlaf/=/aid/ftsf2/url/https%3A%2F%2Fwww.dlsite.com%2Fmaniax%2Fcircle%2Fprofile%2F%3D%2Fmaker_id%2FRG25306.html', 'sponsored' => true ), array( 'service' => 'melonbooks', 'url' => 'https://m/' ) ) ) );
		$this->assertSame( array( 'shop' => 'dlsite', 'circle_id' => 'RG25306' ), $old[0], '古い形の URL から、サークル ID を取り出す' );
		$this->assertSame( array( 'melonbooks', 'https://m/' ), array( $old[1]['shop'], $old[1]['url'] ) );
	}

	public function test_social_accounts_new_and_old_names(): void {
		$rows = array( array( 'service' => 'x', 'url' => 'https://x.com/a' ) );
		$this->assertSame( SiteJson::socialAccounts( array( 'social_accounts' => $rows ) ), SiteJson::socialAccounts( array( 'accounts' => $rows ) ) );
		$this->assertNull( SiteJson::socialAccounts( array( 'shops' => array() ) ) );
	}

	public function test_shops_new_form(): void {
		$this->assertNull( SiteJson::shops( array( 'title' => 'x' ), new ShopList() ), '書かれていなければ、いまの値を変えない' );
		$rows = SiteJson::shops( array( 'release_at' => '2020-01-01', 'shops' => array( array( 'shop' => 'dlsite', 'product_id' => 'RJ01726121', 'release_at' => '2026-12-24' ), array( 'shop' => 'booth', 'url' => 'https://b/', 'label' => array( 'ja' => '紙' ) ) ) ), new ShopList() );
		$this->assertSame( array( '2026-12-24', '紙' ), array( $rows[0]['release_at'], $rows[1]['label'] ) );
	}

	public function test_shops_old_form(): void {
		$rows = SiteJson::shops(
			array(
				'release_at' => '2026-08-13T00:00:00+09:00',
				'links'      => array(
					array( 'service' => 'fanza', 'url' => self::FANZA_LINK, 'label' => 'FANZA で予告', 'sponsored' => true ),
					array( 'service' => 'dlsite', 'url' => 'https://dlaf.jp/maniax/dlaf/=/t/m/link/work/aid/ftsf2/id/RJ01686832.html', 'sponsored' => true ),
					array( 'service' => 'melonbooks', 'url' => 'https://m/1' ),
				),
			),
			new ShopList()
		);
		$this->assertSame( array( 'shop' => 'fanza', 'product_id' => 'd_801879', 'release_at' => '2026-08-13T00:00:00+09:00' ), $rows[0], '商品 ID が取れたら URL も手書きの文言も引き継がない' );
		$this->assertSame( array( 'shop' => 'dlsite', 'product_id' => 'RJ01686832' ), $rows[1] );
		$this->assertSame( array( 'melonbooks', 'https://m/1' ), array( $rows[2]['shop'], $rows[2]['url'] ) );
	}

	public function test_a_date_alone_never_replaces_existing_shops(): void {
		$old = array( 'release_at' => '2099-12-31' );
		$this->assertSame( array( array( 'shop' => 'other', 'release_at' => '2099-12-31' ) ), SiteJson::shops( $old, new ShopList() ) );
		$this->assertNull( SiteJson::shops( $old, ShopList::fromArray( array( array( 'shop' => 'fanza', 'product_id' => 'd_1' ) ) ) ) );
		$this->assertNull( SiteJson::shops( array( 'release_at' => '' ), new ShopList() ) );
	}

	public function test_importing_again_keeps_the_release_date_of_each_shop(): void {
		$current = ShopList::fromArray( array( array( 'shop' => 'fanza', 'product_id' => 'd_1', 'release_at' => '2026-05-29' ), array( 'shop' => 'dlsite', 'product_id' => 'RJ01634826', 'release_at' => '2026-05-30', 'release_at_auto' => true ), array( 'shop' => 'booth', 'url' => 'https://b/', 'status_without_date' => 'released' ) ) );
		$rows    = SiteJson::shops( array( 'shops' => array( array( 'shop' => 'fanza', 'product_id' => 'd_1', 'release_at' => '2026-05-28' ), array( 'shop' => 'dlsite', 'product_id' => 'rj01634826' ), array( 'shop' => 'booth', 'url' => 'https://b/' ), array( 'shop' => 'dlsite', 'product_id' => 'RJ00000001' ) ) ), $current );
		$again   = ShopList::fromArray( $rows )->toArray();
		$this->assertSame( array( '2026-05-28T00:00:00+09:00', '2026-05-30T00:00:00+09:00', '', '' ), array_column( $again, 'release_at' ) );
		$this->assertSame( array( false, true, false, false ), array_column( $again, 'release_at_auto' ) );
		$this->assertSame( array( '', '', 'released', '' ), array_column( $again, 'status_without_date' ) );
	}

	public function test_to_json_writes_only_what_is_set_and_reads_back(): void {
		$list = ShopList::fromArray( array( array( 'shop' => 'dlsite', 'product_id' => 'RJ01726121', 'release_at' => '2026-12-24', 'release_at_auto' => true ), array( 'shop' => 'booth', 'url' => 'https://b/', 'label' => '紙', 'sponsored' => true, 'status_without_date' => 'released' ) ) );
		$json = SiteJson::toJson( $list->toArray() );
		$this->assertSame(
			array(
				array( 'shop' => 'dlsite', 'product_id' => 'RJ01726121', 'release_at' => '2026-12-24T00:00:00+09:00', 'release_at_auto' => true ),
				array( 'shop' => 'booth', 'status_without_date' => 'released', 'url' => 'https://b/', 'label' => array( 'ja' => '紙' ), 'sponsored' => true ),
			),
			$json
		);
		$this->assertSame( $list->toArray(), ShopList::fromArray( SiteJson::shops( array( 'shops' => $json ), new ShopList() ) )->toArray() );
	}

	public function test_image_kind(): void {
		$this->assertSame( SiteJson::IMAGE_PRODUCT, SiteJson::imageKind( array( 'shop' => 'fanza', 'product_id' => 'd_1' ) ) );
		$this->assertSame( SiteJson::IMAGE_PRODUCT, SiteJson::imageKind( array( 'service' => 'fanza', 'id' => 'd_1' ) ), '古い名前' );
		$this->assertSame( SiteJson::IMAGE_URL, SiteJson::imageKind( ' https://x/a.jpg ' ) );
		$this->assertSame( SiteJson::IMAGE_PATH, SiteJson::imageKind( 'samples/01.jpg' ) );
		$this->assertSame( SiteJson::IMAGE_PATH, SiteJson::imageKind( 'http://insecure/a.jpg' ) ); // http は URL とみなさず道筋として扱われ、読めないファイルになる
		$this->assertSame( SiteJson::IMAGE_INVALID, SiteJson::imageKind( '  ' ) );
		$this->assertSame( SiteJson::IMAGE_INVALID, SiteJson::imageKind( array( 'service' => 'fanza' ) ) );
		$this->assertSame( SiteJson::IMAGE_INVALID, SiteJson::imageKind( null ) );
	}

	public function test_resolve_path(): void {
		$this->assertSame( '/abs/a.jpg', SiteJson::resolvePath( '/abs/a.jpg', '/images' ) );
		$this->assertSame( '/images/samples/a.jpg', SiteJson::resolvePath( 'samples/a.jpg', '/images' ) );
	}

	public function test_describe(): void {
		$this->assertSame( '商品 ID d_1', SiteJson::describe( array( 'product_id' => 'd_1' ) ) );
		$this->assertSame( '(形が違う)', SiteJson::describe( array( 'x' => 1 ) ) );
		$this->assertSame( 'a.jpg', SiteJson::describe( 'a.jpg' ) );
		$this->assertSame( '(形が違う)', SiteJson::describe( 5 ) );
	}

	public function test_describe_samples(): void {
		$this->assertSame( '  サンプル: 0 件', SiteJson::describeSamples( array() ) );
		$this->assertSame( '  サンプル: 1 件 (a.jpg)', SiteJson::describeSamples( array( 'a.jpg' ) ) );
		$this->assertSame( '  サンプル: 3 件 (a.jpg … c.jpg)', SiteJson::describeSamples( array( 'a.jpg', 'b.jpg', 'c.jpg' ) ) );
	}
}
