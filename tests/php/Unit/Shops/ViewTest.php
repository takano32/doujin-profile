<?php

namespace DoujinProfile\Tests\Unit\Shops;

use DateTimeImmutable;
use DateTimeZone;
use DoujinProfile\Shops\View;
use PHPUnit\Framework\TestCase;

final class ViewTest extends TestCase {

	private function entry( string $service, string $id, string $at = '', string $state = '' ): array {
		return array( 'service' => $service, 'product_id' => $id, 'release_at' => $at, 'state' => $state, 'url' => '', 'label' => '', 'sponsored' => false );
	}

	private function view( array $entries, string $now, string $label = '' ): array {
		$tz = new DateTimeZone( 'Asia/Tokyo' );

		return View::build( $entries, array( 'fanza' => 'ftsf-005', 'dlsite' => 'ftsf2' ), $label, strtotime( $now ), $tz, static fn( $at ) => ( new DateTimeImmutable( '@' . $at ) )->setTimezone( $tz )->format( 'Y年n月j日' ) );
	}

	public function test_same_day_is_shown_once_and_both_shops_are_upcoming(): void {
		$view = $this->view( array( $this->entry( 'fanza', 'd_1' ), $this->entry( 'dlsite', 'RJ01726121', '2026-12-24T00:00:00+09:00' ) ), '2026-12-23T12:00:00+09:00' );
		$at   = strtotime( '2026-12-24T00:00:00+09:00' );
		$this->assertSame( array( 'text' => '発売予定日: 2026年12月24日', 'later' => array( 'at' => $at, 'date' => '2026年12月24日発売' ) ), $view['release'] );
		$this->assertSame( array( true, true ), array_column( $view['shops'], 'upcoming' ), '予告の印は店ごと' );
		$this->assertSame( array( '', '' ), array_column( $view['shops'], 'date' ) );

		list( $fanza, $dlsite ) = $view['shops'];
		$this->assertSame( 'FANZAで見る', $fanza['link']['text'] );
		$this->assertSame( $fanza['link'], $fanza['later']['link'], 'FANZA はリンクが変わらない (印だけ消える)' );
		$this->assertSame( 'DLsiteで予告を見る', $dlsite['link']['text'] );
		$this->assertSame( 'noopener', $dlsite['link']['rel'] );
		$this->assertSame( array( 'at' => $at, 'date' => '', 'link' => array( 'url' => 'https://dlaf.jp/maniax/dlaf/=/t/m/link/work/aid/ftsf2/id/RJ01726121.html', 'text' => 'DLsiteで見る', 'rel' => 'noopener sponsored' ) ), $dlsite['later'] );
	}

	public function test_different_days_are_shown_per_shop(): void {
		$entries = array( $this->entry( 'fanza', 'd_1', '2026-05-29T00:00:00+09:00' ), $this->entry( 'dlsite', 'RJ01634826', '2026-05-30T00:00:00+09:00' ) );
		$view    = $this->view( $entries, '2026-05-29T12:00:00+09:00' );
		$this->assertNull( $view['release'] );
		$this->assertSame( array( '2026年5月29日発売', '発売予定日: 2026年5月30日' ), array_column( $view['shops'], 'date' ) );
		$this->assertSame( array( false, true ), array_column( $view['shops'], 'upcoming' ) );
		$this->assertNull( $view['shops'][0]['later'] );
		$this->assertSame( '2026年5月30日発売', $view['shops'][1]['later']['date'] );

		$after = $this->view( $entries, '2026-06-01T00:00:00+09:00' );
		$this->assertSame( array( false, false ), array_column( $after['shops'], 'upcoming' ), 'すべて発売されれば予告は無くなる' );
	}

	public function test_hand_written_label_replaces_the_dates(): void {
		$view = $this->view( array( $this->entry( 'fanza', 'd_1', '2026-05-29T00:00:00+09:00' ), $this->entry( 'dlsite', 'RJ01634826', '2026-05-30T00:00:00+09:00' ) ), '2026-05-01T00:00:00+09:00', '5月下旬' );
		$this->assertSame( array( 'text' => '5月下旬', 'later' => null ), $view['release'] );
		$this->assertSame( array( '', '' ), array_column( $view['shops'], 'date' ) );
		$this->assertSame( array( true, true ), array_column( $view['shops'], 'upcoming' ) );
	}

	public function test_released_without_a_date_and_upcoming_without_a_date(): void {
		$view = $this->view( array( $this->entry( 'fanza', 'd_1', '', 'released' ), $this->entry( 'dlsite', 'RJ01634826', '2026-05-30T00:00:00+09:00' ) ), '2026-05-01T00:00:00+09:00' );
		$this->assertNull( $view['release'] );
		$this->assertSame( array( '', '発売予定日: 2026年5月30日' ), array_column( $view['shops'], 'date' ) );

		$soon = $this->view( array( $this->entry( 'dlsite', 'RJ01634826', '', 'upcoming' ) ), '2026-05-01T00:00:00+09:00' );
		$this->assertSame( 'DLsiteで予告を見る', $soon['shops'][0]['link']['text'] );
		$this->assertNull( $soon['shops'][0]['later'], '日時が無ければ自動では切り替わらない' );
	}

	public function test_date_only_entry_has_no_link(): void {
		$view = $this->view( array( $this->entry( 'other', '', '2099-12-31T00:00:00+09:00' ) ), '2026-05-01T00:00:00+09:00' );
		$this->assertSame( '発売予定日: 2099年12月31日', $view['release']['text'] );
		$this->assertNull( $view['shops'][0]['link'] );
		$this->assertTrue( $view['shops'][0]['upcoming'] );
		$this->assertSame( array( 'release' => null, 'shops' => array() ), $this->view( array(), '2026-05-01T00:00:00+09:00' ) );
	}
}
