<?php

namespace WPVectorSearch;

use PHPVectorStore\StoreInterface;
use PHPVectorStore\BM25\Index as BM25Index;

class RestAPI {

	private StoreInterface $store;
	private BM25Index $bm25;

	private const NAMESPACE = 'wp-vector-search/v1';

	public function __construct( StoreInterface $store, BM25Index $bm25 ) {
		$this->store = $store;
		$this->bm25  = $bm25;

		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function register_routes(): void {
		register_rest_route( self::NAMESPACE, '/embeddings', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'push_embedding' ],
			'permission_callback' => [ $this, 'check_auth' ],
		] );

		register_rest_route( self::NAMESPACE, '/embeddings/batch', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'push_embeddings_batch' ],
			'permission_callback' => [ $this, 'check_auth' ],
		] );

		register_rest_route( self::NAMESPACE, '/embeddings/(?P<post_id>\d+)', [
			'methods'             => 'DELETE',
			'callback'            => [ $this, 'delete_embedding' ],
			'permission_callback' => [ $this, 'check_auth' ],
		] );

		register_rest_route( self::NAMESPACE, '/search', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'search' ],
			'permission_callback' => '__return_true',
		] );

		register_rest_route( self::NAMESPACE, '/stats', [
			'methods'             => 'GET',
			'callback'            => [ $this, 'stats' ],
			'permission_callback' => [ $this, 'check_auth' ],
		] );

		register_rest_route( self::NAMESPACE, '/reindex', [
			'methods'             => 'POST',
			'callback'            => [ $this, 'reindex_bm25' ],
			'permission_callback' => [ $this, 'check_auth' ],
		] );
	}

	/**
	 * Auth: check API key or manage_options capability.
	 */
	public function check_auth( \WP_REST_Request $request ): bool {
		// Check capability first.
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}

		// Check API key.
		$api_key = get_option( 'wpvs_api_key', '' );
		if ( empty( $api_key ) ) {
			return false;
		}

		$provided = $request->get_header( 'X-WPVS-API-Key' )
			?? $request->get_param( 'api_key' );

		return $provided === $api_key;
	}

	/**
	 * POST /embeddings — Push a single embedding.
	 */
	public function push_embedding( \WP_REST_Request $request ): \WP_REST_Response {
		$post_id = (int) $request->get_param( 'post_id' );
		$vector  = $request->get_param( 'vector' );

		if ( ! $post_id || ! is_array( $vector ) || empty( $vector ) ) {
			return new \WP_REST_Response( [ 'error' => 'post_id and vector are required.' ], 400 );
		}

		$post = get_post( $post_id );
		if ( ! $post ) {
			return new \WP_REST_Response( [ 'error' => 'Post not found.' ], 404 );
		}

		$collection = Plugin::collection();
		$doc_id     = 'post_' . $post_id;
		$indexer    = new Indexer( $this->store, $this->bm25 );
		$metadata   = $indexer->build_metadata( $post );

		$this->store->set( $collection, $doc_id, array_map( 'floatval', $vector ), $metadata );
		$this->store->flush();

		do_action( 'wpvs_post_indexed', $post_id, $vector );

		return new \WP_REST_Response( [
			'success' => true,
			'doc_id'  => $doc_id,
			'dims'    => count( $vector ),
		] );
	}

	/**
	 * POST /embeddings/batch — Push multiple embeddings.
	 */
	public function push_embeddings_batch( \WP_REST_Request $request ): \WP_REST_Response {
		$items = $request->get_param( 'items' );

		if ( ! is_array( $items ) || empty( $items ) ) {
			return new \WP_REST_Response( [ 'error' => 'items array is required.' ], 400 );
		}

		$collection = Plugin::collection();
		$indexer    = new Indexer( $this->store, $this->bm25 );
		$indexed    = 0;
		$errors     = [];

		foreach ( $items as $item ) {
			$post_id = (int) ( $item['post_id'] ?? 0 );
			$vector  = $item['vector'] ?? null;

			if ( ! $post_id || ! is_array( $vector ) ) {
				$errors[] = "Invalid item: post_id=$post_id";
				continue;
			}

			$post = get_post( $post_id );
			if ( ! $post ) {
				$errors[] = "Post not found: $post_id";
				continue;
			}

			$doc_id   = 'post_' . $post_id;
			$metadata = $indexer->build_metadata( $post );

			$this->store->set( $collection, $doc_id, array_map( 'floatval', $vector ), $metadata );
			$indexed++;
		}

		$this->store->flush();

		return new \WP_REST_Response( [
			'success' => true,
			'indexed' => $indexed,
			'errors'  => $errors,
		] );
	}

	/**
	 * DELETE /embeddings/{post_id} — Remove an embedding.
	 */
	public function delete_embedding( \WP_REST_Request $request ): \WP_REST_Response {
		$post_id    = (int) $request->get_param( 'post_id' );
		$collection = Plugin::collection();
		$doc_id     = 'post_' . $post_id;

		$removed = $this->store->remove( $collection, $doc_id );
		$this->store->flush();

		return new \WP_REST_Response( [
			'success' => $removed,
			'doc_id'  => $doc_id,
		] );
	}

	/**
	 * GET /search — Semantic + BM25 search.
	 */
	public function search( \WP_REST_Request $request ): \WP_REST_Response {
		$text   = sanitize_text_field( $request->get_param( 'text' ) ?? '' );
		$vector = $request->get_param( 'vector' );
		$limit  = (int) ( $request->get_param( 'limit' ) ?? 10 );

		$collection = Plugin::collection();

		if ( $vector && is_array( $vector ) ) {
			// Hybrid search.
			$plugin  = Plugin::instance();
			$results = $plugin->hybrid()->search( $collection, array_map( 'floatval', $vector ), $text, $limit, [
				'vectorWeight' => (float) get_option( 'wpvs_search_weight_vector', 0.5 ),
				'textWeight'   => (float) get_option( 'wpvs_search_weight_text', 0.5 ),
			] );
		} elseif ( $text ) {
			// BM25-only search.
			$results = $this->bm25->search( $collection, $text, $limit );
		} else {
			return new \WP_REST_Response( [ 'error' => 'text or vector required.' ], 400 );
		}

		// Enrich results with post data.
		$enriched = [];
		foreach ( $results as $r ) {
			$id = $r['id'];
			if ( str_starts_with( $id, 'post_' ) ) {
				$post_id = (int) substr( $id, 5 );
				$post    = get_post( $post_id );
				if ( $post ) {
					$enriched[] = [
						'post_id'   => $post_id,
						'title'     => $post->post_title,
						'excerpt'   => wp_trim_words( $post->post_excerpt ?: $post->post_content, 30 ),
						'url'       => get_permalink( $post_id ),
						'score'     => $r['score'],
						'post_type' => $post->post_type,
					];
				}
			}
		}

		return new \WP_REST_Response( [
			'results' => $enriched,
			'total'   => count( $enriched ),
		] );
	}

	/**
	 * GET /stats — Store statistics.
	 */
	public function stats( \WP_REST_Request $request ): \WP_REST_Response {
		$collection = Plugin::collection();

		return new \WP_REST_Response( [
			'store'      => $this->store->stats(),
			'bm25_docs'  => $this->bm25->count( $collection ),
			'bm25_vocab' => $this->bm25->vocabularySize( $collection ),
			'collection' => $collection,
		] );
	}

	/**
	 * POST /reindex — Trigger BM25 re-indexing.
	 */
	public function reindex_bm25( \WP_REST_Request $request ): \WP_REST_Response {
		$batch_size = (int) ( $request->get_param( 'batch_size' ) ?? 100 );
		$offset     = (int) ( $request->get_param( 'offset' ) ?? 0 );

		$indexer = new Indexer( $this->store, $this->bm25 );
		$result  = $indexer->bulk_index_text( $batch_size, $offset );

		return new \WP_REST_Response( $result );
	}
}
