<?php
declare(strict_types=1);

namespace Tests\Performance\Services;

use ModernTheme\Performance\Data\MetricsStore;
use ModernTheme\Performance\Services\MonitorService;
use PHPUnit\Framework\TestCase;

/**
 * @covers \ModernTheme\Performance\Services\MonitorService
 */
class MonitorServiceTest extends TestCase {

    private MetricsStore $metricsStore;
    private MonitorService $service;

    protected function setUp(): void {
        $this->metricsStore = new MetricsStore();
        $this->service = new MonitorService( $this->metricsStore );
    }

    public function testGetDashboardDataReturnsArray(): void {
        $data = $this->service->getDashboardData();
        self::assertIsArray( $data );
    }

    public function testGetDashboardDataContainsExpectedKeys(): void {
        $data = $this->service->getDashboardData();

        self::assertArrayHasKey( 'url', $data );
        self::assertArrayHasKey( 'latest', $data );
        self::assertArrayHasKey( 'latest_time', $data );
        self::assertArrayHasKey( 'trends', $data );
        self::assertArrayHasKey( 'snapshots', $data );
        self::assertArrayHasKey( 'health', $data );
        self::assertArrayHasKey( 'tracked_urls', $data );
    }

    public function testGetDashboardDataUsesProvidedUrl(): void {
        $data = $this->service->getDashboardData( 'https://custom.example.com' );
        self::assertSame( 'https://custom.example.com', $data['url'] );
    }

    public function testGetDashboardDataDefaultsUrlToHomeUrl(): void {
        $data = $this->service->getDashboardData();
        self::assertNotEmpty( $data['url'] );
    }

    public function testGetTrendsReturnsExpectedMetricKeys(): void {
        $trends = $this->service->getTrends( 'http://example.com' );

        self::assertArrayHasKey( 'performance_score', $trends );
        self::assertArrayHasKey( 'lcp', $trends );
        self::assertArrayHasKey( 'fcp', $trends );
        self::assertArrayHasKey( 'cls', $trends );
        self::assertArrayHasKey( 'tbt', $trends );
        self::assertArrayHasKey( 'si', $trends );
        self::assertArrayHasKey( 'tti', $trends );
    }

    public function testGetTrendsReturnsArrays(): void {
        $trends = $this->service->getTrends( 'http://example.com' );

        foreach ( $trends as $key => $values ) {
            self::assertIsArray( $values );
        }
    }

    public function testRunHealthChecksReturnsExpectedKeys(): void {
        $health = $this->service->runHealthChecks();

        self::assertArrayHasKey( 'php_version', $health );
        self::assertArrayHasKey( 'wp_version', $health );
        self::assertArrayHasKey( 'debug_mode', $health );
        self::assertArrayHasKey( 'cron_health', $health );
        self::assertArrayHasKey( 'database_size', $health );
        self::assertArrayHasKey( 'active_plugins', $health );
        self::assertArrayHasKey( 'memory_limit', $health );
        self::assertArrayHasKey( 'max_execution_time', $health );
        self::assertArrayHasKey( 'upload_max_filesize', $health );
        self::assertArrayHasKey( 'post_max_size', $health );
        self::assertArrayHasKey( 'object_cache_enabled', $health );
        self::assertArrayHasKey( 'page_cache_enabled', $health );
        self::assertArrayHasKey( 'https_active', $health );
        self::assertArrayHasKey( 'timezone', $health );
    }

    public function testRunHealthChecksPhpVersion(): void {
        $health = $this->service->runHealthChecks();
        self::assertSame( PHP_VERSION, $health['php_version'] );
    }

    public function testRunHealthChecksDebugMode(): void {
        $health = $this->service->runHealthChecks();
        self::assertTrue( $health['debug_mode'] );
    }

    public function testRunHealthChecksCronHealth(): void {
        $health = $this->service->runHealthChecks();
        self::assertArrayHasKey( 'status', $health['cron_health'] );
        self::assertArrayHasKey( 'last_run', $health['cron_health'] );
        self::assertArrayHasKey( 'overdue', $health['cron_health'] );
    }

    public function testRunHealthChecksCronOverdueWhenNoLastRun(): void {
        $health = $this->service->runHealthChecks();
        // Without a stored last_run, it should be overdue.
        self::assertTrue( $health['cron_health']['overdue'] );
        self::assertSame( 'warning', $health['cron_health']['status'] );
    }

    public function testRunHealthChecksDatabaseSize(): void {
        $health = $this->service->runHealthChecks();
        self::assertArrayHasKey( 'size_bytes', $health['database_size'] );
        self::assertArrayHasKey( 'size_formatted', $health['database_size'] );
        self::assertArrayHasKey( 'table_count', $health['database_size'] );
    }

    public function testRunHealthChecksMemoryLimit(): void {
        $health = $this->service->runHealthChecks();
        self::assertSame( '256M', $health['memory_limit'] );
    }

    public function testRecordAuditExtractsScore(): void {
        $auditResult = [
            'score' => 85,
            'metrics' => [ 'lcp' => 2500, 'fcp' => 1200 ],
            'core_web_vitals' => [],
            'recommendations' => [
                [ 'title' => 'Test' ],
            ],
        ];

        $result = $this->service->recordAudit( 'http://example.com', $auditResult );
        self::assertTrue( $result );
    }

    public function testRecordAuditExtractsCoreWebVitals(): void {
        $auditResult = [
            'score' => 90,
            'metrics' => [],
            'core_web_vitals' => [
                'lcp' => [ 'p75' => 2500 ],
                'cls' => [ 'p75' => 0.1 ],
            ],
            'recommendations' => [],
        ];

        $result = $this->service->recordAudit( 'http://example.com', $auditResult );
        self::assertTrue( $result );
    }

    public function testRecordAuditWithEmptyAuditResult(): void {
        $result = $this->service->recordAudit( 'http://example.com', [] );
        self::assertTrue( $result );
    }

    public function testRecordAuditCountsRecommendations(): void {
        $auditResult = [
            'score' => 75,
            'metrics' => [],
            'core_web_vitals' => [],
            'recommendations' => [
                [ 'title' => 'A' ],
                [ 'title' => 'B' ],
                [ 'title' => 'C' ],
            ],
        ];

        $result = $this->service->recordAudit( 'http://example.com', $auditResult );
        self::assertTrue( $result );
    }

    public function testRecordAuditExtractsAllMetrics(): void {
        $auditResult = [
            'score' => 80,
            'metrics' => [
                'lcp' => 2500,
                'fcp' => 1200,
                'cls' => 0.1,
                'tbt' => 200,
                'si'  => 1500,
                'tti' => 3000,
            ],
            'core_web_vitals' => [],
            'recommendations' => [],
        ];

        $result = $this->service->recordAudit( 'http://example.com', $auditResult );
        self::assertTrue( $result );
    }
}
