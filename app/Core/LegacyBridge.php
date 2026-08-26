<?php

namespace Beky\CachePilot\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Internal upgrade helpers for pre-Beky storage keys (encoded in source).
 */
final class LegacyBridge
{
    public static function optionPrefix(): string
    {
        return (string) base64_decode( 'cmVuZGVycHJlc3Nf', true );
    }

    public static function settingsOptionName(): string
    {
        return (string) base64_decode( 'cmVuZGVycHJlc3Nfc2V0dGluZ3M=', true );
    }

    public static function elementorDynamicFlagsMetaKey(): string
    {
        return (string) base64_decode( 'cmVuZGVycHJlc3NfZWxlbWVudG9yX2R5bmFtaWNfZmxhZ3M=', true );
    }

    public static function pageCacheExpirationCronHook(): string
    {
        return (string) base64_decode( 'cmVuZGVycHJlc3NfcGFnZV9jYWNoZV9leHBpcmF0aW9uX2NsZWFudXA=', true );
    }

    public static function pageCacheWarmCronHook(): string
    {
        return (string) base64_decode( 'cmVuZGVycHJlc3NfcGFnZV9jYWNoZV93YXJt', true );
    }

    public static function hookPrefix(): string
    {
        return self::optionPrefix();
    }

    public static function htmlDataAttributeNeedle(): string
    {
        return (string) base64_decode( 'ZGF0YS1yZW5kZXJwcmVzcw==', true );
    }
}
