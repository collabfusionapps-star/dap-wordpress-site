<?php
declare(strict_types=1);

namespace Tests\Theme;

use PHPUnit\Framework\TestCase;
use ModernTheme\Case_Study_Query;

// Not composer-autoloaded — same direct-require pattern as
// tests/Plugins/AiWorkflowGenerator/AI/*Test.php for non-src/ source files.
require_once __DIR__ . '/../../modern-wordpress-theme/inc/class-case-study-query.php';

final class CaseStudyQueryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['_doing_it_wrong_calls'] = [];
        $GLOBALS['_wp_function_overrides']['wp_count_posts'] = null;
    }

    protected function tearDown(): void
    {
        unset( $GLOBALS['_wp_function_overrides']['wp_count_posts'] );
        parent::tearDown();
    }

    public function test_cap_fires_and_truncates_when_over_limit(): void
    {
        $GLOBALS['_wp_function_overrides']['wp_count_posts'] = static fn () => (object) [ 'publish' => 73 ];

        $query = Case_Study_Query::get_case_studies();

        $this->assertSame( Case_Study_Query::MAX_RESULTS, $query->query_vars['posts_per_page'] );
        $this->assertCount( 1, $GLOBALS['_doing_it_wrong_calls'] );
        $this->assertStringContainsString( '73', $GLOBALS['_doing_it_wrong_calls'][0]['message'] );
        $this->assertStringContainsString( '50', $GLOBALS['_doing_it_wrong_calls'][0]['message'] );
    }

    public function test_no_guard_call_when_under_limit(): void
    {
        $GLOBALS['_wp_function_overrides']['wp_count_posts'] = static fn () => (object) [ 'publish' => 12 ];

        $query = Case_Study_Query::get_case_studies();

        $this->assertSame( Case_Study_Query::MAX_RESULTS, $query->query_vars['posts_per_page'] );
        $this->assertCount( 0, $GLOBALS['_doing_it_wrong_calls'] );
    }

    /**
     * Boundary: exactly MAX_RESULTS (50) published posts is still "at" the
     * cap, not "over" it — the guard condition is strictly `>`, so this
     * must NOT fire _doing_it_wrong().
     */
    public function test_no_guard_call_when_exactly_at_limit(): void
    {
        $GLOBALS['_wp_function_overrides']['wp_count_posts'] = static fn () => (object) [ 'publish' => Case_Study_Query::MAX_RESULTS ];

        $query = Case_Study_Query::get_case_studies();

        $this->assertSame( Case_Study_Query::MAX_RESULTS, $query->query_vars['posts_per_page'] );
        $this->assertCount( 0, $GLOBALS['_doing_it_wrong_calls'] );
    }

    /**
     * Boundary: one over MAX_RESULTS (51) is the smallest overrun that must
     * trigger the guard.
     */
    public function test_guard_call_fires_when_one_over_limit(): void
    {
        $GLOBALS['_wp_function_overrides']['wp_count_posts'] = static fn () => (object) [ 'publish' => Case_Study_Query::MAX_RESULTS + 1 ];

        $query = Case_Study_Query::get_case_studies();

        $this->assertSame( Case_Study_Query::MAX_RESULTS, $query->query_vars['posts_per_page'] );
        $this->assertCount( 1, $GLOBALS['_doing_it_wrong_calls'] );
        $this->assertStringContainsString( (string) ( Case_Study_Query::MAX_RESULTS + 1 ), $GLOBALS['_doing_it_wrong_calls'][0]['message'] );
        $this->assertStringContainsString( (string) Case_Study_Query::MAX_RESULTS, $GLOBALS['_doing_it_wrong_calls'][0]['message'] );
    }

    public function test_query_shape_is_case_study_only_and_featured_first(): void
    {
        $GLOBALS['_wp_function_overrides']['wp_count_posts'] = static fn () => (object) [ 'publish' => 3 ];

        $query = Case_Study_Query::get_case_studies();

        $this->assertSame( 'case_study', $query->query_vars['post_type'] );
        $this->assertSame( 'publish', $query->query_vars['post_status'] );
        $this->assertSame(
            [ 'featured_clause' => 'DESC', 'date' => 'DESC' ],
            $query->query_vars['orderby']
        );
        $this->assertSame( 'OR', $query->query_vars['meta_query']['relation'] );
    }
}
