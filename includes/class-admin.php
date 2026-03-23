<?php

namespace WPVectorSearch;

use PHPVectorStore\StoreInterface;
use PHPVectorStore\BM25\Index as BM25Index;

class Admin {

	private StoreInterface $store;
	private BM25Index $bm25;

	public function __construct( StoreInterface $store, BM25Index $bm25 ) {
		$this->store = $store;
		$this->bm25  = $bm25;

		add_action( 'admin_menu', [ $this, 'add_menu' ] );
		add_action( 'admin_init', [ $this, 'register_settings' ] );
		add_action( 'wp_ajax_wpvs_reindex', [ $this, 'ajax_reindex' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
	}

	public function add_menu(): void {
		add_options_page(
			__( 'Vector Search', 'wp-vector-search' ),
			__( 'Vector Search', 'wp-vector-search' ),
			'manage_options',
			'wp-vector-search',
			[ $this, 'render_page' ],
		);
	}

	public function register_settings(): void {
		$fields = [
			'wpvs_dimensions'           => [ 'type' => 'integer', 'default' => 384 ],
			'wpvs_collection'           => [ 'type' => 'string', 'default' => 'posts' ],
			'wpvs_quantized'            => [ 'type' => 'boolean', 'default' => true ],
			'wpvs_search_weight_vector' => [ 'type' => 'number', 'default' => 0.5 ],
			'wpvs_search_weight_text'   => [ 'type' => 'number', 'default' => 0.5 ],
			'wpvs_hybrid_mode'          => [ 'type' => 'string', 'default' => 'rrf' ],
			'wpvs_search_enabled'       => [ 'type' => 'boolean', 'default' => true ],
		];

		foreach ( $fields as $name => $args ) {
			register_setting( 'wpvs_settings', $name, $args );
		}
	}

	public function enqueue_assets( string $hook ): void {
		if ( 'settings_page_wp-vector-search' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'wpvs-admin', WPVS_URL . 'assets/css/admin.css', [], WPVS_VERSION );
	}

	public function render_page(): void {
		$collection = Plugin::collection();
		$stats      = $this->store->stats();
		$bm25_count = $this->bm25->count( $collection );
		$api_key    = get_option( 'wpvs_api_key', '' );

		?>
		<div class="wrap wpvs-admin">
			<h1><?php esc_html_e( 'WP Vector Search', 'wp-vector-search' ); ?></h1>

			<!-- Stats Dashboard -->
			<div class="wpvs-stats">
				<h2><?php esc_html_e( 'Index Statistics', 'wp-vector-search' ); ?></h2>
				<table class="widefat striped">
					<tbody>
						<tr><td><strong><?php esc_html_e( 'Vectors stored', 'wp-vector-search' ); ?></strong></td><td><?php echo esc_html( $stats['total_vectors'] ); ?></td></tr>
						<tr><td><strong><?php esc_html_e( 'BM25 documents', 'wp-vector-search' ); ?></strong></td><td><?php echo esc_html( $bm25_count ); ?></td></tr>
						<tr><td><strong><?php esc_html_e( 'Dimensions', 'wp-vector-search' ); ?></strong></td><td><?php echo esc_html( $stats['dimensions'] ); ?></td></tr>
						<tr><td><strong><?php esc_html_e( 'Storage size', 'wp-vector-search' ); ?></strong></td><td><?php echo esc_html( $stats['memory_mb'] ?? 0 ); ?> MB</td></tr>
						<tr><td><strong><?php esc_html_e( 'Collection', 'wp-vector-search' ); ?></strong></td><td><?php echo esc_html( $collection ); ?></td></tr>
					</tbody>
				</table>
			</div>

			<!-- API Key -->
			<div class="wpvs-api-key">
				<h2><?php esc_html_e( 'API Key', 'wp-vector-search' ); ?></h2>
				<p><?php esc_html_e( 'Use this key in the X-WPVS-API-Key header when pushing embeddings.', 'wp-vector-search' ); ?></p>
				<code><?php echo esc_html( $api_key ); ?></code>
			</div>

			<!-- Settings Form -->
			<form method="post" action="options.php">
				<?php settings_fields( 'wpvs_settings' ); ?>

				<h2><?php esc_html_e( 'Settings', 'wp-vector-search' ); ?></h2>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Vector Dimensions', 'wp-vector-search' ); ?></th>
						<td><input type="number" name="wpvs_dimensions" value="<?php echo esc_attr( get_option( 'wpvs_dimensions', 384 ) ); ?>" min="32" max="4096" /></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Use Quantized Store (4x smaller)', 'wp-vector-search' ); ?></th>
						<td><input type="checkbox" name="wpvs_quantized" value="1" <?php checked( get_option( 'wpvs_quantized', true ) ); ?> /></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Enhance native search', 'wp-vector-search' ); ?></th>
						<td><input type="checkbox" name="wpvs_search_enabled" value="1" <?php checked( get_option( 'wpvs_search_enabled', true ) ); ?> /></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Hybrid Mode', 'wp-vector-search' ); ?></th>
						<td>
							<select name="wpvs_hybrid_mode">
								<option value="rrf" <?php selected( get_option( 'wpvs_hybrid_mode', 'rrf' ), 'rrf' ); ?>>RRF (Reciprocal Rank Fusion)</option>
								<option value="weighted" <?php selected( get_option( 'wpvs_hybrid_mode' ), 'weighted' ); ?>>Weighted</option>
							</select>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Vector Weight', 'wp-vector-search' ); ?></th>
						<td><input type="number" name="wpvs_search_weight_vector" value="<?php echo esc_attr( get_option( 'wpvs_search_weight_vector', 0.5 ) ); ?>" min="0" max="1" step="0.1" /></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Text Weight', 'wp-vector-search' ); ?></th>
						<td><input type="number" name="wpvs_search_weight_text" value="<?php echo esc_attr( get_option( 'wpvs_search_weight_text', 0.5 ) ); ?>" min="0" max="1" step="0.1" /></td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>

			<!-- Reindex -->
			<div class="wpvs-reindex">
				<h2><?php esc_html_e( 'BM25 Text Reindex', 'wp-vector-search' ); ?></h2>
				<p><?php esc_html_e( 'Re-index all published content for BM25 text search.', 'wp-vector-search' ); ?></p>
				<button id="wpvs-reindex-btn" class="button button-secondary"><?php esc_html_e( 'Reindex Now', 'wp-vector-search' ); ?></button>
				<div id="wpvs-reindex-progress" style="display:none;">
					<progress id="wpvs-reindex-bar" max="100" value="0"></progress>
					<span id="wpvs-reindex-status"></span>
				</div>
			</div>

			<!-- API Usage -->
			<div class="wpvs-docs">
				<h2><?php esc_html_e( 'REST API Usage', 'wp-vector-search' ); ?></h2>
				<pre>
# Push a single embedding
curl -X POST <?php echo esc_url( rest_url( 'wp-vector-search/v1/embeddings' ) ); ?> \
  -H "X-WPVS-API-Key: YOUR_KEY" \
  -H "Content-Type: application/json" \
  -d '{"post_id": 123, "vector": [0.1, 0.2, ...]}'

# Batch push
curl -X POST <?php echo esc_url( rest_url( 'wp-vector-search/v1/embeddings/batch' ) ); ?> \
  -H "X-WPVS-API-Key: YOUR_KEY" \
  -H "Content-Type: application/json" \
  -d '{"items": [{"post_id": 123, "vector": [...]}, ...]}'

# Search (public)
curl "<?php echo esc_url( rest_url( 'wp-vector-search/v1/search' ) ); ?>?text=your+query&limit=10"

# Stats
curl -H "X-WPVS-API-Key: YOUR_KEY" <?php echo esc_url( rest_url( 'wp-vector-search/v1/stats' ) ); ?>
				</pre>
			</div>
		</div>

		<script>
		document.getElementById('wpvs-reindex-btn')?.addEventListener('click', function() {
			const btn = this;
			const progress = document.getElementById('wpvs-reindex-progress');
			const bar = document.getElementById('wpvs-reindex-bar');
			const status = document.getElementById('wpvs-reindex-status');

			btn.disabled = true;
			progress.style.display = 'block';

			function batch(offset) {
				fetch(ajaxurl, {
					method: 'POST',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
					body: 'action=wpvs_reindex&offset=' + offset + '&_wpnonce=<?php echo wp_create_nonce( 'wpvs_reindex' ); ?>'
				})
				.then(r => r.json())
				.then(data => {
					if (data.success) {
						const d = data.data;
						const pct = Math.min(100, Math.round(d.offset / d.total * 100));
						bar.value = pct;
						status.textContent = d.indexed + ' indexed (batch ' + Math.ceil(d.offset / 100) + ')';

						if (!d.done) {
							batch(d.offset);
						} else {
							status.textContent = 'Done! ' + d.total + ' posts indexed.';
							btn.disabled = false;
						}
					}
				});
			}

			batch(0);
		});
		</script>
		<?php
	}

	/**
	 * AJAX handler for batch reindex.
	 */
	public function ajax_reindex(): void {
		check_ajax_referer( 'wpvs_reindex' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Unauthorized' );
		}

		$offset  = (int) ( $_POST['offset'] ?? 0 );
		$indexer = new Indexer( $this->store, $this->bm25 );
		$result  = $indexer->bulk_index_text( 100, $offset );

		wp_send_json_success( $result );
	}
}
