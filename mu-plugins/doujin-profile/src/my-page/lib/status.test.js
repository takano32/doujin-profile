import { describe, expect, it } from 'vitest';

import { workStatus, workTitle } from './status';

describe( 'workStatus', () => {
	it( '公開中は、発売前の店を添える', () => {
		expect( workStatus( { status: 'publish' } ) ).toEqual( { key: 'publish', label: '公開' } );
		expect( workStatus( { status: 'publish' }, [ 'DLsite' ] ) ).toEqual( { key: 'upcoming', label: '公開 (予告: DLsite)' } );
		expect( workStatus( { status: 'publish' }, [ 'FANZA', 'DLsite' ] ).label ).toBe( '公開 (予告: FANZA・DLsite)' );
		expect( workStatus( { status: 'publish' }, [ '' ] ).label ).toBe( '公開 (予告)' );
	} );

	it( '予約・非公開・下書き (それ以外も下書き扱い)', () => {
		expect( workStatus( { status: 'future' }, [ 'DLsite' ] ) ).toEqual( { key: 'future', label: '予約' } );
		expect( workStatus( { status: 'private' }, [ 'DLsite' ] ) ).toEqual( { key: 'private', label: '非公開' } );
		expect( workStatus( { status: 'draft' }, [ 'DLsite' ] ) ).toEqual( { key: 'draft', label: '下書き' } );
		expect( workStatus( { status: 'pending' }, [ 'DLsite' ] ) ).toEqual( { key: 'draft', label: '下書き' } );
		expect( workStatus( null ) ).toEqual( { key: 'draft', label: '下書き' } );
	} );
} );

describe( 'workTitle', () => {
	it( '文字列・raw・rendered の順に読み、rendered は decode を通す', () => {
		const decode = ( text ) => text.replace( '&amp;', '&' );
		expect( workTitle( { title: ' 題名 ' } ) ).toBe( '題名' );
		expect( workTitle( { title: { raw: 'raw', rendered: 'rendered' } }, decode ) ).toBe( 'raw' );
		expect( workTitle( { title: { raw: '', rendered: 'A &amp; B' } }, decode ) ).toBe( 'A & B' );
	} );

	it( '空なら (タイトルなし)', () => {
		expect( workTitle( { title: '   ' } ) ).toBe( '(タイトルなし)' );
		expect( workTitle( { title: { rendered: '' } } ) ).toBe( '(タイトルなし)' );
		expect( workTitle( {} ) ).toBe( '(タイトルなし)' );
		expect( workTitle( null ) ).toBe( '(タイトルなし)' );
	} );
} );
