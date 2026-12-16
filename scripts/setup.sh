#!/usr/bin/env bash
# Install FleetGoa locally from the exported configuration.
# Usage: scripts/setup.sh            (keeps an existing site)
#        scripts/setup.sh --fresh    (deletes the local database first)
set -euo pipefail
cd "$(dirname "$0")/.."

mkdir -p db private/files config/sync
[ -s private/salt.txt ] || php -r 'echo bin2hex(random_bytes(32));' > private/salt.txt
[ "${1:-}" = "--fresh" ] && rm -f db/site.sqlite

composer install --no-interaction

if [ ! -f db/site.sqlite ]; then
  if [ -f config/sync/core.extension.yml ]; then
    vendor/bin/drush site:install --existing-config --yes --account-name=admin
  else
    vendor/bin/drush site:install standard --yes --account-name=admin --site-name=FleetGoa
    vendor/bin/drush config:export --yes
  fi
fi

vendor/bin/drush deploy --yes
echo "Run: vendor/bin/drush runserver 127.0.0.1:8888   then: vendor/bin/drush user:login"
