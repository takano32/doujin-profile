/**
 * パッケージ画像 (アイキャッチ画像)。ドロップ / メディアから選ぶ (spec §8.3)。販売サイトからの取り込みは import.js。
 */

import { useState } from '@wordpress/element';
import { useSelect } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';
import { MediaUpload } from '@wordpress/media-utils';
import { BaseControl, Button, DropZone, Spinner } from '@wordpress/components';

import { StatusNotice, useNotice } from './util';
import { thumbnailUrl } from './lib/media';
import { adoptAttachment, uploadImages } from './media';

/**
 * @param {Object}   props
 * @param {number}   props.workId   作品の投稿 ID。
 * @param {number}   props.value    アイキャッチの添付 ID (0 なら無し)。
 * @param {Function} props.onChange 新しい添付 ID を受け取る。
 * @param {boolean}  props.disabled 保存中など。
 */
export function CoverField( { workId, value, onChange, disabled } ) {
	const media = useSelect( ( select ) => ( value ? select( coreStore ).getEntityRecord( 'postType', 'attachment', value ) : null ), [ value ] );
	const [ busy, setBusy ] = useState( false );
	const [ notice, setNotice, clearNotice ] = useNotice();
	const locked = disabled || busy;

	const onDrop = async ( files ) => {
		setBusy( true );
		setNotice( null );
		const { ids, errors } = await uploadImages( Array.from( files ).slice( 0, 1 ), workId );
		if ( ids[ 0 ] ) {
			onChange( ids[ 0 ] );
		}
		if ( errors.length ) {
			setNotice( { status: 'error', text: errors.join( ' / ' ) } );
		}
		setBusy( false );
	};

	return (
		<BaseControl
			__nextHasNoMarginBottom
			id="doujin-profile-cover"
			label="パッケージ画像"
			help="作品を代表する画像。ここにドロップするか、メディアから選びます。販売先に商品 ID を入れると、その販売サイトから取り込めます。"
		>
			<StatusNotice notice={ notice } onRemove={ clearNotice } />
			<div className="doujin-profile-cover-field">
				<DropZone label="ここに画像をドロップ" onFilesDrop={ onDrop } />
				<div className="doujin-profile-cover-preview">
					{ busy && <Spinner /> }
					{ ! busy && value > 0 && ( thumbnailUrl( media, 'medium' ) ? <img src={ thumbnailUrl( media, 'medium' ) } alt="" /> : <Spinner /> ) }
					{ ! busy && ! value && <span className="description">パッケージ画像はまだありません</span> }
				</div>
				<div className="doujin-profile-actions">
					<MediaUpload
						allowedTypes={ [ 'image' ] }
						value={ value || undefined }
						title="パッケージ画像"
						onSelect={ ( attachment ) => {
							adoptAttachment( attachment, workId );
							onChange( attachment.id );
						} }
						render={ ( { open } ) => (
							<Button variant="secondary" __next40pxDefaultSize onClick={ open } disabled={ locked }>
								{ value > 0 ? '画像を変える' : '画像を選ぶ' }
							</Button>
						) }
					/>
					{ value > 0 && (
						<Button variant="tertiary" __next40pxDefaultSize isDestructive onClick={ () => onChange( 0 ) } disabled={ locked }>
							外す
						</Button>
					) }
				</div>
			</div>
		</BaseControl>
	);
}
