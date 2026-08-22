<?php
/**
 * Backup Runner
 *
 * Runs a full WordPress backup: dumps the database with `mysqldump`,
 * archives the dump plus the uploads directory with `tar`, and uploads
 * the resulting archive to S3 using a hand-rolled AWS Signature Version 4
 * implementation (no AWS SDK dependency, matching this codebase's
 * "REST calls with manual auth" style — see CloudPanelProvisioner).
 *
 * Also provides `listBackups()` (S3 ListObjectsV2) and `verifyRestore()`
 * (download + checksum comparison against a local manifest recorded at
 * upload time). `verifyRestore()` is an INTEGRITY check only — it proves
 * the bytes stored in S3 match what was uploaded, not that the database
 * dump actually restores and the site boots. A full restore-and-boot
 * drill is out of scope here.
 *
 * @package AgencyAutomation\Automation\Backup
 * @since   1.0.0
 */

declare(strict_types=1);

namespace AgencyAutomation\Automation\Backup;

use AgencyAutomation\Automation\Http\RetryableRequestTrait;

/**
 * Backs up the WordPress database and uploads to S3 (no AWS SDK).
 */
class BackupRunner {
	use RetryableRequestTrait;

	/**
	 * S3 bucket name.
	 *
	 * @var string
	 */
	private string $s3Bucket;

	/**
	 * S3 region (e.g. 'us-east-1').
	 *
	 * @var string
	 */
	private string $s3Region;

	/**
	 * S3 access key.
	 *
	 * @var string
	 */
	private string $s3AccessKey;

	/**
	 * S3 secret key.
	 *
	 * @var string
	 */
	private string $s3SecretKey;

	/**
	 * Local working directory for dumps, archives, and the manifest.
	 *
	 * @var string
	 */
	private string $backupDir;

	/**
	 * HTTP request timeout in seconds.
	 *
	 * @var int
	 */
	private int $timeout;

	/**
	 * Retries for 429/5xx S3 responses before giving up.
	 *
	 * @var int
	 */
	private int $maxRetries;

	/**
	 * Constructor.
	 *
	 * @param string $s3Bucket    S3 bucket name (BACKUP_S3_BUCKET).
	 * @param string $s3Region    S3 region (BACKUP_S3_REGION).
	 * @param string $s3AccessKey S3 access key (BACKUP_S3_ACCESS_KEY).
	 * @param string $s3SecretKey S3 secret key (BACKUP_S3_SECRET_KEY).
	 * @param string $backupDir   Local working directory. Defaults to a
	 *                            'wp-backups' folder in the system temp dir.
	 * @param int    $timeout     HTTP request timeout in seconds.
	 * @param int    $maxRetries  Retries for 429/5xx responses (exponential backoff).
	 */
	public function __construct(
		string $s3Bucket,
		string $s3Region,
		string $s3AccessKey,
		string $s3SecretKey,
		string $backupDir = '',
		int $timeout = 120,
		int $maxRetries = 3
	) {
		$this->s3Bucket    = $s3Bucket;
		$this->s3Region    = $s3Region;
		$this->s3AccessKey = $s3AccessKey;
		$this->s3SecretKey = $s3SecretKey;
		$this->backupDir   = '' !== $backupDir ? rtrim( $backupDir, '/\\' ) : sys_get_temp_dir() . '/wp-backups';
		$this->timeout     = $timeout;
		$this->maxRetries  = $maxRetries;
	}

	/**
	 * Run a full backup: dump DB, archive, upload to S3.
	 *
	 * ## Config parameters:
	 * - db_host, db_name, db_user, db_password: string — DB credentials.
	 *   Falls back to WordPress's DB_HOST/DB_NAME/DB_USER/DB_PASSWORD
	 *   constants when not provided and defined.
	 * - uploadsDir: string — Path to wp-content/uploads. Falls back to
	 *   wp_upload_dir()['basedir'] when running inside WordPress.
	 *
	 * @param array<string, mixed> $config Backup configuration.
	 * @return array{success: bool, messages: array<int, string>, errors: array<int, string>, data: array{key?: string, size?: int, timestamp?: string}}
	 */
	public function run( array $config = [] ): array {
		$messages = [];
		$errors   = [];

		if ( ! is_dir( $this->backupDir ) && ! mkdir( $this->backupDir, 0755, true ) && ! is_dir( $this->backupDir ) ) {
			return [
				'success'  => false,
				'messages' => [],
				'errors'   => [ sprintf( 'Could not create backup directory: %s', $this->backupDir ) ],
				'data'     => [],
			];
		}

		$now       = new \DateTimeImmutable( 'now', new \DateTimeZone( 'UTC' ) );
		$timestamp = $now->format( 'Ymd-His' );

		$sqlPath     = $this->backupDir . '/db-' . $timestamp . '.sql';
		$archivePath = $this->backupDir . '/backup-' . $timestamp . '.tar.gz';

		$messages[] = sprintf( 'Starting backup run %s...', $timestamp );

		if ( ! $this->dumpDatabase( $sqlPath, $config ) ) {
			$errors[] = 'Database dump failed. Check that mysqldump is installed and DB credentials are correct.';
			return [ 'success' => false, 'messages' => $messages, 'errors' => $errors, 'data' => [] ];
		}
		$messages[] = sprintf( 'Database dumped to %s.', $sqlPath );

		$uploadsDir = (string) ( $config['uploadsDir'] ?? $this->resolveUploadsDir() );

		if ( ! $this->createArchive( $sqlPath, $archivePath, $uploadsDir ) ) {
			$errors[] = 'Archive creation failed. Check that `tar` is available on the server.';
			return [ 'success' => false, 'messages' => $messages, 'errors' => $errors, 'data' => [] ];
		}
		$messages[] = sprintf( 'Archive created at %s.', $archivePath );

		$key = 'backups/' . basename( $archivePath );

		$uploadResult = $this->uploadToS3( $archivePath, $key );

		if ( ! $uploadResult['success'] ) {
			$errors[] = $uploadResult['error'] ?? 'S3 upload failed for an unknown reason.';
			return [ 'success' => false, 'messages' => $messages, 'errors' => $errors, 'data' => [] ];
		}

		$size     = filesize( $archivePath );
		$size     = false !== $size ? $size : 0;
		$checksum = hash_file( 'sha256', $archivePath );
		$checksum = false !== $checksum ? $checksum : '';

		$this->recordManifestEntry( $key, $checksum, $size, $timestamp );

		$messages[] = sprintf(
			'Uploaded to s3://%s/%s (%d bytes, sha256 %s).',
			$this->s3Bucket,
			$key,
			$size,
			$checksum
		);

		return [
			'success'  => true,
			'messages' => $messages,
			'errors'   => $errors,
			'data'     => [
				'key'       => $key,
				'size'      => $size,
				'timestamp' => $timestamp,
			],
		];
	}

	/**
	 * Dump the WordPress database with `mysqldump`.
	 *
	 * Protected (not private) so tests can stub the actual shell-out —
	 * mirrors how the rest of this codebase structures shell-based
	 * operations for testability (see SSLProvisioner, which keeps its
	 * exec() calls in small private helpers this class further isolates
	 * behind an overridable seam).
	 *
	 * The DB password is passed via the MYSQL_PWD environment variable
	 * rather than as a CLI argument so it doesn't leak into `ps`/process
	 * listings visible to other users on shared hosts.
	 *
	 * @param string               $outputPath Path to write the .sql dump to.
	 * @param array<string, mixed> $config     Optional db_host/db_name/db_user/db_password overrides.
	 * @return bool True on success (mysqldump exited 0 and produced a non-empty file).
	 */
	protected function dumpDatabase( string $outputPath, array $config = [] ): bool {
		$host = (string) ( $config['db_host'] ?? ( defined( 'DB_HOST' ) ? DB_HOST : 'localhost' ) );
		$name = (string) ( $config['db_name'] ?? ( defined( 'DB_NAME' ) ? DB_NAME : '' ) );
		$user = (string) ( $config['db_user'] ?? ( defined( 'DB_USER' ) ? DB_USER : '' ) );
		$pass = (string) ( $config['db_password'] ?? ( defined( 'DB_PASSWORD' ) ? DB_PASSWORD : '' ) );

		if ( '' === $name || '' === $user ) {
			return false;
		}

		$previousPwd = getenv( 'MYSQL_PWD' );
		putenv( 'MYSQL_PWD=' . $pass );

		$stderrPath = $outputPath . '.stderr';
		$cmd = sprintf(
			'mysqldump --host=%s --user=%s %s > %s 2>%s',
			escapeshellarg( $host ),
			escapeshellarg( $user ),
			escapeshellarg( $name ),
			escapeshellarg( $outputPath ),
			escapeshellarg( $stderrPath )
		);

		$output   = [];
		$exitCode = 0;
		exec( $cmd, $output, $exitCode );

		if ( file_exists( $stderrPath ) && filesize( $stderrPath ) > 0 ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( file_get_contents( $stderrPath ) );
			}
			@unlink( $stderrPath );
		}

		putenv( false === $previousPwd ? 'MYSQL_PWD' : 'MYSQL_PWD=' . $previousPwd );

		if ( 0 !== $exitCode ) {
			return false;
		}

		return file_exists( $outputPath ) && filesize( $outputPath ) > 0;
	}

	/**
	 * Archive the SQL dump plus the uploads directory into a single .tar.gz.
	 *
	 * Protected for the same testability reason as dumpDatabase().
	 *
	 * Shells out to `tar` rather than using PHP's PharData: PharData's
	 * .tar.gz writer requires `phar.readonly = Off`, which is disabled by
	 * default on most hosts (and often locked down on shared hosting).
	 * Shelling out to `tar` has no such constraint, is present on every
	 * Linux server this tooling targets, and matches this codebase's
	 * existing convention (SSLProvisioner) of driving system tools via
	 * exec() rather than reimplementing them in PHP.
	 *
	 * @param string $sqlPath     Path to the .sql dump produced by dumpDatabase().
	 * @param string $archivePath Path to write the .tar.gz archive to.
	 * @param string $uploadsDir  Path to wp-content/uploads to include. Skipped if empty or missing.
	 * @return bool True on success (tar exited 0 and produced the archive file).
	 */
	protected function createArchive( string $sqlPath, string $archivePath, string $uploadsDir = '' ): bool {
		$targets = [ escapeshellarg( $sqlPath ) ];
		if ( '' !== $uploadsDir && is_dir( $uploadsDir ) ) {
			$targets[] = escapeshellarg( $uploadsDir );
		}

		$cmd = sprintf( 'tar -czf %s %s 2>&1', escapeshellarg( $archivePath ), implode( ' ', $targets ) );

		$output   = [];
		$exitCode = 0;
		exec( $cmd, $output, $exitCode );

		if ( 0 !== $exitCode ) {
			return false;
		}

		return file_exists( $archivePath );
	}

	/**
	 * Verify a previously-uploaded backup's integrity.
	 *
	 * Downloads the object from S3, hashes it, and compares against the
	 * checksum recorded in the local manifest at upload time. This is an
	 * INTEGRITY check (the stored bytes match what was uploaded) — it is
	 * NOT a full database-restore-and-boot test, which is out of scope.
	 *
	 * @param string $backupKey S3 object key (as returned in run()'s data.key or listBackups()).
	 * @return array{success: bool, messages: array<int, string>}
	 */
	public function verifyRestore( string $backupKey ): array {
		$manifest = $this->readManifest();

		if ( ! isset( $manifest[ $backupKey ] ) ) {
			return [
				'success'  => false,
				'messages' => [
					sprintf(
						'No manifest entry for "%s" — cannot verify integrity without a checksum recorded at upload time.',
						$backupKey
					),
				],
			];
		}

		$result = $this->apiRequest( 'GET', '/' . ltrim( $backupKey, '/' ) );

		if ( ! $result['success'] ) {
			return [
				'success'  => false,
				'messages' => [
					sprintf(
						'Could not download "%s" from S3 for verification: %s',
						$backupKey,
						$result['error'] ?? 'unknown error'
					),
				],
			];
		}

		$expectedChecksum = (string) ( $manifest[ $backupKey ]['checksum'] ?? '' );
		$expectedSize      = (int) ( $manifest[ $backupKey ]['size'] ?? 0 );
		$downloadedChecksum = hash( 'sha256', $result['body'] );
		$actualSize          = strlen( $result['body'] );

		if ( '' === $expectedChecksum || ! hash_equals( $expectedChecksum, $downloadedChecksum ) ) {
			return [
				'success'  => false,
				'messages' => [
					sprintf(
						'Integrity check FAILED for "%s": expected sha256 %s, got %s.',
						$backupKey,
						'' !== $expectedChecksum ? $expectedChecksum : '(none recorded)',
						$downloadedChecksum
					),
				],
			];
		}

		if ( $expectedSize !== $actualSize ) {
			return [
				'success'  => false,
				'messages' => [
					sprintf(
						'Size mismatch for "%s": expected %d bytes, got %d bytes.',
						$backupKey,
						$expectedSize,
						$actualSize
					),
				],
			];
		}

		return [
			'success'  => true,
			'messages' => [
				sprintf(
					'Integrity verified for "%s" (sha256 %s, %d bytes). This confirms the stored bytes match what was uploaded — it is not a full restore-and-boot test.',
					$backupKey,
					$downloadedChecksum,
					$actualSize
				),
			],
		];
	}

	/**
	 * List backups stored in the S3 bucket (S3 ListObjectsV2).
	 *
	 * @return array<int, array{key: string, size: int, lastModified: string}>
	 */
	public function listBackups(): array {
		$result = $this->apiRequest( 'GET', '/?list-type=2' );

		if ( ! $result['success'] ) {
			return [];
		}

		$xml = @simplexml_load_string( $result['body'] );
		if ( false === $xml ) {
			return [];
		}

		$backups = [];
		foreach ( $xml->Contents as $object ) {
			$backups[] = [
				'key'          => (string) $object->Key,
				'size'         => (int) $object->Size,
				'lastModified' => (string) $object->LastModified,
			];
		}

		return $backups;
	}

	/**
	 * Sign an S3 request with AWS Signature Version 4.
	 *
	 * Implements the documented SigV4 algorithm end to end: build the
	 * canonical request (method, URI, query string, headers, signed
	 * headers list, payload hash) → hash it → build the string to sign
	 * (algorithm, date, credential scope, hashed canonical request) →
	 * derive the signing key via the AWS4/date/region/service/aws4_request
	 * HMAC-SHA256 chain → compute the signature → add Authorization,
	 * x-amz-date, and x-amz-content-sha256 to the headers.
	 *
	 * @param string             $method  HTTP method.
	 * @param string             $path    Request path, optionally with a query string (e.g. '/?list-type=2').
	 * @param array<string,string> $headers Extra headers to sign (host is added automatically if absent).
	 * @param string             $payload Request body (empty string for GET).
	 * @param \DateTimeImmutable $now     Request timestamp (UTC).
	 * @return array<string,string> Headers with Authorization, x-amz-date, x-amz-content-sha256 added.
	 */
	private function signRequest( string $method, string $path, array $headers, string $payload, \DateTimeImmutable $now ): array {
		$service = 's3';
		$region  = $this->s3Region;

		$amzDate   = $now->format( 'Ymd\THis\Z' );
		$dateStamp = $now->format( 'Ymd' );

		$payloadHash = hash( 'sha256', $payload );

		$headers['x-amz-date']           = $amzDate;
		$headers['x-amz-content-sha256'] = $payloadHash;
		if ( ! isset( $headers['host'] ) && ! isset( $headers['Host'] ) ) {
			$headers['host'] = $this->s3Bucket . '.s3.' . $region . '.amazonaws.com';
		}

		[ $uriPath, $rawQuery ] = array_pad( explode( '?', $path, 2 ), 2, '' );

		$canonicalUri         = $this->canonicalUri( $uriPath );
		$canonicalQueryString = $this->canonicalQueryString( $rawQuery );

		$normalizedHeaders = [];
		foreach ( $headers as $name => $value ) {
			$normalizedHeaders[ strtolower( (string) $name ) ] = trim( (string) $value );
		}
		ksort( $normalizedHeaders );

		$canonicalHeaders = '';
		foreach ( $normalizedHeaders as $name => $value ) {
			$canonicalHeaders .= $name . ':' . $value . "\n";
		}
		$signedHeaders = implode( ';', array_keys( $normalizedHeaders ) );

		$canonicalRequest = implode(
			"\n",
			[
				$method,
				$canonicalUri,
				$canonicalQueryString,
				$canonicalHeaders,
				$signedHeaders,
				$payloadHash,
			]
		);

		$credentialScope = sprintf( '%s/%s/%s/aws4_request', $dateStamp, $region, $service );

		$stringToSign = implode(
			"\n",
			[
				'AWS4-HMAC-SHA256',
				$amzDate,
				$credentialScope,
				hash( 'sha256', $canonicalRequest ),
			]
		);

		$signingKey = $this->deriveSigningKey( $this->s3SecretKey, $dateStamp, $region, $service );
		$signature  = hash_hmac( 'sha256', $stringToSign, $signingKey );

		$headers['Authorization'] = sprintf(
			'AWS4-HMAC-SHA256 Credential=%s/%s, SignedHeaders=%s, Signature=%s',
			$this->s3AccessKey,
			$credentialScope,
			$signedHeaders,
			$signature
		);

		return $headers;
	}

	/**
	 * Derive the SigV4 signing key via the AWS4/date/region/service/aws4_request HMAC chain.
	 *
	 * @param string $secretKey S3 secret access key.
	 * @param string $dateStamp Date in YYYYMMDD format.
	 * @param string $region    AWS region.
	 * @param string $service   AWS service ('s3').
	 * @return string Raw (binary) signing key.
	 */
	private function deriveSigningKey( string $secretKey, string $dateStamp, string $region, string $service ): string {
		$kDate    = hash_hmac( 'sha256', $dateStamp, 'AWS4' . $secretKey, true );
		$kRegion  = hash_hmac( 'sha256', $region, $kDate, true );
		$kService = hash_hmac( 'sha256', $service, $kRegion, true );
		return hash_hmac( 'sha256', 'aws4_request', $kService, true );
	}

	/**
	 * URI-encode a path for SigV4's CanonicalURI, preserving path separators.
	 *
	 * @param string $uriPath The request path (no query string).
	 * @return string
	 */
	private function canonicalUri( string $uriPath ): string {
		if ( '' === $uriPath ) {
			return '/';
		}

		$segments = explode( '/', $uriPath );
		$encoded  = array_map(
			static function ( string $segment ): string {
				return str_replace( '%7E', '~', rawurlencode( rawurldecode( $segment ) ) );
			},
			$segments
		);

		return implode( '/', $encoded );
	}

	/**
	 * Build SigV4's CanonicalQueryString: URI-encoded, alphabetically sorted by key.
	 *
	 * @param string $rawQuery Raw query string (without the leading '?').
	 * @return string
	 */
	private function canonicalQueryString( string $rawQuery ): string {
		if ( '' === $rawQuery ) {
			return '';
		}

		$params = [];
		foreach ( explode( '&', $rawQuery ) as $pair ) {
			if ( '' === $pair ) {
				continue;
			}
			$eqPos = strpos( $pair, '=' );
			if ( false === $eqPos ) {
				$key   = $pair;
				$value = '';
			} else {
				$key   = substr( $pair, 0, $eqPos );
				$value = substr( $pair, $eqPos + 1 );
			}
			$params[] = [ rawurlencode( rawurldecode( $key ) ), rawurlencode( rawurldecode( $value ) ) ];
		}

		usort( $params, static fn( $a, $b ) => $a[0] <=> $b[0] );

		return implode( '&', array_map( static fn( $p ) => $p[0] . '=' . $p[1], $params ) );
	}

	/**
	 * Upload a local file to S3.
	 *
	 * @param string $localFilePath Path to the local archive.
	 * @param string $key           S3 object key to upload to.
	 * @return array{success: bool, error: ?string}
	 */
	private function uploadToS3( string $localFilePath, string $key ): array {
		if ( ! file_exists( $localFilePath ) ) {
			return [ 'success' => false, 'error' => sprintf( 'Local backup file not found: %s', $localFilePath ) ];
		}

		$body = file_get_contents( $localFilePath );
		if ( false === $body ) {
			return [ 'success' => false, 'error' => sprintf( 'Could not read local backup file: %s', $localFilePath ) ];
		}

		$result = $this->apiRequest( 'PUT', '/' . ltrim( $key, '/' ), [ 'Content-Type' => 'application/gzip' ], $body );

		if ( ! $result['success'] ) {
			return [ 'success' => false, 'error' => $result['error'] ];
		}

		return [ 'success' => true, 'error' => null ];
	}

	/**
	 * Make a signed HTTP request to S3, retrying 429/5xx with exponential
	 * backoff honoring Retry-After — mirrors CloudPanelProvisioner::apiRequest().
	 *
	 * @param string                $method  HTTP method (GET, PUT, DELETE, etc.).
	 * @param string                $path    Request path, optionally with a query string.
	 * @param array<string,string>  $headers Extra headers to send/sign.
	 * @param string                $body    Request body.
	 * @return array{success: bool, status: int, body: string, error: ?string}
	 */
	private function apiRequest( string $method, string $path, array $headers = [], string $body = '' ): array {
		if ( '' === $this->s3Bucket || '' === $this->s3Region ) {
			return [
				'success' => false,
				'status'  => 0,
				'body'    => '',
				'error'   => 'S3 bucket or region is not configured.',
			];
		}

		$host = $this->s3Bucket . '.s3.' . $this->s3Region . '.amazonaws.com';
		$url  = 'https://' . $host . $path;

		$now = new \DateTimeImmutable( 'now', new \DateTimeZone( 'UTC' ) );

		$baseHeaders   = array_merge( [ 'host' => $host ], $headers );
		$signedHeaders = $this->signRequest( $method, $path, $baseHeaders, $body, $now );

		$args = [
			'method'  => $method,
			'timeout' => $this->timeout,
			'headers' => $signedHeaders,
		];

		if ( '' !== $body ) {
			$args['body'] = $body;
		}

		$result = $this->requestWithRetry( $url, function ( string $url ) use ( $args, $method, $path ): array|\WP_Error {
			$response = wp_remote_request( $url, $args );
			if ( is_wp_error( $response ) && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( sprintf( 'S3 request failed: %s [%s %s]', $response->get_error_message(), $method, $path ) );
			}
			return $response;
		} );

		return [
			'success' => $result['success'],
			'status'  => $result['status'],
			'body'    => $result['body'],
			'error'   => $result['error'],
		];
	}

	/**
	 * Resolve the uploads directory from WordPress, when available.
	 *
	 * @return string Absolute path, or '' if unavailable.
	 */
	private function resolveUploadsDir(): string {
		if ( function_exists( 'wp_upload_dir' ) ) {
			$dir = wp_upload_dir();
			if ( is_array( $dir ) && empty( $dir['error'] ) && ! empty( $dir['basedir'] ) ) {
				return (string) $dir['basedir'];
			}
		}
		return '';
	}

	/**
	 * Record a manifest entry (key => checksum/size/timestamp) for later verification.
	 *
	 * This is the "simplest durable approach without a DB": a small local
	 * JSON file mapping S3 key to what was recorded at upload time.
	 *
	 * @param string $key       S3 object key.
	 * @param string $checksum  sha256 hex digest of the uploaded archive.
	 * @param int    $size      Size in bytes.
	 * @param string $timestamp Backup timestamp (Ymd-His).
	 */
	private function recordManifestEntry( string $key, string $checksum, int $size, string $timestamp ): void {
		$manifest         = $this->readManifest();
		$manifest[ $key ] = [
			'checksum'  => $checksum,
			'size'      => $size,
			'timestamp' => $timestamp,
		];
		file_put_contents( $this->manifestPath(), (string) json_encode( $manifest, JSON_PRETTY_PRINT ), LOCK_EX );
	}

	/**
	 * Read the local backup manifest.
	 *
	 * @return array<string, array{checksum: string, size: int, timestamp: string}>
	 */
	private function readManifest(): array {
		$path = $this->manifestPath();
		if ( ! file_exists( $path ) ) {
			return [];
		}

		$contents = file_get_contents( $path );
		$decoded  = json_decode( (string) $contents, true );

		return is_array( $decoded ) ? $decoded : [];
	}

	/**
	 * Path to the local manifest file.
	 *
	 * @return string
	 */
	private function manifestPath(): string {
		return $this->backupDir . '/manifest.json';
	}
}
