/**
 * サイト設定 (REST の wp/v2/settings = core-data の root/site) の保存。プロフィールとリンク集で共用。
 *
 * どちらのカードも同じ 1 つのレコードを編集するので、「保存」はどちらから押しても両方の変更を保存し、両方を検査する。
 */

import { useSelect, useDispatch, useRegistry } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';

import { data, useNotice } from './util';
import { errorText } from './lib/errors';
import { checkSite } from './lib/site-check';

/**
 * @return {Object} { isLoaded, hasEdits, isSaving, save, notice, clearNotice }。
 */
export function useSiteSave() {
	const registry = useRegistry();
	const { isLoaded, hasEdits, isSaving } = useSelect( ( select ) => {
		const { getEntityRecord, hasEditsForEntityRecord, isSavingEntityRecord } = select( coreStore );
		return {
			isLoaded: !! getEntityRecord( 'root', 'site' ),
			hasEdits: hasEditsForEntityRecord( 'root', 'site' ),
			isSaving: isSavingEntityRecord( 'root', 'site' ),
		};
	}, [] );
	const { editEntityRecord, saveEditedEntityRecord } = useDispatch( coreStore );
	const [ notice, setNotice, clearNotice ] = useNotice();

	const save = async () => {
		setNotice( null );
		const { problem, edits } = checkSite( registry.select( coreStore ).getEditedEntityRecord( 'root', 'site' ) || {}, data.shopDefinitions || {} );
		if ( problem ) {
			setNotice( { status: 'error', text: problem } );
			return;
		}
		editEntityRecord( 'root', 'site', undefined, edits );
		// 検査で整えた結果が保存済みと同じなら、送るものが無い (送ると、コアが「変更なし」を失敗のように返す)。
		const unchanged = ! registry.select( coreStore ).hasEditsForEntityRecord( 'root', 'site' );
		const saved = unchanged || ( await saveEditedEntityRecord( 'root', 'site' ) );
		if ( saved ) {
			setNotice( { status: 'success', text: '保存しました。' } );
		} else {
			const error = registry.select( coreStore ).getLastEntitySaveError( 'root', 'site' );
			setNotice( { status: 'error', text: errorText( error, '保存できませんでした。もう一度お試しください。' ) } );
		}
	};

	return { isLoaded, hasEdits, isSaving, save, notice, clearNotice };
}
