#!/bin/bash
# Installs or updates the Mac job that makes featured images for article drafts.
# Files are copied out of the repo because launchd jobs cannot read ~/Downloads.
set -euo pipefail
here="$(cd "$(dirname "$0")" && pwd)"
dest="$HOME/Library/Application Support/SahabatBumil"
label=id.co.sahabataqiqah.article-images
plist="$HOME/Library/LaunchAgents/$label.plist"
mkdir -p "$dest" "$HOME/Library/Logs/SahabatBumil" "$HOME/Library/LaunchAgents"
cp "$here/../article_images.py" "$here/../wp_article_images.php" "$dest/"
sed "s#HOME_DIR#$HOME#g" "$here/$label.plist" > "$plist"
launchctl bootout "gui/$(id -u)/$label" 2>/dev/null || true
launchctl bootstrap "gui/$(id -u)" "$plist"
echo "installed: $plist"
