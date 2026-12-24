/**
 * 作品の編集 (spec §8.2)。
 *
 * 投稿の標準の項目 (title・excerpt・featured_media・status・作家の分類) とメタ (doujin_profile_*) を core-data で編集し、
 * 保存は標準の wp/v2/posts 1 回 (検査は includes/data/ の登録に任せる)。
 * 並びは保存時にサーバのルールで決まる (includes/data/sorting.php)。
 * 販売先の決まりと、販売サイトから読んだ情報の受け方 (lib/shop-list.js)・サンプルの足し方 (lib/list.js) は純粋なロジック。
 */

import { useRef } from '@wordpress/element';
import { useSelect, useDispatch, useRegistry } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';
import { addQueryArgs } from '@wordpress/url';
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	ExternalLink,
	Spinner,
	TextControl,
	TextareaControl,
	ToggleControl,
} from '@wordpress/components';

import { data, StatusNotice, WORK_CARD_BLOCK, useNotice, useShopContext } from './util';
import { ARTIST_TAXONOMY, ensureArtist } from './artist-terms';
import { errorText } from './lib/errors';
import { appendUnique } from './lib/list';
import { cleanShopList, productEdits, shopListProblem, upcomingShopNames } from './lib/shop-list';
import { workStatus } from './lib/status';
import { ArtistField } from './artists';
import { CoverField } from './cover';
import { SamplesField } from './samples';
import { ShopsField } from './shops';

/**
 * @param {Object}   props
 * @param {number}   props.id     作品の投稿 ID。
 * @param {Function} props.onBack 一覧へ戻る。
 */
export function WorkEditor( { id, onBack } ) {
	const registry = useRegistry();
	const { work, saved, hasResolved, hasEdits, isSaving, isDeleting } = useSelect(
		( select ) => {
			const store = select( coreStore );
			return {
				work: store.getEditedEntityRecord( 'postType', 'post', id ),
				saved: store.getEntityRecord( 'postType', 'post', id ),
				hasResolved: store.hasFinishedResolution( 'getEntityRecord', [ 'postType', 'post', id ] ),
				hasEdits: store.hasEditsForEntityRecord( 'postType', 'post', id ),
				isSaving: store.isSavingEntityRecord( 'postType', 'post', id ),
				isDeleting: store.isDeletingEntityRecord( 'postType', 'post', id ),
			};
		},
		[ id ]
	);
	const { editEntityRecord, receiveEntityRecords, saveEditedEntityRecord, deleteEntityRecord } = useDispatch( coreStore );
	const [ notice, setNotice, clearNotice ] = useNotice();
	const ctx = useShopContext();
	const fromShop = useRef( {} ); // 販売サイト → そこから読んで入れた題と作家 (その販売サイトの番号を直して読み直したら、これだけを替える)。

	if ( hasResolved && ! saved ) {
		return (
			<Card>
				<CardBody>
					<p>この作品は見つかりませんでした (消されたか、開く権限がありません)。</p>
					<Button variant="secondary" __next40pxDefaultSize onClick={ onBack }>
						作品の一覧へ戻る
					</Button>
				</CardBody>
			</Card>
		);
	}
	if ( ! hasResolved || ! work ) {
		return (
			<Card>
				<CardBody>
					<Spinner />
				</CardBody>
			</Card>
		);
	}

	const meta = work.meta || {};
	const locked = isSaving || isDeleting;
	const edit = ( patch ) => editEntityRecord( 'postType', 'post', id, patch );
	const setMeta = ( key, value ) => edit( { meta: { [ key ]: value } } ); // meta は部分的に書いてもマージされる。
	const isPublic = 'publish' === work.status;
	const status = workStatus( work, upcomingShopNames( meta.doujin_profile_shops, ctx, Date.now() / 1000 ) );

	const save = async () => {
		setNotice( null );
		const problem = shopListProblem( meta.doujin_profile_shops, ctx );
		if ( problem ) {
			setNotice( { status: 'error', text: problem } );
			return;
		}
		const edits = { meta: { doujin_profile_shops: cleanShopList( meta.doujin_profile_shops, ctx ) } };
		if ( ! String( work.content || '' ).trim() ) {
			edits.content = WORK_CARD_BLOCK; // 本文が空なら作品カードを 1 つ置く (spec §6.2)。
		}
		edit( edits );
		// 空の欄を落とした結果が保存済みと同じなら、送るものが無い (送ると、コアが「変更なし」を失敗のように返す)。
		const unchanged = ! registry.select( coreStore ).hasEditsForEntityRecord( 'postType', 'post', id );
		const result = unchanged || ( await saveEditedEntityRecord( 'postType', 'post', id ) );
		if ( result ) {
			setNotice( { status: 'success', text: isPublic ? '保存しました。公開ページに反映されています。' : '下書きとして保存しました。' } );
		} else {
			const error = registry.select( coreStore ).getLastEntitySaveError( 'postType', 'post', id );
			setNotice( { status: 'error', text: errorText( error, '保存できませんでした。もう一度お試しください。' ) } );
		}
	};

	const remove = async () => {
		// eslint-disable-next-line no-alert
		if ( ! window.confirm( 'この作品を削除しますか？\n(投稿のゴミ箱へ移します。画像はメディアに残ります)' ) ) {
			return;
		}
		setNotice( null );
		const done = await deleteEntityRecord( 'postType', 'post', id );
		if ( done ) {
			onBack();
		} else {
			const error = registry.select( coreStore ).getLastEntityDeleteError( 'postType', 'post', id );
			setNotice( { status: 'error', text: errorText( error, '削除できませんでした。' ) } );
		}
	};

	const current = () => registry.select( coreStore ).getEditedEntityRecord( 'postType', 'post', id );

	// 販売サイトから読んだ情報 (shops.js・import.js)。待つあいだに入れた内容を消さないよう、閉じ込めた work ではなくストアの今の値に足す。
	// パッケージ画像はサーバがもう作品に付けたので、保存済みの値として受ける (そうしないと、元の画像に戻す編集が「変更なし」になる)。
	// 販売先・題・作家は、空いている欄と、前に読んで入れたものだけを編集として受け、「保存」で書く。
	const onProduct = ( info ) => {
		if ( info.featured_media ) {
			receiveEntityRecords( 'postType', 'post', { ...registry.select( coreStore ).getEntityRecord( 'postType', 'post', id ), featured_media: info.featured_media } );
		}
		const filled = ( fromShop.current[ info.shop ] = fromShop.current[ info.shop ] || {} );
		const { edits, matched } = productEdits( current(), info, ctx, filled.title );
		if ( Object.keys( edits ).length ) {
			edit( edits );
		}
		if ( edits.title ) {
			filled.title = edits.title;
		}
		if ( matched ) {
			fillArtists( info.artists || [], filled );
		}
		return !! edits.meta;
	};

	const fillArtists = async ( names, filled ) => {
		const isFree = () => {
			const ids = current()[ ARTIST_TAXONOMY ] || [];
			return ! ids.length || ( !! filled.artists && ids.join() === filled.artists.join() );
		};
		if ( ! names.length || ! isFree() ) {
			return;
		}
		try {
			const ids = await Promise.all( names.map( ensureArtist ) );
			if ( isFree() ) {
				filled.artists = ids;
				edit( { [ ARTIST_TAXONOMY ]: ids } );
			}
		} catch ( error ) {
			setNotice( { status: 'warning', text: `作家「${ names.join( '・' ) }」を登録できませんでした。手で入れてください。` } );
		}
	};

	// サンプルの取り込み (import.js)。1 枚ずつ続けて届くので、閉じ込めた meta ではなくストアの今の並びに足す。
	// まだ入っていない ID だけを末尾に足し、足したあとの並びを返す (上限の判定は呼ぶ側)。
	const appendSamplePages = ( newIds ) => {
		const now = current();
		const list = ( now && now.meta && now.meta.doujin_profile_sample_pages ) || [];
		const { list: next } = appendUnique( list, newIds, data.maxSamplePages || 80 );
		if ( next.length !== list.length ) {
			setMeta( 'doujin_profile_sample_pages', next );
		}
		return next;
	};

	const viewUrl = saved && saved.link ? ( isPublic ? saved.link : addQueryArgs( saved.link, { preview: true } ) ) : '';

	return (
		<Card>
			<CardHeader>
				<Button variant="tertiary" __next40pxDefaultSize icon="arrow-left-alt2" onClick={ onBack } disabled={ locked }>
					作品の一覧
				</Button>
				<span className={ `doujin-profile-status doujin-profile-status-${ status.key }` }>{ status.label }</span>
			</CardHeader>
			<CardBody>
				<StatusNotice notice={ notice } onRemove={ clearNotice } />
				<ShopsField
					entries={ meta.doujin_profile_shops }
					ctx={ ctx }
					workId={ id }
					title={ work.title }
					onChange={ ( shops ) => setMeta( 'doujin_profile_shops', shops ) }
					onProduct={ onProduct }
					onSamplePages={ appendSamplePages }
					disabled={ locked }
				/>
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label="タイトル"
					value={ work.title || '' }
					onChange={ ( title ) => edit( { title } ) }
					disabled={ locked }
				/>
				<ArtistField value={ work[ ARTIST_TAXONOMY ] } onChange={ ( artists ) => edit( { [ ARTIST_TAXONOMY ]: artists } ) } disabled={ locked } />
				<TextareaControl
					__nextHasNoMarginBottom
					label="あらすじ"
					help="作品ページに出ます。検索結果や SNS の説明文にも使われます。"
					value={ work.excerpt || '' }
					onChange={ ( excerpt ) => edit( { excerpt } ) }
					rows={ 5 }
					disabled={ locked }
				/>
				<CoverField
					workId={ id }
					value={ work.featured_media || 0 }
					onChange={ ( featured_media ) => edit( { featured_media } ) }
					disabled={ locked }
				/>
				<SamplesField
					workId={ id }
					ids={ meta.doujin_profile_sample_pages || [] }
					onChange={ ( ids ) => setMeta( 'doujin_profile_sample_pages', ids ) }
					onAppend={ appendSamplePages }
					disabled={ locked }
				/>
				<ToggleControl
					__nextHasNoMarginBottom
					label="公開する"
					help={ isPublic ? 'オフにして保存すると下書きに戻ります (自分だけが見られます)。' : 'オンにして保存すると、サイトに出ます。' }
					checked={ isPublic }
					onChange={ ( checked ) => edit( { status: checked ? 'publish' : 'draft' } ) }
					disabled={ locked }
				/>
				<div className="doujin-profile-actions doujin-profile-editor-actions">
					<Button variant="primary" __next40pxDefaultSize onClick={ save } disabled={ ! hasEdits || locked } isBusy={ isSaving }>
						保存
					</Button>
					{ viewUrl && <ExternalLink href={ viewUrl }>{ isPublic ? 'この作品を見る' : 'この作品を見る (下書き)' }</ExternalLink> }
					<Button variant="tertiary" __next40pxDefaultSize isDestructive onClick={ remove } disabled={ locked } isBusy={ isDeleting } className="doujin-profile-delete">
						削除
					</Button>
				</div>
			</CardBody>
		</Card>
	);
}
