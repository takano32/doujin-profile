<?php

namespace DoujinProfile\Tests\Unit\Import;

use DateTimeZone;
use DoujinProfile\Import\Fanza;
use DoujinProfile\Tests\Stubs;
use PHPUnit\Framework\TestCase;

final class FanzaTest extends TestCase {

	private function source( string $html ): array {
		return Fanza::source( 'd_737824', $html, Stubs::text(), new DateTimeZone( 'Asia/Tokyo' ) );
	}

	public function test_reads_title_artist_and_release_from_the_page(): void {
		$source = $this->source( (string) file_get_contents( dirname( __DIR__, 3 ) . '/integration/fixtures/fanza-page.html' ) );
		$this->assertSame( '人生改変 & 薔薇色の日々', $source['title'] );
		$this->assertSame( array( '作画の人' ), $source['artists'], 'シナリオの人は作画担当ではない' );
		$this->assertSame( '2026-03-26T00:00:00+09:00', $source['release_at'] );
	}

	public function test_images_come_from_the_product_id_even_without_the_page(): void {
		foreach ( array( '', '<html><head><meta property="og:title" content=""></head><dt>配信開始日</dt><dd>近日</dd></html>' ) as $html ) {
			$source = $this->source( $html );
			$this->assertSame( 'https://doujin-assets.dmm.co.jp/digital/comic/d_737824/d_737824pl.jpg', $source['image_url'] );
			$this->assertNull( $source['samples'] );
			$this->assertSame( 'https://doujin-assets.dmm.co.jp/digital/comic/d_737824/d_737824jp-012.jpg', sprintf( $source['sample_format'], 12 ) );
			$this->assertSame( array( '', array(), '' ), array( $source['title'], $source['artists'], $source['release_at'] ) );
		}
	}
}
