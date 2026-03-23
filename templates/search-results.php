<?php
/**
 * Template: Search results for [vector_search] shortcode.
 *
 * Override by copying this file to your theme:
 *   yourtheme/wp-vector-search/search-results.php
 *
 * Available variables:
 *   $results - array of search results, each with: post_id, title, excerpt, url, score, post_type
 *   $query   - the search query string
 */

defined( 'ABSPATH' ) || exit;

if ( empty( $results ) ) : ?>
	<p class="wpvs-no-results"><?php esc_html_e( 'No results found.', 'wp-vector-search' ); ?></p>
<?php else : ?>
	<ul class="wpvs-results-list">
		<?php foreach ( $results as $result ) : ?>
			<li class="wpvs-result-item">
				<a href="<?php echo esc_url( $result['url'] ); ?>" class="wpvs-result-link">
					<strong class="wpvs-result-title"><?php echo esc_html( $result['title'] ); ?></strong>
				</a>
				<?php if ( ! empty( $result['excerpt'] ) ) : ?>
					<p class="wpvs-result-excerpt"><?php echo esc_html( $result['excerpt'] ); ?></p>
				<?php endif; ?>
				<span class="wpvs-result-meta">
					<?php echo esc_html( $result['post_type'] ); ?> &middot;
					<?php printf( esc_html__( 'Score: %s', 'wp-vector-search' ), esc_html( $result['score'] ) ); ?>
				</span>
			</li>
		<?php endforeach; ?>
	</ul>
<?php endif; ?>
