import { describe, expect, it } from 'vitest';

import { importPath, importedIds, readNotice, samplesNotice } from './import';

describe( 'importPath', () => {
	it( '%d に作品の ID を入れる', () => {
		expect( importPath( '/doujin-profile/v1/works/%d/cover', 12 ) ).toBe( '/doujin-profile/v1/works/12/cover' );
	} );
} );

describe( 'importedIds', () => {
	it( '取り込み済み (attachment_id > 0) だけを順に返す', () => {
		expect( importedIds( [ { index: 1, attachment_id: 0 }, { index: 2, attachment_id: 9 }, { index: 3, attachment_id: 4 } ] ) ).toEqual( [ 9, 4 ] );
		expect( importedIds( [] ) ).toEqual( [] );
	} );
} );

describe( 'samplesNotice', () => {
	it( '全部取り込めたら success', () => {
		expect( samplesNotice( { done: 3, total: 3, full: false, max: 80 } ) ).toEqual( {
			status: 'success',
			text: 'サンプル画像を 3 枚取り込みました。並びを確かめて「保存」を押してください。',
		} );
	} );

	it( '上限で止めた・途中で中止したときは warning', () => {
		expect( samplesNotice( { done: 2, total: 5, full: true, max: 80 } ).text ).toBe( 'サンプル画像は 80 枚までなので、2 / 5 枚で止めました。並びを確かめて「保存」を押してください。' );
		expect( samplesNotice( { done: 2, total: 5, full: false, max: 80 } ) ).toEqual( {
			status: 'warning',
			text: '2 / 5 枚で中止しました。取り込めた分は並びに入っています。並びを確かめて「保存」を押してください。',
		} );
	} );

	it( '枚数が 0 なら null', () => {
		expect( samplesNotice( { done: 0, total: 0, full: false, max: 80 } ) ).toBeNull();
	} );
} );

describe( 'readNotice', () => {
	it( '読めた・残した・決まっていない・読めなかった', () => {
		expect( readNotice( { release_at: 'x' }, true, 'DLsite' ) ).toContain( '読みました' );
		expect( readNotice( { release_at: 'x' }, false, 'DLsite' ) ).toContain( '残しています' );
		expect( readNotice( { release_at: '', undecided: true }, false, 'FANZA' ) ).toContain( 'まだ決まっていません' );
		expect( readNotice( { release_at: '' }, false, 'FANZA' ) ).toContain( '手で入れてください' );
	} );
} );
