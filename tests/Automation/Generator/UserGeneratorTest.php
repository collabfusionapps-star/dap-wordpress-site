<?php
declare(strict_types=1);

namespace Tests\Automation\Generator;

use AgencyAutomation\Automation\Generator\UserGenerator;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgencyAutomation\Automation\Generator\UserGenerator
 */
class UserGeneratorTest extends TestCase {

    private UserGenerator $generator;

    protected function setUp(): void {
        parent::setUp();
        $this->generator = new UserGenerator();
    }

    public function testGenerateReturnsResultArray(): void {
        $result = $this->generator->generate( [] );
        $this->assertArrayHasKey( 'success', $result );
        $this->assertArrayHasKey( 'created', $result );
        $this->assertArrayHasKey( 'errors', $result );
    }

    public function testGetDescriptionReturnsString(): void {
        $this->assertIsString( $this->generator->getDescription() );
    }

    public function testGetCredentialsReturnsArray(): void {
        $this->assertIsArray( $this->generator->getCredentials() );
    }

    public function testCreateRolesReturnsArray(): void {
        $GLOBALS['_wp_function_overrides']['get_role'] = function( $slug ) { return null; };
        $GLOBALS['_wp_function_overrides']['add_role'] = function( $slug, $name, $caps ) { return null; };
        $result = $this->generator->createRoles( [
            [ 'role' => 'custom_role', 'name' => 'Custom Role', 'capabilities' => [ 'read' => true ] ],
        ] );
        $this->assertArrayHasKey( 'created', $result );
        $this->assertSame( 1, $result['created'] );
        unset( $GLOBALS['_wp_function_overrides']['get_role'] );
        unset( $GLOBALS['_wp_function_overrides']['add_role'] );
    }

    public function testCreateRolesWithMissingSlug(): void {
        $result = $this->generator->createRoles( [
            [ 'name' => 'No Slug' ],
        ] );
        $this->assertNotEmpty( $result['errors'] );
    }

    public function testCreateUserReturnsArray(): void {
        $GLOBALS['_wp_function_overrides']['sanitize_user'] = function( $username, $strict ) { return $username; };
        $GLOBALS['_wp_function_overrides']['is_email'] = function( $email ) { return (bool) filter_var( $email, FILTER_VALIDATE_EMAIL ); };
        $GLOBALS['_wp_function_overrides']['username_exists'] = function( $username ) { return false; };
        $GLOBALS['_wp_function_overrides']['wp_insert_user'] = function( $data ) { return 123; };
        $GLOBALS['_wp_function_overrides']['is_wp_error'] = function( $thing ) { return false; };
        $result = $this->generator->createUser( [
            'username' => 'testuser',
            'email'    => 'test@example.com',
            'role'     => 'editor',
            'password' => 'strong_password_123',
        ] );
        $this->assertTrue( $result['success'] );
        $this->assertArrayHasKey( 'user_id', $result );
        unset( $GLOBALS['_wp_function_overrides']['sanitize_user'] );
        unset( $GLOBALS['_wp_function_overrides']['is_email'] );
        unset( $GLOBALS['_wp_function_overrides']['username_exists'] );
        unset( $GLOBALS['_wp_function_overrides']['wp_insert_user'] );
        unset( $GLOBALS['_wp_function_overrides']['is_wp_error'] );
    }

    public function testCreateUserWithEmptyUsername(): void {
        $result = $this->generator->createUser( [ 'username' => '', 'email' => 'test@example.com' ] );
        $this->assertFalse( $result['success'] );
    }

    public function testCreateUserWithInvalidEmail(): void {
        $GLOBALS['_wp_function_overrides']['sanitize_user'] = function( $u, $s ) { return $u; };
        $GLOBALS['_wp_function_overrides']['is_email'] = function( $email ) { return false; };
        $result = $this->generator->createUser( [ 'username' => 'user', 'email' => 'invalid' ] );
        $this->assertFalse( $result['success'] );
        unset( $GLOBALS['_wp_function_overrides']['sanitize_user'] );
        unset( $GLOBALS['_wp_function_overrides']['is_email'] );
    }

    public function testCreateUserWithExistingUser(): void {
        $GLOBALS['_wp_function_overrides']['sanitize_user'] = function( $u, $s ) { return $u; };
        $GLOBALS['_wp_function_overrides']['is_email'] = function( $e ) { return true; };
        $GLOBALS['_wp_function_overrides']['username_exists'] = function( $u ) { return 42; };
        $result = $this->generator->createUser( [ 'username' => 'existing', 'email' => 'ex@test.com' ] );
        $this->assertTrue( $result['success'] );
        $this->assertSame( 42, $result['user_id'] );
        unset( $GLOBALS['_wp_function_overrides']['sanitize_user'] );
        unset( $GLOBALS['_wp_function_overrides']['is_email'] );
        unset( $GLOBALS['_wp_function_overrides']['username_exists'] );
    }

    public function testGenerateWithUsers(): void {
        $GLOBALS['_wp_function_overrides']['sanitize_user'] = function( $u, $s ) { return $u; };
        $GLOBALS['_wp_function_overrides']['is_email'] = function( $e ) { return true; };
        $GLOBALS['_wp_function_overrides']['username_exists'] = function( $u ) { return false; };
        $GLOBALS['_wp_function_overrides']['wp_insert_user'] = function( $d ) { return mt_rand( 100, 999 ); };
        $GLOBALS['_wp_function_overrides']['is_wp_error'] = function( $t ) { return false; };
        $GLOBALS['_wp_function_overrides']['get_role'] = function( $s ) { return null; };
        $GLOBALS['_wp_function_overrides']['add_role'] = function( $s, $n, $c ) { return null; };
        $result = $this->generator->generate( [
            'users' => [
                [ 'username' => 'user1', 'email' => 'user1@example.com' ],
                [ 'username' => 'user2', 'email' => 'user2@example.com' ],
            ],
        ] );
        $this->assertSame( 2, $result['created'] );
        unset( $GLOBALS['_wp_function_overrides']['sanitize_user'] );
        unset( $GLOBALS['_wp_function_overrides']['is_email'] );
        unset( $GLOBALS['_wp_function_overrides']['username_exists'] );
        unset( $GLOBALS['_wp_function_overrides']['wp_insert_user'] );
        unset( $GLOBALS['_wp_function_overrides']['is_wp_error'] );
        unset( $GLOBALS['_wp_function_overrides']['get_role'] );
        unset( $GLOBALS['_wp_function_overrides']['add_role'] );
    }
}
