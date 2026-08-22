<?php
/**
 * Report Builder
 *
 * Implements the Builder pattern to construct a comprehensive performance
 * report. Collects recommendations from all service classes, aggregates
 * scores, and produces a structured report payload.
 *
 * @package ModernTheme\Performance
 * @since   1.0.0
 */

declare(strict_types=1);

namespace ModernTheme\Performance\Report;

/**
 * Builds a performance report by collecting recommendations and metrics.
 */
class ReportBuilder {

	/**
	 * The target URL for this report.
	 *
	 * @var string
	 */
	private ?string $url = null;

	/**
	 * Overall performance score (0-100).
	 *
	 * @var int|null
	 */
	private ?int $score = null;

	/**
	 * Collection of recommendations.
	 *
	 * @var array<int, Recommendation>
	 */
	private array $recommendations = [];

	/**
	 * Raw metrics data from various services.
	 *
	 * @var array<string, mixed>
	 */
	private array $metrics = [];

	/**
	 * Metadata about the report (timestamp, environment, etc.).
	 *
	 * @var array<string, mixed>
	 */
	private array $metadata = [];

	/**
	 * Error messages collected during the audit.
	 *
	 * @var array<int, string>
	 */
	private array $errors = [];

	/**
	 * Set the target URL.
	 *
	 * @param string $url The audited URL.
	 * @return self
	 */
	public function setUrl( string $url ): self {
		$this->url = $url;
		return $this;
	}

	/**
	 * Set the overall performance score.
	 *
	 * @param int $score Score 0-100.
	 * @return self
	 */
	public function setScore( int $score ): self {
		$this->score = max( 0, min( 100, $score ) );
		return $this;
	}

	/**
	 * Add a single recommendation.
	 *
	 * @param Recommendation $recommendation The recommendation to add.
	 * @return self
	 */
	public function addRecommendation( Recommendation $recommendation ): self {
		$this->recommendations[] = $recommendation;
		return $this;
	}

	/**
	 * Add multiple recommendations at once.
	 *
	 * @param array<int, Recommendation> $recommendations List of recommendations.
	 * @return self
	 */
	public function addRecommendations( array $recommendations ): self {
		foreach ( $recommendations as $rec ) {
			$this->addRecommendation( $rec );
		}
		return $this;
	}

	/**
	 * Set raw metrics data.
	 *
	 * @param string $key   Metric key.
	 * @param mixed  $value Metric value.
	 * @return self
	 */
	public function setMetric( string $key, $value ): self {
		$this->metrics[ $key ] = $value;
		return $this;
	}

	/**
	 * Set multiple metrics at once.
	 *
	 * @param array<string, mixed> $metrics Associative array of metrics.
	 * @return self
	 */
	public function setMetrics( array $metrics ): self {
		foreach ( $metrics as $key => $value ) {
			$this->setMetric( $key, $value );
		}
		return $this;
	}

	/**
	 * Set metadata about the report.
	 *
	 * @param string $key   Metadata key.
	 * @param mixed  $value Metadata value.
	 * @return self
	 */
	public function setMetadata( string $key, $value ): self {
		$this->metadata[ $key ] = $value;
		return $this;
	}

	/**
	 * Record an error that occurred during the audit.
	 *
	 * @param string $error Error description.
	 * @return self
	 */
	public function addError( string $error ): self {
		$this->errors[] = $error;
		return $this;
	}

	/**
	 * Build the final report array.
	 *
	 * @return array<string, mixed> Structured report.
	 */
	public function build(): array {
		$sorted = $this->recommendations;

		// Sort by priority score descending (highest impact, lowest effort first).
		usort(
			$sorted,
			function ( Recommendation $a, Recommendation $b ): int {
				return $b->getPriorityScore() - $a->getPriorityScore();
			}
		);

		$recommendationArrays = array_map(
			function ( Recommendation $rec ): array {
				return $rec->toArray();
			},
			$sorted
		);

		$categoryBreakdown = $this->buildCategoryBreakdown();

		return [
			'url'              => $this->url,
			'score'            => $this->score,
			'generated_at'     => current_time( 'c' ),
			'metadata'         => $this->metadata,
			'metrics'          => $this->metrics,
			'recommendations'  => $recommendationArrays,
			'categories'       => $categoryBreakdown,
			'errors'           => $this->errors,
			'summary'          => $this->buildSummary( $categoryBreakdown ),
		];
	}

	/**
	 * Build a category-breakdown summary.
	 *
	 * @return array<string, array{count: int, average_priority: float, top_impact: string}>
	 */
	private function buildCategoryBreakdown(): array {
		$grouped = [];

		foreach ( $this->recommendations as $rec ) {
			$cat = $rec->getCategory();
			if ( ! isset( $grouped[ $cat ] ) ) {
				$grouped[ $cat ] = [
					'recs'             => [],
					'priority_sum'     => 0,
				];
			}
			$grouped[ $cat ]['recs'][]         = $rec;
			$grouped[ $cat ]['priority_sum']  += $rec->getPriorityScore();
		}

		$breakdown = [];
		foreach ( $grouped as $category => $data ) {
			$count = count( $data['recs'] );
			$breakdown[ $category ] = [
				'count'            => $count,
				'average_priority' => $count > 0
					? round( $data['priority_sum'] / $count, 1 )
					: 0.0,
				'top_impact'       => $this->getTopImpact( $data['recs'] ),
			];
		}

		return $breakdown;
	}

	/**
	 * Determine the highest impact level present in a set of recommendations.
	 *
	 * @param array<int, Recommendation> $recommendations List of recommendations.
	 * @return string
	 */
	private function getTopImpact( array $recommendations ): string {
		$levels = [
			Recommendation::IMPACT_HIGH,
			Recommendation::IMPACT_MEDIUM,
			Recommendation::IMPACT_LOW,
		];

		foreach ( $levels as $level ) {
			foreach ( $recommendations as $rec ) {
				if ( $rec->getImpact() === $level ) {
					return $level;
				}
			}
		}

		return Recommendation::IMPACT_LOW;
	}

	/**
	 * Build a human-readable summary string.
	 *
	 * @param array<string, array{count: int, average_priority: float, top_impact: string}> $breakdown Category breakdown.
	 * @return array<string, mixed>
	 */
	private function buildSummary( array $breakdown ): array {
		$totalRecs = count( $this->recommendations );

		$highImpact   = 0;
		$mediumImpact = 0;
		$lowImpact    = 0;

		foreach ( $this->recommendations as $rec ) {
			switch ( $rec->getImpact() ) {
				case Recommendation::IMPACT_HIGH:
					$highImpact++;
					break;
				case Recommendation::IMPACT_MEDIUM:
					$mediumImpact++;
					break;
				default:
					$lowImpact++;
					break;
			}
		}

		return [
			'total_recommendations' => $totalRecs,
			'high_impact'           => $highImpact,
			'medium_impact'         => $mediumImpact,
			'low_impact'            => $lowImpact,
			'grade'                 => $this->calculateGrade(),
			'category_breakdown'    => $breakdown,
		];
	}

	/**
	 * Calculate a letter grade from the overall score.
	 *
	 * @return string
	 */
	private function calculateGrade(): string {
		if ( null === $this->score ) {
			return 'N/A';
		}

		return match ( true ) {
			$this->score >= 90 => 'A',
			$this->score >= 75 => 'B',
			$this->score >= 55 => 'C',
			$this->score >= 35 => 'D',
			default            => 'F',
		};
	}
}
