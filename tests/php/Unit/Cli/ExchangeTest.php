<?php

namespace DoujinProfile\Tests\Unit\Cli;

use DoujinProfile\Cli\Exchange;
use DoujinProfile\Tests\Stubs;
use PHPUnit\Framework\TestCase;

final class ExchangeTest extends TestCase {

	public function test_ja_reads_strings_and_ja_keys(): void {
		$this->assertSame( '題名', Exchange::ja( ' 題名 ' ) );
		$this->assertSame( '題名', Exchange::ja( array( 'ja' => '題名', 'en' => 'Title' ) ) );
		$this->assertSame( '', Exchange::ja( array( 'en' => 'Title' ) ) );
		$this->assertSame( '', Exchange::ja( null ) );
		$this->assertSame( '', Exchange::ja( 12 ) );
	}

	public function test_work_key_prefers_key_then_cover_id_then_title(): void {
		$slug = Stubs::slug();
		$this->assertSame( 'my-key', Exchange::workKey( array( 'key' => 'My Key', 'cover' => array( 'id' => 'd_1' ) ), '題名', $slug ) );
		$this->assertSame( 'd_1', Exchange::workKey( array( 'cover' => array( 'id' => 'd_1' ) ), '題名', $slug ) );
		$this->assertSame( '題名', Exchange::workKey( array( 'cover' => 'https://x/a.jpg' ), '題名', $slug ) );
		$this->assertSame( '', Exchange::workKey( array( 'key' => '' ), '', $slug ) );
	}

	public function test_statuses(): void {
		$this->assertSame( 'publish', Exchange::importStatus( array( 'status' => 'publish' ) ) );
		$this->assertSame( 'draft', Exchange::importStatus( array( 'status' => 'future' ) ) );
		$this->assertSame( 'draft', Exchange::importStatus( array() ) );
		$this->assertSame( 'publish', Exchange::exportStatus( 'future' ) );
		$this->assertSame( 'publish', Exchange::exportStatus( 'publish' ) );
		$this->assertSame( 'draft', Exchange::exportStatus( 'private' ) );
	}

	public function test_links_from_json_flattens_labels_and_skips_non_arrays(): void {
		$links = Exchange::linksFromJson(
			array(
				array( 'service' => 'fanza', 'url' => 'https://a/', 'label' => array( 'ja' => '日本語', 'en' => 'English' ) ),
				array( 'service' => 'x', 'url' => 'https://b/' ),
				'broken',
			)
		);
		$this->assertCount( 2, $links );
		$this->assertSame( '日本語', $links[0]['label'] );
		$this->assertSame( '', $links[1]['label'] );
		$this->assertSame( array(), Exchange::linksFromJson( 'nope' ) );
	}

	public function test_links_to_json_round_trip(): void {
		$json = Exchange::linksToJson(
			array(
				array( 'service' => 'fanza', 'url' => 'https://a/', 'label' => '日本語', 'sponsored' => true ),
				array( 'service' => 'x', 'url' => 'https://b/', 'label' => '', 'sponsored' => false ),
			)
		);
		$this->assertSame(
			array(
				array( 'service' => 'fanza', 'url' => 'https://a/', 'label' => array( 'ja' => '日本語' ), 'sponsored' => true ),
				array( 'service' => 'x', 'url' => 'https://b/' ),
			),
			$json
		);
	}

	public function test_shops_from_json_new_form(): void {
		$this->assertNull( Exchange::shopsFromJson( array( 'title' => 'x' ) ), '書かれていなければ、いまの値を変えない' );
		$shops = Exchange::shopsFromJson( array( 'release_at' => '2020-01-01', 'shops' => array( array( 'service' => 'dlsite', 'id' => 'RJ01726121', 'release_at' => '2026-12-24T00:00:00+09:00' ), array( 'service' => 'booth', 'url' => 'https://b/', 'label' => array( 'ja' => '紙' ) ) ) ) );
		$this->assertCount( 2, $shops );
		$this->assertSame( 'RJ01726121', $shops[0]['product_id'] );
		$this->assertSame( '2026-12-24T00:00:00+09:00', $shops[0]['release_at'] );
		$this->assertSame( '紙', $shops[1]['label'] );
	}

	public function test_shops_from_json_old_form(): void {
		$shops = Exchange::shopsFromJson(
			array(
				'release_at' => '2026-08-13T00:00:00+09:00',
				'links'      => array(
					array( 'service' => 'fanza', 'url' => 'https://al.fanza.co.jp/?lurl=https%3A%2F%2Fwww.dmm.co.jp%2Fdc%2Fdoujin%2F-%2Fdetail%2F%3D%2Fcid%3Dd_801879%2F&af_id=ftsf-005&ch=toolbar&ch_id=link', 'label' => 'FANZA で予告', 'sponsored' => true ),
					array( 'service' => 'dlsite', 'url' => 'https://dlaf.jp/maniax/dlaf/=/t/m/link/work/aid/ftsf2/id/RJ01686832.html', 'sponsored' => true ),
					array( 'service' => 'melonbooks', 'url' => 'https://www.melonbooks.co.jp/detail/1' ),
				),
			)
		);
		$this->assertSame( array( 'service' => 'fanza', 'product_id' => 'd_801879', 'release_at' => '2026-08-13T00:00:00+09:00' ), $shops[0], '商品 ID が取れたら URL も手書きの文言も引き継がない' );
		$this->assertSame( array( 'service' => 'dlsite', 'product_id' => 'RJ01686832' ), $shops[1], '空の店は先頭と同じ日時とみなされる' );
		$this->assertSame( 'https://www.melonbooks.co.jp/detail/1', $shops[2]['url'] );

		$this->assertSame( array( array( 'service' => 'other', 'release_at' => '2099-12-31' ) ), Exchange::shopsFromJson( array( 'release_at' => '2099-12-31' ) ) );
		$this->assertSame( array(), Exchange::shopsFromJson( array( 'links' => array() ) ) );
	}

	private function shop( array $set ): array {
		return $set + array( 'service' => 'dlsite', 'product_id' => '', 'release_at' => '', 'state' => '', 'url' => '', 'label' => '', 'sponsored' => false );
	}

	public function test_keep_dates_does_not_lose_dates_when_an_old_json_is_imported_again(): void {
		$current = array( $this->shop( array( 'service' => 'fanza', 'product_id' => 'd_1', 'release_at' => '2026-05-29T00:00:00+09:00' ) ), $this->shop( array( 'product_id' => 'RJ01634826', 'release_at' => '2026-05-30T00:00:00+09:00' ) ), $this->shop( array( 'product_id' => 'RJ00000009', 'state' => 'released' ) ) );
		$json    = array( $this->shop( array( 'service' => 'fanza', 'product_id' => 'd_1', 'release_at' => '2026-05-28T00:00:00+09:00' ) ), $this->shop( array( 'product_id' => 'RJ01634826' ) ), $this->shop( array( 'product_id' => 'RJ00000001' ) ) );
		$kept    = Exchange::keepDates( $json, $current );
		$this->assertSame( array( '2026-05-28T00:00:00+09:00', '2026-05-30T00:00:00+09:00', '' ), array_column( $kept, 'release_at' ) );
		$this->assertSame( array( '', '', '' ), array_column( $kept, 'state' ) );
	}

	public function test_shops_to_json_writes_only_what_is_set(): void {
		$this->assertSame(
			array(
				array( 'service' => 'dlsite', 'id' => 'RJ01726121', 'release_at' => '2026-12-24T00:00:00+09:00' ),
				array( 'service' => 'booth', 'state' => 'released', 'url' => 'https://b/', 'label' => array( 'ja' => '紙' ), 'sponsored' => true ),
			),
			Exchange::shopsToJson( array( $this->shop( array( 'product_id' => 'RJ01726121', 'release_at' => '2026-12-24T00:00:00+09:00' ) ), $this->shop( array( 'service' => 'booth', 'state' => 'released', 'url' => 'https://b/', 'label' => '紙', 'sponsored' => true ) ) ) )
		);
	}

	public function test_image_kind(): void {
		$this->assertSame( Exchange::IMAGE_PRODUCT, Exchange::imageKind( array( 'service' => 'fanza', 'id' => 'd_1' ) ) );
		$this->assertSame( Exchange::IMAGE_URL, Exchange::imageKind( ' https://x/a.jpg ' ) );
		$this->assertSame( Exchange::IMAGE_PATH, Exchange::imageKind( 'samples/01.jpg' ) );
		$this->assertSame( Exchange::IMAGE_PATH, Exchange::imageKind( 'http://insecure/a.jpg' ) ); // http は URL とみなさず道筋として扱われ、読めないファイルになる
		$this->assertSame( Exchange::IMAGE_BAD, Exchange::imageKind( '  ' ) );
		$this->assertSame( Exchange::IMAGE_BAD, Exchange::imageKind( array( 'service' => 'fanza' ) ) );
		$this->assertSame( Exchange::IMAGE_BAD, Exchange::imageKind( null ) );
	}

	public function test_resolve_path(): void {
		$this->assertSame( '/abs/a.jpg', Exchange::resolvePath( '/abs/a.jpg', '/images' ) );
		$this->assertSame( '/images/samples/a.jpg', Exchange::resolvePath( 'samples/a.jpg', '/images' ) );
	}

	public function test_describe(): void {
		$this->assertSame( '作品番号 d_1', Exchange::describe( array( 'id' => 'd_1' ) ) );
		$this->assertSame( '(形が違う)', Exchange::describe( array( 'x' => 1 ) ) );
		$this->assertSame( 'a.jpg', Exchange::describe( 'a.jpg' ) );
		$this->assertSame( '(形が違う)', Exchange::describe( 5 ) );
	}

	public function test_describe_samples(): void {
		$this->assertSame( '  サンプル: 0 件', Exchange::describeSamples( array() ) );
		$this->assertSame( '  サンプル: 1 件 (a.jpg)', Exchange::describeSamples( array( 'a.jpg' ) ) );
		$this->assertSame( '  サンプル: 3 件 (a.jpg … c.jpg)', Exchange::describeSamples( array( 'a.jpg', 'b.jpg', 'c.jpg' ) ) );
	}
}
