<?php
/**
 * wp dp publish: 準備中のサイトを公開する。戻すのは wp dp unpublish (includes/cli/unpublish.php)。
 */

namespace DoujinProfile\Commands;

use function DoujinProfile\cli_set_coming_soon;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Publish {

	/**
	 * 準備中のサイトを公開する。
	 *
	 * 持ち主はマイページの「公開する」で自分でも公開できる。準備中に戻すのは wp dp unpublish。
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : サイトの名前 (<名前>.dp.no32.tk)。
	 *
	 * ## EXAMPLES
	 *
	 *     wp dp publish example
	 */
	public function __invoke( $args ) {
		cli_set_coming_soon( (string) $args[0], false );
	}
}
