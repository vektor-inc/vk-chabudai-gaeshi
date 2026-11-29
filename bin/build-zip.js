#!/usr/bin/env node

/**
 * WordPress 管理画面からアップロード・自動更新できる配布用 zip を生成するビルドスクリプト。
 *
 * git 追跡ファイルを一時ディレクトリへ展開して composer install --no-dev を実行し、
 * .distignore で開発用ファイルを除外したうえで、次の 2 つを出力する。
 *   - dist/vk-chabudai-gaeshi/     展開済みの配布ディレクトリ（リリースワークフローで wp-env にマウントする）
 *   - dist/vk-chabudai-gaeshi.zip  配布用 zip（中身は上のディレクトリと同じ）
 * 古いファイルが残らないよう、どちらも最初に削除してから作り直す。
 * Composer の実行は一時ディレクトリで行うため、作業ツリーの vendor（開発用依存）は変わらない。
 *
 * 使い方:
 *   npm run dist
 */

const fs = require( 'fs' );
const os = require( 'os' );
const path = require( 'path' );
const { spawnSync } = require( 'child_process' );

const REPO_ROOT = path.resolve( __dirname, '..' );
const DIST_DIR = path.join( REPO_ROOT, 'dist' );

// zip 内のトップディレクトリ名（プラグインのスラッグと同じ）。
const SLUG = 'vk-chabudai-gaeshi';
const MAIN_FILE = 'vk-chabudai-gaeshi.php';

/**
 * 終了コードを持たせた Error を作る。
 *
 * process.exit で即終了すると build() の finally（一時ディレクトリの削除）が動かないため、
 * 失敗は Error で投げ、終了コードは末尾の呼び出し側で process.exitCode に設定する。
 *
 * @param {string} message  エラーメッセージ。
 * @param {number} exitCode プロセスの終了コード。
 * @return {Error} 終了コードを exitCode に持つ Error。
 */
function createBuildError( message, exitCode = 1 ) {
	const error = new Error( message );
	error.exitCode = exitCode;
	return error;
}

/**
 * 子プロセスを実行し、失敗時は終了コードを持たせた Error を投げる。
 *
 * @param {string}   command 実行するコマンド。
 * @param {string[]} args    コマンド引数。
 * @param {object}   options spawnSync に渡す追加オプション。
 */
function runCommand( command, args, options = {} ) {
	const result = spawnSync( command, args, {
		stdio: 'inherit',
		...options,
	} );

	if ( result.error ) {
		throw createBuildError( `Failed to start ${ command }: ${ result.error.message }` );
	}

	// シグナルで中断された場合は status が null になるため、シグナル名をメッセージに残す。
	if ( result.signal ) {
		throw createBuildError( `${ command } terminated by signal: ${ result.signal }` );
	}

	if ( result.status !== 0 ) {
		throw createBuildError(
			`${ command } exited with code ${ result.status }`,
			typeof result.status === 'number' ? result.status : 1
		);
	}
}

/**
 * git 追跡ファイルだけを指定ディレクトリへコピーする（失敗時は Error を投げる）。
 *
 * 作業ツリーの内容をコピーするため、未コミットの変更も zip に反映される。
 * 追跡ファイルだけを対象にするので、未追跡のファイル（.wp-env.override.json など）は混入しない。
 *
 * @param {string} destDir コピー先ディレクトリ。
 */
function copyTrackedFiles( destDir ) {
	// 追跡ファイルの一覧を取得する（NUL 区切りでパスの特殊文字にも対応）。
	const result = spawnSync( 'git', [ '-C', REPO_ROOT, 'ls-files', '-z' ], {
		encoding: 'utf8',
		maxBuffer: 64 * 1024 * 1024,
	} );

	if ( result.error ) {
		throw createBuildError( `Failed to start git: ${ result.error.message }` );
	}

	if ( result.status !== 0 ) {
		throw createBuildError(
			'Failed to list tracked files',
			typeof result.status === 'number' ? result.status : 1
		);
	}

	const files = result.stdout.split( '\0' ).filter( Boolean );

	for ( const file of files ) {
		const source = path.join( REPO_ROOT, file );

		// 追跡対象でも作業ツリーから削除済みのファイルは存在しないためスキップする。
		if ( ! fs.existsSync( source ) ) {
			continue;
		}

		const dest = path.join( destDir, file );
		fs.mkdirSync( path.dirname( dest ), { recursive: true } );
		fs.copyFileSync( source, dest );
	}
}

/**
 * メインファイルのヘッダから Version の値を取得する（ログ表示用。見つからなければ Error を投げる）。
 *
 * @return {string} プラグインのバージョン。
 */
function getPluginVersion() {
	const mainFilePath = path.join( REPO_ROOT, MAIN_FILE );
	const contents = fs.readFileSync( mainFilePath, 'utf8' );
	const match = contents.match( /^[ \t*]*Version:\s*([^\s]+)/im );

	if ( ! match ) {
		throw createBuildError( `Version header not found: ${ mainFilePath }` );
	}

	return match[ 1 ];
}

/**
 * 前回の出力（配布ディレクトリと zip）を削除する。
 *
 * @param {string} distPackageDir 配布ディレクトリ（dist/vk-chabudai-gaeshi）。
 * @param {string} zipFile        配布用 zip（dist/vk-chabudai-gaeshi.zip）。
 */
function removeOutputs( distPackageDir, zipFile ) {
	fs.rmSync( distPackageDir, { recursive: true, force: true } );
	fs.rmSync( zipFile, { force: true } );
}

/**
 * 配布ディレクトリと配布用 zip を生成する。
 */
function build() {
	const distPackageDir = path.join( DIST_DIR, SLUG );
	const zipFile = path.join( DIST_DIR, `${ SLUG }.zip` );

	// 削除済みのファイルが前回の出力から持ち越されないよう、最初に消しておく。
	removeOutputs( distPackageDir, zipFile );

	const version = getPluginVersion();
	const tempRoot = fs.mkdtempSync( path.join( os.tmpdir(), `${ SLUG }-dist-` ) );
	const workDir = path.join( tempRoot, 'work' );
	const packageRoot = path.join( tempRoot, 'package' );
	const packageDir = path.join( packageRoot, SLUG );
	let succeeded = false;

	console.log( `[dist] === ${ SLUG } ${ version } ===` );

	try {
		console.log( '[dist] Copy tracked files to temporary directory' );
		copyTrackedFiles( workDir );

		console.log( '[dist] Install production Composer dependencies' );
		runCommand(
			'composer',
			[
				'install',
				'--no-dev',
				'--optimize-autoloader',
				'--no-interaction',
				'--no-scripts',
			],
			{ cwd: workDir }
		);

		console.log( '[dist] Apply .distignore' );
		fs.mkdirSync( packageRoot, { recursive: true } );
		runCommand( 'rsync', [
			'-a',
			`--exclude-from=${ path.join( workDir, '.distignore' ) }`,
			`${ workDir }/`,
			`${ packageDir }/`,
		] );

		// zip と同じ中身になるよう、同じ一時ディレクトリから配布ディレクトリへ複製する。
		console.log( '[dist] Copy package directory' );
		fs.mkdirSync( DIST_DIR, { recursive: true } );
		runCommand( 'rsync', [ '-a', `${ packageDir }/`, `${ distPackageDir }/` ] );

		console.log( '[dist] Create zip archive' );
		runCommand( 'zip', [ '-r', '-q', zipFile, SLUG ], { cwd: packageRoot } );

		succeeded = true;
		console.log( `[dist] Created ${ path.relative( REPO_ROOT, distPackageDir ) }/` );
		console.log( `[dist] Created ${ path.relative( REPO_ROOT, zipFile ) }` );
	} finally {
		fs.rmSync( tempRoot, { recursive: true, force: true } );

		// 途中で失敗した場合は、作りかけの出力を配布物と取り違えないよう消しておく。
		if ( ! succeeded ) {
			removeOutputs( distPackageDir, zipFile );
		}
	}
}

// 失敗時はメッセージを出し、終了コードを設定して終える（finally の後片付けを済ませてから終了させる）。
try {
	build();
} catch ( error ) {
	console.error( `[dist] ${ error.message }` );
	process.exitCode = typeof error.exitCode === 'number' ? error.exitCode : 1;
}
