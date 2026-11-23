<?php

namespace App\Support;

/**
 * The release Sentry files events under: `payup@<version>` from the VERSION
 * file, plus `+<short commit>` once a deploy knows its commit. Sentry reads
 * this as a semantic version with build metadata, so releases sort by
 * version while each deploy stays distinct.
 */
class ReleaseName
{
    public static function from(?string $version, ?string $commit): ?string
    {
        $version = trim((string) $version);

        if ($version === '') {
            return null;
        }

        $commit = substr(trim((string) $commit), 0, 7);

        return 'payup@'.$version.($commit === '' ? '' : '+'.$commit);
    }
}
