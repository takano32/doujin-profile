<?php

namespace DoujinProfile\Tests\Unit\Domain;

use DoujinProfile\Domain\Circle;
use DoujinProfile\Domain\CirclePage;
use DoujinProfile\Domain\Sample;
use DoujinProfile\Domain\SocialAccount;
use PHPUnit\Framework\TestCase;

final class CircleTest extends TestCase {

	public function test_affiliate_ids(): void {
		$this->assertSame( array( 'fanza' => 'ftsf-005', 'dlsite' => '' ), Circle::affiliateIds( array( 'fanza' => ' ftsf-005 ', 'dlsite' => 'a&b=c', 'booth' => 'x' ) ) );
		$this->assertSame( array( 'fanza' => '', 'dlsite' => '' ), Circle::affiliateIds( 'junk' ) );
	}

	public function test_circle_pages(): void {
		$problems = array();
		$pages    = Circle::circlePages(
			array(
				array( 'shop' => 'dlsite', 'circle_id' => 'rg25306', 'url' => 'https://x/', 'sponsored' => true ),
				array( 'shop' => 'melonbooks', 'url' => 'https://m/', 'label' => 'メロブ' ),
				array( 'shop' => 'fanza', 'circle_id' => 'abc' ),
				array( 'shop' => 'booth', 'url' => 'http://insecure/' ),
				array( 'shop' => 'fanza' ),
				'junk',
			),
			$problems
		);
		$this->assertSame(
			array(
				array( 'shop' => 'dlsite', 'circle_id' => 'RG25306', 'url' => '', 'label' => '', 'sponsored' => false ),
				array( 'shop' => 'melonbooks', 'circle_id' => '', 'url' => 'https://m/', 'label' => 'メロブ', 'sponsored' => false ),
			),
			array_map( static fn( CirclePage $page ): array => $page->toArray(), $pages )
		);
		$this->assertSame( array( 'FANZA のサークル ID「abc」の形が違うので除きました。', 'BOOTH のサークルページの URL「http://insecure/」は https:// で始まる URL ではないので除きました。' ), $problems );

		$ids = array( 'dlsite' => 'ftsf2' );
		$this->assertStringContainsString( 'dlaf.jp/maniax/dlaf/=/aid/ftsf2/', $pages[0]->link( $ids )->url, '作品と同じアフィリエイト ID の設定から作る' );
		$this->assertSame( array( 'DLsite', 'メロブ' ), array( $pages[0]->link( $ids )->text, $pages[1]->link( $ids )->text ) );
	}

	public function test_social_accounts(): void {
		$problems = array();
		$accounts = Circle::socialAccounts( array( array( 'service' => 'x', 'url' => 'https://x.com/a' ), array( 'service' => 'nope', 'url' => 'https://example.com/' ), array( 'service' => 'note', 'url' => 'http://insecure/' ), array( 'service' => 'pixiv' ) ), $problems );
		$this->assertSame( array( array( 'service' => 'x', 'url' => 'https://x.com/a', 'label' => '' ), array( 'service' => 'other', 'url' => 'https://example.com/', 'label' => '' ) ), array_map( static fn( SocialAccount $account ): array => $account->toArray(), $accounts ) );
		$this->assertSame( array( 'X', 'リンク' ), array( $accounts[0]->link()->text, $accounts[1]->link()->text ) );
		$this->assertCount( 1, $problems );
		$this->assertCount( 30, Circle::socialAccounts( array_fill( 0, 40, array( 'service' => 'x', 'url' => 'https://x.com/a' ) ) ) );
	}

	public function test_sample_has_pages_in_reading_order(): void {
		$this->assertSame( array( 3, 5, 4 ), Sample::fromArray( array( 3, '3', 0, 'x', 5, -1, '4' ) )->pages );
		$this->assertSame( array(), Sample::fromArray( 'junk' )->pages );
		$this->assertCount( 80, Sample::fromArray( range( 1, 100 ) )->pages );
	}
}
