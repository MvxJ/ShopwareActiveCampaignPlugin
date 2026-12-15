#!/usr/bin/env bash
# Removes the throwaway E2E shop of bin/e2e-up.sh, including its volumes.
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
E2E_PLUGIN_DIR="${E2E_PLUGIN_DIR:-$ROOT}" docker compose -f "$ROOT/tests/E2E/compose.yaml" -p "${E2E_PROJECT:-mvxe2e}" down -v
