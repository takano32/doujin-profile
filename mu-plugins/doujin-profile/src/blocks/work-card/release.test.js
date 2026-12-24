import { describe, expect, it } from 'vitest';

import { MAX_DELAY, isDue, nextDelay, parseRelease } from './release';

const AT = Date.parse( '2026-12-24T00:00:00+09:00' ) / 1000;

describe( 'parseRelease', () => {
	it( '時刻のある JSON だけを読む', () => {
		expect( parseRelease( `{"at":${ AT },"date":"x"}` ) ).toEqual( { at: AT, date: 'x' } );
		for ( const bad of [ undefined, '', 'x', 'null', '{}', '{"at":"1"}' ] ) {
			expect( parseRelease( bad ) ).toBeNull();
		}
	} );
} );

describe( 'isDue (原文 v0.2.0 §4)', () => {
	it( '1 秒前はまだ、ちょうどから替える', () => {
		expect( isDue( { at: AT }, Date.parse( '2026-12-23T23:59:59+09:00' ) ) ).toBe( false );
		expect( isDue( { at: AT }, Date.parse( '2026-12-24T00:00:00+09:00' ) ) ).toBe( true );
		expect( isDue( null, Infinity ) ).toBe( false );
	} );
} );

describe( 'nextDelay', () => {
	it( 'いちばん早い時刻まで。過ぎたものは数えない', () => {
		const now = AT * 1000 - 5000;
		expect( nextDelay( [ { at: AT + 60 }, { at: AT }, { at: AT - 60 }, null ], now ) ).toBe( 5000 );
		expect( nextDelay( [ { at: AT - 60 } ], now ) ).toBeNull();
		expect( nextDelay( [], now ) ).toBeNull();
	} );

	it( '長い待ちは区切る', () => {
		expect( nextDelay( [ { at: AT } ], 0 ) ).toBe( MAX_DELAY );
	} );
} );
