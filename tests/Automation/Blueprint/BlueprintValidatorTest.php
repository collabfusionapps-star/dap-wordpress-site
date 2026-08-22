<?php
declare(strict_types=1);

namespace Tests\Automation\Blueprint;

use AgencyAutomation\Automation\Blueprint\BlueprintInterface;
use AgencyAutomation\Automation\Blueprint\BlueprintValidator;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgencyAutomation\Automation\Blueprint\BlueprintValidator
 */
class BlueprintValidatorTest extends TestCase {

    private BlueprintValidator $validator;

    protected function setUp(): void {
        $this->validator = new BlueprintValidator();
    }

    private function createBlueprint( array $overrides = [] ): BlueprintInterface {
        $defaults = [
            'slug'        => 'valid-blueprint',
            'label'       => 'Valid Blueprint',
            'description' => 'A valid blueprint for testing.',
            'pages'       => [
                [ 'slug' => 'home', 'title' => 'Home', 'menu_order' => 1 ],
                [ 'slug' => 'about', 'title' => 'About', 'menu_order' => 2, 'parent' => 'home' ],
            ],
            'post_types'  => [
                [ 'slug' => 'product', 'singular' => 'Product', 'plural' => 'Products' ],
            ],
            'plugins'     => [
                [ 'slug' => 'akismet', 'source' => 'wordpress.org', 'activate' => true ],
            ],
            'menus'       => [
                [
                    'name'     => 'Primary',
                    'location' => 'primary',
                    'items'    => [
                        [ 'title' => 'Home', 'type' => 'page', 'ref' => 'home' ],
                    ],
                ],
            ],
            'roles'       => [
                [ 'role' => 'editor', 'name' => 'Editor', 'capabilities' => [ 'read' => true ] ],
            ],
            'settings'    => [
                'posts_per_page'      => 10,
                'permalink_structure' => '/%postname%/',
            ],
        ];

        $config = array_merge( $defaults, $overrides );

        $bp = $this->createMock( BlueprintInterface::class );
        $bp->method( 'getSlug' )->willReturn( $config['slug'] );
        $bp->method( 'getLabel' )->willReturn( $config['label'] );
        $bp->method( 'getDescription' )->willReturn( $config['description'] );
        $bp->method( 'getPages' )->willReturn( $config['pages'] );
        $bp->method( 'getPostTypes' )->willReturn( $config['post_types'] );
        $bp->method( 'getPlugins' )->willReturn( $config['plugins'] );
        $bp->method( 'getMenus' )->willReturn( $config['menus'] );
        $bp->method( 'getRoles' )->willReturn( $config['roles'] );
        $bp->method( 'getSettings' )->willReturn( $config['settings'] );
        $bp->method( 'getTaxonomies' )->willReturn( [] );
        $bp->method( 'getAcfFieldGroups' )->willReturn( [] );
        $bp->method( 'getTheme' )->willReturn( [ 'slug' => 'modern-wordpress-theme', 'source' => 'local' ] );
        $bp->method( 'getWidgets' )->willReturn( [] );
        $bp->method( 'getUsers' )->willReturn( [] );
        $bp->method( 'getPostInstallTasks' )->willReturn( [] );
        $bp->method( 'getDemoContent' )->willReturn( [] );
        $bp->method( 'getMemoryLimit' )->willReturn( '256M' );
        $bp->method( 'toArray' )->willReturn( [] );

        return $bp;
    }

    public function testValidBlueprintPassesValidation(): void {
        $bp = $this->createBlueprint();
        $result = $this->validator->validate( $bp );

        self::assertTrue( $result );
        self::assertEmpty( $this->validator->getErrors() );
    }

    public function testGetErrorsReturnsEmptyArrayInitially(): void {
        self::assertSame( [], $this->validator->getErrors() );
    }

    public function testGetWarningsReturnsEmptyArrayInitially(): void {
        self::assertSame( [], $this->validator->getWarnings() );
    }

    public function testGetMessagesReturnsStructuredArray(): void {
        $bp = $this->createBlueprint();
        $this->validator->validate( $bp );

        $messages = $this->validator->getMessages();
        self::assertArrayHasKey( 'errors', $messages );
        self::assertArrayHasKey( 'warnings', $messages );
        self::assertIsArray( $messages['errors'] );
        self::assertIsArray( $messages['warnings'] );
    }

    // ─── Basic info validation ──────────────────────────────────────────

    public function testEmptySlugProducesError(): void {
        $bp = $this->createBlueprint( [ 'slug' => '' ] );
        $result = $this->validator->validate( $bp );

        self::assertFalse( $result );
        self::assertStringContainsString( 'slug cannot be empty', $this->validator->getErrors()[0] );
    }

    public function testInvalidSlugProducesError(): void {
        $bp = $this->createBlueprint( [ 'slug' => 'Invalid Slug!' ] );
        $result = $this->validator->validate( $bp );

        self::assertFalse( $result );
        self::assertStringContainsString( 'must start with a letter', $this->validator->getErrors()[0] );
    }

    public function testSlugStartingWithNumberProducesError(): void {
        $bp = $this->createBlueprint( [ 'slug' => '123invalid' ] );
        $result = $this->validator->validate( $bp );

        self::assertFalse( $result );
    }

    public function testValidSlugWithUnderscoresAndHyphens(): void {
        $bp = $this->createBlueprint( [ 'slug' => 'valid_slug-name' ] );
        $result = $this->validator->validate( $bp );

        self::assertTrue( $result );
    }

    public function testEmptyLabelProducesError(): void {
        $bp = $this->createBlueprint( [ 'label' => '' ] );
        $result = $this->validator->validate( $bp );

        self::assertFalse( $result );
        self::assertStringContainsString( 'empty label', $this->validator->getErrors()[0] );
    }

    public function testEmptyDescriptionProducesWarning(): void {
        $bp = $this->createBlueprint( [ 'description' => '' ] );
        $this->validator->validate( $bp );

        self::assertNotEmpty( $this->validator->getWarnings() );
        self::assertStringContainsString( 'no description', $this->validator->getWarnings()[0] );
    }

    // ─── Pages validation ───────────────────────────────────────────────

    public function testPageWithMissingSlugProducesError(): void {
        $bp = $this->createBlueprint( [
            'pages' => [
                [ 'title' => 'No Slug', 'menu_order' => 1 ],
            ],
        ] );
        $result = $this->validator->validate( $bp );

        self::assertFalse( $result );
        self::assertStringContainsString( 'missing a slug', $this->validator->getErrors()[0] );
    }

    public function testPageWithEmptySlugProducesError(): void {
        $bp = $this->createBlueprint( [
            'pages' => [
                [ 'slug' => '', 'title' => 'Empty Slug' ],
            ],
        ] );
        $result = $this->validator->validate( $bp );

        self::assertFalse( $result );
    }

    public function testDuplicatePageSlugProducesError(): void {
        $bp = $this->createBlueprint( [
            'pages' => [
                [ 'slug' => 'dup', 'title' => 'First' ],
                [ 'slug' => 'dup', 'title' => 'Second' ],
            ],
        ] );
        $result = $this->validator->validate( $bp );

        self::assertFalse( $result );
        self::assertStringContainsString( 'duplicate page slug', $this->validator->getErrors()[0] );
    }

    public function testPageWithMissingTitleProducesWarning(): void {
        $bp = $this->createBlueprint( [
            'pages' => [
                [ 'slug' => 'notitle', 'title' => '' ],
            ],
        ] );
        $this->validator->validate( $bp );

        self::assertNotEmpty( $this->validator->getWarnings() );
        self::assertStringContainsString( 'no title', $this->validator->getWarnings()[0] );
    }

    public function testPageWithUndefinedParentProducesError(): void {
        $bp = $this->createBlueprint( [
            'pages' => [
                [ 'slug' => 'orphan', 'title' => 'Orphan', 'parent' => 'nonexistent' ],
            ],
        ] );
        $result = $this->validator->validate( $bp );

        self::assertFalse( $result );
        self::assertStringContainsString( 'undefined parent', $this->validator->getErrors()[0] );
    }

    public function testPageWithValidParentPasses(): void {
        $bp = $this->createBlueprint( [
            'pages' => [
                [ 'slug' => 'parent', 'title' => 'Parent' ],
                [ 'slug' => 'child', 'title' => 'Child', 'parent' => 'parent' ],
            ],
        ] );
        $result = $this->validator->validate( $bp );

        self::assertTrue( $result );
    }

    public function testPageWithEmptyParentIsIgnored(): void {
        $bp = $this->createBlueprint( [
            'pages' => [
                [ 'slug' => 'no-parent', 'title' => 'No Parent', 'parent' => '' ],
            ],
        ] );
        $result = $this->validator->validate( $bp );

        self::assertTrue( $result );
    }

    // ─── Post types validation ──────────────────────────────────────────

    public function testPostTypeWithMissingSlugProducesError(): void {
        $bp = $this->createBlueprint( [
            'post_types' => [
                [ 'singular' => 'Product', 'plural' => 'Products' ],
            ],
        ] );
        $result = $this->validator->validate( $bp );

        self::assertFalse( $result );
        self::assertStringContainsString( 'missing a slug', $this->validator->getErrors()[0] );
    }

    public function testDuplicatePostTypeProducesError(): void {
        $bp = $this->createBlueprint( [
            'post_types' => [
                [ 'slug' => 'dup', 'singular' => 'A', 'plural' => 'As' ],
                [ 'slug' => 'dup', 'singular' => 'B', 'plural' => 'Bs' ],
            ],
        ] );
        $result = $this->validator->validate( $bp );

        self::assertFalse( $result );
        self::assertStringContainsString( 'duplicate post type', $this->validator->getErrors()[0] );
    }

    public function testPostTypeWithMissingSingularProducesWarning(): void {
        $bp = $this->createBlueprint( [
            'post_types' => [
                [ 'slug' => 'product' ],
            ],
        ] );
        $this->validator->validate( $bp );

        self::assertNotEmpty( $this->validator->getWarnings() );
        self::assertStringContainsString( 'no singular name', $this->validator->getWarnings()[0] );
    }

    // ─── Plugins validation ─────────────────────────────────────────────

    public function testPluginWithMissingSlugProducesError(): void {
        $bp = $this->createBlueprint( [
            'plugins' => [
                [ 'source' => 'wordpress.org', 'activate' => true ],
            ],
        ] );
        $result = $this->validator->validate( $bp );

        self::assertFalse( $result );
        self::assertStringContainsString( 'plugin', $this->validator->getErrors()[0] );
    }

    public function testPluginWithSlugPasses(): void {
        $bp = $this->createBlueprint( [
            'plugins' => [
                [ 'slug' => 'akismet', 'source' => 'wordpress.org', 'activate' => true ],
            ],
        ] );
        $result = $this->validator->validate( $bp );

        self::assertTrue( $result );
    }

    // ─── Menus validation ───────────────────────────────────────────────

    public function testMenuWithMissingNameProducesError(): void {
        $bp = $this->createBlueprint( [
            'menus' => [
                [ 'location' => 'primary', 'items' => [] ],
            ],
        ] );
        $result = $this->validator->validate( $bp );

        self::assertFalse( $result );
        self::assertStringContainsString( 'no name', $this->validator->getErrors()[0] );
    }

    public function testMenuWithMissingLocationProducesWarning(): void {
        $bp = $this->createBlueprint( [
            'menus' => [
                [ 'name' => 'Primary', 'items' => [] ],
            ],
        ] );
        $this->validator->validate( $bp );

        self::assertNotEmpty( $this->validator->getWarnings() );
        self::assertStringContainsString( 'no location', $this->validator->getWarnings()[0] );
    }

    public function testMenuWithUnknownPageRefProducesWarning(): void {
        $bp = $this->createBlueprint( [
            'menus' => [
                [
                    'name'     => 'Primary',
                    'location' => 'primary',
                    'items'    => [
                        [ 'title' => 'Unknown', 'type' => 'page', 'ref' => 'nonexistent' ],
                    ],
                ],
            ],
        ] );
        $this->validator->validate( $bp );

        self::assertNotEmpty( $this->validator->getWarnings() );
        self::assertStringContainsString( 'unknown page', $this->validator->getWarnings()[0] );
    }

    public function testMenuWithCustomTypeItemDoesNotProducePageRefWarning(): void {
        $bp = $this->createBlueprint( [
            'menus' => [
                [
                    'name'     => 'Primary',
                    'location' => 'primary',
                    'items'    => [
                        [ 'title' => 'External', 'type' => 'custom', 'ref' => '#external' ],
                    ],
                ],
            ],
        ] );
        $this->validator->validate( $bp );

        // No warning about unknown page ref for custom type items. A
        // foreach-per-item assertion here would perform zero assertions
        // (and be flagged "risky") on the expected empty-array happy path,
        // silently proving nothing — assert over the whole collection
        // instead so this test can't pass by having nothing to check.
        $matching = array_filter(
            $this->validator->getWarnings(),
            static fn( string $warning ): bool => str_contains( $warning, 'unknown page' )
        );
        self::assertEmpty( $matching );
    }

    // ─── Roles validation ───────────────────────────────────────────────

    public function testRoleWithMissingRoleSlugProducesError(): void {
        $bp = $this->createBlueprint( [
            'roles' => [
                [ 'name' => 'Editor', 'capabilities' => [ 'read' => true ] ],
            ],
        ] );
        $result = $this->validator->validate( $bp );

        self::assertFalse( $result );
        self::assertStringContainsString( 'role slug', $this->validator->getErrors()[0] );
    }

    public function testDuplicateRoleProducesError(): void {
        $bp = $this->createBlueprint( [
            'roles' => [
                [ 'role' => 'editor', 'name' => 'Editor', 'capabilities' => [] ],
                [ 'role' => 'editor', 'name' => 'Editor 2', 'capabilities' => [] ],
            ],
        ] );
        $result = $this->validator->validate( $bp );

        self::assertFalse( $result );
        self::assertStringContainsString( 'duplicate role', $this->validator->getErrors()[0] );
    }

    // ─── Settings validation ────────────────────────────────────────────

    public function testPostsPerPageBelowOneProducesWarning(): void {
        $bp = $this->createBlueprint( [
            'settings' => [
                'posts_per_page'      => 0,
                'permalink_structure' => '/%postname%/',
            ],
        ] );
        $this->validator->validate( $bp );

        self::assertNotEmpty( $this->validator->getWarnings() );
        self::assertStringContainsString( 'posts_per_page', $this->validator->getWarnings()[0] );
    }

    public function testPostsPerPageOfOnePasses(): void {
        $bp = $this->createBlueprint( [
            'settings' => [
                'posts_per_page'      => 1,
                'permalink_structure' => '/%postname%/',
            ],
        ] );
        $this->validator->validate( $bp );

        // See testMenuWithCustomTypeItemDoesNotProducePageRefWarning for
        // why this isn't a per-item foreach assertion.
        $matching = array_filter(
            $this->validator->getWarnings(),
            static fn( string $warning ): bool => str_contains( $warning, 'posts_per_page' )
        );
        self::assertEmpty( $matching );
    }

    public function testPermalinkStructureWithoutSlashProducesWarning(): void {
        $bp = $this->createBlueprint( [
            'settings' => [
                'posts_per_page'      => 10,
                'permalink_structure' => 'invalid',
            ],
        ] );
        $this->validator->validate( $bp );

        self::assertNotEmpty( $this->validator->getWarnings() );
        self::assertStringContainsString( 'permalink_structure', $this->validator->getWarnings()[0] );
    }

    public function testPermalinkStructureWithSlashPasses(): void {
        $bp = $this->createBlueprint( [
            'settings' => [
                'posts_per_page'      => 10,
                'permalink_structure' => '/%postname%/',
            ],
        ] );
        $this->validator->validate( $bp );

        // See testMenuWithCustomTypeItemDoesNotProducePageRefWarning for
        // why this isn't a per-item foreach assertion.
        $matching = array_filter(
            $this->validator->getWarnings(),
            static fn( string $warning ): bool => str_contains( $warning, 'permalink_structure' )
        );
        self::assertEmpty( $matching );
    }

    // ─── Combined scenarios ─────────────────────────────────────────────

    public function testMultipleErrorsAreCollected(): void {
        $bp = $this->createBlueprint( [
            'slug'        => '',
            'label'       => '',
            'pages'       => [
                [ 'slug' => 'dup', 'title' => 'A' ],
                [ 'slug' => 'dup', 'title' => 'B' ],
            ],
            'post_types'  => [
                [ 'singular' => 'X', 'plural' => 'Xs' ],
            ],
            'plugins'     => [
                [ 'source' => 'wordpress.org' ],
            ],
            'roles'       => [
                [ 'name' => 'Editor' ],
            ],
        ] );
        $result = $this->validator->validate( $bp );

        self::assertFalse( $result );
        self::assertGreaterThanOrEqual( 5, count( $this->validator->getErrors() ) );
    }

    public function testValidateResetsPreviousErrors(): void {
        // First validation with errors.
        $bp1 = $this->createBlueprint( [ 'slug' => '' ] );
        $this->validator->validate( $bp1 );
        self::assertNotEmpty( $this->validator->getErrors() );

        // Second validation with valid blueprint.
        $bp2 = $this->createBlueprint();
        $result = $this->validator->validate( $bp2 );
        self::assertTrue( $result );
        self::assertEmpty( $this->validator->getErrors() );
    }
}
