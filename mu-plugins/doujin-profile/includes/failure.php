<?php
/**
 * lib/ の失敗の値 (DoujinProfile\Failure) を WP_Error にする橋。
 */

namespace DoujinProfile;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Error;

/**
 * 失敗の値を WP_Error にする。
 */
function to_wp_error( Failure $failure ): WP_Error {
	return $failure->status > 0
		? new WP_Error( $failure->code, $failure->message, array( 'status' => $failure->status ) )
		: new WP_Error( $failure->code, $failure->message );
}
