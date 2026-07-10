#!/usr/bin/env bash
#
# Installs the Agents API plugin (pinned commit) into a WordPress site's plugins dir.
#
# Pinned to a main commit rather than the v0.5.1 release: the release predates
# the provider-safe tool-name normalization (WP_Agent_Tool_Declaration::providerSafeName),
# without which Anthropic/OpenAI reject ability tool names containing "/"
# ("tools.0.custom.name: String should match pattern"). Bump the pin once a
# release newer than v0.5.1 ships.
#
# Usage: bin/install-agents-api.sh /path/to/site/wp-content/plugins
#        bin/install-agents-api.sh ~/Studio/my-site   (wp-content/plugins is appended if present)

set -euo pipefail

AGENTS_API_REF="c1183c44f7d6ef21e162b5ac42532c27f8ff7d22" # main @ 2026-07-08
ZIP_URL="https://github.com/Automattic/agents-api/archive/${AGENTS_API_REF}.zip"

if [ $# -ne 1 ]; then
	echo "Usage: $0 <wordpress-site-path or plugins-dir>" >&2
	exit 1
fi

TARGET="$1"
if [ -d "$TARGET/wp-content/plugins" ]; then
	TARGET="$TARGET/wp-content/plugins"
fi

if [ ! -d "$TARGET" ]; then
	echo "Error: $TARGET is not a directory" >&2
	exit 1
fi

if [ -d "$TARGET/agents-api" ]; then
	echo "Agents API already present at $TARGET/agents-api — skipping. Delete it to reinstall."
	exit 0
fi

TMP_DIR="$(mktemp -d -t agents-api.XXXXXX)"
trap 'rm -rf "$TMP_DIR"' EXIT

echo "Downloading Agents API @ ${AGENTS_API_REF:0:12} …"
curl -fsSL -o "$TMP_DIR/agents-api.zip" "$ZIP_URL"

echo "Unzipping into $TARGET …"
unzip -q "$TMP_DIR/agents-api.zip" -d "$TMP_DIR"
mv "$TMP_DIR/agents-api-${AGENTS_API_REF}" "$TARGET/agents-api"

echo "Done. Activate 'Agents API' in wp-admin (or: wp plugin activate agents-api)."
