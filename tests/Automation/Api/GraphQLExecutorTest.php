<?php
declare(strict_types=1);

namespace Tests\Automation\Api;

use AgencyAutomation\Automation\Api\GraphQLExecutor;
use AgencyAutomation\Automation\Api\GraphQLSchema;
use AgencyAutomation\Automation\Blueprint\BlueprintInterface;
use AgencyAutomation\Automation\Blueprint\BlueprintRepository;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgencyAutomation\Automation\Api\GraphQLExecutor
 * @covers \AgencyAutomation\Automation\Api\GraphQLSchema
 */
class GraphQLExecutorTest extends TestCase {

	/**
	 * Build a GraphQLExecutor wired to a stubbed BlueprintRepository so
	 * these tests never touch the filesystem-based auto-discovery in
	 * BlueprintRepository::autoDiscover() (and therefore never need a
	 * WordPress bootstrap). PHPUnit's mock replaces every public method
	 * of the concrete BlueprintRepository class outright, so the private
	 * autoDiscover() logic is simply never reached.
	 *
	 * @param array<string, BlueprintInterface> $blueprints Registered-by-slug fixture data.
	 * @return GraphQLExecutor
	 */
	private function makeExecutor( array $blueprints ): GraphQLExecutor {
		$repo = $this->createMock( BlueprintRepository::class );

		$repo->method( 'getAll' )->willReturn( $blueprints );

		$repo->method( 'get' )->willReturnCallback(
			static fn ( string $slug ): ?BlueprintInterface => $blueprints[ $slug ] ?? null
		);

		return new GraphQLExecutor( new GraphQLSchema( $repo ) );
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private function makeBlueprint( array $data ): BlueprintInterface {
		$blueprint = $this->createMock( BlueprintInterface::class );
		$blueprint->method( 'toArray' )->willReturn( $data );
		return $blueprint;
	}

	public function testBlueprintsQueryReturnsAllRepositoryData(): void {
		$ecommerce = $this->makeBlueprint( [
			'name'        => 'E-Commerce Site',
			'type'        => 'ecommerce',
			'description' => 'A full online store.',
		] );
		$blog = $this->makeBlueprint( [
			'name' => 'Blog',
			'type' => 'blog',
		] );

		$executor = $this->makeExecutor( [ 'ecommerce' => $ecommerce, 'blog' => $blog ] );

		$result = $executor->execute( '{ blueprints }' );

		self::assertSame( [], $result['errors'] );
		self::assertSame(
			[ $ecommerce->toArray(), $blog->toArray() ],
			$result['data']
		);
	}

	public function testUnknownQueryNameReturnsErrorAndNoData(): void {
		$executor = $this->makeExecutor( [] );

		$result = $executor->execute( '{ notARealQuery }' );

		self::assertNull( $result['data'] );
		self::assertNotEmpty( $result['errors'] );
		self::assertStringContainsString( 'notARealQuery', $result['errors'][0] );
	}

	public function testBlueprintQueryResolvesVariableAndFiltersFieldSelection(): void {
		$ecommerce = $this->makeBlueprint( [
			'name'        => 'E-Commerce Site',
			'type'        => 'ecommerce',
			'description' => 'A full online store.',
			'plugins'     => [ 'woocommerce' ],
		] );

		$executor = $this->makeExecutor( [ 'ecommerce' => $ecommerce ] );

		$result = $executor->execute(
			'{ blueprint(name: $n) { name type } }',
			[ 'n' => 'ecommerce' ]
		);

		self::assertSame( [], $result['errors'] );
		self::assertSame(
			[
				'name' => 'E-Commerce Site',
				'type' => 'ecommerce',
			],
			$result['data']
		);
	}

	public function testBlueprintQueryWithUnknownNameReturnsNullData(): void {
		$executor = $this->makeExecutor( [] );

		$result = $executor->execute( '{ blueprint(name: "does-not-exist") { name } }' );

		self::assertSame( [], $result['errors'] );
		self::assertNull( $result['data'] );
	}

	public function testMalformedQueryReturnsStructuredErrorInsteadOfThrowing(): void {
		$executor = $this->makeExecutor( [] );

		$result = $executor->execute( 'this is { not : valid graphql {{{' );

		self::assertNull( $result['data'] );
		self::assertNotEmpty( $result['errors'] );
		self::assertIsString( $result['errors'][0] );
	}

	public function testEmptyQueryReturnsStructuredError(): void {
		$executor = $this->makeExecutor( [] );

		$result = $executor->execute( '' );

		self::assertNull( $result['data'] );
		self::assertNotEmpty( $result['errors'] );
	}

	public function testSiteStatusStubReturnsDocumentedShape(): void {
		$executor = $this->makeExecutor( [] );

		$result = $executor->execute( '{ siteStatus(domain: "example.com") { domain status } }' );

		self::assertSame( [], $result['errors'] );
		self::assertSame(
			[
				'domain' => 'example.com',
				'status' => 'unknown',
			],
			$result['data']
		);
	}

	public function testDeploymentsStubReturnsEmptyList(): void {
		$executor = $this->makeExecutor( [] );

		$result = $executor->execute( '{ deployments }' );

		self::assertSame( [], $result['errors'] );
		self::assertSame( [], $result['data'] );
	}
}
