<?php

namespace WPVectorSearch;

use PHPVectorStore\StoreInterface;
use PHPVectorStore\HybridSearch;
use PHPVectorStore\BM25\Index as BM25Index;

class Search {

	private StoreInterface $store;
	private BM25Index $bm25;
	private HybridSearch $hybrid;

	public function __construct( StoreInterface $store, BM25Index $bm25, HybridSearch $hybrid ) {
		$this->store  = $store;
		$this->bm25   = $bm25;
		$this->hybrid = $hybrid;

		if ( get_option( 'wpvs_search_enabled', true ) ) {
			add_filter( 'pre_get_posts', [ $this, 'enhance_search' ], 10 );
		}
	}

	/**
	 * Enhance the main search query with BM25/hybrid results.
	 */
	public function enhance_search( \WP_Query $query ): void {
		if ( is_admin() || ! $query->is_search() || ! $query->is_main_query() ) {
			return;
		}

		$search_term = $query->get( 's' );
		if ( empty( $search_term ) ) {
			return;
		}

		$collection = Plugin::collection();
		$limit      = (int) $query->get( 'posts_per_page' ) ?: 10;
		$paged      = max( 1, (int) $query->get( 'paged' ) );

		// Fetch more results to allow pagination.
		$fetch_limit = $limit * $paged + $limit;

		// Check if a vector was passed (for hybrid search via JS frontend).
		$vector = $this->get_query_vector();

		if ( $vector ) {
			// Hybrid search: vector + BM25.
			$results = $this->hybrid->search( $collection, $vector, $search_term, $fetch_limit, [
				'vectorWeight' => (float) get_option( 'wpvs_search_weight_vector', 0.5 ),
				'textWeight'   => (float) get_option( 'wpvs_search_weight_text', 0.5 ),
			] );
		} else {
			// BM25-only search.
			$bm25_results = $this->bm25->search( $collection, $search_term, $fetch_limit );
			$results      = $bm25_results;
		}

		if ( empty( $results ) ) {
			return; // Fall back to WordPress default search.
		}

		// Extract post IDs from doc IDs (format: "post_123").
		$post_ids = [];
		foreach ( $results as $r ) {
			$id = $r['id'];
			if ( str_starts_with( $id, 'post_' ) ) {
				$post_ids[] = (int) substr( $id, 5 );
			}
		}

		if ( empty( $post_ids ) ) {
			return;
		}

		// Override the query to use our ordered results.
		$query->set( 's', '' ); // Remove search term to prevent WP's own search.
		$query->set( 'post__in', $post_ids );
		$query->set( 'orderby', 'post__in' );

		// Store original search term for display.
		$query->set( 'wpvs_original_search', $search_term );

		// Re-add search term to query_vars for theme compatibility.
		add_filter( 'get_search_query', function () use ( $search_term ) {
			return $search_term;
		} );

		do_action( 'wpvs_search_performed', $search_term, $results );
	}

	/**
	 * Get vector from request if provided (for hybrid search).
	 *
	 * @return float[]|null
	 */
	private function get_query_vector(): ?array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$raw = $_GET['wpvs_vector'] ?? $_POST['wpvs_vector'] ?? null;

		if ( ! $raw ) {
			return null;
		}

		if ( is_string( $raw ) ) {
			$vector = json_decode( $raw, true );
		} else {
			$vector = $raw;
		}

		if ( ! is_array( $vector ) || empty( $vector ) ) {
			return null;
		}

		return array_map( 'floatval', $vector );
	}
}
