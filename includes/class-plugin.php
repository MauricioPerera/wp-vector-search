<?php

namespace WPVectorSearch;

use PHPVectorStore\StoreInterface;
use PHPVectorStore\VectorStore;
use PHPVectorStore\QuantizedStore;
use PHPVectorStore\HybridSearch;
use PHPVectorStore\HybridMode;
use PHPVectorStore\BM25\Index as BM25Index;

class Plugin {

	private static ?self $instance = null;

	private StoreInterface $store;
	private BM25Index $bm25;
	private HybridSearch $hybrid;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->init_store();
		$this->init_bm25();
		$this->init_hybrid();

		new Indexer( $this->store, $this->bm25 );
		new Search( $this->store, $this->bm25, $this->hybrid );
		new RestAPI( $this->store, $this->bm25 );
		new Shortcode( $this->hybrid, $this->bm25 );

		if ( is_admin() ) {
			new Admin( $this->store, $this->bm25 );
		}
	}

	private function init_store(): void {
		$dir       = self::storage_dir();
		$dims      = (int) get_option( 'wpvs_dimensions', 384 );
		$quantized = (bool) get_option( 'wpvs_quantized', true );

		$this->store = $quantized
			? new QuantizedStore( $dir, $dims )
			: new VectorStore( $dir, $dims );
	}

	private function init_bm25(): void {
		$this->bm25 = new BM25Index();

		$collection = self::collection();
		$dir        = self::storage_dir();

		$this->bm25->load( $dir, $collection );
	}

	private function init_hybrid(): void {
		$mode = get_option( 'wpvs_hybrid_mode', 'rrf' );

		$this->hybrid = new HybridSearch(
			$this->store,
			$this->bm25,
			$mode === 'weighted' ? HybridMode::Weighted : HybridMode::RRF,
		);
	}

	public function store(): StoreInterface {
		return $this->store;
	}

	public function bm25(): BM25Index {
		return $this->bm25;
	}

	public function hybrid(): HybridSearch {
		return $this->hybrid;
	}

	// ── Helpers ────────────────────────────────────────────────────

	public static function storage_dir(): string {
		$dir = get_option( 'wpvs_storage_dir', '' );
		if ( empty( $dir ) ) {
			$dir = wp_upload_dir()['basedir'] . '/wp-vector-search';
		}
		return $dir;
	}

	public static function collection(): string {
		return get_option( 'wpvs_collection', 'posts' );
	}

	public static function enabled_post_types(): array {
		$types = get_option( 'wpvs_enabled_post_types', [] );
		if ( empty( $types ) ) {
			$types = [ 'post', 'page' ];
		}
		return apply_filters( 'wpvs_indexable_post_types', $types );
	}

	// ── Lifecycle ──────────────────────────────────────────────────

	public static function activate(): void {
		$dir = self::storage_dir();
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}

		// Write .htaccess to protect binary files.
		$htaccess = $dir . '/.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			file_put_contents( $htaccess, "Deny from all\n" );
		}

		// Set defaults.
		add_option( 'wpvs_dimensions', 384 );
		add_option( 'wpvs_collection', 'posts' );
		add_option( 'wpvs_quantized', true );
		add_option( 'wpvs_search_weight_vector', 0.5 );
		add_option( 'wpvs_search_weight_text', 0.5 );
		add_option( 'wpvs_hybrid_mode', 'rrf' );
		add_option( 'wpvs_api_key', wp_generate_password( 32, false ) );
		add_option( 'wpvs_search_enabled', true );
		add_option( 'wpvs_enabled_post_types', [ 'post', 'page' ] );
	}

	public static function deactivate(): void {
		// Noop — data preserved for reactivation.
	}
}
