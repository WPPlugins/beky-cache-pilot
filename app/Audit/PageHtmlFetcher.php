<?php

namespace Beky\CachePilot\Audit;

/**
 * Fetches public HTML for admin-side diagnostics (never runs on front-end requests).
 */
final class PageHtmlFetcher
{
    /**
     * @return array{html: string, error: string, attempts: list<array{url: string, code: int|string, message: string}>}
     */
    public function fetchWithDiagnostics( string $url ): array
    {
        $url = esc_url_raw( trim( $url ) );
        if ( '' === $url ) {
            return [
                'html' => '',
                'error' => __( 'Invalid URL.', 'beky-cache-pilot' ),
                'attempts' => [],
            ];
        }

        $attempts = [];
        foreach ( $this->buildCandidates( $url ) as $candidate ) {
            $result = $this->request( $candidate['url'], $candidate['headers'] ?? [] );
            $attempts[] = [
                'url' => $candidate['url'],
                'code' => $result['code'],
                'message' => $result['message'],
            ];

            if ( '' !== $result['html'] ) {
                return [
                    'html' => $result['html'],
                    'error' => '',
                    'attempts' => $attempts,
                ];
            }
        }

        $error = $this->formatFailureMessage( $attempts, $url );

        return [
            'html' => '',
            'error' => $error,
            'attempts' => $attempts,
        ];
    }

    public function fetch( string $url ): string
    {
        $result = $this->fetchWithDiagnostics( $url );

        return (string) $result['html'];
    }

    /**
     * @return list<array{url: string, headers?: array<string, string>}>
     */
    private function buildCandidates( string $url ): array
    {
        $candidates = [
            [ 'url' => $url ],
        ];

        if ( SameSiteUrlHelper::isSameSite( $url ) ) {
            $path = SameSiteUrlHelper::requestPath( $url );
            $hostHeader = SameSiteUrlHelper::siteHostHeader();

            $candidates[] = [ 'url' => home_url( $path ) ];
            $candidates[] = [ 'url' => site_url( $path ) ];

            if ( '' !== $hostHeader ) {
                foreach ( $this->loopbackOrigins() as $origin ) {
                    $candidates[] = [
                        'url' => $origin . $path,
                        'headers' => [
                            'Host' => $hostHeader,
                        ],
                    ];
                }
            }
        }

        /**
         * @param list<array{url: string, headers?: array<string, string>}> $candidates
         */
        $candidates = (array) apply_filters( 'beky_cachepilot_audit_fetch_candidates', $candidates, $url );

        $unique = [];
        $seen = [];
        foreach ( $candidates as $candidate ) {
            if ( ! is_array( $candidate ) || empty( $candidate['url'] ) ) {
                continue;
            }

            $key = md5( (string) $candidate['url'] . wp_json_encode( $candidate['headers'] ?? [] ) );
            if ( isset( $seen[ $key ] ) ) {
                continue;
            }

            $seen[ $key ] = true;
            $unique[] = $candidate;
        }

        return $unique;
    }

    /**
     * @return string[]
     */
    private function loopbackOrigins(): array
    {
        $site = wp_parse_url( home_url( '/' ) );
        $scheme = is_array( $site ) && ! empty( $site['scheme'] ) ? (string) $site['scheme'] : 'http';
        $port = is_array( $site ) && ! empty( $site['port'] ) ? (int) $site['port'] : 0;

        $origins = [
            'http://127.0.0.1',
            'http://localhost',
            'http://[::1]',
        ];

        if ( $port > 0 ) {
            $origins[] = 'http://127.0.0.1:' . $port;
            $origins[] = 'http://localhost:' . $port;
        }

        foreach ( [ 80, 8080, 8000, 8888 ] as $fallbackPort ) {
            $origins[] = 'http://127.0.0.1:' . $fallbackPort;
        }

        if ( 'https' === $scheme ) {
            $origins[] = 'https://127.0.0.1';
            if ( $port > 0 ) {
                $origins[] = 'https://127.0.0.1:' . $port;
            }
        }

        /**
         * @param string[] $origins
         */
        return array_values( array_unique( (array) apply_filters( 'beky_cachepilot_audit_loopback_origins', $origins ) ) );
    }

    /**
     * @param array<string, string> $extraHeaders
     * @return array{html: string, code: int|string, message: string}
     */
    private function request( string $url, array $extraHeaders = [] ): array
    {
        $url = esc_url_raw( $url );
        if ( '' === $url ) {
            return [
                'html' => '',
                'code' => 0,
                'message' => 'invalid_url',
            ];
        }

        add_filter( 'http_request_host_is_external', [ $this, 'allowLocalLoopbackHost' ], 10, 2 );

        $response = wp_remote_get(
            $url,
            [
                'timeout' => 25,
                'redirection' => 3,
                'sslverify' => apply_filters( 'beky_cachepilot_https_local_sslverify', false, $url ),
                'headers' => array_merge(
                    [
                        'Accept' => 'text/html',
                        'User-Agent' => 'Beky-CachePilot-PerformanceAudit/1.0',
                    ],
                    $extraHeaders
                ),
            ]
        );

        remove_filter( 'http_request_host_is_external', [ $this, 'allowLocalLoopbackHost' ], 10 );

        if ( is_wp_error( $response ) ) {
            return [
                'html' => '',
                'code' => 0,
                'message' => $response->get_error_message(),
            ];
        }

        $code = (int) wp_remote_retrieve_response_code( $response );
        if ( $code < 200 || $code >= 400 ) {
            return [
                'html' => '',
                'code' => $code,
                'message' => sprintf( 'HTTP %d', $code ),
            ];
        }

        $body = wp_remote_retrieve_body( $response );
        if ( ! is_string( $body ) || '' === trim( $body ) ) {
            return [
                'html' => '',
                'code' => $code,
                'message' => 'empty_body',
            ];
        }

        return [
            'html' => $body,
            'code' => $code,
            'message' => 'ok',
        ];
    }

    /**
     * Allows loopback requests to localhost during admin audits.
     *
     * @param mixed $isExternal
     * @param mixed $host
     */
    public function allowLocalLoopbackHost( $isExternal, $host ): bool
    {
        $host = strtolower( (string) $host );
        if ( in_array( $host, [ 'localhost', '127.0.0.1', '::1' ], true ) ) {
            return false;
        }

        return (bool) $isExternal;
    }

    /**
     * @param list<array{url: string, code: int|string, message: string}> $attempts
     */
    private function formatFailureMessage( array $attempts, string $url ): string
    {
        $last = [] !== $attempts ? $attempts[ count( $attempts ) - 1 ] : null;
        $detail = is_array( $last ) ? (string) ( $last['message'] ?? '' ) : '';

        if ( SameSiteUrlHelper::isSameSite( $url ) ) {
            $base = __( 'Could not fetch page HTML for analysis. Local loopback failed — common with Docker or when WordPress cannot reach its own site URL.', 'beky-cache-pilot' );
        } else {
            $base = __( 'Could not fetch page HTML for analysis.', 'beky-cache-pilot' );
        }

        if ( '' !== $detail && 'ok' !== $detail ) {
            return $base . ' ' . sprintf(
                /* translators: %s: technical detail */
                __( 'Last attempt: %s', 'beky-cache-pilot' ),
                $detail
            );
        }

        return $base;
    }
}
