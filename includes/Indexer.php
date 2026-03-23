<?php

namespace WPVectorSearch;

use PHPVectorStore\StoreInterface;
use PHPVectorStore\BM25\Index as BM25Index;

class Indexer {

	private StoreInterface $store;
	private BM25Index $bm25;

	public function __construct( StoreInterface $store, BM25Index $bm25 ) {
		$this->store = $store;
		$this->bm25  = $bm25;

		add_action( 'save_post', [ $this, 'on_save_post' ], 20, 2 );
		add_action( 'delete_post', [ $this, 'on_delete_post' ] );
		add_action( 'transition_post_status', [ $this, 'on_status_change' ], 10, 3 );
	}

	/**
	 * Re-index BM25 text when a post is saved.
	 */
	public function on_save_post( int $post_id, \WP_Post $post ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		if ( ! in_array( $post->post_type, Plugin::enabled_post_types(), true ) ) {
			return;
		}

		if ( 'publish' !== $post->post_status ) {
			$this->remove_post( $post_id );
			return;
		}

		$this->index_post( $post_id, $post );
	}

	/**
	 * Remove from index when post is deleted.
	 */
	public function on_delete_post( int $post_id ): void {
		$this->remove_post( $post_id );
	}

	/**
	 * Handle unpublish: remove from index.
	 */
	public function on_status_change( string $new_status, string $old_status, \WP_Post $post ): void {
		if ( 'publish' === $old_status && 'publish' !== $new_status ) {
			$this->remove_post( $post->ID );
		}
	}

	/**
	 * Index a single post's text into BM25.
	 */
	public function index_post( int $post_id, ?\WP_Post $post = null ): void {
		$post = $post ?: get_post( $post_id );
		if ( ! $post ) {
			return;
		}

		$text = $this->extract_text( $post );
		$text = apply_filters( 'wpvs_index_text', $text, $post_id );

		if ( empty( trim( $text ) ) ) {
			return;
		}

		$collection = Plugin::collection();
		$doc_id     = 'post_' . $post_id;

		// Remove old entry first to update cleanly.
		$this->bm25->removeDocument( $collection, $doc_id );

		// Index text for BM25.
		$this->bm25->addDocument( $collection, $doc_id, $text );

		// Update metadata in vector store if embedding already exists.
		if ( $this->store->has( $collection, $doc_id ) ) {
			$existing = $this->store->get( $collection, $doc_id );
			$this->store->set( $collection, $doc_id, $existing['vector'], $this->build_metadata( $post ) );
		}

		// Persist BM25 index.
		$this->bm25->save( Plugin::storage_dir(), $collection );

		do_action( 'wpvs_post_indexed', $post_id, null );
	}

	/**
	 * Remove a post from all indices.
	 */
	public function remove_post( int $post_id ): void {
		$collection = Plugin::collection();
		$doc_id     = 'post_' . $post_id;

		$this->store->remove( $collection, $doc_id );
		$this->store->flush();

		$this->bm25->removeDocument( $collection, $doc_id );
		$this->bm25->save( Plugin::storage_dir(), $collection );
	}

	/**
	 * Bulk re-index BM25 text for all published content.
	 * Returns number of posts indexed.
	 */
	public function bulk_index_text( int $batch_size = 100, int $offset = 0 ): array {
		$collection = Plugin::collection();
		$post_types = Plugin::enabled_post_types();

		$query = new \WP_Query( [
			'post_type'      => $post_types,
			'post_status'    => 'publish',
			'posts_per_page' => $batch_size,
			'offset'         => $offset,
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'no_found_rows'  => false,
		] );

		$indexed = 0;
		foreach ( $query->posts as $post ) {
			$text   = $this->extract_text( $post );
			$text   = apply_filters( 'wpvs_index_text', $text, $post->ID );
			$doc_id = 'post_' . $post->ID;

			if ( ! empty( trim( $text ) ) ) {
				$this->bm25->removeDocument( $collection, $doc_id );
				$this->bm25->addDocument( $collection, $doc_id, $text );
				$indexed++;
			}
		}

		$this->bm25->save( Plugin::storage_dir(), $collection );

		return [
			'indexed' => $indexed,
			'total'   => (int) $query->found_posts,
			'offset'  => $offset + $batch_size,
			'done'    => ( $offset + $batch_size ) >= (int) $query->found_posts,
		];
	}

	/**
	 * Extract searchable text from a post.
	 */
	private function extract_text( \WP_Post $post ): string {
		$parts = [
			$post->post_title,
			wp_strip_all_tags( $post->post_content ),
			$post->post_excerpt,
		];

		// Add taxonomy terms.
		$taxonomies = get_object_taxonomies( $post->post_type, 'names' );
		foreach ( $taxonomies as $tax ) {
			$terms = get_the_terms( $post->ID, $tax );
			if ( $terms && ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					$parts[] = $term->name;
				}
			}
		}

		return implode( ' ', array_filter( $parts ) );
	}

	/**
	 * Build metadata array for a post.
	 */
	public function build_metadata( \WP_Post $post ): array {
		return [
			'post_id'    => $post->ID,
			'post_type'  => $post->post_type,
			'title'      => $post->post_title,
			'url'        => get_permalink( $post->ID ),
			'date'       => $post->post_date,
			'author'     => (int) $post->post_author,
		];
	}
}
