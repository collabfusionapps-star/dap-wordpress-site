<?php
declare(strict_types=1);

/**
 * Test bootstrap — provides WordPress function stubs and defines
 * constants expected by the source code so classes can be loaded
 * and tested in a standalone PHP environment.
 */

// Define WordPress constants that source code checks for.
if ( ! defined( 'ABSPATH' ) ) {
    define( 'ABSPATH', __DIR__ . '/../' );
}
if ( ! defined( 'WP_DEBUG' ) ) {
    define( 'WP_DEBUG', true );
}
if ( ! defined( 'WPINC' ) ) {
    define( 'WPINC', 'wp-includes' );
}
if ( ! defined( 'WP_CLI' ) ) {
    // Real WP-CLI defines this constant (in addition to the \WP_CLI class
    // stubbed below). Every wp-cli command file in src/ guards against
    // direct access with `if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit; }`
    // — without this, the moment Composer's autoloader touches any of
    // those files (directly, or transitively via class_exists() checks
    // like PerformanceOptimizer::runPerformanceAudit()), the entire test
    // process exits silently with no error, no output, and exit code 0.
    define( 'WP_CLI', true );
}
if ( ! defined( 'WP_CONTENT_DIR' ) ) {
    define( 'WP_CONTENT_DIR', __DIR__ . '/../wp-content' );
}
if ( ! defined( 'WP_CONTENT_URL' ) ) {
    define( 'WP_CONTENT_URL', 'http://example.com/wp-content' );
}
if ( ! defined( 'DB_NAME' ) ) {
    define( 'DB_NAME', 'testdb' );
}
if ( ! defined( 'WP_MEMORY_LIMIT' ) ) {
    define( 'WP_MEMORY_LIMIT', '256M' );
}

if ( ! defined( 'OBJECT' ) ) {
    define( 'OBJECT', 'OBJECT' );
}
if ( ! defined( 'OBJECT_K' ) ) {
    define( 'OBJECT_K', 'OBJECT_K' );
}
if ( ! defined( 'ARRAY_A' ) ) {
    define( 'ARRAY_A', 'ARRAY_A' );
}

$GLOBALS['wp_scripts'] = null;
$GLOBALS['wp_styles']  = null;
$GLOBALS['wpdb']       = null;

/**
 * Registry of WordPress function stubs.
 * Each function returns a sensible default; tests can override.
 */
$GLOBALS['_wp_function_overrides'] = [];

/**
 * Recorded _doing_it_wrong() calls, for tests asserting a guard fired.
 */
$GLOBALS['_doing_it_wrong_calls'] = [];

/**
 * Generic WP function stub.
 */
function _wp_stub( string $name, mixed $default = null ): mixed {
    if ( isset( $GLOBALS['_wp_function_overrides'][ $name ] ) ) {
        $override = $GLOBALS['_wp_function_overrides'][ $name ];
        if ( is_callable( $override ) ) {
            return call_user_func( $override );
        }
        return $override;
    }
    return $default;
}

// ─── Core WordPress function stubs ──────────────────────────────────────

if ( ! function_exists( 'add_action' ) ) {
    function add_action( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): bool {
        return true;
    }
}

if ( ! function_exists( 'add_filter' ) ) {
    function add_filter( string $hook, callable $callback, int $priority = 10, int $accepted_args = 1 ): bool {
        return true;
    }
}

if ( ! function_exists( 'apply_filters' ) ) {
    function apply_filters( string $hook, mixed ...$args ): mixed {
        return $args[0] ?? null;
    }
}

if ( ! function_exists( 'do_action' ) ) {
    function do_action( string $hook, mixed ...$args ): void {
        // no-op
    }
}

if ( ! function_exists( 'did_action' ) ) {
    function did_action( string $hook ): int {
        return 0;
    }
}

if ( ! function_exists( 'has_action' ) ) {
    function has_action( string $hook, callable $callback = null ): int {
        return 0;
    }
}

if ( ! function_exists( 'remove_action' ) ) {
    function remove_action( string $hook, callable $callback, int $priority = 10 ): bool {
        return true;
    }
}

if ( ! function_exists( 'get_bloginfo' ) ) {
    function get_bloginfo( string $key = '', string $filter = 'raw' ): string {
        $defaults = [
            'name'        => 'Test Site',
            'description' => 'Just another WordPress site',
            'url'         => 'http://example.com',
            'wpurl'       => 'http://example.com',
            'email'       => 'admin@example.com',
            'charset'     => 'UTF-8',
            'version'     => '6.0',
            'html'        => '',
            'text_direction' => 'ltr',
        ];
        $value = $defaults[ $key ] ?? '';
        if ( 'raw' === $filter ) {
            return $value;
        }
        return esc_html( $value );
    }
}

if ( ! function_exists( 'home_url' ) ) {
    function home_url( string $path = '', mixed ...$args ): string {
        return 'http://example.com' . ( $path ? '/' . ltrim( $path, '/' ) : '' );
    }
}

if ( ! function_exists( 'site_url' ) ) {
    function site_url( string $path = '', mixed ...$args ): string {
        return 'http://example.com' . ( $path ? '/' . ltrim( $path, '/' ) : '' );
    }
}

if ( ! function_exists( 'admin_url' ) ) {
    function admin_url( string $path = '', mixed ...$args ): string {
        return 'http://example.com/wp-admin' . ( $path ? '/' . ltrim( $path, '/' ) : '' );
    }
}

if ( ! function_exists( 'esc_html' ) ) {
    function esc_html( mixed $text ): string {
        if ( is_string( $text ) ) {
            return htmlspecialchars( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        }
        return (string) $text;
    }
}

if ( ! function_exists( 'esc_attr' ) ) {
    function esc_attr( mixed $text ): string {
        return esc_html( $text );
    }
}

if ( ! function_exists( 'esc_url' ) ) {
    function esc_url( mixed $url ): string {
        return is_string( $url ) ? $url : '';
    }
}

if ( ! function_exists( 'esc_html__' ) ) {
    function esc_html__( string $text, string $domain = 'default' ): string {
        return $text;
    }
}

if ( ! function_exists( 'esc_html_e' ) ) {
    function esc_html_e( string $text, string $domain = 'default' ): void {
        echo $text;
    }
}

if ( ! function_exists( 'wp_json_encode' ) ) {
    function wp_json_encode( mixed $data, int $options = 0, int $depth = 512 ): string|false {
        return json_encode( $data, $options, $depth );
    }
}

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
    function wp_strip_all_tags( string $string, bool $remove_breaks = false ): string {
        $string = preg_replace( '/<script[^>]*>.*?<\/script>/is', '', $string );
        $string = preg_replace( '/<style[^>]*>.*?<\/style>/is', '', $string );
        $string = strip_tags( $string );
        if ( $remove_breaks ) {
            $string = str_replace( [ "\r", "\n", "\t" ], ' ', $string );
        }
        return trim( $string );
    }
}

if ( ! function_exists( 'wp_parse_url' ) ) {
    function wp_parse_url( string $url, int $component = -1 ): mixed {
        $parts = parse_url( $url );
        if ( -1 === $component ) {
            return $parts;
        }
        return $parts[ $component ] ?? null;
    }
}

if ( ! function_exists( 'current_time' ) ) {
    function current_time( string $format = 'timestamp', bool $gmt = false ): mixed {
        if ( 'timestamp' === $format ) {
            return time();
        }
        $time = $gmt ? gmdate( 'c' ) : date( $format );
        return $time;
    }
}

if ( ! function_exists( 'get_option' ) ) {
    function get_option( string $option, mixed $default = false ): mixed {
        if ( isset( $GLOBALS['_wp_function_overrides']['get_option'] ) && is_callable( $GLOBALS['_wp_function_overrides']['get_option'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['get_option'], $option, $default );
        }
        static $options = [];
        return $options[ $option ] ?? $default;
    }
}

if ( ! function_exists( 'update_option' ) ) {
    function update_option( string $option, mixed $value, bool $autoload = true ): bool {
        if ( isset( $GLOBALS['_wp_function_overrides']['update_option'] ) && is_callable( $GLOBALS['_wp_function_overrides']['update_option'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['update_option'], $option, $value, $autoload );
        }
        return true;
    }
}

if ( ! function_exists( 'get_post_meta' ) ) {
    function get_post_meta( int $post_id, string $key = '', bool $single = false ): mixed {
        if ( isset( $GLOBALS['_wp_function_overrides']['get_post_meta'] ) && is_callable( $GLOBALS['_wp_function_overrides']['get_post_meta'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['get_post_meta'], $post_id, $key, $single );
        }
        static $meta = [];
        if ( '' === $key ) {
            return $meta[ $post_id ] ?? [];
        }
        $value = $meta[ $post_id ][ $key ] ?? null;
        if ( $single ) {
            return $value;
        }
        return $value ? [ $value ] : [];
    }
}

if ( ! function_exists( 'update_post_meta' ) ) {
    function update_post_meta( int $post_id, string $meta_key, mixed $meta_value, mixed $prev_value = '' ): int {
        return 1;
    }
}

if ( ! function_exists( 'get_post' ) ) {
    function get_post( mixed $post = null ): ?\WP_Post {
        if ( isset( $GLOBALS['_wp_function_overrides']['get_post'] ) && is_callable( $GLOBALS['_wp_function_overrides']['get_post'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['get_post'], $post );
        }
        if ( $post instanceof \WP_Post ) {
            return $post;
        }
        return null;
    }
}

if ( ! function_exists( 'get_post_type' ) ) {
    function get_post_type( mixed $post = null ): string {
        if ( isset( $GLOBALS['_wp_function_overrides']['get_post_type'] ) && is_callable( $GLOBALS['_wp_function_overrides']['get_post_type'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['get_post_type'], $post );
        }
        if ( $post instanceof \WP_Post ) {
            return $post->post_type;
        }
        return 'post';
    }
}

if ( ! function_exists( 'get_the_title' ) ) {
    function get_the_title( mixed $post = 0 ): string {
        if ( $post instanceof \WP_Post ) {
            return $post->post_title;
        }
        return 'Test Title';
    }
}

if ( ! function_exists( 'get_permalink' ) ) {
    function get_permalink( mixed $post = 0 ): string {
        return 'http://example.com/test-post/';
    }
}

if ( ! function_exists( 'get_the_date' ) ) {
    function get_the_date( string $format = '', mixed $post = null ): string {
        return date( $format ?: 'c' );
    }
}

if ( ! function_exists( 'get_the_modified_date' ) ) {
    function get_the_modified_date( string $format = '', mixed $post = null, bool $gmt = false ): string {
        return date( $format ?: 'c' );
    }
}

if ( ! function_exists( 'get_the_excerpt' ) ) {
    function get_the_excerpt( mixed $post = null ): string {
        return 'Test excerpt.';
    }
}

if ( ! function_exists( 'get_the_author_meta' ) ) {
    function get_the_author_meta( string $field, mixed $user_id = 0 ): string {
        return 'Test Author';
    }
}

if ( ! function_exists( 'has_post_thumbnail' ) ) {
    function has_post_thumbnail( mixed $post = null ): bool {
        return false;
    }
}

if ( ! function_exists( 'get_post_thumbnail_id' ) ) {
    function get_post_thumbnail_id( mixed $post = 0 ): int {
        return 0;
    }
}

if ( ! function_exists( 'wp_get_attachment_image_url' ) ) {
    function wp_get_attachment_image_url( int $attachment_id, string $size = 'full', bool $icon = false ): ?string {
        return 'http://example.com/image.jpg';
    }
}

if ( ! function_exists( 'wp_get_attachment_metadata' ) ) {
    function wp_get_attachment_metadata( int $attachment_id, string $mime = '' ): array {
        return [ 'width' => 1200, 'height' => 630 ];
    }
}

if ( ! function_exists( 'is_singular' ) ) {
    function is_singular( mixed $post_types = '' ): bool {
        return true;
    }
}

if ( ! function_exists( 'is_search' ) ) {
    function is_search(): bool {
        return false;
    }
}

if ( ! function_exists( 'is_author' ) ) {
    function is_author(): bool {
        return false;
    }
}

if ( ! function_exists( 'is_front_page' ) ) {
    function is_front_page(): bool {
        return false;
    }
}

if ( ! function_exists( 'is_home' ) ) {
    function is_home(): bool {
        return false;
    }
}

if ( ! function_exists( 'is_category' ) ) {
    function is_category(): bool {
        return false;
    }
}

if ( ! function_exists( 'get_queried_object' ) ) {
    function get_queried_object(): ?object {
        return null;
    }
}

if ( ! function_exists( 'get_queried_object_id' ) ) {
    function get_queried_object_id(): int {
        return 0;
    }
}

if ( ! function_exists( 'get_search_query' ) ) {
    function get_search_query( bool $escaped = true ): string {
        return 'test';
    }
}

if ( ! function_exists( 'get_search_link' ) ) {
    function get_search_link(): string {
        return 'http://example.com/?s=test';
    }
}

if ( ! function_exists( 'get_category_link' ) ) {
    function get_category_link( mixed $id = 0 ): string {
        return 'http://example.com/category/test/';
    }
}

if ( ! function_exists( 'get_the_category' ) ) {
    function get_the_category( mixed $post = 0 ): array {
        return [];
    }
}

if ( ! function_exists( 'single_cat_title' ) ) {
    function single_cat_title( string $prefix = '', bool $echo = true ): string {
        return $prefix . 'Test Category';
    }
}

if ( ! function_exists( 'wp_get_post_categories' ) ) {
    function wp_get_post_categories( int $post_id, array $args = [] ): array {
        return [];
    }
}

if ( ! function_exists( 'get_user_meta' ) ) {
    function get_user_meta( int $user_id, string $key = '', bool $single = false ): mixed {
        if ( isset( $GLOBALS['_wp_function_overrides']['get_user_meta'] ) && is_callable( $GLOBALS['_wp_function_overrides']['get_user_meta'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['get_user_meta'], $user_id, $key, $single );
        }
        return false;
    }
}

if ( ! function_exists( 'get_author_posts_url' ) ) {
    function get_author_posts_url( int $author_id, string $author_nicename = '', string $author_login = '' ): string {
        return 'http://example.com/author/test/';
    }
}

if ( ! function_exists( 'get_avatar_url' ) ) {
    function get_avatar_url( mixed $id_or_email, array $args = null ): string|false {
        return 'http://example.com/avatar.jpg';
    }
}

if ( ! function_exists( 'get_post_types' ) ) {
    function get_post_types( array $args = [], string $output = 'names', string $operator = 'and' ): array {
        return [ 'post' => 'post', 'page' => 'page' ];
    }
}

if ( ! function_exists( 'get_theme_mod' ) ) {
    function get_theme_mod( string $name, mixed $default = '' ): mixed {
        return $default;
    }
}

if ( ! function_exists( 'wp_remote_get' ) ) {
    function wp_remote_get( string $url, array $args = [] ): mixed {
        if ( isset( $GLOBALS['_wp_function_overrides']['wp_remote_get'] ) && is_callable( $GLOBALS['_wp_function_overrides']['wp_remote_get'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['wp_remote_get'], $url, $args );
        }
        return new \WP_Error( 'http_request_failed', 'No remote access in test environment.' );
    }
}

if ( ! function_exists( 'wp_remote_post' ) ) {
    function wp_remote_post( string $url, array $args = [] ): mixed {
        if ( isset( $GLOBALS['_wp_function_overrides']['wp_remote_post'] ) && is_callable( $GLOBALS['_wp_function_overrides']['wp_remote_post'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['wp_remote_post'], $url, $args );
        }
        return new \WP_Error( 'http_request_failed', 'No remote access in test environment.' );
    }
}

if ( ! function_exists( 'wp_remote_head' ) ) {
    function wp_remote_head( string $url, array $args = [] ): mixed {
        if ( isset( $GLOBALS['_wp_function_overrides']['wp_remote_head'] ) && is_callable( $GLOBALS['_wp_function_overrides']['wp_remote_head'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['wp_remote_head'], $url, $args );
        }
        return new \WP_Error( 'http_request_failed', 'No remote access in test environment.' );
    }
}

if ( ! function_exists( 'wp_remote_retrieve_headers' ) ) {
    function wp_remote_retrieve_headers( mixed $response ): array {
        return [];
    }
}

if ( ! function_exists( 'wp_remote_retrieve_header' ) ) {
    function wp_remote_retrieve_header( mixed $response, string $header ): string {
        if ( is_array( $response ) && isset( $response['headers'][ $header ] ) ) {
            return (string) $response['headers'][ $header ];
        }
        return '';
    }
}

if ( ! function_exists( 'wp_remote_request' ) ) {
    // Unlike wp_remote_get/post/head (which unconditionally return a
    // WP_Error, appropriate for code that must never make a real network
    // call in tests), this honors the override registry so tests can
    // script a specific response sequence — needed to unit-test retry/
    // backoff logic (CloudPanelProvisionerTest) without a real HTTP server.
    function wp_remote_request( string $url, array $args = [] ): mixed {
        if ( isset( $GLOBALS['_wp_function_overrides']['wp_remote_request'] ) && is_callable( $GLOBALS['_wp_function_overrides']['wp_remote_request'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['wp_remote_request'], $url, $args );
        }
        return new \WP_Error( 'http_request_failed', 'No remote access in test environment.' );
    }
}

if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
    function wp_remote_retrieve_response_code( mixed $response ): int {
        if ( is_array( $response ) && isset( $response['response']['code'] ) ) {
            return (int) $response['response']['code'];
        }
        return 200;
    }
}

if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
    function wp_remote_retrieve_body( mixed $response ): string {
        if ( is_array( $response ) && isset( $response['body'] ) ) {
            return (string) $response['body'];
        }
        return '';
    }
}

if ( ! function_exists( 'is_wp_error' ) ) {
    function is_wp_error( mixed $thing ): bool {
        return $thing instanceof \WP_Error;
    }
}

if ( ! function_exists( 'wp_mail' ) ) {
    function wp_mail( string|array $to, string $subject, string $message, array $headers = [], array $attachments = [] ): bool {
        return true;
    }
}

if ( ! function_exists( 'update_field' ) ) {
    function update_field( string $selector, mixed $value, mixed $post_id = false ): bool {
        return true;
    }
}

if ( ! function_exists( 'category_exists' ) ) {
    function category_exists( string|int $cat_name, int $parent = 0 ): int {
        return 0;
    }
}

if ( ! function_exists( 'wp_create_category' ) ) {
    function wp_create_category( string $cat_name, int $parent = 0 ): int {
        return 1;
    }
}

if ( ! function_exists( 'post_exists' ) ) {
    // Signature matches WordPress core's post_exists( $title, $content, $date, $type ):
    // https://developer.wordpress.org/reference/functions/post_exists/ — the previous
    // stub had the 3rd/4th params typed as ($ignore_post_ID, bool $strict), which isn't
    // what core exposes and threw a TypeError under strict_types as soon as a caller
    // passed a post type string as the 4th argument.
    function post_exists( string $title = '', string $content = '', string $date = '', string $type = '' ): int {
        return 0;
    }
}

if ( ! function_exists( 'wp_insert_post' ) ) {
    function wp_insert_post( array $postarr, bool $wp_error = false ): int {
        return 1;
    }
}

if ( ! function_exists( 'wp_update_post' ) ) {
    // Was never stubbed — PageGenerator::generate()'s parent-relationship
    // pass (PageGenerator.php:101) calls this unguarded (no try/catch), but
    // that path was only reachable once get_page_by_path() below got a real
    // stub; before that it silently never got this far.
    function wp_update_post( array|object $postarr = [], bool $wp_error = false ): int {
        $id = is_object( $postarr ) ? ( $postarr->ID ?? 0 ) : ( $postarr['ID'] ?? 0 );
        return (int) $id;
    }
}

if ( ! function_exists( 'get_page_by_path' ) ) {
    function get_page_by_path( string $page_path, string $output = OBJECT, string|array $post_type = 'page' ): ?object {
        return null;
    }
}

// In-memory nav-menu store backing the stubs below — real enough to prove
// idempotency (calling a menu-creation routine twice must not duplicate
// items), which is what DeploymentEngineTest's menu tests rely on. Tests
// that care about isolation reset $GLOBALS['_test_nav_menus'] themselves.
$GLOBALS['_test_nav_menus'] ??= []; // menu_id => [ 'name' => string, 'items' => [ item_id => array ] ]

if ( ! function_exists( 'wp_get_nav_menu_object' ) ) {
    function wp_get_nav_menu_object( string $menu ): object|false {
        foreach ( $GLOBALS['_test_nav_menus'] as $menu_id => $data ) {
            if ( $data['name'] === $menu ) {
                return (object) [ 'term_id' => $menu_id, 'name' => $menu ];
            }
        }
        return false;
    }
}

if ( ! function_exists( 'wp_create_nav_menu' ) ) {
    function wp_create_nav_menu( string $menu_name ): int {
        $menu_id = count( $GLOBALS['_test_nav_menus'] ) + 1;
        $GLOBALS['_test_nav_menus'][ $menu_id ] = [ 'name' => $menu_name, 'items' => [] ];
        return $menu_id;
    }
}

if ( ! function_exists( 'wp_get_nav_menu_items' ) ) {
    function wp_get_nav_menu_items( int $menu ): array|false {
        if ( ! isset( $GLOBALS['_test_nav_menus'][ $menu ] ) ) {
            return false;
        }
        $items = [];
        foreach ( $GLOBALS['_test_nav_menus'][ $menu ]['items'] as $item_id => $item ) {
            $items[] = (object) [
                'ID'        => $item_id,
                'title'     => $item['title'],
                'type'      => $item['type'],
                'object'    => $item['object'],
                'object_id' => $item['object_id'],
                'url'       => $item['url'] ?? '',
            ];
        }
        return $items;
    }
}

if ( ! function_exists( 'wp_update_nav_menu_item' ) ) {
    function wp_update_nav_menu_item( int $menu_id, int $menu_item_db_id, array $menu_item_data ): int {
        if ( ! isset( $GLOBALS['_test_nav_menus'][ $menu_id ] ) ) {
            return 0;
        }
        $item_id = $menu_item_db_id ?: ( count( $GLOBALS['_test_nav_menus'][ $menu_id ]['items'] ) + 1 );
        $GLOBALS['_test_nav_menus'][ $menu_id ]['items'][ $item_id ] = [
            'title'     => $menu_item_data['menu-item-title'] ?? '',
            'type'      => $menu_item_data['menu-item-type'] ?? 'custom',
            'object'    => $menu_item_data['menu-item-object'] ?? '',
            'object_id' => $menu_item_data['menu-item-object-id'] ?? 0,
            'url'       => $menu_item_data['menu-item-url'] ?? '',
        ];
        return $item_id;
    }
}

if ( ! function_exists( 'get_nav_menu_locations' ) ) {
    function get_nav_menu_locations(): array {
        return $GLOBALS['_test_nav_menu_locations'] ?? [];
    }
}

if ( ! function_exists( 'set_theme_mod' ) ) {
    function set_theme_mod( string $name, mixed $value ): void {
        if ( 'nav_menu_locations' === $name ) {
            $GLOBALS['_test_nav_menu_locations'] = $value;
        }
    }
}

if ( ! function_exists( 'is_plugin_active' ) ) {
    function is_plugin_active( string $plugin ): bool {
        return false;
    }
}

if ( ! function_exists( 'shortcode_exists' ) ) {
    function shortcode_exists( string $tag ): bool {
        return false;
    }
}

if ( ! function_exists( 'get_posts' ) ) {
    function get_posts( array $args = [] ): array {
        return [];
    }
}

if ( ! function_exists( 'wp_is_post_revision' ) ) {
    function wp_is_post_revision( int $post_id ): int|false {
        return false;
    }
}

if ( ! function_exists( 'wp_is_post_autosave' ) ) {
    function wp_is_post_autosave( int $post_id ): int|false {
        return false;
    }
}

if ( ! function_exists( 'has_block' ) ) {
    function has_block( string $block_name, mixed $post = null ): bool {
        return false;
    }
}

if ( ! function_exists( 'has_shortcode' ) ) {
    function has_shortcode( string $content, string $shortcode = '' ): bool {
        return false;
    }
}

if ( ! function_exists( 'parse_blocks' ) ) {
    function parse_blocks( string $content ): array {
        return [];
    }
}

if ( ! function_exists( 'get_option' ) ) {
    function get_option( string $option, mixed $default = false ): mixed {
        return $default;
    }
}

if ( ! function_exists( 'set_transient' ) ) {
    function set_transient( string $transient, mixed $value, int|float $expiration = 0 ): bool {
        if ( isset( $GLOBALS['_wp_function_overrides']['set_transient'] ) && is_callable( $GLOBALS['_wp_function_overrides']['set_transient'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['set_transient'], $transient, $value, $expiration );
        }
        $GLOBALS['_test_transients'][ $transient ] = $value;
        return true;
    }
}

if ( ! function_exists( 'get_transient' ) ) {
    function get_transient( string $transient ): mixed {
        if ( isset( $GLOBALS['_wp_function_overrides']['get_transient'] ) && is_callable( $GLOBALS['_wp_function_overrides']['get_transient'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['get_transient'], $transient );
        }
        return $GLOBALS['_test_transients'][ $transient ] ?? false;
    }
}

if ( ! function_exists( 'delete_transient' ) ) {
    function delete_transient( string $transient ): bool {
        unset( $GLOBALS['_test_transients'][ $transient ] );
        return true;
    }
}

if ( ! function_exists( 'maybe_unserialize' ) ) {
    function maybe_unserialize( string $value ) {
        return $value;
    }
}

if ( ! function_exists( 'is_ssl' ) ) {
    function is_ssl(): bool {
        return isset( $_SERVER['HTTPS'] ) && 'on' === strtolower( $_SERVER['HTTPS'] );
    }
}

if ( ! function_exists( 'wp_timezone_string' ) ) {
    function wp_timezone_string(): string {
        return 'UTC';
    }
}

if ( ! function_exists( 'delete_option' ) ) {
    function delete_option( string $option ): bool {
        return true;
    }
}

if ( ! function_exists( 'number_format_i18n' ) ) {
    function number_format_i18n( float $number, int $decimals = 0 ): string {
        return number_format( $number, $decimals );
    }
}

if ( ! function_exists( 'wp_using_ext_object_cache' ) ) {
    function wp_using_ext_object_cache( bool $using = null ): bool {
        return false;
    }
}

if ( ! function_exists( 'is_front_page' ) ) {
    function is_front_page(): bool {
        return false;
    }
}

if ( ! function_exists( 'wp_lazy_loading_enabled' ) ) {
    function wp_lazy_loading_enabled( string $default, string $context ): bool {
        return true;
    }
}

if ( ! function_exists( 'get_attached_file' ) ) {
    function get_attached_file( int $attachment_id, bool $unfiltered = false ): string {
        return '';
    }
}

if ( ! function_exists( 'wp_get_attachment_url' ) ) {
    function wp_get_attachment_url( int $attachment_id ): string {
        return 'http://example.com/image.jpg';
    }
}

if ( ! function_exists( 'get_post_mime_type' ) ) {
    function get_post_mime_type( mixed $post = 0 ): string {
        return 'image/jpeg';
    }
}

if ( ! function_exists( 'clean_post_cache' ) ) {
    function clean_post_cache( int $post_id ): void {}
}

if ( ! function_exists( 'update_post_meta' ) ) {
    function update_post_meta( int $post_id, string $meta_key, mixed $meta_value, mixed $prev_value = '' ): int {
        return 1;
    }
}

if ( ! function_exists( 'wp_parse_url' ) ) {
    function wp_parse_url( string $url, int $component = -1 ): mixed {
        return parse_url( $url, $component );
    }
}

// ─── Stubs that honor $GLOBALS['_wp_function_overrides'] ───────────────
//
// Several test files already set $GLOBALS['_wp_function_overrides'][...]
// expecting a per-test override mechanism (see UserGeneratorTest,
// DeploymentEngineTest), but the corresponding base functions didn't
// exist at all, so every test relying on them fatally errored with
// "Call to undefined function" before the override could ever be
// consulted. These forward their real arguments to the override when one
// is registered (unlike the unused _wp_stub() helper above, which never
// forwarded arguments and would have broken any override expecting them).

if ( ! function_exists( 'wp_get_environment_type' ) ) {
    function wp_get_environment_type(): string {
        if ( isset( $GLOBALS['_wp_function_overrides']['wp_get_environment_type'] ) && is_callable( $GLOBALS['_wp_function_overrides']['wp_get_environment_type'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['wp_get_environment_type'] );
        }
        return 'production';
    }
}

if ( ! function_exists( 'sanitize_title' ) ) {
    function sanitize_title( string $title, string $fallback_title = '', string $context = 'save' ): string {
        if ( isset( $GLOBALS['_wp_function_overrides']['sanitize_title'] ) && is_callable( $GLOBALS['_wp_function_overrides']['sanitize_title'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['sanitize_title'], $title, $fallback_title, $context );
        }
        $title = strtolower( trim( $title ) );
        $title = preg_replace( '/[^a-z0-9]+/', '-', $title );
        $title = trim( $title, '-' );
        return '' !== $title ? $title : $fallback_title;
    }
}

if ( ! function_exists( 'sanitize_user' ) ) {
    function sanitize_user( string $username, bool $strict = false ): string {
        if ( isset( $GLOBALS['_wp_function_overrides']['sanitize_user'] ) && is_callable( $GLOBALS['_wp_function_overrides']['sanitize_user'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['sanitize_user'], $username, $strict );
        }
        $username = wp_strip_all_tags( $username );
        if ( $strict ) {
            $username = preg_replace( '/[^a-zA-Z0-9 _.\-@]/', '', $username );
        }
        return trim( $username );
    }
}

if ( ! function_exists( 'is_email' ) ) {
    function is_email( string $email ): string|bool {
        if ( isset( $GLOBALS['_wp_function_overrides']['is_email'] ) && is_callable( $GLOBALS['_wp_function_overrides']['is_email'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['is_email'], $email );
        }
        return filter_var( $email, FILTER_VALIDATE_EMAIL ) ?: false;
    }
}

if ( ! function_exists( 'username_exists' ) ) {
    function username_exists( string $username ): int|false {
        if ( isset( $GLOBALS['_wp_function_overrides']['username_exists'] ) && is_callable( $GLOBALS['_wp_function_overrides']['username_exists'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['username_exists'], $username );
        }
        return false;
    }
}

if ( ! function_exists( 'email_exists' ) ) {
    function email_exists( string $email ): int|false {
        if ( isset( $GLOBALS['_wp_function_overrides']['email_exists'] ) && is_callable( $GLOBALS['_wp_function_overrides']['email_exists'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['email_exists'], $email );
        }
        return false;
    }
}

if ( ! function_exists( 'wp_insert_user' ) ) {
    function wp_insert_user( array $userdata ): int|\WP_Error {
        if ( isset( $GLOBALS['_wp_function_overrides']['wp_insert_user'] ) && is_callable( $GLOBALS['_wp_function_overrides']['wp_insert_user'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['wp_insert_user'], $userdata );
        }
        return 1;
    }
}

if ( ! function_exists( 'wp_update_user' ) ) {
    function wp_update_user( array $userdata ): int|\WP_Error {
        if ( isset( $GLOBALS['_wp_function_overrides']['wp_update_user'] ) && is_callable( $GLOBALS['_wp_function_overrides']['wp_update_user'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['wp_update_user'], $userdata );
        }
        return (int) ( $userdata['ID'] ?? 1 );
    }
}

if ( ! function_exists( 'get_role' ) ) {
    function get_role( string $role ): ?object {
        if ( isset( $GLOBALS['_wp_function_overrides']['get_role'] ) && is_callable( $GLOBALS['_wp_function_overrides']['get_role'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['get_role'], $role );
        }
        return null;
    }
}

if ( ! function_exists( 'add_role' ) ) {
    function add_role( string $role, string $display_name, array $capabilities = [] ): ?object {
        if ( isset( $GLOBALS['_wp_function_overrides']['add_role'] ) && is_callable( $GLOBALS['_wp_function_overrides']['add_role'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['add_role'], $role, $display_name, $capabilities );
        }
        return null;
    }
}

if ( ! function_exists( 'get_users' ) ) {
    function get_users( array $args = [] ): array {
        if ( isset( $GLOBALS['_wp_function_overrides']['get_users'] ) && is_callable( $GLOBALS['_wp_function_overrides']['get_users'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['get_users'], $args );
        }
        return [];
    }
}

if ( ! function_exists( 'get_plugins' ) ) {
    function get_plugins(): array {
        if ( isset( $GLOBALS['_wp_function_overrides']['get_plugins'] ) && is_callable( $GLOBALS['_wp_function_overrides']['get_plugins'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['get_plugins'] );
        }
        return [];
    }
}

if ( ! function_exists( 'wp_verify_nonce' ) ) {
    function wp_verify_nonce( string $nonce, int|string $action = -1 ): int|bool {
        if ( isset( $GLOBALS['_wp_function_overrides']['wp_verify_nonce'] ) && is_callable( $GLOBALS['_wp_function_overrides']['wp_verify_nonce'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['wp_verify_nonce'], $nonce, $action );
        }
        return false;
    }
}

if ( ! function_exists( 'wp_send_json_error' ) ) {
    function wp_send_json_error( mixed $data = null, ?int $status_code = null ): void {
        if ( isset( $GLOBALS['_wp_function_overrides']['wp_send_json_error'] ) && is_callable( $GLOBALS['_wp_function_overrides']['wp_send_json_error'] ) ) {
            call_user_func( $GLOBALS['_wp_function_overrides']['wp_send_json_error'], $data, $status_code );
        }
    }
}

if ( ! function_exists( 'wp_send_json_success' ) ) {
    function wp_send_json_success( mixed $data = null, ?int $status_code = null ): void {
        if ( isset( $GLOBALS['_wp_function_overrides']['wp_send_json_success'] ) && is_callable( $GLOBALS['_wp_function_overrides']['wp_send_json_success'] ) ) {
            call_user_func( $GLOBALS['_wp_function_overrides']['wp_send_json_success'], $data, $status_code );
        }
    }
}

if ( ! function_exists( 'wp_reset_postdata' ) ) {
    function wp_reset_postdata(): void {
        if ( isset( $GLOBALS['_wp_function_overrides']['wp_reset_postdata'] ) && is_callable( $GLOBALS['_wp_function_overrides']['wp_reset_postdata'] ) ) {
            call_user_func( $GLOBALS['_wp_function_overrides']['wp_reset_postdata'] );
        }
    }
}

if ( ! function_exists( 'wp_add_inline_script' ) ) {
    function wp_add_inline_script( string $handle, string $data, string $position = 'after' ): bool {
        if ( isset( $GLOBALS['_wp_function_overrides']['wp_add_inline_script'] ) && is_callable( $GLOBALS['_wp_function_overrides']['wp_add_inline_script'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['wp_add_inline_script'], $handle, $data, $position );
        }
        return true;
    }
}

if ( ! function_exists( 'wp_set_post_categories' ) ) {
    function wp_set_post_categories( int $post_id, array $categories = [], bool $append = false ): array|false {
        if ( isset( $GLOBALS['_wp_function_overrides']['wp_set_post_categories'] ) && is_callable( $GLOBALS['_wp_function_overrides']['wp_set_post_categories'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['wp_set_post_categories'], $post_id, $categories, $append );
        }
        return $categories;
    }
}

if ( ! function_exists( 'get_locale' ) ) {
    function get_locale(): string {
        if ( isset( $GLOBALS['_wp_function_overrides']['get_locale'] ) && is_callable( $GLOBALS['_wp_function_overrides']['get_locale'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['get_locale'] );
        }
        return 'en_US';
    }
}

if ( ! function_exists( 'plugins_api' ) ) {
    function plugins_api( string $action, array|object $args = [] ): mixed {
        if ( isset( $GLOBALS['_wp_function_overrides']['plugins_api'] ) && is_callable( $GLOBALS['_wp_function_overrides']['plugins_api'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['plugins_api'], $action, $args );
        }
        return new \WP_Error( 'plugins_api_failed', 'No remote access in test environment.' );
    }
}

if ( ! function_exists( 'media_sideload_image' ) ) {
    function media_sideload_image( string $file, int $post_id = 0, ?string $desc = null, string $return_type = 'html' ): mixed {
        if ( isset( $GLOBALS['_wp_function_overrides']['media_sideload_image'] ) && is_callable( $GLOBALS['_wp_function_overrides']['media_sideload_image'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['media_sideload_image'], $file, $post_id, $desc, $return_type );
        }
        return new \WP_Error( 'media_sideload_failed', 'No remote access in test environment.' );
    }
}

if ( ! function_exists( 'download_url' ) ) {
    function download_url( string $url, int $timeout_seconds = 300, bool $signature_soft_fail = false ): string|\WP_Error {
        if ( isset( $GLOBALS['_wp_function_overrides']['download_url'] ) && is_callable( $GLOBALS['_wp_function_overrides']['download_url'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['download_url'], $url, $timeout_seconds, $signature_soft_fail );
        }
        return new \WP_Error( 'http_request_failed', 'No remote access in test environment.' );
    }
}

if ( ! function_exists( 'media_handle_sideload' ) ) {
    function media_handle_sideload( array $file_array, int $post_id = 0, ?string $desc = null, array $post_data = [] ): int|\WP_Error {
        if ( isset( $GLOBALS['_wp_function_overrides']['media_handle_sideload'] ) && is_callable( $GLOBALS['_wp_function_overrides']['media_handle_sideload'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['media_handle_sideload'], $file_array, $post_id, $desc, $post_data );
        }
        return new \WP_Error( 'media_handle_sideload_failed', 'No remote access in test environment.' );
    }
}

if ( ! function_exists( 'wp_basename' ) ) {
    function wp_basename( string $path, string $suffix = '' ): string {
        return basename( $path, $suffix );
    }
}

if ( ! function_exists( 'sanitize_file_name' ) ) {
    function sanitize_file_name( string $filename ): string {
        if ( isset( $GLOBALS['_wp_function_overrides']['sanitize_file_name'] ) && is_callable( $GLOBALS['_wp_function_overrides']['sanitize_file_name'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['sanitize_file_name'], $filename );
        }
        return preg_replace( '/[^a-zA-Z0-9._-]/', '-', $filename ) ?? $filename;
    }
}

if ( ! function_exists( 'set_post_thumbnail' ) ) {
    function set_post_thumbnail( mixed $post, int $thumbnail_id ): bool {
        if ( isset( $GLOBALS['_wp_function_overrides']['set_post_thumbnail'] ) && is_callable( $GLOBALS['_wp_function_overrides']['set_post_thumbnail'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['set_post_thumbnail'], $post, $thumbnail_id );
        }
        return true;
    }
}

if ( ! class_exists( '\WP_Upgrader' ) ) {
    class WP_Upgrader {}
}

if ( ! class_exists( '\Plugin_Upgrader' ) ) {
    class Plugin_Upgrader extends WP_Upgrader {
        public function __construct( mixed $skin = null ) {}
        public function install( string $package ): mixed { return false; }
    }
}

if ( ! class_exists( '\Automatic_Upgrader_Skin' ) ) {
    class Automatic_Upgrader_Skin {}
}

if ( ! function_exists( 'get_taxonomies' ) ) {
    function get_taxonomies( array $args = [], string $output = 'names' ): array {
        if ( isset( $GLOBALS['_wp_function_overrides']['get_taxonomies'] ) && is_callable( $GLOBALS['_wp_function_overrides']['get_taxonomies'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['get_taxonomies'], $args, $output );
        }
        return [ 'category' => 'category', 'post_tag' => 'post_tag' ];
    }
}

if ( ! function_exists( 'wp_create_nonce' ) ) {
    function wp_create_nonce( int|string $action = -1 ): string {
        if ( isset( $GLOBALS['_wp_function_overrides']['wp_create_nonce'] ) && is_callable( $GLOBALS['_wp_function_overrides']['wp_create_nonce'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['wp_create_nonce'], $action );
        }
        return 'test-nonce';
    }
}

if ( ! function_exists( 'wp_count_posts' ) ) {
    function wp_count_posts( string $type = 'post', string $perm = '' ): object {
        if ( isset( $GLOBALS['_wp_function_overrides']['wp_count_posts'] ) && is_callable( $GLOBALS['_wp_function_overrides']['wp_count_posts'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['wp_count_posts'], $type, $perm );
        }
        return (object) [ 'publish' => 0 ];
    }
}

if ( ! function_exists( '_doing_it_wrong' ) ) {
    // Records calls in $GLOBALS['_doing_it_wrong_calls'] instead of
    // triggering a real E_USER_NOTICE, so tests can assert on it without
    // a PHPUnit error-to-exception handler swallowing/failing the test.
    function _doing_it_wrong( string $function_name, string $message, string $version ): void {
        $GLOBALS['_doing_it_wrong_calls'][] = [
            'function' => $function_name,
            'message'  => $message,
            'version'  => $version,
        ];
    }
}

if ( ! function_exists( 'get_post_type_archive_link' ) ) {
    function get_post_type_archive_link( string $post_type ): string|false {
        if ( isset( $GLOBALS['_wp_function_overrides']['get_post_type_archive_link'] ) && is_callable( $GLOBALS['_wp_function_overrides']['get_post_type_archive_link'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['get_post_type_archive_link'], $post_type );
        }
        return 'http://example.com/' . $post_type . '/';
    }
}

// ─── WP_Post stub class ─────────────────────────────────────────────────

if ( ! class_exists( '\WP_Post' ) ) {
    class WP_Post {
        public int $ID;
        public int $post_author;
        public string $post_date;
        public string $post_date_gmt;
        public string $post_content;
        public string $post_title;
        public string $post_excerpt;
        public string $post_status;
        public string $post_name;
        public string $post_modified;
        public string $post_modified_gmt;
        public string $post_type;
        public string $comment_count;
        public int $post_parent;
        public string $guid;
        public array $ancestors;
        public int $menu_order;
        public string $post_mime_type;
        public string $filter;

        public function __construct( array $args = [] ) {
            $this->ID              = $args['ID'] ?? 0;
            $this->post_author     = $args['post_author'] ?? 0;
            $this->post_date       = $args['post_date'] ?? '2024-01-01 00:00:00';
            $this->post_date_gmt   = $args['post_date_gmt'] ?? '2024-01-01 00:00:00';
            $this->post_content    = $args['post_content'] ?? '';
            $this->post_title      = $args['post_title'] ?? '';
            $this->post_excerpt    = $args['post_excerpt'] ?? '';
            $this->post_status     = $args['post_status'] ?? 'publish';
            $this->post_name       = $args['post_name'] ?? '';
            $this->post_modified   = $args['post_modified'] ?? '2024-01-01 00:00:00';
            $this->post_modified_gmt = $args['post_modified_gmt'] ?? '2024-01-01 00:00:00';
            $this->post_type       = $args['post_type'] ?? 'post';
            $this->comment_count   = $args['comment_count'] ?? '0';
            $this->post_parent     = $args['post_parent'] ?? 0;
            $this->guid            = $args['guid'] ?? '';
            $this->ancestors       = $args['ancestors'] ?? [];
            $this->menu_order      = $args['menu_order'] ?? 0;
            $this->post_mime_type  = $args['post_mime_type'] ?? '';
            $this->filter          = $args['filter'] ?? '';
        }

        public static function get_instance( $post ): ?self {
            if ( $post instanceof self ) {
                return $post;
            }
            if ( is_numeric( $post ) ) {
                return new self( [ 'ID' => (int) $post ] );
            }
            return null;
        }
    }
}

// ─── WP_Error stub class ────────────────────────────────────────────────

if ( ! class_exists( '\WP_Error' ) ) {
    class WP_Error {
        public string $error_code;
        public mixed $error_data;
        public array $errors;
        public array $error_messages;

        public function __construct( string $code = '', string $message = '', mixed $data = '' ) {
            $this->error_code = $code;
            $this->errors     = [ $code => [ $message ] ];
            $this->error_data = $data;
            $this->error_messages = [ $message ];
        }

        public function get_error_code(): string {
            return $this->error_code;
        }

        public function get_error_message( string $code = '' ): string {
            return $this->error_messages[0] ?? '';
        }

        public function get_error_data( string $code = '' ): mixed {
            return $this->error_data;
        }
    }
}

// ─── WP_Scripts / WP_Styles stubs ──────────────────────────────────────

if ( ! class_exists( '\WP_Scripts' ) ) {
    class WP_Scripts {
        public array $queue;
        public array $registered;
        public array $to_do;
        public array $done;
        public array $args;

        public function __construct() {
            $this->queue      = [];
            $this->registered = [];
            $this->to_do      = [];
            $this->done       = [];
            $this->args       = [];
        }
    }
}

if ( ! class_exists( '\WP_Styles' ) ) {
    class WP_Styles {
        public array $queue;
        public array $registered;
        public array $to_do;
        public array $done;
        public array $args;

        public function __construct() {
            $this->queue      = [];
            $this->registered = [];
            $this->to_do      = [];
            $this->done       = [];
            $this->args       = [];
        }
    }
}

// ─── wpdb stub ──────────────────────────────────────────────────────────

if ( ! class_exists( '\wpdb' ) ) {
    class wpdb {
        public string $prefix = 'wp_';
        public string $posts = 'wp_posts';
        public string $postmeta = 'wp_postmeta';
        public string $options = 'wp_options';
        public string $comments = 'wp_comments';
        public string $users = 'wp_users';
        public string $terms = 'wp_terms';
        public string $term_taxonomy = 'wp_term_taxonomy';
        public string $term_relationships = 'wp_term_relationships';

        public function __construct( ...$args ) {}

        public function get_results( string $query, string $output = OBJECT ): array {
            return [];
        }

        public function get_var( string $query ): mixed {
            return null;
        }

        public function get_col( string $query ): array {
            return [];
        }

        public function prepare( string $query, mixed ...$args ): string {
            return $query;
        }

        public function esc_like( string $text ): string {
            return addcslashes( $text, '\\_%' );
        }

        public function update( string $table, array $data, array $where, array $format = null, array $where_format = null ): int {
            return 1;
        }
    }
}

$GLOBALS['wpdb'] = new wpdb();

// ─── WP_Query stub ──────────────────────────────────────────────────────

if ( ! class_exists( '\WP_Query' ) ) {
    class WP_Query {
        public array $posts = [];
        public array $query;
        public array $query_vars;
        public bool $have_posts = false;
        public ?\WP_Post $post = null;

        public function __construct( array $args = [] ) {
            $this->query = $args;
            $this->query_vars = $args;
            $this->have_posts = false;
        }

        public function have_posts(): bool {
            return $this->have_posts;
        }

        public function posts(): array {
            return $this->posts;
        }

        public function is_main_query(): bool {
            return false;
        }
    }
}

// ─── WP_CLI stub ───────────────────────────────────────────────────────

if ( ! class_exists( '\WP_CLI' ) ) {
    class WP_CLI {
        public static function log( string $message ): void {}
        public static function success( string $message ): void {}
        public static function warning( string $message ): void {}
        public static function error( string $message ): void {}
        public static function add_command( string $name, mixed $class, array $args = [] ): void {}
        public static function run_command( array $args, array $assoc_args = [] ): void {}
        public static function line( string $message = '' ): void {}
    }
}

if ( ! class_exists( 'WP_CLI\Utils' ) ) {
    eval( 'namespace WP_CLI\Utils; function format_items( string $type, array $items, array $fields ): void {}' );
}

// ─── Security Hardening Suite (SHS) plugin support ─────────────────────
//
// The SHS plugin is a separate WordPress plugin with its own PSR-4
// autoloader and constants. Register them here so plugin classes can be
// unit-tested alongside the composer-autoloaded src/ code, following the
// same stub-based approach (no WP/MySQL required).

if ( ! defined( 'SHS_PLUGIN_DIR' ) ) {
    define( 'SHS_PLUGIN_DIR', dirname( __DIR__ ) . '/security-hardening-suite/' );
}
if ( ! defined( 'SHS_VERSION' ) ) {
    define( 'SHS_VERSION', '1.0.0' );
}
if ( ! defined( 'SHS_OPTION_NAME' ) ) {
    define( 'SHS_OPTION_NAME', 'shs_settings' );
}
if ( ! defined( 'SHS_INTEGRITY_OPTION' ) ) {
    define( 'SHS_INTEGRITY_OPTION', 'shs_file_integrity' );
}
if ( ! defined( 'SHS_LOG_OPTION' ) ) {
    define( 'SHS_LOG_OPTION', 'shs_audit_log' );
}
if ( ! defined( 'SHS_DB_VERSION_OPTION' ) ) {
    define( 'SHS_DB_VERSION_OPTION', 'shs_db_version' );
}

// Time constants referenced by plugin code (not always defined standalone).
if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
    define( 'MINUTE_IN_SECONDS', 60 );
}
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
    define( 'HOUR_IN_SECONDS', 3600 );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
    define( 'DAY_IN_SECONDS', 86400 );
}
if ( ! defined( 'WPMU_PLUGIN_DIR' ) ) {
    define( 'WPMU_PLUGIN_DIR', WP_CONTENT_DIR . '/mu-plugins' );
}
if ( ! defined( 'WP_PLUGIN_DIR' ) ) {
    define( 'WP_PLUGIN_DIR', WP_CONTENT_DIR . '/plugins' );
}

$GLOBALS['_test_transients'] = [];

if ( file_exists( SHS_PLUGIN_DIR . 'src/Autoloader.php' ) ) {
    require_once SHS_PLUGIN_DIR . 'src/Autoloader.php';
    \SHS\Autoloader::register();
}

// ─── Additional WP stubs needed by SHS classes ─────────────────────────

if ( ! function_exists( 'wp_unslash' ) ) {
    function wp_unslash( mixed $value ): mixed {
        if ( is_array( $value ) ) {
            return array_map( 'wp_unslash', $value );
        }
        return is_string( $value ) ? stripslashes( $value ) : $value;
    }
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
    function sanitize_text_field( string $str ): string {
        return trim( (string) preg_replace( '/\s+/', ' ', $str ) );
    }
}

if ( ! function_exists( 'sanitize_key' ) ) {
    function sanitize_key( string $key ): string {
        return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) );
    }
}

if ( ! function_exists( '__' ) ) {
    function __( string $text, string $domain = 'default' ): string {
        return $text;
    }
}

if ( ! function_exists( 'absint' ) ) {
    function absint( mixed $value ): int {
        return abs( (int) $value );
    }
}

if ( ! function_exists( 'get_current_user_id' ) ) {
    function get_current_user_id(): int {
        if ( isset( $GLOBALS['_wp_function_overrides']['get_current_user_id'] ) && is_callable( $GLOBALS['_wp_function_overrides']['get_current_user_id'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['get_current_user_id'] );
        }
        return 0;
    }
}

if ( ! function_exists( 'current_user_can' ) ) {
    function current_user_can( string $capability, ...$args ): bool {
        if ( isset( $GLOBALS['_wp_function_overrides']['current_user_can'] ) && is_callable( $GLOBALS['_wp_function_overrides']['current_user_can'] ) ) {
            return (bool) call_user_func( $GLOBALS['_wp_function_overrides']['current_user_can'], $capability, ...$args );
        }
        return false;
    }
}

if ( ! function_exists( 'get_userdata' ) ) {
    function get_userdata( int $user_id ): mixed {
        if ( isset( $GLOBALS['_wp_function_overrides']['get_userdata'] ) && is_callable( $GLOBALS['_wp_function_overrides']['get_userdata'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['get_userdata'], $user_id );
        }
        return false;
    }
}

if ( ! function_exists( 'check_ajax_referer' ) ) {
    function check_ajax_referer( string $action, $query_arg = false, bool $die = true ): int|bool {
        if ( isset( $GLOBALS['_wp_function_overrides']['check_ajax_referer'] ) && is_callable( $GLOBALS['_wp_function_overrides']['check_ajax_referer'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['check_ajax_referer'], $action, $query_arg, $die );
        }
        return false;
    }
}

if ( ! function_exists( 'wp_check_password' ) ) {
    function wp_check_password( string $password, string $hash, int|string $user_id = '' ): bool {
        if ( isset( $GLOBALS['_wp_function_overrides']['wp_check_password'] ) && is_callable( $GLOBALS['_wp_function_overrides']['wp_check_password'] ) ) {
            return (bool) call_user_func( $GLOBALS['_wp_function_overrides']['wp_check_password'], $password, $hash, $user_id );
        }
        return true;
    }
}

if ( ! function_exists( 'update_user_meta' ) ) {
    function update_user_meta( int $user_id, string $meta_key, mixed $meta_value, mixed $prev_value = '' ): int|bool {
        if ( isset( $GLOBALS['_wp_function_overrides']['update_user_meta'] ) && is_callable( $GLOBALS['_wp_function_overrides']['update_user_meta'] ) ) {
            return call_user_func( $GLOBALS['_wp_function_overrides']['update_user_meta'], $user_id, $meta_key, $meta_value, $prev_value );
        }
        return 1;
    }
}

if ( ! function_exists( 'delete_user_meta' ) ) {
    function delete_user_meta( int $user_id, string $meta_key, mixed $meta_value = '' ): bool {
        return true;
    }
}

// ─── WP_User stub class ────────────────────────────────────────────────

if ( ! class_exists( '\WP_User' ) ) {
    class WP_User {
        public int $ID;
        public string $user_login;
        public string $user_email;
        public string $user_pass;
        public array $roles = array();

        public function __construct( array $args = array() ) {
            $this->ID         = $args['ID'] ?? 0;
            $this->user_login = $args['user_login'] ?? '';
            $this->user_email = $args['user_email'] ?? '';
            $this->user_pass  = $args['user_pass'] ?? '';
            $this->roles      = $args['roles'] ?? array();
        }
    }
}
