<?php

namespace Beky\CachePilot\Helpers;

class Logger
{
    private string $logFile;

    public function __construct( string $logFile )
    {
        $this->logFile = $logFile;
    }

    public function info( string $message ): void
    {
        $this->writeLog( 'INFO', $message );
    }

    public function error( string $message ): void
    {
        $this->writeLog( 'ERROR', $message );
    }

    private function writeLog( string $level, string $message ): void
    {
        if ( '' === $this->logFile ) {
            return;
        }

        $date = gmdate( 'Y-m-d H:i:s' );
        $entry = sprintf( "%s [%s] %s\n", $date, $level, $message );
        if ( ! is_dir( dirname( $this->logFile ) ) ) {
            wp_mkdir_p( dirname( $this->logFile ) );
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Optional debug log outside plugin dir.
        file_put_contents( $this->logFile, $entry, FILE_APPEND | LOCK_EX );
    }
}
