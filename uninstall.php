<?php
/**
 * Uninstall handler — removes all plugin data.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Remove options.
$options = [
	'wpvs_dimensions',
	'wpvs_collection',
	'wpvs_storage_dir',
	'wpvs_quantized',
	'wpvs_search_weight_vector',
	'wpvs_search_weight_text',
	'wpvs_hybrid_mode',
	'wpvs_api_key',
	'wpvs_enabled_post_types',
	'wpvs_search_enabled',
];

foreach ( $options as $opt ) {
	delete_option( $opt );
}

// Remove storage directory.
$dir = wp_upload_dir()['basedir'] . '/wp-vector-search';
if ( is_dir( $dir ) ) {
	$files = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $dir, RecursiveDirectoryIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ( $files as $file ) {
		$file->isDir() ? rmdir( $file->getRealPath() ) : unlink( $file->getRealPath() );
	}
	rmdir( $dir );
}
