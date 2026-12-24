import { describe, expect, it } from 'vitest';

import { dateInput } from './date-input';

describe( 'dateInput', () => {
	it( 'ISO 8601 を datetime-local の値 (分まで) にする', () => {
		expect( dateInput( '2026-05-29T00:00:00+09:00' ) ).toBe( '2026-05-29T00:00' );
		expect( dateInput( '2026-05-29T10:30' ) ).toBe( '2026-05-29T10:30' );
	} );

	it( '空や無い値は空', () => {
		expect( dateInput( '' ) ).toBe( '' );
		expect( dateInput( undefined ) ).toBe( '' );
		expect( dateInput( null ) ).toBe( '' );
	} );
} );
