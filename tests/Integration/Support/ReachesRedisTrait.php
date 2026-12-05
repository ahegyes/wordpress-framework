<?php declare( strict_types=1 );

namespace DeepWebSolutions\Framework\Tests\Integration\Support;

trait ReachesRedisTrait {
	protected static function expect_redis(): void {
		self::assertTrue( \method_exists( $GLOBALS['wp_object_cache'], 'redis_status' ) && $GLOBALS['wp_object_cache']->redis_status(), 'The test runs behind the Redis drop-in.' );
	}

	// The drop-in's client keeps its connection after a refusal makes the drop-in serve the request from memory.
	protected static function redis(): object {
		return $GLOBALS['wp_object_cache']->redis_instance();
	}

	protected static function redis_key( string $name, string $group ): string {
		return $GLOBALS['wp_object_cache']->build_key( $name, $group );
	}

	protected static function redis_commands(): array {
		\preg_match_all( '/^cmdstat_(\w+):calls=(\d+),/m', (string) self::redis()->executeRaw( array( 'INFO', 'commandstats' ) ), $stats );

		return \array_combine( $stats[1], \array_map( 'intval', $stats[2] ) );
	}

	protected static function commands_since( array $before ): array {
		$sent = array();
		foreach ( self::redis_commands() as $command => $calls ) {
			if ( 'info' !== $command && ( $before[ $command ] ?? 0 ) !== $calls ) {
				$sent[ $command ] = $calls - ( $before[ $command ] ?? 0 );
			}
		}
		\ksort( $sent );

		return $sent;
	}

	// Redis refuses every write past its memory limit under its default noeviction policy.
	protected static function refusing_writes( \Closure $during ): void {
		self::refusing( array( 'CONFIG', 'SET', 'maxmemory', '1' ), array( 'CONFIG', 'SET', 'maxmemory', '0' ), $during );
	}

	protected static function refusing_deletes( \Closure $during ): void {
		self::refusing( array( 'ACL', 'SETUSER', 'default', '-del', '-unlink' ), array( 'ACL', 'SETUSER', 'default', '+del', '+unlink' ), $during );
	}

	protected static function refusing( array $refuse, array $restore, \Closure $during ): void {
		$log = \ini_set( 'error_log', \sys_get_temp_dir() . '/wp-framework-redis-refusals.log' ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- The drop-in logs each refusal, and PHPUnit fails a separate process that writes to stderr.
		self::redis()->executeRaw( $refuse );
		try {
			$during();
		} finally {
			self::redis()->executeRaw( $restore );
			\ini_set( 'error_log', (string) $log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Restores the log the test redirected.
		}
	}
}
