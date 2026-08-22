<?php
declare(strict_types=1);

namespace Tests\Automation\Blueprint;

use AgencyAutomation\Automation\Blueprint\BlueprintRepository;
use AgencyAutomation\Automation\Blueprint\BlueprintInterface;
use PHPUnit\Framework\TestCase;

/**
 * @covers \AgencyAutomation\Automation\Blueprint\BlueprintRepository
 */
class BlueprintRepositoryTest extends TestCase {

    private BlueprintRepository $repo;

    protected function setUp(): void {
        $this->repo = new BlueprintRepository();
    }

    public function testRegisterAddsBlueprint(): void {
        $bp = $this->createMock( BlueprintInterface::class );
        $bp->method( 'getSlug' )->willReturn( 'custom' );

        $this->repo->register( $bp );

        self::assertTrue( $this->repo->has( 'custom' ) );
    }

    public function testRegisterReturnsSelfForChaining(): void {
        $bp = $this->createMock( BlueprintInterface::class );
        $bp->method( 'getSlug' )->willReturn( 'chain' );

        $result = $this->repo->register( $bp );
        self::assertSame( $this->repo, $result );
    }

    public function testGetReturnsRegisteredBlueprint(): void {
        $bp = $this->createMock( BlueprintInterface::class );
        $bp->method( 'getSlug' )->willReturn( 'test-get' );

        $this->repo->register( $bp );

        self::assertSame( $bp, $this->repo->get( 'test-get' ) );
    }

    public function testGetReturnsNullForUnknownSlug(): void {
        self::assertNull( $this->repo->get( 'nonexistent' ) );
    }

    public function testGetAllReturnsAllRegistered(): void {
        $bp1 = $this->createMock( BlueprintInterface::class );
        $bp1->method( 'getSlug' )->willReturn( 'one' );
        $bp2 = $this->createMock( BlueprintInterface::class );
        $bp2->method( 'getSlug' )->willReturn( 'two' );

        $this->repo->register( $bp1 );
        $this->repo->register( $bp2 );

        $all = $this->repo->getAll();
        self::assertArrayHasKey( 'one', $all );
        self::assertArrayHasKey( 'two', $all );
    }

    public function testGetSlugsReturnsAllSlugs(): void {
        $bp1 = $this->createMock( BlueprintInterface::class );
        $bp1->method( 'getSlug' )->willReturn( 'alpha' );
        $bp2 = $this->createMock( BlueprintInterface::class );
        $bp2->method( 'getSlug' )->willReturn( 'beta' );

        $this->repo->register( $bp1 );
        $this->repo->register( $bp2 );

        $slugs = $this->repo->getSlugs();
        self::assertContains( 'alpha', $slugs );
        self::assertContains( 'beta', $slugs );
    }

    public function testHasReturnsTrueForExisting(): void {
        $bp = $this->createMock( BlueprintInterface::class );
        $bp->method( 'getSlug' )->willReturn( 'exists' );

        $this->repo->register( $bp );
        self::assertTrue( $this->repo->has( 'exists' ) );
    }

    public function testHasReturnsFalseForMissing(): void {
        self::assertFalse( $this->repo->has( 'missing' ) );
    }

    public function testCountReturnsCorrectNumber(): void {
        $bp1 = $this->createMock( BlueprintInterface::class );
        $bp1->method( 'getSlug' )->willReturn( 'a' );
        $bp2 = $this->createMock( BlueprintInterface::class );
        $bp2->method( 'getSlug' )->willReturn( 'b' );

        $initialCount = $this->repo->count();
        $this->repo->register( $bp1 );
        self::assertSame( $initialCount + 1, $this->repo->count() );
        $this->repo->register( $bp2 );
        self::assertSame( $initialCount + 2, $this->repo->count() );
    }

    public function testToArrayReturnsArrayOfBlueprintArrays(): void {
        $bp = $this->createMock( BlueprintInterface::class );
        $bp->method( 'getSlug' )->willReturn( 'toArray-test' );
        $bp->method( 'toArray' )->willReturn( [ 'slug' => 'toArray-test', 'label' => 'Test' ] );

        $this->repo->register( $bp );

        $arr = $this->repo->toArray();
        self::assertArrayHasKey( 'toArray-test', $arr );
        self::assertSame( 'Test', $arr['toArray-test']['label'] );
    }

    public function testAutoDiscoverLoadsBlueprintTypes(): void {
        // The repository auto-discovers blueprint types from the Types directory.
        $all = $this->repo->getAll();

        // Should auto-discover at least the built-in blueprint types.
        self::assertArrayHasKey( 'blog', $all );
        self::assertArrayHasKey( 'corporate', $all );
        self::assertArrayHasKey( 'ecommerce', $all );
        self::assertArrayHasKey( 'landing', $all );
        self::assertArrayHasKey( 'membership', $all );
    }

    public function testAutoDiscoverDoesNotDuplicate(): void {
        // Calling getAll() multiple times should not duplicate blueprints.
        $this->repo->getAll();
        $all = $this->repo->getAll();

        self::assertCount( 5, $all );
    }

    public function testAutoDiscoverSkipsAlreadyRegistered(): void {
        $bp = $this->createMock( BlueprintInterface::class );
        $bp->method( 'getSlug' )->willReturn( 'blog' );

        $this->repo->register( $bp );
        $all = $this->repo->getAll();

        // The manually registered one should take precedence.
        self::assertSame( $bp, $all['blog'] );
    }
}
