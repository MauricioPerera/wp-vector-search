<?php
/**
 * Plugin Name: WP Vector Search
 * Plugin URI:  https://github.com/MauricioPerera/wp-vector-search
 * Description: Enhances WordPress search with vector similarity and BM25 hybrid search. Push embeddings via REST API, get semantic search results.
 * Version:     0.1.0
 * Author:      Mauricio Perera
 * Author URI:  https://github.com/MauricioPerera
 * License:     GPL-2.0-or-later
 * Text Domain: wp-vector-search
 * Requires PHP: 8.1
 */

defined( 'ABSPATH' ) || exit;

define( 'WPVS_VERSION', '0.1.0' );
define( 'WPVS_FILE', __FILE__ );
define( 'WPVS_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPVS_URL', plugin_dir_url( __FILE__ ) );

require_once WPVS_DIR . 'vendor/autoload.php';

register_activation_hook( WPVS_FILE, [ WPVectorSearch\Plugin::class, 'activate' ] );
register_deactivation_hook( WPVS_FILE, [ WPVectorSearch\Plugin::class, 'deactivate' ] );

add_action( 'plugins_loaded', function () {
	WPVectorSearch\Plugin::instance();
} );
