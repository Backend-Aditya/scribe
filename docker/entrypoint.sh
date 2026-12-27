#!/bin/sh
set -e

# Mounted key files keep the host's permissions, which Passport may reject, so pass on their contents instead.
if [ -z "$PASSPORT_PRIVATE_KEY" ] && [ -r storage/oauth-private.key ]; then
    PASSPORT_PRIVATE_KEY="$(cat storage/oauth-private.key)"
    PASSPORT_PUBLIC_KEY="$(cat storage/oauth-public.key)"
    export PASSPORT_PRIVATE_KEY PASSPORT_PUBLIC_KEY
fi

# Cached when the container starts, because the configuration comes from the environment.
php artisan optimize --quiet

exec "$@"
