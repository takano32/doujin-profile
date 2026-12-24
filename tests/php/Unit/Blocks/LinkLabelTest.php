<?php

namespace DoujinProfile\Tests\Unit\Blocks;

use DoujinProfile\Blocks\LinkLabel;
use PHPUnit\Framework\TestCase;

final class LinkLabelTest extends TestCase {

	private function link( string $service, string $label = '' ): array {
		return array( 'service' => $service, 'url' => 'https://example.com/', 'label' => $label, 'sponsored' => false );
	}

	public function test_label_or_service_name(): void {
		$this->assertSame( '通販', LinkLabel::of( $this->link( 'fanza', '通販' ) ) );
		$this->assertSame( 'FANZA', LinkLabel::of( $this->link( 'fanza' ) ) );
		$this->assertSame( 'リンク', LinkLabel::of( $this->link( 'other' ) ) );
	}

	public function test_rel(): void {
		$this->assertSame( 'noopener', LinkLabel::rel( false ) );
		$this->assertSame( 'noopener sponsored', LinkLabel::rel( true ) );
	}
}
