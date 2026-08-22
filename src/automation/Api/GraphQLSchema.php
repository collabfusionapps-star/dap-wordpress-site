<?php
/**
 * GraphQL Schema
 *
 * Defines the query surface exposed by the automation module's minimal
 * GraphQL-like query layer (see GraphQLExecutor for the parser that
 * consumes this schema). Each query name maps to a resolver Closure that
 * accepts a resolved associative-array of arguments and returns plain
 * array data (or null), ready for JSON encoding.
 *
 * This schema is deliberately small and hand-wired rather than generated
 * from type definitions — it exists to expose this project's own
 * automation domain data (blueprints, and stubs for site status /
 * deployments) over a query-shaped API, independent of installing the
 * external WPGraphQL plugin.
 *
 * @package AgencyAutomation\Automation\Api
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Api;

use AgencyAutomation\Automation\Blueprint\BlueprintRepository;

/**
 * Holds the map of query name => resolver Closure for the automation
 * domain's GraphQL-like API.
 */
class GraphQLSchema {

	/**
	 * Blueprint repository — source of truth for the `blueprints` and
	 * `blueprint` queries.
	 *
	 * @var BlueprintRepository
	 */
	private BlueprintRepository $blueprintRepository;

	/**
	 * @param BlueprintRepository $blueprintRepository Repository used to resolve blueprint queries.
	 */
	public function __construct( BlueprintRepository $blueprintRepository ) {
		$this->blueprintRepository = $blueprintRepository;
	}

	/**
	 * Get the map of query name => resolver Closure.
	 *
	 * Every resolver has the signature `function ( array $args ): mixed`
	 * and returns either an array (single object), a list of arrays, or
	 * null. Resolvers must not throw — the executor treats an uncaught
	 * exception as an internal error, not a normal empty result, but
	 * resolvers here are simple enough that they don't need to throw at
	 * all; missing/invalid args just produce an empty/null result.
	 *
	 * @return array<string, \Closure>
	 */
	public function getResolvers(): array {
		return [

			/**
			 * `blueprints` — list every registered site blueprint as a
			 * plain array (slug, label, description, pages, plugins, ...).
			 *
			 * No arguments.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			'blueprints' => function ( array $args ): array {
				$blueprints = [];
				foreach ( $this->blueprintRepository->getAll() as $blueprint ) {
					$blueprints[] = $blueprint->toArray();
				}
				return $blueprints;
			},

			/**
			 * `blueprint(name: "...")` — fetch a single blueprint by its
			 * slug. Returns null when `name` is missing or unknown.
			 *
			 * @return array<string, mixed>|null
			 */
			'blueprint' => function ( array $args ): ?array {
				$name = isset( $args['name'] ) ? (string) $args['name'] : '';
				if ( '' === $name ) {
					return null;
				}

				$blueprint = $this->blueprintRepository->get( $name );
				return null !== $blueprint ? $blueprint->toArray() : null;
			},

			/**
			 * `siteStatus(domain: "...")` — STUB. A full implementation
			 * would delegate to a live-check provisioner (e.g. hitting the
			 * target site's health-check endpoint or querying hosting
			 * infrastructure state via CloudPanelProvisioner) rather than
			 * returning a static 'unknown' status. Wiring that up is out
			 * of scope here — there is no such live-check provisioner in
			 * this codebase yet — so this resolver documents the shape a
			 * real implementation must return and nothing more.
			 *
			 * @return array{domain: string, status: string, checkedAt: string}
			 */
			'siteStatus' => function ( array $args ): array {
				$domain = isset( $args['domain'] ) ? (string) $args['domain'] : '';

				return [
					'domain'    => $domain,
					'status'    => 'unknown',
					'checkedAt' => gmdate( 'c' ),
				];
			},

			/**
			 * `deployments` — STUB. This codebase has no deployment-log
			 * storage yet (see DeploymentEngine, which executes deploys
			 * but does not persist a queryable history), so this resolver
			 * always returns an empty list. Once a deployment log table or
			 * option store exists, wire it in here.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			'deployments' => function ( array $args ): array {
				return [];
			},
		];
	}

	/**
	 * Get the list of query names this schema exposes.
	 *
	 * @return array<int, string>
	 */
	public function getQueryNames(): array {
		return array_keys( $this->getResolvers() );
	}
}
