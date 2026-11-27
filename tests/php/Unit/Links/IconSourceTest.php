<?php

namespace DoujinProfile\Tests\Unit\Links;

use DoujinProfile\Links\IconSource;
use PHPUnit\Framework\TestCase;

final class IconSourceTest extends TestCase {

	public function test_key_is_service_for_known_homepages_and_host_for_others(): void {
		$this->assertSame( 'pixiv', IconSource::key( 'pixiv', 'https://www.pixiv.net/users/1' ) );
		$this->assertSame( 'other:example.com', IconSource::key( 'other', 'https://Example.com/a' ) );
		$this->assertSame( 'misskey:misskey.io', IconSource::key( 'misskey', 'https://misskey.io/@f' ) );
		$this->assertSame( '', IconSource::key( 'other', 'http://example.com/' ) );
	}

	public function test_homepage(): void {
		$this->assertSame( 'https://www.dlsite.com/maniax/', IconSource::homepage( 'dlsite', 'https://dlaf.jp/x' ) );
		$this->assertSame( 'https://example.com/', IconSource::homepage( 'other', 'https://example.com/a/b' ) );
		$this->assertSame( '', IconSource::homepage( 'other', 'javascript:alert(1)' ) );
	}

	public function test_candidates_prefer_apple_touch_icon_then_larger_icons_and_end_with_favicon(): void {
		$html = '<head>'
			. '<link rel="icon" href="/favicon.ico">'
			. '<link rel="icon" type="image/png" sizes="16x16" href="https://cdn.example.com/16.png">'
			. '<link href="https://cdn.example.com/32.png" rel="icon" sizes="32x32" type="image/png" />'
			. '<link rel="apple-touch-icon" sizes="180x180" href="https://cdn.example.com/apple.png?v=1&amp;x=2">'
			. '<link rel="icon" type="image/svg+xml" href="/icon.svg">'
			. '<link rel="mask-icon" href="/mask.svg">'
			. '<link rel="stylesheet" href="/a.css">'
			. '</head>';

		$this->assertSame(
			array(
				'https://cdn.example.com/apple.png?v=1&x=2',
				'https://cdn.example.com/32.png',
				'https://cdn.example.com/16.png',
				'https://example.com/favicon.ico',
			),
			IconSource::candidates( $html, 'https://example.com/top/' )
		);
	}

	public function test_candidates_resolve_relative_and_protocol_relative_urls(): void {
		$html = "<link rel='shortcut icon' href='img/fav.png'><link rel=apple-touch-icon-precomposed href=//s.example.net/t.png>";

		$this->assertSame(
			array( 'https://s.example.net/t.png', 'https://example.com/shop/img/fav.png', 'https://example.com/favicon.ico' ),
			IconSource::candidates( $html, 'https://example.com/shop/index.html' )
		);
	}

	public function test_candidates_without_html_fall_back_to_favicon(): void {
		$this->assertSame( array( 'https://skeb.jp/favicon.ico' ), IconSource::candidates( '', 'https://skeb.jp/' ) );
		$this->assertSame( array(), IconSource::candidates( '', '' ) );
	}

	public function test_resolve_rejects_non_https_and_data(): void {
		$this->assertSame( '', IconSource::resolve( 'http://example.com/a.png', 'https://example.com/' ) );
		$this->assertSame( '', IconSource::resolve( 'data:image/png;base64,AAAA', 'https://example.com/' ) );
		$this->assertSame( 'https://example.com/a.png', IconSource::resolve( '/a.png', 'https://example.com/b/' ) );
	}

	public function test_initial(): void {
		$this->assertSame( 'P', IconSource::initial( 'pixiv' ) );
		$this->assertSame( 'メ', IconSource::initial( 'メロンブックス' ) );
		$this->assertSame( '?', IconSource::initial( '  ' ) );
	}
}
