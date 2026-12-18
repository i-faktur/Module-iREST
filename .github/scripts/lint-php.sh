#!/bin/sh
# Checks the syntax of every PHP file of GLPI for Dolibarr (i-REST) with the php found in PATH.
# Step "php_syntax" of verifier.json, run by the gate of the hub; the release workflow
# runs the same check under PHP 8.1, 8.2, 8.3 and 8.4.
set -eu

command -v php > /dev/null || { echo "php not found in PATH" >&2; exit 1; }
php --version | head -n 1

count=0
for file in $(git ls-files --cached --others --exclude-standard '*.php'); do
    php -l "$file" > /dev/null || { echo "Syntax error: $file" >&2; exit 1; }
    count=$((count + 1))
done
[ "$count" -gt 0 ] || { echo "No PHP file found" >&2; exit 1; }
echo "$count PHP files checked"
