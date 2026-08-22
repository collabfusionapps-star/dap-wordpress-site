<?php
/**
 * GraphQL Executor
 *
 * A minimal, intentionally-scoped parser and executor for a GraphQL-like
 * query subset over this project's automation domain (see GraphQLSchema).
 *
 * This is NOT a spec-compliant GraphQL implementation. It is a small,
 * defensible parser for one clearly documented query shape, built to
 * expose read-only automation data (blueprints, site status, deployment
 * stubs) without pulling in a full GraphQL grammar/parser dependency or
 * requiring the external WPGraphQL plugin. Supporting the full GraphQL
 * spec (fragments, nested field selections into related types, multiple
 * operations per document, mutations, directives, aliases, list/object
 * argument literals, introspection, etc.) is explicitly out of scope.
 *
 * Supported query shape:
 *
 *     { queryName }
 *     { queryName(arg: "value", arg2: $variableName) }
 *     { queryName(arg: "value") { field1 field2 } }
 *
 * - Exactly one top-level query per request (no batching, no mutations).
 * - Arguments are flat `name: value` pairs separated by commas. Values may
 *   be a double-quoted string (`"..."`, supporting `\"` and `\\` escapes),
 *   a variable reference (`$name`, resolved against the `variables` map
 *   passed to `execute()`), or a bareword (`true`/`false`/an integer/a
 *   float/a plain string with no quoting needed).
 * - An optional field-selection block (`{ field1 field2 }`) is a single
 *   flat, space-separated list of scalar field names — there is no
 *   support for selecting into nested objects/relations. When present,
 *   the resolver's result is filtered down to just those keys (applied
 *   per-item when the resolver returns a list of arrays). When absent,
 *   the resolver's full result is returned as-is.
 *
 * Parsing never throws and never lets a malformed query reach a fatal
 * error — any failure to match the supported shape, or reference to an
 * unknown query name, is reported back as a structured error string in
 * the returned `errors` array.
 *
 * @package AgencyAutomation\Automation\Api
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Api;

/**
 * Executes queries against a GraphQLSchema using the minimal query
 * grammar documented on this class.
 */
class GraphQLExecutor {

	/**
	 * Overall query shape: `{ name(args) { fields } }`, with the argument
	 * list and field-selection block both optional.
	 */
	private const QUERY_PATTERN = '/^\{\s*([A-Za-z_][A-Za-z0-9_]*)\s*(?:\(([^)]*)\))?\s*(?:\{([^{}]*)\})?\s*\}$/s';

	/**
	 * A single `name: value` argument, where value is a double-quoted
	 * string, a `$variable` reference, or an unquoted bareword.
	 */
	private const ARG_PATTERN = '/(?<name>[A-Za-z_][A-Za-z0-9_]*)\s*:\s*(?:"(?<str>(?:[^"\\\\]|\\\\.)*)"|\$(?<var>[A-Za-z_][A-Za-z0-9_]*)|(?<bare>[A-Za-z0-9_.\-]+))/';

	/**
	 * Schema providing the resolver map this executor dispatches to.
	 *
	 * @var GraphQLSchema
	 */
	private GraphQLSchema $schema;

	/**
	 * @param GraphQLSchema $schema Schema holding the query name => resolver map.
	 */
	public function __construct( GraphQLSchema $schema ) {
		$this->schema = $schema;
	}

	/**
	 * Execute a query string against the schema.
	 *
	 * @param string               $query     Query document, e.g. `{ blueprint(name: "ecommerce") { name type } }`.
	 * @param array<string, mixed> $variables Variables referenced by `$name` in the query.
	 * @return array{data: array|null, errors: string[]}
	 */
	public function execute( string $query, array $variables = [] ): array {
		$query = trim( $query );

		if ( '' === $query ) {
			return [
				'data'   => null,
				'errors' => [ 'Empty query.' ],
			];
		}

		if ( ! preg_match( self::QUERY_PATTERN, $query, $matches ) ) {
			return [
				'data'   => null,
				'errors' => [
					'Unable to parse query. Expected a shape like '
					. '"{ queryName }" or "{ queryName(arg: \"value\") { field1 field2 } }".',
				],
			];
		}

		$queryName    = $matches[1];
		$argsString   = $matches[2] ?? '';
		$fieldsString = $matches[3] ?? '';

		$resolvers = $this->schema->getResolvers();

		if ( ! isset( $resolvers[ $queryName ] ) ) {
			return [
				'data'   => null,
				'errors' => [
					sprintf(
						'Unknown query "%s". Available queries: %s.',
						$queryName,
						implode( ', ', $this->schema->getQueryNames() )
					),
				],
			];
		}

		$args = $this->parseArgs( $argsString, $variables );

		try {
			$result = ( $resolvers[ $queryName ] )( $args );
		} catch ( \Throwable $e ) {
			return [
				'data'   => null,
				'errors' => [
					sprintf( 'Resolver for "%s" failed: %s', $queryName, $e->getMessage() ),
				],
			];
		}

		$fields = $this->parseFields( $fieldsString );

		if ( ! empty( $fields ) && is_array( $result ) ) {
			$result = $this->applySelection( $result, $fields );
		}

		return [
			'data'   => $result,
			'errors' => [],
		];
	}

	/**
	 * Parse the argument list of a query into a resolved associative array.
	 *
	 * @param string               $argsString Raw text between the parentheses, e.g. `name: "ecommerce", limit: $n`.
	 * @param array<string, mixed> $variables  Variables to resolve `$name` references against.
	 * @return array<string, mixed>
	 */
	private function parseArgs( string $argsString, array $variables ): array {
		$argsString = trim( $argsString );
		if ( '' === $argsString ) {
			return [];
		}

		if ( ! preg_match_all( self::ARG_PATTERN, $argsString, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL ) ) {
			return [];
		}

		$args = [];

		foreach ( $matches as $match ) {
			$name = $match['name'];

			if ( null !== $match['str'] ) {
				$args[ $name ] = str_replace( [ '\\"', '\\\\' ], [ '"', '\\' ], $match['str'] );
				continue;
			}

			if ( null !== $match['var'] ) {
				$args[ $name ] = $variables[ $match['var'] ] ?? null;
				continue;
			}

			$bare = $match['bare'] ?? '';

			if ( 'true' === $bare ) {
				$args[ $name ] = true;
			} elseif ( 'false' === $bare ) {
				$args[ $name ] = false;
			} elseif ( 'null' === $bare ) {
				$args[ $name ] = null;
			} elseif ( is_numeric( $bare ) ) {
				$args[ $name ] = str_contains( $bare, '.' ) ? (float) $bare : (int) $bare;
			} else {
				$args[ $name ] = $bare;
			}
		}

		return $args;
	}

	/**
	 * Parse a flat field-selection block into a list of field names.
	 *
	 * @param string $fieldsString Raw text between the selection braces, e.g. `name type`.
	 * @return array<int, string>
	 */
	private function parseFields( string $fieldsString ): array {
		$fieldsString = trim( $fieldsString );
		if ( '' === $fieldsString ) {
			return [];
		}

		preg_match_all( '/[A-Za-z_][A-Za-z0-9_]*/', $fieldsString, $matches );

		return $matches[0];
	}

	/**
	 * Filter a resolver's result down to the requested fields. Applied
	 * per-item when the result is a list of arrays; applied directly when
	 * the result is a single associative array.
	 *
	 * @param array<int|string, mixed> $result Resolver result.
	 * @param array<int, string>       $fields Field names to keep.
	 * @return array<int|string, mixed>
	 */
	private function applySelection( array $result, array $fields ): array {
		$keep = array_flip( $fields );

		if ( array_is_list( $result ) ) {
			return array_map(
				static function ( $item ) use ( $keep ) {
					return is_array( $item ) ? array_intersect_key( $item, $keep ) : $item;
				},
				$result
			);
		}

		return array_intersect_key( $result, $keep );
	}
}
