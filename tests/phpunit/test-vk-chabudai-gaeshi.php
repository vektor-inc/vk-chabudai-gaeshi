<?php
/**
 * VK_Chabudai_Gaeshi のテスト
 *
 * @package VK_Chabudai_Gaeshi
 */

/**
 * 管理バーのボタン追加と、アセット読み込みの条件を確かめる
 */
class Test_VK_Chabudai_Gaeshi extends WP_UnitTestCase {

	/**
	 * 各テストの前に、ログイン状態と読み込み済みスクリプトを初期化する
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();
		require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
		wp_set_current_user( 0 );
		$GLOBALS['wp_scripts'] = null;
		$GLOBALS['wp_styles']  = null;
	}

	/**
	 * 各テストの後に、管理バーの表示設定とフィルターを戻す
	 *
	 * @return void
	 */
	public function tear_down() {
		unset( $GLOBALS['show_admin_bar'] );
		remove_all_filters( 'vk_chabudai_gaeshi_capability' );
		parent::tear_down();
	}

	/**
	 * ボタンを追加した管理バーを返す
	 *
	 * @return WP_Admin_Bar 管理バー。
	 */
	private function build_admin_bar() {
		$wp_admin_bar = new WP_Admin_Bar();
		VK_Chabudai_Gaeshi::add_admin_bar_node( $wp_admin_bar );
		return $wp_admin_bar;
	}

	/**
	 * 初期の必要権限は read である
	 *
	 * @return void
	 */
	public function test_default_capability_is_read() {
		$this->assertSame( 'read', VK_Chabudai_Gaeshi::get_required_capability() );
	}

	/**
	 * ログイン中のユーザーには、ボタンが追加される
	 *
	 * @return void
	 */
	public function test_node_is_added_for_logged_in_user() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$node = $this->build_admin_bar()->get_node( VK_Chabudai_Gaeshi::NODE_ID );

		$this->assertNotNull( $node );
		$this->assertSame( '#', $node->href );
		$this->assertStringContainsString( 'Flip the Table', $node->title );
		$this->assertStringContainsString( 'aria-hidden="true"', $node->title );
	}

	/**
	 * ログインしていない場合は、ボタンが追加されない
	 *
	 * @return void
	 */
	public function test_node_is_not_added_for_logged_out_user() {
		$this->assertNull( $this->build_admin_bar()->get_node( VK_Chabudai_Gaeshi::NODE_ID ) );
	}

	/**
	 * 必要権限をフィルターで上げると、権限の無いユーザーには追加されず、持つユーザーには追加される
	 *
	 * @return void
	 */
	public function test_capability_filter_limits_users() {
		add_filter(
			'vk_chabudai_gaeshi_capability',
			function () {
				return 'manage_options';
			}
		);

		// 購読者には追加されない.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertNull( $this->build_admin_bar()->get_node( VK_Chabudai_Gaeshi::NODE_ID ) );

		// 管理者には追加される.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertNotNull( $this->build_admin_bar()->get_node( VK_Chabudai_Gaeshi::NODE_ID ) );
	}

	/**
	 * JavaScript に渡す設定値に、ノード ID と文言がそろっている
	 *
	 * @return void
	 */
	public function test_script_data_contains_node_id_and_messages() {
		$data = VK_Chabudai_Gaeshi::get_script_data();

		$this->assertSame( VK_Chabudai_Gaeshi::NODE_ID, $data['nodeId'] );
		foreach ( array( 'restoreLabel', 'flippedMessage', 'restoredMessage' ) as $key ) {
			$this->assertIsString( $data[ $key ] );
			$this->assertNotSame( '', $data[ $key ] );
		}
	}

	/**
	 * 管理バーを表示するログインユーザーには、スクリプトとスタイルを読み込み、設定値も渡す
	 *
	 * @return void
	 */
	public function test_assets_are_enqueued_when_admin_bar_is_showing() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		show_admin_bar( true );

		VK_Chabudai_Gaeshi::enqueue_assets();

		$this->assertTrue( wp_script_is( VK_Chabudai_Gaeshi::HANDLE, 'enqueued' ) );
		$this->assertTrue( wp_style_is( VK_Chabudai_Gaeshi::HANDLE, 'enqueued' ) );
		$inline = implode( '', (array) wp_scripts()->get_data( VK_Chabudai_Gaeshi::HANDLE, 'before' ) );
		$this->assertStringContainsString( 'window.vkChabudaiGaeshi', $inline );
	}

	/**
	 * 管理バーを表示しない場合は、何も読み込まない
	 *
	 * @return void
	 */
	public function test_assets_are_not_enqueued_when_admin_bar_is_hidden() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		show_admin_bar( false );

		VK_Chabudai_Gaeshi::enqueue_assets();

		$this->assertFalse( wp_script_is( VK_Chabudai_Gaeshi::HANDLE, 'enqueued' ) );
		$this->assertFalse( wp_style_is( VK_Chabudai_Gaeshi::HANDLE, 'enqueued' ) );
	}

	/**
	 * ログインしていない場合は、何も読み込まない
	 *
	 * @return void
	 */
	public function test_assets_are_not_enqueued_for_logged_out_user() {
		show_admin_bar( true );

		VK_Chabudai_Gaeshi::enqueue_assets();

		$this->assertFalse( wp_script_is( VK_Chabudai_Gaeshi::HANDLE, 'enqueued' ) );
	}
}
