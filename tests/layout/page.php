<?php
/**
 * 1 ページを、テーマごと組み立てて標準出力に出す (Web サーバは要らない)。引数は道筋 (例 /?s=見本)。
 */

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI']    = $args[0];
parse_str( (string) wp_parse_url( $args[0], PHP_URL_QUERY ), $_GET );
define( 'WP_USE_THEMES', true );
wp();
require ABSPATH . WPINC . '/template-loader.php';
