<?php
/**
 * PHPUnit の起動処理
 *
 * @package VK_Chabudai_Gaeshi
 */

// Composer の依存を読み込む.
require_once dirname( dirname( __DIR__ ) ) . '/vendor/autoload.php';

// WordPress テストスイートの場所を決める.
$_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $_tests_dir ) {
	$_tests_dir = getenv( 'WP_PHPUNIT__DIR' );
}
if ( ! $_tests_dir ) {
	$_tests_dir = '/tmp/wordpress-tests-lib';
}

// tests_add_filter() を使えるようにする.
require_once $_tests_dir . '/includes/functions.php';

/**
 * テスト対象のプラグインを読み込む
 *
 * @return void
 */
function _manually_load_plugin() {
	require dirname( dirname( __DIR__ ) ) . '/vk-chabudai-gaeshi.php';
}
tests_add_filter( 'muplugins_loaded', '_manually_load_plugin' );

// WordPress のテスト環境を起動する.
require $_tests_dir . '/includes/bootstrap.php';
