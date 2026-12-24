/**
 * 作家の名前を、分類 doujin_profile_artist の用語の ID にする (無ければ標準の REST wp/v2/doujin_profile_artist で作る)。作家の欄と、販売サイトからの取り込みで共用。
 */

import { dispatch } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';

// 分類の名前 (includes/data/artists.php と同じ)。投稿の REST の項目名でもある。
export const ARTIST_TAXONOMY = 'doujin_profile_artist';

/**
 * @param {string} name 名前。
 * @return {Promise<number>} 用語の ID。作れなければ REST のエラーを投げる。
 */
export async function ensureArtist( name ) {
	try {
		const term = await dispatch( coreStore ).saveEntityRecord( 'taxonomy', ARTIST_TAXONOMY, { name }, { throwOnError: true } );
		return term.id;
	} catch ( error ) {
		// 同じ名前がすでにある (大文字小文字や空白の違いなど) ときは、REST がその ID を返す。
		if ( error && error.data && error.data.term_id ) {
			return error.data.term_id;
		}
		throw error;
	}
}
