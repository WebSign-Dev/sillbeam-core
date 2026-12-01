#!/usr/bin/env bash
# Retry downloads from one resolved lock; never rerun dependency resolution or tests.
set -euo pipefail

case "${1:-}" in
    install) command=(composer install --no-scripts --no-plugins --no-interaction --prefer-dist) ;;
    phpdoc) command=(composer reinstall phpdocumentor/shim --no-scripts --no-interaction --prefer-dist) ;;
    *) echo 'Usage: install-dependencies.sh install|phpdoc' >&2; exit 2 ;;
esac

log=$(mktemp)
trap 'rm -f "$log"' EXIT
for attempt in 1 2 3; do
    if "${command[@]}" >"$log" 2>&1; then
        cat "$log"
        # The existing shim plugin must verify its PHAR, including on retries.
        if [[ "$1" == phpdoc ]] && ! grep -Fq 'PHAR signature successfully verified' "$log"; then
            echo 'phpDocumentor installation did not confirm signature verification.' >&2
            exit 1
        fi
        exit 0
    else
        status=$?
        cat "$log"
    fi
    # A previous transient warning must not turn a later security failure into a retry.
    if grep -Eiq 'Signature[[:space:]]+Verification[[:space:]]+failed|Unable to verify|invalid signature|No keys to verify the signature|requirements could not be resolved|security advisories|HTTP(/[0-9.]+)?[[:space:]:]+(401|403)([^0-9]|$)' "$log"; then
        exit "$status"
    fi
    if [[ "$attempt" == 3 ]] || ! grep -Eiq 'HTTP(/[0-9.]+)?[[:space:]:]+(429|500|502|503|504|618)([^0-9]|$)|jwt:[[:space:]]*expired|curl error (6|7|28|35|52|56)([^0-9]|$)' "$log"; then
        exit "$status"
    fi
    echo "Temporary download failure; retry $((attempt + 1))/3 in $((attempt * 15)) seconds." >&2
    sleep "$((attempt * 15))"
done
