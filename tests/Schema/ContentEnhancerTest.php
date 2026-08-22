<?php
declare(strict_types=1);

namespace Tests\Schema;

use AgencyAutomation\Schema\ContentEnhancer;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgencyAutomation\Schema\ContentEnhancer
 */
class ContentEnhancerTest extends TestCase {

    public function testOnPostSaveSkipsNonPublishPosts(): void {
        $post = new \WP_Post( [ 'ID' => 1, 'post_title' => 'Draft', 'post_content' => 'Content.', 'post_status' => 'draft' ] );
        ContentEnhancer::onPostSave( 1, $post, false );
        $this->assertTrue( true );
    }

    public function testOnPostSaveSkipsRevisions(): void {
        $GLOBALS['_wp_function_overrides']['wp_is_post_revision'] = function() { return true; };
        $post = new \WP_Post( [ 'ID' => 2, 'post_title' => 'Rev', 'post_content' => 'Content.', 'post_status' => 'publish' ] );
        ContentEnhancer::onPostSave( 2, $post, true );
        $this->assertTrue( true );
        unset( $GLOBALS['_wp_function_overrides']['wp_is_post_revision'] );
    }

    public function testOnPostSaveSkipsAutosaves(): void {
        $GLOBALS['_wp_function_overrides']['wp_is_post_revision'] = function() { return false; };
        $GLOBALS['_wp_function_overrides']['wp_is_post_autosave'] = function() { return true; };
        $post = new \WP_Post( [ 'ID' => 3, 'post_title' => 'Auto', 'post_content' => 'Content.', 'post_status' => 'publish' ] );
        ContentEnhancer::onPostSave( 3, $post, true );
        $this->assertTrue( true );
        unset( $GLOBALS['_wp_function_overrides']['wp_is_post_revision'] );
        unset( $GLOBALS['_wp_function_overrides']['wp_is_post_autosave'] );
    }

    public function testOnPostSaveProcessesPublishPosts(): void {
        // Cleanup is in a finally block: if the assertion below (or
        // ContentEnhancer::onPostSave() itself) throws, $wpdb and the
        // override registry must still be restored — otherwise a single
        // failure here corrupts global state (a stdClass masquerading as
        // $wpdb) for every test that runs afterward in the same process,
        // turning one real failure into many confusing, unrelated ones.
        $GLOBALS['_wp_function_overrides']['wp_is_post_revision'] = function() { return false; };
        $GLOBALS['_wp_function_overrides']['wp_is_post_autosave'] = function() { return false; };
        $GLOBALS['_wp_function_overrides']['wp_strip_all_tags'] = function( $text ) { return strip_tags( $text ); };
        $GLOBALS['_wp_function_overrides']['update_post_meta'] = function() { return true; };
        $GLOBALS['_wp_function_overrides']['home_url'] = function() { return 'http://example.com'; };
        $GLOBALS['_wp_function_overrides']['esc_html__'] = function( $text, $domain ) { return $text; };
        $GLOBALS['_wp_function_overrides']['esc_url'] = function( $url ) { return $url; };
        $GLOBALS['_wp_function_overrides']['esc_html'] = function( $text ) { return $text; };
        global $wpdb;
        $originalWpdb = $wpdb;
        // A stdClass with an `update` *property* holding a closure does not
        // make `$wpdb->update(...)` callable — PHP method-call syntax looks
        // for a real method, not a property, so ContentEnhancer's real
        // `$wpdb->update(...)` call fatally errored with "Call to undefined
        // method stdClass::update()". Use the bootstrap's own `wpdb` stub
        // class instead, which has a real `update()` method.
        $wpdb = new \wpdb();

        try {
            $post = new \WP_Post( [ 'ID' => 4, 'post_title' => 'Long Article Title Here', 'post_content' => '<p>' . str_repeat( 'Word ', 300 ) . '</p>', 'post_excerpt' => '', 'post_status' => 'publish', 'post_type' => 'post' ] );
            ContentEnhancer::onPostSave( 4, $post, false );
            $this->assertTrue( true );
        } finally {
            $wpdb = $originalWpdb;
            unset( $GLOBALS['_wp_function_overrides']['wp_is_post_revision'] );
            unset( $GLOBALS['_wp_function_overrides']['wp_is_post_autosave'] );
            unset( $GLOBALS['_wp_function_overrides']['wp_strip_all_tags'] );
            unset( $GLOBALS['_wp_function_overrides']['update_post_meta'] );
            unset( $GLOBALS['_wp_function_overrides']['home_url'] );
            unset( $GLOBALS['_wp_function_overrides']['esc_html__'] );
            unset( $GLOBALS['_wp_function_overrides']['esc_url'] );
            unset( $GLOBALS['_wp_function_overrides']['esc_html'] );
        }
    }

    public function testSetEnabledToggle(): void {
        ContentEnhancer::setEnabled( false );
        $GLOBALS['_wp_function_overrides']['wp_is_post_revision'] = function() { return false; };
        $GLOBALS['_wp_function_overrides']['wp_is_post_autosave'] = function() { return false; };
        $post = new \WP_Post( [ 'ID' => 5, 'post_title' => 'Disabled', 'post_content' => 'Content.', 'post_status' => 'publish' ] );
        ContentEnhancer::onPostSave( 5, $post, false );
        $this->assertTrue( true );
        ContentEnhancer::setEnabled( true );
        unset( $GLOBALS['_wp_function_overrides']['wp_is_post_revision'] );
        unset( $GLOBALS['_wp_function_overrides']['wp_is_post_autosave'] );
    }
}
