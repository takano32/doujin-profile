<?php

namespace DoujinProfile\Tests\Unit\View;

use DoujinProfile\Domain\ShopList;
use DoujinProfile\View\ShopListView;
use DoujinProfile\View\ShopRow;
use PHPUnit\Framework\TestCase;

final class ShopListViewTest extends TestCase {

	private const IDS = array( 'fanza' => 'ftsf-005', 'dlsite' => 'ftsf2' );

	private function view( array $rows, string $now ): ShopListView {
		return ShopListView::of( ShopList::fromArray( $rows ), self::IDS, strtotime( $now ) );
	}

	private static function shop( string $shop, string $id, string $at = '', string $status = '' ): array {
		return array( 'shop' => $shop, 'product_id' => $id, 'release_at' => $at, 'status_without_date' => $status );
	}

	private static function pick( ShopListView $view, callable $pick ): array {
		return array_map( $pick, $view->rows );
	}

	public function test_same_day_is_shown_once_and_the_mark_is_per_shop(): void {
		$view = $this->view( array( self::shop( 'fanza', 'd_1' ), self::shop( 'dlsite', 'RJ01726121', '2026-12-24T00:00' ) ), '2026-12-23T12:00:00+09:00' );
		$at   = strtotime( '2026-12-24T00:00:00+09:00' );
		$this->assertSame( array( '発売予定日: 2026年12月24日', '2026年12月24日発売', $at ), array( $view->date->text, $view->date->after, $view->date->changesAt ) );
		$this->assertSame( array( array( true, null, $at ), array( true, null, $at ) ), self::pick( $view, static fn( ShopRow $row ): array => array( $row->upcoming, $row->date, $row->changesAt ) ) );

		list( $fanza, $dlsite ) = $view->rows;
		$this->assertEquals( $fanza->link, $fanza->linkAfter, 'FANZA はリンクが変わらない (印だけ消える)' );
		$this->assertSame( array( 'DLsiteで予告を見る', false ), array( $dlsite->link->text, $dlsite->link->sponsored ) );
		$this->assertSame( array( 'DLsiteで見る', true ), array( $dlsite->linkAfter->text, $dlsite->linkAfter->sponsored ) );
	}

	public function test_different_days_are_shown_per_shop_and_the_marks_disappear_naturally(): void {
		$rows = array( self::shop( 'fanza', 'd_1', '2026-05-29' ), self::shop( 'dlsite', 'RJ01634826', '2026-05-30' ) );
		$view = $this->view( $rows, '2026-05-29T12:00:00+09:00' );
		$this->assertNull( $view->date );
		$this->assertSame( array( '2026年5月29日発売', '発売予定日: 2026年5月30日' ), self::pick( $view, static fn( ShopRow $row ): string => $row->date->text ) );
		$this->assertSame( array( false, true ), self::pick( $view, static fn( ShopRow $row ): bool => $row->upcoming ) );
		$this->assertSame( array( false, false ), self::pick( $this->view( $rows, '2026-06-01T00:00:00+09:00' ), static fn( ShopRow $row ): bool => $row->upcoming ) );
	}

	public function test_a_status_without_date_is_not_mixed_into_one_date(): void {
		$view = $this->view( array( self::shop( 'fanza', 'd_1', '', 'released' ), self::shop( 'dlsite', 'RJ01634826', '2026-05-30' ) ), '2026-05-01T00:00:00+09:00' );
		$this->assertNull( $view->date, 'FANZA の発売日と読めてしまうため、まとめない' );
		$this->assertSame( array( null, '発売予定日: 2026年5月30日' ), self::pick( $view, static fn( ShopRow $row ): ?string => $row->date?->text ) );

		$soon = $this->view( array( self::shop( 'dlsite', 'RJ01634826', '', 'upcoming' ) ), '2026-05-01T00:00:00+09:00' );
		$this->assertSame( array( 'DLsiteで予告を見る', null ), array( $soon->rows[0]->link->text, $soon->rows[0]->changesAt ), '日時が無ければ自動では替わらない' );
	}

	public function test_linked_keeps_only_the_shops_with_a_link(): void {
		$view = $this->view( array( array( 'shop' => 'booth', 'status_without_date' => 'upcoming' ), self::shop( 'fanza', 'd_1', '2026-05-29' ) ), '2026-06-01T00:00:00+09:00' );
		$this->assertCount( 2, $view->rows );
		$this->assertSame( array( 'FANZAで見る' ), self::pick( $view->linked(), static fn( ShopRow $row ): string => $row->link->text ) );
	}

	public function test_a_shop_without_a_link(): void {
		$view = $this->view( array( array( 'shop' => 'other', 'release_at' => '2099-12-31' ) ), '2026-05-01T00:00:00+09:00' );
		$this->assertSame( array( '発売予定日: 2099年12月31日', null, true ), array( $view->date->text, $view->rows[0]->link, $view->rows[0]->upcoming ) );
		$this->assertSame( array( null, array() ), array( $this->view( array(), '2026-05-01T00:00:00+09:00' )->date, $this->view( array(), '2026-05-01T00:00:00+09:00' )->rows ) );
	}
}
