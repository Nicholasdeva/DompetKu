#!/bin/sh
set -eu

report_environment_variable() {
    if [ -n "$2" ]; then
        printf '%s: SET\n' "$1"
    else
        printf '%s: MISSING\n' "$1"
    fi
}

report_environment_variable APP_KEY "${APP_KEY:-}"
report_environment_variable APP_URL "${APP_URL:-}"
report_environment_variable ASSET_URL "${ASSET_URL:-}"
report_environment_variable DB_URL "${DB_URL:-}"
report_environment_variable SUPABASE_DB_HOST "${SUPABASE_DB_HOST:-}"
report_environment_variable SUPABASE_DB_DATABASE "${SUPABASE_DB_DATABASE:-}"
report_environment_variable SUPABASE_DB_USERNAME "${SUPABASE_DB_USERNAME:-}"
report_environment_variable SUPABASE_DB_PASSWORD "${SUPABASE_DB_PASSWORD:-}"

if [ "${APP_ENV:-}" = "production" ]; then
    if [ -z "${APP_KEY:-}" ]; then
        echo "APP_KEY must be set for production." >&2
        exit 64
    fi

    if [ "${APP_DEBUG:-false}" != "false" ]; then
        echo "APP_DEBUG must be false in production." >&2
        exit 64
    fi

    if [ -z "${APP_URL:-}" ]; then
        echo "APP_URL must be set to the public HTTPS URL." >&2
        exit 64
    fi

    case "$APP_URL" in
        https://*) ;;
        *)
            echo "APP_URL must use HTTPS in production." >&2
            exit 64
            ;;
    esac

    if [ -n "${ASSET_URL:-}" ]; then
        case "$ASSET_URL" in
            https://*) ;;
            *)
                echo "ASSET_URL must use HTTPS in production; leave it unset to serve assets from the deployment domain." >&2
                exit 64
                ;;
        esac
    fi

    if [ "${DB_CONNECTION:-}" != "supabase" ]; then
        echo "DB_CONNECTION must be supabase; SQLite is not persistent in Vercel containers." >&2
        exit 64
    fi

    if [ -n "${DB_URL:-}" ]; then
        case "$DB_URL" in
            postgres://*|postgresql://*) ;;
            *)
                echo "DB_URL must be a PostgreSQL connection URL (postgres:// or postgresql://)." >&2
                exit 64
                ;;
        esac
    elif [ -z "${SUPABASE_DB_HOST:-}" ] || [ -z "${SUPABASE_DB_DATABASE:-}" ] || [ -z "${SUPABASE_DB_USERNAME:-}" ] || [ -z "${SUPABASE_DB_PASSWORD:-}" ]; then
        echo "Set DB_URL or SUPABASE_DB_HOST, SUPABASE_DB_DATABASE, SUPABASE_DB_USERNAME, and SUPABASE_DB_PASSWORD for PostgreSQL." >&2
        exit 64
    fi
fi

port="${PORT:-10000}"

case "$port" in
    ''|*[!0-9]*)
        echo "PORT must be a numeric TCP port." >&2
        exit 64
        ;;
esac

if [ "$port" -lt 1 ] || [ "$port" -gt 65535 ]; then
    echo "PORT must be between 1 and 65535." >&2
    exit 64
fi

sed -i "s/10000/${port}/g" \
    /etc/apache2/ports.conf \
    /etc/apache2/sites-available/000-default.conf

exec "$@"
