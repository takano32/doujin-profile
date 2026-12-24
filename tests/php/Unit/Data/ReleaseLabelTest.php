<?php

namespace DoujinProfile\Tests\Unit\Data;

use DoujinProfile\Data\ReleaseLabel;
use DoujinProfile\Tests\Stubs;
use PHPUnit\Framework\TestCase;

final class ReleaseLabelTest extends TestCase {

	public function test_sanitize_strips_and_cuts_at_200(): void {
		$this->assertSame( '2026年5月下旬', ReleaseLabel::sanitize( ' <em>2026年5月下旬</em> ', Stubs::text() ) );
		$this->assertSame( 200, mb_strlen( ReleaseLabel::sanitize( str_repeat( 'あ', 300 ), Stubs::text() ) ) );
		$this->assertSame( '', ReleaseLabel::sanitize( array( 'x' ), Stubs::text() ) );
	}

	public function test_auto_label(): void {
		$this->assertSame( '2026年5月30日発売', ReleaseLabel::auto( '2026年5月30日', false ) );
		$this->assertSame( '発売予定日: 2026年5月30日', ReleaseLabel::auto( '2026年5月30日', true ) );
	}
}
