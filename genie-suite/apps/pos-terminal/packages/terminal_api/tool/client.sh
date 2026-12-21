#!/usr/bin/env bash
# The terminal API client: `tool/client.sh update` pins the backend's document and regenerates;
# `tool/client.sh check` fails when the generated client is not what the pinned document gives.
set -euo pipefail

here="$(cd "$(dirname "$0")/.." && pwd)"
backend="$here/../../../pos/resources/contracts/terminal/openapi.json"
cd "$here"

case "${1:-}" in
  update)
    cp "$backend" openapi.json
    fvm dart run swagger_parser
    # swagger_parser leaves a tag's folder behind when its last model moves elsewhere.
    find lib/src/generated -type d -empty -delete
    ;;
  check)
    fvm dart run swagger_parser --check
    if ! cmp -s openapi.json "$backend"; then
      echo "Note: the pinned openapi.json differs from the backend's ($backend)." >&2
      echo "      Run tool/client.sh update when the app should follow it." >&2
    fi
    ;;
  *)
    echo "Usage: tool/client.sh update|check" >&2
    exit 64
    ;;
esac
