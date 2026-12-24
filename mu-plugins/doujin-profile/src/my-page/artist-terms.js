/**
 * 作家の名前を、分類 artist の用語の ID にする (無ければ標準の REST wp/v2/artist で作る)。作家の欄と、店からの取り込みで共用。
 */

import { dispatch } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';

/**
 * @param {string} name 名前。
 * @return {Promise<number>} 用語の ID。作れなければ REST のエラーを投げる。
 */
export async function ensureArtist( name ) {
	try {
		const term = await dispatch( coreStore ).saveEntityRecord( 'taxonomy', 'artist', { name }, { throwOnError: true } );
		return term.id;
	} catch ( error ) {
		// 同じ名前がすでにある (大文字小文字や空白の違いなど) ときは、REST がその ID を返す。
		if ( error && error.data && error.data.term_id ) {
			return error.data.term_id;
		}
		throw error;
	}
}
