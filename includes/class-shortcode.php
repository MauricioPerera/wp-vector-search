<?php

namespace WPVectorSearch;

use PHPVectorStore\HybridSearch;
use PHPVectorStore\BM25\Index as BM25Index;

class Shortcode {

	private HybridSearch $hybrid;
	private BM25Index $bm25;

	public function __construct( HybridSearch $hybrid, BM25Index $bm25 ) {
		$this->hybrid = $hybrid;
		$this->bm25   = $bm25;

		add_shortcode( 'vector_search', [ $this, 'render' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_assets' ] );
	}

	/**
	 * Render the [vector_search] shortcode.
	 */
	public function render( array $atts = [] ): string {
		$atts = shortcode_atts( [
			'placeholder' => __( 'Search...', 'wp-vector-search' ),
			'limit'       => 10,
			'class'       => '',
		], $atts, 'vector_search' );

		$container_class = 'wpvs-search-widget';
		if ( $atts['class'] ) {
			$container_class .= ' ' . esc_attr( $atts['class'] );
		}

		ob_start();
		?>
		<div class="<?php echo esc_attr( $container_class ); ?>"
		     data-limit="<?php echo (int) $atts['limit']; ?>"
		     data-endpoint="<?php echo esc_url( rest_url( 'wp-vector-search/v1/search' ) ); ?>">
			<form class="wpvs-search-form" onsubmit="return false;">
				<input type="text"
				       class="wpvs-search-input"
				       placeholder="<?php echo esc_attr( $atts['placeholder'] ); ?>"
				       autocomplete="off" />
				<button type="submit" class="wpvs-search-button">
					<?php esc_html_e( 'Search', 'wp-vector-search' ); ?>
				</button>
			</form>
			<div class="wpvs-search-results"></div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Enqueue frontend JS when shortcode is present.
	 */
	public function enqueue_assets(): void {
		global $post;

		if ( ! $post || ! has_shortcode( $post->post_content, 'vector_search' ) ) {
			return;
		}

		wp_enqueue_script(
			'wpvs-search',
			WPVS_URL . 'assets/js/search-block.js',
			[],
			WPVS_VERSION,
			true,
		);

		wp_localize_script( 'wpvs-search', 'wpvsConfig', [
			'endpoint' => rest_url( 'wp-vector-search/v1/search' ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
		] );
	}
}
