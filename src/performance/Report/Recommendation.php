<?php
/**
 * Recommendation Value Object
 *
 * Represents a single performance recommendation with a category,
 * impact level, effort level, actionable steps, and estimated
 * improvement percentage.
 *
 * @package ModernTheme\Performance
 * @since   1.0.0
 */

declare(strict_types=1);

namespace ModernTheme\Performance\Report;

/**
 * Immutable value object for a performance recommendation.
 */
class Recommendation {

	public const IMPACT_HIGH   = 'high';
	public const IMPACT_MEDIUM = 'medium';
	public const IMPACT_LOW    = 'low';

	public const EFFORT_HIGH   = 'high';
	public const EFFORT_MEDIUM = 'medium';
	public const EFFORT_LOW    = 'low';

	public const CATEGORY_PAGE_SPEED  = 'page-speed';
	public const CATEGORY_DATABASE    = 'database';
	public const CATEGORY_ASSETS      = 'assets';
	public const CATEGORY_IMAGES      = 'images';
	public const CATEGORY_CACHING     = 'caching';
	public const CATEGORY_HOSTING     = 'hosting';
	public const CATEGORY_GENERAL     = 'general';

	/**
	 * Human-readable title of the recommendation.
	 *
	 * @var string
	 */
	private string $title;

	/**
	 * Detailed description explaining why this matters.
	 *
	 * @var string
	 */
	private string $description;

	/**
	 * Impact level: high, medium, or low.
	 *
	 * @var string
	 */
	private string $impact;

	/**
	 * Effort level: high, medium, or low.
	 *
	 * @var string
	 */
	private string $effort;

	/**
	 * Category grouping for the recommendation.
	 *
	 * @var string
	 */
	private string $category;

	/**
	 * Actionable steps to implement the recommendation.
	 *
	 * @var array<int, string>
	 */
	private array $steps;

	/**
	 * Estimated improvement percentage (0-100).
	 *
	 * @var int
	 */
	private int $estimatedImprovement;

	/**
	 * Optional metric key this recommendation targets.
	 *
	 * @var string|null
	 */
	private ?string $metricKey;

	/**
	 * Constructor.
	 *
	 * @param string   $title                Human-readable title.
	 * @param string   $description          Detailed description.
	 * @param string   $impact               Impact level (self::IMPACT_*).
	 * @param string   $effort               Effort level (self::EFFORT_*).
	 * @param string   $category             Category (self::CATEGORY_*).
	 * @param array<int, string> $steps      Actionable steps.
	 * @param int      $estimatedImprovement Estimated improvement 0-100.
	 * @param string|null $metricKey         Optional metric key this targets.
	 */
	public function __construct(
		string $title,
		string $description,
		string $impact = self::IMPACT_MEDIUM,
		string $effort = self::EFFORT_MEDIUM,
		string $category = self::CATEGORY_GENERAL,
		array $steps = [],
		int $estimatedImprovement = 0,
		?string $metricKey = null
	) {
		$this->title                = $title;
		$this->description          = $description;
		$this->impact               = $impact;
		$this->effort               = $effort;
		$this->category             = $category;
		$this->steps                = $steps;
		$this->estimatedImprovement = max( 0, min( 100, $estimatedImprovement ) );
		$this->metricKey            = $metricKey;
	}

	/**
	 * Get the title.
	 *
	 * @return string
	 */
	public function getTitle(): string {
		return $this->title;
	}

	/**
	 * Get the description.
	 *
	 * @return string
	 */
	public function getDescription(): string {
		return $this->description;
	}

	/**
	 * Get the impact level.
	 *
	 * @return string
	 */
	public function getImpact(): string {
		return $this->impact;
	}

	/**
	 * Get the effort level.
	 *
	 * @return string
	 */
	public function getEffort(): string {
		return $this->effort;
	}

	/**
	 * Get the category.
	 *
	 * @return string
	 */
	public function getCategory(): string {
		return $this->category;
	}

	/**
	 * Get the actionable steps.
	 *
	 * @return array<int, string>
	 */
	public function getSteps(): array {
		return $this->steps;
	}

	/**
	 * Get the estimated improvement percentage.
	 *
	 * @return int
	 */
	public function getEstimatedImprovement(): int {
		return $this->estimatedImprovement;
	}

	/**
	 * Get the target metric key.
	 *
	 * @return string|null
	 */
	public function getMetricKey(): ?string {
		return $this->metricKey;
	}

	/**
	 * Return a computed priority score (higher = do first).
	 *
	 * Factors: impact weight (3/2/1) * (100 - effort weight (1/2/3)).
	 * Max score: 9 (high impact, low effort).
	 *
	 * @return int Priority score from 0-9.
	 */
	public function getPriorityScore(): int {
		$impactWeights = [
			self::IMPACT_HIGH   => 3,
			self::IMPACT_MEDIUM => 2,
			self::IMPACT_LOW    => 1,
		];

		$effortWeights = [
			self::EFFORT_LOW    => 1,
			self::EFFORT_MEDIUM => 2,
			self::EFFORT_HIGH   => 3,
		];

		$impactWeight = $impactWeights[ $this->impact ] ?? 1;
		$effortWeight = $effortWeights[ $this->effort ] ?? 2;

		return $impactWeight * ( 4 - $effortWeight );
	}

	/**
	 * Convert the recommendation to an associative array.
	 *
	 * @return array<string, mixed>
	 */
	public function toArray(): array {
		return [
			'title'                => $this->title,
			'description'          => $this->description,
			'impact'               => $this->impact,
			'effort'               => $this->effort,
			'category'             => $this->category,
			'steps'                => $this->steps,
			'estimated_improvement' => $this->estimatedImprovement,
			'metric_key'           => $this->metricKey,
			'priority_score'       => $this->getPriorityScore(),
		];
	}
}
