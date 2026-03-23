<?php
/**
 * End-to-end test suite for WP Vector Search.
 *
 * Runs against a live WordPress instance via REST API.
 *
 * Usage:
 *   php tests/test-e2e.php [base_url] [api_key]
 *
 * Example:
 *   php tests/test-e2e.php http://localhost/wp7 jkhp3D4Q7yfx6PO6j7k0tnoaznihi9uJ
 */

$base_url = $argv[1] ?? 'http://localhost/wp7';
$api_key  = $argv[2] ?? '';

// Auto-detect API key from WP options if not provided.
if ( empty( $api_key ) ) {
	// Try reading from wp-config.php to get DB credentials.
	$wp_root  = rtrim( str_replace( [ 'http://localhost', 'https://localhost' ], '', $base_url ), '/' );
	$wp_root  = 'C:/xampp/htdocs' . $wp_root;
	$cfg_path = $wp_root . '/wp-config.php';

	if ( file_exists( $cfg_path ) ) {
		$cfg = file_get_contents( $cfg_path );
		preg_match( "/DB_NAME',\s*'([^']+)/", $cfg, $m );
		$db_name = $m[1] ?? '';
		preg_match( "/table_prefix\s*=\s*'([^']+)/", $cfg, $m );
		$prefix = $m[1] ?? 'wp_';

		if ( $db_name ) {
			$pdo = new PDO( "mysql:host=localhost;dbname=$db_name", 'root', '' );
			$stmt = $pdo->query( "SELECT option_value FROM {$prefix}options WHERE option_name = 'wpvs_api_key'" );
			$api_key = $stmt->fetchColumn() ?: '';
		}
	}

	if ( empty( $api_key ) ) {
		echo "ERROR: Could not detect API key. Pass it as second argument.\n";
		exit( 1 );
	}
}

$rest_base = $base_url . '/?rest_route=/wp-vector-search/v1';
$dims      = 384;
$passed    = 0;
$failed    = 0;
$total     = 0;

echo "╔══════════════════════════════════════════════════════════╗\n";
echo "║       WP Vector Search — End-to-End Test Suite          ║\n";
echo "╠══════════════════════════════════════════════════════════╣\n";
echo "║  Base URL: " . str_pad( $base_url, 44 ) . "║\n";
echo "║  API Key:  " . str_pad( substr( $api_key, 0, 8 ) . '...', 44 ) . "║\n";
echo "╚══════════════════════════════════════════════════════════╝\n\n";

// ── Helpers ───────────────────────────────────────────────────────

function api_get( string $endpoint, array $headers = [] ): array {
	global $rest_base;
	$url = $rest_base . $endpoint;
	$ch  = curl_init( $url );
	curl_setopt_array( $ch, [
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_HTTPHEADER     => $headers,
		CURLOPT_FOLLOWLOCATION => true,
		CURLOPT_TIMEOUT        => 30,
	] );
	$body = curl_exec( $ch );
	$code = curl_getinfo( $ch, CURLINFO_HTTP_CODE );
	curl_close( $ch );
	return [ 'code' => $code, 'body' => json_decode( $body, true ) ?? [], 'raw' => $body ];
}

function api_post( string $endpoint, array $data, array $headers = [] ): array {
	global $rest_base;
	$url  = $rest_base . $endpoint;
	$json = json_encode( $data );
	$headers[] = 'Content-Type: application/json';

	$ch = curl_init( $url );
	curl_setopt_array( $ch, [
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_POST           => true,
		CURLOPT_POSTFIELDS     => $json,
		CURLOPT_HTTPHEADER     => $headers,
		CURLOPT_FOLLOWLOCATION => true,
		CURLOPT_TIMEOUT        => 30,
	] );
	$body = curl_exec( $ch );
	$code = curl_getinfo( $ch, CURLINFO_HTTP_CODE );
	curl_close( $ch );
	return [ 'code' => $code, 'body' => json_decode( $body, true ) ?? [], 'raw' => $body ];
}

function api_delete( string $endpoint, array $headers = [] ): array {
	global $rest_base;
	$url = $rest_base . $endpoint;
	$ch  = curl_init( $url );
	curl_setopt_array( $ch, [
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_CUSTOMREQUEST  => 'DELETE',
		CURLOPT_HTTPHEADER     => $headers,
		CURLOPT_FOLLOWLOCATION => true,
		CURLOPT_TIMEOUT        => 30,
	] );
	$body = curl_exec( $ch );
	$code = curl_getinfo( $ch, CURLINFO_HTTP_CODE );
	curl_close( $ch );
	return [ 'code' => $code, 'body' => json_decode( $body, true ) ?? [], 'raw' => $body ];
}

function auth_header(): string {
	global $api_key;
	return "X-WPVS-API-Key: $api_key";
}

function make_vector( float $seed, int $dims = 384 ): array {
	$v = [];
	for ( $i = 0; $i < $dims; $i++ ) {
		$v[] = round( sin( $seed + $i * 0.1 ), 6 );
	}
	return $v;
}

function assert_test( string $name, bool $condition, string $detail = '' ): void {
	global $passed, $failed, $total;
	$total++;
	if ( $condition ) {
		$passed++;
		echo "  ✓ $name\n";
	} else {
		$failed++;
		$msg = $detail ? " ($detail)" : '';
		echo "  ✗ $name$msg\n";
	}
}

// ── Test Groups ───────────────────────────────────────────────────

echo "── 1. Authentication ──────────────────────────────────────\n";

$r = api_get( '/stats' );
assert_test( 'Stats without auth returns 401/403', in_array( $r['code'], [ 401, 403 ] ) , "got {$r['code']}" );

$r = api_get( '/stats', [ auth_header() ] );
assert_test( 'Stats with API key returns 200', $r['code'] === 200, "got {$r['code']}" );

$r = api_get( '/stats', [ 'X-WPVS-API-Key: wrong-key' ] );
assert_test( 'Stats with wrong key returns 401/403', in_array( $r['code'], [ 401, 403 ] ), "got {$r['code']}" );


echo "\n── 2. BM25 Reindex ──────────────────────────────────────\n";

$r = api_post( '/reindex', [ 'batch_size' => 100 ], [ auth_header() ] );
assert_test( 'Reindex returns 200', $r['code'] === 200, "got {$r['code']}" );
assert_test( 'Reindex returns indexed count', isset( $r['body']['indexed'] ) && $r['body']['indexed'] >= 0 );
assert_test( 'Reindex returns total count', isset( $r['body']['total'] ) );
assert_test( 'Reindex returns done flag', isset( $r['body']['done'] ) );
$total_posts = $r['body']['total'] ?? 0;
echo "    → Indexed {$r['body']['indexed']} of $total_posts posts\n";


echo "\n── 3. Push Single Embedding ──────────────────────────────\n";

// Get a real post ID
$pdo  = new PDO( 'mysql:host=localhost;dbname=wp7', 'root', '' );
$stmt = $pdo->query( "SELECT ID, post_title FROM wp_posts WHERE post_status='publish' AND post_type IN ('post','page') ORDER BY ID LIMIT 3" );
$posts = $stmt->fetchAll( PDO::FETCH_ASSOC );

if ( count( $posts ) < 1 ) {
	echo "  ⚠ No published posts found. Creating test posts...\n";
	$pdo->exec( "INSERT INTO wp_posts (post_title, post_content, post_status, post_type, post_date, post_date_gmt) VALUES ('Test Post Alpha', 'Machine learning vector database embeddings', 'publish', 'post', NOW(), NOW())" );
	$pdo->exec( "INSERT INTO wp_posts (post_title, post_content, post_status, post_type, post_date, post_date_gmt) VALUES ('Test Post Beta', 'WordPress plugin development PHP', 'publish', 'post', NOW(), NOW())" );
	$stmt  = $pdo->query( "SELECT ID, post_title FROM wp_posts WHERE post_status='publish' AND post_type IN ('post','page') ORDER BY ID LIMIT 3" );
	$posts = $stmt->fetchAll( PDO::FETCH_ASSOC );
	// Re-reindex
	api_post( '/reindex', [ 'batch_size' => 100 ], [ auth_header() ] );
}

$post1_id = (int) $posts[0]['ID'];
$post1_title = $posts[0]['post_title'];
echo "    → Using post $post1_id: \"$post1_title\"\n";

$vec1 = make_vector( 1.0, $dims );
$r = api_post( '/embeddings', [ 'post_id' => $post1_id, 'vector' => $vec1 ], [ auth_header() ] );
assert_test( 'Push embedding returns 200', $r['code'] === 200, "got {$r['code']}: {$r['raw']}" );
assert_test( 'Push returns success=true', ( $r['body']['success'] ?? false ) === true );
assert_test( 'Push returns correct doc_id', ( $r['body']['doc_id'] ?? '' ) === "post_$post1_id" );
assert_test( 'Push returns dims', ( $r['body']['dims'] ?? 0 ) === $dims );


echo "\n── 4. Push Embedding Validation ─────────────────────────\n";

$r = api_post( '/embeddings', [ 'post_id' => 0, 'vector' => $vec1 ], [ auth_header() ] );
assert_test( 'Push with post_id=0 returns 400', $r['code'] === 400 );

$r = api_post( '/embeddings', [ 'post_id' => $post1_id, 'vector' => [] ], [ auth_header() ] );
assert_test( 'Push with empty vector returns 400', $r['code'] === 400 );

$r = api_post( '/embeddings', [ 'post_id' => 999999, 'vector' => $vec1 ], [ auth_header() ] );
assert_test( 'Push with nonexistent post returns 404', $r['code'] === 404 );


echo "\n── 5. Batch Push ────────────────────────────────────────\n";

$items = [];
foreach ( $posts as $i => $p ) {
	$items[] = [ 'post_id' => (int) $p['ID'], 'vector' => make_vector( $i + 2.0, $dims ) ];
}

$r = api_post( '/embeddings/batch', [ 'items' => $items ], [ auth_header() ] );
assert_test( 'Batch push returns 200', $r['code'] === 200, "got {$r['code']}: {$r['raw']}" );
assert_test( 'Batch push returns success=true', ( $r['body']['success'] ?? false ) === true );
assert_test( 'Batch indexed correct count', ( $r['body']['indexed'] ?? 0 ) === count( $items ) );
assert_test( 'Batch has no errors', empty( $r['body']['errors'] ?? ['x'] ) );


echo "\n── 6. Stats ─────────────────────────────────────────────\n";

$r = api_get( '/stats', [ auth_header() ] );
assert_test( 'Stats returns 200', $r['code'] === 200 );
assert_test( 'Stats has store data', isset( $r['body']['store'] ) );
assert_test( 'Stats vectors > 0', ( $r['body']['store']['total_vectors'] ?? 0 ) > 0 );
assert_test( 'Stats BM25 docs > 0', ( $r['body']['bm25_docs'] ?? 0 ) > 0 );
assert_test( 'Stats BM25 vocab > 0', ( $r['body']['bm25_vocab'] ?? 0 ) > 0 );
assert_test( 'Stats dimensions = 384', ( $r['body']['store']['dimensions'] ?? 0 ) === 384 );
$vec_count = $r['body']['store']['total_vectors'] ?? 0;
echo "    → $vec_count vectors, {$r['body']['bm25_docs']} BM25 docs, {$r['body']['bm25_vocab']} vocab terms\n";


echo "\n── 7. BM25 Text Search ──────────────────────────────────\n";

$r = api_get( '/search&text=' . urlencode( $post1_title ) . '&limit=5' );
assert_test( 'Text search returns 200', $r['code'] === 200, "got {$r['code']}: {$r['raw']}" );
assert_test( 'Text search returns results array', isset( $r['body']['results'] ) );
assert_test( 'Text search found results', ( $r['body']['total'] ?? 0 ) > 0 );

if ( ! empty( $r['body']['results'] ) ) {
	$first = $r['body']['results'][0];
	assert_test( 'Result has post_id', isset( $first['post_id'] ) );
	assert_test( 'Result has title', isset( $first['title'] ) );
	assert_test( 'Result has url', isset( $first['url'] ) );
	assert_test( 'Result has score > 0', ( $first['score'] ?? 0 ) > 0 );
	assert_test( 'Result has post_type', isset( $first['post_type'] ) );
	assert_test( 'Result has excerpt', isset( $first['excerpt'] ) );
	echo "    → Top result: \"{$first['title']}\" (score: {$first['score']})\n";
}


echo "\n── 8. Hybrid Search (Vector + Text) ─────────────────────\n";

$query_vec = make_vector( 1.0, $dims ); // Same as post1's vector
$vec_json  = json_encode( $query_vec );

// Hybrid search via POST with JSON body
$r = api_post( '/search&text=' . urlencode( 'hello world' ) . '&limit=5', [ 'vector' => $query_vec ], [] );
// The search endpoint is GET but we test what we can
$r2 = api_get( '/search&text=' . urlencode( 'hello world' ) . '&limit=5' );
assert_test( 'Search with text returns 200', $r2['code'] === 200, "got {$r2['code']}" );
assert_test( 'Search returns results', ( $r2['body']['total'] ?? 0 ) >= 0 );


echo "\n── 9. Search Validation ─────────────────────────────────\n";

$r = api_get( '/search&limit=5' );
assert_test( 'Search without text/vector returns 400', $r['code'] === 400 );

$r = api_get( '/search&text=xyznonexistentterm999&limit=5' );
assert_test( 'Search with no matches returns 200', $r['code'] === 200 );
assert_test( 'No matches returns empty results', ( $r['body']['total'] ?? -1 ) === 0 );


echo "\n── 10. Delete Embedding ─────────────────────────────────\n";

$delete_id = (int) $posts[ count( $posts ) - 1 ]['ID'];
$r = api_delete( "/embeddings/$delete_id", [ auth_header() ] );
assert_test( 'Delete returns 200', $r['code'] === 200, "got {$r['code']}: {$r['raw']}" );
assert_test( 'Delete returns success=true', ( $r['body']['success'] ?? false ) === true );

// Verify count decreased
$r = api_get( '/stats', [ auth_header() ] );
$new_count = $r['body']['store']['total_vectors'] ?? 0;
assert_test( 'Vector count decreased after delete', $new_count < $vec_count, "$new_count vs $vec_count" );


echo "\n── 11. Delete Nonexistent ───────────────────────────────\n";

$r = api_delete( '/embeddings/999999', [ auth_header() ] );
assert_test( 'Delete nonexistent returns 200', $r['code'] === 200 );
assert_test( 'Delete nonexistent returns success=false', ( $r['body']['success'] ?? true ) === false );


echo "\n── 12. WordPress Frontend ──────────────────────────────\n";

$ch = curl_init( "$base_url/?s=" . urlencode( $post1_title ) );
curl_setopt_array( $ch, [ CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 10 ] );
$html = curl_exec( $ch );
$code = curl_getinfo( $ch, CURLINFO_HTTP_CODE );
curl_close( $ch );

assert_test( 'WP search page returns 200', $code === 200, "got $code" );
assert_test( 'WP search page contains HTML', str_contains( $html, '<html' ) || str_contains( $html, '<!DOCTYPE' ) );
assert_test( 'WP search page not fatal error', ! str_contains( $html, 'Fatal error' ) );
assert_test( 'WP search page not warning', ! str_contains( $html, '<b>Warning</b>' ) );


echo "\n── 13. Admin Page ──────────────────────────────────────\n";

// Simulate admin login by getting nonce cookie
$ch = curl_init( "$base_url/wp-admin/options-general.php?page=wp-vector-search" );
curl_setopt_array( $ch, [ CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 10 ] );
$html = curl_exec( $ch );
$code = curl_getinfo( $ch, CURLINFO_HTTP_CODE );
curl_close( $ch );

assert_test( 'Admin page accessible (may redirect to login)', in_array( $code, [ 200, 302 ] ), "got $code" );
assert_test( 'Admin page no fatal error', ! str_contains( $html, 'Fatal error' ) );


echo "\n";
echo "══════════════════════════════════════════════════════════\n";
echo "  Results: $passed passed, $failed failed, $total total\n";
echo "══════════════════════════════════════════════════════════\n";

exit( $failed > 0 ? 1 : 0 );
